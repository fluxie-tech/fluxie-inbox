<?php

namespace Tests\Feature\Inbox;

use App\Actions\Inbox\ClaimTicket;
use App\Actions\Inbox\CloseTicket;
use App\Enums\TicketStatus;
use App\Events\MessageCreated;
use App\Events\MessageStatusChanged;
use App\Events\QuickRepliesChanged;
use App\Events\TicketSeen;
use App\Events\TicketUpdated;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WahaEvent;
use App\Services\Inbox\ApplyAck;
use App\Services\Inbox\IngestMessage;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class BroadcastTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
    }

    private function wahaEvent(string $event, array $payload): WahaEvent
    {
        return WahaEvent::create([
            'waha_event_id' => 'evt_'.uniqid(),
            'channel_id' => $this->channel->id,
            'event' => $event,
            'session' => 'main',
            'payload' => ['event' => $event, 'session' => 'main', 'payload' => $payload],
            'received_at' => now(),
        ]);
    }

    public function test_mensagem_recebida_dispara_message_created_e_ticket_updated(): void
    {
        Event::fake([MessageCreated::class, TicketUpdated::class]);

        app(IngestMessage::class)($this->wahaEvent('message', [
            'id' => 'false_5516997524950@c.us_ABC',
            'from' => '5516997524950@c.us',
            'fromMe' => false,
            'body' => 'Oi',
            'timestamp' => 1_793_000_000,
        ]));

        Event::assertDispatched(MessageCreated::class);
        Event::assertDispatched(TicketUpdated::class);
    }

    public function test_ack_dispara_message_status_changed(): void
    {
        Event::fake([MessageStatusChanged::class]);
        $ticket = Ticket::factory()->for($this->channel)->create();
        Message::factory()->for($ticket)->create(['wa_message_id' => 'W1', 'delivery_status' => 'sent']);

        app(ApplyAck::class)($this->wahaEvent('message.ack', ['id' => 'W1', 'ack' => 3]));

        Event::assertDispatched(MessageStatusChanged::class);
    }

    public function test_status_da_mensagem_nao_consulta_tickets_nem_gera_aviso_de_carga_preguicosa(): void
    {
        Log::spy();
        $ticket = Ticket::factory()->for($this->channel)->create();
        Message::factory()->count(2)->for($ticket)->create();
        $message = Message::query()->get()->firstOrFail();

        DB::enableQueryLog();
        new MessageStatusChanged($message);

        $this->assertSame([], array_values(array_filter(DB::getQueryLog(), fn (array $q): bool => str_contains($q['query'], 'from "tickets"'))));
        Log::shouldNotHaveReceived('warning');
    }

    public function test_assumir_e_encerrar_disparam_ticket_updated(): void
    {
        Event::fake([TicketUpdated::class]);
        $ticket = Ticket::factory()->for($this->channel)->create();
        $user = User::factory()->create();

        (new ClaimTicket)($ticket, $user);
        (new CloseTicket)($ticket, $user);

        Event::assertDispatchedTimes(TicketUpdated::class, 2);
        $this->assertSame(TicketStatus::ENCERRADO, $ticket->status);
    }

    public function test_ticket_seen_vai_so_para_o_canal_da_fila(): void
    {
        $event = new TicketSeen(7);

        $this->assertEquals([new PrivateChannel('inbox')], array_values($event->broadcastOn()));
        $this->assertSame('ticket.seen', $event->broadcastAs());
        $this->assertSame(['ticket_id' => 7, 'message_id' => null, 'type' => 'ticket.seen'], $event->broadcastWith());
    }

    public function test_ticket_seen_nao_volta_para_a_aba_que_abriu(): void
    {
        // O Livewire manda o `X-Socket-ID` do Echo: o evento o guarda e o broadcast pula a aba que abriu a conversa.
        request()->headers->set('X-Socket-ID', '1234.5678');

        $this->assertSame('1234.5678', (new TicketSeen(1))->socket);

        // Só o `TicketSeen` exclui a aba de origem: os outros eventos da inbox seguem para todas.
        $this->assertNull((new TicketUpdated(Ticket::factory()->make(['id' => 1, 'channel_id' => 1, 'contact_id' => 1])))->socket ?? null);
    }

    public function test_quick_replies_changed_vai_para_o_canal_da_fila(): void
    {
        $event = new QuickRepliesChanged;

        $this->assertEquals([new PrivateChannel('inbox')], array_values($event->broadcastOn()));
        $this->assertSame('quick-replies.changed', $event->broadcastAs());
        $this->assertSame([], $event->broadcastWith());
        $this->assertSame('realtime', $event->broadcastQueue());
    }

    public function test_payload_do_evento_nao_contem_texto(): void
    {
        $ticket = Ticket::factory()->for($this->channel)->create(['assigned_user_id' => User::factory()]);
        $message = Message::factory()->for($ticket)->create(['body' => 'segredo do cliente']);

        $event = new MessageCreated($message->load('ticket'));

        $this->assertSame(
            ['ticket_id' => $ticket->id, 'message_id' => $message->id, 'type' => 'message.created', 'direction' => $message->direction->value],
            $event->broadcastWith(),
        );
        $this->assertEquals(
            [new PrivateChannel('inbox'), new PrivateChannel('ticket.'.$ticket->id), new PrivateChannel('users.'.$ticket->assigned_user_id)],
            array_values($event->broadcastOn()),
        );
    }

    public function test_eventos_do_ticket_saem_tambem_no_canal_privado_do_ticket(): void
    {
        $ticket = Ticket::factory()->for($this->channel)->create(['assigned_user_id' => User::factory()]);
        $message = Message::factory()->for($ticket)->create();
        $names = fn ($event): array => array_map(fn ($channel): string => $channel->name, array_values($event->broadcastOn()));

        $this->assertSame(
            ['private-inbox', 'private-ticket.'.$ticket->id, 'private-users.'.$ticket->assigned_user_id],
            $names(new MessageCreated($message->load('ticket'))),
        );
        $this->assertSame(['private-ticket.'.$ticket->id], $names(new MessageStatusChanged($message)));
        $this->assertSame(['private-inbox', 'private-ticket.'.$ticket->id], $names(new TicketUpdated($ticket)));
    }

    public function test_ticket_updated_leva_o_contato_e_nenhum_texto(): void
    {
        $ticket = Ticket::factory()->for($this->channel)->create();

        $this->assertSame(
            ['ticket_id' => $ticket->id, 'message_id' => null, 'type' => 'ticket.updated', 'contact_id' => $ticket->contact_id],
            (new TicketUpdated($ticket))->broadcastWith(),
        );
    }

    public function test_reverb_so_aceita_a_origem_do_app_por_padrao(): void
    {
        $origins = config('reverb.apps.apps.0.allowed_origins');

        $this->assertNotContains('*', $origins);
        $this->assertSame([parse_url((string) config('app.url'), PHP_URL_HOST)], $origins);
    }

    public function test_autorizacao_dos_canais(): void
    {
        // O phpunit usa o broadcaster `null`, que aprova qualquer canal; aqui precisa o driver real.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'k',
            'broadcasting.connections.reverb.secret' => 's',
            'broadcasting.connections.reverb.app_id' => '1',
        ]);
        Broadcast::purge();
        require base_path('routes/channels.php');

        $a = User::factory()->create();
        $b = User::factory()->create();
        $inativo = User::factory()->create(['active' => false]);

        $this->actingAs($a)->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-inbox'])->assertOk()->assertJsonStructure(['auth']);
        $this->actingAs($a)->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-users.'.$a->id])->assertOk();
        $this->actingAs($a)->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-users.'.$b->id])->assertForbidden();
        $this->actingAs($inativo)->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-inbox'])->assertForbidden();
    }
}
