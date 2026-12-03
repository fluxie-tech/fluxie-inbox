<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NoteHighlightTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Ticket} */
    private function mine(): array
    {
        $me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $me->id]);

        return [$me, $ticket];
    }

    public function test_nota_nova_de_colega_chega_com_destaque_e_a_propria_nao(): void
    {
        [$me, $ticket] = $this->mine();
        $old = TicketNote::factory()->for($ticket)->create(['user_id' => User::factory()->create()->id]);

        $component = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertDontSeeHtml('data-new-note');

        $colleague = TicketNote::factory()->for($ticket)->create(['user_id' => User::factory()->create()->id]);
        $own = TicketNote::factory()->for($ticket)->create(['user_id' => $me->id]);

        $component->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $ticket->id])
            ->assertSeeHtml('data-new-note="'.$colleague->id.'"')
            ->assertDontSeeHtml('data-new-note="'.$own->id.'"')
            ->assertDontSeeHtml('data-new-note="'.$old->id.'"');

        // No render seguinte (nada novo) o destaque já foi.
        $component->call('$refresh')->assertDontSeeHtml('data-new-note');
    }
}
