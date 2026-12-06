<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/** Fora da produção, carga preguiçosa (N+1) vira aviso no log, nunca exceção; na produção nada muda. */
final class LazyLoadingWatch
{
    public static function enable(bool $production): void
    {
        Model::preventLazyLoading(! $production);
        Model::handleLazyLoadingViolationUsing(fn (Model $model, string $relation) => Log::warning('Carga preguiçosa (N+1)', ['model' => $model::class, 'relation' => $relation]));
    }
}
