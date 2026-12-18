<?php

namespace Tests\Feature\History;

use App\Enums\ClosedReason;
use App\Enums\TagScope;
use App\Enums\TicketStatus;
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
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

use function array_replace;
use function count;
use function range;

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
        $this->agent = User::factory()->create();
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

    public function test_evento_de_atualizacao_na_aba_mostra_o_chamado_encerrado_depois(): void
    {
        $this->closed('Ja Encerrado');

        $queue = $this->queue()->set('tab', 'encerrados')->dispatch('contact-saved')->assertSee('Ja Encerrado')->assertDontSee('Encerrado Agora');

        $this->closed('Encerrado Agora');

        $queue->dispatch('contact-saved')->assertSee('Encerrado Agora');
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

        $component = $this->inbox()->call('select', $ticket->id)->call('claim')->assertNotDispatched('queue-reveal');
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
        $this->queue()->set('tab', 'encerrados')->assertSee('Busca completa')->assertSee(url('/historico'), false);
    }

    /** O card de encerrado mostra nome e protocolo e não lê etiquetas nem outras relações por ticket: as consultas não crescem com a lista. */
    public function test_card_de_encerrado_mostra_nome_e_protocolo_sem_consultas_por_ticket(): void
    {
        $count = function (int $tickets): int {
            Ticket::query()->delete();
            $last = null;
            foreach (range(1, $tickets) as $i) {
                $last = $this->closed('Encerrado '.$i, ['closed_reason' => ClosedReason::MANUAL]);
                $last->contact->tags()->attach(Tag::factory()->create(['scope' => TagScope::CONTATO]));
            }

            $screen = $this->queue();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $screen->set('tab', 'encerrados');
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            $screen->assertSee('Encerrado '.$tickets)->assertSee($last->protocol);

            return $queries;
        };

        $this->assertSame($count(2), $count(10));
    }
}
