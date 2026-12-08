<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InboxComposerModeTest extends TestCase
{
    use RefreshDatabase;

    private ?Channel $channel = null;

    private function ticketFor(User $owner): Ticket
    {
        return Ticket::factory()->create(['channel_id' => ($this->channel ??= Channel::factory()->create())->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $owner->id]);
    }

    public function test_rodape_tem_o_seletor_de_modo_com_rascunho_sem_atalho(): void
    {
        $me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = $this->ticketFor($me);

        Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id)
            ->assertSeeHtml('data-testid="mode-reply"')
            ->assertSeeHtml('data-testid="mode-note"')
            ->assertSee('Nota privada')
            ->assertSee('Só a equipe vê')
            ->assertSee('Salvar nota')
            ->assertDontSee('Alt+P');
    }

    public function test_trocar_de_ticket_nao_leva_o_texto_do_campo_para_o_outro(): void
    {
        $me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $a = $this->ticketFor($me);
        $b = $this->ticketFor($me);

        Livewire::actingAs($me)->test(Inbox::class)->call('select', $a->id)
            ->set('draft', 'texto do ticket A')
            ->call('select', $a->id)
            ->assertSet('draft', 'texto do ticket A')
            ->call('select', $b->id)
            ->assertSet('draft', '');
    }

    public function test_quem_nao_pode_responder_nao_ve_o_seletor(): void
    {
        $me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $outro = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'status' => TicketStatus::PENDENTE]);

        Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id)
            ->assertDontSeeHtml('data-testid="mode-note"');
        $this->assertNotNull($outro);
    }
}
