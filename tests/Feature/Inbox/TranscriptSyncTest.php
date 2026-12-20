<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\TranscriptQuery;
use App\Services\Inbox\TranscriptSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_column;
use function range;
use function substr;

/** A decisão do casco da conversa, direto na classe: quem avisar, o que reconstruir e o que selar. */
class TranscriptSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    /** @var list<Message> */
    private array $old = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Meio-dia em São Paulo: perto da meia-noite, o avanço do relógio virava o dia e as páginas eram avisadas.
        Carbon::setTestNow('2026-12-11 15:00:00');

        $this->me = User::factory()->admin()->create();
        $this->ticket = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'assigned_user_id' => $this->me->id]);

        // Duas páginas: a selada (as 5 primeiras) e a viva (a 6ª em diante).
        for ($i = 0; $i < 8; $i++) {
            $this->old[] = Message::factory()->for($this->ticket)->create(['sent_at' => now()->subHour()->addSeconds($i * 10)]);
        }

        Carbon::setTestNow(now()->addMinute()->startOfSecond());
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        $cut = TranscriptQuery::cursor($this->old[5]);
        $pages = [['id' => 1, 'from' => null, 'to' => $cut, 'notes' => '0:0', 'events' => '0:0'], ['id' => 2, 'from' => $cut, 'to' => null, 'notes' => '0:0', 'events' => '0:0']];

        return [
            'pages' => $pages, 'nextPage' => 3, 'newestId' => $this->old[7]->id, 'syncedAt' => now()->format('Y-m-d H:i:s'), 'seenUpdates' => [],
            'canReply' => $this->me->can('reply', $this->ticket), 'day' => now()->timezone(config()->string('app.display_timezone'))->format('Y-m-d'), 'empty' => false,
        ];
    }

    private function decide(array $state, array $payload = [], bool $all = false): array
    {
        return app(TranscriptSync::class)->run($this->me, $this->ticket, $state, $payload, $all);
    }

    public function test_ticket_ilegivel_esvazia_o_casco(): void
    {
        $state = $this->state();

        $result = app(TranscriptSync::class)->run(User::factory()->create(), null, $state, []);

        $this->assertTrue($result['render']);
        $this->assertTrue($result['state']['empty']);
        $this->assertSame(array_column($state['pages'], 'id'), $result['notify']);
        $this->assertSame($state['pages'], $result['state']['pages']);
    }

    public function test_status_de_mensagem_avisa_so_a_dona(): void
    {
        $payload = fn (Message $m): array => ['type' => 'message.status', 'message_id' => $m->id];

        $this->assertSame([1], $this->decide($this->state(), $payload($this->old[0]))['notify']);
        $this->assertSame([2], $this->decide($this->state(), $payload($this->old[6]))['notify']);

        $state = $this->state();
        $state['pages'][0]['from'] = TranscriptQuery::cursor($this->old[2]);

        $this->assertSame([], $this->decide($state, $payload($this->old[0]))['notify']);
    }

    public function test_status_de_mensagem_que_nao_e_do_ticket_nao_avisa_nem_marca_versao(): void
    {
        $other = Message::factory()->for(Ticket::factory()->create(['channel_id' => $this->ticket->channel_id]))->create();

        $result = $this->decide($this->state(), ['type' => 'message.status', 'message_id' => $other->id]);

        $this->assertSame([], $result['notify']);
        $this->assertSame([], $result['state']['seenUpdates']);
    }

    public function test_delta_vazio_mantem_newest_id_e_avanca_synced_at(): void
    {
        $state = $this->state();
        Carbon::setTestNow(now()->addSeconds(30));
        $result = $this->decide($state);

        $this->assertSame($state['newestId'], $result['state']['newestId']);
        $this->assertSame(now()->format('Y-m-d H:i:s'), $result['state']['syncedAt']);
        $this->assertSame([], $result['notify']);
        $this->assertFalse($result['render']);
    }

    public function test_newest_id_vem_do_delta(): void
    {
        $state = $this->state();
        $a = Message::factory()->for($this->ticket)->create(['sent_at' => now()]);
        $b = Message::factory()->for($this->ticket)->create(['sent_at' => now()]);

        $this->assertSame($b->id, $this->decide($state)['state']['newestId']);
        $this->assertGreaterThan($a->id, $b->id);

        Message::query()->whereKey([$a->id, $b->id])->delete();

        // Só uma mensagem antiga com `updated_at` novo: o `newestId` não anda nem recua.
        $state = $this->state();
        Message::query()->whereKey($this->old[0]->id)->update(['updated_at' => now()]);

        $result = $this->decide($state);
        $this->assertSame($state['newestId'], $result['state']['newestId']);
        $this->assertSame([1], $result['notify']);
    }

    public function test_live_listens_nao_avisa_a_viva(): void
    {
        $state = $this->state();
        Message::factory()->for($this->ticket)->create(['sent_at' => now()]);

        $this->assertSame([2], $this->decide($state)['notify']);
        $this->assertSame([], app(TranscriptSync::class)->run($this->me, $this->ticket, $state, [], liveListens: true)['notify']);

        // Passando de SEAL, sela igual: a viva antiga remonta no casco, sem aviso.
        for ($i = 0; $i < TranscriptQuery::SEAL; $i++) {
            Message::factory()->for($this->ticket)->create(['sent_at' => now()]);
        }

        $result = app(TranscriptSync::class)->run($this->me, $this->ticket, $state, [], liveListens: true);

        $this->assertTrue($result['render']);
        $this->assertCount(3, $result['state']['pages']);
        $this->assertSame(4, $result['state']['nextPage']);
        $this->assertSame([], $result['notify']);
    }

    public function test_newest_id_nao_recua_com_mensagem_revogada(): void
    {
        $state = $this->state();
        Message::query()->whereKey($this->old[7]->id)->update(['revoked_at' => now(), 'updated_at' => now()]);

        $result = $this->decide($state);

        $this->assertSame($state['newestId'], $result['state']['newestId']);
        $this->assertFalse($result['state']['empty']);
    }

    public function test_mensagem_anterior_a_viva_reconstroi(): void
    {
        $state = $this->state();
        Message::factory()->for($this->ticket)->create(['sent_at' => $this->old[1]->sent_at->copy()->addSeconds(5)]);

        $result = $this->decide($state);

        $this->assertTrue($result['render']);
        $this->assertSame([], $result['notify']);
        $this->assertSame([3, 4], array_column($result['state']['pages'], 'id'));
        $this->assertSame(array_column($state['pages'], 'from'), array_column($result['state']['pages'], 'from'));
        $this->assertSame(array_column($state['pages'], 'to'), array_column($result['state']['pages'], 'to'));
        $this->assertSame(5, $result['state']['nextPage']);
    }

    /** @return array<string, array{0: bool}> */
    public static function paginas(): array
    {
        return ['na selada' => [true], 'na viva' => [false]];
    }

    #[DataProvider('paginas')]
    public function test_evento_novo_avisa_a_pagina_dona_e_a_seguinte_sem_reconstruir(bool $naSelada): void
    {
        $state = $this->state();
        // A selada vai de ninguém até old[5]; a viva, de old[5] em diante.
        $quando = $naSelada ? $this->old[2]->sent_at->copy()->addSeconds(5) : $this->old[7]->sent_at->copy()->addSeconds(5);
        $this->ticketEvent($this->ticket, 'claimed', $quando);

        $result = $this->decide($state);

        // Na selada avisa as duas (o lead da viva pode ter mudado); na viva, só ela (não há página depois).
        $this->assertSame($naSelada ? [1, 2] : [2], $result['notify']);
        $this->assertSame(array_column($state['pages'], 'id'), array_column($result['state']['pages'], 'id'));
        $this->assertSame(array_column($state['pages'], 'from'), array_column($result['state']['pages'], 'from'));
        $this->assertSame(array_column($state['pages'], 'to'), array_column($result['state']['pages'], 'to'));
        $this->assertSame($state['nextPage'], $result['state']['nextPage']);
        $this->assertSame($state['newestId'], $result['state']['newestId']);
        $this->assertFalse($result['render']);
        $this->assertSame($naSelada ? '1:' : '0:', substr($result['state']['pages'][0]['events'], 0, 2));

        // Sem evento novo o aviso não repete.
        $this->assertSame([], $this->decide($result['state'])['notify']);
    }

    /** @return array{0: Ticket, 1: int} Ticket com 60 mensagens (viva e selada ao abrir) e uma nota na viva, e o id da nota. */
    private function longTicket(): array
    {
        $ticket = Ticket::factory()->create(['channel_id' => $this->ticket->channel_id, 'assigned_user_id' => $this->me->id, 'status' => TicketStatus::EM_ATENDIMENTO]);

        foreach (range(0, 59) as $i) {
            Message::factory()->for($ticket)->create(['sent_at' => now()->subHour()->addSeconds($i * 10), 'updated_at' => now()->subHour()]);
        }

        return [$ticket, TicketNote::factory()->create(['ticket_id' => $ticket->id, 'created_at' => now()])->id];
    }

    public function test_abrir_devolve_o_estado_que_o_casco_montava(): void
    {
        [$ticket, $noteId] = $this->longTicket();
        $ids = Message::query()->where('ticket_id', $ticket->id)->orderBy('sent_at')->orderBy('id')->pluck('id');

        $opened = app(TranscriptSync::class)->open($this->me, $ticket);
        $state = $opened['state'];

        $this->assertSame([1, 2], array_column($state['pages'], 'id'));
        $this->assertSame(TranscriptQuery::cursor(Message::query()->find($ids[10])), $state['pages'][0]['from']);
        $this->assertSame(TranscriptQuery::cursor(Message::query()->find($ids[45])), $state['pages'][0]['to']);
        $this->assertSame($state['pages'][0]['to'], $state['pages'][1]['from']);
        $this->assertNull($state['pages'][1]['to']);
        $this->assertSame(['0:0', '1:'.$noteId], array_column($state['pages'], 'notes'));
        $this->assertSame(['0:0', '0:0'], array_column($state['pages'], 'events'));
        $this->assertSame(3, $state['nextPage']);
        $this->assertSame($ids->last(), $state['newestId']);
        $this->assertSame([], $state['seenUpdates']);
        $this->assertTrue($state['canReply']);
        $this->assertSame(now()->timezone(config()->string('app.display_timezone'))->format('Y-m-d'), $state['day']);
        $this->assertFalse($state['empty']);
        $this->assertSame(now()->format('Y-m-d H:i:s'), $state['syncedAt']);
        $this->assertSame($noteId, $opened['newestNoteId']);
    }

    public function test_abrir_guarda_a_mensagem_mexida_agora_em_seen_updates(): void
    {
        [$ticket] = $this->longTicket();
        $moved = Message::factory()->for($ticket)->create(['sent_at' => now()->subMinute(), 'updated_at' => now()]);

        $state = app(TranscriptSync::class)->open($this->me, $ticket)['state'];

        $this->assertSame([$moved->id => now()->format('Y-m-d H:i:s')], $state['seenUpdates']);
    }

    public function test_abrir_ticket_ilegivel_devolve_estado_vazio(): void
    {
        $opened = app(TranscriptSync::class)->open(User::factory()->create(), null);

        $this->assertSame([['id' => 1, 'from' => null, 'to' => null, 'notes' => '0:0', 'events' => '0:0']], $opened['state']['pages']);
        $this->assertSame(2, $opened['state']['nextPage']);
        $this->assertSame(0, $opened['state']['newestId']);
        $this->assertSame([], $opened['state']['seenUpdates']);
        $this->assertFalse($opened['state']['canReply']);
        $this->assertTrue($opened['state']['empty']);
        $this->assertSame(0, $opened['newestNoteId']);
    }

    public function test_status_grava_a_versao_vista_e_nao_pede_render(): void
    {
        $result = $this->decide($this->state(), ['type' => 'message.status', 'message_id' => $this->old[0]->id]);

        $this->assertSame([$this->old[0]->id => $this->old[0]->updated_at?->format('Y-m-d H:i:s')], $result['state']['seenUpdates']);
        $this->assertFalse($result['render']);
    }

    public function test_mensagem_exatamente_no_cursor_pertence_a_pagina_que_comeca_nele(): void
    {
        // old[5] é o corte: fecha a selada (exclusive) e abre a viva (inclusive).
        Message::query()->whereKey($this->old[5]->id)->update(['updated_at' => now()]);

        $this->assertSame([2], $this->decide($this->state())['notify']);
    }

    public function test_mensagem_vista_na_ultima_sincronizacao_nao_avisa_de_novo(): void
    {
        $newest = $this->old[7];
        Message::query()->whereKey($newest->id)->update(['updated_at' => now()]);
        $state = $this->state();
        $state['seenUpdates'] = [$newest->id => now()->format('Y-m-d H:i:s')];

        $this->assertSame([], $this->decide($state)['notify']);
    }

    public function test_mensagem_mexida_com_o_id_do_newest_fora_da_viva_avisa_sem_reconstruir(): void
    {
        // old[7] é o newestId do estado, mas foi enviada (sent_at) antes do corte: cai na selada.
        Message::query()->whereKey($this->old[7]->id)->update(['sent_at' => $this->old[1]->sent_at->copy()->addSecond(), 'updated_at' => now()]);

        $result = $this->decide($this->state());

        $this->assertSame([1], $result['notify']);
        $this->assertFalse($result['render']);
        $this->assertSame([1, 2], array_column($result['state']['pages'], 'id'));
    }

    public function test_mensagem_antes_da_pagina_mais_antiga_nao_avisa_ninguem(): void
    {
        $state = $this->state();
        $state['pages'][0]['from'] = TranscriptQuery::cursor($this->old[2]);
        Message::query()->whereKey($this->old[0]->id)->update(['updated_at' => now()]);

        $this->assertSame([], $this->decide($state)['notify']);
    }

    public function test_pagina_avisada_pela_mensagem_e_pela_nota_avisa_uma_vez_so(): void
    {
        Message::query()->whereKey($this->old[0]->id)->update(['updated_at' => now()]);
        TicketNote::factory()->create(['ticket_id' => $this->ticket->id, 'created_at' => $this->old[1]->sent_at]);

        // A página 1 vem do delta e da assinatura; a 2 vem de a assinatura da 1 ter mudado.
        $this->assertSame([1, 2], $this->decide($this->state())['notify']);
    }

    public function test_reconstruir_nao_avisa_as_paginas_remontadas_nem_com_todos(): void
    {
        Message::factory()->for($this->ticket)->create(['sent_at' => $this->old[1]->sent_at->copy()->addSeconds(5)]);

        $result = $this->decide($this->state(), all: true);

        $this->assertSame([3, 4], array_column($result['state']['pages'], 'id'));
        $this->assertSame([], $result['notify']);
        $this->assertTrue($result['render']);
    }

    public function test_mensagem_sem_horario_de_atualizacao_novo_e_avisada_sem_quebrar(): void
    {
        $nova = Message::factory()->for($this->ticket)->create(['sent_at' => now()]);
        Message::query()->whereKey($nova->id)->update(['updated_at' => null]);

        $result = $this->decide($this->state());

        $this->assertSame([2], $result['notify']);
        $this->assertSame([], $result['state']['seenUpdates']);
    }

    public function test_abrir_guarda_todas_as_mensagens_mexidas_agora_e_nota_zero_sem_notas(): void
    {
        $moved = [
            Message::factory()->for($this->ticket)->create(['sent_at' => now()->subMinute(), 'updated_at' => now()]),
            Message::factory()->for($this->ticket)->create(['sent_at' => now()->subSeconds(30), 'updated_at' => now()]),
        ];

        $opened = app(TranscriptSync::class)->open($this->me, $this->ticket);

        $stamp = now()->format('Y-m-d H:i:s');
        $this->assertEqualsCanonicalizing([$moved[0]->id => $stamp, $moved[1]->id => $stamp], $opened['state']['seenUpdates']);
        $this->assertSame(0, $opened['newestNoteId']);
    }
}
