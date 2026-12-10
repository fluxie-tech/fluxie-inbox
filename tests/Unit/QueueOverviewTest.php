<?php

namespace Tests\Unit;

use App\Enums\QueueSort;
use App\Models\Ticket;
use App\Services\Inbox\QueueOverview;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** O que a Fila decide a partir da lista: onde cai o divisor dos respondidos e quando o grupo "Na automação" abre. */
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

    /**
     * @param  list<array{int, bool}>  $rows
     */
    #[DataProvider('divisores')]
    public function test_divisor_fica_antes_do_primeiro_respondido(array $rows, QueueSort $sort, ?int $expected): void
    {
        $this->assertSame($expected, QueueOverview::dividerBefore($this->tickets($rows), $sort));
    }

    /** @return array<string, array{string, ?int, bool}> */
    public static function grupos(): array
    {
        return [
            'sem busca e sem ticket aberto: fechado' => ['', null, false],
            'com busca: aberto' => ['Zeferino', null, true],
            'busca só com espaços: fechado' => ['   ', null, false],
            'ticket aberto dentro do grupo: aberto' => ['', 10, true],
            'ticket aberto fora do grupo: fechado' => ['', 99, false],
        ];
    }

    #[DataProvider('grupos')]
    public function test_grupo_da_automacao_abre_com_busca_ou_com_ticket_aberto_dentro(string $search, ?int $openTicketId, bool $expected): void
    {
        $pending = $this->tickets([[10, false], [11, false]]);

        $this->assertSame($expected, QueueOverview::botGroupOpen($pending, $search, $openTicketId));
    }
}
