<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Transcript;
use App\Livewire\Inbox\TranscriptPage;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\TranscriptQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** Quem o casco `Transcript` avisa, e o que ele redesenha, em cada evento de tempo real (critérios do portão da parte 3). */
class TranscriptShellEventsTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->me = User::factory()->create(['role' => UserRole::ADMIN]);
        $this->ticket = $this->newTicket();
    }

    private function newTicket(): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => Channel::query()->first()?->id ?? Channel::factory()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
    }

    /** @return array<int, Message> `$n` mensagens a cada 10 s, a partir de uma hora atrás (índice 0 é a mais antiga) */
    private function convo(Ticket $ticket, int $n): array
    {
        $out = [];

        for ($i = 0; $i < $n; $i++) {
            $out[] = Message::factory()->for($ticket)->create(['body' => 'm'.$i.';', 'sent_at' => now()->subHour()->addSeconds($i * 10)]);
        }

        return $out;
    }

    private function open(?Ticket $ticket = null): Testable
    {
        return Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => ($ticket ?? $this->ticket)->id]);
    }

    /** @return array<string, mixed> */
    private function payload(?Message $message = null, string $type = 'message.created'): array
    {
        return ['ticket_id' => $this->ticket->id, 'message_id' => $message?->id, 'direction' => 'in', 'type' => $type];
    }

    private function event(Testable $shell, string $name, array $payload): Testable
    {
        return $shell->dispatch('echo-private:ticket.'.$this->ticket->id.',.'.$name, $payload);
    }

    /** @return list<string> */
    private function dispatched(Testable $shell): array
    {
        return array_map(fn (array $d): string => $d['name'], $shell->effects['dispatches'] ?? []);
    }

    /** @return list<string> */
    private function keys(Testable $shell): array
    {
        return array_keys($shell->snapshot['memo']['children'] ?? []);
    }

    private function ev(int $page): string
    {
        return 'transcript-page.'.$this->ticket->id.'.'.$page;
    }

    public function test_pagina_ouve_so_o_proprio_nome(): void
    {
        $this->convo($this->ticket, TranscriptQuery::LIVE + 5);
        $shell = $this->open();

        $this->assertSame(['page-1-s', 'page-2-l'], $this->keys($shell));
        $first = $shell->get('pages')[0];

        $page = Livewire::actingAs($this->me)->test(TranscriptPage::class, [
            'ticketId' => $this->ticket->id, 'pageId' => $first['id'], 'from' => $first['from'], 'to' => $first['to'],
            'highlightNotesAfter' => 0, 'oldest' => true,
        ]);

        $this->assertEqualsCanonicalizing([$this->ev(1)], $page->effects['listeners']);

        $this->assertArrayHasKey('html', $page->dispatch($this->ev(1))->effects);
    }

    public function test_mensagem_nova_abaixo_do_limite_nao_redesenha_o_casco(): void
    {
        $this->convo($this->ticket, TranscriptQuery::LIVE + 5);
        $shell = $this->open();
        $live = $shell->get('pages')[1]['id'];

        $new = Message::factory()->for($this->ticket)->create(['body' => 'nova;', 'sent_at' => now()]);
        $this->event($shell, 'ticket.updated', ['ticket_id' => $this->ticket->id, 'message_id' => null, 'type' => 'ticket.updated']);

        $this->assertArrayNotHasKey('html', $shell->effects);
        $this->assertSame([$this->ev($live)], $this->dispatched($shell));

        // O `message.created` que vem junto não avisa ninguém (seria a 3ª requisição).
        $this->event($shell, 'message.created', $this->payload($new));

        $this->assertArrayNotHasKey('html', $shell->effects);
        $this->assertSame([], $this->dispatched($shell));

        // O `ticket.updated` que vem junto não avisa ninguém (seria a 3ª requisição).
        $this->event($shell, 'ticket.updated', ['ticket_id' => $this->ticket->id, 'message_id' => null, 'type' => 'ticket.updated']);

        $this->assertArrayNotHasKey('html', $shell->effects);
        $this->assertSame([], $this->dispatched($shell));
    }

    public function test_selar_remonta_a_viva_e_monta_a_nova(): void
    {
        $this->convo($this->ticket, TranscriptQuery::LIVE);
        $shell = $this->open();
        $this->assertSame(['page-1'], $this->keys($shell));

        // A viva cresce até SEAL sem selar...
        for ($i = TranscriptQuery::LIVE; $i < TranscriptQuery::SEAL; $i++) {
            $m = Message::factory()->for($this->ticket)->create(['body' => 'n'.$i.';', 'sent_at' => now()->subMinutes(30)->addSeconds($i)]);
            $this->event($shell, 'message.created', $this->payload($m));
            $this->assertArrayNotHasKey('html', $shell->effects);
        }

        // ...e a (SEAL+1)ª sela.
        $m = Message::factory()->for($this->ticket)->create(['body' => 'ultima;', 'sent_at' => now()->subMinutes(20)]);
        $this->event($shell, 'message.created', $this->payload($m));

        $this->assertArrayHasKey('html', $shell->effects);
        $this->assertSame(['page-1-s', 'page-2-l'], $this->keys($shell));

        $pages = $shell->get('pages');
        $this->assertEquals($pages[0]['to'], $pages[1]['from']);
        $this->assertNull($pages[1]['to']);
        $this->assertSame(TranscriptQuery::SEAL + 1, preg_match_all('/id="message-(\d+)"/', $shell->effects['html'], $found));
        $this->assertSame($found[1], array_values(array_unique($found[1])));
    }

    public function test_ver_anteriores_zera_a_base_da_viva_para_ela_nao_animar_de_novo(): void
    {
        $this->convo($this->ticket, TranscriptQuery::PAGE + 20);
        $shell = $this->open();
        $m = Message::factory()->for($this->ticket)->create(['body' => 'nova;', 'sent_at' => now()]);
        $this->event($shell, 'message.created', $this->payload($m));
        $this->assertNotNull($shell->get('liveBase'));

        $shell->call('loadOlder');

        $this->assertNull($shell->get('liveBase'));
    }

    public function test_selar_anima_a_ultima(): void
    {
        $this->convo($this->ticket, TranscriptQuery::SEAL);
        $shell = $this->open();
        $antes = $shell->get('newestId');

        $m = Message::factory()->for($this->ticket)->create(['body' => 'ultima;', 'sent_at' => now()]);
        $this->event($shell, 'message.created', $this->payload($m));

        // A viva nova monta sabendo até onde o casco já conhecia: só o que passa disso anima.
        $this->assertSame(['page-1-s', 'page-2-l'], $this->keys($shell));
        $this->assertSame($antes, $shell->get('liveBase'));
        $this->assertGreaterThan($antes, $shell->get('newestId'));
    }

    public function test_reacao_e_edicao_avisam_so_a_pagina_dona(): void
    {
        $messages = $this->convo($this->ticket, TranscriptQuery::LIVE + 5);
        $shell = $this->open();

        $this->event($shell, 'message.status', $this->payload($messages[0], 'message.status') + ['direction' => null]);

        $this->assertArrayNotHasKey('html', $shell->effects);
        $this->assertSame([$this->ev(1)], $this->dispatched($shell));

        // Mensagem antes da mais antiga carregada: ninguém é avisado.
        $long = $this->newTicket();
        $all = $this->convo($long, TranscriptQuery::PAGE + 3);
        $big = $this->open($long);
        $this->assertCount(2, $big->get('pages'));

        $big->dispatch('echo-private:ticket.'.$long->id.',.message.status', ['ticket_id' => $long->id, 'message_id' => $all[0]->id, 'type' => 'message.status']);

        $this->assertSame([], $this->dispatched($big));
    }

    public function test_edicao_avisada_por_status_nao_avisa_de_novo_no_evento_seguinte(): void
    {
        $messages = $this->convo($this->ticket, TranscriptQuery::LIVE + 5);
        Message::query()->update(['updated_at' => now()->subHour()]);
        $shell = $this->open();

        $messages[0]->forceFill(['body' => 'editada;'])->save();
        $this->event($shell, 'message.status', $this->payload($messages[0], 'message.status') + ['direction' => null]);
        $this->assertSame([$this->ev(1)], $this->dispatched($shell));

        $this->event($shell, 'ticket.updated', ['ticket_id' => $this->ticket->id, 'message_id' => null, 'type' => 'ticket.updated']);

        $this->assertSame([], $this->dispatched($shell));
    }

    public function test_mensagem_recuperada_reconstroi_sem_duplicar_nem_perder(): void
    {
        $this->convo($this->ticket, TranscriptQuery::LIVE + 5);
        $shell = $this->open();
        $before = $this->keys($shell);

        // sent_at no meio da selada, id maior que todos.
        $late = Message::factory()->for($this->ticket)->create(['body' => 'recuperada;', 'sent_at' => now()->subHour()->addSeconds(15)]);
        $this->event($shell, 'ticket.updated', ['ticket_id' => $this->ticket->id, 'message_id' => null, 'type' => 'ticket.updated']);

        $after = $this->keys($shell);
        $this->assertCount(count($before), $after);
        $this->assertSame([], array_intersect($before, $after));

        $html = $shell->effects['html'];
        $this->assertSame(TranscriptQuery::LIVE + 6, preg_match_all('/id="message-(\d+)"/', $html, $found));
        $this->assertSame($found[1], array_values(array_unique($found[1])));
        $this->assertContains((string) $late->id, $found[1]);
    }

    public function test_mesma_mensagem_por_tres_eventos_avisa_a_viva_uma_vez(): void
    {
        $this->convo($this->ticket, TranscriptQuery::LIVE + 5);
        $shell = $this->open();
        $live = $shell->get('pages')[1]['id'];

        $new = Message::factory()->for($this->ticket)->create(['body' => 'nova;', 'sent_at' => now()]);

        $this->event($shell, 'ticket.updated', ['ticket_id' => $this->ticket->id, 'message_id' => null, 'type' => 'ticket.updated']);
        $this->assertSame([$this->ev($live)], $this->dispatched($shell));

        $this->event($shell, 'message.created', $this->payload($new));
        $this->assertSame([], $this->dispatched($shell));
        $this->assertArrayNotHasKey('html', $shell->effects);

        $shell->dispatch('transcript-refresh');
        $this->assertSame([], $this->dispatched($shell));
        $this->assertArrayNotHasKey('html', $shell->effects);
    }

    public function test_edicao_no_mesmo_segundo_da_montagem_avisa_a_pagina(): void
    {
        $messages = $this->convo($this->ticket, TranscriptQuery::LIVE + 5);
        Message::query()->update(['updated_at' => now()->subHour()]);
        $this->freezeTime();
        $shell = $this->open();
        $live = $shell->get('pages')[1]['id'];

        // `updated_at` com o mesmo segundo do `syncedAt` da montagem: o delta é `>=`, então a edição não se perde.
        $messages[TranscriptQuery::LIVE + 4]->forceFill(['body' => 'editada;'])->save();
        $this->event($shell, 'ticket.updated', ['ticket_id' => $this->ticket->id, 'message_id' => null, 'type' => 'ticket.updated']);

        $this->assertSame([$this->ev($live)], $this->dispatched($shell));
    }

    public function test_nota_criada_avisa_a_pagina_dona_e_a_seguinte(): void
    {
        $this->convo($this->ticket, TranscriptQuery::LIVE + 5);
        $shell = $this->open();
        [$sealed, $live] = array_column($shell->get('pages'), 'id');

        TicketNote::factory()->for($this->ticket)->create(['created_at' => now()->subHour()->addSeconds(5)]);
        $this->event($shell, 'ticket.updated', ['ticket_id' => $this->ticket->id, 'message_id' => null, 'type' => 'ticket.updated']);

        $this->assertEqualsCanonicalizing([$this->ev($sealed), $this->ev($live)], $this->dispatched($shell));
        $this->assertArrayNotHasKey('html', $shell->effects);
    }

    public function test_assumir_avisa_todas_as_paginas(): void
    {
        $this->convo($this->ticket, TranscriptQuery::LIVE + 5);
        $this->ticket->update(['status' => TicketStatus::AGUARDANDO, 'assigned_user_id' => null]);
        $shell = $this->open();
        $this->assertFalse($shell->get('canReply'));

        $this->ticket->update(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);
        $this->event($shell, 'ticket.updated', ['ticket_id' => $this->ticket->id, 'message_id' => null, 'type' => 'ticket.updated']);

        $this->assertTrue($shell->get('canReply'));
        $this->assertEqualsCanonicalizing([$this->ev(1), $this->ev(2)], $this->dispatched($shell));
        $this->assertArrayNotHasKey('html', $shell->effects);
    }

    public function test_varias_mensagens_de_uma_vez_selam_uma_vez(): void
    {
        $this->convo($this->ticket, TranscriptQuery::LIVE);
        $shell = $this->open();
        $this->assertSame(['page-1'], $this->keys($shell));

        // A viva chega a SEAL - 1 sem selar...
        for ($i = 0; $i < TranscriptQuery::SEAL - 1 - TranscriptQuery::LIVE; $i++) {
            Message::factory()->for($this->ticket)->create(['sent_at' => now()->subMinutes(30)->addSeconds($i)]);
        }

        $this->event($shell, 'ticket.updated', ['ticket_id' => $this->ticket->id, 'message_id' => null, 'type' => 'ticket.updated']);
        $this->assertSame(['page-1'], $this->keys($shell));

        // ...e três de uma vez passam de SEAL: sela uma vez, e a nova viva fica com as 2 excedentes.
        foreach ([0, 1, 2] as $i) {
            Message::factory()->for($this->ticket)->create(['sent_at' => now()->subMinutes(10)->addSeconds($i)]);
        }

        $this->event($shell, 'ticket.updated', ['ticket_id' => $this->ticket->id, 'message_id' => null, 'type' => 'ticket.updated']);

        $this->assertSame(['page-1-s', 'page-2-l'], $this->keys($shell));
        $this->assertSame(3, $shell->get('nextPage'));
        $this->assertSame(2, app(TranscriptQuery::class)->range($this->me, $this->ticket->id, $shell->get('pages')[1]['from'], null)['messages']->count());
        $this->assertSame([], $this->dispatched($shell));
    }

    private function pageOf(array $page): Testable
    {
        return Livewire::actingAs($this->me)->test(TranscriptPage::class, [
            'ticketId' => $this->ticket->id, 'pageId' => $page['id'], 'from' => $page['from'], 'to' => $page['to'], 'highlightNotesAfter' => 0, 'oldest' => true,
        ]);
    }

    public function test_viva_ouve_message_created_e_a_selada_nao(): void
    {
        $this->convo($this->ticket, TranscriptQuery::LIVE + 5);
        [$sealed, $live] = $this->open()->get('pages');
        $echo = 'echo-private:ticket.'.$this->ticket->id.',.message.created';

        $this->assertContains($echo, $this->pageOf($live)->effects['listeners']);
        $this->assertNotContains($echo, $this->pageOf($sealed)->effects['listeners']);
    }

    public function test_message_created_nao_despacha_para_a_viva(): void
    {
        $this->convo($this->ticket, TranscriptQuery::LIVE + 5);
        $shell = $this->open();

        $new = Message::factory()->for($this->ticket)->create(['body' => 'nova;', 'sent_at' => now()]);
        $this->event($shell, 'message.created', $this->payload($new));

        $this->assertSame([], $this->dispatched($shell));
        $this->assertArrayNotHasKey('html', $shell->effects);
    }

    public function test_selar_com_a_viva_ouvindo_o_echo(): void
    {
        $this->convo($this->ticket, TranscriptQuery::LIVE);
        $shell = $this->open();
        $oldLive = $shell->get('pages')[0];

        for ($i = TranscriptQuery::LIVE; $i < TranscriptQuery::SEAL; $i++) {
            Message::factory()->for($this->ticket)->create(['sent_at' => now()->subMinutes(30)->addSeconds($i)]);
        }

        $this->event($shell, 'ticket.updated', ['ticket_id' => $this->ticket->id, 'message_id' => null, 'type' => 'ticket.updated']);
        $this->assertSame(['page-1'], $this->keys($shell));

        $m = Message::factory()->for($this->ticket)->create(['body' => 'ultima;', 'sent_at' => now()]);
        $this->event($shell, 'message.created', $this->payload($m));

        $this->assertSame(['page-1-s', 'page-2-l'], $this->keys($shell));
        $this->assertArrayHasKey('html', $shell->effects);
        $this->assertSame([], $this->dispatched($shell));

        // A viva antiga já tinha disparado a própria requisição pelo Echo: ela ainda responde sem erro.
        $this->pageOf($oldLive)->call('refreshPage')->assertOk();
    }

    public function test_evento_de_outro_ticket_nao_avisa_ninguem(): void
    {
        $this->convo($this->ticket, 3);
        $shell = $this->open();

        $shell->dispatch('echo-private:ticket.'.$this->ticket->id.',.message.created', ['ticket_id' => $this->ticket->id + 999, 'message_id' => 1, 'direction' => 'out']);

        $this->assertSame([], $this->dispatched($shell));
        $this->assertArrayNotHasKey('html', $shell->effects);
    }

    public function test_casco_com_duas_paginas_nao_repete_mensagem_nem_checagem_de_resposta(): void
    {
        $this->convo($this->ticket, TranscriptQuery::LIVE + 5);
        $replyChecks = 0;
        Gate::before(function ($user, string $ability) use (&$replyChecks) {
            $replyChecks += $ability === 'reply' ? 1 : 0;
        });

        $html = $this->open()->html();

        $this->assertSame(TranscriptQuery::LIVE + 5, preg_match_all('/id="message-(\d+)"/', $html, $found));
        $this->assertSame($found[1], array_values(array_unique($found[1])));
        // Uma no casco (`canReply`) e uma por página.
        $this->assertSame(3, $replyChecks);
        // Só a viva (a última página) pode levar nome de transição.
        $this->assertStringNotContainsString('wire:transition="message-', substr($html, 0, strrpos($html, 'wire:key="page-2-l"') ?: 0));
    }
}
