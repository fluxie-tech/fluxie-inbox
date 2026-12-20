<?php

namespace Tests\Feature\Google;

use App\Enums\GoogleConnectionStatus;
use App\Jobs\PullFromGoogleJob;
use App\Models\Contact;
use App\Models\GoogleConnection;
use App\Settings\GoogleSettings;
use Carbon\Carbon;
use Database\Factories\GoogleConnectionFactory;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Tests\TestCase;

use function array_keys;
use function parse_url;
use function str_contains;
use function substr_count;

class PullFromGoogleJobTest extends TestCase
{
    use RefreshDatabase;

    private const BATCH = 'https://people.googleapis.com/v1/people:batchGet*';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        GoogleSettings::setAutoCreate(true);
        GoogleConnectionFactory::new()->create();
    }

    /** @param array<string, mixed> $attributes */
    private function linked(string $name, array $attributes = []): Contact
    {
        return Contact::factory()->create($attributes + ['google_resource_name' => $name, 'name' => 'Local '.$name]);
    }

    /** @return array<string, mixed> */
    private function ok(string $name, string $display): array
    {
        return ['status' => [], 'requestedResourceName' => $name, 'person' => [
            'resourceName' => $name, 'etag' => 'e',
            'metadata' => ['sources' => [['type' => 'CONTACT', 'id' => 'c', 'etag' => 'e']]],
            'names' => [['displayName' => $display, 'metadata' => ['source' => ['type' => 'CONTACT']]]],
            'emailAddresses' => [['value' => 'g@g.com', 'metadata' => ['source' => ['type' => 'CONTACT']]]],
        ]];
    }

    private function runJob(): void
    {
        app()->call([new PullFromGoogleJob, 'handle']);
    }

    public function test_le_so_os_nao_criados_pelo_app_e_aplica_cada_um_no_seu_modo(): void
    {
        $auto = $this->linked('people/c1');
        $auto->forceFill(['google_auto_at' => now(), 'google_payload_hash' => 'h'])->save();
        $plain = $this->linked('people/c2');
        $edited = $this->linked('people/c3', ['edited_at' => now(), 'email' => null]);
        Http::fake([self::BATCH => Http::response(['responses' => [$this->ok('people/c2', 'Nome G2'), $this->ok('people/c3', 'Nome G3')]])]);

        $this->runJob();

        Http::assertSentCount(1);
        Http::assertSent(function (Request $r): bool {
            $q = (string) parse_url($r->url(), PHP_URL_QUERY);

            return str_contains($q, 'people%2Fc2') && str_contains($q, 'people%2Fc3') && ! str_contains($q, 'people%2Fc1');
        });
        $this->assertNotNull($auto->fresh()?->google_pulled_at);
        $this->assertSame('Local people/c1', $auto->fresh()?->name);
        $this->assertSame(['Nome G2', 'google'], [$plain->fresh()?->name, $plain->fresh()?->name_source]);
        $this->assertSame(['Local people/c3', 'g@g.com'], [$edited->fresh()?->name, $edited->fresh()?->email]);
        $this->assertNotNull($edited->fresh()?->google_pulled_at);
    }

    public function test_404_e_erro_permanente_marcam_e_erro_passageiro_nao(): void
    {
        $gone = $this->linked('people/c1');
        $bad = $this->linked('people/c2');
        $permanent = $this->linked('people/c3');
        Http::fake([self::BATCH => Http::response(['responses' => [
            ['status' => ['code' => 5], 'requestedResourceName' => 'people/c1'],
            ['status' => ['code' => 13], 'requestedResourceName' => 'people/c2'],
            ['status' => ['code' => 7], 'requestedResourceName' => 'people/c3'],
        ]])]);

        $this->runJob();

        $this->assertNotNull($gone->fresh()?->google_pulled_at);
        $this->assertNull($bad->fresh()?->google_pulled_at);
        $this->assertNotNull($permanent->fresh()?->google_pulled_at);
    }

    public function test_nome_de_recurso_invalido_e_marcado_e_nao_trava_o_lote(): void
    {
        $invalid = $this->linked('contacts/xyz?');
        $valid = $this->linked('people/c2');
        Http::fake([self::BATCH => Http::response(['responses' => [$this->ok('people/c2', 'Nome G2')]])]);

        $this->runJob();

        Http::assertSent(fn (Request $r): bool => ! str_contains($r->url(), 'xyz') && str_contains($r->url(), 'people%2Fc2'));
        $this->assertNotNull($invalid->fresh()?->google_pulled_at);
        $this->assertSame('Nome G2', $valid->fresh()?->name);
        $this->assertNotNull($valid->fresh()?->google_pulled_at);
    }

    public function test_falha_de_rede_ou_429_nao_marca_ninguem(): void
    {
        $contact = $this->linked('people/c1');
        Http::fake([self::BATCH => fn () => throw new ConnectionException('fora')]);
        $this->runJob();
        $this->assertNull($contact->fresh()?->google_pulled_at);

        Http::fake([self::BATCH => Http::response([], 429)]);
        $this->runJob();
        $this->assertNull($contact->fresh()?->google_pulled_at);
    }

    public function test_renova_o_token_uma_vez_no_401(): void
    {
        $contact = $this->linked('people/c1');
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'novo', 'expires_in' => 3600]),
            self::BATCH => Http::sequence()->push([], 401)->push(['responses' => [$this->ok('people/c1', 'G')]]),
        ]);

        $this->runJob();

        $this->assertNotNull($contact->fresh()?->google_pulled_at);
    }

    public function test_pega_no_maximo_200_por_rodada(): void
    {
        Contact::factory()->count(250)->create()->each(fn (Contact $c) => $c->forceFill(['google_resource_name' => 'people/c'.$c->id])->save());
        Http::fake([self::BATCH => Http::response(['responses' => []])]);

        $this->runJob();

        Http::assertSent(fn (Request $r): bool => substr_count((string) parse_url($r->url(), PHP_URL_QUERY), 'resourceNames=') === 200);
    }

    public function test_sem_conta_conectada_nao_chama_a_rede(): void
    {
        GoogleConnection::query()->delete();
        $this->linked('people/c1');
        Http::fake();

        $this->runJob();

        Http::assertNothingSent();
    }

    public function test_chave_desligada_nao_chama_a_rede_nem_marca(): void
    {
        GoogleSettings::setAutoCreate(false);
        $contact = $this->linked('people/c1');
        Http::fake();

        $this->runJob();

        Http::assertNothingSent();
        $this->assertNull($contact->fresh()?->google_pulled_at);
    }

    public function test_401_depois_de_renovar_pede_nova_autorizacao_e_nao_marca(): void
    {
        $contact = $this->linked('people/c1');
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'novo', 'expires_in' => 3600]),
            self::BATCH => Http::response([], 401),
        ]);

        $this->runJob();

        $this->assertSame(GoogleConnectionStatus::NEEDS_REAUTH, GoogleConnection::query()->first()?->status);
        $this->assertNull($contact->fresh()?->google_pulled_at);
    }

    public function test_escopo_insuficiente_pede_nova_autorizacao(): void
    {
        $this->linked('people/c1');
        Http::fake([self::BATCH => Http::response(['error' => ['status' => 'PERMISSION_DENIED', 'details' => [['reason' => 'ACCESS_TOKEN_SCOPE_INSUFFICIENT']]]], 403)]);

        $this->runJob();

        $this->assertSame(GoogleConnectionStatus::NEEDS_REAUTH, GoogleConnection::query()->first()?->status);
    }

    public function test_sem_tempo_para_renovar_sai_sem_marcar(): void
    {
        $contact = $this->linked('people/c1');
        Http::fake([self::BATCH => function () {
            Carbon::setTestNow(now()->addSeconds(80));

            return Http::response([], 401);
        }]);

        $this->runJob();

        Http::assertSentCount(1);
        $this->assertNull($contact->fresh()?->google_pulled_at);
        $this->assertSame(GoogleConnectionStatus::CONNECTED, GoogleConnection::query()->first()?->status);
    }

    public function test_refresh_com_falha_passageira_mantem_a_conexao_e_nao_marca(): void
    {
        $contact = $this->linked('people/c1');
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([], 500),
            self::BATCH => Http::response([], 401),
        ]);

        $this->runJob();

        $this->assertSame(GoogleConnectionStatus::CONNECTED, GoogleConnection::query()->first()?->status);
        $this->assertNull($contact->fresh()?->google_pulled_at);
    }

    public function test_contato_apagado_no_meio_do_lote_nao_derruba_a_rodada(): void
    {
        $gone = $this->linked('people/c1');
        $kept = $this->linked('people/c2');
        Http::fake([self::BATCH => function () use ($gone) {
            Contact::query()->whereKey($gone->id)->delete();

            return Http::response(['responses' => [$this->ok('people/c1', 'G1'), $this->ok('people/c2', 'G2')]]);
        }]);

        $this->runJob();

        $this->assertSame('G2', $kept->fresh()?->name);
    }

    public function test_job_e_unico_na_fila_google(): void
    {
        $job = new PullFromGoogleJob;

        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertSame('google', $job->queue);
        $this->assertGreaterThan($job->timeout, $job->uniqueFor);
    }

    public function test_sem_contato_a_ler_nao_pede_token_novo(): void
    {
        GoogleConnection::query()->update(['expires_at' => now()->subHour()]);
        Http::fake();

        $this->runJob();

        Http::assertNothingSent();
    }

    public function test_so_criados_pelo_app_ou_com_nome_invalido_nao_chamam_a_rede_e_ficam_marcados(): void
    {
        $auto = $this->linked('people/c1');
        $auto->forceFill(['google_auto_at' => now(), 'google_payload_hash' => 'h'])->save();
        $invalid = $this->linked('contacts/xyz?');
        Http::fake();

        $this->runJob();

        Http::assertNothingSent();
        $this->assertNotNull($auto->fresh()?->google_pulled_at);
        $this->assertNotNull($invalid->fresh()?->google_pulled_at);
    }

    public function test_so_conta_como_criado_pelo_app_quem_tem_a_marca_e_o_hash(): void
    {
        $onlyMark = $this->linked('people/c1');
        $onlyMark->forceFill(['google_auto_at' => now(), 'google_payload_hash' => null])->save();
        $onlyHash = $this->linked('people/c2');
        $onlyHash->forceFill(['google_auto_at' => null, 'google_payload_hash' => 'h'])->save();
        Http::fake([self::BATCH => Http::response(['responses' => []])]);

        $this->runJob();

        Http::assertSent(fn (Request $r): bool => str_contains($r->url(), 'people%2Fc1') && str_contains($r->url(), 'people%2Fc2'));
        $this->assertNull($onlyMark->fresh()?->google_pulled_at);
        $this->assertNull($onlyHash->fresh()?->google_pulled_at);
    }

    public function test_falha_do_google_vai_para_o_log_com_o_motivo(): void
    {
        Log::spy();
        $this->linked('people/c1');
        Http::fake([self::BATCH => Http::response(['error' => ['status' => 'PERMISSION_DENIED', 'details' => [['reason' => 'ACCESS_TOKEN_SCOPE_INSUFFICIENT']]]], 403)]);

        $this->runJob();

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => array_keys($context) === ['reason'] && $context['reason'] === 'insufficient_scope');
    }
}
