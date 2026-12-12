<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/** O envio relê o ticket aberto: sumiu = 404; saiu do que o usuário vê = aviso na tela e nada gravado. */
class ReadableTicketTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
    }

    public function test_ticket_apagado_no_meio_do_caminho_responde_404(): void
    {
        $inbox = Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id);

        $this->ticket->delete();

        $inbox->set('draft', 'oi')->call('send', null, false, 'k-1')->assertNotFound();
    }

    public function test_ticket_que_saiu_do_que_o_usuario_ve_mostra_o_aviso_e_nada_sai(): void
    {
        $inbox = Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id);

        $this->ticket->update(['assigned_user_id' => User::factory()->create(['role' => UserRole::ATENDENTE])->id]);

        $inbox->set('draft', 'oi')->call('send', null, false, 'k-1')
            ->assertSet('notice', 'Esta conversa não está mais disponível para você.');

        $this->assertSame(0, Message::query()->count());
    }
}
