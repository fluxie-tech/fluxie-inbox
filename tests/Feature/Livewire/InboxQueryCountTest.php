<?php

namespace Tests\Feature\Livewire;

use App\Enums\ChannelStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Queue as QueueComponent;
use App\Livewire\Inbox\TicketTags;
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

    public function test_select_conta_consultas(): void
    {
        $t = Livewire::actingAs($this->me)->test(Inbox::class);

        $count = $this->queries(fn () => $t->call('select', $this->ticket->id));

        // select de um card da Fila: a ação e o redesenho da Inbox com a conversa aberta.
        $this->assertSame(53, $count);
    }

    public function test_abrir_por_link_conta_consultas(): void
    {
        $count = $this->queries(fn () => Livewire::actingAs($this->me)->withQueryParams(['ticket' => $this->ticket->id])->test(Inbox::class));

        // Montagem da Inbox com ?ticket=: canSee, select, handoff e o primeiro desenho.
        $this->assertSame(66, $count);
    }

    public function test_abrir_a_conversa_conta_consultas(): void
    {
        $count = $this->queries(fn () => Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id]));

        // Montagem do Transcript: leitura das páginas, notas e o primeiro desenho.
        $this->assertSame(28, $count);
    }

    public function test_ver_anteriores_conta_consultas(): void
    {
        $t = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id]);

        $count = $this->queries(fn () => $t->call('loadOlder'));

        // "Ver anteriores": cursor, existência de mais, assinatura das notas e o desenho da página nova.
        $this->assertSame(15, $count);
    }

    public function test_mensagem_nova_conta_consultas(): void
    {
        $t = Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id]);

        $count = $this->queries(fn () => $t->dispatch('echo-private:ticket.'.$this->ticket->id.',.message.created', ['ticket_id' => $this->ticket->id, 'direction' => 'in']));

        // Mensagem recebida com a conversa aberta: o casco sincroniza e marca como visto.
        $this->assertSame(10, $count);
    }

    public function test_fila_conta_consultas(): void
    {
        $count = $this->queries(function (): void {
            Livewire::actingAs($this->me)->test(QueueComponent::class)->call('$refresh');
        });

        // Montagem da Fila e um $refresh: etiquetas, tickets, contagens das abas, encerrados recentes.
        $this->assertSame(21, $count);
    }

    public function test_etiquetas_contam_consultas(): void
    {
        $count = $this->queries(function (): void {
            Livewire::actingAs($this->me)->test(TicketTags::class, ['ticketId' => $this->ticket->id])
                ->dispatch('echo-private:ticket.'.$this->ticket->id.',.ticket.updated', ['ticket_id' => $this->ticket->id]);
        });

        // Montagem das etiquetas e um ticket.updated do próprio ticket.
        $this->assertSame(7, $count);
    }
}
