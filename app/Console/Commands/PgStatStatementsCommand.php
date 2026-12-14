<?php

namespace App\Console\Commands;

use App\Services\Backup\Restore\AdminDatabase;
use App\Services\Database\PgStatStatements;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class PgStatStatementsCommand extends Command
{
    protected $signature = 'app:pg-stat-statements';

    protected $description = 'Cria a extensão pg_stat_statements no banco postgres, se o servidor a carrega no preload (sempre sai com 0)';

    public function handle(AdminDatabase $admin, PgStatStatements $extension): int
    {
        try {
            $postgres = $admin->connection();

            // Banco da aplicação chamado `postgres`: a extensão entraria nos backups e o DumpInspector recusaria a restauração.
            if ($postgres->getDatabaseName() === DB::connection()->getDatabaseName()) {
                $this->warn('pg_stat_statements: não ativada, o banco da aplicação é o próprio postgres e a extensão entraria nos backups');

                return self::SUCCESS;
            }

            $this->line('pg_stat_statements: '.$extension->enable($postgres));
        } catch (Throwable $e) {
            $this->warn('pg_stat_statements: não ativada: '.$e->getMessage());
        }

        return self::SUCCESS;
    }
}
