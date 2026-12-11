<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Ações do cabeçalho da conversa: marcar "Não fecha sozinho", trava do ticket aberto e corridas. */
class InboxHeaderTest extends TestCase
{
    use RefreshDatabase;

    private function lockTicket(User $owner, array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => (Channel::query()->first() ?? Channel::factory()->create())->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $owner->id,
        ], $override));
    }

    public function test_responsavel_marca_e_desmarca_nao_fecha_sozinho(): void
    {
        $agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = $this->lockTicket($agent);
        $component = Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id);

        $component->call('toggleAutoClosePause', true);
        $this->assertNotNull($ticket->fresh()->auto_close_paused_at);
        $this->assertSame(1, $ticket->events()->where('type', 'auto_close_paused')->count());

        $component->call('toggleAutoClosePause', false);
        $this->assertNull($ticket->fresh()->auto_close_paused_at);
    }

    public function test_ticket_aberto_nao_muda_por_fora(): void
    {
        $a = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'contact_id' => Contact::factory()->create()->id, 'status' => TicketStatus::AGUARDANDO]);
        $b = Ticket::factory()->create(['channel_id' => $a->channel_id, 'contact_id' => Contact::factory()->create()->id, 'status' => TicketStatus::AGUARDANDO]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Inbox::class)->call('select', $a->id)->set('ticketId', $b->id);
    }

    /** @return array<string, array{UserRole, bool, bool, TicketStatus, bool, bool}> */
    public static function quemVeTransferirEEncerrar(): array
    {
        return [
            'dona sem a chave de transferir' => [UserRole::ATENDENTE, true, false, TicketStatus::EM_ATENDIMENTO, false, true],
            'dona com a chave de transferir' => [UserRole::ATENDENTE, true, true, TicketStatus::EM_ATENDIMENTO, true, true],
            'colega do setor' => [UserRole::ATENDENTE, false, true, TicketStatus::EM_ATENDIMENTO, false, false],
            'supervisor numa conversa de outra pessoa' => [UserRole::SUPERVISOR, false, false, TicketStatus::EM_ATENDIMENTO, true, true],
            'admin num ticket encerrado' => [UserRole::ADMIN, false, false, TicketStatus::ENCERRADO, false, false],
        ];
    }

    /** O cabeçalho (botões no desktop, itens do menu ⋮ no celular) só oferece o que a pessoa pode fazer. */
    #[DataProvider('quemVeTransferirEEncerrar')]
    public function test_cabecalho_so_oferece_transferir_e_encerrar_a_quem_pode(UserRole $role, bool $isOwner, bool $hasTransferKey, TicketStatus $status, bool $seesTransfer, bool $seesClose): void
    {
        $sector = Sector::factory()->create();
        $viewer = User::factory()->create(['role' => $role, 'can_transfer' => $hasTransferKey]);
        $viewer->sectors()->attach($sector);
        $owner = $isOwner ? $viewer : User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = $this->lockTicket($owner, ['sector_id' => $sector->id, 'status' => $status, 'closed_at' => $status === TicketStatus::ENCERRADO ? now() : null]);

        $component = Livewire::actingAs($viewer)->test(Inbox::class)->call('select', $ticket->id);

        $seesTransfer ? $component->assertSee('Transferir') : $component->assertDontSee('Transferir');
        $seesClose ? $component->assertSee('Encerrar') : $component->assertDontSee('Encerrar');
    }

    public function test_voltar_para_a_lista_fecha_a_conversa(): void
    {
        $a = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'contact_id' => Contact::factory()->create()->id, 'status' => TicketStatus::AGUARDANDO]);

        Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Inbox::class)->call('select', $a->id)
            ->call('deselect')->assertSet('ticketId', null);
    }

    public function test_quem_nao_e_o_responsavel_nao_marca_o_ticket(): void
    {
        $sector = Sector::factory()->create();
        $ticket = $this->lockTicket(User::factory()->create(['role' => UserRole::ATENDENTE]), ['sector_id' => $sector->id]);
        $other = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $other->sectors()->attach($sector);

        Livewire::actingAs($other)->test(Inbox::class)->call('select', $ticket->id)->call('toggleAutoClosePause', true)->assertForbidden();

        $this->assertNull($ticket->fresh()->auto_close_paused_at);
    }

    public function test_tela_velha_pedindo_o_estado_que_ja_vale_nao_desfaz_a_marca_e_recebe_o_aviso(): void
    {
        $agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = $this->lockTicket($agent);
        $first = Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id);
        $stale = Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id);

        $first->call('toggleAutoClosePause', true);
        $stale->call('toggleAutoClosePause', true)->assertSet('notice', 'Outra pessoa já tinha mudado esta opção.');

        $this->assertNotNull($ticket->fresh()->auto_close_paused_at);
        $this->assertSame(1, $ticket->events()->where('type', 'auto_close_paused')->count());
    }

    public function test_ticket_encerrado_no_meio_mostra_o_aviso_de_encerrado_e_nao_o_403(): void
    {
        $agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = $this->lockTicket($agent);
        $component = Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id);
        $ticket->forceFill(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()])->save();

        $component->call('toggleAutoClosePause', true)
            ->assertOk()
            ->assertSet('notice', 'Este ticket já foi encerrado por outra pessoa.');

        $this->assertNull($ticket->fresh()->auto_close_paused_at);
    }
}
