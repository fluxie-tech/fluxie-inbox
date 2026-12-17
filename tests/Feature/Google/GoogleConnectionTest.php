<?php

namespace Tests\Feature\Google;

use App\Enums\GoogleConnectionStatus;
use App\Livewire\Settings\GoogleContacts;
use App\Models\Contact;
use App\Models\GoogleConnection;
use App\Models\User;
use App\Services\Google\GoogleAccount;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Livewire\Livewire;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class GoogleConnectionTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.google' => ['client_id' => 'cid', 'client_secret' => 'secret', 'redirect' => 'http://localhost/configuracoes/google/callback']]);
    }

    private function connection(array $override = []): GoogleConnection
    {
        return GoogleConnection::query()->create(array_replace([
            'account_email' => 'fluxie@gmail.com',
            'access_token' => 'access-1',
            'refresh_token' => 'refresh-1',
            'expires_at' => now()->addHour(),
            'status' => GoogleConnectionStatus::CONNECTED,
            'connected_at' => now(),
        ], $override));
    }

    public function test_quem_nao_e_admin_recebe_403_nas_tres_rotas(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $this->get('/configuracoes/google')->assertForbidden();
        $this->get('/configuracoes/google/redirect')->assertForbidden();
        $this->get('/configuracoes/google/callback')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get('/configuracoes/google')->assertOk();
    }

    public function test_redirect_pede_acesso_offline_consentimento_e_os_escopos(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())->get('/configuracoes/google/redirect');

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('offline', $query['access_type']);
        $this->assertSame('consent', $query['prompt']);
        $this->assertStringContainsString('https://www.googleapis.com/auth/contacts', $query['scope']);
        $this->assertStringContainsString('email', $query['scope']);
        $this->assertSame('cid', $query['client_id']);
    }

    /** @param list<string> $scopes */
    private function fakeGoogleUser(string $email = 'fluxie@gmail.com', array $scopes = ['https://www.googleapis.com/auth/contacts', 'email']): void
    {
        $user = (new SocialiteUser)->map(['email' => $email]);
        $user->token = 'access-new';
        $user->refreshToken = 'refresh-new';
        $user->expiresIn = 3600;
        $user->approvedScopes = $scopes;

        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('user')->andReturn($user);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_callback_grava_a_conta_com_tokens_cifrados(): void
    {
        $this->fakeGoogleUser();

        $this->actingAs(User::factory()->admin()->create())->get('/configuracoes/google/callback?code=abc')->assertRedirect('/configuracoes/google');

        $connection = GoogleConnection::query()->firstOrFail();
        $this->assertSame('fluxie@gmail.com', $connection->account_email);
        $this->assertSame(GoogleConnectionStatus::CONNECTED, $connection->status);
        $this->assertSame('access-new', $connection->access_token);
        $this->assertSame('refresh-new', $connection->refresh_token);
        $raw = DB::table('google_connections')->first();
        $this->assertNotSame('access-new', $raw?->access_token);
        $this->assertNotSame('refresh-new', $raw?->refresh_token);
    }

    public function test_reconectar_substitui_a_linha_unica(): void
    {
        $this->connection(['status' => GoogleConnectionStatus::NEEDS_REAUTH]);
        $this->fakeGoogleUser('outra@gmail.com');

        $this->actingAs(User::factory()->admin()->create())->get('/configuracoes/google/callback?code=abc');

        $this->assertSame(1, GoogleConnection::query()->count());
        $this->assertSame('outra@gmail.com', GoogleConnection::query()->firstOrFail()->account_email);
        $this->assertSame(GoogleConnectionStatus::CONNECTED, GoogleConnection::query()->firstOrFail()->status);
    }

    public function test_usuario_que_nega_o_acesso_volta_com_aviso_e_nada_e_gravado(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/configuracoes/google/callback?error=access_denied')
            ->assertRedirect('/configuracoes/google')
            ->assertSessionHas('google_error');

        $this->assertSame(0, GoogleConnection::query()->count());
    }

    /** @return array<string, array{Closure}> */
    public static function respostasDoGoogleSemUsuario(): array
    {
        return [
            'o Google recusa o código' => [fn () => throw new RuntimeException('invalid_grant')],
            'resposta sem e-mail' => [fn (): SocialiteUser => (new SocialiteUser)->map(['email' => null])],
        ];
    }

    #[DataProvider('respostasDoGoogleSemUsuario')]
    public function test_callback_sem_usuario_utilizavel_volta_com_aviso_e_nada_e_gravado(Closure $answer): void
    {
        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('user')->andReturnUsing($answer);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->actingAs(User::factory()->admin()->create())->get('/configuracoes/google/callback?code=abc')
            ->assertRedirect('/configuracoes/google')
            ->assertSessionHas('google_error', 'Não foi possível concluir a conexão com o Google. Tente de novo.');

        $this->assertSame(0, GoogleConnection::query()->count());
    }

    public function test_token_valido_nao_chama_a_rede(): void
    {
        Http::fake();
        $this->connection();

        $this->assertSame('access-1', app(GoogleAccount::class)->accessToken());

        Http::assertNothingSent();
    }

    public function test_token_vencido_e_renovado_e_salvo(): void
    {
        Http::fake([self::TOKEN_URL => Http::response(['access_token' => 'access-2', 'expires_in' => 3599], 200)]);
        $this->connection(['expires_at' => now()->addSeconds(30)]);

        $this->assertSame('access-2', app(GoogleAccount::class)->accessToken());

        Http::assertSent(fn ($r) => $r->url() === self::TOKEN_URL && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'refresh-1' && $r['client_id'] === 'cid');
        $fresh = GoogleConnection::query()->firstOrFail();
        $this->assertSame('access-2', $fresh->access_token);
        $this->assertSame('refresh-1', $fresh->refresh_token);
        $this->assertTrue($fresh->expires_at->isFuture());
    }

    public function test_invalid_grant_marca_reconexao_e_devolve_null(): void
    {
        Http::fake([self::TOKEN_URL => Http::response(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'], 400)]);
        $this->connection(['expires_at' => now()->subMinute()]);

        $this->assertNull(app(GoogleAccount::class)->accessToken());

        $connection = GoogleConnection::query()->firstOrFail();
        $this->assertSame(GoogleConnectionStatus::NEEDS_REAUTH, $connection->status);
        $this->assertSame('invalid_grant', $connection->last_error);
        $this->assertFalse(app(GoogleAccount::class)->isConnected());
    }

    /** @return array<string, array{mixed}> */
    public static function renovacoesQueFalham(): array
    {
        return [
            'HTTP 503' => [[503, 'boom']],
            'sem conexão' => [fn () => throw new ConnectionException('cURL error 28: Operation timed out')],
            'resposta sem o token' => [[200, ['expires_in' => 3599]]],
            'token vazio' => [[200, ['access_token' => '', 'expires_in' => 3599]]],
        ];
    }

    #[DataProvider('renovacoesQueFalham')]
    public function test_falha_passageira_nao_derruba_a_conexao(mixed $answer): void
    {
        Http::fake([self::TOKEN_URL => is_array($answer) ? Http::response($answer[1], $answer[0]) : $answer]);
        $this->connection(['expires_at' => now()->subMinute()]);

        $this->assertNull(app(GoogleAccount::class)->accessToken());

        $this->assertSame(GoogleConnectionStatus::CONNECTED, GoogleConnection::query()->firstOrFail()->status);
        $this->assertSame('token_refresh_failed', GoogleConnection::query()->firstOrFail()->last_error);
    }

    public function test_sem_refresh_token_pede_nova_autorizacao_sem_chamar_a_rede(): void
    {
        Http::fake();
        $this->connection(['refresh_token' => null, 'expires_at' => now()->subMinute()]);

        $this->assertNull(app(GoogleAccount::class)->accessToken());

        $connection = GoogleConnection::query()->firstOrFail();
        $this->assertSame(GoogleConnectionStatus::NEEDS_REAUTH, $connection->status);
        $this->assertSame('no_refresh_token', $connection->last_error);
        Http::assertNothingSent();
    }

    public function test_conexao_que_precisa_reautenticar_nao_chama_a_rede(): void
    {
        Http::fake();
        $this->connection(['status' => GoogleConnectionStatus::NEEDS_REAUTH, 'expires_at' => now()->subHour()]);

        $this->assertNull(app(GoogleAccount::class)->accessToken());

        Http::assertNothingSent();
    }

    public function test_desconectar_revoga_no_google_e_apaga_mesmo_se_o_revoke_falhar(): void
    {
        Http::fake(['oauth2.googleapis.com/revoke' => Http::response('', 500)]);
        $this->connection();

        app(GoogleAccount::class)->disconnect();

        Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/revoke' && $request['token'] === 'refresh-1');
        $this->assertSame(0, GoogleConnection::query()->count());
    }

    public function test_desconectar_apaga_mesmo_se_a_rede_cair(): void
    {
        Http::fake(['oauth2.googleapis.com/revoke' => fn () => throw new ConnectionException('fora')]);
        $this->connection();

        app(GoogleAccount::class)->disconnect();

        $this->assertSame(0, GoogleConnection::query()->count());
    }

    /** @return array<string, mixed> */
    private function mirrored(): array
    {
        return ['google_resource_name' => 'people/c1', 'google_etag' => 'e', 'google_payload_hash' => 'h', 'google_synced_at' => now(), 'google_error' => 'x'];
    }

    public function test_reconectar_a_mesma_conta_nao_zera_o_espelho(): void
    {
        $contact = Contact::factory()->create($this->mirrored());
        $this->fakeGoogleUser();
        $this->actingAs(User::factory()->admin()->create())->get('/configuracoes/google/callback?code=abc');
        $this->assertSame('people/c1', $contact->refresh()->google_resource_name);

        $this->fakeGoogleUser();
        $this->actingAs(User::factory()->admin()->create())->get('/configuracoes/google/callback?code=abc');

        $this->assertSame('people/c1', $contact->refresh()->google_resource_name);
    }

    public function test_conectar_outra_conta_zera_o_espelho_de_todos_os_contatos(): void
    {
        $contact = Contact::factory()->create($this->mirrored());
        $contact->forceFill(['google_auto_at' => now(), 'google_link_only' => true, 'google_pulled_at' => now()])->save();
        app(GoogleAccount::class)->connect('antiga@gmail.com', 'a', 'r', 3600);

        app(GoogleAccount::class)->connect('nova@gmail.com', 'a', 'r', 3600);

        $contact->refresh();
        foreach (['google_resource_name', 'google_etag', 'google_payload_hash', 'google_synced_at', 'google_error', 'google_auto_at', 'google_pulled_at'] as $column) {
            $this->assertNull($contact->{$column}, $column);
        }
        $this->assertFalse($contact->google_link_only);
    }

    public function test_primeira_conexao_nao_zera_o_espelho(): void
    {
        $contact = Contact::factory()->create($this->mirrored());
        $updatedAt = $contact->updated_at;

        app(GoogleAccount::class)->connect('nova@gmail.com', 'a', 'r', 3600);

        $this->assertSame('people/c1', $contact->refresh()->google_resource_name);
        $this->assertEquals($updatedAt, $contact->updated_at);
    }

    /** Conexão que já existia antes do deploy: a conta atual está salva, mas o último e-mail lembrado ainda não. */
    private function legacyConnection(): void
    {
        GoogleConnection::query()->create([
            'account_email' => 'antiga@gmail.com', 'access_token' => 'a', 'refresh_token' => 'r',
            'expires_at' => now()->addHour(), 'status' => GoogleConnectionStatus::CONNECTED, 'connected_at' => now(),
        ]);
    }

    public function test_conexao_antiga_sem_ultimo_email_reconectar_a_mesma_conta_nao_zera(): void
    {
        $contact = Contact::factory()->create($this->mirrored());
        $this->legacyConnection();

        app(GoogleAccount::class)->connect('antiga@gmail.com', 'a', 'r', 3600);

        $this->assertSame('people/c1', $contact->refresh()->google_resource_name);
    }

    public function test_conexao_antiga_sem_ultimo_email_trocar_de_conta_zera(): void
    {
        $contact = Contact::factory()->create($this->mirrored());
        $this->legacyConnection();

        app(GoogleAccount::class)->connect('nova@gmail.com', 'a', 'r', 3600);

        $this->assertNull($contact->refresh()->google_resource_name);
    }

    public function test_trocar_de_conta_nao_mexe_no_updated_at(): void
    {
        $contact = Contact::factory()->create($this->mirrored());
        $updatedAt = $contact->updated_at;
        app(GoogleAccount::class)->connect('antiga@gmail.com', 'a', 'r', 3600);

        $this->travel(5)->minutes();
        app(GoogleAccount::class)->connect('nova@gmail.com', 'a', 'r', 3600);

        $this->assertNull($contact->refresh()->google_resource_name);
        $this->assertEquals($updatedAt, $contact->updated_at);
    }

    public function test_desconectar_sem_refresh_token_nao_chama_o_google(): void
    {
        Http::fake();
        $this->connection(['refresh_token' => null]);

        app(GoogleAccount::class)->disconnect();

        Http::assertNothingSent();
        $this->assertSame(0, GoogleConnection::query()->count());
    }

    public function test_callback_sem_o_escopo_de_contatos_nao_conecta_e_avisa(): void
    {
        $this->fakeGoogleUser(scopes: ['email']);

        $this->actingAs(User::factory()->admin()->create())->get('/configuracoes/google/callback?code=abc')
            ->assertRedirect('/configuracoes/google')
            ->assertSessionHas('google_error', 'Autorize o acesso aos Contatos do Google para conectar.');

        $this->assertSame(0, GoogleConnection::query()->count());
    }

    public function test_desconectar_apaga_a_linha_e_os_tokens(): void
    {
        $this->connection();

        app(GoogleAccount::class)->disconnect();

        $this->assertSame(0, GoogleConnection::query()->count());
        $this->assertNull(app(GoogleAccount::class)->current());
        $this->assertFalse(app(GoogleAccount::class)->isConnected());
    }

    public function test_pagina_mostra_conta_estado_e_contagens(): void
    {
        $this->connection();
        Contact::factory()->edited()->create(['google_synced_at' => now(), 'updated_at' => now(), 'google_resource_name' => 'people/c1']);
        Contact::factory()->edited()->create();
        Contact::factory()->create();

        Livewire::actingAs(User::factory()->admin()->create())->test(GoogleContacts::class)
            ->assertSee('fluxie@gmail.com')
            ->assertSee('Conectado')
            ->assertSee('1 sincronizado')
            ->assertSee('1 pendente');
    }

    public function test_pagina_oferece_reconectar_quando_o_acesso_foi_revogado(): void
    {
        $this->connection(['status' => GoogleConnectionStatus::NEEDS_REAUTH, 'last_error' => 'invalid_grant']);

        Livewire::actingAs(User::factory()->admin()->create())->test(GoogleContacts::class)->assertSee('Reconectar')->assertSee('invalid_grant');
    }

    public function test_pagina_desconecta(): void
    {
        $this->connection();

        Livewire::actingAs(User::factory()->admin()->create())->test(GoogleContacts::class)->call('disconnect');

        $this->assertSame(0, GoogleConnection::query()->count());
    }

    public function test_so_admin_desconecta_pela_pagina(): void
    {
        $this->connection();

        Livewire::actingAs(User::factory()->supervisor()->create())->test(GoogleContacts::class)->assertForbidden();

        $this->assertSame(1, GoogleConnection::query()->count());
    }

    public function test_google_mostra_estado_conta_acoes_e_ultima_sincronizacao(): void
    {
        $tela = fn () => Livewire::actingAs(User::factory()->admin()->create())->test(GoogleContacts::class);

        $tela()->assertSee('Nenhuma conta conectada.')->assertSee('Conectar conta Google')->assertDontSee('Última sincronização');

        $this->connection();
        $tela()->assertSee('fluxie@gmail.com')->assertSee('Reconectar')->assertSee('Desconectar')->assertSee('Última sincronização')->assertSee('nenhuma ainda');

        Contact::factory()->edited()->create(['google_synced_at' => '2026-12-10 15:30:00', 'updated_at' => '2026-12-10 15:30:00', 'google_resource_name' => 'people/c1']);
        Contact::factory()->edited()->create(['google_synced_at' => '2026-12-09 09:00:00', 'updated_at' => '2026-12-09 09:00:00', 'google_resource_name' => 'people/c2']);
        $tela()->assertSee(Carbon::parse('2026-12-10 15:30:00', 'UTC')->timezone(config('app.display_timezone'))->format('d/m/Y H:i'))->assertDontSee('nenhuma ainda');
    }
}
