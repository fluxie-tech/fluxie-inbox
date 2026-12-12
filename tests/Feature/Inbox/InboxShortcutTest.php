<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Atalhos E e A da Fila: o navegador manda `ticket-shortcut` e o servidor confere a política antes de agir. */
class InboxShortcutTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Sector $sector;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sector = Sector::factory()->create();
        $this->me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->me->sectors()->attach($this->sector);
    }

    /** @param  array<string, mixed>  $attributes */
    private function ticket(array $attributes = []): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => $attributes['channel_id'] ?? Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'sector_id' => $this->sector->id,
            'status' => TicketStatus::AGUARDANDO,
            'assigned_user_id' => null,
            ...$attributes,
        ]);
    }

    public function test_e_na_conversa_da_dona_abre_o_painel_de_encerrar(): void
    {
        $ticket = $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $ticket->id)
            ->call('shortcut', 'close')
            ->assertSet('panel', 'close')
            ->assertDispatched('modal-show', name: 'close');
    }

    public function test_a_em_conversa_sem_dono_do_setor_assume_para_quem_apertou(): void
    {
        $ticket = $this->ticket();

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $ticket->id)
            ->call('shortcut', 'claim');

        $this->assertSame($this->me->id, $ticket->fresh()->assigned_user_id);
    }

    public function test_a_em_conversa_de_outro_nao_muda_nada_nem_avisa(): void
    {
        $other = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $other->sectors()->attach($this->sector);
        $ticket = $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $other->id]);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $ticket->id)
            ->call('shortcut', 'claim')
            ->assertOk()
            ->assertSet('notice', null);

        $this->assertSame($other->id, $ticket->fresh()->assigned_user_id);
    }

    /** @return array<string, array{string}> */
    public static function ignored(): array
    {
        return [
            'encerrar conversa de outro atendente' => ['other'],
            'encerrar conversa encerrada' => ['closed'],
            'ação desconhecida' => ['unknown'],
            'ticket do pedido não é o aberto' => ['stale'],
        ];
    }

    #[DataProvider('ignored')]
    public function test_pedido_que_a_politica_nega_ou_desconhecido_nao_faz_nada(string $case): void
    {
        $other = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $other->sectors()->attach($this->sector);
        $ticket = match ($case) {
            'other' => $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $other->id]),
            'closed' => $this->ticket(['status' => TicketStatus::ENCERRADO, 'assigned_user_id' => $this->me->id, 'closed_at' => now()]),
            'stale' => $this->ticket(),
            default => $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]),
        };

        // O pedido da paleta leva o id do ticket que ela mostrou; se a conversa aberta mudou no meio, nada acontece.
        $shown = $case === 'stale' ? $this->ticket(['channel_id' => $ticket->channel_id])->id : null;

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $ticket->id)
            ->call('shortcut', $case === 'unknown' ? 'delete' : ($case === 'stale' ? 'claim' : 'close'), $shown)
            ->assertOk()
            ->assertSet('panel', null)
            ->assertNotDispatched('modal-show');

        $this->assertSame($ticket->assigned_user_id, $ticket->fresh()->assigned_user_id);
    }

    /** @return array<string, array{bool}> */
    public static function preferencias(): array
    {
        return ['ligados' => [true], 'desligados na conta' => [false]];
    }

    #[DataProvider('preferencias')]
    public function test_a_fila_so_recebe_os_atalhos_se_a_conta_os_deixa_ligados(bool $on): void
    {
        $this->me->forceFill(['keyboard_shortcuts' => $on])->save();

        Livewire::actingAs($this->me)->test(Inbox::class)->assertViewHas('shortcuts', $on);
    }

    public function test_sem_ticket_aberto_os_atalhos_nao_fazem_nada(): void
    {
        $ticket = $this->ticket();

        Livewire::actingAs($this->me)->test(Inbox::class)
            ->call('shortcut', 'claim')
            ->call('shortcut', 'close')
            ->assertSet('panel', null);

        $this->assertNull($ticket->fresh()->assigned_user_id);
    }
}
