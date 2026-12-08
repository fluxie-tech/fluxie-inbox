<?php

namespace Tests\Feature\Livewire;

use App\Actions\Inbox\MarkTicketSeenByAgent;
use App\Enums\ChannelStatus;
use App\Enums\MessageDirection;
use App\Enums\TagScope;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Queue as QueueComponent;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\OutboundStatus;
use App\Services\Inbox\OutgoingMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** A Fila sabe o que desenhou: evento de ticket que ela não mostra nem pode mostrar não a redesenha. */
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
        $this->me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->mine = Sector::factory()->create();
        $this->other = Sector::factory()->create();
        $this->me->sectors()->attach($this->mine);
        $this->channel = Channel::factory()->create(['status' => ChannelStatus::WORKING]);
    }

    private function rendered(Testable $t): bool
    {
        return array_key_exists('html', $t->effects);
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

    private function invisible(): Ticket
    {
        return $this->ticket(['sector_id' => $this->other->id]);
    }

    /** @param  array<string, mixed>  $params */
    private function queue(array $params = [], ?User $as = null): Testable
    {
        return Livewire::actingAs($as ?? $this->me)->test(QueueComponent::class, $params);
    }

    public function test_ticket_fora_da_lista_e_invisivel_nao_redesenha(): void
    {
        $hidden = $this->invisible();

        $this->assertFalse($this->rendered($this->queue()->dispatch(self::UPDATED, ['ticket_id' => $hidden->id])));
    }

    public function test_ticket_desenhado_que_deixa_de_ser_visivel_redesenha_e_sai(): void
    {
        $ticket = $this->ticket();
        $name = $ticket->contact->name;
        $queue = $this->queue()->assertSee($name);

        $ticket->update(['sector_id' => $this->other->id]);
        $queue->dispatch(self::UPDATED, ['ticket_id' => $ticket->id]);

        $this->assertTrue($this->rendered($queue));
        $queue->assertDontSee($name);

        $queue->dispatch(self::UPDATED, ['ticket_id' => $ticket->id]);
        $this->assertFalse($this->rendered($queue));
    }

    /** Trocar a conversa aberta (sem redesenhar, como o Inbox faz) não muda nada visível: o próximo evento sem mudança não redesenha. */
    public function test_trocar_de_conversa_sem_nao_lidas_nao_redesenha_no_proximo_evento(): void
    {
        $a = $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);
        $b = $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);
        $queue = $this->queue(['openTicketId' => $a->id]);

        // Como o navegador: `$set(..., false)` não faz requisição, e a troca viaja junto com o próximo evento.
        $queue->update(
            calls: [['method' => '__dispatch', 'params' => [self::UPDATED, [['ticket_id' => $a->id]]], 'path' => '']],
            updates: ['openTicketId' => $b->id],
        );

        $this->assertFalse($this->rendered($queue));
    }

    /** O aberto passa a ser um ticket na automação: a seção "Na automação" abre, então redesenha. */
    public function test_trocar_para_ticket_na_automacao_redesenha_no_proximo_evento(): void
    {
        $a = $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);
        $b = $this->ticket(['status' => TicketStatus::PENDENTE]);
        $queue = $this->queue(['openTicketId' => $a->id]);

        $queue->update(
            calls: [['method' => '__dispatch', 'params' => [self::UPDATED, [['ticket_id' => $a->id]]], 'path' => '']],
            updates: ['openTicketId' => $b->id],
        );

        $this->assertTrue($this->rendered($queue));
    }

    public function test_ticket_novo_visivel_redesenha(): void
    {
        $queue = $this->queue();
        $new = $this->ticket();

        $queue->dispatch(self::UPDATED, ['ticket_id' => $new->id]);

        $this->assertTrue($this->rendered($queue));
        $queue->assertSee($new->contact->name);
    }

    public function test_com_filtro_ativo_redesenha_quando_algo_visivel_muda(): void
    {
        $tag = Tag::factory()->create();

        // Um ticket visível fora do filtro ainda muda os contadores das abas: o digest vê e redesenha.
        foreach ([['tab' => 'meus'], ['tagId' => $tag->id], ['search' => 'zzz']] as $params) {
            $queue = $this->queue($params);
            $new = $this->ticket();
            $queue->dispatch(self::UPDATED, ['ticket_id' => $new->id]);
            $this->assertTrue($this->rendered($queue), json_encode($params));
        }
    }

    /** Com filtro, o ticket que estava nas contagens das abas e deixou de ser visível muda o número: não é "fora da Fila". */
    public function test_com_filtro_ativo_ticket_que_deixou_de_ser_visivel_redesenha(): void
    {
        $queue = $this->queue(['tab' => 'meus']);
        $ticket = $this->ticket();
        $queue->dispatch(self::UPDATED, ['ticket_id' => $ticket->id]);
        $this->assertTrue($this->rendered($queue));

        $ticket->update(['sector_id' => $this->other->id]);
        $queue->dispatch(self::UPDATED, ['ticket_id' => $ticket->id]);

        $this->assertTrue($this->rendered($queue));
    }

    public function test_aba_encerrados_nunca_pula(): void
    {
        $hidden = $this->invisible();

        $queue = $this->queue(['tab' => 'encerrados']);
        $queue->dispatch(self::UPDATED, ['ticket_id' => $hidden->id]);

        $this->assertTrue($this->rendered($queue));
    }

    public function test_admin_pula_encerrado_que_nao_desenhou(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $closed = $this->ticket(['status' => TicketStatus::ENCERRADO]);
        $this->ticket();

        $queue = $this->queue([], $admin);
        $queue->dispatch(self::UPDATED, ['ticket_id' => $closed->id]);
        $this->assertFalse($this->rendered($queue));

        $new = $this->ticket();
        $queue->dispatch(self::UPDATED, ['ticket_id' => $new->id]);
        $this->assertTrue($this->rendered($queue));
    }

    public function test_ticket_updated_sem_payload_redesenha(): void
    {
        $this->assertTrue($this->rendered($this->queue()->dispatch(self::UPDATED)));
    }

    public function test_ticket_updated_com_id_invalido_redesenha(): void
    {
        $this->assertTrue($this->rendered($this->queue()->dispatch(self::UPDATED, ['ticket_id' => 'abc'])));
    }

    public function test_ticket_updated_com_id_em_texto_vale_como_inteiro(): void
    {
        $hidden = $this->invisible();

        $this->assertFalse($this->rendered($this->queue()->dispatch(self::UPDATED, ['ticket_id' => (string) $hidden->id])));
    }

    public function test_visto_sem_ticket_id_nao_redesenha(): void
    {
        $this->ticket();
        $queue = $this->queue();

        $this->assertFalse($this->rendered($queue->dispatch(self::SEEN)));
        $this->assertFalse($this->rendered($queue->dispatch(self::SEEN, ['ticket_id' => 'abc'])));
    }

    public function test_visto_de_card_sem_nao_lidas_nao_redesenha(): void
    {
        $ticket = $this->ticket();

        $this->assertFalse($this->rendered($this->queue()->dispatch(self::SEEN, ['ticket_id' => $ticket->id])));
    }

    public function test_visto_de_card_com_nao_lidas_redesenha_e_zera(): void
    {
        $ticket = $this->ticket(['assigned_user_id' => $this->me->id]);
        Message::factory()->count(2)->for($ticket)->create(['direction' => MessageDirection::IN]);
        $queue = $this->queue()->assertSeeHtml('data-testid="card-unread"');

        app(MarkTicketSeenByAgent::class)($ticket->fresh(), $this->me, false);
        $queue->dispatch(self::SEEN, ['ticket_id' => $ticket->id]);

        $this->assertTrue($this->rendered($queue));
        $queue->assertDontSeeHtml('card-unread');

        $queue->dispatch(self::SEEN, ['ticket_id' => $ticket->id]);
        $this->assertFalse($this->rendered($queue));
    }

    public function test_visto_e_ticket_updated_na_mesma_requisicao_redesenha(): void
    {
        $ticket = $this->ticket();
        $queue = $this->queue();

        $queue->update(calls: [
            ['method' => '__dispatch', 'params' => [self::SEEN, [['ticket_id' => $ticket->id]]], 'path' => ''],
            ['method' => '__dispatch', 'params' => [self::UPDATED, [[]]], 'path' => ''],
        ]);

        $this->assertTrue($this->rendered($queue));
    }

    private function animated(Testable $t): bool
    {
        return $this->rendered($t) && ($t->effects['transition']['skip'] ?? false) !== true;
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

    public function test_mensagem_do_cliente_com_visto_antes_da_leitura_redesenha_uma_vez(): void
    {
        [$queue, $t] = $this->scene();
        $renders = 0;
        $m = $this->inbound($t);

        $renders += (int) $this->rendered($this->created($queue, $t->id, $m->id, 'in'));

        app(MarkTicketSeenByAgent::class)($t->fresh(), $this->me, false);
        $queue->dispatch(self::UPDATED, ['ticket_id' => $t->id]);
        $renders += (int) $this->rendered($queue);
        $this->assertTrue($this->animated($queue));

        $renders += (int) $this->rendered($queue->dispatch(self::SEEN, ['ticket_id' => $t->id]));

        $this->assertSame(1, $renders);
    }

    public function test_mensagem_do_cliente_com_visto_depois_da_leitura_redesenha_uma_vez(): void
    {
        // O responsável com a conversa aberta: o ticket.updated já desenha o cartão sem selo, e o visto depois não redesenha.
        [$queue, $t] = $this->scene();
        $renders = 0;
        $m = $this->inbound($t);

        $renders += (int) $this->rendered($this->created($queue, $t->id, $m->id, 'in'));

        $queue->dispatch(self::UPDATED, ['ticket_id' => $t->id]);
        $renders += (int) $this->rendered($queue);
        $this->assertTrue($this->animated($queue));
        $queue->assertDontSeeHtml('card-unread');

        app(MarkTicketSeenByAgent::class)($t->fresh(), $this->me, false);
        $renders += (int) $this->rendered($queue->dispatch(self::SEEN, ['ticket_id' => $t->id]));

        $this->assertSame(1, $renders);
    }

    public function test_supervisor_que_espia_ve_as_nao_lidas_do_responsavel(): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $t = $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);
        Message::factory()->count(2)->for($t)->create(['direction' => MessageDirection::IN]);

        $this->queue(['openTicketId' => $t->id], $supervisor)->assertSeeHtml('card-unread');
    }

    public function test_ticket_sem_responsavel_aberto_nasce_sem_selo(): void
    {
        $t = $this->ticket();
        Message::factory()->count(2)->for($t)->create(['direction' => MessageDirection::IN]);

        $this->queue(['openTicketId' => $t->id])->assertDontSeeHtml('card-unread');
    }

    public function test_mensagem_do_cliente_e_ticket_updated_na_mesma_requisicao_redesenham_uma_vez_sem_selo(): void
    {
        [$queue, $t] = $this->scene();
        $m = $this->inbound($t);

        $queue->update(calls: [
            ['method' => '__dispatch', 'params' => [self::CREATED, [['ticket_id' => $t->id, 'message_id' => $m->id, 'type' => 'message.created', 'direction' => 'in']]], 'path' => ''],
            ['method' => '__dispatch', 'params' => [self::UPDATED, [['ticket_id' => $t->id]]], 'path' => ''],
        ]);

        $this->assertTrue($this->rendered($queue));
        $this->assertTrue($this->animated($queue));
        $queue->assertDontSeeHtml('card-unread');
    }

    public function test_arriving_nao_repete_ticket(): void
    {
        [$queue, $t] = $this->scene();
        $m = $this->inbound($t);

        $this->created($queue, $t->id, $m->id, 'in');
        $this->created($queue, $t->id, $m->id, 'in');

        $this->assertSame([$t->id], $queue->get('arriving'));
    }

    public function test_arriving_guarda_so_os_dez_ultimos(): void
    {
        [$queue] = $this->scene();
        $ids = [];

        foreach (range(1, 11) as $_) {
            $t = $this->ticket();
            $ids[] = $t->id;
            $this->created($queue, $t->id, $this->inbound($t)->id, 'in');
        }

        $this->assertSame(array_slice($ids, -10), $queue->get('arriving'));
    }

    public function test_mensagem_do_cliente_em_outro_ticket_redesenha_uma_vez_e_anima(): void
    {
        [$queue, , $u] = $this->scene();
        $renders = 0;
        $m = $this->inbound($u);

        $renders += (int) $this->rendered($this->created($queue, $u->id, $m->id, 'in'));
        $renders += (int) $this->rendered($queue->dispatch(self::UPDATED, ['ticket_id' => $u->id]));

        $this->assertSame(1, $renders);
        $this->assertTrue($this->animated($queue));
    }

    public function test_envio_pelo_painel_anima_na_hora_e_o_sent_sem_mudanca_visivel_nao_redesenha(): void
    {
        [$queue, $t] = $this->scene();
        $m = app(OutgoingMessages::class)->create($t, $this->me, 'ok');

        $this->created($queue, $t->id, $m->id, 'out');
        $this->assertTrue($this->animated($queue));

        app(OutboundStatus::class)->sent($m, $t->fresh(), ['id' => 'x']);
        $queue->dispatch(self::UPDATED, ['ticket_id' => $t->id]);

        $this->assertFalse($this->rendered($queue));
    }

    public function test_envio_pelo_painel_com_cliente_esperando_redesenha_no_sent_porque_zera_a_espera(): void
    {
        $t = $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id, 'waiting_since' => now()->subMinutes(5)]);
        $queue = $this->queue(['openTicketId' => $t->id]);
        $renders = 0;
        $m = app(OutgoingMessages::class)->create($t, $this->me, 'ok');

        $renders += (int) $this->rendered($this->created($queue, $t->id, $m->id, 'out'));

        app(OutboundStatus::class)->sent($m, $t->fresh(), ['id' => 'x']);
        $renders += (int) $this->rendered($queue->dispatch(self::UPDATED, ['ticket_id' => $t->id]));

        $this->assertNull($t->fresh()->waiting_since);
        $this->assertSame(2, $renders);
    }

    public function test_com_dados_iguais_a_animacao_nao_redesenha(): void
    {
        [$queue, , $u] = $this->scene();

        $this->created($queue, $u->id, 0, 'in');
        $queue->dispatch(self::UPDATED, ['ticket_id' => $u->id]);

        $this->assertFalse($this->rendered($queue));
    }

    public function test_message_created_de_saida_com_dados_iguais_nao_redesenha(): void
    {
        [$queue, , $u] = $this->scene();

        $this->assertFalse($this->rendered($this->created($queue, $u->id, 0, 'out')));
    }

    public function test_nota_nao_redesenha_a_fila(): void
    {
        [$queue, $t] = $this->scene();

        TicketNote::factory()->for($t)->create();
        $queue->dispatch(self::UPDATED, ['ticket_id' => $t->id]);

        $this->assertFalse($this->rendered($queue));
    }

    public function test_envio_pelo_celular_redesenha_uma_vez(): void
    {
        [$queue, , $u] = $this->scene();
        $renders = 0;
        $m = Message::factory()->for($u)->create(['direction' => MessageDirection::OUT, 'sent_at' => now()]);
        $u->fresh()->recordOutbound(now());

        $renders += (int) $this->rendered($this->created($queue, $u->id, $m->id, 'out'));
        $renders += (int) $this->rendered($queue->dispatch(self::UPDATED, ['ticket_id' => $u->id]));

        $this->assertSame(1, $renders);
    }

    public function test_etiqueta_redesenha_uma_vez(): void
    {
        [$queue, $t] = $this->scene();
        $renders = 0;

        $t->tags()->attach(Tag::factory()->create(['scope' => TagScope::CONVERSA]));
        $renders += (int) $this->rendered($queue->dispatch(self::UPDATED, ['ticket_id' => $t->id]));
        $renders += (int) $this->rendered($queue->dispatch('tags-changed'));

        $this->assertSame(1, $renders);
    }

    public function test_aba_encerrados_sempre_redesenha(): void
    {
        $queue = $this->queue(['tab' => 'encerrados']);

        $this->assertTrue($this->rendered($queue->call('refresh')));
        $this->assertTrue($this->rendered($queue->call('refresh')));
    }

    public function test_render_por_troca_de_aba_grava_o_digest(): void
    {
        [$queue, $t] = $this->scene();

        $queue->set('tab', 'aguardando')->set('tab', 'todos');
        $queue->dispatch(self::UPDATED, ['ticket_id' => $t->id]);

        $this->assertFalse($this->rendered($queue));
    }

    public function test_duas_chamadas_com_digest_na_mesma_requisicao_redesenham(): void
    {
        $a = $this->ticket();
        $queue = $this->queue();
        $b = $this->ticket();

        $queue->update(calls: [
            ['method' => '__dispatch', 'params' => [self::UPDATED, [['ticket_id' => $b->id]]], 'path' => ''],
            ['method' => '__dispatch', 'params' => [self::UPDATED, [['ticket_id' => $a->id]]], 'path' => ''],
        ]);

        $this->assertTrue($this->rendered($queue));
        $queue->assertSee($b->contact->name);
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
        $this->assertTrue($this->rendered($queue));
        $this->assertLessThan(strpos($html, 'ticket-'.$old->id), strpos($html, 'ticket-'.$new->id));
    }

    public function test_message_created_sem_payload_redesenha_e_anima(): void
    {
        [$queue] = $this->scene();

        $queue->dispatch(self::CREATED);

        $this->assertTrue($this->rendered($queue));
        $this->assertTrue($this->animated($queue));
    }

    public function test_a_animacao_e_do_ticket_da_mensagem(): void
    {
        [$queue, $t, $u] = $this->scene();

        $this->created($queue, $u->id, 0, 'in');

        // Houve redesenho (o cartão de T mudou), e ele não anima: a marca é de U.
        $this->inbound($t);
        $queue->dispatch(self::UPDATED, ['ticket_id' => $t->id]);
        $this->assertTrue($this->rendered($queue));
        $this->assertFalse($this->animated($queue));

        $this->inbound($u);
        $queue->dispatch(self::UPDATED, ['ticket_id' => $u->id]);
        $this->assertTrue($this->animated($queue));

        // A marca de U foi consumida: o redesenho seguinte (de novo por uma mudança real) não anima.
        $this->inbound($t);
        $queue->call('refresh');
        $this->assertTrue($this->rendered($queue));
        $this->assertFalse($this->animated($queue));
    }

    public function test_marca_consumida_de_ticket_ignorado_nao_anima_o_redesenho_da_mesma_requisicao(): void
    {
        [$queue] = $this->scene();
        $t = $this->ticket();
        $this->created($queue, $t->id, $this->inbound($t)->id, 'in');
        $this->assertSame([$t->id], $queue->get('arriving'));

        // O ticket sai da visibilidade antes do `ticket.updated`; outra chamada da mesma requisição redesenha por um ticket novo.
        $t->update(['sector_id' => $this->other->id]);
        $new = $this->ticket();
        $queue->update(calls: [
            ['method' => '__dispatch', 'params' => [self::UPDATED, [['ticket_id' => $t->id]]], 'path' => ''],
            ['method' => '__dispatch', 'params' => [self::UPDATED, [['ticket_id' => $new->id]]], 'path' => ''],
        ]);

        $this->assertTrue($this->rendered($queue));
        $this->assertFalse($this->animated($queue));
        $this->assertSame([], $queue->get('arriving'));
    }

    public function test_mensagem_de_ticket_invisivel_nao_marca_animacao(): void
    {
        [$queue] = $this->scene();
        $x = $this->invisible();
        $m = $this->inbound($x);

        $this->created($queue, $x->id, $m->id, 'in');

        $this->assertFalse($this->rendered($queue));
        $this->assertSame([], $queue->get('arriving'));
    }

    private const TAGS = 'echo-private:inbox,.tags.changed';

    public function test_tags_changed_sem_mudanca_visivel_nao_redesenha_a_fila(): void
    {
        $this->ticket()->tags()->attach(Tag::factory()->create(['name' => 'Urgente']));
        $queue = $this->queue();

        $this->assertFalse($this->rendered($queue->dispatch(self::TAGS)));
    }

    public function test_tags_changed_com_etiqueta_renomeada_redesenha_a_fila(): void
    {
        $tag = Tag::factory()->create(['name' => 'Antiga']);
        $this->ticket()->tags()->attach($tag);
        $queue = $this->queue()->assertSee('Antiga');
        $tag->update(['name' => 'Renomeada']);

        $this->assertTrue($this->rendered($queue->dispatch(self::TAGS)));
        $queue->assertSee('Renomeada')->assertDontSee('Antiga');
    }

    public function test_tags_changed_com_etiqueta_do_filtro_apagada_redesenha_e_limpa_o_filtro(): void
    {
        $tag = Tag::factory()->create(['name' => 'Some']);
        $this->ticket()->tags()->attach($tag);
        $queue = $this->queue(['tagId' => $tag->id]);
        $tag->delete();

        $this->assertTrue($this->rendered($queue->dispatch(self::TAGS)));
        $queue->assertSet('tagId', null);
    }

    public function test_tags_changed_com_so_a_cor_mudada_redesenha_a_fila(): void
    {
        $tag = Tag::factory()->create(['color' => 'azul']);
        $this->ticket()->tags()->attach($tag);
        $queue = $this->queue();
        $tag->update(['color' => 'violeta']);

        $this->assertTrue($this->rendered($queue->dispatch(self::TAGS)));
    }

    public function test_tags_changed_com_etiqueta_fora_dos_cartoes_apagada_redesenha_a_lista_do_filtro(): void
    {
        $tag = Tag::factory()->create(['name' => 'Solta']);
        $this->ticket();
        $queue = $this->queue();
        $tag->delete();

        $this->assertTrue($this->rendered($queue->dispatch(self::TAGS)));
    }
}
