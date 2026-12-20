<?php

namespace App\Services\Update;

use App\Enums\UpdateStatus;
use App\Models\SystemUpdate;
use App\Settings\UpdateSettings;
use Illuminate\Support\Str;

use function array_keys;
use function array_map;
use function array_search;
use function substr;

class UpdateOverview
{
    /** Minutos abertos sem fechar: depois disso a tela deixa de prometer e manda para a recuperação. */
    private const STALE_MINUTES = 30;

    public function __construct(private readonly InstalledVersion $installed, private readonly UpdateGate $gate) {}

    /**
     * Tudo o que a tela do sistema mostra sobre a atualização.
     *
     * @return array<string, mixed>
     */
    public function forView(string $timezone): array
    {
        $current = $this->installed->current();
        $open = OpenUpdate::current();
        $last = $open ?? SystemUpdate::query()->latest('id')->first();
        $lastCheck = UpdateSettings::lastCheck();
        $saved = UpdateSettings::tokenSavedAt();
        $steps = [UpdateStatus::Conferindo, UpdateStatus::Backup, UpdateStatus::Aplicando, UpdateStatus::Reiniciando];
        // Sem atualização, ou fechada: nenhum passo em andamento (a tela não mostra os passos, só o resultado escrito).
        $at = $last === null ? false : array_search($last->status, $steps, true);

        return [
            'installed' => $this->installed->release() === null ? null : $current,
            'sha' => substr(Str::chopStart($current, 'sha-'), 0, 7),
            'hasService' => $this->gate->hasService(),
            'canUpdate' => $this->gate->canUpdate(),
            'target' => $this->gate->target(),
            'latest' => UpdateSettings::latest(),
            'checkEnabled' => UpdateSettings::checkEnabled(),
            'lastCheck' => $lastCheck === null ? null : ['at' => $lastCheck['at']->timezone($timezone)->format('d/m/Y H:i'), 'ok' => $lastCheck['ok'], 'error' => $lastCheck['error']],
            'tokenSaved' => UpdateSettings::token() !== null,
            'tokenSavedAt' => $saved?->timezone($timezone)->format('d/m'),
            'confirmWord' => UpdateGate::CONFIRM_WORD,
            'last' => $last,
            'open' => $open !== null,
            'stale' => $open !== null && $open->started_at !== null && $open->started_at->lt(now()->subMinutes(self::STALE_MINUTES)),
            'steps' => array_map(fn (UpdateStatus $step, int $position): array => [
                'label' => $step->label(),
                'state' => match (true) {
                    $at === false, $position > $at => 'pending',
                    $position === $at => 'running',
                    default => 'done',
                },
            ], $steps, array_keys($steps)),
        ];
    }
}
