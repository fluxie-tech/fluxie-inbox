<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\AgentTyping;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class AgentTypingTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        Queue::fake();
        Http::fake(['*' => Http::response([], 201)]);
        Event::fake([AgentTyping::class]);

        $this->agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->ticket = Ticket::factory()
            ->for(Contact::factory()->create(['wa_id' => '5516997524950@c.us']))
            ->for(Channel::factory()->connected()->create(['waha_session' => 'main']))
            ->create(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->agent->id]);
    }

    private function screen(?User $user = null): Testable
    {
        return Livewire::actingAs($user ?? $this->agent)->test(Inbox::class)->call('select', $this->ticket->id);
    }

    private function assertAnnounced(bool $on, bool $recording): void
    {
        Event::assertDispatched(AgentTyping::class, fn (AgentTyping $e) => $e->ticketId === $this->ticket->id
            && $e->userId === $this->agent->id && $e->on === $on && $e->recording === $recording);
    }

    public function test_digitar_avisa_os_colegas_da_conversa(): void
    {
        $this->screen()->call('typing', true, $this->ticket->id);

        $this->assertAnnounced(true, false);
    }

    public function test_parar_tambem_avisa(): void
    {
        $this->screen()->call('typing', false, $this->ticket->id);

        $this->assertAnnounced(false, false);
    }

    public function test_gravar_audio_avisa_como_gravando(): void
    {
        $this->screen()->call('recording', true, $this->ticket->id);

        $this->assertAnnounced(true, true);
    }

    public function test_quem_nao_pode_responder_nao_gera(): void
    {
        $screen = $this->screen();
        $this->ticket->update(['status' => TicketStatus::ENCERRADO]);

        $screen->call('typing', true, $this->ticket->id)->assertForbidden();

        Event::assertNotDispatched(AgentTyping::class);
    }

    public function test_acima_do_limite_nao_gera(): void
    {
        for ($i = 0; $i < 20; $i++) {
            RateLimiter::hit('presence:'.$this->agent->id, 60);
        }

        $this->screen()->call('typing', true, $this->ticket->id);

        Event::assertNotDispatched(AgentTyping::class);
    }

    public function test_payload_so_tem_ids_e_booleanos(): void
    {
        $event = new AgentTyping(7, 3, true, false);

        $this->assertSame(['ticket_id' => 7, 'user_id' => 3, 'on' => true, 'recording' => false], $event->broadcastWith());
        $this->assertSame('presence-ticket.7', $event->broadcastOn()[0]->name);
        $this->assertSame('agent.typing', $event->broadcastAs());
        $this->assertSame('realtime', $event->broadcastQueue());
    }
}
