<?php

namespace Tests\Feature\Backup\Restore;

use App\Services\Backup\Restore\AdminDatabase;
use App\Services\Backup\Restore\Maintenance;
use App\Services\Backup\Restore\RestoreGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class RestoreGateTest extends TestCase
{
    // A guarda consulta `system_updates`: sem o trait, o paralelo não troca para o banco do processo e lê o banco base, que outra execução pode estar recriando.
    use RefreshDatabase;

    public function test_banco_de_administracao_inacessivel_avisa_o_admin_e_registra_o_erro(): void
    {
        Exceptions::fake();
        $this->mock(Maintenance::class, fn (MockInterface $mock) => $mock->shouldReceive('problem')->andReturn(null));
        $this->mock(AdminDatabase::class, fn (MockInterface $mock) => $mock->shouldReceive('canCreate')->andThrow(new RuntimeException('conexão recusada')));

        $blocker = app(RestoreGate::class)->restoreBlocker(config()->string('backup.restore.confirm_word'));

        $this->assertSame('Não foi possível conectar ao banco de administração (`postgres`) com o usuário do app.', $blocker);
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'conexão recusada');
    }

    public function test_confirmacao_errada_pede_a_palavra_certa(): void
    {
        $this->assertSame('Digite RESTAURAR para confirmar.', app(RestoreGate::class)->restoreBlocker('restaurar'));
    }

    public function test_usuario_sem_permissao_de_criar_banco_e_recusado(): void
    {
        $this->mock(Maintenance::class, fn (MockInterface $mock) => $mock->shouldReceive('problem')->andReturn(null));
        $this->mock(AdminDatabase::class, fn (MockInterface $mock) => $mock->shouldReceive('canCreate')->andReturn(false));

        $this->assertSame(
            'O usuário do banco não pode criar bancos (precisa ser superusuário ou ter CREATEDB).',
            app(RestoreGate::class)->restoreBlocker(config()->string('backup.restore.confirm_word')),
        );
    }
}
