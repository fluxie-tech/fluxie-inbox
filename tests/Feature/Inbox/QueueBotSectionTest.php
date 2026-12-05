<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class QueueBotSectionTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $pending;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $this->pending = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create(['name' => 'Zeferino Pendente'])->id,
            'status' => TicketStatus::PENDENTE,
        ]);
    }

    private function inbox(): Testable
    {
        return Livewire::actingAs($this->me)->test(Queue::class);
    }

    private function sectionTag(Testable $component): string
    {
        preg_match('/<details[^>]*data-testid="queue-bot-section"[^>]*>/', $component->html(), $m);
        $this->assertNotEmpty($m, 'seção "Na automação" ausente');

        return $m[0];
    }

    public function test_secao_da_automacao_comeca_fechada(): void
    {
        $this->assertDoesNotMatchRegularExpression('/\sopen[\s>]/', $this->sectionTag($this->inbox()));
    }

    public function test_secao_da_automacao_abre_quando_ha_busca(): void
    {
        $this->assertMatchesRegularExpression('/\sopen[\s>]/', $this->sectionTag($this->inbox()->set('search', 'Zeferino')));
    }

    public function test_secao_da_automacao_abre_quando_o_ticket_selecionado_esta_nela(): void
    {
        $this->assertMatchesRegularExpression('/\sopen[\s>]/', $this->sectionTag(Livewire::actingAs($this->me)->test(Queue::class, ['openTicketId' => $this->pending->id])));
    }
}
