<?php

namespace Tests\Feature\Services\Database;

use App\Services\Database\PgStatStatements;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Mockery;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A conexão ao banco `postgres` é um dublê: o DDL não se observa no servidor de teste (sem preload). A prova real vem do contêiner descartável e da fumaça. */
class PgStatStatementsTest extends TestCase
{
    /** @return array<string, array{string, bool}> */
    public static function preloads(): array
    {
        return [
            'só a extensão' => ['pg_stat_statements', true],
            'numa lista com outro item e aspas' => ['"auto_explain", pg_stat_statements ,pg_cron', true],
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

        (new PgStatStatements)->enable($db);

        Log::shouldNotHaveReceived('warning');
    }

    public function test_falta_de_permissao_no_create_nao_lanca_e_registra_aviso(): void
    {
        $db = Mockery::mock(ConnectionInterface::class);
        $db->shouldReceive('scalar')->andReturn('pg_stat_statements');
        $db->shouldReceive('statement')->andThrow(new QueryException('pgsql', 'create extension', [], new PDOException('permission denied', 42501)));
        Log::spy();

        (new PgStatStatements)->enable($db);

        Log::shouldHaveReceived('warning')->once();
    }

    public function test_falha_ao_ler_o_preload_nao_lanca_e_registra_aviso(): void
    {
        $db = Mockery::mock(ConnectionInterface::class);
        $db->shouldReceive('scalar')->andThrow(new \RuntimeException('sem conexão'));
        $db->shouldNotReceive('statement');
        Log::spy();

        (new PgStatStatements)->enable($db);

        Log::shouldHaveReceived('warning')->once();
    }
}
