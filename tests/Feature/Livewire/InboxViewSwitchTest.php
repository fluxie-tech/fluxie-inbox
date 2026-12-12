<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** O seletor de visões da Fila: Todos, Aguardando, Meus e Encerrados, todas à mão. */
class InboxViewSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_quatro_visoes_fixas_com_contagem_so_em_aguardando_e_meus(): void
    {
        $me = User::factory()->create(['role' => UserRole::ADMIN]);
        $channel = Channel::factory()->connected()->create();
        Ticket::factory()->count(2)->for($channel)->create(['status' => TicketStatus::AGUARDANDO]);
        Ticket::factory()->for($channel)->create(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $me->id]);
        Ticket::factory()->for($channel)->create(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subHour()]);

        Livewire::actingAs($me)->test(Queue::class)
            ->assertSeeTextInOrder(['Todos', 'Aguardando', 'Meus', 'Encerrados'])
            ->assertViewHas('tabCounts', fn (array $counts): bool => $counts['aguardando'] === 2 && $counts['meus'] === 1);
    }
}
