<?php

namespace Tests\Feature\Team;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Team\Index;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Team\UserActivity;
use App\Settings\CompanySettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_keys;
use function count;
use function in_array;
use function range;

class TeamPageTest extends TestCase
{
    use RefreshDatabase;

    private ?Channel $channel = null;

    private function user(UserRole $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function ticket(TicketStatus $status, ?User $assignee = null): Ticket
    {
        return Ticket::factory()->for($this->channel ??= Channel::factory()->create())->create(['status' => $status, 'assigned_user_id' => $assignee?->id]);
    }

    public function test_atendente_nao_ve_a_tela(): void
    {
        $atendente = $this->user(UserRole::ATENDENTE);

        $this->actingAs($atendente)->get(route('team'))->assertForbidden();
        Livewire::actingAs($atendente)->test(Index::class)->assertForbidden();
    }

    public function test_reconexao_do_websocket_traz_quem_entrou_enquanto_estava_fora(): void
    {
        $tela = Livewire::actingAs($this->user(UserRole::SUPERVISOR))->test(Index::class);
        $nova = User::factory()->create(['name' => 'Nova Atendente']);
        $this->assertNull($tela->viewData('members')->firstWhere('id', $nova->id));

        $tela->dispatch('realtime-reconnected');

        $this->assertNotNull($tela->viewData('members')->firstWhere('id', $nova->id));
    }

    public function test_supervisor_e_admin_veem_todos_os_ativos(): void
    {
        $admin = $this->user(UserRole::ADMIN);
        $maria = User::factory()->create(['name' => 'Maria Souza']);
        $inativo = User::factory()->create(['name' => 'Zé Inativo', 'active' => false]);
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $maria);
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $maria);
        $this->ticket(TicketStatus::ENCERRADO, $maria);

        foreach ([$admin, $this->user(UserRole::SUPERVISOR)] as $viewer) {
            $members = Livewire::actingAs($viewer)->test(Index::class)->viewData('members');

            $this->assertSame(2, $members->firstWhere('id', $maria->id)->serving_count);
            $this->assertNull($members->firstWhere('id', $inativo->id));
        }
    }

    public function test_lista_so_aguardando_e_em_atendimento_com_protocolo_e_contato(): void
    {
        $aguardando = $this->ticket(TicketStatus::AGUARDANDO);
        $atendendo = $this->ticket(TicketStatus::EM_ATENDIMENTO, User::factory()->create());
        $pendente = $this->ticket(TicketStatus::PENDENTE);
        $encerrado = $this->ticket(TicketStatus::ENCERRADO);
        $atendendo->contact->update(['name' => null]);
        $comEspacos = $this->ticket(TicketStatus::AGUARDANDO);
        DB::table('contacts')->where('id', $comEspacos->contact_id)->update(['name' => '  Ana Silva ']);
        $semNumero = $this->ticket(TicketStatus::AGUARDANDO);
        DB::table('contacts')->where('id', $semNumero->contact_id)->update(['name' => '   ', 'wa_id' => null, 'lid' => '123456@lid']);

        $tickets = Livewire::actingAs($this->user(UserRole::SUPERVISOR))->test(Index::class)->viewData('openTickets')->all();

        $this->assertEqualsCanonicalizing([$aguardando->id, $atendendo->id, $comEspacos->id, $semNumero->id], array_keys($tickets));
        $this->assertSame($aguardando->protocol, $tickets[$aguardando->id]['protocol']);
        $this->assertSame($aguardando->contact->label(), $tickets[$aguardando->id]['contact']);
        $this->assertSame($atendendo->contact->fresh()?->label(), $tickets[$atendendo->id]['contact']);
        $this->assertSame('Ana Silva', $tickets[$comEspacos->id]['contact']);
        $this->assertSame($semNumero->contact->fresh()?->label(), $tickets[$semNumero->id]['contact']);
        $this->assertArrayNotHasKey($pendente->id, $tickets);
        $this->assertArrayNotHasKey($encerrado->id, $tickets);
    }

    /** @return array<string, array{int|null, bool}> */
    public static function usoDaPessoa(): array
    {
        return [
            'usou ha 1 min' => [1, false],
            'parada ha 10 min' => [10, true],
            'sem registro (desconhecido)' => [null, false],
        ];
    }

    #[DataProvider('usoDaPessoa')]
    public function test_ausente_e_quem_esta_sem_uso_ha_10_min(?int $minutes, bool $away): void
    {
        $maria = User::factory()->create();

        if ($minutes !== null) {
            $this->travelTo(now()->subMinutes($minutes));
            (new UserActivity)->touch($maria);
            $this->travelBack();
        }

        $ids = Livewire::actingAs($this->user(UserRole::SUPERVISOR))->test(Index::class)->viewData('awayIds');

        $this->assertSame($away, in_array($maria->id, $ids, true));
    }

    public function test_primeira_resposta_e_sla_de_hoje_por_pessoa_vem_do_relatorio(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-30 15:00:00'));
        $ana = User::factory()->create();
        $bia = User::factory()->create();
        $opened = now()->subHours(2);

        foreach ([2, 40] as $minutes) {
            Ticket::factory()->for($this->channel ??= Channel::factory()->create())->create([
                'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $ana->id,
                'opened_at' => $opened, 'first_wait_started_at' => $opened, 'first_human_reply_at' => $opened->copy()->addMinutes($minutes),
            ]);
        }

        $today = Livewire::actingAs($this->user(UserRole::SUPERVISOR))->test(Index::class)->viewData('today');

        $this->assertSame(50.0, $today[$ana->id]['sla_percent']);
        $this->assertNotNull($today[$ana->id]['median_seconds']);
        $this->assertArrayNotHasKey($bia->id, $today);
    }

    public function test_o_relatorio_de_hoje_e_recalculado_no_maximo_uma_vez_por_minuto(): void
    {
        // O Redis do CI expira pelo relógio real, que o travelTo não move: o teste fixa o cache em memória, que lê o relógio do Carbon.
        config(['cache.default' => 'array']);
        Cache::forgetDriver();
        $this->travelTo(CarbonImmutable::parse('2026-10-30 15:00:00'));
        $ana = User::factory()->create();
        $opened = now()->subHours(2);
        $reply = fn (int $minutes) => Ticket::factory()->for($this->channel ??= Channel::factory()->create())->create([
            'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $ana->id,
            'opened_at' => $opened, 'first_wait_started_at' => $opened, 'first_human_reply_at' => $opened->copy()->addMinutes($minutes),
        ]);
        $reply(2);
        $view = Livewire::actingAs($this->user(UserRole::SUPERVISOR))->test(Index::class);
        $this->assertSame(100.0, $view->viewData('slaToday'));

        $reply(40);
        $this->assertSame(100.0, $view->call('$refresh')->viewData('slaToday'));

        // O limite é de 60 s: aos 59 ainda vale o guardado, aos 60 o relatório roda de novo.
        $this->travel(59)->seconds();
        $this->assertSame(100.0, $view->call('$refresh')->viewData('slaToday'));

        $this->travel(1)->seconds();
        $this->assertSame(50.0, $view->call('$refresh')->viewData('slaToday'));
    }

    public function test_o_relatorio_de_hoje_fica_guardado_por_dia_de_brasilia_e_prazo_de_sla(): void
    {
        config(['cache.default' => 'array']);
        Cache::forgetDriver();
        $this->travelTo(CarbonImmutable::parse('2026-10-30 15:00:00'));
        $dia = CarbonImmutable::now(config()->string('app.display_timezone'))->format('Y-m-d');
        $chave = 'team-today:'.$dia.':'.CompanySettings::slaMinutes();
        Cache::put($chave, ['sla_percent' => 42.5, 'by_agent' => []], 60);

        $this->assertSame(42.5, Livewire::actingAs($this->user(UserRole::SUPERVISOR))->test(Index::class)->viewData('slaToday'));
    }

    public function test_cartoes_do_topo_batem_com_a_tabela_a_fila_e_o_relatorio_de_hoje(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-30 15:00:00'));
        $ana = User::factory()->create();
        $bia = User::factory()->create();
        $opened = now()->subHours(2);

        foreach ([[$ana, 2], [$bia, 40]] as [$person, $minutes]) {
            Ticket::factory()->for($this->channel ??= Channel::factory()->create())->create([
                'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $person->id,
                'opened_at' => $opened, 'first_wait_started_at' => $opened, 'first_human_reply_at' => $opened->copy()->addMinutes($minutes),
            ]);
        }
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $ana);
        $this->ticket(TicketStatus::AGUARDANDO);
        $this->ticket(TicketStatus::AGUARDANDO);
        $this->ticket(TicketStatus::PENDENTE);
        $this->ticket(TicketStatus::ENCERRADO);

        $view = Livewire::actingAs($this->user(UserRole::SUPERVISOR))->test(Index::class);

        $this->assertSame(3, $view->viewData('servingTotal'));
        $this->assertSame(2, $view->viewData('queueCount'));
        $this->assertSame(50.0, $view->viewData('slaToday'));
        $view->assertSeeText('Fila sem responsável');
    }

    /** @return array<string, array{int|null, int, string}> */
    public static function cargaDaPessoa(): array
    {
        return [
            'abaixo do limite' => [5, 3, '3 de 5'],
            'sem limite' => [null, 3, '3 em atendimento'],
            'acima do limite' => [5, 6, '6 de 5 (acima do limite)'],
        ];
    }

    #[DataProvider('cargaDaPessoa')]
    public function test_carga_mostra_n_de_limite_ou_n_em_atendimento(?int $limit, int $serving, string $text): void
    {
        $maria = User::factory()->create(['max_tickets' => $limit]);

        foreach (range(1, $serving) as $_) {
            $this->ticket(TicketStatus::EM_ATENDIMENTO, $maria);
        }

        Livewire::actingAs($this->user(UserRole::SUPERVISOR))->test(Index::class)->assertSeeText($text);
    }

    public function test_sla_do_cartao_e_da_tabela_tem_uma_casa_decimal_como_relatorios(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-30 15:00:00'));
        $ana = User::factory()->create();
        $opened = now()->subHours(2);

        foreach ([2, 3, 40] as $minutes) {
            Ticket::factory()->for($this->channel ??= Channel::factory()->create())->create([
                'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $ana->id,
                'opened_at' => $opened, 'first_wait_started_at' => $opened, 'first_human_reply_at' => $opened->copy()->addMinutes($minutes),
            ]);
        }

        Livewire::actingAs($this->user(UserRole::SUPERVISOR))->test(Index::class)->assertSeeText('66,7%')->assertDontSeeText('67%');
    }

    public function test_consultas_nao_crescem_com_o_numero_de_pessoas(): void
    {
        $viewer = $this->user(UserRole::SUPERVISOR);
        $count = function () use ($viewer): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::actingAs($viewer)->test(Index::class);

            return count(DB::getQueryLog());
        };
        $withData = function (int $people): void {
            foreach (User::factory()->count($people)->create() as $person) {
                // Atrasada, para o relatório ler também a lista de espera (o custo fixo entra nas duas medidas).
                $this->ticket(TicketStatus::EM_ATENDIMENTO, $person)->update(['waiting_since' => now()->subHours(2), 'sla_due_at' => now()->subHour()]);
                $person->sectors()->attach(Sector::factory()->create());
                (new UserActivity)->touch($person);
            }
        };
        $withData(1);
        $count(); // aquece o que o primeiro uso grava em cache
        $few = $count();
        $withData(5);

        $this->assertSame($few, $count());
    }
}
