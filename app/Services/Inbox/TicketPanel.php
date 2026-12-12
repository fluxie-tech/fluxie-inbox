<?php

namespace App\Services\Inbox;

use App\Actions\Inbox\CloseTicket;
use App\Actions\Inbox\HandOverTicket;
use App\Actions\Inbox\MuteSlaAlarm;
use App\Actions\Inbox\PauseAutoClose;
use App\Actions\Inbox\TransferTicket;
use App\Enums\ClosedReason;
use App\Enums\SectorStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\CloseReason;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\Team\UserActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * As ações da conversa: os painéis transferir (setor e pessoa) e encerrar (regras de validação, mensagens, listas de opções e a ação de
 * cada um) e o "Não fecha sozinho", que não é painel.
 * Quem autoriza, valida e fecha o painel é a tela; aqui ficam as regras e o que acontece depois de validar.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") fachada das ações da conversa: uma dependência por ação.
 */
final class TicketPanel
{
    public const TRANSFER_MESSAGES = [
        'transferSectorId.required' => 'Escolha o setor de destino.',
        'transferSectorId.exists' => 'Esse setor não recebe tickets.',
        'transferUserId.in' => 'Essa pessoa não pode receber tickets deste setor.',
        'transferNote.max' => 'A nota passa de 500 caracteres.',
    ];

    public const CLOSE_MESSAGES = [
        'closeReasonId.required' => 'Escolha o motivo do encerramento.',
        'closeReasonId.exists' => 'Escolha o motivo do encerramento.',
        'closeSummary.required' => 'Escreva um resumo do atendimento.',
        'closeSummary.min' => 'O resumo precisa de ao menos 3 caracteres.',
        'closeSummary.max' => 'O resumo passa de 500 caracteres.',
    ];

    /**
     * Com pessoa escolhida, o setor atual vale mesmo desativado ou ausente (o ticket só troca de dono); sem pessoa, o setor precisa receber.
     *
     * @return array<string, list<mixed>>
     */
    public function transferRules(Ticket $ticket, User $by, ?int $sectorId, ?int $userId): array
    {
        $keepsSector = $userId !== null && $sectorId === $ticket->sector_id;

        return [
            'transferSectorId' => $keepsSector
                ? ['nullable', 'integer']
                : ['required', 'integer', Rule::exists('sectors', 'id')->whereIn('status', SectorStatus::receiving())],
            'transferUserId' => $userId === null
                ? ['nullable', 'integer']
                : ['integer', Rule::in(collect($this->people($ticket, $by, $sectorId, keepOwner: true))->flatten()->pluck('id')->all())],
            'transferNote' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** "Transferido para Setor · Pessoa"; sem pessoa, só o setor; sem setor (ticket sem setor), só a pessoa. */
    public static function transferToast(?int $sectorId, ?int $userId): string
    {
        $parts = array_filter([
            $sectorId === null ? null : Sector::find($sectorId)?->name,
            $userId === null ? null : User::find($userId)?->name,
        ]);

        return 'Transferido para '.implode(' · ', $parts);
    }

    /**
     * O setor atual que não recebe mais tickets pede outro setor (ou uma pessoa); um setor de destino que não recebe é só "não recebe".
     *
     * @return array<string, string>
     */
    public static function transferMessages(Ticket $ticket, ?int $sectorId): array
    {
        return $sectorId === $ticket->sector_id
            ? [...self::TRANSFER_MESSAGES, 'transferSectorId.required' => 'Escolha um setor que recebe tickets.', 'transferSectorId.exists' => 'Escolha um setor que recebe tickets.']
            : self::TRANSFER_MESSAGES;
    }

    /** @return array<string, list<mixed>> */
    public static function closeRules(?int $closeReasonId): array
    {
        return [
            'closeReasonId' => ['required', 'integer', Rule::exists('close_reasons', 'id')->where('active', true)],
            'closeSummary' => [self::requiresSummary($closeReasonId) ? 'required' : 'nullable', 'string', 'min:3', 'max:500'],
        ];
    }

    /** O motivo ativo pede resumo? Motivo desativado ou desconhecido não pede (a regra do `closeReasonId` o recusa). */
    public static function requiresSummary(?int $closeReasonId): bool
    {
        return $closeReasonId !== null && CloseReason::query()->active()->whereKey($closeReasonId)->where('requires_summary', true)->exists();
    }

    /** Sem pessoa, o ticket vai para a fila do setor; com pessoa, fica com ela na hora (setor nulo mantém o atual). */
    public function transfer(Ticket $ticket, User $by, ?int $sectorId, ?int $userId, string $note): ?int
    {
        $done = $userId === null
            ? (new TransferTicket)($ticket, $by, Sector::findOrFail($sectorId), $note)
            : (new HandOverTicket)($ticket, $by, $sectorId === null ? null : Sector::findOrFail($sectorId), User::findOrFail($userId), $note);

        return $done ? $this->lastEventId($ticket, $by) : null;
    }

    /** Devolve o id do evento do encerramento, ou nulo quando nada mudou. */
    public function close(Ticket $ticket, User $by, int $closeReasonId, string $summary): ?int
    {
        $done = (new CloseTicket)($ticket, $by, ClosedReason::MANUAL, CloseReason::findOrFail($closeReasonId), $summary === '' ? null : $summary);

        return $done ? $this->lastEventId($ticket, $by) : null;
    }

    /** O evento que a ação acabou de gravar: o último do ticket com este ator (o "Desfazer" do aviso aponta para ele). */
    private function lastEventId(Ticket $ticket, User $by): ?int
    {
        $id = TicketEvent::query()->where('ticket_id', $ticket->id)->where('actor_user_id', $by->id)
            ->whereIn('type', ['transferred', 'reassigned', 'closed'])->latest('id')->value('id');

        return is_int($id) ? $id : null;
    }

    /** Leva o "Não fecha sozinho" ao estado que estava na tela de quem clicou; falso se já estava nele. */
    public function setAutoClosePause(Ticket $ticket, User $by, bool $paused): bool
    {
        return (new PauseAutoClose)($ticket, $by, $paused);
    }

    /** Silencia ou religa o alarme do SLA ao estado que estava na tela de quem clicou; falso se já estava nele ou não pode. */
    public function setSlaAlarmMuted(Ticket $ticket, User $by, bool $muted): bool
    {
        return (new MuteSlaAlarm)($ticket, $by, $muted);
    }

    /** @return Collection<int, CloseReason> */
    public function closeReasons(): Collection
    {
        return CloseReason::query()->active()->ordered()->get();
    }

    /**
     * O que a view do painel Encerrar precisa: a lista de motivos (só com o painel aberto) e se o escolhido pede resumo.
     *
     * @return array{closeReasons: Collection<int, CloseReason>, summaryRequired: bool}
     */
    public function closeForm(?string $panel, int $closeReasonId): array
    {
        return $panel === 'close'
            ? ['closeReasons' => $this->closeReasons(), 'summaryRequired' => self::requiresSummary($closeReasonId)]
            : ['closeReasons' => new Collection, 'summaryRequired' => false];
    }

    /**
     * O que a view do painel Transferir precisa: os setores e a lista de pessoas (só com o painel aberto e quem pode escolher pessoa).
     *
     * @return array{sectors: Collection<int, Sector>, people: array{members: Collection<int, User>, supervision: Collection<int, User>}}
     */
    public function transferForm(?string $panel, ?Ticket $ticket, User $user, ?int $sectorId): array
    {
        $open = $ticket !== null && $panel === 'transfer';

        return [
            'sectors' => $open ? $this->sectors() : new Collection,
            'people' => $open && $user->can('transferToPerson', $ticket)
                ? $this->people($ticket, $user, $sectorId)
                : ['members' => new Collection, 'supervision' => new Collection],
        ];
    }

    /**
     * O que o usuário pode fazer com o ticket aberto, para os botões da tela (sem ticket, nada).
     *
     * @return array<string, bool>
     */
    public function abilities(User $user, ?Ticket $ticket): array
    {
        $can = fn (string $ability): bool => $ticket !== null && $user->can($ability, $ticket);

        return [
            'canClaim' => $can('claim'),
            'canClose' => $can('close'),
            'canReply' => $can('reply'),
            'canTransfer' => $can('transfer'),
            'canTransferToPerson' => $can('transferToPerson'),
            'canTakeover' => $can('takeover'),
        ];
    }

    /** Outra pessoa encerrou enquanto o painel estava aberto. */
    public function alreadyClosed(Ticket $ticket): bool
    {
        return $ticket->status === TicketStatus::ENCERRADO;
    }

    /** @return Collection<int, Sector> */
    public function sectors(): Collection
    {
        return Sector::query()->receivingTickets()->orderBy('menu_order')->get();
    }

    /**
     * Quem pode receber o ticket ao transferir para o setor `$sectorId` (nulo: todos os atendentes): os atendentes ativos do setor e,
     * à parte, supervisores e admins ativos, com a carga (tickets em atendimento). O responsável atual só sai da lista no próprio setor;
     * `$keepOwner` (validação) o mantém, para que escolhê-lo depois de outra pessoa o ter tomado vire aviso, não erro de campo. Quem transfere,
     * sendo atendente, nunca aparece como destino de si mesmo (supervisor e admin podem se escolher).
     *
     * @return array{members: Collection<int, User>, supervision: Collection<int, User>}
     */
    public function people(Ticket $ticket, User $by, ?int $sectorId, bool $keepOwner = false): array
    {
        $people = fn (): Builder => User::query()
            ->where('active', true)
            ->withCount(['assignedTickets as handling_count' => fn (Builder $q) => $q->where('status', TicketStatus::EM_ATENDIMENTO->value)])
            ->when(! $keepOwner && $sectorId === $ticket->sector_id && $ticket->assigned_user_id !== null, fn (Builder $q) => $q->whereKeyNot($ticket->assigned_user_id))
            ->orderBy('name');

        $members = $people()->where('role', UserRole::ATENDENTE->value)
            ->when($by->role === UserRole::ATENDENTE, fn (Builder $q) => $q->whereKeyNot($by->id))
            ->when($sectorId !== null, fn (Builder $q) => $q->whereHas('sectors', fn (Builder $s) => $s->whereKey($sectorId)))
            ->get();
        $supervision = $people()->whereIn('role', [UserRole::SUPERVISOR->value, UserRole::ADMIN->value])->get();

        // Uma ida ao cache para todos; a tela mostra "Ausente" a quem está no canal e sem uso, e a pessoa continua escolhível.
        $uses = (new UserActivity)->lastUseMany($members->concat($supervision));
        foreach ($members->concat($supervision) as $person) {
            $person->setAttribute('away', UserActivity::isAway($uses[$person->id]));
        }

        return ['members' => $members, 'supervision' => $supervision];
    }
}
