<?php

namespace App\Services\Inbox;

use App\Enums\ClosedReason;
use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;

use function assert;

/**
 * O ticket encerrado de importação de uma mensagem: o contato tem vários, separados por pausas de mais de `GAP_HOURS` sem
 * mensagem. A decisão é da própria mensagem (a janela do ticket a alcança ou não), então a importação segue idempotente e
 * retomável; a que fecha o buraco entre dois tickets os funde no mais antigo.
 */
class ImportedTicket
{
    public const GAP_HOURS = 6;

    public function __invoke(Channel $channel, Contact $contact, IncomingMessage $incoming): Ticket
    {
        // Mesmo lock do ticket aberto (`IngestMessage`): mensagens simultâneas do contato não criam tickets em duplicidade.
        RoutingLocks::opening($contact->id, $channel->id);

        $sentAt = $incoming->sentAt;
        $near = Ticket::query()
            ->where('contact_id', $contact->id)
            ->where('channel_id', $channel->id)
            ->where('closed_reason', ClosedReason::IMPORTADO->value)
            ->where('opened_at', '<=', $sentAt->addHours(self::GAP_HOURS))
            ->where('closed_at', '>=', $sentAt->subHours(self::GAP_HOURS))
            ->orderBy('opened_at')
            ->get();

        $ticket = $near->first();

        if ($ticket === null) {
            return Ticket::create([
                'contact_id' => $contact->id,
                'channel_id' => $channel->id,
                'status' => TicketStatus::ENCERRADO,
                'opened_at' => $sentAt,
                'closed_at' => $sentAt,
                'closed_reason' => ClosedReason::IMPORTADO,
            ]);
        }

        // A consulta só traz ticket com `closed_at` preenchido.
        assert($ticket->closed_at !== null);

        foreach ($near->skip(1) as $other) {
            Message::query()->where('ticket_id', $other->id)->update(['ticket_id' => $ticket->id]);
            $ticket->closed_at = $ticket->closed_at->max($other->closed_at);
            $other->delete();
        }

        if ($near->count() > 1) {
            LastInboundMark::forget($ticket->id);
        }

        $ticket->opened_at = $ticket->opened_at->min($sentAt);
        $ticket->closed_at = $ticket->closed_at->max($sentAt);
        $ticket->save();

        return $ticket;
    }
}
