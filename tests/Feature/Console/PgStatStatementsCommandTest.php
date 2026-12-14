<?php

namespace Tests\Feature\Console;

use App\Services\Backup\Restore\AdminDatabase;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Log;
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

        $this->artisan('app:pg-stat-statements')->assertExitCode(0);

        Log::shouldHaveReceived('warning')->once();
    }

    public function test_sem_preload_sai_com_zero_sem_criar_nada_no_banco_da_aplicacao(): void
    {
        Log::spy();

        $this->artisan('app:pg-stat-statements')->assertExitCode(0);

        $this->assertFalse(\DB::connection()->table('pg_extension')->where('extname', 'pg_stat_statements')->exists());
        Log::shouldNotHaveReceived('warning');
    }
}
