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
            'numa lista com outro item e espaços' => ['auto_explain, pg_stat_statements ,pg_cron', true],
            'entre aspas' => ['"pg_stat_statements"', true],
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

    public function test_falha_nao_lanca_e_registra_aviso(): void
    {
        $db = Mockery::mock(ConnectionInterface::class);
        $db->shouldReceive('scalar')->andReturn('pg_stat_statements');
        $db->shouldReceive('statement')->andThrow(new QueryException('pgsql', 'create extension', [], new PDOException('permission denied', 42501)));
        Log::spy();

        $this->assertSame('não ativada (veja o aviso acima)', (new PgStatStatements)->enable($db));
        Log::shouldHaveReceived('warning')->once();
    }
}
