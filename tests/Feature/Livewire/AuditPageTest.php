<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Audit\Index;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Support\Navigation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_map;
use function preg_quote;
use function range;
use function str_repeat;
use function trim;

class AuditPageTest extends TestCase
{
    use RefreshDatabase;

    private ?Channel $channel = null;

    private function page(UserRole $role = UserRole::ADMIN): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => $role]))->test(Index::class);
    }

    private function event(string $type, ?User $actor = null, ?array $payload = null, ?CarbonImmutable $at = null, ?Ticket $ticket = null): TicketEvent
    {
        $event = TicketEvent::create([
            'ticket_id' => ($ticket ?? Ticket::factory()->for($this->channel ??= Channel::factory()->create())->create())->id,
            'type' => $type,
            'actor_user_id' => $actor?->id,
            'payload' => $payload,
        ]);
        $event->forceFill(['created_at' => $at ?? now()])->save();

        return $event;
    }

    public function test_supervisor_e_admin_entram_atendente_nao(): void
    {
        $this->actingAs(User::factory()->create())->get('/auditoria')->assertForbidden();
        $this->actingAs(User::factory()->supervisor()->create())->get('/auditoria')->assertOk();
        $this->actingAs(User::factory()->admin()->create())->get('/auditoria')->assertOk();
    }

    public function test_supervisor_nao_ve_a_aba_sistema_e_admin_ve(): void
    {
        $this->actingAs(User::factory()->supervisor()->create())->get('/auditoria')
            ->assertDontSee('aria-label="Tipo de auditoria"', false)->assertDontSee(route('auditoria.sistema'));
        $admin = $this->actingAs(User::factory()->admin()->create())->get('/auditoria')
            ->assertSee(route('auditoria.sistema'));
        $this->assertMatchesRegularExpression(
            '#aria-label="Tipo de auditoria".*?href="'.preg_quote(route('auditoria'), '#').'"#s',
            $admin->getContent(),
        );
    }

    public function test_supervisor_ve_o_item_auditoria_no_menu(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $this->assertContains('auditoria', array_map(fn ($item) => $item->route, (new Navigation)->visible($supervisor)));
    }

    public function test_lista_com_protocolo_usuario_acao_e_detalhe_do_mais_novo_ao_mais_velho(): void
    {
        // O protocolo leva o ano da abertura.
        $this->travelTo('2026-12-11 15:00:00');
        $ana = User::factory()->create(['name' => 'Ana Atendente']);
        $this->event('closed', $ana, ['reason' => 'manual', 'close_reason_id' => CloseReason::query()->where('name', 'Resolvido')->value('id'), 'summary' => 'Cotacao enviada'], now()->subHour());
        $this->event('claimed', $ana, null, now());

        $this->page()->assertSeeInOrder(['assumiu', 'encerrou'])
            ->assertSee('Ana Atendente')->assertSee('2026-000')
            ->assertSee('Cotacao enviada')->assertSee('Resolvido');
    }

    public function test_filtra_por_tipo_usuario_e_periodo(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Atendente']);
        $bia = User::factory()->create(['name' => 'Bia Atendente']);
        $alfa = Sector::factory()->create(['name' => 'Setor Alfa']);
        $velho = Sector::factory()->create(['name' => 'Setor Velho']);
        $this->event('transferred', $ana, ['to_sector' => $alfa->id], now());
        $this->event('closed', $bia, ['reason' => 'manual', 'summary' => 'Resumo da Bia'], now());
        $this->event('transferred', $ana, ['to_sector' => $velho->id], now()->subDays(10));

        $this->page()->set('type', 'closed')->assertSee('Resumo da Bia')->assertDontSee('Setor Alfa');
        $this->page()->set('userId', $ana->id)->assertDontSee('Resumo da Bia')->assertSee('Setor Alfa')->assertDontSee('Setor Velho');
        $this->page()->set('period', '30')->assertSee('Setor Velho');
    }

    public function test_horario_em_sao_paulo_e_hoje_comeca_a_meia_noite_de_la(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-31 01:00:00'));
        $hoje = Sector::factory()->create(['name' => 'Setor de Hoje']);
        $ontem = Sector::factory()->create(['name' => 'Setor de Ontem']);
        $this->event('transferred', null, ['to_sector' => $hoje->id], CarbonImmutable::parse('2026-10-30 12:00:00'));
        $this->event('transferred', null, ['to_sector' => $ontem->id], CarbonImmutable::parse('2026-10-30 02:00:00'));

        $this->page()->set('period', 'hoje')->assertSee('Setor de Hoje')->assertDontSee('Setor de Ontem')->assertSee('30/10 09:00');
    }

    public function test_pagina_de_25_em_25(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-30 12:00:00', 'UTC'));
        $ticket = Ticket::factory()->for($this->channel ??= Channel::factory()->create())->create();
        foreach (range(1, 30) as $n) {
            $this->event('opened', null, null, now()->subMinutes($n), $ticket);
        }

        // Do mais novo ao mais velho, em Brasília: o 1º evento é 11:59 UTC (08:59) e o 30º, 11:30 UTC (08:30), que fica na página 2.
        $this->page()->assertSee('30/10 08:59')->assertSee('30/10 08:35')->assertDontSee('30/10 08:34')->assertDontSee('30/10 08:30');
    }

    public function test_evento_de_sistema_aparece_como_sistema(): void
    {
        $this->event('closed', null, ['reason' => 'inatividade']);

        $this->page()->assertSee('Sistema')->assertSee('por inatividade');
    }

    public function test_protocolo_de_ticket_encerrado_leva_ao_historico_e_o_de_aberto_a_fila(): void
    {
        $channel = $this->channel ??= Channel::factory()->create();
        $closed = Ticket::factory()->for($channel)->create(['status' => TicketStatus::ENCERRADO, 'closed_at' => now(), 'protocol' => '2026-000901']);
        $open = Ticket::factory()->for($channel)->create(['status' => TicketStatus::AGUARDANDO, 'protocol' => '2026-000902']);
        $this->event('closed', null, null, null, $closed);
        $this->event('claimed', null, null, null, $open);

        $html = $this->page()->html();

        $this->assertMatchesRegularExpression('#<a href="[^"]*/historico\?ticketId='.$closed->id.'"[^>]*>\s*2026-000901\s*</a>#', $html);
        $this->assertMatchesRegularExpression('#<a href="[^"]*/inbox"[^>]*>\s*2026-000902\s*</a>#', $html);
    }

    public function test_acao_aparece_como_verbo_inclusive_a_do_sla(): void
    {
        $this->event('sla_breached', null, ['waiting_since' => '2026-10-30T13:00:00+00:00', 'due_at' => '2026-10-30T13:10:00+00:00']);
        $this->event('sla_alarm_muted', User::factory()->create());
        $this->event('transfer_undone', User::factory()->create(), ['undone_event_id' => 1]);
        $this->event('close_undone', User::factory()->create(), ['undone_event_id' => 2]);
        $this->event('reopened', User::factory()->create(), ['previous' => ['closed_at' => '2026-10-30T13:00:00+00:00']]);

        $this->page()->assertSee('estourou o SLA')->assertSee('silenciou o alarme do SLA')->assertSee('desfez a transferência')->assertSee('desfez o encerramento')->assertSee('reabriu o ticket');
    }

    public function test_detalhe_longo_fica_recolhido_e_o_curto_aparece_direto(): void
    {
        $longo = str_repeat('Cliente pediu segunda via e prazo. ', 4);
        $this->event('closed', null, ['reason' => 'manual', 'summary' => $longo]);

        $this->page()->assertSee('Ver detalhe')->assertSee(trim($longo));

        TicketEvent::query()->delete();
        $this->event('closed', null, ['reason' => 'manual', 'summary' => 'Resolvido na hora']);

        $this->page()->assertDontSee('Ver detalhe')->assertSee('Resolvido na hora');
    }

    public function test_periodo_padrao_e_o_invalido_valem_sete_dias(): void
    {
        $this->travelTo('2026-10-30 12:00:00');
        $perto = Sector::factory()->create(['name' => 'Setor Perto']);
        $longe = Sector::factory()->create(['name' => 'Setor Longe']);
        $this->event('transferred', null, ['to_sector' => $perto->id], now()->subDays(7));
        $this->event('transferred', null, ['to_sector' => $longe->id], now()->subDays(8));

        $this->page()->assertSee('Setor Perto')->assertDontSee('Setor Longe');
        $this->page()->set('period', 'xyz')->assertSee('Setor Perto')->assertDontSee('Setor Longe');
    }

    /** @return array<string, array{string, int, int}> */
    public static function janelas(): array
    {
        return ['7 dias' => ['7', 7, 8], '30 dias' => ['30', 30, 31]];
    }

    #[DataProvider('janelas')]
    public function test_o_periodo_inclui_o_ultimo_dia_e_deixa_o_seguinte_de_fora(string $periodo, int $dentro, int $fora): void
    {
        $this->travelTo('2026-10-30 12:00:00');
        $a = Sector::factory()->create(['name' => 'Setor Dentro']);
        $b = Sector::factory()->create(['name' => 'Setor Fora']);
        $this->event('transferred', null, ['to_sector' => $a->id], now()->subDays($dentro));
        $this->event('transferred', null, ['to_sector' => $b->id], now()->subDays($fora));

        $this->page()->set('period', $periodo)->assertSee('Setor Dentro')->assertDontSee('Setor Fora');
    }

    /** @return array<string, array{string, string|int}> */
    public static function filtros(): array
    {
        return ['período' => ['period', '30'], 'usuário' => ['userId', 1], 'ação' => ['type', 'closed']];
    }

    #[DataProvider('filtros')]
    public function test_trocar_o_filtro_volta_para_a_primeira_pagina(string $campo, string|int $valor): void
    {
        $ticket = Ticket::factory()->for($this->channel ??= Channel::factory()->create())->create();
        foreach (range(1, 30) as $n) {
            $this->event('opened', null, null, now()->subMinutes($n), $ticket);
        }

        $this->page()->call('gotoPage', 2)->assertSet('paginators.page', 2)->set($campo, $valor)->assertSet('paginators.page', 1);
    }

    public function test_os_filtros_trazem_o_id_do_usuario_e_a_acao_com_a_inicial_maiuscula(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Atendente']);

        $this->assertMatchesRegularExpression('/value="'.$ana->id.'"\s+wire:key="'.$ana->id.'"\s*>Ana Atendente</', $this->page()->html());
        $this->page()->assertSee('Abriu o ticket')->assertSee('Enviou uma mensagem');
    }

    public function test_a_lista_carrega_ticket_e_autor_sem_carga_preguicosa(): void
    {
        $this->event('closed', User::factory()->create());
        $this->event('claimed', User::factory()->create());
        Log::spy();

        $this->page()->assertSee('assumiu');

        Log::shouldNotHaveReceived('warning');
    }

    public function test_auditoria_vazia_diz_que_nao_ha_evento(): void
    {
        $this->page()->assertSee('Nenhum evento no período.');
    }
}
