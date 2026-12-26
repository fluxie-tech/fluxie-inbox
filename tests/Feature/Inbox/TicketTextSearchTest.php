<?php

namespace Tests\Feature\Inbox;

use App\Models\Channel;
use App\Models\Ticket;
use App\Services\Inbox\TicketTextSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A busca de texto da Fila e do Histórico pelo protocolo (a do contato tem o próprio teste). */
class TicketTextSearchTest extends TestCase
{
    use RefreshDatabase;

    /** @return iterable<string, array{string, bool}> */
    public static function termos(): iterable
    {
        yield 'meio do protocolo, com espaços em volta' => ['  6-00004 ', true];
        yield 'outro número' => ['2026-000043', false];
    }

    #[DataProvider('termos')]
    public function test_acha_o_ticket_pelo_pedaco_do_protocolo(string $term, bool $found): void
    {
        $ticket = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'protocol' => '2026-000042']);

        $query = Ticket::query();
        TicketTextSearch::apply($query, $term);

        $this->assertSame($found ? [$ticket->id] : [], $query->pluck('id')->all());
    }
}
