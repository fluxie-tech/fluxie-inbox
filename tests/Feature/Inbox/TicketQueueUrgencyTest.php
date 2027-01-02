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
use App\Services\Inbox\TicketQueueQuery;
use App\Support\SidebarState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** O aviso de atrasadas da Fila: quantas são e a que espera há mais tempo. Quem entra na conta, por perfil, está em `OverdueCountTest`. */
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
        $this->me = User::factory()->create();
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
        $due = ['sla_due_at' => now()->subMinute()];
        $oldest = $this->ticket(['waiting_since' => now()->subHour(), ...$due]);
        $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id, ...$due]);
        $this->ticket(['waiting_since' => null, ...$due]);
        $this->ticket(['status' => TicketStatus::PENDENTE, ...$due]);
        $this->ticket(['status' => TicketStatus::ENCERRADO, 'closed_at' => now(), ...$due]);
        $this->ticket(['sector_id' => $this->other->id, 'waiting_since' => now()->subDay(), ...$due]);

        $urgency = app(TicketQueueQuery::class)->urgency($this->me);

        $this->assertSame(2, $urgency['overdue']);
        $this->assertSame($oldest->id, $urgency['oldest']?->id);
    }

    public function test_sem_atrasada_nao_ha_mais_antiga(): void
    {
        $this->ticket(['sla_due_at' => now()->addMinute()]);

        $this->assertSame(['overdue' => 0, 'oldest' => null], app(TicketQueueQuery::class)->urgency($this->me));
    }

    public function test_a_atrasada_silenciada_conta_na_fila_e_no_menu_e_nao_no_sino(): void
    {
        $due = now()->subMinute();
        $overdue = $this->ticket(['sla_due_at' => $due]);
        $muted = $this->ticket(['sla_due_at' => $due, 'sla_alarm_muted_at' => now()]);
        $this->ticket(['sla_due_at' => now()->addMinute()]);
        $this->ticket(['sla_due_at' => $due, 'sector_id' => $this->other->id]);

        $urgency = app(TicketQueueQuery::class)->urgency($this->me);

        $this->assertSame(2, $urgency['overdue']);
        $this->assertSame('estourou', $overdue->slaState());
        $this->assertSame('estourou', $muted->slaState());
        // Silenciar cala só o alarme (sino, faixa e som): a conversa continua no número do menu e da Fila.
        $this->assertSame(2, app(SidebarState::class)->counts($this->me)['breached']);
        $this->assertSame(1, Ticket::query()->slaBreachedFor($this->me)->count());
    }

    /** @return array<string, array{UserRole, int}> */
    public static function papeis(): array
    {
        return ['admin' => [UserRole::ADMIN, 3], 'supervisor' => [UserRole::SUPERVISOR, 3], 'atendente' => [UserRole::ATENDENTE, 2]];
    }

    #[DataProvider('papeis')]
    public function test_a_atrasada_de_colega_so_conta_para_supervisor_e_admin_na_fila_e_no_menu(UserRole $role, int $esperado): void
    {
        $user = User::factory()->create(['role' => $role]);
        $user->sectors()->attach($this->mine);
        $colega = User::factory()->create();
        $due = now()->subMinute();
        $this->ticket(['sla_due_at' => $due]);
        $this->ticket(['sla_due_at' => $due, 'assigned_user_id' => $user->id, 'status' => TicketStatus::EM_ATENDIMENTO]);
        // Conversa de colega: o atendente a vê marcada na lista, mas ela não entra na conta dele.
        $this->ticket(['sla_due_at' => $due, 'assigned_user_id' => $colega->id, 'status' => TicketStatus::EM_ATENDIMENTO]);

        $this->assertSame($esperado, app(SidebarState::class)->counts($user)['breached']);
        $this->assertSame($esperado, app(TicketQueueQuery::class)->urgency($user)['overdue']);
    }

    public function test_o_numero_nao_muda_com_aba_busca_ou_etiqueta(): void
    {
        $this->ticket(['sla_due_at' => now()->subMinute()]);
        $this->ticket();
        $tag = Tag::factory()->create(['scope' => TagScope::CONVERSA]);
        $query = app(TicketQueueQuery::class);
        $sort = QueueSort::URGENTE;

        $todos = $query->queue($this->me, 'todos', null, '', $sort)['urgency'];

        $this->assertSame(1, $todos['overdue']);
        $this->assertEquals($todos, $query->queue($this->me, 'meus', null, '', $sort)['urgency']);
        $this->assertEquals($todos, $query->queue($this->me, 'encerrados', null, '', $sort)['urgency']);
        $this->assertEquals($todos, $query->queue($this->me, 'todos', $tag->id, 'ninguém com este nome', $sort)['urgency']);
    }

    public function test_o_aviso_aparece_na_fila_so_com_conversa_atrasada(): void
    {
        $queue = Livewire::actingAs($this->me)->test(Queue::class);
        $this->ticket(['waiting_since' => now()->subHours(3)]);
        $queue->call('$refresh')->assertDontSeeText('atrasada');

        $this->ticket(['sla_due_at' => now()->subMinute()]);
        $queue->call('$refresh')->assertSeeText('1 atrasada · há 5 min')->assertSeeText('1 conversa atrasada');
    }

    public function test_ver_as_atrasadas_vai_para_todas_em_mais_urgente_sem_busca_nem_etiqueta_nem_automacao_e_foca_um_card(): void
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
