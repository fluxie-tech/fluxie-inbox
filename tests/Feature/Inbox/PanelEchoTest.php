<?php

namespace Tests\Feature\Inbox;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Events\TicketUpdated;
use App\Models\Message;
use App\Models\Ticket;
use App\Services\Inbox\IncomingMessage;
use App\Services\Inbox\PanelEcho;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PanelEchoTest extends TestCase
{
    use RefreshDatabase;

    public function test_adotar_o_eco_avisa_a_tela_do_ticket(): void
    {
        Event::fake([TicketUpdated::class]);
        $ticket = Ticket::factory()->create();
        $pending = Message::factory()->create(['ticket_id' => $ticket->id, 'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'wa_message_id' => null]);
        $echo = new IncomingMessage('ECO1', true, '5516997524950@c.us', 'text', 'Oi', CarbonImmutable::now(), null, null);

        app(PanelEcho::class)->adopt($pending, $echo);

        $this->assertSame('ECO1', $pending->fresh()?->wa_message_id);
        Event::assertDispatched(TicketUpdated::class);
    }
}
