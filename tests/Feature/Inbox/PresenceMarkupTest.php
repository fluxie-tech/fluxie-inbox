<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class PresenceMarkupTest extends TestCase
{
    use RefreshDatabase;

    private function render(TicketStatus $status): Testable
    {
        $agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = Ticket::factory()
            ->for(Contact::factory()->create())
            ->for(Channel::factory()->connected()->create())
            ->create(['status' => $status, 'assigned_user_id' => $agent->id]);

        return Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id);
    }

    public function test_conversa_aberta_tem_o_cabecalho_de_quem_ve_e_a_linha_de_digitando(): void
    {
        $screen = $this->render(TicketStatus::EM_ATENDIMENTO);
        $id = $screen->get('ticketId');

        $screen->assertSeeHtml('data-presence-viewers="'.$id.'"')->assertSeeHtml('data-presence-typing="'.$id.'"');
    }

    public function test_conversa_encerrada_nao_tem_nenhum_dos_dois(): void
    {
        $this->render(TicketStatus::ENCERRADO)->assertDontSeeHtml('data-presence-viewers')->assertDontSeeHtml('data-presence-typing');
    }
}
