<?php

namespace App\Support;

use App\Enums\ClosedReason;
use App\Models\CloseReason;
use App\Models\Sector;
use App\Models\TicketEvent;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Os eventos de um ticket em frases ("Ana transferiu de Comercial para Financeiro"). Os nomes de setor e de pessoa vêm de uma
 * consulta por tipo para a lista toda, não uma por evento.
 */
final class TicketTimeline
{
    /** Eventos de conversa: a conversa já está na tela, então a linha do tempo só mostra o que mudou o ticket. */
    public const CONVERSATION = ['message_in', 'message_out', 'after_hours_reply', 'media_purged'];

    /** Por que o bot passou o ticket para a equipe. `fluxo` (o bloco Transferir) e motivo desconhecido não levam sufixo. */
    private const HANDOFF_REASONS = [
        'sair' => 'cliente pediu atendente',
        'erros' => 'respostas inválidas',
        'timeout' => 'sem resposta do cliente',
        'sem_workflow' => 'sem automação ativa',
    ];

    /** @var Collection<int, string> */
    private Collection $sectors;

    /** @var Collection<int, string> */
    private Collection $users;

    /** @var Collection<int, string> */
    private Collection $closeReasons;

    /** @param  Collection<int, TicketEvent>  $events */
    public function __construct(Collection $events)
    {
        [$sectorIds, $userIds] = self::referencedIds($events);

        // Sem id para buscar (ou sem encerramento na lista) a consulta nem sai.
        $closes = $events->contains(fn (TicketEvent $event): bool => $event->type === 'closed');
        $this->sectors = $sectorIds === [] ? new Collection : Sector::query()->whereIn('id', $sectorIds)->get()->mapWithKeys(fn (Sector $sector): array => [$sector->id => $sector->name]);
        $this->closeReasons = ! $closes ? new Collection : CloseReason::query()->get()->mapWithKeys(fn (CloseReason $reason): array => [$reason->id => $reason->name]);
        $this->users = $userIds === [] ? new Collection : User::query()->whereIn('id', $userIds)->get()->mapWithKeys(fn (User $user): array => [$user->id => $user->name]);
    }

    /**
     * Os ids de setor e de pessoa que os eventos citam (o ator e o payload).
     *
     * @param  Collection<int, TicketEvent>  $events
     * @return array{0: list<int>, 1: list<int>}
     */
    private static function referencedIds(Collection $events): array
    {
        $sectorIds = [];
        $userIds = [];

        foreach ($events as $event) {
            // Quem fez entra na mesma consulta dos nomes de pessoa do payload (sem carregar `actor` evento a evento).
            if ($event->actor_user_id !== null) {
                $userIds[] = $event->actor_user_id;
            }

            foreach ($event->payload ?? [] as $key => $id) {
                if (! is_int($id)) {
                    continue;
                }

                if (in_array($key, ['from_sector', 'to_sector', 'sector_id'], true)) {
                    $sectorIds[] = $id;
                } elseif (in_array($key, ['from_user', 'to_user'], true)) {
                    $userIds[] = $id;
                }
            }
        }

        return [$sectorIds, $userIds];
    }

    /**
     * O que mudou o ticket, para quem lê o histórico: sem a conversa e sem tipo que ainda não tem texto (a auditoria lista todos).
     *
     * @param  Collection<int, TicketEvent>  $events
     * @return Collection<int, TicketEvent>
     */
    public static function changes(Collection $events): Collection
    {
        return $events->reject(fn (TicketEvent $event): bool => in_array($event->type, self::CONVERSATION, true) || ! array_key_exists($event->type, TicketEventText::TYPES))->values();
    }

    /**
     * O que aconteceu, sem o nome de quem fez: "de Comercial para Financeiro · nota"; com pessoa, "de Vendas para Financeiro · para Ana · nota";
     * em `reassigned`, "para Ana · nota"; em `bot_handoff`, "para Comercial · cliente pediu atendente".
     */
    public function detail(TicketEvent $event): string
    {
        $payload = $event->payload ?? [];

        return match ($event->type) {
            'transferred' => implode(' · ', array_filter([
                // Payload vazio: a Automação mandou para a fila geral e não gravou de onde.
                ($payload === [] ? '' : 'de '.$this->sector($payload['from_sector'] ?? null).' ').'para '.$this->sector($payload['to_sector'] ?? null),
                isset($payload['to_user']) ? 'para '.$this->user($payload['to_user']) : null,
                is_string($payload['note'] ?? null) ? $payload['note'] : null,
            ])),
            'reassigned' => implode(' · ', array_filter([
                'para '.$this->user($payload['to_user'] ?? null),
                is_string($payload['note'] ?? null) ? $payload['note'] : null,
            ])),
            'bot_handoff' => implode(' · ', array_filter(['para '.$this->sector($payload['sector_id'] ?? null), self::handoffReason($payload)])),
            'taken_over' => 'de '.$this->user($payload['from_user'] ?? null),
            'merged' => 'em outro ticket do mesmo cliente',
            'closed' => $this->closedDetail($payload),
            'sla_breached', 'contact_phone_changed' => TicketEventText::detail($event),
            'tag_added', 'tag_removed' => is_string($payload['tag'] ?? null) ? $payload['tag'] : '',
            'message_reacted' => is_string($payload['emoji'] ?? null) ? 'com '.$payload['emoji'] : '(reação removida)',
            // Sem formato próprio: o payload é dado interno e nunca vira texto na tela.
            default => '',
        };
    }

    /** @param  array<string, mixed>  $payload */
    private static function handoffReason(array $payload): ?string
    {
        return is_string($payload['reason'] ?? null) ? (self::HANDOFF_REASONS[$payload['reason']] ?? null) : null;
    }

    /** "Automação encaminhou para Comercial (cliente pediu atendente)". */
    private function botHandoff(TicketEvent $event): string
    {
        $payload = $event->payload ?? [];
        $reason = self::handoffReason($payload);
        $sentence = 'Automação encaminhou para '.$this->sector($payload['sector_id'] ?? null);

        return $reason === null ? $sentence : $sentence.' ('.$reason.')';
    }

    /**
     * "Ana transferiu de Comercial para Financeiro". Sem ator, o evento é do sistema (ou do cliente) e lê como rótulo:
     * "Conversa atrasada (esperando desde …)", "Conversa aberta", "Encerrado por inatividade".
     */
    public function sentence(TicketEvent $event): string
    {
        if ($event->type === 'bot_handoff') {
            return $this->botHandoff($event);
        }

        // A Auditoria também usa `detail()` e continua dizendo "ticket"; a frase é só das telas do atendente.
        $detail = $event->type === 'merged' ? 'em outra conversa do mesmo cliente' : $this->detail($event);
        $actorName = $event->actor_user_id === null ? null : ($event->relationLoaded('actor') ? $event->actor?->name : $this->users->get($event->actor_user_id));

        if ($actorName === null) {
            $label = TicketEventText::screenLabel($event->type);

            return match (true) {
                $detail === '' => $label,
                $event->type === 'closed' && str_starts_with($detail, 'por ') => $label.' '.$detail,
                default => $label.' ('.$detail.')',
            };
        }

        return $actorName.' '.TicketEventText::verb($event->type).($detail === '' ? '' : ($event->type === 'closed' ? ': ' : ' ').$detail);
    }

    /**
     * Motivo e resumo do encerramento. O motivo automático só entra quando não houve motivo escolhido pelo atendente.
     *
     * @param  array<string, mixed>  $payload
     */
    private function closedDetail(array $payload): string
    {
        $id = $payload['close_reason_id'] ?? null;
        $outcome = is_int($id) ? $this->closeReasons->get($id, 'motivo removido') : null;
        $summary = is_string($payload['summary'] ?? null) ? $payload['summary'] : null;
        $automatic = $outcome === null && ($payload['reason'] ?? null) === ClosedReason::INATIVIDADE->value ? 'por inatividade' : null;
        $farewell = $automatic !== null && ($payload['farewell'] ?? false) === true ? 'despedida enviada' : null;

        return implode(' · ', array_filter([$outcome, $summary, $automatic, $farewell]));
    }

    private function sector(mixed $id): string
    {
        return is_int($id) ? ($this->sectors->get($id) ?? 'setor removido') : 'Fila geral';
    }

    private function user(mixed $id): string
    {
        return is_int($id) ? ($this->users->get($id) ?? 'usuário removido') : 'ninguém';
    }
}
