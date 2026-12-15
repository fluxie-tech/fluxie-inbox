<?php

namespace Tests\Unit;

use App\Enums\QueueSort;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\QueueOverview;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** O que a Fila decide a partir da lista: onde cai o divisor dos respondidos. */
class QueueOverviewTest extends TestCase
{
    /**
     * @param  list<array{int, bool}>  $rows  `[id, espera resposta]`, na ordem da lista
     * @return Collection<int, Ticket>
     */
    private function tickets(array $rows): Collection
    {
        return collect($rows)->map(fn (array $row): Ticket => (new Ticket)->forceFill(['id' => $row[0], 'waiting_since' => $row[1] ? now() : null]));
    }

    /** @return array<string, array{list<array{int, bool}>, QueueSort, ?int}> */
    public static function divisores(): array
    {
        return [
            'quem espera vem antes dos respondidos' => [[[1, true], [2, true], [3, false], [4, false]], QueueSort::URGENTE, 3],
            'ninguém espera: sem divisor' => [[[1, false], [2, false]], QueueSort::URGENTE, null],
            'todos esperam: sem divisor' => [[[1, true], [2, true]], QueueSort::URGENTE, null],
            'Mais recente nunca tem divisor' => [[[1, true], [2, false]], QueueSort::RECENTE, null],
            'lista vazia' => [[], QueueSort::URGENTE, null],
        ];
    }

    public function test_com_ticket_aberto_nao_ha_resumo_da_fila(): void
    {
        $this->assertNull(QueueOverview::summary(new Ticket, new User, ['aguardando' => 3, 'meus' => 1]));
    }

    /**
     * @param  list<array{int, bool}>  $rows
     */
    #[DataProvider('divisores')]
    public function test_divisor_fica_antes_do_primeiro_respondido(array $rows, QueueSort $sort, ?int $expected): void
    {
        $this->assertSame($expected, QueueOverview::dividerBefore($this->tickets($rows), $sort));
    }
}
