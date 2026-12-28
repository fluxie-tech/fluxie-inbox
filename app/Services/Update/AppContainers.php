<?php

declare(strict_types=1);

namespace App\Services\Update;

use App\Models\SystemUpdate;
use App\Settings\UpdateSettings;
use Illuminate\Support\Sleep;

/** Troca de versão só os contêineres que rodam a imagem do app, um de cada vez. */
final class AppContainers
{
    /** Espera pelo app novo (baixar a imagem, migrar e subir): 100 consultas a cada 3 s. Cabe no prazo do job; depois disso o vigia decide. */
    private const APP_CHECKS = 100;

    private const CHECK_SECONDS = 3;

    public function __construct(private readonly Coolify $coolify) {}

    /**
     * Troca só os contêineres do app: banco, Redis, RustFS e WhatsApp seguem no ar. O app vai primeiro (é ele que migra) e o worker por
     * último, porque este job roda dentro dele. Falso = não deu; o reinício completo que vem a seguir conserta uma troca pela metade.
     *
     * @param  list<string>  $apps
     */
    public function __invoke(SystemUpdate $update, array $apps): bool
    {
        try {
            $components = $this->coolify->components();

            if (! in_array('app', $apps, true) || array_diff($apps, array_keys($components)) !== []) {
                return false;
            }

            $this->coolify->deploy($components['app']);

            if (! $this->appIsUp($update)) {
                $update->update(['message' => 'O app novo está demorando a subir. O vigia confere nos próximos minutos.']);

                return true;
            }

            foreach ([...array_diff($apps, ['app', 'worker']), ...array_intersect($apps, ['worker'])] as $name) {
                Sleep::for(self::CHECK_SECONDS)->seconds(); // cada troca regrava os mesmos arquivos no servidor: uma de cada vez
                $this->coolify->deploy($components[$name]);
            }
        } catch (CoolifyException) {
            return false;
        }

        return true;
    }

    private function appIsUp(SystemUpdate $update): bool
    {
        for ($i = 0; $i < self::APP_CHECKS; $i++) {
            if ($this->runs('app', $update->to_version)) {
                return true;
            }

            Sleep::for(self::CHECK_SECONDS)->seconds();
        }

        return false;
    }

    /** O contêiner (`app` ou `worker`) subiu nesta versão? */
    public function runs(string $role, string $version): bool
    {
        $running = UpdateSettings::runningVersion($role);

        return $running !== null && Version::same($running, $version);
    }

    /** Depois de devolver: se o app novo chegou a ser trocado e não subiu, recria o anterior. Se nada mudou, o Coolify não mexe nele. */
    public function bringBack(): void
    {
        try {
            $app = $this->coolify->components()['app'] ?? null;

            if ($app !== null) {
                $this->coolify->deploy($app);
            }
        } catch (CoolifyException $e) {
            report($e);
        }
    }
}
