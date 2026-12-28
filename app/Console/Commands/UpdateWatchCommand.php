<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\UpdateStatus;
use App\Models\SystemUpdate;
use App\Models\User;
use App\Notifications\UpdateFinished;
use App\Services\Alerts\AlertRecipients;
use App\Services\Update\AppContainers;
use App\Services\Update\ApplyUpdate;
use App\Services\Update\InstalledVersion;
use App\Services\Update\OpenUpdate;
use App\Services\Update\Version;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Notification;
use LogicException;
use Throwable;

/**
 * Vigia da atualização (a cada minuto, no scheduler que sobe junto com a versão nova): fecha, devolve ou dá por falha a que
 * ficou aberta, e avisa os admins uma vez de todo estado final. No Coolify só recria o app anterior, depois de devolver.
 */
class UpdateWatchCommand extends Command
{
    protected $signature = 'app:update-watch';

    protected $description = 'Fecha, devolve ou avisa sobre a atualização do sistema em andamento';

    public function __construct(private readonly AppContainers $containers)
    {
        parent::__construct();
    }

    public function handle(ApplyUpdate $apply, InstalledVersion $installed, Migrator $migrator, AlertRecipients $recipients): int
    {
        $update = OpenUpdate::current();

        if ($update !== null) {
            $this->watch($update, $apply, $installed->current(), $this->hasPendingMigrations($migrator));
        }

        $this->notifyFinished($recipients);

        return self::SUCCESS;
    }

    private function watch(SystemUpdate $update, ApplyUpdate $apply, string $running, bool $pending): void
    {
        $minutes = $update->step_at === null ? PHP_INT_MAX : (int) $update->step_at->diffInMinutes(now(), true);

        match ($update->status) {
            UpdateStatus::Conferindo, UpdateStatus::Backup => $this->failWhenStalled($update, $apply, $minutes),
            UpdateStatus::Aplicando => $this->revertWhenStalled($update, $apply, $minutes),
            UpdateStatus::Reiniciando => $this->watchRestart($update, $apply, $running, $pending, $minutes),
            // `open()` só devolve estados abertos; um estado novo sem braço aqui falha alto em vez de cair no reinício.
            default => throw new LogicException('Estado fechado não é vigiado.'),
        };
    }

    private function failWhenStalled(SystemUpdate $update, ApplyUpdate $apply, int $minutes): void
    {
        if ($minutes > 20) {
            $apply->fail($update, 'A atualização parou no meio e foi encerrada. Nada mudou no Coolify.');
        }
    }

    private function revertWhenStalled(SystemUpdate $update, ApplyUpdate $apply, int $minutes): void
    {
        if ($minutes > 5) {
            $apply->revert($update, 'A gravação no Coolify não terminou a tempo.');
        }
    }

    private function watchRestart(SystemUpdate $update, ApplyUpdate $apply, string $running, bool $pending, int $minutes): void
    {
        $onTarget = Version::same($running, $update->to_version) && ! $pending; // o `migrate` roda só no container `app`

        if ($onTarget && $this->containers->runs('worker', $update->to_version)) {
            $apply->succeed($update);
        } elseif ($minutes > 10 && ($onTarget || $this->containers->runs('app', $update->to_version))) {
            $apply->fail($update, 'Só parte do sistema trocou de versão. No Coolify, use Pull Latest Images & Restart no serviço para terminar.');
        } elseif ($minutes > 10 && Version::same($running, $update->from_version)) {
            $this->giveBack($update, $apply);
        } elseif ($minutes > 60) {
            // Versão desconhecida, ou destino com migração pendente: o vigia não mexe no Coolify; destrava para o dono recuperar.
            $apply->fail($update, 'A atualização não foi confirmada em 60 minutos. O vigia não alterou o Coolify; siga a recuperação do docs/deploy.md.');
        }
    }

    private function giveBack(SystemUpdate $update, ApplyUpdate $apply): void
    {
        $apply->revert($update, 'O sistema não subiu na versão nova.');

        if ($update->refresh()->status === UpdateStatus::Revertida) { // devolução que não gravou subiria de novo a versão que falhou
            $this->containers->bringBack();
        }
    }

    private function hasPendingMigrations(Migrator $migrator): bool
    {
        $files = array_keys($migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]));

        return array_diff($files, $migrator->getRepository()->getRan()) !== [];
    }

    private function notifyFinished(AlertRecipients $recipients): void
    {
        $finished = SystemUpdate::query()->whereNull('notified_at')->whereNotIn('status', UpdateStatus::openCases())->get();

        foreach ($finished as $update) {
            try {
                // O banco grava antes do broadcast: se ele falhar, quem já tem a linha no sino não recebe outra na próxima rodada.
                // A chave inclui o estado: `revertida` que vira `falhou` (devolução do job que não deu) avisa de novo.
                $admins = $recipients->admins()->reject(fn (User $admin): bool => $admin->notifications()->where('type', UpdateFinished::class)
                    ->whereRaw("(data::jsonb ->> 'update_id') = ? and (data::jsonb ->> 'state') = ?", [(string) $update->id, $update->status->value])->exists());
                Notification::send($admins, new UpdateFinished($update->status->value, $update->to_version, $update->id));
            } catch (Throwable $e) {
                report($e); // sem marcar: o próximo minuto tenta de novo

                continue;
            }

            $update->update(['notified_at' => now()]);
        }
    }
}
