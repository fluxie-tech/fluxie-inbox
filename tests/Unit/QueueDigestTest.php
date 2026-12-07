<?php

namespace Tests\Unit;

use App\Enums\ChannelStatus;
use App\Enums\TagScope;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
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
    private array $view = ['compact' => false, 'sort' => 'urgente', 'tab' => 'todos', 'tagId' => null, 'search' => '', 'openTicketId' => null];

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeTime();
        $this->me = User::factory()->create(['role' => UserRole::SUPERVISOR]);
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

    public function test_o_mesmo_dado_da_o_mesmo_digest(): void
    {
        $this->assertSame($this->digest(), $this->digest());
    }

    public function test_nao_lidas_mudam_o_digest(): void
    {
        $before = $this->digest();
        $data = $this->data();
        $data['waiting']->first()->setAttribute('unread', 3);

        $this->assertNotSame($before, $this->digest($data));
    }

    public function test_previa_muda_o_digest(): void
    {
        $before = $this->digest();
        $data = $this->data();
        $data['waiting']->first()->setAttribute('preview', 'Oi, tudo bem?');

        $this->assertNotSame($before, $this->digest($data));
    }

    public function test_etiqueta_do_ticket_muda_o_digest(): void
    {
        $before = $this->digest();
        $this->first->tags()->attach(Tag::factory()->create(['scope' => TagScope::CONVERSA]));

        $this->assertNotSame($before, $this->digest());
    }

    public function test_setor_muda_o_digest(): void
    {
        $before = $this->digest();
        $this->first->update(['sector_id' => Sector::factory()->create()->id]);

        $this->assertNotSame($before, $this->digest());
    }

    public function test_contagem_das_abas_muda_o_digest(): void
    {
        $before = $this->digest();
        $data = $this->data();
        $data['tabCounts']['meus']++;

        $this->assertNotSame($before, $this->digest($data));
    }

    public function test_densidade_muda_o_digest(): void
    {
        $this->assertNotSame($this->digest(), $this->digest(view: ['compact' => true]));
    }

    public function test_a_presenca_do_cliente_nao_muda_o_digest(): void
    {
        $before = $this->digest();
        $data = $this->data();
        $data['clientPresence'] = [$this->first->id => 'typing'];

        $this->assertSame($before, $this->digest($data));
    }
}
