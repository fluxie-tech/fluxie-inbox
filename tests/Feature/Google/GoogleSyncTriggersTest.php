<?php

namespace Tests\Feature\Google;

use App\Actions\Contacts\CreateContact;
use App\Actions\Contacts\SaveContact;
use App\Actions\Contacts\SyncPendingContacts;
use App\Enums\GoogleConnectionStatus;
use App\Jobs\PullFromGoogleJob;
use App\Jobs\SyncContactToGoogleJob;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\User;
use App\Models\WahaEvent;
use App\Services\Inbox\IngestMessage;
use App\Services\Inbox\ResolveContact;
use App\Settings\GoogleSettings;
use Database\Factories\GoogleConnectionFactory;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function str_contains;
use function uniqid;

class GoogleSyncTriggersTest extends TestCase
{
    use RefreshDatabase;

    private function connect(GoogleConnectionStatus $status = GoogleConnectionStatus::CONNECTED): void
    {
        GoogleConnectionFactory::new()->create(['status' => $status]);
    }

    /** @param array<string, mixed> $attributes */
    private function pending(array $attributes = []): Contact
    {
        return Contact::factory()->edited()->create($attributes);
    }

    private function assertQueuedFor(Contact $contact): void
    {
        Queue::assertPushedOn('google', SyncContactToGoogleJob::class, fn (SyncContactToGoogleJob $job): bool => $job->contactId === $contact->id);
    }

    public function test_salvar_contato_enfileira_o_envio_so_com_google_conectado(): void
    {
        Queue::fake();
        $contact = Contact::factory()->create();

        app(SaveContact::class)($contact, ['name' => 'Sem conexao']);
        $this->assertNothingPushedExceptBroadcasts();

        $this->connect();
        app(SaveContact::class)($contact, ['name' => 'Com conexao']);
        $this->assertQueuedFor($contact);
    }

    public function test_cadastro_manual_tambem_enfileira(): void
    {
        Queue::fake();
        $this->connect();

        $result = app(CreateContact::class)('(16) 99752-4950', 'Ana');

        $this->assertQueuedFor($result['contact']);
    }

    public function test_contato_que_entra_por_mensagem_sem_edicao_nao_enfileira_nada(): void
    {
        Queue::fake();
        $this->connect();

        (new ResolveContact)('5516997524950@c.us', null, 'Push Name');

        $this->assertNothingPushedExceptBroadcasts();
    }

    /** @param array<string, mixed> $extra */
    private function ingest(string $from, ?string $push = 'Push Name', string $mode = 'live', array $extra = []): void
    {
        $channel = Channel::query()->first() ?? Channel::factory()->connected()->create(['waha_session' => 'main']);
        $data = ['id' => 'false_'.uniqid(), 'from' => $from, 'fromMe' => false, 'body' => 'oi', 'timestamp' => now()->timestamp, 'notifyName' => $push] + $extra;
        $event = WahaEvent::create([
            'waha_event_id' => 'evt_'.uniqid(), 'channel_id' => $channel->id, 'event' => 'message', 'session' => 'main', 'received_at' => now(),
            'payload' => ['event' => 'message', 'session' => 'main', 'mode' => $mode, 'payload' => $data],
        ]);

        app(IngestMessage::class)($event);
    }

    public function test_cliente_novo_ao_vivo_com_nome_e_celular_fica_marcado_e_enfileira(): void
    {
        Queue::fake();
        $this->connect();
        GoogleSettings::setAutoCreate(true);

        $this->ingest('5516997524950@c.us');

        $contact = Contact::query()->where('wa_id', '5516997524950@c.us')->firstOrFail();
        $this->assertNotNull($contact->google_auto_at);
        $this->assertQueuedFor($contact);
    }

    public function test_cliente_novo_com_nome_nao_fica_so_para_procurar(): void
    {
        Queue::fake();
        $this->connect();
        GoogleSettings::setAutoCreate(true);

        $this->ingest('5516997524950@c.us');

        $this->assertFalse(Contact::query()->firstOrFail()->google_link_only);
    }

    /** @return array<string, array{string|null}> */
    public static function semNome(): array
    {
        return ['sem nome' => [null], 'nome em branco' => ['   '], 'nome só de marcas bidi' => ["\u{200E}\u{200F}"]];
    }

    #[DataProvider('semNome')]
    public function test_cliente_novo_sem_nome_e_marcado_so_para_procurar_e_enfileira(?string $push): void
    {
        Queue::fake();
        $this->connect();
        GoogleSettings::setAutoCreate(true);

        $this->ingest('5516997524950@c.us', $push);

        $contact = Contact::query()->where('wa_id', '5516997524950@c.us')->firstOrFail();
        $this->assertNotNull($contact->google_auto_at);
        $this->assertTrue($contact->google_link_only);
        $this->assertQueuedFor($contact);
    }

    public function test_lid_com_telefone_no_sender_alt_vira_cliente_com_celular_e_e_marcado(): void
    {
        Queue::fake();
        $this->connect();
        GoogleSettings::setAutoCreate(true);

        $this->ingest('98765@lid', 'Ana', 'live', ['_data' => ['Info' => ['SenderAlt' => '5516997524950@s.whatsapp.net']]]);

        $contact = Contact::query()->where('wa_id', '5516997524950@c.us')->firstOrFail();
        $this->assertNotNull($contact->google_auto_at);
        $this->assertQueuedFor($contact);
    }

    public function test_chave_ligada_com_conta_a_reautenticar_marca_sem_enfileirar(): void
    {
        Queue::fake();
        $this->connect(GoogleConnectionStatus::NEEDS_REAUTH);
        GoogleSettings::setAutoCreate(true);

        $this->ingest('5516997524950@c.us');

        $this->assertNotNull(Contact::query()->firstOrFail()->google_auto_at);
        Queue::assertNotPushed(SyncContactToGoogleJob::class);
    }

    /** @return array<string, array{string, ?string, string, bool}> */
    public static function semMarca(): array
    {
        return [
            'lid sem telefone' => ['98765@lid', 'Ana', 'live', true],
            'recuperada' => ['5516997524950@c.us', 'Ana', 'recovered', true],
            'importada' => ['5516997524950@c.us', 'Ana', 'imported', true],
            'chave desligada' => ['5516997524950@c.us', 'Ana', 'live', false],
        ];
    }

    #[DataProvider('semMarca')]
    public function test_casos_que_nao_marcam_nem_enfileiram(string $from, ?string $push, string $mode, bool $toggle): void
    {
        Queue::fake();
        $this->connect();
        GoogleSettings::setAutoCreate($toggle);

        $this->ingest($from, $push, $mode);

        $this->assertNull(Contact::query()->firstOrFail()->google_auto_at);
        Queue::assertNotPushed(SyncContactToGoogleJob::class);
    }

    public function test_contato_que_ja_existia_nao_e_marcado(): void
    {
        Queue::fake();
        $this->connect();
        GoogleSettings::setAutoCreate(true);
        $contact = Contact::factory()->create(['wa_id' => '5516997524950@c.us', 'name' => 'Já tinha nome']);

        $this->ingest('5516997524950@c.us');

        $this->assertNull($contact->fresh()?->google_auto_at);
        Queue::assertNotPushed(SyncContactToGoogleJob::class);
    }

    public function test_job_e_unico_por_contato_e_nao_prende_a_proxima_edicao(): void
    {
        $job = new SyncContactToGoogleJob(7);

        $this->assertInstanceOf(ShouldBeUniqueUntilProcessing::class, $job);
        $this->assertSame((new SyncContactToGoogleJob(7))->uniqueId(), $job->uniqueId());
        $this->assertNotSame((new SyncContactToGoogleJob(8))->uniqueId(), $job->uniqueId());
        $this->assertSame(1, $job->tries);
    }

    public function test_job_executa_a_sincronizacao_e_ignora_contato_apagado(): void
    {
        $this->connect();
        Http::fake([
            '*:searchContacts*' => Http::response([], 200),
            '*:createContact*' => Http::response(['resourceName' => 'people/c9', 'metadata' => ['sources' => [['type' => 'CONTACT', 'etag' => 'E9']]]], 200),
        ]);
        $contact = $this->pending(['wa_id' => '5516997524950@c.us']);

        SyncContactToGoogleJob::dispatchSync($contact->id);
        SyncContactToGoogleJob::dispatchSync(999999);

        $this->assertSame('people/c9', $contact->fresh()?->google_resource_name);
    }

    public function test_o_callback_do_oauth_enfileira_os_contatos_ja_editados(): void
    {
        Queue::fake();
        config(['services.google' => ['client_id' => 'cid', 'client_secret' => 'secret', 'redirect' => 'http://localhost/cb']]);
        $waiting = $this->pending();
        $user = (new SocialiteUser)->map(['email' => 'fluxie@gmail.com']);
        $user->token = 'access';
        $user->refreshToken = 'refresh';
        $user->expiresIn = 3600;
        $user->approvedScopes = ['https://www.googleapis.com/auth/contacts', 'email'];
        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('user')->andReturn($user);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->actingAs(User::factory()->admin()->create())->get('/configuracoes/google/callback?code=abc');

        $this->assertQueuedFor($waiting);
    }

    public function test_varredura_enfileira_pendentes_e_ignora_sincronizados_erros_recentes_e_inelegiveis(): void
    {
        Queue::fake();
        $this->connect();
        $now = now();
        $never = $this->pending();
        $changed = $this->pending(['google_resource_name' => 'people/c1', 'google_synced_at' => $now->subHour(), 'updated_at' => $now]);
        $oldError = $this->pending(['google_error' => 'rate_limited', 'google_attempted_at' => $now->subHours(2)]);
        $this->pending(['google_resource_name' => 'people/c2', 'google_synced_at' => $now, 'updated_at' => $now]);
        $this->pending(['google_error' => 'rate_limited', 'google_attempted_at' => $now->subMinutes(10)]);
        Contact::factory()->create();
        $this->pending(['wa_id' => null, 'lid' => '1@lid']);

        $count = app(SyncPendingContacts::class)();

        $this->assertSame(3, $count);
        foreach ([$never, $changed, $oldError] as $contact) {
            $this->assertQueuedFor($contact);
        }
        Queue::assertPushed(SyncContactToGoogleJob::class, 3);
    }

    public function test_varredura_inclui_automatico_so_com_a_chave_ligada_e_ate_ser_espelhado(): void
    {
        Queue::fake();
        $this->connect();
        $auto = fn (array $attributes = []): Contact => tap(Contact::factory()->create($attributes + ['wa_id' => '5516997524950@c.us']), fn (Contact $c) => $c->forceFill(['google_auto_at' => now()])->save());
        $new = $auto();
        $auto(['wa_id' => '5516997524951@c.us', 'google_resource_name' => 'people/c1', 'google_synced_at' => now(), 'updated_at' => now()->addMinute()]);

        $this->assertSame(0, app(SyncPendingContacts::class)(), 'chave desligada');

        GoogleSettings::setAutoCreate(true);
        $this->assertSame(1, app(SyncPendingContacts::class)());
        $this->assertQueuedFor($new);
    }

    public function test_varredura_enfileira_no_maximo_100_por_rodada_na_ordem_do_id(): void
    {
        Queue::fake();
        $this->connect();
        Contact::factory()->edited()->count(150)->create();

        $this->assertSame(100, app(SyncPendingContacts::class)());

        $first = Contact::query()->orderBy('id')->limit(100)->pluck('id')->all();
        $pushed = Queue::pushed(SyncContactToGoogleJob::class)->map(fn (SyncContactToGoogleJob $job): int => $job->contactId)->all();
        $this->assertSame($first, $pushed);
    }

    public function test_varredura_nao_deixa_os_ja_tentados_travarem_os_novos(): void
    {
        Queue::fake();
        $this->connect();
        Contact::factory()->edited()->count(100)->create(['google_attempted_at' => now()->subMinutes(5)]);
        $fresh = $this->pending();

        $this->assertSame(100, app(SyncPendingContacts::class)());

        $this->assertQueuedFor($fresh);
    }

    public function test_varredura_despacha_a_passada_so_com_chave_ligada_conta_e_contato_a_ler(): void
    {
        Queue::fake();
        Contact::factory()->create(['google_resource_name' => 'people/c1']);

        GoogleSettings::setAutoCreate(true);
        app(SyncPendingContacts::class)();
        Queue::assertNotPushed(PullFromGoogleJob::class);

        GoogleSettings::setAutoCreate(false);
        $this->connect();
        $this->assertSame(0, app(SyncPendingContacts::class)());
        Queue::assertNotPushed(PullFromGoogleJob::class);

        GoogleSettings::setAutoCreate(true);
        $this->assertSame(0, app(SyncPendingContacts::class)());
        Queue::assertPushed(PullFromGoogleJob::class, 1);

        Contact::query()->update(['google_pulled_at' => now()]);
        app(SyncPendingContacts::class)();
        Queue::assertPushed(PullFromGoogleJob::class, 1);
    }

    public function test_varredura_nao_faz_nada_sem_conexao_ativa(): void
    {
        Queue::fake();
        $this->pending();

        $this->assertSame(0, app(SyncPendingContacts::class)());

        $this->connect(GoogleConnectionStatus::NEEDS_REAUTH);
        $this->assertSame(0, app(SyncPendingContacts::class)());
        $this->assertNothingPushedExceptBroadcasts();
    }

    public function test_comando_roda_a_varredura_e_conta(): void
    {
        Queue::fake();
        $this->connect();
        $this->pending();

        $this->artisan('app:sync-google-contacts')->expectsOutput('1 contato enfileirado para o Google.')->assertSuccessful();
    }

    public function test_comando_usa_o_plural_para_zero_e_para_varios(): void
    {
        Queue::fake();
        $this->connect();

        $this->artisan('app:sync-google-contacts')->expectsOutput('0 contatos enfileirados para o Google.')->assertSuccessful();

        $this->pending();
        $this->pending();

        $this->artisan('app:sync-google-contacts')->expectsOutput('2 contatos enfileirados para o Google.')->assertSuccessful();
    }

    public function test_edicao_no_mesmo_segundo_do_envio_continua_pendente(): void
    {
        Queue::fake();
        $this->connect();
        $this->travelTo(now()->startOfSecond());
        $contact = $this->pending(['google_resource_name' => 'people/c1', 'google_synced_at' => now(), 'updated_at' => now()]);
        $this->assertSame(0, Contact::query()->pendingGoogle()->count());

        app(SaveContact::class)($contact->fresh() ?? $contact, ['name' => 'Editado no mesmo segundo']);

        $this->assertSame(1, Contact::query()->pendingGoogle()->count());
    }

    public function test_varredura_agendada_a_cada_10_minutos_sem_sobreposicao(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'app:sync-google-contacts'));

        $this->assertNotNull($event);
        $this->assertSame('*/10 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_sucesso_deixa_o_contato_fora_da_varredura_seguinte(): void
    {
        $this->connect();
        Http::fake([
            '*:searchContacts*' => Http::response([], 200),
            '*:createContact*' => Http::response(['resourceName' => 'people/c9', 'metadata' => ['sources' => [['type' => 'CONTACT', 'etag' => 'E9']]]], 200),
        ]);
        $contact = $this->pending();
        $this->assertSame(1, Contact::query()->pendingGoogle()->count());

        SyncContactToGoogleJob::dispatchSync($contact->id);

        $this->assertSame(0, Contact::query()->pendingGoogle()->count());

        $this->travel(2)->seconds();
        $contact->fresh()?->forceFill(['name' => 'Mudou'])->save();
        $this->assertSame(1, Contact::query()->pendingGoogle()->count(), 'edição depois do envio volta a ser pendente');
    }
}
