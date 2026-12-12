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
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * O modal Transferir não tem setor marcado de início quando o atual não recebe tickets (ou não há setor): transferir sem escolher
 * recusa no servidor (o navegador não pode mostrar "Vendas" como escolhido sem o Livewire ter valor). O `panel` é travado.
 */
class InboxPanelSelectsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::ADMIN]);
        Sector::factory()->create(['name' => 'Vendas', 'menu_order' => 1]);
        Sector::factory()->create(['name' => 'Suporte', 'menu_order' => 2]);
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->admin->id,
            'sector_id' => null,
        ]);
    }

    private function open(string $panel): Testable
    {
        return Livewire::actingAs($this->admin)->test(Inbox::class)->call('select', $this->ticket->id)->call('openPanel', $panel);
    }

    public function test_transferir_sem_escolher_recusa_e_o_erro_aparece_uma_vez(): void
    {
        $this->open('transfer')->call('transfer')->assertHasErrors('transferSectorId');

        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $this->ticket->fresh()?->status);
    }

    public function test_painel_forjado_pelo_navegador_e_recusado(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::actingAs($this->admin)->test(Inbox::class)->call('select', $this->ticket->id)->set('panel', 'close');
    }
}
