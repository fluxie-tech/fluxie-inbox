<?php

namespace App\Services\Update;

use App\Enums\AuditAction;
use App\Enums\UpdateStatus;
use App\Events\SystemUpdateChanged;
use App\Models\SystemUpdate;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;

/**
 * Conferências, backup novo e troca do compose e da versão no Coolify. Nada muda no Coolify antes de tudo passar; depois da primeira
 * escrita, qualquer falha regrava o compose e a versão guardados (menos o reinício sem resposta clara, que fica com o vigia).
 * Cada passo confere o estado no banco: um job repetido, ou fechado pelo vigia no meio, não refaz nada.
 */
final class ApplyUpdate
{
    private const VERSION_KEY = 'FLUXIE_VERSION';

    private const COMPLETING = 'Só parte do sistema trocou de versão. O vigia pediu o reinício completo.';

    public function __construct(
        private readonly Preflight $preflight,
        private readonly Coolify $coolify,
        private readonly UpdateBackup $backup,
        private readonly CloseUpdate $closer,
        private readonly AppContainers $appContainers,
        private readonly InstalledVersion $installed,
    ) {}

    public function __invoke(SystemUpdate $update): void
    {
        if (! $this->at($update, UpdateStatus::Conferindo)) {
            return;
        }

        $compose = $this->prepare($update);

        if ($compose !== null && $this->at($update, UpdateStatus::Backup)) {
            $this->apply($update, $compose);
        }
    }

    /** Confere e faz o backup; devolve o compose da Release, ou nulo se a conferência falhou ou o vigia fechou no meio. */
    private function prepare(SystemUpdate $update): ?string
    {
        try {
            $compose = $this->checked($update);
            if (! $update->moveTo(UpdateStatus::Backup)) {
                return null;
            }

            $update->update(['backup_file' => ($this->backup)()]);
        } catch (RuntimeException $e) {
            $this->fail($update, $e->getMessage());

            return null;
        }

        return $compose;
    }

    /** Fecha como `falhou` (só vale para o que ainda não mexeu no Coolify, ou para a devolução que não deu). */
    public function fail(SystemUpdate $update, string $message): void
    {
        ($this->closer)($update, UpdateStatus::Falhou, $message, AuditAction::UpdateFailed);
    }

    /** Fecha como `concluida` (quem chama já viu a versão nova rodando). */
    public function succeed(SystemUpdate $update): void
    {
        if (! ($this->closer)($update, UpdateStatus::Concluida, "Sistema atualizado para {$update->to_version}.", AuditAction::UpdateSucceeded)) {
            return;
        }

        $this->closer->dismissNotice($update);
    }

    /** @throws RuntimeException com os erros do pré-voo, em português */
    private function checked(SystemUpdate $update): string
    {
        $target = Version::parse($update->to_version) ?? throw new RuntimeException('A versão de destino não é válida.');
        $compose = $this->preflight->releaseCompose($target);
        $errors = $this->preflight->check($target, $compose);

        return $errors === [] ? $compose : throw new RuntimeException(implode(' ', $errors));
    }

    private function apply(SystemUpdate $update, string $compose): void
    {
        try {
            $envs = $this->coolify->envs();
            $previous = $this->coolify->compose();
        } catch (CoolifyException $e) {
            $this->fail($update, $e->getMessage()); // nada foi gravado ainda

            return;
        }

        // A restauração ou o backup manual pode ter começado depois do pré-voo, durante o backup desta atualização.
        $busy = $this->preflight->busyErrors();
        if ($busy !== []) {
            $this->fail($update, implode(' ', $busy));

            return;
        }

        $current = $envs[self::VERSION_KEY] ?? null;
        $update->update(['previous_compose' => $previous, 'previous_version' => is_string($current) && $current !== '' ? $current : $this->installed->current()]);
        if (! $update->moveTo(UpdateStatus::Aplicando)) {
            return; // o vigia fechou no meio: nada foi gravado
        }

        try {
            $this->coolify->putCompose($compose);
            $this->coolify->setEnv(self::VERSION_KEY, $update->to_version);

            if (! $update->moveTo(UpdateStatus::Reiniciando)) {
                $this->restoreWrites($update); // o vigia devolveu enquanto gravava: desfaz o que o job gravou e não reinicia

                return;
            }

            $this->swap($update, $previous, $compose);
        } catch (Throwable $e) {
            // Qualquer outra falha depois da primeira escrita devolve; o que não é do Coolify é relançado para ser reportado.
            $this->revert($update, $e instanceof CoolifyException ? $e->getMessage() : 'Erro inesperado ao aplicar a atualização.');
            if (! $e instanceof CoolifyException) {
                throw $e;
            }
        }
    }

    /** Conta os segundos na tela de todos e troca só os contêineres do app; se a Release mexe no resto, ou se isso falha, reinicia tudo. */
    private function swap(SystemUpdate $update, string $previous, string $compose): void
    {
        SystemUpdateChanged::dispatch('restarting', UpdateNotice::COUNTDOWN_SECONDS);
        Sleep::for(UpdateNotice::COUNTDOWN_SECONDS)->seconds();

        $apps = $this->preflight->onlyAppChanged($previous, $compose);

        if ($apps === null || ! ($this->appContainers)($update, $apps)) {
            $this->restart($update);
        }
    }

    /**
     * Só a recusa definitiva (4xx) sobe para devolver. Sem conexão, timeout ou 5xx o reinício pode ter acontecido: fica em
     * `reiniciando` e o vigia decide pela versão que sobe (destino = concluída; origem depois de 10 min = devolve).
     *
     * @throws CoolifyException
     */
    private function restart(SystemUpdate $update): void
    {
        try {
            $this->coolify->restart(pull: true);
        } catch (CoolifyException $e) {
            if ($e->status !== 0 && $e->status < 500) {
                throw $e;
            }

            $update->update(['message' => "O Coolify não confirmou o reinício ({$e->getMessage()}). O vigia confere a versão que subir nos próximos minutos."]);
        }
    }

    /** Só parte trocou de versão: pede o reinício completo, uma vez; se nem assim termina, fecha como `falhou` para o dono. */
    public function complete(SystemUpdate $update, int $minutes): void
    {
        if ($update->message !== self::COMPLETING) {
            $update->update(['message' => self::COMPLETING]); // antes do pedido: o reinício pode derrubar este processo

            try {
                $this->coolify->restart(pull: true);
            } catch (CoolifyException $e) {
                report($e);
            }
        } elseif ($minutes > 20) {
            $this->fail($update, 'Só parte do sistema trocou de versão. No Coolify, use Pull Latest Images & Restart no serviço para terminar.');
        }
    }

    /** Regrava o compose e a versão guardados sem mudar o estado (a linha já foi fechada por outro processo). */
    private function restoreWrites(SystemUpdate $update): void
    {
        try {
            $this->writePrevious($update);
        } catch (Throwable $e) {
            report($e);
            // O Coolify pode ficar com os valores novos: a linha deixa de dizer `revertida` e o vigia avisa de novo.
            $this->fail($update->refresh(), 'A atualização foi desfeita pelo vigia, mas não foi possível regravar o compose e a versão anteriores no Coolify. Siga a recuperação do docs/deploy.md.');
            $update->update(['notified_at' => null]);
        }
    }

    /** Devolve: regrava o compose e a versão guardados (nada é apagado no Coolify). */
    public function revert(SystemUpdate $update, string $reason): void
    {
        try {
            $this->writePrevious($update);
        } catch (Throwable $e) {
            $why = $e instanceof CoolifyException ? $e->getMessage() : 'erro inesperado';
            $this->fail($update, "{$reason} Não foi possível devolver o compose e a versão anteriores ({$why}). Siga a recuperação do docs/deploy.md.");

            return;
        }

        ($this->closer)($update, UpdateStatus::Revertida, "A atualização foi desfeita: {$reason}", AuditAction::UpdateReverted);
    }

    /** @throws CoolifyException */
    private function writePrevious(SystemUpdate $update): void
    {
        $this->coolify->putCompose($update->previous_compose ?? throw new CoolifyException('O compose anterior não ficou guardado.'));
        $this->coolify->setEnv(self::VERSION_KEY, $update->previous_version ?? throw new CoolifyException('A versão anterior não ficou guardada.'));
    }

    private function at(SystemUpdate $update, UpdateStatus $status): bool
    {
        return $update->refresh()->status === $status;
    }
}
