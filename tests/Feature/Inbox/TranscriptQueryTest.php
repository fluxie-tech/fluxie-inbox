<?php

namespace Tests\Feature\Inbox;

use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\TranscriptQuery;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_keys;
use function count;
use function range;

/** A página da conversa: as últimas mensagens, o aviso de que há mais antigas e as notas do intervalo carregado. */
class TranscriptQueryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->ticket = Ticket::factory()->create();
    }

    private function mensagens(int $quantas): void
    {
        for ($n = 1; $n <= $quantas; $n++) {
            Message::factory()->for($this->ticket)->create(['body' => "msg-{$n}", 'sent_at' => now()->subMinutes($quantas - $n + 1)]);
        }
    }

    /**
     * O que a conversa mostra desde `$from` (sem ele, desde a abertura; `$tudo`: sem limite de baixo), pela abertura, o intervalo e o aviso.
     *
     * @param  array{sent_at: string, id: int}|null  $from
     * @return array{messages: Collection<int, Message>, notes: Collection<int, TicketNote>, hasMore: bool, capped: bool, oldest: array{sent_at: string, id: int}|null}
     */
    private function pagina(?array $from = null, bool $tudo = false): array
    {
        $query = app(TranscriptQuery::class);
        $from = $tudo ? null : ($from ?? $query->opening($this->ticket)['from']);
        $range = $query->range($this->admin, $this->ticket->id, $from, null);

        return [...$query->more($this->ticket, $from), 'messages' => $range['messages'], 'notes' => $range['notes'], 'oldest' => $from];
    }

    /** @return array{sent_at: string, id: int} o cursor da mensagem mais antiga do ticket */
    private function daPrimeira(): array
    {
        $oldest = $this->ticket->messages()->orderBy('sent_at')->orderBy('id')->firstOrFail();

        return ['sent_at' => $oldest->sent_at->format('Y-m-d H:i:s'), 'id' => $oldest->id];
    }

    public function test_traz_as_50_mais_recentes_e_avisa_que_ha_mais(): void
    {
        $this->mensagens(55);

        $page = $this->pagina();

        $this->assertCount(50, $page['messages']);
        $this->assertSame('msg-6', $page['messages']->first()?->body);
        $this->assertSame('msg-55', $page['messages']->last()?->body);
        $this->assertTrue($page['hasMore']);

        $all = $this->pagina(null, true);
        $this->assertCount(55, $all['messages']);
        $this->assertFalse($all['hasMore']);
    }

    public function test_has_more_e_falso_com_exatamente_50(): void
    {
        $this->mensagens(50);
        $this->assertFalse($this->pagina()['hasMore']);

        Message::factory()->for($this->ticket)->create(['sent_at' => now()->addMinute()]);
        $this->assertTrue($this->pagina()['hasMore']);
    }

    public function test_nota_nova_nao_some_com_mais_de_200_notas(): void
    {
        $this->mensagens(1);

        foreach (range(1, 204) as $n) {
            TicketNote::factory()->create(['ticket_id' => $this->ticket->id, 'body' => "nota-{$n}", 'created_at' => now()->addSeconds($n)]);
        }
        TicketNote::factory()->create(['ticket_id' => $this->ticket->id, 'body' => 'ULTIMA', 'created_at' => now()->addSeconds(300)]);

        $notes = $this->pagina()['notes'];

        $this->assertCount(205, $notes);
        $this->assertSame('ULTIMA', $notes->last()?->body);
    }

    public function test_nota_anterior_a_mais_antiga_carregada_so_vem_com_ver_anteriores(): void
    {
        $this->mensagens(60);
        // Entre a 5ª e a 6ª mensagem: fica fora da primeira página (50) e entra com 100.
        TicketNote::factory()->create(['ticket_id' => $this->ticket->id, 'body' => 'antiga', 'created_at' => now()->subMinutes(55)->subSeconds(30)]);

        $this->assertNotContains('antiga', $this->pagina()['notes']->pluck('body')->all());
        $this->assertContains('antiga', $this->pagina($this->daPrimeira())['notes']->pluck('body')->all());
    }

    public function test_nota_anterior_a_primeira_mensagem_aparece_sem_mais_anteriores(): void
    {
        $this->mensagens(10);
        TicketNote::factory()->create(['ticket_id' => $this->ticket->id, 'body' => 'antes de tudo', 'created_at' => now()->subHour()]);

        $page = $this->pagina();

        $this->assertFalse($page['hasMore']);
        $this->assertContains('antes de tudo', $page['notes']->pluck('body')->all());
    }

    public function test_cursor_considera_sent_at_e_nao_so_o_id(): void
    {
        $this->mensagens(60);
        $cursor = $this->pagina()['oldest'];
        // Id maior que todas, mas anterior a todas pelo horário (mensagem recuperada).
        $recuperada = Message::factory()->for($this->ticket)->create(['body' => 'recuperada', 'sent_at' => now()->subDay()]);

        $this->assertNotNull($cursor);
        $this->assertNotContains($recuperada->id, $this->pagina($cursor)['messages']->modelKeys());

        $older = app(TranscriptQuery::class)->older($this->ticket, $cursor);
        $this->assertNotNull($older);
        $bodies = $this->pagina($older)['messages']->pluck('body')->all();

        $this->assertSame(1, count(array_keys($bodies, 'recuperada', true)));
        $this->assertSame('recuperada', $bodies[0]);
    }

    public function test_ver_anteriores_nao_passa_do_teto(): void
    {
        $total = TranscriptQuery::MAX + 10;
        $rows = [];

        foreach (range(1, $total) as $n) {
            $rows[] = [
                'ticket_id' => $this->ticket->id, 'channel_id' => $this->ticket->channel_id, 'contact_id' => $this->ticket->contact_id,
                'wa_message_id' => "lote-{$n}", 'direction' => 'in', 'type' => 'text', 'body' => "m{$n}", 'origin' => 'contato',
                'sent_at' => now()->subSeconds($total - $n)->format('Y-m-d H:i:s'), 'created_at' => now(), 'updated_at' => now(),
            ];
        }

        Message::query()->insert($rows);
        // 975 na tela: a 36ª mais antiga é o cursor.
        $from = $this->ticket->messages()->orderBy('sent_at')->orderBy('id')->skip(35)->firstOrFail();
        $cursor = ['sent_at' => $from->sent_at->format('Y-m-d H:i:s'), 'id' => $from->id];
        $this->assertCount(975, $this->pagina($cursor)['messages']);

        $older = app(TranscriptQuery::class)->older($this->ticket, $cursor);
        $this->assertNotNull($older);
        $page = $this->pagina($older);

        $this->assertCount(TranscriptQuery::MAX, $page['messages']);
        $this->assertTrue($page['capped']);

        // No teto nem consulta: sem um "Ver anteriores" a mais.
        DB::enableQueryLog();
        $this->assertNull(app(TranscriptQuery::class)->older($this->ticket, $older));
        $this->assertCount(1, DB::getQueryLog());
    }

    private function consulta(): TranscriptQuery
    {
        return app(TranscriptQuery::class);
    }

    /** @return array{sent_at: string, id: int} */
    private function cursorDe(Message $message): array
    {
        return ['sent_at' => $message->sent_at->format('Y-m-d H:i:s'), 'id' => $message->id];
    }

    public function test_abertura_separa_a_viva_das_mais_novas(): void
    {
        $this->mensagens(TranscriptQuery::PAGE + 5);
        $todas = $this->ticket->messages()->orderBy('sent_at')->orderBy('id')->get();

        $abertura = $this->consulta()->opening($this->ticket);

        $this->assertSame($this->cursorDe($todas[5]), $abertura['from']);
        $this->assertSame($this->cursorDe($todas[count($todas) - TranscriptQuery::LIVE]), $abertura['live']);
    }

    public function test_abertura_sem_anteriores_e_com_poucas_mensagens(): void
    {
        $this->mensagens(TranscriptQuery::LIVE - 5);
        $this->assertSame(['from' => null, 'live' => null], $this->consulta()->opening($this->ticket));

        $outro = Ticket::factory()->create(['channel_id' => $this->ticket->channel_id]);
        Message::factory()->for($outro)->count(TranscriptQuery::PAGE)->create();
        $abertura = $this->consulta()->opening($outro);

        $this->assertNull($abertura['from']);
        $this->assertNotNull($abertura['live']);
    }

    public function test_intervalo_nao_sobrepoe_nem_perde_no_empate_de_segundo(): void
    {
        $t = now()->startOfSecond();
        $m = Message::factory()->for($this->ticket)->count(3)->sequence(['id' => 1], ['id' => 2], ['id' => 3])->create(['sent_at' => $t]);
        $corte = $this->cursorDe($m[1]);

        $cima = $this->consulta()->range($this->admin, $this->ticket->id, null, $corte);
        $baixo = $this->consulta()->range($this->admin, $this->ticket->id, $corte, null);

        $this->assertSame([1], $cima['messages']->pluck('id')->all());
        $this->assertSame([2, 3], $baixo['messages']->pluck('id')->all());
    }

    public function test_nota_no_segundo_do_cursor_vai_para_a_pagina_do_cursor(): void
    {
        $t = now()->startOfSecond();
        $a = Message::factory()->for($this->ticket)->create(['sent_at' => $t->copy()->subMinute()]);
        $b = Message::factory()->for($this->ticket)->create(['sent_at' => $t]);
        TicketNote::factory()->for($this->ticket)->create(['created_at' => $t]);
        $corte = $this->cursorDe($b);

        $cima = $this->consulta()->range($this->admin, $this->ticket->id, null, $corte);
        $baixo = $this->consulta()->range($this->admin, $this->ticket->id, $corte, null);

        $this->assertCount(0, $cima['notes']);
        $this->assertCount(1, $baixo['notes']);
        $this->assertSame([$a->id], $cima['messages']->pluck('id')->all());
    }

    public function test_lead_e_o_ultimo_item_antes_do_from(): void
    {
        $t = now()->startOfSecond();
        $antes = Message::factory()->for($this->ticket)->create(['sent_at' => $t->copy()->subMinutes(3)]);
        $from = Message::factory()->for($this->ticket)->create(['sent_at' => $t]);

        $lead = $this->consulta()->range($this->admin, $this->ticket->id, $this->cursorDe($from), null)['lead'];
        $this->assertSame($antes->id, $lead['message']?->id);

        $nota = TicketNote::factory()->for($this->ticket)->create(['created_at' => $t->copy()->subMinute()]);
        $lead = $this->consulta()->range($this->admin, $this->ticket->id, $this->cursorDe($from), null)['lead'];
        $this->assertNull($lead['message']);
        $this->assertSame($nota->created_at->getTimestamp(), $lead['at']->getTimestamp());

        $this->assertNull($this->consulta()->range($this->admin, $this->ticket->id, null, null)['lead']);
    }

    public function test_lead_no_mesmo_segundo_fica_com_a_nota(): void
    {
        $t = now()->startOfSecond();
        $from = Message::factory()->for($this->ticket)->create(['sent_at' => $t]);
        Message::factory()->for($this->ticket)->create(['sent_at' => $t->copy()->subMinute()]);
        $nota = TicketNote::factory()->for($this->ticket)->create(['created_at' => $t->copy()->subMinute()]);

        $lead = $this->consulta()->range($this->admin, $this->ticket->id, $this->cursorDe($from), null)['lead'];

        $this->assertNull($lead['message']);
        $this->assertSame($nota->created_at->getTimestamp(), $lead['at']->getTimestamp());
    }

    public function test_cursor_sem_as_chaves_devolve_intervalo_vazio_sem_erro(): void
    {
        $this->mensagens(3);
        $agora = ['sent_at' => now()->format('Y-m-d H:i:s')];

        foreach ([[[], null], [$agora, null], [null, $agora], [['id' => 1], ['id' => 2]]] as [$from, $to]) {
            $r = $this->consulta()->range($this->admin, $this->ticket->id, $from, $to);

            $this->assertCount(0, $r['messages']);
            $this->assertCount(0, $r['notes']);
            $this->assertNull($r['lead']);
        }
    }

    public function test_citada_ganha_ancora_quando_a_original_existe_no_ticket(): void
    {
        $t = now()->startOfSecond();
        $original = Message::factory()->for($this->ticket)->create(['sent_at' => $t->copy()->subMinutes(5)]);
        $alheia = Message::factory()->for(Ticket::factory()->create(['channel_id' => $this->ticket->channel_id]))->create();
        $a = Message::factory()->for($this->ticket)->create(['sent_at' => $t, 'quoted_wa_message_id' => $original->wa_message_id]);
        Message::factory()->for($this->ticket)->create(['sent_at' => $t->copy()->addSecond(), 'quoted_wa_message_id' => $alheia->wa_message_id]);
        Message::factory()->for($this->ticket)->create(['sent_at' => $t->copy()->addSeconds(2), 'quoted_wa_message_id' => 'NAOEXISTE']);

        $quoted = $this->consulta()->range($this->admin, $this->ticket->id, $this->cursorDe($a), null)['quoted'];

        $this->assertSame([$original->wa_message_id => $original->id], $quoted);
    }

    public function test_intervalo_de_ticket_invisivel_nao_devolve_nada(): void
    {
        $this->mensagens(2);
        $this->ticketEvent($this->ticket, 'claimed', now());
        $agente = User::factory()->create();
        $this->ticket->update(['sector_id' => Sector::factory()->create()->id]);

        $r = $this->consulta()->range($agente, $this->ticket->id, null, null);

        $this->assertCount(0, $r['messages']);
        $this->assertCount(0, $r['notes']);
        $this->assertCount(0, $r['events']);
        $this->assertNull($r['lead']);
        $this->assertSame([], $r['quoted']);
    }

    public function test_more_diz_se_ha_anteriores_e_se_bateu_no_teto(): void
    {
        $this->mensagens(3);
        $segunda = $this->ticket->messages()->orderBy('sent_at')->skip(1)->firstOrFail();

        $this->assertSame(['hasMore' => true, 'capped' => false], $this->consulta()->more($this->ticket, $this->cursorDe($segunda)));
        $this->assertSame(['hasMore' => false, 'capped' => false], $this->consulta()->more($this->ticket, null));
    }

    public function test_assinatura_das_notas_e_dos_eventos_por_pagina(): void
    {
        $t = now()->startOfSecond();
        $corte = Message::factory()->for($this->ticket)->create(['sent_at' => $t]);
        $antes = TicketNote::factory()->for($this->ticket)->create(['created_at' => $t->copy()->subMinute()]);
        $noCursor = TicketNote::factory()->for($this->ticket)->create(['created_at' => $t]);
        $depois = TicketNote::factory()->for($this->ticket)->create(['created_at' => $t->copy()->addMinute()]);
        $eventoAntes = $this->ticketEvent($this->ticket, 'claimed', $t->copy()->subMinute());
        $eventoNoCursor = $this->ticketEvent($this->ticket, 'closed', $t);
        // Um tipo que a conversa não mostra não muda a assinatura.
        $this->ticketEvent($this->ticket, 'sla_breached', $t->copy()->addMinute());
        $cursor = $this->cursorDe($corte);
        $paginas = [['id' => 1, 'from' => null, 'to' => $cursor], ['id' => 2, 'from' => $cursor, 'to' => null]];

        $this->assertSame([
            1 => ['notes' => '1:'.$antes->id, 'events' => '1:'.$eventoAntes->id],
            2 => ['notes' => '2:'.$depois->id, 'events' => '1:'.$eventoNoCursor->id],
        ], $this->consulta()->signatures($this->ticket, $paginas));
        $this->assertGreaterThan($antes->id, $noCursor->id);
        $this->assertSame([1 => ['notes' => '3:'.$depois->id, 'events' => '2:'.$eventoNoCursor->id]], $this->consulta()->signatures($this->ticket, [['id' => 1, 'from' => null, 'to' => null]]));

        TicketNote::query()->where('ticket_id', $this->ticket->id)->delete();
        TicketEvent::query()->where('ticket_id', $this->ticket->id)->delete();
        $vazio = ['notes' => '0:0', 'events' => '0:0'];
        $this->assertSame([1 => $vazio, 2 => $vazio], $this->consulta()->signatures($this->ticket, $paginas));

        // Ticket ilegível (o chamador não o leu): tudo "0:0".
        $this->assertSame([1 => $vazio, 2 => $vazio], $this->consulta()->signatures(null, $paginas));
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function tiposDeEvento(): array
    {
        return [
            'assumiu' => ['claimed', true], 'transferiu' => ['transferred', true], 'reatribuiu' => ['reassigned', true], 'tomou' => ['taken_over', true], 'encerrou' => ['closed', true],
            'desfez a transferência' => ['transfer_undone', true], 'desfez o encerramento' => ['close_undone', true], 'reabriu' => ['reopened', true],
            'a automação encaminhou' => ['bot_handoff', false], 'abriu' => ['opened', false], 'mensagem enviada' => ['message_out', false], 'SLA estourou' => ['sla_breached', false],
        ];
    }

    #[DataProvider('tiposDeEvento')]
    public function test_intervalo_traz_so_os_eventos_que_viram_linha_da_conversa(string $tipo, bool $entra): void
    {
        $this->ticketEvent($this->ticket, $tipo, now());

        $eventos = $this->consulta()->range($this->admin, $this->ticket->id, null, null)['events'];

        $this->assertSame($entra ? [$tipo] : [], $eventos->pluck('type')->all());
    }

    public function test_evento_no_segundo_do_cursor_vai_para_a_pagina_do_cursor_e_e_o_lead_da_seguinte(): void
    {
        $t = now()->startOfSecond();
        Message::factory()->for($this->ticket)->create(['sent_at' => $t->copy()->subMinute()]);
        $b = Message::factory()->for($this->ticket)->create(['sent_at' => $t]);
        $noCursor = $this->ticketEvent($this->ticket, 'claimed', $t);
        $antes = $this->ticketEvent($this->ticket, 'transferred', $t->copy()->subSeconds(30));
        $corte = $this->cursorDe($b);

        $cima = $this->consulta()->range($this->admin, $this->ticket->id, null, $corte);
        $baixo = $this->consulta()->range($this->admin, $this->ticket->id, $corte, null);

        $this->assertSame([$antes->id], $cima['events']->modelKeys());
        $this->assertSame([$noCursor->id], $baixo['events']->modelKeys());

        // O evento antes do cursor, e depois da mensagem anterior, é o lead da página seguinte (ele e a nota do mesmo segundo: o evento vence).
        $lead = $this->consulta()->range($this->admin, $this->ticket->id, $corte, null)['lead'];
        $this->assertNull($lead['message']);
        $this->assertSame($antes->created_at->getTimestamp(), $lead['at']->getTimestamp());

        TicketNote::factory()->for($this->ticket)->create(['created_at' => $t->copy()->subSeconds(30)]);
        $lead = $this->consulta()->range($this->admin, $this->ticket->id, $corte, null)['lead'];
        $this->assertSame($antes->created_at->getTimestamp(), $lead['at']->getTimestamp());
    }

    public function test_sem_anteriores_o_cursor_de_ver_anteriores_e_nulo(): void
    {
        $first = Message::factory()->for($this->ticket)->create();

        $this->assertNull($this->consulta()->older($this->ticket, $this->cursorDe($first)));
    }

    public function test_notas_levam_os_nomes_de_quem_foi_mencionado(): void
    {
        [$ana, $beto] = [User::factory()->create(['name' => 'Ana']), User::factory()->create(['name' => 'Beto'])];
        $notes = [
            'duas' => TicketNote::factory()->for($this->ticket)->create(['mentions' => [$beto->id, $ana->id]]),
            'uma' => TicketNote::factory()->for($this->ticket)->create(['mentions' => [$beto->id]]),
            'nula' => TicketNote::factory()->for($this->ticket)->create(['mentions' => null]),
            'vazia' => TicketNote::factory()->for($this->ticket)->create(['mentions' => []]),
        ];

        $range = $this->consulta()->range($this->admin, $this->ticket->id, null, null)['notes'];

        $names = fn (string $key): mixed => $range->firstWhere('id', $notes[$key]->id)?->getRelation('mentionedNames');
        $this->assertSame(['Ana', 'Beto'], $names('duas'));
        $this->assertSame(['Beto'], $names('uma'));
        $this->assertSame([], $names('nula'));
        $this->assertSame([], $names('vazia'));
    }

    public function test_lead_e_o_mais_recente_entre_mensagem_nota_e_evento(): void
    {
        $t = now()->startOfSecond();
        $from = Message::factory()->for($this->ticket)->create(['sent_at' => $t]);
        $at = fn (int $minutes): CarbonInterface => $t->copy()->subMinutes($minutes);
        $lead = fn (): array => $this->consulta()->range($this->admin, $this->ticket->id, $this->cursorDe($from), null)['lead'];

        // Só uma nota antes: sem mensagem, a nota é o lead.
        $nota = TicketNote::factory()->for($this->ticket)->create(['created_at' => $at(3)]);
        $this->assertNull($lead()['message']);
        $this->assertSame($at(3)->getTimestamp(), $lead()['at']->getTimestamp());

        // O evento mais novo que a nota vence; o mais velho perde.
        $evento = $this->ticketEvent($this->ticket, 'claimed', $at(2));
        $this->assertSame($at(2)->getTimestamp(), $lead()['at']->getTimestamp());
        $evento->forceFill(['created_at' => $at(5)])->save();
        $this->assertSame($at(3)->getTimestamp(), $lead()['at']->getTimestamp());

        // Uma mensagem mais nova que os dois vence; a mais velha perde.
        $mensagem = Message::factory()->for($this->ticket)->create(['sent_at' => $at(1)]);
        $this->assertSame($mensagem->id, $lead()['message']?->id);
        $mensagem->forceFill(['sent_at' => $at(9)])->save();
        $this->assertNull($lead()['message']);
        $this->assertSame($nota->created_at->getTimestamp(), $lead()['at']->getTimestamp());
    }
}
