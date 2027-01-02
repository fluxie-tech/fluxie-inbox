<?php

namespace Tests\Feature\Livewire;

use App\Actions\Inbox\MarkTicketSeenByAgent;
use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->me = User::factory()->admin()->create();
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

    public function test_visto_e_mensagem_nova_redesenham_a_fila(): void
    {
        $ticket = $this->ticket('Alice Aberta');
        // O visto só redesenha cartão desenhado com não lidas; a mensagem vem antes da montagem, que grava o `unreadIds`.
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::IN]);
        $queue = $this->queue()->assertSet('unreadIds', [$ticket->id]);

        app(MarkTicketSeenByAgent::class)($ticket->fresh(), $this->me, false);
        $queue->dispatch('echo-private:inbox,.ticket.seen', ['ticket_id' => $ticket->id])->assertSet('unreadIds', []);

        // Dados iguais não redesenham, nem para animar: a resposta precisa mudar a prévia do cartão.
        $other = $this->queue();
        $reply = Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'body' => 'Resposta nova', 'sent_at' => now()->addMinute()]);
        $other->call('messageArrived', ['ticket_id' => $ticket->id, 'message_id' => $reply->id, 'type' => 'message.created', 'direction' => 'out'])->assertSee('Resposta nova');
    }

    /** Quem encerra vê o card sumir na hora: o aviso do websocket passa pela fila `realtime` e chega depois. */
    public function test_encerrar_no_painel_tira_o_card_sem_esperar_o_websocket(): void
    {
        $ticket = $this->ticket('Bruno Encerrado');
        $queue = $this->queue()->assertSee('Bruno Encerrado');

        $ticket->forceFill(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()])->save();

        $queue->dispatch('ticket-moved')->assertDontSee('Bruno Encerrado');
    }

    public function test_aba_etiqueta_e_botao_da_automacao_ficam_na_url(): void
    {
        $tag = Tag::factory()->create();
        $this->ticket('Zeferino Pendente', TicketStatus::PENDENTE);

        Livewire::actingAs($this->me)->withQueryParams(['tab' => 'aguardando', 'tagId' => $tag->id, 'bot' => '1'])->test(Queue::class)
            ->assertSet('tab', 'aguardando')
            ->assertSet('tagId', $tag->id)
            ->assertSet('bot', true);
    }

    /** A aba Pendentes saiu: um link antigo cai em Todos (o `#[Url]` hidrata depois do `mount`). */
    public function test_aba_pendentes_abre_todos(): void
    {
        Livewire::actingAs($this->me)->withQueryParams(['tab' => 'pendentes'])->test(Queue::class)->assertSet('tab', 'todos');
    }

    /** Os cards desenhados são a lista: é isso que o ouvinte de `ticket.updated` e o selo de não lidas consultam. Ligado, o botão troca a lista pelos da Automação. */
    public function test_botao_da_automacao_troca_a_lista_pelos_tickets_da_automacao(): void
    {
        $pendente = $this->ticket('Zeferino Pendente', TicketStatus::PENDENTE);
        $aguardando = $this->ticket('Alice Aberta');

        $queue = $this->queue()->assertSet('drawnIds', [$aguardando->id]);

        $queue->set('bot', true)->assertSet('drawnIds', [$pendente->id]);
        $queue->set('bot', false)->assertSet('drawnIds', [$aguardando->id]);
    }

    public function test_fila_vazia_diz_ninguem_esperando(): void
    {
        $this->queue()->assertSee('Ninguém esperando')->assertDontSee('Nada por aqui');
    }

    /** Filtro ou busca sem resultado diz "Nada por aqui" e "Limpar busca e filtros" tira busca, etiqueta e botão da Automação de uma vez. */
    public function test_filtro_sem_resultado_diz_nada_por_aqui_e_limpar_filtro_desfaz_tudo(): void
    {
        $this->ticket('Alice Aberta');
        $this->ticket('Zeferino Pendente', TicketStatus::PENDENTE);
        $tag = Tag::factory()->create();

        $this->queue()->set('bot', true)->set('tagId', $tag->id)->set('search', 'zzz')
            ->assertSet('bot', true)
            ->assertSee('Nada por aqui')->assertDontSee('Ninguém esperando')
            ->assertSeeText('Limpar busca e filtros')
            ->call('clearFilters')
            ->assertSet('search', '')->assertSet('tagId', null)->assertSet('bot', false)
            ->assertSee('Alice Aberta')->assertDontSee('Nada por aqui');
    }

    /** Trocar de aba desliga o botão: voltar a Todos não o religa sozinho. */
    public function test_trocar_de_aba_desliga_o_botao_da_automacao(): void
    {
        $this->ticket('Pendente Paulo', TicketStatus::PENDENTE);

        $this->queue()->set('bot', true)->assertSet('bot', true)
            ->set('tab', 'meus')->assertSet('bot', false)
            ->set('tab', 'todos')->assertSet('bot', false);
    }

    /** Sem ninguém na Automação o botão some; se estava ligado, a Fila volta à lista normal em vez de ficar vazia. */
    public function test_botao_ligado_desliga_quando_a_automacao_esvazia(): void
    {
        $pendente = $this->ticket('Zeferino Pendente', TicketStatus::PENDENTE);
        $aguardando = $this->ticket('Alice Aberta');
        $queue = $this->queue()->set('bot', true)->assertSet('drawnIds', [$pendente->id]);

        $pendente->forceFill(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()])->save();
        $queue->dispatch('ticket-moved');

        $queue->assertSet('bot', false)->assertSet('drawnIds', [$aguardando->id]);
    }

    public function test_reveal_redesenha_e_avisa_o_navegador(): void
    {
        $ticket = $this->ticket('Alice Aberta');

        $this->queue()->dispatch('queue-reveal', id: $ticket->id)->assertDispatched('queue-revealed', ticketId: $ticket->id);
    }

    public function test_filtro_de_etiqueta_aceita_qualquer_escopo_e_sem_filtro_nao_consulta_etiquetas(): void
    {
        $contato = Tag::factory()->contato()->create();

        $this->queue()->set('tagId', $contato->id)->dispatch('echo-private:inbox,.tags.changed')->assertSet('tagId', $contato->id);
    }

    /** O digest guarda o que mudou fora dos dados: o mesmo ticket, mas aba, filtro, busca, ordem ou densidade novos, redesenha. */
    public function test_mudanca_so_nas_entradas_do_desenho_redesenha(): void
    {
        $tag = Tag::factory()->create();
        $this->ticket('Alice Aberta')->tags()->attach($tag);
        $queue = $this->queue()->assertSee('Alice Aberta');
        $refresh = [['method' => 'refresh', 'params' => [], 'path' => '']];

        foreach ([['tab' => 'aguardando'], ['tagId' => $tag->id], ['search' => 'Alice']] as $updates) {
            $this->assertArrayHasKey('html', $queue->update(calls: $refresh, updates: $updates)->effects, (string) json_encode($updates));
        }

        $this->me->chooseQueueSort('recente');
        $this->assertArrayHasKey('html', $queue->update(calls: $refresh)->effects, 'ordem');

        $this->me->forceFill(['queue_density' => 'compacto'])->save();
        $this->assertArrayHasKey('html', $queue->update(calls: $refresh)->effects, 'densidade');
    }

    public function test_aba_encerrados_sempre_redesenha_no_evento(): void
    {
        $queue = $this->queue()->set('tab', 'encerrados');
        $closed = $this->ticket('Zélia Fechada');
        $closed->forceFill(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()])->save();

        $queue->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $closed->id])->assertSee('Zélia Fechada');
    }

    public function test_divisor_some_com_busca_mas_busca_so_com_espacos_nao_conta(): void
    {
        $espera = $this->ticket('Alice Esperando');
        $espera->forceFill(['waiting_since' => now()->subHour()])->save();
        $livre = $this->ticket('Bruno Livre');

        $queue = $this->queue()->assertViewHas('dividerBefore', $livre->id);
        $queue->set('search', '   ')->assertViewHas('dividerBefore', $livre->id);
        $queue->set('search', 'Alice')->assertViewHas('dividerBefore', null);
    }
}
