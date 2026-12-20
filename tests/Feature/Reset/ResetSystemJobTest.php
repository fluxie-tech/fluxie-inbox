<?php

namespace Tests\Feature\Reset;

use App\Jobs\ResetSystemJob;
use App\Services\Backup\Restore\RestoreProgress;
use App\Services\Backup\Restore\RestoreRejected;
use App\Services\Reset\ResetSystem;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class ResetSystemJobTest extends TestCase
{
    public function test_o_job_roda_na_fila_history_com_o_prazo_da_restauracao(): void
    {
        $job = new ResetSystemJob;

        $this->assertSame('history', $job->queue);
        $this->assertSame(840, $job->timeout);
        $this->assertSame(1, $job->tries);
        $this->assertTrue($job->failOnTimeout);
    }

    public function test_failed_marca_o_andamento_como_falho_com_o_comando(): void
    {
        app(RestoreProgress::class)->begin('Zerando o sistema', ResetSystem::STEPS, 'reset');

        (new ResetSystemJob)->failed(new RuntimeException('tempo'));

        $state = app(RestoreProgress::class)->get();
        $this->assertSame('failed', $state['status']);
        $this->assertStringContainsString('app:reset-system --continue', $state['message']);
    }

    public function test_failed_por_tempo_reporta_o_erro_e_por_falha_de_passo_nao_reporta_de_novo(): void
    {
        Exceptions::fake();
        $progress = app(RestoreProgress::class);
        $progress->begin('Zerando o sistema', ResetSystem::STEPS, 'reset');

        (new ResetSystemJob)->failed(new RuntimeException('tempo'));
        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'tempo');

        Exceptions::fake();
        (new ResetSystemJob)->failed(new RuntimeException('de novo'));
        Exceptions::assertNothingReported();
    }

    public function test_failed_preserva_a_mensagem_especifica_ja_gravada(): void
    {
        $progress = app(RestoreProgress::class);
        $progress->begin('Zerando o sistema', ResetSystem::STEPS, 'reset');
        $progress->fail('Não foi possível recriar o banco. Para continuar: php artisan app:reset-system --continue');

        (new ResetSystemJob)->failed(new RuntimeException('x'));

        $this->assertStringContainsString('recriar o banco', $progress->get()['message']);
    }

    public function test_handle_so_registra_a_recusa_e_nao_relanca(): void
    {
        Log::spy();
        $reset = $this->mock(ResetSystem::class);
        $reset->shouldReceive('run')->once()->andThrow(new RestoreRejected('ocupado'));

        (new ResetSystemJob)->handle($reset);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === ['erro' => 'ocupado']);
    }

    public function test_failed_sem_excecao_marca_o_andamento_e_nao_reporta_nada(): void
    {
        Exceptions::fake();
        $progress = app(RestoreProgress::class);
        $progress->begin('Zerando o sistema', ResetSystem::STEPS, 'reset');

        (new ResetSystemJob)->failed(null);

        Exceptions::assertNothingReported();
        $this->assertSame('failed', $progress->get()['status']);
    }
}
