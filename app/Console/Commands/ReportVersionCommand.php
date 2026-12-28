<?php

namespace App\Console\Commands;

use App\Services\Update\InstalledVersion;
use App\Settings\UpdateSettings;
use Illuminate\Console\Command;

/** Roda quando o contêiner sobe: a atualização troca um de cada vez e só segue quando o app novo se apresenta. */
class ReportVersionCommand extends Command
{
    protected $signature = 'app:report-version {role : app ou worker}';

    protected $description = 'Grava com que versão este contêiner subiu';

    public function handle(InstalledVersion $installed): int
    {
        UpdateSettings::reportRunning($this->argument('role'), $installed->current());

        return self::SUCCESS;
    }
}
