<?php

namespace Tests\Feature\Livewire;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\TranscriptQuery;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_column;
use function array_filter;
use function array_keys;
use function array_slice;
use function json_encode;
use function str_contains;

/** O casco da conversa: monta uma página por intervalo, só se redesenha quando a lista muda e nunca quebra com snapshot de versão antiga. */
class TranscriptShellTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->admin()->create();
        $this->ticket = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);
    }

    private function mensagens(int $quantas): void
    {
        $t = now()->startOfSecond()->subHours(2);

        for ($n = 1; $n <= $quantas; $n++) {
            Message::factory()->for($this->ticket)->create(['body' => "msg-{$n};", 'sent_at' => $t->copy()->addMinutes($n), 'direction' => MessageDirection::IN, 'origin' => MessageOrigin::CONTATO]);
        }
    }

    public function test_abrir_monta_uma_selada_e_a_viva(): void
    {
        $this->mensagens(TranscriptQuery::PAGE);
        $t = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id]);

        $t->assertSee('msg-1;')->assertSee('msg-'.TranscriptQuery::PAGE.';')->assertDontSee('Nenhuma mensagem neste atendimento ainda.');
    }

    public function test_abrir_com_poucas_mensagens_monta_so_a_viva_e_vazia_mostra_o_estado_vazio(): void
    {
        $this->mensagens(TranscriptQuery::LIVE - 5);
        $t = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id]);

        $t->assertDontSee('Nenhuma mensagem neste atendimento ainda.');

        $vazia = Ticket::factory()->create(['channel_id' => $this->ticket->channel_id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);
        $v = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $vazia->id]);

        $v->assertSee('Nenhuma mensagem neste atendimento ainda.')->assertSet('empty', true);
    }

    public function test_ver_anteriores_sem_acesso_ao_ticket_nao_muda_as_paginas(): void
    {
        $this->mensagens(TranscriptQuery::PAGE * 2);
        $agente = User::factory()->create();
        $this->ticket->update(['assigned_user_id' => $agente->id]);
        $t = Livewire::actingAs($agente)->test(Transcript::class, ['ticketId' => $this->ticket->id]);
        $antes = $t->get('pages');

        $this->ticket->update(['assigned_user_id' => $this->me->id]);
        $t->call('loadOlder')->assertHasNoErrors();

        $this->assertSame($antes, $t->get('pages'));
    }

    public function test_sem_usuario_logado_a_conversa_nao_marca_visto_nem_redesenha(): void
    {
        $this->mensagens(3);
        $t = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id]);
        $this->ticket->update(['agent_seen_at' => null]);

        auth()->forgetUser();

        $t->call('seen')->assertNotDispatched('ticket-seen');
        $this->assertArrayNotHasKey('html', $t->call('refresh')->effects);
        $this->assertNull($this->ticket->fresh()?->agent_seen_at);
    }

    public function test_evento_do_ticket_sem_acesso_esvazia_a_conversa(): void
    {
        $this->mensagens(TranscriptQuery::PAGE * 2);
        $agente = User::factory()->create();
        $this->ticket->update(['assigned_user_id' => $agente->id]);
        $t = Livewire::actingAs($agente)->test(Transcript::class, ['ticketId' => $this->ticket->id]);
        $antes = $t->get('pages');

        // Perdeu a leitura (outro responsável, sem setor em comum): a conversa esvazia, as páginas seguem as mesmas.
        $this->ticket->update(['assigned_user_id' => $this->me->id]);
        $t->dispatch('echo-private:ticket.'.$this->ticket->id.',.ticket.updated', ['ticket_id' => $this->ticket->id])
            ->assertOk()->assertSet('empty', true)
            ->assertDontSee('Ver mensagens anteriores')->assertDontSee('Para ver mensagens mais antigas');

        $this->assertSame($antes, $t->get('pages'));
    }

    public function test_ver_anteriores_remonta_a_pagina_antiga_com_o_lead_na_mesma_resposta(): void
    {
        $this->mensagens(TranscriptQuery::PAGE * 2 + 20);
        $t = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id])->assertSee('Ver mensagens anteriores');
        $t->assertDontSee('msg-1;');

        $t->call('loadOlder')->assertSee('Ver mensagens anteriores');
        $t->call('loadOlder');

        $t->assertSee('msg-1;');
        $this->assertNull($t->get('pages')[0]['from']);
        $t->assertDontSee('Ver mensagens anteriores');
    }

    public function test_conversa_so_com_nota_nao_e_vazia(): void
    {
        TicketNote::factory()->for($this->ticket)->create(['body' => 'so-nota']);

        Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id])->assertSet('empty', false)->assertSee('so-nota')->assertDontSee('Nenhuma mensagem');
    }

    public function test_conversa_vazia_que_recebe_a_primeira_mensagem_deixa_de_ser_vazia(): void
    {
        $t = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id])->assertSet('empty', true);

        $this->mensagens(1);
        $t->dispatch('transcript-refresh')->assertSet('empty', false)->assertDontSee('Nenhuma mensagem neste atendimento ainda.');
    }

    public function test_snapshot_antigo_sem_as_propriedades_novas_reconstroi_em_vez_de_quebrar(): void
    {
        $this->mensagens(3);

        foreach (['transcript-refresh', 'realtime-reconnected'] as $evento) {
            $t = Livewire::actingAs($this->me)->test(TranscriptSemEstado::class, ['ticketId' => $this->ticket->id]);
            $t->dispatch($evento)->assertOk();
            $this->assertNotSame([], $t->get('pages'));
        }

        $t = Livewire::actingAs($this->me)->test(TranscriptSemEstado::class, ['ticketId' => $this->ticket->id]);
        $t->dispatch('echo-private:ticket.'.$this->ticket->id.',.message.created', ['ticket_id' => $this->ticket->id, 'direction' => 'out', 'message_id' => 1])->assertOk();
        $t->call('loadOlder')->assertOk();
    }

    public function test_status_avisa_a_pagina_viva_e_mensagem_nova_deixa_que_ela_mesma_ouca(): void
    {
        $this->mensagens(2);
        $t = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id]);
        $canal = 'echo-private:ticket.'.$this->ticket->id;
        $viva = 'transcript-page.'.$this->ticket->id.'.1';

        Message::factory()->for($this->ticket)->create(['sent_at' => now()]);
        $t->dispatch($canal.',.message.status', ['ticket_id' => (string) $this->ticket->id])->assertDispatched($viva, animate: false);

        Message::factory()->for($this->ticket)->create(['sent_at' => now()]);
        $t->dispatch($canal.',.message.created', ['ticket_id' => $this->ticket->id, 'direction' => 'out'])->assertNotDispatched($viva);
    }

    public function test_ver_anteriores_numera_a_pagina_nova_com_as_assinaturas(): void
    {
        $this->mensagens(TranscriptQuery::PAGE * 2 + 20);
        $t = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id]);
        $proxima = $t->get('nextPage');

        $t->call('loadOlder');
        $t->call('loadOlder');

        $pages = $t->get('pages');
        $this->assertSame($proxima + 2, $t->get('nextPage'));
        $this->assertSame([$proxima + 1, $proxima, ...array_slice(array_column($pages, 'id'), 2)], array_column($pages, 'id'));
        $this->assertSame(['id', 'from', 'to', 'notes', 'events'], array_keys($pages[0]));
    }

    public function test_ver_anteriores_nao_repete_a_consulta_do_que_ainda_ha(): void
    {
        $this->mensagens(TranscriptQuery::PAGE * 2 + 20);
        $t = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id]);
        $count = [];
        DB::listen(function (QueryExecuted $query) use (&$count): void {
            $key = $query->sql.json_encode($query->bindings);
            $count[$key] = ($count[$key] ?? 0) + 1;
        });

        $t->call('loadOlder');

        $repeated = array_filter($count, fn (int $n, string $sql): bool => $n > 1 && str_contains($sql, '"messages"') && (str_contains($sql, 'exists') || str_contains($sql, 'count(')), ARRAY_FILTER_USE_BOTH);
        $this->assertSame([], array_keys($repeated));
    }

    public function test_o_que_o_casco_entrega_a_view(): void
    {
        $this->mensagens(3);
        $nota = TicketNote::factory()->for($this->ticket)->create();
        $ultima = Message::query()->where('ticket_id', $this->ticket->id)->max('id');
        $t = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id]);

        $t->assertViewHas('pages', $t->get('pages'))->assertViewHas('hasMore', false)->assertViewHas('capped', false)->assertViewHas('empty', false)
            ->assertViewHas('newestId', $ultima)->assertViewHas('newestNoteId', $nota->id)->assertViewHas('ticketId', $this->ticket->id)->assertViewHas('liveBase', null);

        $t->set('visible', false)->dispatch('echo-private:ticket.'.$this->ticket->id.',.ticket.updated', ['ticket_id' => $this->ticket->id]);
        $t->assertSet('liveBase', $ultima);
    }

    /** @return array<string, array{class-string<Transcript>}> */
    public static function snapshotsPelaMetade(): array
    {
        return ['sem as páginas' => [TranscriptSemPaginas::class], 'sem o syncedAt' => [TranscriptSemSyncedAt::class]];
    }

    /** @param  class-string<Transcript>  $class */
    #[DataProvider('snapshotsPelaMetade')]
    public function test_snapshot_com_so_uma_das_duas_propriedades_novas_reconstroi_sem_sincronizar(string $class): void
    {
        $this->mensagens(3);
        $t = Livewire::actingAs($this->me)->test($class, ['ticketId' => $this->ticket->id]);

        $t->dispatch('transcript-refresh')->assertOk()->assertSet('liveBase', null);

        $this->assertNotSame([], $t->get('pages'));
    }
}

/** O casco como uma aba aberta antes do deploy o devolve: sem `pages`, `syncedAt` e as demais propriedades novas a cada requisição. */
class TranscriptSemEstado extends Transcript
{
    public function hydrate(): void
    {
        $this->pages = [];
        $this->nextPage = 1;
        $this->newestId = 0;
        $this->syncedAt = '';
        $this->seenUpdates = [];
        $this->newestNoteId = 0;
        $this->canReply = false;
        $this->day = '';
        $this->empty = true;
    }
}

/** Só o `syncedAt` falta no snapshot de antes do deploy. */
class TranscriptSemSyncedAt extends Transcript
{
    public function hydrate(): void
    {
        $this->syncedAt = '';
    }
}

/** Só as `pages` faltam no snapshot de antes do deploy. */
class TranscriptSemPaginas extends Transcript
{
    public function hydrate(): void
    {
        $this->pages = [];
    }
}
