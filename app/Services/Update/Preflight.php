<?php

namespace App\Services\Update;

use App\Services\Backup\ManualBackupState;
use App\Services\Backup\Restore\RestoreProgress;
use App\Settings\UpdateSettings;
use RuntimeException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * As conferências antes de atualizar. Cada método devolve erros em português (lista vazia = ok) e nunca lança por falha do Coolify,
 * do GHCR ou do GitHub. Nada que muda o comportamento do Service é gravado aqui: só a variável `FLUXIE_VERSION` com a versão que já roda.
 */
final class Preflight
{
    private const VERSION_KEY = 'FLUXIE_VERSION';

    public function __construct(
        private readonly Coolify $coolify,
        private readonly InstalledVersion $installed,
        private readonly RestoreProgress $restore,
        private readonly ManualBackupState $backup,
        private readonly ReleaseRegistry $registry,
    ) {}

    /**
     * Conexão com o Coolify: compose legível (`read` e `read:sensitive`), variáveis legíveis, `deploy` e gravação de `FLUXIE_VERSION`
     * (`write`). Para no primeiro erro, porque o seguinte depende dele. A prova de `deploy` vem antes da escrita: sem a permissão, nada é gravado.
     *
     * @return list<string>
     */
    public function connection(): array
    {
        try {
            $this->readCompose();
            $envs = $this->coolify->envs();

            if (! $this->coolify->canDeploy()) {
                return ['O token não tem a permissão deploy no Coolify.'];
            }

            $this->coolify->setEnv(self::VERSION_KEY, $this->pinnedVersion($envs));
        } catch (CoolifyException $e) {
            return [$e->getMessage()];
        }

        return [];
    }

    /**
     * @param  string  $releaseCompose  o `docker-compose.yml` da Release de destino (ver {@see self::releaseCompose()})
     * @return list<string>
     */
    public function check(Version $target, string $releaseCompose): array
    {
        $errors = $this->connection();

        return $errors !== [] ? $errors : array_values(array_filter([
            $this->registry->imageError($target),
            ...$this->composeErrors($target, $releaseCompose),
            ...$this->busyErrors(),
        ]));
    }

    /**
     * Baixa o compose da Release de destino, pelo asset que a última consulta guardou (só vale se for a do destino).
     *
     * @throws RuntimeException com a mensagem em português
     */
    public function releaseCompose(Version $target): string
    {
        $latest = UpdateSettings::latest();
        $latestVersion = $latest === null ? null : Version::parse($latest['tag']);

        if ($latest === null || (string) $latestVersion !== (string) $target) {
            throw new RuntimeException('Consulte as versões de novo antes de atualizar.');
        }

        $body = $this->registry->download($latest['compose_url']);

        return $body !== null ? $body : throw new RuntimeException('Não foi possível baixar o docker-compose.yml da Release '.$target.'.');
    }

    /**
     * O compose do Coolify difere do da Release da versão que roda: as edições serão substituídas. Compara o conteúdo, não o texto,
     * porque o Coolify regrava o compose (âncoras expandidas, aspas trocadas, sem comentários). Sem o asset para comparar, falso;
     * compose do Coolify que não se lê, verdadeiro (não dá para garantir que não foi editado).
     */
    public function composeEdited(): bool
    {
        $release = $this->installed->release();

        if ($release === null) {
            return false;
        }

        $repo = config()->string('fluxie.releases_repo');
        $original = $this->registry->download("https://github.com/{$repo}/releases/download/v{$release}/docker-compose.yml");

        try {
            $original = $original === null ? null : $this->composeContent($original);
        } catch (ParseException) {
            return false;
        }

        try {
            return $original !== null && $original !== $this->composeContent($this->coolify->compose());
        } catch (CoolifyException) {
            return false;
        } catch (ParseException) {
            return true;
        }
    }

    /**
     * Os serviços que rodam a imagem do app, se a Release só mexe neles; nulo se muda o resto (banco, WAHA, RustFS, volumes) ou se não
     * dá para garantir: aí o reinício é completo.
     *
     * @return list<string>|null
     */
    public function onlyAppChanged(string $current, string $release): ?array
    {
        try {
            [$apps, $rest] = $this->splitApp($this->composeContent($current));
            [$newApps, $newRest] = $this->splitApp($this->composeContent($release));
        } catch (ParseException) {
            return null;
        }

        return $apps !== [] && $apps === $newApps && $rest === $newRest ? $apps : null;
    }

    /** @return array{list<string>, mixed} os serviços da imagem do app e o compose sem eles */
    private function splitApp(mixed $compose): array
    {
        $services = is_array($compose) && is_array($compose['services'] ?? null) ? $compose['services'] : [];
        $isApp = fn (mixed $service): bool => is_array($service) && is_string($service['image'] ?? null) && str_starts_with($service['image'], config()->string('fluxie.image').':');
        $apps = array_map(strval(...), array_keys(array_filter($services, $isApp)));

        if (is_array($compose)) {
            $compose['services'] = array_diff_key($services, array_flip($apps));
        }

        return [$apps, $compose];
    }

    /**
     * As chaves de topo que valem (sem as `x-`, que só servem às âncoras), com os escalares como texto: `'8080'` e `8080` são iguais.
     *
     * @throws ParseException
     */
    private function composeContent(string $yaml): mixed
    {
        $parsed = Yaml::parse($yaml);

        return is_array($parsed) ? $this->normalized(array_filter($parsed, fn (int|string $key): bool => ! str_starts_with((string) $key, 'x-'), ARRAY_FILTER_USE_KEY)) : $this->normalized($parsed);
    }

    private function normalized(mixed $value): mixed
    {
        if (is_array($value)) {
            ksort($value);

            return array_map($this->normalized(...), $value);
        }

        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            default => '',
        };
    }

    /** @throws CoolifyException */
    private function readCompose(): void
    {
        try {
            $this->coolify->compose();
        } catch (CoolifyException $e) {
            // 200 sem o campo: o token lê o Service mas não o compose.
            throw $e->status === 200 ? new CoolifyException('O token não tem a permissão read:sensitive no Coolify (o compose não veio).', $e->status) : $e;
        }
    }

    /**
     * O valor que fica gravado: o que já prende a versão, ou (ausente ou vazio, o normal) a versão que roda.
     *
     * @param  array<string, ?string>  $envs
     */
    private function pinnedVersion(array $envs): string
    {
        $value = $envs[self::VERSION_KEY] ?? null;

        return is_string($value) && $value !== '' ? $value : $this->installed->current();
    }

    /** @return list<string> */
    private function composeErrors(Version $target, string $compose): array
    {
        try {
            $parsed = Yaml::parse($compose);
        } catch (ParseException) {
            return ['O docker-compose.yml da Release não é um YAML válido.'];
        }

        $app = data_get($parsed, 'services.app');

        if (! is_array($app)) {
            return ['O docker-compose.yml da Release não tem o serviço app.'];
        }

        $expected = config()->string('fluxie.image').':${'.self::VERSION_KEY.':-'.$target.'}';

        return ($app['image'] ?? null) === $expected ? [] : ["A imagem do serviço app no docker-compose.yml da Release não é {$expected}."];
    }

    /**
     * Restauração ou backup manual em curso (a atualização reconfere antes de gravar no Coolify).
     *
     * @return list<string>
     */
    public function busyErrors(): array
    {
        return array_values(array_filter([
            $this->restore->isRunning() ? 'Há uma restauração de backup em andamento.' : null,
            $this->backup->isRunning() ? 'Há um backup em andamento.' : null,
        ]));
    }
}
