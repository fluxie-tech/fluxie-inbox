<?php

namespace Tests\Feature\Seeders;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\BotSession;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Reports\AttendanceReport;
use App\Services\Setup\SetupState;
use App\Settings\CompanySettings;
use Database\Seeders\ApresentacaoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class ApresentacaoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_recusa_rodar_em_producao_sem_gravar_nada(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        try {
            $this->app->make(ApresentacaoSeeder::class)->run();
            $this->fail('Deveria recusar em produção.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('local', $e->getMessage());
        }

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_cria_a_equipe_o_canal_e_a_empresa_da_apresentacao(): void
    {
        $this->seed(ApresentacaoSeeder::class);

        $this->assertSame('Casa Norte Distribuidora', CompanySettings::name());
        $this->assertTrue(SetupState::concluded());
        $this->assertSame(['5511900000000'], Channel::query()->where('name', 'WhatsApp Vendas')->pluck('phone')->all());
        $this->assertSame(1, User::query()->where('role', UserRole::ADMIN)->count());
        $this->assertSame(1, User::query()->where('role', UserRole::SUPERVISOR)->count());
        $this->assertSame(4, User::query()->where('role', UserRole::ATENDENTE)->count());
        $this->assertSame(0, User::query()->where('email', 'not like', '%@demo.local')->count());
        $this->assertSame(0, User::query()->whereNotNull('avatar_path')->count());
        $this->assertTrue(Hash::check(ApresentacaoSeeder::SENHA, User::query()->where('email', 'admin@demo.local')->firstOrFail()->password));
        $this->assertGreaterThanOrEqual(40, Contact::query()->count());
    }

    public function test_monta_a_fila_com_sla_atendimentos_automacao_e_nota_privada(): void
    {
        $this->seed(ApresentacaoSeeder::class);

        $esperando = Ticket::query()->where('status', TicketStatus::AGUARDANDO);
        $this->assertSame(14, $esperando->count());
        $this->assertSame(3, $esperando->distinct()->count('sector_id'));
        $this->assertSame(2, Ticket::query()->slaOverdue(now())->count());
        $this->assertSame(3, Ticket::query()->slaNear(now())->count());
        $this->assertSame(6, Ticket::query()->where('status', TicketStatus::EM_ATENDIMENTO)->whereNotNull('assigned_user_id')->count());
        $this->assertSame(2, Ticket::query()->where('status', TicketStatus::PENDENTE)->count());
        $this->assertSame(2, BotSession::query()->active()->count());
        $this->assertSame(1, TicketNote::query()->whereNotNull('user_id')->count());
        $this->assertGreaterThan(0, Ticket::query()->whereHas('tags')->count());
        $this->assertSame(0, User::query()->where('email', 'like', '%@teste.local')->count());
    }

    public function test_gera_30_dias_de_encerrados_com_sla_perto_da_meta_e_sem_domingo(): void
    {
        $this->seed(ApresentacaoSeeder::class);

        $relatorio = app(AttendanceReport::class)->summary(now()->subDays(30), now(), CompanySettings::slaMinutes());
        $dias = Ticket::query()->where('status', TicketStatus::ENCERRADO)->pluck('opened_at')
            ->map(fn ($aberto) => $aberto->setTimezone(config()->string('app.display_timezone'))->dayOfWeek);

        $this->assertGreaterThan(400, $relatorio['opened']);
        $this->assertEqualsWithDelta(90, $relatorio['sla_percent'], 3);
        $this->assertEqualsWithDelta(240, $relatorio['median_seconds'], 90);
        $this->assertNotContains(0, $dias->all());
        $this->assertContains(6, $dias->all());
    }

    public function test_grava_a_auditoria_da_semana_e_publica_a_automacao(): void
    {
        $this->seed(ApresentacaoSeeder::class);

        $this->assertGreaterThanOrEqual(40, AuditLog::query()->where('created_at', '>=', now()->subWeek())->count());
        $this->assertSame(0, AuditLog::query()->where('created_at', '>', now())->count());
        $canal = Channel::query()->with('workflow')->where('name', 'WhatsApp Vendas')->firstOrFail();
        $this->assertSame('Distribuidora', $canal->workflow?->name);
        $this->assertNotNull($canal->workflow->latestVersion());
    }
}
