<?php

namespace App\Services\Inbox;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Models\Message;
use Illuminate\Database\Eloquent\Builder;

/**
 * Recolhe o envio que ficou "Enviando" sem ninguém cuidando dele (job que morreu ou sumiu da fila). Pode ter saído, então
 * vira falha "sem resposta": o atendente confere no celular do cliente e só então reenvia.
 */
class OutboxRecovery
{
    /** Um envio normal leva segundos; passado isto, ninguém mais está cuidando da linha. */
    public const STUCK_AFTER_MINUTES = 10;

    public function __construct(private readonly OutboundStatus $status) {}

    /**
     * Marca como "sem resposta" as linhas do painel que ainda não têm id nem estado.
     *
     * @param  Builder<Message>  $query
     */
    public function markUnknown(Builder $query): void
    {
        $query->whereNull('wa_message_id')->whereNull('delivery_status')->eachById(fn (Message $message) => $this->status->fail($message, SendFailure::UNKNOWN));
    }

    public function recoverStuck(): void
    {
        $this->markUnknown(Message::query()
            ->where('direction', MessageDirection::OUT->value)
            ->where('origin', MessageOrigin::PAINEL->value)
            ->where('updated_at', '<', now()->subMinutes(self::STUCK_AFTER_MINUTES)));
    }
}
