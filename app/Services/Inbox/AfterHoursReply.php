<?php

namespace App\Services\Inbox;

use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Jobs\SendTicketMessageJob;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Settings\SettingStore;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

use function abs;
use function is_string;
use function str_replace;
use function trim;

/**
 * Responde sozinho a quem escreve fora do horário de funcionamento, uma vez por período fechado.
 *
 * Só reage a mensagem do cliente recebida agora (o histórico reprocessado e o que sai do celular ficam de fora), com o
 * ticket aberto e já fora da automação (não `PENDENTE`). Não avisa de novo no mesmo fechamento, nem quando o fluxo já
 * falou nele, nem quando alguém da equipe respondeu nos últimos 5 minutos. A marca "já avisei" é gravada sob o lock do
 * ticket, na mesma transação da mensagem: duas mensagens simultâneas do cliente geram um aviso só.
 */
class AfterHoursReply
{
    public const DEFAULT_MESSAGE = 'Olá! Recebemos sua mensagem. Nosso atendimento funciona {{horario}}. Assim que estivermos de volta, um de nossos atendentes responde você. Voltamos {{proximo_horario}}.';

    /** Mensagem mais velha que isto é histórico reprocessado, não cliente esperando. */
    private const FRESH_SECONDS = 300;

    /** Resposta humana mais nova que isto (painel ou celular) segura o aviso: a equipe está na conversa. */
    private const HUMAN_QUIET_SECONDS = 300;

    public function __construct(
        private readonly BusinessHours $hours,
        private readonly OutgoingMessages $messages,
    ) {}

    /** `$freshAt` é o que conta como "recente" (a hora em que a mensagem chegou, se ao vivo); sem ele, a hora de envio. */
    public function __invoke(Message $incoming, ?CarbonInterface $freshAt = null): ?Message
    {
        $hours = $this->applies($incoming, $freshAt);

        if ($hours === null) {
            return null;
        }

        $reply = DB::transaction(function () use ($incoming, $hours): ?Message {
            $ticket = Ticket::query()->lockForUpdate()->find($incoming->ticket_id);

            if ($ticket === null || ! $this->eligible($ticket, $incoming->sent_at, $hours)) {
                return null;
            }

            TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'after_hours_reply']);

            return $this->messages->create($ticket, null, $this->text($incoming, $hours), MessageOrigin::BOT, autoReply: true);
        });

        if ($reply !== null) {
            SendTicketMessageJob::dispatch($reply->id);
        }

        return $reply;
    }

    /** Os guardas baratos primeiro; só então lê o horário, uma vez, e o devolve (já lido) quando está fechado. */
    private function applies(Message $incoming, ?CarbonInterface $freshAt): ?BusinessHours
    {
        if ($incoming->direction !== MessageDirection::IN
            || $incoming->origin !== MessageOrigin::CONTATO
            || ! (bool) SettingStore::get('after_hours_enabled', true)
            || abs(now()->diffInSeconds($freshAt ?? $incoming->sent_at)) > self::FRESH_SECONDS) {
            return null;
        }

        $hours = $this->hours->snapshot();

        return $hours->isOpen($incoming->sent_at) ? null : $hours;
    }

    private function eligible(Ticket $ticket, CarbonInterface $at, BusinessHours $hours): bool
    {
        return $ticket->status !== TicketStatus::ENCERRADO
            && $ticket->status !== TicketStatus::PENDENTE
            && ! $this->sameClosure($this->lastWarningAt($ticket), $at, $hours)
            && ! $this->sameClosure($this->lastFlowMessageAt($ticket), $at, $hours)
            && ! $this->humanRepliedRecently($ticket, $at);
    }

    /** `$x` e `$at` caem no mesmo período fechado quando não há tempo de expediente entre eles. */
    private function sameClosure(?CarbonInterface $x, CarbonInterface $at, BusinessHours $hours): bool
    {
        return $x !== null && $hours->businessSecondsBetween($x, $at) === 0;
    }

    private function lastWarningAt(Ticket $ticket): ?CarbonInterface
    {
        return $ticket->events()->where('type', 'after_hours_reply')->latest('created_at')->first()?->created_at;
    }

    /** Fala do fluxo (automação): `BOT` com `auto_reply` falso; o aviso e o encerramento automático são `auto_reply` verdadeiro. */
    private function lastFlowMessageAt(Ticket $ticket): ?CarbonInterface
    {
        return Message::query()->where('ticket_id', $ticket->id)
            ->where('direction', MessageDirection::OUT->value)
            ->where('origin', MessageOrigin::BOT->value)
            ->where('auto_reply', false)
            ->latest('sent_at')->first()?->sent_at;
    }

    private function humanRepliedRecently(Ticket $ticket, CarbonInterface $at): bool
    {
        return Message::query()->where('ticket_id', $ticket->id)
            ->where('direction', MessageDirection::OUT->value)
            ->whereIn('origin', [MessageOrigin::PAINEL->value, MessageOrigin::FORA_DO_PAINEL->value])
            // Resposta que falhou no envio não chegou ao cliente.
            ->where(fn ($q) => $q->whereNull('delivery_status')->orWhere('delivery_status', '!=', DeliveryStatus::FAILED->value))
            ->where('sent_at', '>=', $at->copy()->subSeconds(self::HUMAN_QUIET_SECONDS))
            ->exists();
    }

    private function text(Message $incoming, BusinessHours $hours): string
    {
        $template = SettingStore::get('after_hours_message');

        return $this->fill(is_string($template) ? $template : null, $incoming->sent_at, $hours);
    }

    /** O texto com as variáveis preenchidas; o padrão vale quando o modelo está vazio. Usado também na prévia da tela. */
    public function render(?string $template, CarbonInterface $at): string
    {
        return $this->fill($template, $at, $this->hours);
    }

    private function fill(?string $template, CarbonInterface $at, BusinessHours $hours): string
    {
        $template = $template !== null && trim($template) !== '' ? $template : self::DEFAULT_MESSAGE;

        return str_replace(
            ['{{horario}}', '{{proximo_horario}}'],
            [$hours->summary(), $hours->nextOpeningLabel($at)],
            $template,
        );
    }
}
