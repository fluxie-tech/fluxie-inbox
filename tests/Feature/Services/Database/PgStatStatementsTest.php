<?php

namespace Tests\Feature\Services\Database;

use App\Services\Database\PgStatStatements;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Mockery;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;
use Throwable;

/** A conexão ao banco `postgres` é um dublê: o DDL não se observa no servidor de teste (sem preload). A prova real vem do contêiner descartável e da fumaça. */
class PgStatStatementsTest extends TestCase
{
    /** @return array<string, array{string, bool}> */
    public static function preloads(): array
    {
        return [
            'só a extensão' => ['pg_stat_statements', true],
            'numa lista com outro item e espaços' => ['auto_explain, pg_stat_statements ,pg_cron', true],
            'entre aspas' => ['"pg_stat_statements"', true],
            'sem a extensão' => ['auto_explain,pg_cron', false],
            'preload vazio' => ['', false],
            'nome parecido' => ['pg_stat_statements_extra', false],
        ];
    }

    #[DataProvider('preloads')]
    public function test_cria_a_extensao_so_quando_o_preload_a_traz(string $preload, bool $creates): void
    {
        $db = Mockery::mock(ConnectionInterface::class);
        $db->shouldReceive('scalar')->once()->with("select current_setting('shared_preload_libraries')")->andReturn($preload);
        $db->shouldReceive('statement')->times($creates ? 1 : 0)->with('create extension if not exists pg_stat_statements');
        Log::spy();

        $result = (new PgStatStatements)->enable($db);

        $this->assertSame($creates ? 'ativa' : 'preload desligado, nada a fazer', $result);
        Log::shouldNotHaveReceived('warning');
    }

    /** @return array<string, array{string, Throwable, bool}> */
    public static function falhas(): array
    {
        return [
            'sem permissão no create' => ['pg_stat_statements', new QueryException('pgsql', 'create extension', [], new PDOException('permission denied', 42501)), true],
            'falha ao ler o preload' => ['', new RuntimeException('sem conexão'), false],
        ];
    }

    public function test_preload_que_nao_e_texto_conta_como_desligado(): void
    {
        $db = Mockery::mock(ConnectionInterface::class);
        $db->shouldReceive('scalar')->once()->andReturn(null);
        $db->shouldNotReceive('statement');

        $this->assertSame('preload desligado, nada a fazer', (new PgStatStatements)->enable($db));
    }

    #[DataProvider('falhas')]
    public function test_falha_nao_lanca_e_registra_aviso(string $failsAt, Throwable $error, bool $failsOnCreate): void
    {
        $db = Mockery::mock(ConnectionInterface::class);
        if ($failsOnCreate) {
            $db->shouldReceive('scalar')->andReturn('pg_stat_statements');
            $db->shouldReceive('statement')->andThrow($error);
        } else {
            $db->shouldReceive('scalar')->andThrow($error);
            $db->shouldNotReceive('statement');
        }
        Log::spy();

        $result = (new PgStatStatements)->enable($db);

        $this->assertSame('não ativada (veja o aviso acima)', $result);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === ['erro' => $error->getMessage()]);
    }
}
