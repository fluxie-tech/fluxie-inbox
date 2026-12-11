<?php

namespace Tests\Feature\Inbox;

use App\Enums\QueueSort;
use App\Enums\TagScope;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Alerts\AlertRecipients;
use App\Services\Inbox\TicketQueueQuery;
use App\Support\SidebarState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** O resumo de urgência da Fila: quem espera resposta, quantos estão fora do SLA e desde quando o mais antigo espera. */
class TicketQueueUrgencyTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Sector $mine;

    private Sector $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        $this->me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->mine = Sector::factory()->create();
        $this->other = Sector::factory()->create();
        $this->me->sectors()->attach($this->mine);
    }

    /** @param  array<string, mixed>  $attrs */
    private function ticket(array $attrs = []): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => Channel::query()->first()?->id ?? Channel::factory()->create()->id,
            'status' => TicketStatus::AGUARDANDO,
            'sector_id' => $this->mine->id,
            'waiting_since' => now()->subMinutes(5),
            ...$attrs,
        ]);
    }

    public function test_conta_so_quem_espera_resposta_entre_os_abertos_e_visiveis(): void
    {
        $oldest = now()->subHour()->startOfSecond();
        $this->ticket(['waiting_since' => $oldest]);
        $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);
        $this->ticket(['waiting_since' => null]);
        $this->ticket(['status' => TicketStatus::PENDENTE]);
        $this->ticket(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()]);
        $this->ticket(['sector_id' => $this->other->id, 'waiting_since' => now()->subDay()]);

        $urgency = app(TicketQueueQuery::class)->urgency($this->me);

        $this->assertSame(2, $urgency['waiting']);
        $this->assertTrue($oldest->equalTo($urgency['oldestSince']));
    }

    public function test_sem_ninguem_esperando_nao_ha_mais_antigo(): void
    {
        $this->ticket(['waiting_since' => null]);

        $this->assertSame(['waiting' => 0, 'overdue' => 0, 'oldestSince' => null], app(TicketQueueQuery::class)->urgency($this->me));
    }

    public function test_fora_do_sla_e_o_mesmo_numero_da_faixa_e_do_menu(): void
    {
        $due = now()->subMinute();
        $this->ticket(['sla_due_at' => $due]);
        $this->ticket(['sla_due_at' => $due, 'sla_alarm_muted_at' => now()]);
        $this->ticket(['sla_due_at' => now()->addMinute()]);
        $this->ticket(['sla_due_at' => $due, 'sector_id' => $this->other->id]);
        $this->ticket(['sla_due_at' => $due, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => User::factory()->create()->id]);

        $overdue = app(TicketQueueQuery::class)->urgency($this->me)['overdue'];

        // Só o ticket do setor sem dono conta: o silenciado, o de outro setor e o de colega ficam de fora, como na faixa e no selo do menu.
        $this->assertSame(1, $overdue);
        $this->assertSame($overdue, app(SidebarState::class)->counts($this->me)['breached']);
        $this->assertSame($overdue, app(AlertRecipients::class)->breachedFor($this->me)->count());
    }

    public function test_o_numero_nao_muda_com_aba_busca_ou_etiqueta(): void
    {
        $this->ticket(['sla_due_at' => now()->subMinute()]);
        $this->ticket();
        $tag = Tag::factory()->create(['scope' => TagScope::CONVERSA]);
        $query = app(TicketQueueQuery::class);
        $sort = QueueSort::URGENTE;

        $todos = $query->queue($this->me, 'todos', null, '', $sort)['urgency'];

        $this->assertSame(['waiting' => 2, 'overdue' => 1], ['waiting' => $todos['waiting'], 'overdue' => $todos['overdue']]);
        $this->assertEquals($todos, $query->queue($this->me, 'meus', null, '', $sort)['urgency']);
        $this->assertEquals($todos, $query->queue($this->me, 'encerrados', null, '', $sort)['urgency']);
        $this->assertEquals($todos, $query->queue($this->me, 'todos', $tag->id, 'ninguém com este nome', $sort)['urgency']);
    }

    public function test_o_resumo_aparece_na_fila_so_quando_alguem_espera_resposta(): void
    {
        $queue = Livewire::actingAs($this->me)->test(Queue::class);
        $queue->assertDontSeeText('fora do SLA');

        $this->ticket(['sla_due_at' => now()->subMinute()]);
        $this->ticket();
        $queue->call('$refresh')->assertSeeText('1 fora do SLA')->assertSeeText('2 esperando resposta')->assertSeeText('espera mais antiga 5 min');
    }

    public function test_ver_fora_do_sla_vai_para_todos_em_mais_urgente_sem_busca_nem_etiqueta_nem_automacao_e_foca_o_primeiro_card(): void
    {
        $this->me->chooseQueueSort('recente');
        $tag = Tag::factory()->create(['scope' => TagScope::CONVERSA]);
        $this->ticket(['status' => TicketStatus::PENDENTE]);

        Livewire::actingAs($this->me)->test(Queue::class)
            ->set('tab', 'meus')
            ->set('search', 'Maria')
            ->set('tagId', $tag->id)
            ->set('bot', true)
            ->call('showOverdue')
            ->assertSet('bot', false)
            ->assertSet('tab', 'todos')
            ->assertSet('search', '')
            ->assertSet('tagId', null)
            ->assertDispatched('queue-focus-first');

        $this->assertSame(QueueSort::URGENTE, $this->me->fresh()->queue_sort);
    }
}
