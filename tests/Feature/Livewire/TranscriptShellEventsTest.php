<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\TranscriptQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function preg_match_all;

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
        $this->me = User::factory()->admin()->create();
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
        // `ticket-seen` é do "(N)" do título da aba (outro assunto): o que vale aqui são os eventos das páginas.
        return array_values(array_filter(array_map(fn (array $d): string => $d['name'], $shell->effects['dispatches'] ?? []), fn (string $name): bool => $name !== 'ticket-seen'));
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

    public function test_selar_remonta_a_viva_e_monta_a_nova(): void
    {
        $this->convo($this->ticket, TranscriptQuery::LIVE);
        $shell = $this->open();
        $this->assertSame(['page-1'], $this->keys($shell));

        // A viva cresce até SEAL sem selar...
        for ($i = TranscriptQuery::LIVE; $i < TranscriptQuery::SEAL; $i++) {
            $m = Message::factory()->for($this->ticket)->create(['body' => 'n'.$i.';', 'sent_at' => now()->subMinutes(30)->addSeconds($i)]);
            $this->event($shell, 'message.created', $this->payload($m));
        }

        $this->assertSame(['page-1'], $this->keys($shell));

        // ...e a (SEAL+1)ª sela.
        $m = Message::factory()->for($this->ticket)->create(['body' => 'ultima;', 'sent_at' => now()->subMinutes(20)]);
        $this->event($shell, 'message.created', $this->payload($m));

        $this->assertSame(['page-1-s', 'page-2-l'], $this->keys($shell));

        $pages = $shell->get('pages');
        $this->assertEquals($pages[0]['to'], $pages[1]['from']);
        $this->assertNull($pages[1]['to']);
        $this->assertSame(1, preg_match_all('/>\s*ultima;\s*</', $shell->html()));
    }

    public function test_mensagem_recuperada_reconstroi_sem_duplicar_nem_perder(): void
    {
        $this->convo($this->ticket, TranscriptQuery::LIVE + 5);
        $shell = $this->open();

        // sent_at no meio da selada, id maior que todos.
        Message::factory()->for($this->ticket)->create(['body' => 'recuperada;', 'sent_at' => now()->subHour()->addSeconds(15)]);
        $this->event($shell, 'ticket.updated', ['ticket_id' => $this->ticket->id, 'message_id' => null, 'type' => 'ticket.updated']);

        $this->assertSame(1, preg_match_all('/>\s*recuperada;\s*</', $shell->html()));
        $this->assertSame(1, preg_match_all('/>\s*m0;\s*</', $shell->html()));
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

    public function test_assumir_libera_a_resposta(): void
    {
        $this->convo($this->ticket, TranscriptQuery::LIVE + 5);
        $this->ticket->update(['status' => TicketStatus::AGUARDANDO, 'assigned_user_id' => null]);
        $shell = $this->open();
        $this->assertFalse($shell->get('canReply'));

        $this->ticket->update(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);
        $this->event($shell, 'ticket.updated', ['ticket_id' => $this->ticket->id, 'message_id' => null, 'type' => 'ticket.updated']);

        $this->assertTrue($shell->get('canReply'));
    }
}
