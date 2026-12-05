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

    public function test_contagem_atualiza_ao_redesenhar_pelo_refresh(): void
    {
        $maria = User::factory()->create(['name' => 'Maria Souza']);
        $page = Livewire::actingAs($this->user(UserRole::SUPERVISOR))->test(Index::class)->assertSee('0 em atendimento');

        $this->ticket(TicketStatus::EM_ATENDIMENTO, $maria);
        // O navegador pede o redesenho pelo `$refresh` (com freio), não por um ouvinte do servidor.
        $page->call('$refresh')->assertSee('1 em atendimento');
    }

    public function test_equipe_nao_ouve_ticket_updated_no_servidor(): void
    {
        $page = Livewire::actingAs($this->user(UserRole::SUPERVISOR))->test(Index::class);

        $this->assertNotContains('echo-private:inbox,.ticket.updated', $page->effects['listeners'] ?? []);
        $this->assertContains('realtime-reconnected', $page->effects['listeners'] ?? []);
    }

    public function test_equipe_nao_assina_canal_por_conversa(): void
    {
        $aguardando = $this->ticket(TicketStatus::AGUARDANDO);
        $atendendo = $this->ticket(TicketStatus::EM_ATENDIMENTO, User::factory()->create());
        $pendente = $this->ticket(TicketStatus::PENDENTE);
        $encerrado = $this->ticket(TicketStatus::ENCERRADO);

        $page = Livewire::actingAs($this->user(UserRole::SUPERVISOR))->test(Index::class)
            ->assertDontSeeHtml('ticketViewers(');

        $html = $page->html();
        $this->assertMatchesRegularExpression('/data-team-tickets="([^"]*)"/', $html);
        preg_match('/data-team-tickets="([^"]*)"/', $html, $m);
        $tickets = json_decode(html_entity_decode($m[1]), true);

        $this->assertEqualsCanonicalizing([(string) $aguardando->id, (string) $atendendo->id], array_keys($tickets));
        $this->assertSame($aguardando->protocol, $tickets[$aguardando->id]['protocol']);
        $this->assertSame($aguardando->contact->label(), $tickets[$aguardando->id]['contact']);
        $this->assertArrayNotHasKey($pendente->id, $tickets);
        $this->assertArrayNotHasKey($encerrado->id, $tickets);
    }
}
