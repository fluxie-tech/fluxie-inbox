<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/** O id de mensagem do WhatsApp, do jeito que o WAHA cita. */
final class WaMessageId
{
    /**
     * O WAHA cita o id como `{fromMe}_{chat}_{id}` e o chat varia (`@c.us` ou `@lid`) entre o envio, o eco e o
     * ack. Só o trecho final identifica a mensagem; é ele que fica em `wa_message_id`.
     */
    public static function key(string $waId): string
    {
        return Str::afterLast($waId, '_');
    }
}
