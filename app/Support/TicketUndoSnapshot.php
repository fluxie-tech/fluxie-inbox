<?php

namespace App\Support;

use App\Models\Message;
use App\Models\Ticket;

/**
 * O estado de antes de transferir, reatribuir ou encerrar, para o "Desfazer": só as colunas que a ação muda mais a última mensagem
 * do par contato e canal (uma mensagem nova depois impede desfazer). Chamar com a linha travada da transação.
 */
final class TicketUndoSnapshot
{
    /** @return array<string, mixed> */
    public static function of(Ticket $ticket, bool $closing = false): array
    {
        $before = [
            'status' => $ticket->status->value,
            'sector_id' => $ticket->sector_id,
            'assigned_user_id' => $ticket->assigned_user_id,
            'last_message_id' => Message::query()->where('contact_id', $ticket->contact_id)->where('channel_id', $ticket->channel_id)->max('id'),
        ];

        return $closing ? [...$before,
            'closed_at' => $ticket->closed_at?->toIso8601String(),
            'closed_reason' => $ticket->closed_reason?->value,
            'close_reason_id' => $ticket->close_reason_id,
            'close_summary' => $ticket->close_summary,
            'auto_close_paused_at' => $ticket->auto_close_paused_at?->toIso8601String(),
        ] : $before;
    }
}
