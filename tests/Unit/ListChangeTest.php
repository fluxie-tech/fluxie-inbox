<?php

namespace Tests\Unit;

use App\Support\ListChange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function range;

class ListChangeTest extends TestCase
{
    /** @return array<string, array{list<int>, list<int>, int}> */
    public static function listas(): array
    {
        return [
            'nenhuma mudança' => [[1, 2, 3], [1, 2, 3], 0],
            'duas listas vazias' => [[], [], 0],
            'entrou no topo' => [[1, 2, 3], [9, 1, 2, 3], 1],
            'saiu do meio' => [[1, 2, 3], [1, 3], 1],
            'entrou e saiu' => [[1, 2, 3], [1, 3, 9], 2],
            'subiu do fim ao topo conta uma' => [[1, 2, 3, 4], [4, 1, 2, 3], 1],
            'dois cards trocados' => [[1, 2, 3], [2, 1, 3], 1],
            'ordem invertida' => [[1, 2, 3, 4], [4, 3, 2, 1], 3],
            'tudo novo' => [[1, 2], [3, 4], 4],
            'cinco sem mudança' => [[1, 2, 3, 4, 5], [1, 2, 3, 4, 5], 0],
            'cinco com um que desceu' => [[1, 2, 3, 4, 5], [1, 3, 4, 5, 2], 1],
            'oito sem mudança' => [range(1, 8), range(1, 8), 0],
            'card repetido conta como movido' => [[1, 2], [1, 1], 1],
            '21 entradas' => [[], range(1, 21), 21],
        ];
    }

    /**
     * @param  list<int>  $before
     * @param  list<int>  $after
     */
    #[DataProvider('listas')]
    public function test_conta_entrou_saiu_e_trocou_de_posicao(array $before, array $after, int $changes): void
    {
        $this->assertSame($changes, ListChange::count($before, $after));
    }
}
