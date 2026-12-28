<?php

namespace Tests\Feature\Update;

use App\Actions\Update\RequestUpdate;
use App\Enums\AuditAction;
use App\Enums\UpdateStatus;
use App\Events\SystemUpdateChanged;
use App\Models\User;
use App\Services\Update\CloseUpdate;
use App\Services\Update\OpenUpdate;
use App\Services\Update\UpdateGate;
use App\Services\Update\UpdateNotice;
use App\Settings\UpdateSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** A faixa "Atualização em andamento" que todas as telas mostram. */
class UpdateNoticeTest extends TestCase
{
    use FakesUpdateWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->prepareUpdateSettings();
    }

    /** @return array<string, array{UpdateStatus, int, string, array{state: string, seconds: int}}> */
    public static function momentos(): array
    {
        return [
            'fazendo o backup' => [UpdateStatus::Backup, 0, '0.1.0', ['state' => 'running', 'seconds' => 0]],
            'contagem no meio' => [UpdateStatus::Reiniciando, 10, '0.1.0', ['state' => 'restarting', 'seconds' => 20]],
            'contagem vencida' => [UpdateStatus::Reiniciando, 90, '0.1.0', ['state' => 'restarting', 'seconds' => 0]],
            'app já na versão nova, vigia ainda não concluiu' => [UpdateStatus::Reiniciando, 90, '0.2.0', ['state' => 'idle', 'seconds' => 0]],
            'devolvida' => [UpdateStatus::Revertida, 0, '0.1.0', ['state' => 'idle', 'seconds' => 0]],
        ];
    }

    /** @param  array{state: string, seconds: int}  $expected */
    #[DataProvider('momentos')]
    public function test_quem_abre_a_tela_no_meio_ve_o_momento_certo(UpdateStatus $status, int $secondsAgo, string $running, array $expected): void
    {
        config(['fluxie.version' => $running]);
        OpenUpdate::start(null, '0.1.0', '0.2.0')?->update(['status' => $status, 'step_at' => now()->subSeconds($secondsAgo)]);

        $this->assertSame($expected, app(UpdateNotice::class)->current());
    }

    public function test_a_faixa_vai_em_toda_tela_logada_com_o_estado_do_servidor(): void
    {
        OpenUpdate::start(null, '0.1.0', '0.2.0');

        $this->actingAs(User::factory()->create())->get(route('inbox'))->assertSee('data-state="running"', false);
    }

    public function test_pedir_e_fechar_avisam_as_telas_abertas(): void
    {
        Queue::fake();
        Event::fake([SystemUpdateChanged::class]);
        app(RequestUpdate::class)(User::factory()->admin()->create(), UpdateGate::CONFIRM_WORD);
        $update = OpenUpdate::current() ?? throw new RuntimeException('não abriu');
        (new CloseUpdate)($update, UpdateStatus::Falhou, 'x', AuditAction::UpdateFailed);

        $this->assertSame(['running', 'idle'], Event::dispatched(SystemUpdateChanged::class)->map(fn (array $call): string => $call[0]->state)->all());
    }

    public function test_o_conteiner_grava_a_versao_com_que_subiu(): void
    {
        config(['fluxie.version' => '0.2.0']);
        $this->artisan('app:report-version', ['role' => 'worker'])->assertSuccessful();

        $this->assertSame('0.2.0', UpdateSettings::runningVersion('worker'));
        $this->assertNull(UpdateSettings::runningVersion('app'));
        foreach (['docker/worker.sh' => 'worker', 'docker/entrypoint/80-report-version.sh' => 'app'] as $script => $role) {
            $this->assertStringContainsString("app:report-version {$role}", (string) file_get_contents(base_path($script)));
        }
    }
}
