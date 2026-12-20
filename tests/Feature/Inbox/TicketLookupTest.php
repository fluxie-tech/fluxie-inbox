<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\TicketLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

use function range;

/** As leituras de ticket da tela de atendimento: o que vem junto e o que o navegador pode pedir. */
class TicketLookupTest extends TestCase
{
    use RefreshDatabase;

    public function test_detalhado_ja_traz_as_relacoes_que_a_tela_mostra(): void
    {
        $ticket = Ticket::factory()->create();
        $found = app(TicketLookup::class)->detailed(User::factory()->admin()->create(), $ticket->id);

        DB::enableQueryLog();
        foreach (['contact', 'channel', 'assignee', 'sector', 'tags'] as $relation) {
            $found?->{$relation};
        }

        $this->assertSame([], DB::getQueryLog());
        $this->assertSame($ticket->id, $found?->id);
        $this->assertNull(app(TicketLookup::class)->detailed(User::factory()->admin()->create(), null));
    }

    public function test_anterior_traz_id_e_protocolo_e_nada_sem_id(): void
    {
        $ticket = Ticket::factory()->create(['protocol' => '2026-000007']);
        $lookup = app(TicketLookup::class);
        $admin = User::factory()->admin()->create();

        $previous = $lookup->previous($admin, $ticket->id);

        $this->assertSame([$ticket->id, '2026-000007'], [$previous?->id, $previous?->protocol]);
        $this->assertNull($lookup->previous($admin, null));
    }

    public function test_rascunhos_encerrados_olha_so_os_200_primeiros_ids_inteiros(): void
    {
        $admin = User::factory()->admin()->create();
        $channel = Channel::factory()->create()->id;
        $inside = Ticket::factory()->create(['channel_id' => $channel, 'status' => TicketStatus::ENCERRADO]);
        $outside = Ticket::factory()->create(['channel_id' => $channel, 'status' => TicketStatus::ENCERRADO]);
        $open = Ticket::factory()->create(['channel_id' => $channel, 'status' => TicketStatus::EM_ATENDIMENTO]);
        $filler = range(900_001, 900_199);

        // O de dentro é o 200º; o de fora, o 201º. Texto e id que não existe não quebram nem entram.
        $this->assertSame([$inside->id], app(TicketLookup::class)->closedAmong($admin, [...$filler, $inside->id, $outside->id]));
        $this->assertSame([$inside->id], app(TicketLookup::class)->closedAmong($admin, ['abc', -4, 0, $open->id, $inside->id]));
    }
}
