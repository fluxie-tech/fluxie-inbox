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
use Livewire\Livewire;
use Tests\TestCase;

/** Na aba Todos: Aguardando, Em atendimento e, recolhida no fim, Na automação. */
class InboxSectionOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_secoes_da_fila_na_ordem_aguardando_em_atendimento_e_na_automacao(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $channel = Channel::factory()->connected()->create();

        Ticket::factory()->for($channel)->create(['contact_id' => Contact::factory()->create(['name' => 'Secao Espera'])->id, 'status' => TicketStatus::AGUARDANDO, 'waiting_since' => now()->subMinutes(5)]);
        Ticket::factory()->for($channel)->create(['contact_id' => Contact::factory()->create(['name' => 'Secao Atendendo'])->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $admin->id, 'waiting_since' => null]);
        Ticket::factory()->for($channel)->create(['contact_id' => Contact::factory()->create(['name' => 'Secao Automacao'])->id, 'status' => TicketStatus::PENDENTE]);

        $html = Livewire::actingAs($admin)->test(Inbox::class)->set('tab', 'todos')->html();

        // Posição no HTML renderizado (o assertSeeInOrder compara com o JSON do Livewire, que escapa · e ã).
        $posicoes = array_map(fn (string $titulo): int|false => strpos($html, $titulo), ['Aguardando ·', 'Em atendimento ·', 'Na automação ·']);
        $this->assertNotContains(false, $posicoes, 'falta um título de seção');
        $ordenadas = $posicoes;
        sort($ordenadas);
        $this->assertSame($ordenadas, $posicoes, 'seções fora de ordem');

        preg_match('/<details[^>]*data-testid="queue-bot-section"[^>]*>/', $html, $m);
        $this->assertNotEmpty($m, 'seção "Na automação" ausente');
        $this->assertDoesNotMatchRegularExpression('/\sopen[\s>]/', $m[0], 'a seção da automação deveria vir recolhida');
    }
}
