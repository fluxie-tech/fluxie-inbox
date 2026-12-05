<?php

namespace App\Services\Inbox;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * O id da última mensagem do cliente (com id do WhatsApp) de cada ticket: a marca que o `Presence::markSeen` compara com o último
 * visto enviado para nem consultar o banco. Marca ausente (cache limpo, expirada ou apagada) faz o visto consultar como sempre.
 */
final class LastInboundMark
{
    /** Melhor esforço, como o resto da presença: roda dentro da transação da ingestão e o cache fora do ar não a desfaz. */
    public static function note(int $ticketId, int $messageId): void
    {
        try {
            $current = Cache::get(self::key($ticketId));

            // Jobs do mesmo ticket podem terminar fora de ordem: a marca só sobe.
            if (! is_numeric($current) || $messageId > (int) $current) {
                Cache::put(self::key($ticketId), $messageId, now()->addDay());
            }
        } catch (Throwable $e) {
            Log::warning('Presença (marca do cliente) falhou e foi ignorada', ['erro' => $e->getMessage()]);
        }
    }

    /** Mensagens trocaram de ticket (mescla, importação): sem a marca, o próximo visto consulta o banco. */
    public static function forget(int $ticketId): void
    {
        try {
            Cache::forget(self::key($ticketId));
        } catch (Throwable $e) {
            Log::warning('Presença (marca do cliente) falhou e foi ignorada', ['erro' => $e->getMessage()]);
        }
    }

    private static function key(int $ticketId): string
    {
        return "presence-last-in:{$ticketId}";
    }
}
