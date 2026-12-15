<?php

namespace Tests\Feature\Console;

use App\Services\Backup\Restore\AdminDatabase;
use App\Services\Database\PgStatStatements;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class PgStatStatementsCommandTest extends TestCase
{
    public function test_sem_o_banco_postgres_sai_com_zero_e_registra_aviso(): void
    {
        $this->app->instance(AdminDatabase::class, new class extends AdminDatabase
        {
            public function connection(): Connection
            {
                return $this->connectionTo('banco_que_nao_existe_pgss', 'pgsql_pgss_teste');
            }
        });
        Log::spy();

        $this->artisan('app:pg-stat-statements')->expectsOutputToContain('pg_stat_statements: não ativada')->assertExitCode(0);

        Log::shouldHaveReceived('warning')->once();
    }

    public function test_falha_ao_conectar_no_postgres_sai_com_zero_e_mostra_o_motivo(): void
    {
        $this->app->instance(AdminDatabase::class, new class extends AdminDatabase
        {
            public function connection(): Connection
            {
                throw new RuntimeException('sem acesso ao postgres');
            }
        });

        $this->artisan('app:pg-stat-statements')
            ->expectsOutputToContain('pg_stat_statements: não ativada: sem acesso ao postgres')
            ->assertExitCode(0);
    }

    public function test_sem_preload_sai_com_zero_e_diz_que_nada_foi_feito(): void
    {
        Log::spy();

        $this->artisan('app:pg-stat-statements')->expectsOutputToContain('pg_stat_statements: preload desligado, nada a fazer')->assertExitCode(0);

        Log::shouldNotHaveReceived('warning');
    }

    public function test_banco_da_aplicacao_igual_ao_admin_sai_com_zero_avisa_e_nao_cria_nada(): void
    {
        $this->app->instance(AdminDatabase::class, new class extends AdminDatabase
        {
            public function connection(): Connection
            {
                return DB::connection();
            }
        });
        $this->app->instance(PgStatStatements::class, Mockery::mock(PgStatStatements::class)->shouldNotReceive('enable')->getMock());

        $this->artisan('app:pg-stat-statements')->expectsOutputToContain('o banco da aplicação é o próprio postgres')->assertExitCode(0);
    }
}
