<?php

namespace Tests\Unit;

use App\Enums\ChannelStatus;
use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\TicketQueueQuery;
use App\Support\QueueDigest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** O digest cobre tudo o que o cartão e o cabeçalho da Fila desenham, e nada além disso. */
class QueueDigestTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $first;

    /** @var array<string, mixed> */
    private array $view = ['compact' => false, 'sort' => 'urgente', 'tab' => 'todos', 'tagId' => null, 'search' => ''];

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeTime();
        $this->me = User::factory()->supervisor()->create();
        $channel = Channel::factory()->create(['status' => ChannelStatus::WORKING]);
        $sector = Sector::factory()->create();

        foreach ([TicketStatus::AGUARDANDO, TicketStatus::EM_ATENDIMENTO] as $status) {
            $ticket = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => Contact::factory()->create()->id, 'status' => $status, 'sector_id' => $sector->id]);
            $this->first ??= $ticket;
        }
    }

    /** @return array<string, mixed> */
    private function data(): array
    {
        return app(TicketQueueQuery::class)->queue($this->me, 'todos', null, '', $this->me->queue_sort);
    }

    private function digest(?array $data = null, array $view = []): string
    {
        return QueueDigest::of($data ?? $this->data(), [...$this->view, ...$view]);
    }

    public function test_o_passar_do_tempo_nao_muda_o_digest(): void
    {
        $this->first->forceFill(['waiting_since' => now()->subMinutes(5), 'sla_due_at' => now()->addHour()])->save();
        $before = $this->digest();

        $this->travel(5)->minutes();
        $data = $this->data();
        $data['clientPresence'] = [$this->first->id => 'typing'];

        $this->assertSame($before, $this->digest($data));
    }

    /** As mudanças se acumulam em memória, uma por vez: assim um campo não esconde o outro. */
    public function test_cada_campo_do_cartao_muda_o_digest(): void
    {
        $data = $this->data();
        $ticket = $data['list']->first();
        $ticket->setAttribute('last_inbound_at', now()->subMinutes(5));
        $ticket->setAttribute('waiting_since', now()->subMinutes(5));

        $changes = [
            'contagem das abas' => fn (array &$d) => $d['tabCounts']['meus']++,
            'urgência: aguardando' => fn (array &$d) => $d['urgency']['waiting']++,
            'urgência: estourados' => fn (array &$d) => $d['urgency']['overdue']++,
            'urgência: mais antigo' => fn (array &$d) => $d['urgency']['oldestSince'] = now()->toImmutable()->subMinutes(10),
            'ordem da lista' => fn (array &$d) => $d['list'] = $d['list']->reverse()->values(),
            'status' => fn (array $d, Ticket $t) => $t->setAttribute('status', TicketStatus::PENDENTE),
            'resposta zera só a espera' => fn (array $d, Ticket $t) => $t->setAttribute('waiting_since', null),
            'espera' => fn (array $d, Ticket $t) => $t->setAttribute('waiting_since', now()->subMinutes(10)),
            'última mensagem do cliente' => fn (array $d, Ticket $t) => $t->setAttribute('last_inbound_at', now()->subMinutes(10)),
            'abertura' => fn (array $d, Ticket $t) => $t->setAttribute('opened_at', now()->subMinutes(10)),
            'estado do SLA' => fn (array $d, Ticket $t) => $t->setAttribute('sla_due_at', now()->subMinute()),
            'alarme silenciado' => fn (array $d, Ticket $t) => $t->setAttribute('sla_alarm_muted_at', now()),
            'cadeado do encerramento' => fn (array $d, Ticket $t) => $t->setAttribute('auto_close_paused_at', now()),
            'não lidas' => fn (array $d, Ticket $t) => $t->setAttribute('unread', 7),
            'prévia' => fn (array $d, Ticket $t) => $t->setAttribute('preview', 'Você: Combinado'),
            'responsável' => fn (array $d, Ticket $t) => $t->setRelation('assignee', User::factory()->make(['name' => 'Bia'])),
            'setor' => fn (array $d, Ticket $t) => $t->setRelation('sector', Sector::factory()->make(['name' => 'Outro setor'])),
            'canal' => fn (array $d, Ticket $t) => $t->channel->setAttribute('name', 'Canal renomeado'),
            'contato' => fn (array $d, Ticket $t) => $t->contact->setAttribute('name', 'Outro Nome'),
            'foto do contato' => fn (array $d, Ticket $t) => $t->contact->setAttribute('avatar_url', 'https://exemplo.test/foto.jpg'),
            'etiqueta do contato' => fn (array $d, Ticket $t) => $t->contact->setRelation('tags', Tag::factory()->count(1)->make(['id' => 1])),
            'etiqueta da conversa' => fn (array $d, Ticket $t) => $t->setRelation('tags', Tag::factory()->count(1)->make(['id' => 1])),
            'filtro de etiquetas da conversa' => fn (array &$d) => $d['ticketTags'] = Tag::factory()->count(1)->make(['id' => 1]),
            'id do ticket' => fn (array $d, Ticket $t) => $t->setAttribute('id', 999999),
        ];
        $ignored = [];

        foreach ($changes as $field => $change) {
            $before = $this->digest($data);
            $change($data, $ticket);

            if ($before === $this->digest($data)) {
                $ignored[] = $field;
            }
        }

        $this->assertSame([], $ignored);
        $this->assertNotSame($this->digest($data), $this->digest($data, ['compact' => true]), 'densidade');
    }
}
