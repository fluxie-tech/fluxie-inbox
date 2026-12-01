<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A fila de AGUARDANDO sai por quem espera há mais tempo: coalesce(waiting_since, last_inbound_at, opened_at). */
class QueueOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_fila_ordena_pela_espera_mais_antiga_com_coalesce(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $channel = Channel::factory()->connected()->create();

        // Com waiting_since (10 min) e opened_at antigo (2 h): cai no waiting_since, não no opened_at.
        $this->aguardando($channel, 'Ordem Waiting Recente', ['waiting_since' => now()->subMinutes(10), 'opened_at' => now()->subHours(2)]);
        // Sem waiting_since: cai no last_inbound_at (40 min), mesmo com opened_at recente (5 min).
        $this->aguardando($channel, 'Ordem Inbound Medio', ['waiting_since' => null, 'last_inbound_at' => now()->subMinutes(40), 'opened_at' => now()->subMinutes(5)]);
        // Só opened_at (60 min): é o mais antigo da fila.
        $this->aguardando($channel, 'Ordem Opened Antigo', ['waiting_since' => null, 'last_inbound_at' => null, 'opened_at' => now()->subMinutes(60)]);

        Livewire::actingAs($admin)->test(Inbox::class)
            ->assertSeeInOrder(['Ordem Opened Antigo', 'Ordem Inbound Medio', 'Ordem Waiting Recente']);
    }

    /** @param  array<string, mixed>  $overrides */
    private function aguardando(Channel $channel, string $nome, array $overrides): Ticket
    {
        return Ticket::factory()->for($channel)->create(array_replace([
            'contact_id' => Contact::factory()->create(['name' => $nome])->id,
            'status' => TicketStatus::AGUARDANDO,
        ], $overrides));
    }
}
