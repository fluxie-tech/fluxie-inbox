<?php

namespace Tests\Feature\Livewire;

use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\TranscriptQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** O casco da conversa: monta uma página por intervalo, só se redesenha quando a lista muda e nunca quebra com snapshot de versão antiga. */
class TranscriptShellTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create(['role' => UserRole::ADMIN]);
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

        $this->assertSame(['page-1-s', 'page-2-l'], array_keys($t->snapshot['memo']['children']));
        $this->assertSame([TranscriptQuery::PAGE - TranscriptQuery::LIVE, TranscriptQuery::LIVE], array_map(fn (array $p): int => $this->contar($p), $t->get('pages')));
        $t->assertSee('msg-1;')->assertSee('msg-'.TranscriptQuery::PAGE.';')->assertDontSee('Nenhuma mensagem neste atendimento ainda.');
    }

    /** @param  array{id: int, from: array<string, mixed>|null, to: array<string, mixed>|null}  $page */
    private function contar(array $page): int
    {
        return app(TranscriptQuery::class)->range($this->me, $this->ticket->id, $page['from'], $page['to'])['messages']->count();
    }

    public function test_abrir_com_poucas_mensagens_monta_so_a_viva_e_vazia_mostra_o_estado_vazio(): void
    {
        $this->mensagens(TranscriptQuery::LIVE - 5);
        $t = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id]);

        $this->assertSame(['page-1'], array_keys($t->snapshot['memo']['children']));
        $t->assertDontSee('Nenhuma mensagem neste atendimento ainda.');

        $vazia = Ticket::factory()->create(['channel_id' => $this->ticket->channel_id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);
        $v = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $vazia->id]);

        $this->assertSame(['page-1'], array_keys($v->snapshot['memo']['children']));
        $v->assertSee('Nenhuma mensagem neste atendimento ainda.')->assertSet('empty', true);
    }

    public function test_ver_anteriores_sem_acesso_ao_ticket_nao_muda_as_paginas(): void
    {
        $this->mensagens(TranscriptQuery::PAGE * 2);
        $agente = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->ticket->update(['assigned_user_id' => $agente->id]);
        $t = Livewire::actingAs($agente)->test(Transcript::class, ['ticketId' => $this->ticket->id]);
        $antes = $t->get('pages');

        $this->ticket->update(['assigned_user_id' => $this->me->id]);
        $t->call('loadOlder')->assertHasNoErrors();

        $this->assertSame($antes, $t->get('pages'));
    }

    public function test_evento_do_ticket_sem_acesso_esvazia_a_conversa_e_avisa_cada_pagina(): void
    {
        $this->mensagens(TranscriptQuery::PAGE * 2);
        $agente = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->ticket->update(['assigned_user_id' => $agente->id]);
        $t = Livewire::actingAs($agente)->test(Transcript::class, ['ticketId' => $this->ticket->id]);
        $antes = $t->get('pages');

        // Perdeu a leitura (outro responsável, sem setor em comum): a conversa esvazia, as páginas seguem as mesmas e cada uma é avisada para se limpar.
        $this->ticket->update(['assigned_user_id' => $this->me->id]);
        $t->dispatch('echo-private:ticket.'.$this->ticket->id.',.ticket.updated', ['ticket_id' => $this->ticket->id])
            ->assertOk()->assertSet('empty', true);

        $this->assertSame($antes, $t->get('pages'));

        foreach ($antes as $pagina) {
            $t->assertDispatched('transcript-page.'.$this->ticket->id.'.'.$pagina['id']);
        }
    }

    public function test_ver_anteriores_remonta_a_pagina_antiga_com_o_lead_na_mesma_resposta(): void
    {
        $this->mensagens(TranscriptQuery::PAGE * 2 + 20);
        $t = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id])->assertSeeHtml('data-testid="load-older"');
        $antiga = $t->get('pages')[0]['id'];
        $chaves = fn (): array => array_keys($t->snapshot['memo']['children']);

        $t->call('loadOlder')->assertNotDispatched('transcript-page.'.$this->ticket->id.'.'.$antiga.'.lead');

        $this->assertSame(['page-3-s', 'page-1-s-l', 'page-2-l'], $chaves());
        $this->assertSame($antiga, $t->get('pages')[1]['id']);

        // A antiga remontada já continua o dia e o grupo: sem separador de dia na primeira linha dela.
        $html = $t->html();
        $inicio = strpos($html, 'wire:key="page-1-s-l"');
        $this->assertNotFalse($inicio);
        $pagina = substr($html, $inicio, strpos($html, 'wire:key="page-2-l"') - $inicio);
        $this->assertStringContainsString('data-continues', $pagina);
        $this->assertStringNotContainsString('day-separator', $pagina);

        // O segundo clique só remonta a página do primeiro: a do 1º clique vira a que ganha o lead.
        $t->call('loadOlder');

        $this->assertSame(['page-4-s', 'page-3-s-l', 'page-1-s-l', 'page-2-l'], $chaves());
        $this->assertNull($t->get('pages')[0]['from']);
        $t->assertDontSeeHtml('data-testid="load-older"');
    }

    public function test_reenviar_chama_o_inbox_pela_pagina(): void
    {
        Message::factory()->for($this->ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $this->me->id, 'wa_message_id' => null, 'delivery_status' => DeliveryStatus::FAILED, 'failure_code' => 'expired', 'failure_reason' => 'motivo']);

        $this->assertStringContainsString('$parent.$parent.resend(', Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id])->html());
    }

    public function test_o_casco_guarda_o_estado_do_primeiro_render(): void
    {
        $this->mensagens(3);
        $ultima = $this->ticket->messages()->max('id');
        TicketNote::factory()->for($this->ticket)->create();
        $nota = TicketNote::query()->where('ticket_id', $this->ticket->id)->max('id');

        $t = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id]);

        $t->assertSet('newestId', $ultima)->assertSet('newestNoteId', $nota)->assertSet('canReply', true)->assertSet('empty', false)
            ->assertSet('day', now()->timezone(config()->string('app.display_timezone'))->format('Y-m-d'));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $t->get('syncedAt'));
        $this->assertSame('1:'.$nota, $t->get('pages')[0]['notes']);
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

    public function test_evento_do_ticket_avisa_so_a_viva_sem_redesenhar_o_casco(): void
    {
        $this->mensagens(TranscriptQuery::PAGE);
        $t = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id]);
        $nova = Message::factory()->for($this->ticket)->create(['sent_at' => now()->startOfSecond()]);

        $t->dispatch('echo-private:ticket.'.$this->ticket->id.',.ticket.updated', ['ticket_id' => $this->ticket->id, 'message_id' => $nova->id, 'type' => 'ticket.updated'])
            ->assertDispatched('transcript-page.'.$this->ticket->id.'.2')->assertNotDispatched('transcript-page.'.$this->ticket->id.'.1');
        $this->assertArrayNotHasKey('html', $t->effects);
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
