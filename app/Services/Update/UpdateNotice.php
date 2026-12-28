<?php

namespace App\Services\Update;

use App\Enums\UpdateStatus;

/** O que a faixa mostra a quem abre ou recarrega uma tela no meio da atualização; depois disso ela segue o evento `system.update`. */
final class UpdateNotice
{
    /** Tempo para terminar o que se está fazendo, entre a faixa com a contagem e a troca do app. */
    public const COUNTDOWN_SECONDS = 30;

    public function __construct(private readonly InstalledVersion $installed) {}

    /** @return array{state: string, seconds: int} */
    public function current(): array
    {
        $update = OpenUpdate::current();

        // Já na versão nova a atualização segue aberta até o vigia concluir, mas para quem usa ela acabou.
        if ($update === null || Version::same($this->installed->current(), $update->to_version)) {
            return ['state' => 'idle', 'seconds' => 0];
        }

        if ($update->status !== UpdateStatus::Reiniciando) {
            return ['state' => 'running', 'seconds' => 0];
        }

        $elapsed = (int) $update->step_at?->diffInSeconds(now(), true);

        return ['state' => 'restarting', 'seconds' => max(0, self::COUNTDOWN_SECONDS - $elapsed)];
    }
}
