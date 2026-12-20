<?php

namespace Tests\Feature\Inbox;

use App\Enums\SectorStatus;
use App\Models\Sector;
use App\Models\Ticket;
use App\Services\Inbox\QueueOverview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_map;

/** O setor no card só ajuda com dois setores recebendo tickets e uma lista que os mistura. */
class QueueSectorChipTest extends TestCase
{
    use RefreshDatabase;

    /** @return iterable<string, array{list<SectorStatus>, list<int>, bool}> */
    public static function cenarios(): iterable
    {
        yield 'lista mistura dois setores que recebem' => [[SectorStatus::ATIVO, SectorStatus::FORA_DO_MENU], [0, 1], true];
        yield 'lista mistura, mas um setor não recebe mais' => [[SectorStatus::ATIVO, SectorStatus::DESATIVADO], [0, 1], false];
        yield 'dois recebem, mas a lista só tem um' => [[SectorStatus::ATIVO, SectorStatus::ATIVO], [0, 0], false];
        yield 'um setor só' => [[SectorStatus::ATIVO], [0, 0], false];
    }

    /**
     * @param  list<SectorStatus>  $statuses  um setor por item
     * @param  list<int>  $cards  o setor (índice em $statuses) de cada card da lista
     */
    #[DataProvider('cenarios')]
    public function test_mostra_o_setor_so_quando_ajuda(array $statuses, array $cards, bool $expected): void
    {
        $sectors = array_map(fn (SectorStatus $status): Sector => Sector::factory()->create(['status' => $status]), $statuses);
        $list = collect($cards)->map(fn (int $index): Ticket => (new Ticket)->forceFill(['sector_id' => $sectors[$index]->id]));

        $this->assertSame($expected, QueueOverview::showSector($list));
    }
}
