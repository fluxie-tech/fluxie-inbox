<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\History\Index as HistoryIndex;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Transcript;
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

    public function test_conversa_e_historico_seguram_o_canal_do_ticket(): void
    {
        $id = $this->render(TicketStatus::EM_ATENDIMENTO)->get('ticketId');
        $agent = User::query()->where('role', UserRole::ATENDENTE)->firstOrFail();
        Livewire::actingAs($agent)->test(Transcript::class, ['ticketId' => $id])
            ->assertSeeHtml('x-data="ticketChannel('.$id.')"');

        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $closed = Ticket::query()->findOrFail($id);
        $closed->update(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subHour()]);
        Livewire::actingAs($admin)->test(HistoryIndex::class)->call('select', $id)
            ->assertSeeHtml('x-data="ticketChannel('.$id.')"');
    }
}
