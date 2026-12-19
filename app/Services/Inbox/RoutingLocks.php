<?php

declare(strict_types=1);

namespace App\Services\Inbox;

use App\Models\Sector;
use Illuminate\Support\Facades\DB;

/** Travas do banco de quem abre ou encaminha ticket. Só dentro de transação. */
final class RoutingLocks
{
    /**
     * Serializa a abertura de ticket do contato no canal até o fim da transação: duas aberturas simultâneas não disputam o
     * índice único de um aberto por contato e canal. Ingestão, importação, Nova conversa e fusão de lid usam a mesma chave.
     */
    public static function opening(int $contactId, int $channelId): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['ticket:'.$contactId.':'.$channelId]);
    }

    /**
     * Relê o setor com trava de leitura (`FOR SHARE`) para gravar um ticket nele: o `DeleteSector` o trava para escrita, então
     * ou ele espera esta transação ou esta vê o setor já apagado. Nulo se sumiu ou deixou de receber tickets. Só dentro de transação.
     */
    public static function receivingSector(int $id): ?Sector
    {
        $sector = Sector::query()->whereKey($id)->sharedLock()->first();

        return $sector !== null && $sector->status->receivesTickets() ? $sector : null;
    }
}
