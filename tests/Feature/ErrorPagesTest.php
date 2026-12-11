<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Backup\Restore\RestoreProgress;
use App\Settings\CompanySettings;
use App\Support\SettingsMemo;
use Exception;
use Illuminate\Database\LostConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use Throwable;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
        $this->withoutVite();
    }

    /** @return array<string, array{string, string, string, string|null, string|null}> código, título, frase, texto da ação, rota da ação */
    public static function paginas(): array
    {
        return [
            '403' => ['403', 'Você não tem acesso a esta tela', 'Peça a quem administra o sistema.', 'Voltar para a Fila', 'inbox'],
            '404' => ['404', 'Não encontramos esta página', 'O endereço pode ter mudado.', 'Voltar para a Fila', 'inbox'],
            '419' => ['419', 'Sua sessão expirou', 'Por segurança, entre de novo. Se você escrevia uma mensagem, o rascunho ficou guardado neste navegador.', 'Entrar de novo', 'login'],
            '500' => ['500', 'Algo deu errado do nosso lado', 'O erro foi registrado. Tente de novo em instantes.', 'Tentar de novo', null],
            '503' => ['503', 'Estamos em manutenção', 'Voltamos em alguns minutos. Esta página se atualiza sozinha.', null, null],
        ];
    }

    #[DataProvider('paginas')]
    public function test_cada_codigo_mostra_titulo_frase_acao_e_o_codigo(string $codigo, string $titulo, string $frase, ?string $acao, ?string $rota): void
    {
        $this->instance(RestoreProgress::class, Mockery::mock(RestoreProgress::class, fn ($m) => $m->shouldReceive('isRunning')->andReturn(false)));

        $html = view("errors.$codigo")->render();

        $this->assertStringContainsString($titulo, $html);
        $this->assertStringContainsString($frase, $html);
        $this->assertStringContainsString("Erro $codigo", $html);
        if ($acao === null) {
            $this->assertStringNotContainsString('Voltar para a Fila', $html);
            $this->assertStringNotContainsString('Entrar de novo', $html);

            return;
        }
        $this->assertStringContainsString($acao, $html);
        if ($rota !== null) {
            $this->assertStringContainsString(route($rota), $html);
        }
    }

    public function test_403_para_atendente_sem_permissao(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::ATENDENTE]))
            ->get('/auditoria/sistema')->assertForbidden()->assertSee('Você não tem acesso a esta tela');
    }

    /** @return array<string, array{bool, Throwable|null}> banco no ar, exceção que gerou o 500 */
    public static function bancos(): array
    {
        return [
            'banco no ar: nome da empresa' => [true, null],
            'erro comum com banco no ar: nome da empresa' => [true, new RuntimeException('falha qualquer')],
            'banco fora: app.name' => [false, null],
            'QueryException: app.name sem tentar o banco' => [true, new QueryException('pgsql', 'select 1', [], new Exception('x'))],
            'PDOException: app.name sem tentar o banco' => [true, new PDOException('x')],
            'conexão perdida: app.name sem tentar o banco' => [true, new LostConnectionException('x')],
        ];
    }

    #[DataProvider('bancos')]
    public function test_500_renderiza_com_a_marca_da_empresa_ou_com_app_name_quando_o_banco_falha(bool $bancoNoAr, ?Throwable $erro): void
    {
        config(['app.name' => 'NomeDoApp']);
        CompanySettings::save(['name' => 'Acme Ltda']);
        app(SettingsMemo::class)->forget('company.name');
        $padrao = config('database.default');

        $usaBanco = $bancoNoAr && ($erro === null || ! ($erro instanceof PDOException || $erro instanceof LostConnectionException));

        if (! $bancoNoAr) {
            config(['database.default' => 'nada']);
        }

        try {
            $html = view('errors.500', $erro ? ['exception' => new HttpException(500, '', $erro)] : [])->render();
        } finally {
            config(['database.default' => $padrao]); // o rollback do RefreshDatabase precisa da conexão de volta
        }

        $this->assertStringContainsString('Algo deu errado do nosso lado', $html);
        $this->assertStringContainsString($usaBanco ? 'Acme Ltda' : 'NomeDoApp', $html);
        $this->assertStringNotContainsString($usaBanco ? 'NomeDoApp' : 'Acme Ltda', $html);
    }

    public function test_503_distingue_restauracao_de_manutencao(): void
    {
        foreach ([[true, 'Restauração do banco em andamento'], [false, 'Estamos em manutenção']] as [$running, $texto]) {
            $this->instance(RestoreProgress::class, Mockery::mock(RestoreProgress::class, fn ($m) => $m->shouldReceive('isRunning')->andReturn($running)));

            $html = view('errors.503')->render();

            $this->assertStringContainsString($texto, $html);
            $this->assertStringContainsString('http-equiv="refresh"', $html);
        }
    }
}
