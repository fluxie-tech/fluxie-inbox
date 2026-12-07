<?php

namespace Tests\Feature\Livewire;

use App\Actions\Inbox\MarkTicketSeenByAgent;
use App\Enums\ChannelStatus;
use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Queue as QueueComponent;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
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

    public function test_ticket_novo_visivel_redesenha(): void
    {
        $queue = $this->queue();
        $new = $this->ticket();

        $queue->dispatch(self::UPDATED, ['ticket_id' => $new->id]);

        $this->assertTrue($this->rendered($queue));
        $queue->assertSee($new->contact->name);
    }

    public function test_com_filtro_ativo_nunca_pula(): void
    {
        $hidden = $this->invisible();
        $tag = Tag::factory()->create();

        foreach ([['tab' => 'meus'], ['tagId' => $tag->id], ['search' => 'zzz']] as $params) {
            $queue = $this->queue($params);
            $queue->dispatch(self::UPDATED, ['ticket_id' => $hidden->id]);
            $this->assertTrue($this->rendered($queue), json_encode($params));
        }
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
        $open = $this->ticket();

        $queue = $this->queue([], $admin);
        $queue->dispatch(self::UPDATED, ['ticket_id' => $closed->id]);
        $this->assertFalse($this->rendered($queue));

        $queue->dispatch(self::UPDATED, ['ticket_id' => $open->id]);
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
}
