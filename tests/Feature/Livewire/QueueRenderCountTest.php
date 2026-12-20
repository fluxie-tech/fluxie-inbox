<?php

namespace Tests\Feature\Livewire;

use App\Enums\ChannelStatus;
use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Livewire\Inbox\Queue as QueueComponent;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\OutboundStatus;
use App\Services\Inbox\OutgoingMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function strpos;

/** O que a Fila mostra depois dos eventos em tempo real: visibilidade por setor, selo de não lidas, espera, ordem e etiquetas. */
class QueueRenderCountTest extends TestCase
{
    use RefreshDatabase;

    private const UPDATED = 'echo-private:inbox,.ticket.updated';

    private const SEEN = 'echo-private:inbox,.ticket.seen';

    private const CREATED = 'echo-private:inbox,.message.created';

    private User $me;

    private Sector $mine;

    private Sector $other;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->me = User::factory()->create();
        $this->mine = Sector::factory()->create();
        $this->other = Sector::factory()->create();
        $this->me->sectors()->attach($this->mine);
        $this->channel = Channel::factory()->create(['status' => ChannelStatus::WORKING]);
    }

    /** @param  array<string, mixed>  $attrs */
    private function ticket(array $attrs = []): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::AGUARDANDO,
            'sector_id' => $this->mine->id,
            ...$attrs,
        ]);
    }

    /** @param  array<string, mixed>  $params */
    private function queue(array $params = [], ?User $as = null): Testable
    {
        return Livewire::actingAs($as ?? $this->me)->test(QueueComponent::class, $params);
    }

    private function created(Testable $t, int $ticketId, int $messageId, ?string $direction): Testable
    {
        return $t->dispatch(self::CREATED, ['ticket_id' => $ticketId, 'message_id' => $messageId, 'type' => 'message.created', 'direction' => $direction]);
    }

    private function inbound(Ticket $ticket): Message
    {
        return Message::factory()->for($ticket)->create(['direction' => MessageDirection::IN, 'sent_at' => now()]);
    }

    /** T aberto e meu, mais um outro ticket U visível. @return array{Testable, Ticket, Ticket} */
    private function scene(): array
    {
        $t = $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);
        $u = $this->ticket();

        return [$this->queue(['openTicketId' => $t->id]), $t, $u];
    }

    public function test_ticket_que_deixa_de_ser_visivel_some_da_fila(): void
    {
        $ticket = $this->ticket();
        $name = $ticket->contact->name;
        $queue = $this->queue()->assertSee($name);

        $ticket->update(['sector_id' => $this->other->id]);
        $queue->dispatch(self::UPDATED, ['ticket_id' => $ticket->id])->assertDontSee($name);
    }

    public function test_ticket_novo_visivel_aparece(): void
    {
        $queue = $this->queue();
        $new = $this->ticket();

        $queue->dispatch(self::UPDATED, ['ticket_id' => $new->id])->assertSee($new->contact->name);
    }

    public function test_ticket_novo_que_casa_com_a_busca_aparece_mesmo_com_filtro_ligado(): void
    {
        $queue = $this->queue()->set('search', 'Zeta');
        $new = $this->ticket(['contact_id' => Contact::factory()->create(['name' => 'Zeta Nova'])->id]);

        $queue->dispatch(self::UPDATED, ['ticket_id' => $new->id])->assertSee('Zeta Nova');
    }

    public function test_mensagem_do_cliente_na_conversa_aberta_nao_deixa_selo(): void
    {
        [$queue, $t] = $this->scene();
        $m = $this->inbound($t);

        $this->created($queue, $t->id, $m->id, 'in');
        $queue->dispatch(self::UPDATED, ['ticket_id' => $t->id])->assertSee($m->body)->assertSet('unreadIds', []);
    }

    public function test_supervisor_que_espia_ve_as_nao_lidas_do_responsavel(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $t = $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);
        Message::factory()->count(2)->for($t)->create(['direction' => MessageDirection::IN]);

        $this->queue(['openTicketId' => $t->id], $supervisor)->assertSet('unreadIds', [$t->id]);
    }

    public function test_ticket_sem_responsavel_aberto_nasce_sem_selo(): void
    {
        $t = $this->ticket();
        Message::factory()->count(2)->for($t)->create(['direction' => MessageDirection::IN]);

        $this->queue(['openTicketId' => $t->id])->assertSet('unreadIds', []);
    }

    public function test_envio_pelo_painel_zera_a_espera_do_cliente(): void
    {
        $t = $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id, 'waiting_since' => now()->subMinutes(5)]);
        $queue = $this->queue(['openTicketId' => $t->id]);
        $m = app(OutgoingMessages::class)->create($t, $this->me, 'ok');

        $this->created($queue, $t->id, $m->id, 'out');
        app(OutboundStatus::class)->sent($m, $t->fresh(), ['id' => 'x']);
        $queue->dispatch(self::UPDATED, ['ticket_id' => $t->id]);

        $this->assertNull($t->fresh()->waiting_since);
    }

    public function test_ticket_updated_e_troca_de_ordem_na_mesma_requisicao_desenham_a_ordem_nova(): void
    {
        $old = $this->ticket(['waiting_since' => now()->subHours(2), 'last_inbound_at' => now()->subHours(2)]);
        $new = $this->ticket(['waiting_since' => now()->subHour(), 'last_inbound_at' => now()->subHour()]);
        $this->me->chooseQueueSort('urgente');
        $queue = $this->queue();

        $queue->update(calls: [
            ['method' => '__dispatch', 'params' => [self::UPDATED, [['ticket_id' => $old->id]]], 'path' => ''],
            ['method' => 'setQueueSort', 'params' => ['recente'], 'path' => ''],
        ]);

        $html = $queue->html();
        $this->assertLessThan(strpos($html, 'ticket-'.$old->id), strpos($html, 'ticket-'.$new->id));
    }

    /** @return array<string, array{string}> */
    public static function eventosQueNaoMudamNada(): array
    {
        return [
            'ticket de outro setor, que a Fila não mostra' => ['ignorado'],
            'mensagem de entrada, que espera o ticket.updated' => ['entrada'],
            'ticket atualizado com os mesmos dados' => ['dados iguais'],
            'visto de ticket sem selo de não lida' => ['visto sem selo'],
            'ticket de fora com a busca ligada' => ['fora com busca'],
            'reconexão com os mesmos dados' => ['reconexão'],
            'etiquetas sem mudança no que a Fila mostra' => ['etiquetas iguais'],
        ];
    }

    #[DataProvider('eventosQueNaoMudamNada')]
    public function test_evento_que_nao_muda_o_que_a_fila_mostra_nao_redesenha(string $caso): void
    {
        [$queue, $t, $u] = $this->scene();
        $fora = $this->ticket(['sector_id' => $this->other->id]);

        $depois = match ($caso) {
            'ignorado' => $queue->dispatch(self::UPDATED, ['ticket_id' => $fora->id]),
            'entrada' => $this->created($queue, $u->id, $this->inbound($u)->id, 'in'),
            'dados iguais' => $queue->dispatch(self::UPDATED, ['ticket_id' => $u->id]),
            'visto sem selo' => $queue->dispatch(self::SEEN, ['ticket_id' => $u->id]),
            'fora com busca' => $queue->set('search', 'ninguém com este nome')->dispatch(self::UPDATED, ['ticket_id' => $fora->id]),
            'reconexão' => $queue->dispatch('realtime-reconnected'),
            'etiquetas iguais' => $queue->dispatch('echo-private:inbox,.tags.changed'),
        };

        $this->assertArrayNotHasKey('html', $depois->effects);
        $depois->assertRenderSkipped();
    }

    /** Muda o que a Fila mostra sem tocar em ticket: o próximo evento só pula se a regra de "fora da Fila" mandar. */
    private function changeWhatTheQueueShows(): void
    {
        $this->me->chooseQueueSort($this->me->queue_sort->value === 'recente' ? 'urgente' : 'recente');
    }

    /** @return array<string, array{string, bool}> */
    public static function filtrosDaFila(): array
    {
        return [
            'sem filtro' => ['nenhum', true],
            'busca só com espaços' => ['espacos', true],
            'aba que não é Todos' => ['aba', false],
            'etiqueta' => ['etiqueta', false],
            'busca com texto' => ['busca', false],
        ];
    }

    #[DataProvider('filtrosDaFila')]
    public function test_ticket_de_fora_so_e_ignorado_com_a_fila_sem_filtro(string $filtro, bool $pula): void
    {
        $queue = $this->queue();
        match ($filtro) {
            'aba' => $queue->set('tab', 'aguardando'),
            'etiqueta' => $queue->set('tagId', Tag::factory()->create()->id),
            'busca' => $queue->set('search', 'xyz'),
            'espacos' => $queue->set('search', '   '),
            default => $queue,
        };
        $fora = $this->ticket(['sector_id' => $this->other->id]);
        $this->changeWhatTheQueueShows();

        $depois = $queue->dispatch(self::UPDATED, ['ticket_id' => $fora->id]);

        $pula ? $depois->assertRenderSkipped() : $this->assertArrayHasKey('html', $depois->effects);
    }

    public function test_evento_sem_ticket_valido_redesenha_a_fila_no_ticket_updated_e_no_message_created(): void
    {
        $queue = $this->queue();

        $this->assertArrayHasKey('html', $queue->dispatch(self::UPDATED, ['ticket_id' => 'abc'])->effects);
        $this->assertArrayHasKey('html', $queue->dispatch(self::UPDATED)->effects);
        $this->assertArrayHasKey('html', $queue->dispatch(self::CREATED, ['direction' => 'out'])->effects);
    }

    public function test_visto_so_redesenha_quando_o_selo_desenhado_some(): void
    {
        $semSelo = $this->ticket();
        $comSelo = $this->ticket();
        Message::factory()->for($comSelo)->create(['direction' => MessageDirection::IN]);
        $queue = $this->queue()->assertSet('unreadIds', [$comSelo->id]);

        // Com selo, mas os mesmos dados (o visto ainda não gravou): pula.
        $queue->dispatch(self::SEEN, ['ticket_id' => $comSelo->id])->assertRenderSkipped();

        // Sem selo desenhado ou sem payload, nada visível muda por causa do visto, mesmo com a Fila diferente.
        $this->changeWhatTheQueueShows();
        $queue->dispatch(self::SEEN, ['ticket_id' => $semSelo->id])->assertRenderSkipped();
        $queue->dispatch(self::SEEN)->assertRenderSkipped();
    }

    public function test_etiqueta_renomeada_aparece_na_fila(): void
    {
        $tag = Tag::factory()->create(['name' => 'Antiga']);
        $this->ticket()->tags()->attach($tag);
        $queue = $this->queue()->assertSee('Antiga');
        $tag->update(['name' => 'Renomeada']);

        $queue->dispatch('echo-private:inbox,.tags.changed')->assertSee('Renomeada')->assertDontSee('Antiga');
    }
}
