<?php

namespace App\Services\Inbox;

use App\Enums\MessageDirection;
use App\Models\Message;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

use function is_numeric;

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
            // As filas `inbound` e `history` gravam a marca: a trava curta evita que o get/put de um rebaixe o do outro.
            Cache::lock("presence-last-in-lock:{$ticketId}", 5)->block(2, function () use ($ticketId, $messageId): void {
                $current = Cache::get(self::key($ticketId));

                // Jobs do mesmo ticket podem terminar fora de ordem: a marca só sobe.
                if (! is_numeric($current) || $messageId > (int) $current) {
                    Cache::put(self::key($ticketId), $messageId, now()->addDay());
                }
            });
        } catch (Throwable $e) {
            Log::warning('Presença (marca do cliente) falhou e foi ignorada', ['erro' => $e->getMessage()]);
            // A marca antiga (menor que a mensagem que falhou) faria o visto seguinte pular mensagens novas do cliente.
            self::forget($ticketId);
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

    /**
     * As últimas mensagens do cliente (com id do WhatsApp) acima de `$seenUpTo`. Marca que não passa do visto: nem consulta o banco.
     *
     * @return Collection<int, Message>
     */
    public static function newerThan(int $ticketId, int $seenUpTo, int $limit): Collection
    {
        $mark = Cache::get(self::key($ticketId));

        if (is_numeric($mark) && (int) $mark <= $seenUpTo) {
            return new Collection;
        }

        return Message::query()
            ->where('ticket_id', $ticketId)
            ->where('direction', MessageDirection::IN->value)
            ->whereNotNull('wa_message_id')
            ->where('id', '>', $seenUpTo)
            ->latest('sent_at')
            ->limit($limit)
            ->get();
    }

    private static function key(int $ticketId): string
    {
        return "presence-last-in:{$ticketId}";
    }
}
