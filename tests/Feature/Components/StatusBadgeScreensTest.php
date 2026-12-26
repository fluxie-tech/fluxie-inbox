<?php

namespace Tests\Feature\Components;

use App\Enums\TicketStatus;
use App\Livewire\Contacts\ContactCard;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

use function array_replace;

/** O selo de estado e o de motivo no cartão compacto do contato. */
class StatusBadgeScreensTest extends TestCase
{
    use RefreshDatabase;

    private function ticket(TicketStatus $status, array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => (Channel::query()->first() ?? Channel::factory()->create())->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => $status,
            'closed_at' => $status === TicketStatus::ENCERRADO ? now() : null,
        ], $override));
    }

    public function test_cartao_do_contato_mostra_o_status_dos_anteriores(): void
    {
        $current = $this->ticket(TicketStatus::EM_ATENDIMENTO);
        // O banco só permite um ticket aberto por contato e canal: o anterior é um encerrado com desfecho.
        $this->ticket(TicketStatus::ENCERRADO, ['contact_id' => $current->contact_id, 'close_reason_id' => CloseReason::query()->where('name', 'Resolvido')->value('id')]);

        Livewire::actingAs(User::factory()->admin()->create())->test(ContactCard::class, ['contactId' => $current->contact_id, 'compact' => true, 'currentTicketId' => $current->id])
            ->assertSeeText('Encerrado')
            ->assertSeeText('Resolvido');
    }
}
