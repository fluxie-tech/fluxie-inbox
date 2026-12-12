<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\PreviousTicket;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PreviousTicketTest extends TestCase
{
    use RefreshDatabase;

    private const UNAVAILABLE = 'Este atendimento não está disponível';

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->create();
    }

    private function ticket(TicketStatus $status, Sector $sector): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => $status,
            'closed_at' => $status === TicketStatus::ENCERRADO ? now()->subHour() : null,
            'sector_id' => $sector->id,
        ]);
    }

    /** @return array<string, array{UserRole, bool, TicketStatus, bool}> papel, é do setor dele, status, aparece */
    public static function leituras(): array
    {
        return [
            'atendente, encerrado do setor dele' => [UserRole::ATENDENTE, true, TicketStatus::ENCERRADO, true],
            'atendente, encerrado de outro setor' => [UserRole::ATENDENTE, false, TicketStatus::ENCERRADO, false],
            'atendente, ainda aberto' => [UserRole::ATENDENTE, true, TicketStatus::EM_ATENDIMENTO, false],
            'supervisor, encerrado de outro setor' => [UserRole::SUPERVISOR, false, TicketStatus::ENCERRADO, true],
            'admin, encerrado de outro setor' => [UserRole::ADMIN, false, TicketStatus::ENCERRADO, true],
            'admin, ainda aberto' => [UserRole::ADMIN, false, TicketStatus::PENDENTE, false],
        ];
    }

    #[DataProvider('leituras')]
    public function test_so_recebe_o_atendimento_que_a_pessoa_le_no_historico(UserRole $role, bool $ownSector, TicketStatus $status, bool $appears): void
    {
        $mine = Sector::factory()->create();
        $user = User::factory()->create(['role' => $role]);
        $user->sectors()->attach($mine);
        $ticket = $this->ticket($status, $ownSector ? $mine : Sector::factory()->create());

        $component = Livewire::actingAs($user)->test(PreviousTicket::class)->dispatch('previous-ticket', id: $ticket->id);

        $appears
            ? $component->assertSee($ticket->protocol)->assertDontSee(self::UNAVAILABLE)
            : $component->assertSee(self::UNAVAILABLE)->assertDontSee($ticket->protocol);
    }

    public function test_id_inexistente_diz_que_nao_esta_disponivel_sem_erro(): void
    {
        Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(PreviousTicket::class)
            ->dispatch('previous-ticket', id: 999999)
            ->assertOk()
            ->assertSee(self::UNAVAILABLE);
    }

    public function test_fechar_a_folha_solta_o_ticket_lido(): void
    {
        $sector = Sector::factory()->create();
        $user = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $user->sectors()->attach($sector);
        $past = $this->ticket(TicketStatus::ENCERRADO, $sector);

        Livewire::actingAs($user)->test(PreviousTicket::class)
            ->dispatch('previous-ticket', id: $past->id)->assertSee($past->protocol)
            ->call('hide')
            ->assertSet('ticketId', null)
            ->assertDontSee($past->protocol)
            ->assertDontSee(self::UNAVAILABLE);
    }

    public function test_abrir_a_folha_nao_grava_visto_nem_evento_nem_mexe_no_ticket_aberto(): void
    {
        $sector = Sector::factory()->create();
        $user = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $user->sectors()->attach($sector);
        $past = $this->ticket(TicketStatus::ENCERRADO, $sector);
        $current = $this->ticket(TicketStatus::EM_ATENDIMENTO, $sector);
        TicketEvent::create(['ticket_id' => $past->id, 'type' => 'closed', 'payload' => []]);
        $events = TicketEvent::count();

        Livewire::actingAs($user)->test(PreviousTicket::class)->dispatch('previous-ticket', id: $past->id)->assertSee($past->protocol);

        $this->assertNull($past->fresh()->agent_seen_at);
        $this->assertEquals($current->agent_seen_at, $current->fresh()->agent_seen_at);
        $this->assertSame($events, TicketEvent::count());
    }
}
