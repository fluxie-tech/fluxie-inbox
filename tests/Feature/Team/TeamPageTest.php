<?php

namespace Tests\Feature\Team;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Team\Index;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TeamPageTest extends TestCase
{
    use RefreshDatabase;

    private ?Channel $channel = null;

    private function user(UserRole $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function ticket(TicketStatus $status, ?User $assignee = null): Ticket
    {
        return Ticket::factory()->for($this->channel ??= Channel::factory()->create())->create(['status' => $status, 'assigned_user_id' => $assignee?->id]);
    }

    public function test_atendente_nao_ve_a_tela(): void
    {
        $atendente = $this->user(UserRole::ATENDENTE);

        $this->actingAs($atendente)->get(route('team'))->assertForbidden();
        $this->actingAs($atendente)->get(route('inbox'))->assertDontSee('href="'.route('team').'"', false);
        Livewire::actingAs($atendente)->test(Index::class)->assertForbidden();
    }

    public function test_item_equipe_no_menu_do_supervisor_e_do_admin(): void
    {
        foreach ([UserRole::SUPERVISOR, UserRole::ADMIN] as $role) {
            $this->actingAs($this->user($role))->get(route('team'))->assertOk()->assertSee('href="'.route('team').'"', false);
            $this->actingAs($this->user($role))->get(route('inbox'))->assertSee('href="'.route('team').'"', false);
        }
    }

    public function test_supervisor_e_admin_veem_todos_os_ativos(): void
    {
        $admin = $this->user(UserRole::ADMIN);
        $maria = User::factory()->create(['name' => 'Maria Souza']);
        $inativo = User::factory()->create(['name' => 'Zé Inativo', 'active' => false]);
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $maria);
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $maria);
        $this->ticket(TicketStatus::ENCERRADO, $maria);

        foreach ([$admin, $this->user(UserRole::SUPERVISOR)] as $viewer) {
            Livewire::actingAs($viewer)->test(Index::class)
                ->assertSee('Maria Souza')
                ->assertSee('2 em atendimento')
                ->assertDontSee($inativo->name);
        }
    }

    public function test_contagem_atualiza_com_ticket_updated(): void
    {
        $maria = User::factory()->create(['name' => 'Maria Souza']);
        $page = Livewire::actingAs($this->user(UserRole::SUPERVISOR))->test(Index::class)->assertSee('0 em atendimento');

        $this->ticket(TicketStatus::EM_ATENDIMENTO, $maria);
        $page->dispatch('echo-private:inbox,.ticket.updated')->assertSee('1 em atendimento');
    }

    public function test_assina_so_conversas_aguardando_e_em_atendimento(): void
    {
        $aguardando = $this->ticket(TicketStatus::AGUARDANDO);
        $atendendo = $this->ticket(TicketStatus::EM_ATENDIMENTO, User::factory()->create());
        $pendente = $this->ticket(TicketStatus::PENDENTE);
        $encerrado = $this->ticket(TicketStatus::ENCERRADO);

        Livewire::actingAs($this->user(UserRole::SUPERVISOR))->test(Index::class)
            ->assertSeeHtml('data-team-watch="'.$aguardando->id.'"')
            ->assertSeeHtml('data-team-watch="'.$atendendo->id.'"')
            ->assertDontSeeHtml('data-team-watch="'.$pendente->id.'"')
            ->assertDontSeeHtml('data-team-watch="'.$encerrado->id.'"');
    }
}
