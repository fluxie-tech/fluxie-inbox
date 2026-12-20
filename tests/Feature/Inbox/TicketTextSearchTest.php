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
        yield 'protocolo inteiro' => ['2026-000042', true];
        yield 'começo do protocolo' => ['2026-0000', true];
        yield 'meio do protocolo' => ['6-00004', true];
        yield 'fim do protocolo' => ['000042', true];
        yield 'espaços em volta saem' => ['  2026-000042 ', true];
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

    public function test_termo_vazio_ou_so_espacos_nao_filtra_nem_o_ticket_sem_protocolo(): void
    {
        $channel = Channel::factory()->create()->id;
        $withProtocol = Ticket::factory()->create(['channel_id' => $channel, 'protocol' => '2026-000042']);
        $without = Ticket::factory()->create(['channel_id' => $channel, 'protocol' => null]);

        foreach (['', '   '] as $term) {
            $query = Ticket::query();
            TicketTextSearch::apply($query, $term);

            // Nem chega a pôr condição na consulta.
            $this->assertSame([], $query->getQuery()->wheres);
            $this->assertEqualsCanonicalizing([$withProtocol->id, $without->id], $query->pluck('id')->all());
        }
    }
}
