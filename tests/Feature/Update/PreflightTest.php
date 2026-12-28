<?php

namespace Tests\Feature\Update;

use App\Services\Backup\ManualBackupState;
use App\Services\Backup\Restore\RestoreProgress;
use App\Services\Update\Preflight;
use App\Services\Update\Version;
use App\Settings\UpdateSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PreflightTest extends TestCase
{
    use FakesUpdateWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareUpdateSettings();
    }

    private function target(): Version
    {
        return Version::parse('0.2.0') ?? throw new RuntimeException('versão');
    }

    /** @return list<string> */
    private function check(?string $compose = null): array
    {
        $this->fakeWorld();

        return app(Preflight::class)->check($this->target(), $compose ?? $this->releaseCompose());
    }

    /** @return list<string> */
    private function connection(): array
    {
        $this->fakeWorld();

        return app(Preflight::class)->connection();
    }

    private function envWrites(): array
    {
        return array_values(array_filter($this->writes(), fn (Request $r): bool => str_ends_with($r->url(), '/envs')));
    }

    public function test_variavel_ausente_e_criada_com_a_versao_rodando(): void
    {
        $this->assertSame([], $this->connection());

        $writes = $this->envWrites();
        $this->assertSame(['PATCH', 'POST'], array_map(fn (Request $r): string => $r->method(), $writes));
        $this->assertSame(['key' => 'FLUXIE_VERSION', 'value' => '0.1.0', 'is_preview' => false], $writes[1]->data());
    }

    public function test_variavel_presente_e_vazia_recebe_a_versao_rodando(): void
    {
        $this->envs['FLUXIE_VERSION'] = '';

        $this->assertSame([], $this->connection());

        $writes = $this->envWrites();
        $this->assertCount(1, $writes);
        $this->assertSame('PATCH', $writes[0]->method());
        $this->assertSame('0.1.0', $writes[0]->data()['value']);
    }

    public function test_variavel_com_valor_e_regravada_igual(): void
    {
        $this->envs['FLUXIE_VERSION'] = '0.1.5';

        $this->assertSame([], $this->connection());

        $this->assertSame('0.1.5', $this->envWrites()[0]->data()['value']);
    }

    public function test_sem_read_sensitive_para_antes_de_qualquer_escrita(): void
    {
        $this->world['service_get'] = [200, ['uuid' => 'svc123', 'name' => 'fluxie-inbox']];

        $errors = $this->connection();

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('read:sensitive', $errors[0]);
        $this->assertNoCoolifyWrites();
        Http::assertNotSent(fn (Request $r): bool => str_ends_with($r->url(), '/envs'));
    }

    public function test_service_inexistente_para_na_leitura(): void
    {
        $this->world['service_get'] = [404, ['message' => 'Service not found.']];

        $this->assertStringContainsString('não encontrado', $this->connection()[0]);
        $this->assertNoCoolifyWrites();
    }

    public function test_sem_deploy_para_sem_nenhuma_escrita(): void
    {
        $this->world['probe'] = [403, ['message' => 'Missing required permissions: deploy']];

        $errors = $this->check();

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('deploy', $errors[0]);
        $this->assertNoCoolifyWrites();
        Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), 'ghcr.io'));
    }

    public function test_sem_write_a_gravacao_de_prova_falha(): void
    {
        $this->world['envs_patch'] = [403, ['message' => 'Missing required permissions: write']];

        $errors = $this->connection();

        $this->assertStringContainsString('write', $errors[0]);
        $this->assertSame(['PATCH'], array_map(fn (Request $r): string => $r->method(), $this->writes())); // só a tentativa recusada
        $this->assertSame([], array_filter($this->writes(), fn (Request $r): bool => ! str_ends_with($r->url(), '/envs')));
    }

    public function test_ghcr_e_consultado_com_token_anonimo_e_accept_de_manifesto(): void
    {
        $this->assertSame([], $this->check());

        Http::assertSent(fn (Request $r): bool => urldecode($r->url()) === 'https://ghcr.io/token?scope=repository:fluxie-tech/fluxie-inbox:pull');
        Http::assertSent(fn (Request $r): bool => $r->method() === 'GET'
            && $r->url() === 'https://ghcr.io/v2/fluxie-tech/fluxie-inbox/manifests/0.2.0'
            && $r->hasHeader('Authorization', 'Bearer anon')
            && $r->header('Accept') === [self::ACCEPT]);
    }

    public function test_mensagem_inteira_da_imagem_inexistente_e_do_ghcr_com_erro(): void
    {
        $this->world['manifest'] = [404, $this->fixture('ghcr-manifest-9.9.9-naoexiste.json')];
        $this->assertSame(['A imagem 0.2.0 não está publicada no GHCR.'], $this->check());

        $this->world['manifest'] = [500, 'erro'];
        $this->assertSame(['Não foi possível consultar o GHCR agora (HTTP 500).'], $this->check());
    }

    public function test_token_do_ghcr_que_nao_serve_para_antes_do_manifesto(): void
    {
        $this->world['ghcr_token'] = [200, []];

        $this->assertSame(['Não foi possível consultar o GHCR agora.'], $this->check());
        Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), 'ghcr.io/v2/'));
    }

    public function test_ghcr_sem_conexao_vira_mensagem_e_nao_excecao(): void
    {
        $this->world['manifest'] = fn () => throw new ConnectionException('cURL error 28: Operation timed out');

        $this->assertSame(['Sem conexão com o GHCR.'], $this->check());
    }

    /** @return array<string, array{string, string}> */
    public static function composesInvalidos(): array
    {
        return [
            'yaml quebrado' => ["services:\n  app: [\n", 'YAML'],
            'sem o serviço app' => ["services:\n  web:\n    image: ghcr.io/fluxie-tech/fluxie-inbox:\${FLUXIE_VERSION:-0.2.0}\n", 'não tem o serviço app'],
            'versão padrão errada' => ["services:\n  app:\n    image: ghcr.io/fluxie-tech/fluxie-inbox:\${FLUXIE_VERSION:-0.1.0}\n", 'imagem'],
            'imagem sem a variável' => ["services:\n  app:\n    image: ghcr.io/fluxie-tech/fluxie-inbox:0.2.0\n", 'imagem'],
        ];
    }

    #[DataProvider('composesInvalidos')]
    public function test_compose_da_release_invalido(string $compose, string $mention): void
    {
        $errors = $this->check($compose);

        $this->assertCount(1, $errors);
        $this->assertStringContainsString($mention, $errors[0]);
    }

    public function test_backup_manual_em_andamento_bloqueia(): void
    {
        app(ManualBackupState::class)->markStarted();

        $this->assertStringContainsString('backup', $this->check()[0]);
    }

    public function test_baixa_o_compose_da_release_pelo_asset_do_latest(): void
    {
        $this->fakeWorld();

        $this->assertSame($this->releaseCompose(), app(Preflight::class)->releaseCompose($this->target()));
        Http::assertSent(fn (Request $r): bool => $r->url() === self::RELEASE_URL && $r->hasHeader('User-Agent', 'Fluxie-Inbox'));
    }

    public function test_latest_de_outra_versao_pede_nova_consulta(): void
    {
        $this->fakeWorld();
        UpdateSettings::setLatest(['tag' => 'v0.3.0', 'published_at' => '', 'notes_url' => '', 'compose_url' => 'https://x/y.yml']);

        try {
            app(Preflight::class)->releaseCompose($this->target());
            $this->fail('Esperava RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertSame('Consulte as versões de novo antes de atualizar.', $e->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_so_o_que_esta_em_andamento_aparece_nos_erros_de_ocupado(): void
    {
        $preflight = app(Preflight::class);
        $this->assertSame([], $preflight->busyErrors());

        app(ManualBackupState::class)->markStarted();
        $this->assertSame(['Há um backup em andamento.'], $preflight->busyErrors());

        app(RestoreProgress::class)->begin('Restaurando', ['inspect']);
        $this->assertSame(['Há uma restauração de backup em andamento.', 'Há um backup em andamento.'], $preflight->busyErrors());
    }

    /** @return array<string, array{mixed}> */
    public static function downloadsQueFalham(): array
    {
        return [
            'HTTP 404' => [[404, 'Not Found']],
            'sem conexão' => [fn () => throw new ConnectionException('cURL error 28: Operation timed out')],
        ];
    }

    #[DataProvider('downloadsQueFalham')]
    public function test_download_do_compose_falhando_diz_a_versao_na_frase_inteira(mixed $stub): void
    {
        $this->world['release_compose'] = $stub;
        $this->fakeWorld();

        $this->expectExceptionMessage('Não foi possível baixar o docker-compose.yml da Release 0.2.0.');

        app(Preflight::class)->releaseCompose($this->target());
    }

    public function test_compose_editado_quando_difere_do_asset_da_versao_atual(): void
    {
        $this->world['installed_compose'] = [200, $this->fixture('release-0.1.0-docker-compose.yml')];
        $this->fakeWorld();

        $this->assertTrue(app(Preflight::class)->composeEdited());
        Http::assertSent(fn (Request $r): bool => $r->url() === 'https://github.com/fluxie-tech/fluxie-inbox/releases/download/v0.1.0/docker-compose.yml');
    }

    /** Caso real: o Coolify regrava o compose (âncoras expandidas, aspas trocadas, sem os comentários do topo). */
    private function coolifyCompose(string $raw, ?string $release = null): bool
    {
        $this->world['installed_compose'] = [200, $release ?? (string) file_get_contents(base_path('tests/Fixtures/coolify/compose-release-asset.yml'))];
        $this->world['service_get'] = [200, ['docker_compose_raw' => $raw]];
        $this->fakeWorld();

        return app(Preflight::class)->composeEdited();
    }

    private function reserialized(): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/coolify/compose-coolify-reserializado.yml'));
    }

    public function test_compose_regravado_pelo_coolify_nao_e_editado(): void
    {
        $this->assertFalse($this->coolifyCompose($this->reserialized()));
    }

    /** O que decide a troca parcial: o arquivo que o Coolify guarda (regravado por ele) contra o da Release seguinte. */
    public function test_compose_regravado_pelo_coolify_contra_a_release_seguinte_so_muda_o_app(): void
    {
        $next = str_replace('0.0.0-teste.1', '0.0.0-teste.2', (string) file_get_contents(base_path('tests/Fixtures/coolify/compose-release-asset.yml')));

        $this->assertSame(['app', 'reverb', 'scheduler', 'worker'], app(Preflight::class)->onlyAppChanged($this->reserialized(), $next));
    }

    public function test_mesmos_valores_em_outra_forma_nao_contam_como_edicao(): void
    {
        $release = "x-comum: &comum\n  A: 1\nservices:\n  app:\n    image: x\n    environment:\n      ATIVO: 'true'\n      INATIVO: 'false'\n      PORTA: '8080'\n      VAZIO: ''\n    ports:\n      - '8080'\n      - 'b'\n    deploy:\n      replicas: '2'\n      limits: {cpu: '1'}\n";
        $coolify = "services:\n  app:\n    deploy:\n      limits: {cpu: 1}\n      replicas: 2\n    ports:\n      - 8080\n      - b\n    environment:\n      VAZIO:\n      PORTA: 8080\n      INATIVO: false\n      ATIVO: true\n    image: x\n";

        $this->assertFalse($this->coolifyCompose($coolify, $release));
    }

    public function test_variavel_a_mais_no_app_e_edicao(): void
    {
        $edited = preg_replace('/(services:\n  app:\n(?:.*\n)*?    environment:\n)/', "$1      EXTRA_VAR: '1'\n", $this->reserialized(), 1, $count);

        $this->assertSame(1, $count);
        $this->assertTrue($this->coolifyCompose((string) $edited));
        $this->assertTrue($this->coolifyCompose(str_replace("APP_DEBUG: 'false'", "APP_DEBUG: 'true'", $this->reserialized())), 'valor trocado');
    }

    public function test_compose_do_coolify_invalido_conta_como_editado(): void
    {
        $this->assertTrue($this->coolifyCompose("services:\n  app: [\n"));
    }

    public function test_compose_editado_e_falso_quando_nao_da_para_baixar(): void
    {
        $this->world['installed_compose'] = [404, 'Not Found'];
        $this->fakeWorld();

        $this->assertFalse(app(Preflight::class)->composeEdited());
    }

    public function test_compose_da_versao_instalada_que_nao_e_yaml_nao_conta_como_editado(): void
    {
        $this->world['installed_compose'] = [200, "services:\n  app: [\n"];
        $this->fakeWorld();

        $this->assertFalse(app(Preflight::class)->composeEdited());
    }

    public function test_compose_editado_e_falso_quando_o_coolify_nao_entrega_o_compose(): void
    {
        $this->world['service_get'] = [500, ['message' => 'Internal Server Error']];
        $this->fakeWorld();

        $this->assertFalse(app(Preflight::class)->composeEdited());
        Http::assertSent(fn (Request $r): bool => $r->url() === self::PANEL.'/svc123');
    }

    public function test_compose_editado_e_falso_em_versao_de_desenvolvimento_sem_chamar_a_rede(): void
    {
        config(['fluxie.version' => 'sha-abc1234']);
        Http::fake();
        $this->assertFalse(app(Preflight::class)->composeEdited());
        Http::assertNothingSent();
    }
}
