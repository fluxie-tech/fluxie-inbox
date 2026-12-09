<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** Quando a conversa (`Inbox`) se redesenha: só com evento dela; o resto é da Fila. */
class InboxRenderRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::ADMIN]);
    }

    /** @param  array<string, mixed>  $override */
    private function ticket(array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => Channel::query()->firstOrCreate(['waha_session' => 'main'], ['name' => 'WhatsApp'])->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::AGUARDANDO,
            'waiting_since' => now()->subMinutes(5),
        ], $override));
    }

    private function screen(?Ticket $open = null): Testable
    {
        $screen = Livewire::actingAs($this->admin)->test(Inbox::class);

        return $open === null ? $screen : $screen->call('select', $open->id);
    }

    public function test_sem_ticket_aberto_o_resumo_acompanha_o_evento(): void
    {
        $screen = $this->screen();
        $this->ticket();

        // O filtro do websocket fica no navegador (resources/js/inbox-events.js): o que chega ao servidor é o `$refresh`.
        $this->ticket();
        $screen->call('$refresh');

        $this->assertMatchesRegularExpression('/data-testid="summary-waiting"[^>]*>\s*2\s*</', $screen->html());
    }
}
