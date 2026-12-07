<?php

namespace Tests\Feature\History;

use App\Enums\ClosedReason;
use App\Enums\TagScope;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class InboxClosedTabTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    private Sector $mine;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->create();
        $this->mine = Sector::factory()->create();
        $this->agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->agent->sectors()->attach($this->mine);
    }

    private function closed(string $name, array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create(['name' => $name])->id,
            'status' => TicketStatus::ENCERRADO,
            'closed_at' => now()->subHour(),
            'sector_id' => $this->mine->id,
        ], $override));
    }

    private function inbox(?User $user = null): Testable
    {
        return Livewire::actingAs($user ?? $this->agent)->test(Inbox::class);
    }

    private function queue(): Testable
    {
        return Livewire::actingAs($this->agent)->test(Queue::class);
    }

    public function test_aba_lista_so_os_ultimos_7_dias_e_so_os_visiveis(): void
    {
        $this->closed('Recente Seis', ['closed_at' => now()->subDays(6)]);
        $this->closed('Antigo Oito', ['closed_at' => now()->subDays(8)]);
        $this->closed('Outro Setor', ['sector_id' => Sector::factory()->create()->id]);

        $this->queue()->set('tab', 'encerrados')
            ->assertSee('Recente Seis')
            ->assertDontSee('Antigo Oito')
            ->assertDontSee('Outro Setor');
    }

    public function test_ticket_importado_nao_aparece_na_aba(): void
    {
        $this->closed('Atendido Hoje');
        $this->closed('Historico Importado', ['closed_reason' => ClosedReason::IMPORTADO]);

        $this->queue()->set('tab', 'encerrados')
            ->assertSee('Atendido Hoje')
            ->assertDontSee('Historico Importado');
    }

    public function test_a_aba_limita_a_50_linhas_e_mostra_o_mais_recente_primeiro(): void
    {
        foreach (range(1, 51) as $i) {
            $this->closed('Contato '.$i, ['closed_at' => now()->subMinutes($i)]);
        }

        $closed = $this->queue()->set('tab', 'encerrados')->assertSee('Contato 1')->assertDontSee('Contato 51')->viewData('closed');

        $this->assertCount(50, $closed);
    }

    public function test_as_outras_abas_nao_mostram_encerrados(): void
    {
        $this->closed('Encerrado Fantasma');

        $this->queue()->set('tab', 'todos')->assertDontSee('Encerrado Fantasma');
    }

    public function test_selecionar_encerrado_abre_a_conversa_sem_compositor_e_mostra_motivo_e_resumo(): void
    {
        $ticket = $this->closed('Joaquim', ['close_reason_id' => CloseReason::query()->where('name', 'Resolvido')->value('id'), 'close_summary' => 'Cotacao aprovada pelo socio']);
        Message::factory()->for($ticket)->create(['body' => 'Pode fechar o pedido']);

        $this->queue()->set('tab', 'encerrados')->assertSee('Joaquim');
        $this->inbox()->call('select', $ticket->id)
            ->assertSee('Pode fechar o pedido')
            ->assertSee('Resolvido')
            ->assertSee('Cotacao aprovada pelo socio')
            ->assertViewHas('canReply', false)
            ->assertViewHas('canClose', false);
    }

    public function test_acoes_continuam_negadas_em_encerrado(): void
    {
        $ticket = $this->closed('Joaquim', ['assigned_user_id' => $this->agent->id, 'closed_at' => now()->subHour()]);

        $component = $this->inbox()->call('select', $ticket->id)->call('claim')->assertSet('notice', Str::before($this->agent->name, ' ').' assumiu esta conversa antes de você.');
        $component->set('draft', 'oi')->call('send')->assertForbidden();

        $fresh = $ticket->fresh();
        $this->assertSame(TicketStatus::ENCERRADO, $fresh?->status);
        $this->assertSame(0, Message::query()->count());
    }

    public function test_atendente_nao_seleciona_encerrado_de_outro_setor(): void
    {
        $foreign = $this->closed('Outro Setor', ['sector_id' => Sector::factory()->create()->id]);

        $this->inbox()->call('select', $foreign->id)->assertForbidden();
    }

    public function test_aba_tem_link_para_a_busca_completa(): void
    {
        $this->queue()->set('tab', 'encerrados')->assertSee('Busca completa')->assertSeeHtml('href="'.url('/historico').'"');
    }

    public function test_card_de_encerrado_usa_o_queue_card_sem_consultas_a_mais(): void
    {
        foreach (range(1, 10) as $i) {
            $ticket = $this->closed('Encerrado '.$i, ['closed_reason' => ClosedReason::MANUAL]);
            $ticket->contact->tags()->attach(Tag::factory()->create(['scope' => TagScope::CONTATO]));
        }

        $screen = $this->queue();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $screen->set('tab', 'encerrados');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $html = $screen->html();
        $this->assertSame(10, substr_count($html, 'data-card="closed"'));
        foreach (['closed-card-name', 'closed-card-time', 'card-protocol'] as $testid) {
            $this->assertSame(10, substr_count($html, 'data-testid="'.$testid.'"'), $testid);
        }
        $this->assertSame(10, substr_count($html, 'data-testid="card-status"'));
        $this->assertStringNotContainsString('card-chip-', $html);
        $this->assertStringNotContainsString('card-channel-icon', $html);
        $this->assertStringNotContainsString('card-sla', $html);
        $screen->assertDontSeeHtml('sr-only">Encerrado');
        $this->assertLessThanOrEqual(6, $queries);
    }
}
