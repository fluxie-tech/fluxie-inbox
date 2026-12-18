<?php

namespace App\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

use function array_search;

/** Sobe ou desce uma linha de uma lista ordenada por uma coluna de posição (setores, motivos de encerramento). */
trait MovesRows
{
    /**
     * Troca a linha com a vizinha e renumera de 1 a n: a sequência fica contínua mesmo que tenha nascido com saltos.
     * As linhas ficam travadas (FOR UPDATE) durante a troca; id fora da lista ou na ponta não muda nada.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $ordered  a lista inteira, já na ordem de exibição
     */
    protected function moveRow(Builder $ordered, string $positionColumn, int $id, string $direction): void
    {
        DB::transaction(function () use ($ordered, $positionColumn, $id, $direction): void {
            $ids = $ordered->lockForUpdate()->pluck('id')->values()->all();
            $index = array_search($id, $ids);

            if ($index === false) {
                return;
            }

            $target = $direction === 'up' ? $index - 1 : $index + 1;

            if (! isset($ids[$target])) {
                return;
            }

            [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];

            foreach ($ids as $position => $rowId) {
                $ordered->getModel()->newQuery()->whereKey($rowId)->update([$positionColumn => $position + 1]);
            }
        });
    }
}
