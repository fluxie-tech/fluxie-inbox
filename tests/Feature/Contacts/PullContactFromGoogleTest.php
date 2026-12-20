<?php

namespace Tests\Feature\Contacts;

use App\Actions\Contacts\PullContactFromGoogle;
use App\Enums\GoogleConnectionStatus;
use App\Models\Contact;
use App\Models\GoogleConnection;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Tests\TestCase;

use function str_contains;

class PullContactFromGoogleTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://people.googleapis.com/v1/people/c1*';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        GoogleConnection::query()->create([
            'account_email' => 'fluxie@gmail.com', 'access_token' => 'tok', 'refresh_token' => 'ref',
            'expires_at' => now()->addHour(), 'status' => GoogleConnectionStatus::CONNECTED, 'connected_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function person(string $name): array
    {
        return [
            'resourceName' => 'people/c1', 'etag' => 'e',
            'metadata' => ['sources' => [['type' => 'CONTACT', 'id' => 'c', 'etag' => 'e']]],
            'names' => [['displayName' => $name, 'metadata' => ['source' => ['type' => 'CONTACT']]]],
        ];
    }

    private function linked(string $name = 'Local'): Contact
    {
        return Contact::factory()->create(['google_resource_name' => 'people/c1', 'name' => $name, 'edited_at' => now()]);
    }

    public function test_preview_lista_o_nome_que_muda_sem_gravar(): void
    {
        $contact = $this->linked();
        Http::fake([self::URL => Http::response($this->person('Nome Google'))]);

        $result = app(PullContactFromGoogle::class)->preview($contact);

        $this->assertSame('diff', $result['status']);
        $this->assertSame(['Local', 'Nome Google'], $result['changes']['name']);
        $this->assertSame('Local', $contact->fresh()?->name);
    }

    public function test_preview_igual_ao_google_devolve_same(): void
    {
        $contact = $this->linked('Nome Google');
        Http::fake([self::URL => Http::response($this->person('Nome Google'))]);

        $this->assertSame('same', app(PullContactFromGoogle::class)->preview($contact)['status']);
    }

    public function test_preview_de_contato_que_sumiu_do_google_devolve_gone(): void
    {
        $contact = $this->linked();
        Http::fake([self::URL => Http::response(['error' => ['status' => 'NOT_FOUND']], 404)]);

        $this->assertSame('gone', app(PullContactFromGoogle::class)->preview($contact)['status']);
    }

    public function test_falha_de_rede_devolve_error_sem_mudar_nada(): void
    {
        $contact = $this->linked();
        Http::fake([self::URL => Http::response([], 500)]);
        Log::spy();

        $this->assertSame('error', app(PullContactFromGoogle::class)->preview($contact)['status']);
        $this->assertSame('Local', $contact->fresh()?->name);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => $context === ['reason' => 'unavailable'])->once();
    }

    public function test_sem_conta_ou_sem_ligacao_devolve_error(): void
    {
        Http::fake();
        $unlinked = Contact::factory()->create(['google_resource_name' => null]);

        $this->assertSame('error', app(PullContactFromGoogle::class)->preview($unlinked)['status']);
        GoogleConnection::query()->delete();
        $this->assertSame('error', app(PullContactFromGoogle::class)->preview($this->linked())['status']);
        Http::assertNothingSent();
    }

    public function test_confirmar_rele_o_google_e_aplica_por_cima_sem_marcar_edicao(): void
    {
        $contact = $this->linked();
        $editedAt = $contact->edited_at;
        Http::fake([self::URL => Http::sequence()->push($this->person('Nome Google'))->push($this->person('Nome Novo'))]);
        $action = app(PullContactFromGoogle::class);

        $action->preview($contact);
        $result = $action->confirm($contact);

        Http::assertSentCount(2);
        $this->assertSame('done', $result['status']);
        $this->assertSame(['Local', 'Nome Novo'], $result['changes']['name']);
        $fresh = $contact->fresh();
        $this->assertSame('Nome Novo', $fresh?->name);
        $this->assertSame($editedAt?->timestamp, $fresh?->edited_at?->timestamp);
    }

    public function test_confirmar_sem_diferenca_devolve_same(): void
    {
        $contact = $this->linked('Nome Google');
        Http::fake([self::URL => Http::response($this->person('Nome Google'))]);

        $this->assertSame('same', app(PullContactFromGoogle::class)->confirm($contact)['status']);
    }

    public function test_401_renova_o_token_uma_vez_e_le_de_novo(): void
    {
        $contact = $this->linked();
        $calls = 0;
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'novo', 'expires_in' => 3600]),
            self::URL => function () use (&$calls) {
                return ++$calls === 1 ? Http::response(['error' => ['status' => 'UNAUTHENTICATED']], 401) : Http::response($this->person('Nome Google'));
            },
        ]);

        $this->assertSame('diff', app(PullContactFromGoogle::class)->preview($contact)['status']);
        $this->assertSame('novo', GoogleConnection::query()->first()?->access_token);
    }

    public function test_401_de_novo_com_token_renovado_pede_nova_autorizacao(): void
    {
        $contact = $this->linked();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'novo', 'expires_in' => 3600]),
            self::URL => Http::response(['error' => ['status' => 'UNAUTHENTICATED']], 401),
        ]);

        $this->assertSame('error', app(PullContactFromGoogle::class)->preview($contact)['status']);
        $this->assertSame(GoogleConnectionStatus::NEEDS_REAUTH, GoogleConnection::query()->first()?->status);
    }

    public function test_401_sem_conseguir_renovar_devolve_error(): void
    {
        $contact = $this->linked();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response([], 500),
            self::URL => Http::response(['error' => ['status' => 'UNAUTHENTICATED']], 401),
        ]);

        $this->assertSame('error', app(PullContactFromGoogle::class)->preview($contact)['status']);
        $this->assertSame(GoogleConnectionStatus::CONNECTED, GoogleConnection::query()->first()?->status, 'falha passageira do refresh não é revogação');
        $this->assertSame('Local', $contact->fresh()?->name);
    }

    public function test_401_sem_tempo_para_renovar_nao_chama_o_refresh_nem_pede_autorizacao(): void
    {
        $contact = $this->linked();
        Carbon::setTestNow(now());
        Http::fake(function (Request $request) {
            Carbon::setTestNow(now()->addSeconds(20));

            return Http::response(['error' => ['status' => 'UNAUTHENTICATED']], 401);
        });

        $this->assertSame('error', app(PullContactFromGoogle::class)->preview($contact)['status']);

        Http::assertSentCount(1);
        $this->assertSame(GoogleConnectionStatus::CONNECTED, GoogleConnection::query()->first()?->status);
        $this->assertSame('Local', $contact->fresh()?->name);
    }

    public function test_o_prazo_conta_desde_antes_do_refresh_do_token(): void
    {
        $contact = $this->linked();
        GoogleConnection::query()->update(['expires_at' => now()->subMinute()]);
        config(['services.google' => ['client_id' => 'cid', 'client_secret' => 'secret', 'redirect' => 'http://localhost/cb']]);
        Carbon::setTestNow(now());
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                Carbon::setTestNow(now()->addSeconds(20));

                return Http::response(['access_token' => 'novo', 'expires_in' => 3600], 200);
            }

            return Http::response(['error' => ['status' => 'UNAUTHENTICATED']], 401);
        });

        $this->assertSame('error', app(PullContactFromGoogle::class)->preview($contact)['status']);

        Http::assertSentCount(2);
        $this->assertSame(GoogleConnectionStatus::CONNECTED, GoogleConnection::query()->first()?->status);
    }
}
