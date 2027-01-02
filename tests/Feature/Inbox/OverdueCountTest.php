<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Queue;
use App\Livewire\Navigation\QueueItem;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\TicketQueueQuery;
use App\Support\SidebarState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** O número de atrasadas é um só no menu, na barra do celular e no aviso da Fila: as da pessoa e as sem responsável que ela vê, silenciadas ou não. */
class OverdueCountTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private User $colleague;

    private Sector $mine;

    private Sector $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        $this->mine = Sector::factory()->create();
        $this->other = Sector::factory()->create();
        $this->me = $this->user(UserRole::ATENDENTE);
        $this->colleague = $this->user(UserRole::ATENDENTE);
    }

    private function user(UserRole $role, bool $active = true): User
    {
        $user = User::factory()->create(['role' => $role, 'active' => $active]);
        $user->sectors()->attach($this->mine);

        return $user;
    }

    /** Atrasada há `$minutes` de espera; o caso diz de quem é, de que setor e o resto. */
    private function overdue(string $case, int $minutes = 30): Ticket
    {
        $held = ['status' => TicketStatus::EM_ATENDIMENTO, 'sector_id' => $this->mine->id];

        return Ticket::factory()->create([
            'channel_id' => Channel::query()->first()?->id ?? Channel::factory()->create()->id,
            'status' => TicketStatus::AGUARDANDO,
            'sector_id' => $this->mine->id,
            'waiting_since' => now()->subMinutes($minutes),
            'sla_due_at' => now()->subMinute(),
            ...match ($case) {
                'minha' => [...$held, 'assigned_user_id' => $this->me->id],
                'minha de outro setor' => [...$held, 'assigned_user_id' => $this->me->id, 'sector_id' => $this->other->id],
                'de colega' => [...$held, 'assigned_user_id' => $this->colleague->id],
                'sem responsável' => [],
                'silenciada' => ['sla_alarm_muted_at' => now()],
                'fora dos meus setores' => ['sector_id' => $this->other->id],
                'sem setor' => ['sector_id' => null],
                'aberta pelo celular' => ['status' => TicketStatus::EM_ATENDIMENTO, 'sector_id' => null],
                'na automação' => ['status' => TicketStatus::PENDENTE, 'sector_id' => null],
                'ainda no prazo' => ['sla_due_at' => now()->addMinute()],
            },
        ]);
    }

    /** O número nos três lugares; falha se algum discordar. */
    private function countFor(User $user): int
    {
        $this->actingAs($user);
        $menu = Livewire::test(QueueItem::class)->get('counts.breached');
        $bar = Livewire::test(QueueItem::class, ['bar' => true])->viewData('badge');
        $queue = Livewire::test(Queue::class)->viewData('urgency')['overdue'];

        $this->assertSame([$menu, $menu], [$bar, $queue], 'menu, barra do celular e Fila mostram o mesmo número');

        return $menu;
    }

    /** @return array<string, array{string, int, int}> o caso, quanto conta para o atendente e quanto conta no sino e na faixa dele */
    public static function casos(): array
    {
        return [
            'minha' => ['minha', 1, 1],
            'minha, de outro setor' => ['minha de outro setor', 1, 1],
            'sem responsável, do meu setor' => ['sem responsável', 1, 1],
            'de colega do meu setor' => ['de colega', 0, 0],
            'silenciada' => ['silenciada', 1, 0],
            'fora dos meus setores' => ['fora dos meus setores', 0, 0],
            'sem setor' => ['sem setor', 1, 1],
            'em atendimento sem responsável nem setor, que o atendente não abre' => ['aberta pelo celular', 0, 1],
            'na automação' => ['na automação', 0, 0],
            'ainda no prazo' => ['ainda no prazo', 0, 0],
        ];
    }

    #[DataProvider('casos')]
    public function test_o_que_conta_para_o_atendente_nos_tres_lugares(string $case, int $expected, int $alarms): void
    {
        $this->overdue($case);

        $this->assertSame($expected, $this->countFor($this->me));
        $this->assertSame($alarms, Ticket::query()->slaBreachedFor($this->me)->count(), 'sino e faixa não mudam');
    }

    /** @return array<string, array{UserRole, bool, int}> */
    public static function perfis(): array
    {
        return [
            'atendente: sem responsável, silenciada e sem setor' => [UserRole::ATENDENTE, true, 3],
            'supervisor: todas as que vê, as dos atendentes também' => [UserRole::SUPERVISOR, true, 6],
            'admin: todas as que vê, as dos atendentes também' => [UserRole::ADMIN, true, 6],
            'inativo: nenhuma' => [UserRole::ATENDENTE, false, 0],
        ];
    }

    #[DataProvider('perfis')]
    public function test_com_a_mesma_massa_cada_perfil_ve_o_mesmo_numero_nos_tres_lugares(UserRole $role, bool $active, int $expected): void
    {
        foreach (['minha', 'de colega', 'sem responsável', 'silenciada', 'fora dos meus setores', 'sem setor', 'na automação', 'ainda no prazo'] as $case) {
            $this->overdue($case);
        }

        $this->assertSame($expected, $this->countFor($this->user($role, $active)));
    }

    /** @return array<string, array{string}> */
    public static function quemOlha(): array
    {
        return array_map(fn (string $who): array => [$who], ['atendente' => 'atendente', 'atendente sem setor' => 'sem setor', 'supervisor' => 'supervisor', 'admin' => 'admin', 'inativo' => 'inativo']);
    }

    /** O cruzamento de estado, responsável, setor e alarme: o que conta é exatamente o atrasado da lista da pessoa que cabe a ela, e o "Ver" cai nele. */
    #[DataProvider('quemOlha')]
    public function test_toda_conversa_contada_esta_na_lista_da_pessoa(string $who): void
    {
        $viewer = match ($who) {
            'atendente' => $this->me,
            'sem setor' => User::factory()->create(),
            'supervisor' => $this->user(UserRole::SUPERVISOR),
            'admin' => $this->user(UserRole::ADMIN),
            'inativo' => $this->user(UserRole::ATENDENTE, active: false),
        };
        $minutes = 0;

        foreach (TicketStatus::cases() as $status) {
            foreach ([null, $viewer->id, $this->colleague->id] as $owner) {
                foreach ([null, $this->mine->id, $this->other->id] as $sector) {
                    foreach ([null, now()] as $muted) {
                        $this->overdue('sem responsável', ++$minutes)->forceFill([
                            'status' => $status, 'assigned_user_id' => $owner, 'sector_id' => $sector, 'sla_alarm_muted_at' => $muted,
                            'closed_at' => $status === TicketStatus::ENCERRADO ? now() : null,
                        ])->save();
                    }
                }
            }
        }

        $counted = Ticket::query()->slaOverdueFor($viewer)->pluck('id');
        $queue = Livewire::actingAs($viewer)->test(Queue::class);
        $seesAll = in_array($who, ['supervisor', 'admin'], true);
        $listed = Ticket::query()->findMany($queue->get('drawnIds'))
            ->filter(fn (Ticket $t): bool => $seesAll || $t->assigned_user_id === null || $t->assigned_user_id === $viewer->id)->pluck('id');

        $this->assertEqualsCanonicalizing($listed->all(), $counted->all());
        $this->assertSame($counted->count(), $this->countFor($viewer));
        $this->assertSame($who === 'inativo', $counted->isEmpty());

        if ($counted->isNotEmpty()) {
            $queue->call('showOverdue')->assertDispatched('queue-focus-first', fn (string $event, array $params): bool => $counted->contains($params['ticketId']));
        }
    }

    public function test_a_de_colega_continua_marcada_atrasada_na_lista_e_o_tempo_do_aviso_nao_e_o_dela(): void
    {
        $this->overdue('de colega', minutes: 90);
        $this->overdue('silenciada', minutes: 40);
        $this->overdue('minha', minutes: 20);

        Livewire::actingAs($this->me)->test(Queue::class)
            ->assertSeeText('2 atrasadas · há 40 min')
            ->assertSeeText('Atrasada · 1 h');
    }

    public function test_ver_leva_a_atrasada_que_espera_ha_mais_tempo_entre_as_contadas_e_nao_a_primeira_da_lista(): void
    {
        $colleagues = $this->overdue('de colega', minutes: 90);
        $this->overdue('minha', minutes: 20);
        $oldest = $this->overdue('sem responsável', minutes: 40);

        Livewire::actingAs($this->me)->test(Queue::class)
            ->assertSet('drawnIds.0', $colleagues->id)
            ->call('showOverdue')
            ->assertDispatched('queue-focus-first', ticketId: $oldest->id);
    }

    public function test_uma_so_fica_no_singular_e_sem_atrasada_nao_ha_aviso_nem_selo(): void
    {
        $ticket = $this->overdue('minha');
        $this->actingAs($this->me);

        Livewire::test(Queue::class)->assertSeeText('1 atrasada · há 30 min')->assertSeeText('1 conversa atrasada');
        Livewire::test(QueueItem::class)->assertSeeText('1 atrasada')->assertDontSeeText('atrasadas');

        $ticket->forceFill(['waiting_since' => null])->save();

        Livewire::test(Queue::class)->assertDontSeeText('atrasada');
        Livewire::test(QueueItem::class)->assertDontSeeText('atrasada');
    }

    /** O menu conta sem passar pela Fila: as duas contas saem do mesmo escopo. */
    public function test_menu_e_fila_leem_a_mesma_conta(): void
    {
        $this->overdue('minha');
        $this->overdue('silenciada');

        $this->assertSame(app(TicketQueueQuery::class)->urgency($this->me)['overdue'], app(SidebarState::class)->counts($this->me)['breached']);
    }
}
