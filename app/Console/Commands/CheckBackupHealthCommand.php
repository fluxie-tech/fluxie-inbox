<?php

namespace App\Console\Commands;

use App\Notifications\BackupStale;
use App\Services\Alerts\AlertRecipients;
use App\Services\Backup\BackupCatalog;
use App\Settings\BackupStatus;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;
use Throwable;

use function max;

class CheckBackupHealthCommand extends Command
{
    /** Um aviso de atraso por dia, no máximo: repetir de hora em hora viraria ruído. */
    private const REALERT_HOURS = 24;

    protected $signature = 'app:check-backup-health';

    protected $description = 'Avisa os admins quando passa de 26 h sem um backup bom do banco';

    public function handle(AlertRecipients $recipients, BackupCatalog $catalog): int
    {
        // Vale o mais novo entre o registro e o arquivo no bucket: o banco restaurado lembra o "último backup bom" de antes
        // do próprio dump. Nunca houve backup bom (primeiro deploy): a carência de 26 h conta da primeira checagem, para o
        // aviso não disparar antes de o primeiro diário ter a chance de rodar.
        $recorded = BackupStatus::lastSuccessAt();
        $inBucket = $this->newestInBucket($catalog);
        // `max` com `null` devolve o outro valor (e `null` só quando os dois faltam).
        $reference = max($recorded, $inBucket) ?? $this->firstCheck();

        if ($reference->gt(now()->subHours(config()->integer('backup.stale_hours')))) {
            return self::SUCCESS;
        }

        $alerted = BackupStatus::staleAlertedAt();

        if ($alerted !== null && $alerted->gt(now()->subHours(self::REALERT_HOURS))) {
            return self::SUCCESS;
        }

        Notification::send($recipients->admins(), new BackupStale);
        BackupStatus::markStaleAlerted();
        $this->warn('Backup atrasado: os admins foram avisados.');

        return self::SUCCESS;
    }

    /** Bucket ilegível não muda nada: vale só o registro, como antes. */
    private function newestInBucket(BackupCatalog $catalog): ?CarbonImmutable
    {
        try {
            $files = $catalog->all();

            return $files === [] ? null : $files[0]->createdAt;
        } catch (Throwable) {
            return null;
        }
    }

    private function firstCheck(): CarbonImmutable
    {
        $first = BackupStatus::firstCheckAt();

        if ($first === null) {
            BackupStatus::markFirstCheck();

            return now()->toImmutable();
        }

        return $first;
    }
}
