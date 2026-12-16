<?php

namespace Tests\Feature\Backup\Restore;

use App\Models\AuditLog;
use App\Services\Backup\DumpFailed;
use App\Services\Backup\Restore\InvalidDump;
use App\Services\Backup\Restore\RestoreReport;
use App\Services\Backup\Restore\RestoreRequest;
use App\Services\Backup\Restore\RestoreRun;
use App\Services\Backup\Restore\SwapFailed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class RestoreReportTest extends TestCase
{
    use RefreshDatabase;

    private function run_(string $mode = 'restore'): RestoreRun
    {
        return new RestoreRun(new RestoreRequest($mode, 'bucket:x.dump', 'Jessé <j@example.com>'));
    }

    public function test_a_mensagem_de_sucesso_diz_por_quantos_dias_o_banco_anterior_fica(): void
    {
        Notification::fake();
        config(['backup.restore.keep_old_days' => 9]);

        $message = app(RestoreReport::class)->succeeded($this->run_());

        $this->assertSame('Restauração concluída. O banco anterior ficou guardado por 9 dias.', $message);
    }

    public function test_a_mensagem_de_sucesso_do_switch_nao_fala_de_dias(): void
    {
        Notification::fake();

        $message = app(RestoreReport::class)->succeeded($this->run_('switch'));

        $this->assertSame('O banco guardado voltou a ser o ativo. O banco que estava ativo ficou guardado.', $message);
    }

    public function test_os_avisos_dos_passos_de_melhor_esforco_vao_depois_da_mensagem(): void
    {
        Notification::fake();
        Exceptions::fake();
        config(['backup.restore.keep_old_days' => 7]);
        $run = $this->run_();
        $run->bestEffort('Aviso A.', fn () => throw new RuntimeException('falhou A'));
        $run->bestEffort('Aviso B.', fn () => throw new RuntimeException('falhou B'));

        $message = app(RestoreReport::class)->succeeded($run);

        $this->assertSame('Restauração concluída. O banco anterior ficou guardado por 7 dias. Atenção: Aviso A. Aviso B.', $message);
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'falhou A');
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'falhou B');
    }

    public function test_falha_do_backup_de_seguranca_mostra_o_texto_fixo_e_vai_para_o_log(): void
    {
        Exceptions::fake();

        $message = app(RestoreReport::class)->publicMessage(new DumpFailed('host 10.0.0.5'));

        $this->assertSame('O backup de segurança falhou, então nada foi trocado. O detalhe está no log do app.', $message);
        Exceptions::assertReported(fn (DumpFailed $e): bool => $e->getMessage() === 'host 10.0.0.5');
    }

    public function test_erro_de_negocio_mostra_a_propria_mensagem_sem_ir_para_o_log(): void
    {
        Exceptions::fake();
        $report = app(RestoreReport::class);

        $this->assertSame('Arquivo ruim.', $report->publicMessage(new InvalidDump('Arquivo ruim.')));
        $this->assertSame('Não voltou.', $report->publicMessage(new SwapFailed('Não voltou.')));
        Exceptions::assertNothingReported();
    }

    public function test_erro_inesperado_mostra_so_a_classe_e_vai_para_o_log(): void
    {
        Exceptions::fake();

        $message = app(RestoreReport::class)->publicMessage(new RuntimeException('senha S3nh@'));

        $this->assertSame('Erro inesperado na restauração (RuntimeException). Veja o log do app.', $message);
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'senha S3nh@');
    }

    public function test_o_log_traz_modo_origem_ator_resultado_e_mensagem(): void
    {
        Log::spy();

        app(RestoreReport::class)->log($this->run_('switch'), 'ok', 'Tudo certo.');

        Log::shouldHaveReceived('notice')->withArgs(fn (string $message, array $context): bool => $message === 'Restauração do banco'
            && $context === [
                'mode' => 'switch',
                'source' => 'bucket:x.dump',
                'actor' => 'Jessé <j@example.com>',
                'result' => 'ok',
                'message' => 'Tudo certo.',
            ])->once();
        $this->assertSame('switch', AuditLog::query()->sole()->detail['mode'] ?? null);
    }
}
