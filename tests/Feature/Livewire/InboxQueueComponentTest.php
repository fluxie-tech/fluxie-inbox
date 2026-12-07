<?php

namespace Tests\Feature\Livewire;

use App\Actions\Inbox\MarkTicketSeenByAgent;
use App\Enums\MessageDirection;
use App\Enums\QueueDensity;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\ClientPresence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class InboxQueueComponentTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create(['role' => UserRole::ADMIN]);
    }

    private function ticket(string $name, TicketStatus $status = TicketStatus::AGUARDANDO): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => Channel::query()->firstOrCreate(['waha_session' => 'main'], ['name' => 'WhatsApp'])->id,
            'contact_id' => Contact::factory()->create(['name' => $name])->id,
            'status' => $status,
        ]);
    }

    private function queue(array $params = []): Testable
    {
        return Livewire::actingAs($this->me)->test(Queue::class, $params);
    }

    public function test_clicar_num_card_nao_redesenha_a_fila(): void
    {
        $aberto = $this->ticket('Alice Aberta');
        $this->ticket('Beto Outro');

        $html = Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $aberto->id)->html();

        $this->assertStringNotContainsString('data-testid="queue-search-field"', $html);
        $this->assertStringNotContainsString('Beto Outro', $html);
        $this->queue(['openTicketId' => $aberto->id])->assertSee('Alice Aberta')->assertSee('Beto Outro');
    }

    /** Aberta por `?ticket=ID`, a Fila já nasce escondida abaixo de `lg` (sem esperar o Alpine); sem conversa aberta, não. */
    public function test_fila_com_conversa_aberta_nasce_marcada_para_esconder_no_celular(): void
    {
        $aberto = $this->ticket('Alice Aberta');

        $this->queue(['openTicketId' => $aberto->id])->assertSeeHtml('data-hide-below-lg');
        $this->queue()->assertDontSeeHtml('data-hide-below-lg');
    }

    /** Redesenhada pelo Livewire (eco, ação), a Fila não repõe o atributo: o morph o copiaria de volta depois do "Voltar". */
    public function test_redesenho_pelo_livewire_nao_remarca_para_esconder(): void
    {
        $aberto = $this->ticket('Alice Aberta');

        $queue = $this->queue(['openTicketId' => $aberto->id]);
        $novo = $this->ticket('Beto Novo');

        // Um dado visível novo, para a Fila redesenhar (sem mudança o digest pula o render).
        $queue->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $novo->id])
            ->assertSee('Beto Novo')
            ->assertDontSeeHtml('data-hide-below-lg');
    }

    public function test_visto_e_mensagem_nova_redesenham_a_fila(): void
    {
        $ticket = $this->ticket('Alice Aberta');
        // O visto só redesenha cartão desenhado com não lidas; a mensagem vem antes da montagem, que grava o `unreadIds`.
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::IN]);
        $queue = $this->queue();

        app(MarkTicketSeenByAgent::class)($ticket->fresh(), $this->me, false);
        $seen = $queue->dispatch('echo-private:inbox,.ticket.seen', ['ticket_id' => $ticket->id]);
        $this->assertArrayHasKey('html', $seen->effects);

        // Dados iguais não redesenham, nem para animar: a resposta precisa mudar a prévia do cartão.
        $other = $this->queue();
        $reply = Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'body' => 'Resposta nova', 'sent_at' => now()->addMinute()]);
        $created = $other->dispatch('echo-private:inbox,.message.created', ['ticket_id' => $ticket->id, 'message_id' => $reply->id, 'type' => 'message.created', 'direction' => 'out']);
        $this->assertArrayHasKey('html', $created->effects);
    }

    public function test_card_chama_o_pai_e_destaca_no_navegador(): void
    {
        $this->ticket('Alice Aberta');

        $this->queue()
            ->assertSeeHtml('wire:click="$parent.select(')
            ->assertSeeHtml('x-on:click="$store.openTicket.open(')
            ->assertSeeHtml('x-bind:aria-current="$store.openTicket.is(');
    }

    /** Card fora da tela não custa desenho: a classe do card e a regra do CSS (altura guardada pelo `auto`, medida no navegador). */
    public function test_card_fora_da_tela_nao_e_desenhado(): void
    {
        $this->ticket('Alice Aberta');

        $this->queue()->assertSeeHtml('queue-card');
        Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN, 'queue_density' => QueueDensity::COMPACTO]))
            ->test(Queue::class)->assertSeeHtml('queue-card--compact');

        $css = (string) file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('content-visibility: auto', $css);
        $this->assertStringContainsString('contain-intrinsic-size: auto 84px', $css);
        $this->assertStringContainsString('contain-intrinsic-size: auto 64px', $css);
        $this->assertStringContainsString('.queue-card--compact {', $css);
    }

    public function test_aba_e_etiqueta_ficam_na_url(): void
    {
        $tag = Tag::factory()->create();

        Livewire::actingAs($this->me)->withQueryParams(['tab' => 'meus', 'tagId' => $tag->id])->test(Queue::class)
            ->assertSet('tab', 'meus')
            ->assertSet('tagId', $tag->id);
    }

    public function test_pendente_aberto_por_link_abre_o_grupo_da_automacao(): void
    {
        $pendente = $this->ticket('Zeferino Pendente', TicketStatus::PENDENTE);

        $html = $this->queue(['openTicketId' => $pendente->id])->html();

        $this->assertSame(1, preg_match('/<details[^>]*data-testid="queue-bot-section"[^>]*>/', $html, $m));
        $this->assertMatchesRegularExpression('/\sopen[\s>]/', $m[0]);
    }

    public function test_etiqueta_apagada_volta_o_filtro_a_todas(): void
    {
        $tag = Tag::factory()->create();

        $queue = $this->queue()->set('tagId', $tag->id)->assertSet('tagId', $tag->id);
        $tag->delete();

        $queue->dispatch('echo-private:inbox,.tags.changed')->assertSet('tagId', null);
    }

    public function test_reveal_redesenha_e_avisa_o_navegador(): void
    {
        $ticket = $this->ticket('Alice Aberta');

        $screen = $this->queue()->dispatch('queue-reveal', id: $ticket->id);

        $this->assertArrayHasKey('html', $screen->effects);
        $screen->assertDispatched('queue-revealed', ticketId: $ticket->id);
    }

    public function test_raiz_da_fila_semeia_presenca_com_ttl(): void
    {
        $this->ticket('Alice Aberta');

        $this->queue()
            ->assertSeeHtml('x-data="queuePresence"')
            ->assertSeeHtml('data-client-presence=')
            ->assertSeeHtml('data-presence-ttl=');
    }

    public function test_redesenho_pelo_livewire_nao_le_a_presenca(): void
    {
        $ticket = $this->ticket('Alice Aberta');
        Cache::put('client-presence:'.$ticket->id, 'digitando', 60);

        $queue = $this->queue()->assertSeeHtml('digitando');

        $this->mock(ClientPresence::class, fn ($m) => $m->shouldNotReceive('states'));

        $this->ticket('Beto Novo');
        $queue->call('refresh')->assertSee('Beto Novo')->assertSeeHtml('data-client-presence="[]"');
    }
}
