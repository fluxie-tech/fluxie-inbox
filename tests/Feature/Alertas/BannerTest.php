<?php

namespace Tests\Feature\Alertas;

use App\Enums\ChannelStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Alerts\Banner;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Alerts\AlertRecipients;
use App\Support\SidebarState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function str_contains;

class BannerTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{UserRole}> */
    public static function papeis(): array
    {
        return ['atendente' => [UserRole::ATENDENTE], 'supervisor' => [UserRole::SUPERVISOR], 'admin' => [UserRole::ADMIN]];
    }

    /** Sem o Banner no layout, o ponto, o toast e o som repetido somem: toda tela com menu lateral o monta, para qualquer papel. */
    #[DataProvider('telasPorPapel')]
    public function test_telas_com_menu_lateral_montam_o_banner(string $rota, UserRole $papel): void
    {
        $this->actingAs(User::factory()->create(['role' => $papel]))->get(route($rota))->assertOk()->assertSeeLivewire(Banner::class);
    }

    /** @return array<string, array{string, UserRole}> */
    public static function telasPorPapel(): array
    {
        $telas = [];

        foreach (['inbox', 'contatos', 'historico', 'profile.edit'] as $rota) {
            foreach (self::papeis() as $papel => [$role]) {
                $telas[$rota.' / '.$papel] = [$rota, $role];
            }
        }

        return $telas;
    }

    #[DataProvider('papeis')]
    public function test_publica_o_canal_caido_para_o_sino_em_qualquer_papel_e_zera_quando_volta(UserRole $papel): void
    {
        $canal = Channel::factory()->create(['name' => 'Loja Centro', 'status' => ChannelStatus::FAILED]);
        $this->actingAs(User::factory()->create(['role' => $papel]));

        // A assinatura é a ocorrência da queda (canal e down_since): o toast que fica conta o "fechar" por ela.
        $assinatura = $canal->id.'@'.($canal->fresh()->down_since?->timestamp ?? 0);
        Livewire::test(Banner::class)->assertViewHas('alertState', ['down' => ['Loja Centro'], 'breached' => 0, 'signature' => $assinatura]);

        $canal->update(['status' => ChannelStatus::WORKING]);

        Livewire::test(Banner::class)->assertViewHas('alertState', ['down' => [], 'breached' => 0, 'signature' => '']);
    }

    public function test_a_assinatura_da_queda_muda_quando_o_mesmo_canal_cai_de_novo(): void
    {
        $this->actingAs(User::factory()->create());
        $canal = Channel::factory()->create(['status' => ChannelStatus::FAILED, 'down_since' => now()->subHour(), 'down_alerted_at' => now()]);
        $primeira = Livewire::test(Banner::class)->viewData('alertState')['signature'];

        $canal->update(['down_since' => now()->subMinute()]);
        $segunda = Livewire::test(Banner::class)->viewData('alertState')['signature'];

        $this->assertNotSame($primeira, $segunda);
    }

    public function test_publica_so_os_estourados_que_a_pessoa_recebe(): void
    {
        $dono = User::factory()->create();
        $outro = User::factory()->create();
        $this->estourar($dono);

        $this->actingAs($dono);
        Livewire::test(Banner::class)->assertViewHas('alertState', ['down' => [], 'breached' => 1, 'signature' => '']);

        $this->actingAs($outro);
        Livewire::test(Banner::class)->assertViewHas('alertState', ['down' => [], 'breached' => 0, 'signature' => '']);
    }

    public function test_faixa_conta_so_os_estourados_que_tocam(): void
    {
        $dono = User::factory()->create();
        $base = ['channel_id' => Channel::factory()->create()->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $dono->id, 'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinutes(5)];
        Ticket::factory()->create($base);
        $mudo = Ticket::factory()->create($base + ['sla_alarm_muted_at' => now()]);

        $this->actingAs($dono);
        Livewire::test(Banner::class)->assertViewHas('alertState', fn (array $s): bool => $s['breached'] === 1);

        Ticket::query()->update(['sla_alarm_muted_at' => now()]);
        Livewire::test(Banner::class)->assertViewHas('alertState', fn (array $s): bool => $s['breached'] === 0);
        $this->assertNotNull($mudo->fresh()?->sla_alarm_muted_at);
    }

    public function test_vencido_sem_aviso_gravado_conta_na_faixa_e_na_barra_lateral(): void
    {
        $dono = User::factory()->create();
        Ticket::factory()->create([
            'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $dono->id,
            'waiting_since' => now()->subHour(), 'sla_warn_at' => null, 'sla_due_at' => now()->subMinutes(5),
        ]);

        $this->assertSame(1, app(AlertRecipients::class)->breachedFor($dono)->count());
        $this->assertSame(1, app(SidebarState::class)->counts($dono)['breached']);
    }

    public function test_pendente_vencido_nao_conta_na_faixa_nem_na_barra_lateral(): void
    {
        $dono = User::factory()->create();
        Ticket::factory()->create([
            'status' => TicketStatus::PENDENTE, 'assigned_user_id' => $dono->id,
            'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinutes(5),
        ]);

        $this->assertSame(0, app(AlertRecipients::class)->breachedFor($dono)->count());
        $this->assertSame(0, app(SidebarState::class)->counts($dono)['breached']);
    }

    public function test_selo_do_menu_nao_conta_o_silenciado(): void
    {
        $dono = User::factory()->create();
        $base = ['channel_id' => Channel::factory()->create()->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $dono->id, 'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinutes(5)];
        Ticket::factory()->create($base);
        Ticket::factory()->create($base + ['sla_alarm_muted_at' => now()]);

        $contagem = app(AlertRecipients::class)->breachedFor($dono)->count();

        $this->assertSame(1, app(SidebarState::class)->counts($dono)['breached']);
        $this->assertSame($contagem, app(SidebarState::class)->counts($dono)['breached']);
    }

    public function test_selo_do_atendente_segue_a_regra_da_faixa(): void
    {
        $setor = Sector::factory()->create();
        $atendente = User::factory()->create();
        $atendente->sectors()->attach($setor);
        $outro = User::factory()->create();
        Ticket::factory()->create([
            'channel_id' => Channel::factory()->create()->id,
            'sector_id' => $setor->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $outro->id,
            'waiting_since' => now()->subHour(),
            'sla_due_at' => now()->subMinutes(5),
        ]);

        $this->assertSame(0, app(SidebarState::class)->counts($atendente)['breached']);
    }

    public function test_silenciar_grava_so_15_min_ou_1_h_e_avisa_o_navegador(): void
    {
        Channel::factory()->create(['status' => ChannelStatus::FAILED]);
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(Banner::class)->call('mute', 5);
        $this->assertFalse($user->fresh()->alertSettings()->criticalMuted());

        Livewire::test(Banner::class)->call('mute', 15)->assertDispatched('alert-settings-updated');
        $this->assertTrue($user->fresh()->alertSettings()->criticalMuted());
        $this->assertLessThanOrEqual(15, (int) now()->diffInMinutes($user->fresh()->alertSettings()->muteCriticalUntil, true) + 1);

        // O painel do sino pede o mesmo silêncio por evento.
        $user->forceFill(['alert_settings' => null])->save();
        Livewire::test(Banner::class)->dispatch('mute-critical', minutes: 60)->assertDispatched('alert-settings-updated');
        $this->assertTrue($user->fresh()->alertSettings()->criticalMuted());
    }

    public function test_sla_segue_a_regra_dos_destinatarios_e_nao_a_visibilidade_do_ticket(): void
    {
        $setor = Sector::factory()->create();
        $eu = User::factory()->create();
        $eu->sectors()->attach($setor);
        $colega = User::factory()->create();
        $colega->sectors()->attach($setor);
        $supervisor = User::factory()->supervisor()->create();
        $estourado = (['sector_id' => $setor->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinutes(5)]);
        $doColega = Ticket::factory()->create([...$estourado, 'assigned_user_id' => $colega->id]);

        $this->actingAs($eu);
        Livewire::test(Banner::class)->assertViewHas('alertState', fn (array $s): bool => $s['breached'] === 0);

        $this->actingAs($supervisor);
        Livewire::test(Banner::class)->assertViewHas('alertState', fn (array $s): bool => $s['breached'] === 1);

        $doColega->update(['assigned_user_id' => null, 'status' => TicketStatus::AGUARDANDO]);
        $this->actingAs($eu);
        Livewire::test(Banner::class)->assertViewHas('alertState', fn (array $s): bool => $s['breached'] === 1);
    }

    private function estourar(User $dono): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => (Channel::query()->first() ?? Channel::factory()->create(['status' => ChannelStatus::WORKING]))->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $dono->id,
            'waiting_since' => now()->subHour(),
            'sla_due_at' => now()->subMinutes(5),
        ]);
    }

    public function test_ticket_updated_que_nao_muda_o_numero_nao_redesenha(): void
    {
        $dono = User::factory()->create();
        $this->estourar($dono);
        $this->actingAs($dono);

        $screen = Livewire::test(Banner::class)->assertViewHas('alertState', fn (array $s): bool => $s['breached'] === 1)
            ->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999]);

        $this->assertArrayNotHasKey('html', $screen->effects);
    }

    public function test_ticket_updated_que_muda_o_numero_redesenha(): void
    {
        $dono = User::factory()->create();
        $this->estourar($dono);
        $this->actingAs($dono);
        $screen = Livewire::test(Banner::class)->assertViewHas('alertState', fn (array $s): bool => $s['breached'] === 1);

        $this->estourar($dono);
        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999]);

        $this->assertArrayHasKey('html', $screen->effects);
        $screen->assertViewHas('alertState', fn (array $s): bool => $s['breached'] === 2);
    }

    public function test_alerts_refresh_e_channel_status_redesenham_com_o_numero_igual(): void
    {
        $dono = User::factory()->create();
        $this->estourar($dono);
        $canal = Channel::query()->firstOrFail();
        $this->actingAs($dono);
        $screen = Livewire::test(Banner::class);

        $screen->dispatch('alerts-refresh');
        $this->assertArrayHasKey('html', $screen->effects);

        $screen = Livewire::test(Banner::class)
            ->dispatch('echo-private:inbox,.channel.status', ['channel_id' => $canal->id, 'status' => 'WORKING']);
        $this->assertArrayHasKey('html', $screen->effects);
    }

    public function test_canal_que_cai_aparece_pelo_channel_status_com_o_numero_igual(): void
    {
        $dono = User::factory()->create();
        $this->estourar($dono);
        $this->actingAs($dono);
        $screen = Livewire::test(Banner::class)->assertViewHas('alertState', fn (array $s): bool => $s['down'] === []);

        $canal = Channel::factory()->create([
            'name' => 'Loja Centro', 'waha_session' => 'caido', 'active' => true, 'status' => ChannelStatus::STARTING,
            'down_since' => now()->subMinutes(10), 'down_alerted_at' => now()->subMinutes(5),
        ]);
        $screen->dispatch('echo-private:inbox,.channel.status', ['channel_id' => $canal->id, 'status' => 'STARTING']);

        $this->assertArrayHasKey('html', $screen->effects);
        $screen->assertViewHas('alertState', fn (array $s): bool => $s['down'] === ['Loja Centro']);
    }

    public function test_numero_que_muda_conta_uma_vez_so_na_requisicao(): void
    {
        $dono = User::factory()->create();
        $this->actingAs($dono);
        $screen = Livewire::test(Banner::class);
        $this->estourar($dono);

        DB::enableQueryLog();
        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999]);
        $contagens = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'count(*)') && str_contains($q['query'], 'sla_due_at'));

        $this->assertCount(1, $contagens);
    }

    public function test_dois_eventos_na_mesma_requisicao_mantem_o_redesenho(): void
    {
        $dono = User::factory()->create();
        $this->actingAs($dono);
        $screen = Livewire::test(Banner::class);
        $this->estourar($dono);

        $screen->update(calls: [['method' => 'onTicketUpdated', 'params' => [], 'path' => ''], ['method' => 'onTicketUpdated', 'params' => [], 'path' => '']]);

        $this->assertArrayHasKey('html', $screen->effects);
        $screen->assertViewHas('alertState', fn (array $s): bool => $s['breached'] === 1);
    }

    public function test_refresh_completo_regrava_o_numero_guardado(): void
    {
        $dono = User::factory()->create();
        $this->actingAs($dono);
        $screen = Livewire::test(Banner::class);

        $this->estourar($dono);
        $screen->call('$refresh')->assertViewHas('alertState', fn (array $s): bool => $s['breached'] === 1);
        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999]);

        $this->assertArrayNotHasKey('html', $screen->effects);
    }

    public function test_ouve_as_notificacoes_do_proprio_usuario(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $listeners = Livewire::test(Banner::class)->effects['listeners'];

        $this->assertContains('echo-private:users.'.$user->id.',.Illuminate\Notifications\Events\BroadcastNotificationCreated', $listeners);
    }

    public function test_sem_usuario_nao_conta_estourado_e_nao_silencia(): void
    {
        Livewire::test(Banner::class)
            ->assertViewHas('alertState', ['down' => [], 'breached' => 0, 'signature' => ''])
            ->call('mute', 15)
            ->assertNotDispatched('alert-settings-updated');
    }
}
