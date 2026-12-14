<?php

namespace App\Console\Commands;

use App\Services\Backup\Restore\AdminDatabase;
use App\Services\Database\PgStatStatements;
use Illuminate\Console\Command;
use Throwable;

class PgStatStatementsCommand extends Command
{
    protected $signature = 'app:pg-stat-statements';

    protected $description = 'Cria a extensão pg_stat_statements no banco postgres, se o servidor a carrega no preload (sempre sai com 0)';

    public function handle(AdminDatabase $admin, PgStatStatements $extension): int
    {
        try {
            $extension->enable($admin->connection());
        } catch (Throwable $e) {
            $this->warn('pg_stat_statements não ativado: '.$e->getMessage());
        }

        return self::SUCCESS;
    }
}
