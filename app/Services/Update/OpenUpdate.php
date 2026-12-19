<?php

declare(strict_types=1);

namespace App\Services\Update;

use App\Enums\UpdateStatus;
use App\Models\SystemUpdate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** A atualização do sistema em andamento: uma por vez. */
final class OpenUpdate
{
    /** Chave fixa do `pg_advisory_xact_lock` que serializa o início de atualizações. */
    private const START_LOCK = 7_301_170_001;

    /** A atualização aberta mais recente, se houver. */
    public static function current(): ?SystemUpdate
    {
        return SystemUpdate::query()->whereIn('status', UpdateStatus::openCases())->latest('id')->first();
    }

    /** Cria a atualização em `conferindo`; nulo se já há uma aberta (a trava vale entre processos). */
    public static function start(?User $by, string $from, string $to): ?SystemUpdate
    {
        return DB::transaction(function () use ($by, $from, $to): ?SystemUpdate {
            DB::select('select pg_advisory_xact_lock(?)', [self::START_LOCK]);

            return self::current() !== null ? null : SystemUpdate::query()->create([
                'status' => UpdateStatus::Conferindo,
                'from_version' => $from,
                'to_version' => $to,
                'requested_by' => $by?->id,
                'started_at' => now(),
                'step_at' => now(),
            ]);
        });
    }
}
