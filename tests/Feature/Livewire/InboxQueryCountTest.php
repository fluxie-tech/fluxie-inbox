<?php

namespace Tests\Feature\Livewire;

use App\Enums\ChannelStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Queue as QueueComponent;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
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

    public function test_fila_monta_conta_consultas(): void
    {
        $count = $this->queries(fn () => Livewire::actingAs($this->me)->test(QueueComponent::class));

        // Montagem da Fila: tickets, contatos, tags, canais, responsáveis, setores e contagens das abas, mais o count de canais ativos.
        $this->assertSame(10, $count);
    }
}
