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
        Livewire::actingAs($atendente)->test(Index::class)->assertForbidden();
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
            $members = Livewire::actingAs($viewer)->test(Index::class)->viewData('members');

            $this->assertSame(2, $members->firstWhere('id', $maria->id)->serving_count);
            $this->assertNull($members->firstWhere('id', $inativo->id));
        }
    }

    public function test_lista_so_aguardando_e_em_atendimento_com_protocolo_e_contato(): void
    {
        $aguardando = $this->ticket(TicketStatus::AGUARDANDO);
        $atendendo = $this->ticket(TicketStatus::EM_ATENDIMENTO, User::factory()->create());
        $pendente = $this->ticket(TicketStatus::PENDENTE);
        $encerrado = $this->ticket(TicketStatus::ENCERRADO);
        $atendendo->contact->update(['name' => null]);

        $tickets = Livewire::actingAs($this->user(UserRole::SUPERVISOR))->test(Index::class)->viewData('openTickets')->all();

        $this->assertEqualsCanonicalizing([$aguardando->id, $atendendo->id], array_keys($tickets));
        $this->assertSame($aguardando->protocol, $tickets[$aguardando->id]['protocol']);
        $this->assertSame($aguardando->contact->label(), $tickets[$aguardando->id]['contact']);
        $this->assertSame($atendendo->contact->fresh()?->label(), $tickets[$atendendo->id]['contact']);
        $this->assertArrayNotHasKey($pendente->id, $tickets);
        $this->assertArrayNotHasKey($encerrado->id, $tickets);
    }
}
