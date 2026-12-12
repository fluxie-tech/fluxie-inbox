<?php

namespace Tests\Feature\Livewire;

use App\Enums\ChannelStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Transcript;
use App\Livewire\Inbox\TranscriptPage;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\TranscriptQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/** Caracterização: quantas consultas cada caminho da tela da Inbox faz hoje. As tarefas de leitura baixam estes números. */
class InboxQueryCountTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $sector = Sector::factory()->create();
        $this->me->sectors()->attach($sector);
        $channel = Channel::factory()->create(['status' => ChannelStatus::WORKING]);

        $this->ticket = Ticket::factory()->create([
            'channel_id' => $channel->id, 'contact_id' => Contact::factory()->create()->id, 'status' => TicketStatus::EM_ATENDIMENTO,
            'sector_id' => $sector->id, 'assigned_user_id' => $this->me->id,
        ]);

        $start = now()->startOfSecond()->subHours(3);

        for ($n = 1; $n <= 60; $n++) {
            Message::factory()->for($this->ticket)->create(['body' => "msg-{$n}", 'sent_at' => $start->copy()->addMinutes($n), 'direction' => MessageDirection::IN, 'origin' => MessageOrigin::CONTATO]);
        }

        // As 3 últimas ficam sem ler.
        $this->ticket->update(['agent_seen_at' => $start->copy()->addMinutes(57)]);

        Contact::factory()->count(5)->create()->each(fn (Contact $c) => Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $c->id, 'status' => TicketStatus::PENDENTE, 'sector_id' => $sector->id]));
    }

    private function queries(callable $call): int
    {
        $count = 0;
        DB::listen(function () use (&$count): void {
            $count++;
        });

        $call();

        return $count;
    }

    public function test_mensagem_nova_conta_consultas(): void
    {
        $t = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id]);

        $count = $this->queries(fn () => $t->dispatch('echo-private:ticket.'.$this->ticket->id.',.message.created', ['ticket_id' => $this->ticket->id, 'direction' => 'in']));

        // O Transcript recebe message.created (direction in): visibilidade, visto, releitura e delta de mensagens.
        $this->assertSame(8, $count);
    }

    public function test_pagina_com_6_eventos_faz_as_mesmas_consultas_que_com_1(): void
    {
        $setores = Sector::factory()->count(2)->create();
        $pessoas = User::factory()->count(3)->create();
        $from = TranscriptQuery::cursor($this->ticket->messages()->orderBy('sent_at')->orderBy('id')->firstOrFail());
        $evento = fn (int $n) => $this->ticketEvent($this->ticket, 'transferred', now()->subHours(3)->addMinutes($n)->addSeconds($n), $pessoas[$n % 3], ['from_sector' => $setores[0]->id, 'to_sector' => $setores[1]->id, 'to_user' => $pessoas[($n + 1) % 3]->id]);
        $abrir = fn () => Livewire::actingAs($this->me)->test(TranscriptPage::class, ['ticketId' => $this->ticket->id, 'pageId' => 1, 'from' => $from, 'to' => null, 'oldest' => true]);

        $evento(1);
        $com1 = $this->queries(fn () => $abrir());

        foreach (range(2, 6) as $n) {
            $evento($n);
        }

        $com6 = $this->queries(fn () => $abrir());

        $this->assertSame($com1, $com6);
        // Medido: a página sem a Tarefa 20 fazia 6 (casco, mensagens, reações, edições, notas); os eventos somam eventos, pessoas e setores.
        // Sem encerramento na página, nem a consulta dos motivos de encerramento.
        $this->assertSame(9, $com6);
    }
}
