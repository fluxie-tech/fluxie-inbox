<?php

namespace Tests\Feature\Seeders;

use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\BotSession;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\QuickReply;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Reports\AttendanceReport;
use App\Services\Setup\SetupState;
use App\Settings\CompanySettings;
use Carbon\CarbonImmutable;
use Database\Seeders\ApresentacaoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

use function is_int;
use function str_contains;

class ApresentacaoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_recusa_rodar_em_producao_sem_gravar_nada(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->assertThrows(fn () => $this->app->make(ApresentacaoSeeder::class)->run(), RuntimeException::class, 'local');

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_num_dia_util_monta_equipe_fila_atendimentos_automacao_e_sla_de_hoje(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 14:00', config()->string('app.display_timezone')));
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
        $this->assertSame(['boleto', 'encerrar', 'pix', 'prazo', 'saudacao'], QuickReply::query()->orderBy('shortcut')->pluck('shortcut')->all());
        $canal = Channel::query()->with('workflow')->where('name', 'WhatsApp Vendas')->firstOrFail();
        $this->assertSame('Distribuidora', $canal->workflow?->name);
        $this->assertNotNull($canal->workflow->latestVersion());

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

        $abertos = Ticket::query()->whereIn('status', [TicketStatus::AGUARDANDO, TicketStatus::EM_ATENDIMENTO])->pluck('id');
        $ultimas = $abertos->map(fn (int $id): Message => Message::query()->where('ticket_id', $id)->orderByDesc('sent_at')->orderByDesc('id')->firstOrFail());
        $esperandoIds = Ticket::query()->where('status', TicketStatus::AGUARDANDO)->pluck('id');
        $this->assertCount(20, $ultimas);
        $this->assertCount(20, $ultimas->pluck('body')->unique(), 'A prévia de cada card é diferente das outras.');
        $this->assertSame(0, $ultimas->filter(fn (Message $m): bool => str_contains($m->body, 'Seu protocolo') || str_contains($m->body, 'ainda estou aguardando'))->count());
        $this->assertSame(14, $ultimas->filter(fn (Message $m): bool => $esperandoIds->contains($m->ticket_id) && $m->direction === MessageDirection::IN)->count(), 'Quem espera tem a mensagem do cliente por último.');

        $eventos = TicketEvent::query()->where('type', 'transferred')->get();
        $this->assertGreaterThanOrEqual(20, $eventos->count());
        $this->assertSame(0, $eventos->filter(fn (TicketEvent $e): bool => ! is_int($e->payload['to_sector'] ?? null) || ($e->payload['from_sector'] ?? null) === $e->payload['to_sector'])->count());

        // A mesma janela da tela Equipe: o dia de Brasília, com os limites no fuso do banco.
        $agora = CarbonImmutable::now(config()->string('app.display_timezone'));
        $porNome = collect(app(AttendanceReport::class)->for($agora->startOfDay()->setTimezone(config()->string('app.timezone')), $agora->setTimezone(config()->string('app.timezone')), CompanySettings::slaMinutes())['by_agent'])->keyBy('name');
        $this->assertEqualsWithDelta(80, $porNome['Bruno Lima']['sla_percent'], 4);
        $this->assertEqualsWithDelta(92, $porNome['Fernanda Costa']['sla_percent'], 4);
        $this->assertEquals(100, $porNome['Camila Ferreira']['sla_percent']);
    }

    public function test_num_domingo_nao_encerra_nada_hoje_e_mantem_30_dias_de_relatorio_e_a_auditoria_da_semana(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-13 14:00', config()->string('app.display_timezone')));
        $this->seed(ApresentacaoSeeder::class);

        $relatorio = app(AttendanceReport::class)->summary(now()->subDays(30), now(), CompanySettings::slaMinutes());
        $dias = Ticket::query()->where('status', TicketStatus::ENCERRADO)->pluck('opened_at')
            ->map(fn ($aberto) => $aberto->setTimezone(config()->string('app.display_timezone'))->dayOfWeek);

        $this->assertGreaterThan(400, $relatorio['opened']);
        $this->assertEqualsWithDelta(90, $relatorio['sla_percent'], 3);
        $this->assertEqualsWithDelta(240, $relatorio['median_seconds'], 90);
        $this->assertNotContains(0, $dias->all());
        $this->assertContains(6, $dias->all());

        $this->assertGreaterThanOrEqual(40, AuditLog::query()->where('created_at', '>=', now()->subWeek())->count());
        $this->assertSame(0, AuditLog::query()->where('created_at', '>', now())->count());
        $maisAntiga = CarbonImmutable::parse(AuditLog::query()->min('created_at'))->setTimezone(config()->string('app.display_timezone'));
        $this->assertSame(now()->subDays(6)->setTimezone(config()->string('app.display_timezone'))->toDateString(), $maisAntiga->toDateString());
    }
}
