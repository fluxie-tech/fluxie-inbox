<?php

namespace Tests\Feature\Inbox;

use App\Events\ContactUpdated;
use App\Jobs\FillContactNameJob;
use App\Models\Channel;
use App\Models\Contact;
use App\Services\Inbox\FillContactName;
use App\Services\Inbox\ResolveContact;
use App\Services\Waha\WahaClient;
use App\Services\Waha\WahaContacts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

use function str_contains;
use function urldecode;

class FillContactNameTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '5516997524950@c.us';

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        Cache::flush();
        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
    }

    private function waha(?string $agenda, ?string $push): void
    {
        Http::fake(['*/api/contacts*' => Http::response(['id' => self::PHONE, 'name' => $agenda, 'pushname' => $push])]);
    }

    private function fill(Contact $contact): void
    {
        app(FillContactName::class)($contact, $this->channel);
    }

    public function test_contact_names_devolve_agenda_e_push(): void
    {
        $this->waha('Maria da Loja', 'Maria');
        $client = new WahaContacts(new WahaClient($this->channel));

        $this->assertSame(['agenda' => 'Maria da Loja', 'push' => 'Maria'], $client->contactNames(self::PHONE));
    }

    public function test_contact_names_vazio_no_404(): void
    {
        Http::fake(['*/api/contacts*' => Http::response(['message' => 'x'], 404)]);

        $this->assertSame(['agenda' => null, 'push' => null], (new WahaContacts(new WahaClient($this->channel)))->contactNames(self::PHONE));
    }

    public function test_nome_da_agenda_vale_mais_que_o_push_name_ja_gravado(): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::PHONE, 'name' => 'Mariazinha 😎']);
        $this->waha('Maria da Loja', 'Maria');

        $this->fill($contact);

        $this->assertSame('Maria da Loja', $contact->fresh()?->name);
        $this->assertSame('agenda', $contact->fresh()?->name_source);
    }

    public function test_sem_agenda_o_push_name_so_preenche_contato_sem_nome(): void
    {
        $semNome = Contact::factory()->create(['wa_id' => self::PHONE, 'name' => null]);
        $comNome = Contact::factory()->create(['wa_id' => '5516981110000@c.us', 'name' => 'Já tinha']);
        $this->waha(null, 'Maria');

        $this->fill($semNome);
        $this->fill($comNome);

        $this->assertSame('Maria', $semNome->fresh()?->name);
        $this->assertNull($semNome->fresh()?->name_source);
        $this->assertSame('Já tinha', $comNome->fresh()?->name);
    }

    public function test_contato_editado_nunca_muda(): void
    {
        $contact = Contact::factory()->edited()->create(['wa_id' => self::PHONE, 'name' => 'Nome do atendente']);
        $this->waha('Maria da Loja', 'Maria');

        $this->fill($contact);

        $this->assertSame('Nome do atendente', $contact->fresh()?->name);
        Http::assertNothingSent();
    }

    /** @return array<string, array{string, string}> */
    public static function nomesComOrigemFirme(): array
    {
        return ['agenda' => ['Maria da Loja', 'agenda'], 'google' => ['Ana Souza', 'google']];
    }

    #[DataProvider('nomesComOrigemFirme')]
    public function test_push_name_novo_nao_apaga_o_nome_da_agenda_nem_do_google(string $name, string $source): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::PHONE, 'name' => $name, 'name_source' => $source]);

        app(ResolveContact::class)(self::PHONE, null, 'Mari 😎');

        $this->assertSame($name, $contact->fresh()?->name);
    }

    /** @return array<string, array{?string, ?string}> */
    public static function respostasDoWaha(): array
    {
        return ['agenda e push' => ['Maria da Loja', 'Maria'], 'só push' => [null, 'Maria']];
    }

    #[DataProvider('respostasDoWaha')]
    public function test_nome_do_google_gravado_durante_a_consulta_nao_e_sobrescrito(?string $agenda, ?string $push): void
    {
        $stale = Contact::factory()->create(['wa_id' => self::PHONE, 'name' => null]);
        Contact::query()->whereKey($stale->id)->update(['name' => 'Ana Souza', 'name_source' => 'google']);
        $this->waha($agenda, $push);

        $this->fill($stale);

        $this->assertSame(['Ana Souza', 'google'], [$stale->fresh()?->name, $stale->fresh()?->name_source]);
    }

    public function test_agenda_do_celular_nao_troca_nome_do_google(): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::PHONE, 'name' => 'Ana Souza', 'name_source' => 'google']);
        $this->waha('Maria da Loja', 'Maria');

        $this->fill($contact);

        $this->assertSame('Ana Souza', $contact->fresh()?->name);
        Http::assertNothingSent();
    }

    public function test_nome_do_google_nao_enfileira_a_consulta(): void
    {
        Queue::fake();

        app(FillContactName::class)->queueFor(Contact::factory()->create(['name_source' => 'google']), $this->channel);

        $this->assertNothingPushedExceptBroadcasts();
    }

    public function test_contato_so_lid_consulta_pelo_lid(): void
    {
        $contact = Contact::factory()->create(['wa_id' => null, 'lid' => '98765@lid', 'name' => null]);
        $this->waha('Maria da Loja', null);

        $this->fill($contact);

        Http::assertSent(fn ($request): bool => str_contains(urldecode($request->url()), 'contactId=98765@lid'));
        $this->assertSame('Maria da Loja', $contact->fresh()?->name);
    }

    public function test_enfileira_uma_vez_por_dia_e_so_sem_agenda_e_sem_edicao(): void
    {
        Queue::fake();
        $contact = Contact::factory()->create(['wa_id' => self::PHONE]);
        $service = app(FillContactName::class);

        $service->queueFor($contact, $this->channel);
        $service->queueFor($contact, $this->channel);
        $service->queueFor(Contact::factory()->edited()->create(['wa_id' => '5516981110000@c.us']), $this->channel);
        $service->queueFor(Contact::factory()->create(['wa_id' => '5516982220000@c.us', 'name_source' => 'agenda']), $this->channel);

        Queue::assertPushed(FillContactNameJob::class, 1);
    }

    public function test_erro_do_waha_no_job_nao_estoura_e_deixa_o_nome(): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::PHONE, 'name' => 'Maria']);
        Http::fake(['*/api/contacts*' => Http::response('boom', 500)]);

        (new FillContactNameJob($contact->id, $this->channel->id))->handle(app(FillContactName::class));

        $this->assertSame('Maria', $contact->fresh()?->name);
    }

    public function test_o_job_preenche_o_nome_do_contato_pelo_waha(): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::PHONE, 'name' => null]);
        $this->waha('Maria da Loja', null);

        (new FillContactNameJob($contact->id, $this->channel->id))->handle(app(FillContactName::class));

        $this->assertSame('Maria da Loja', $contact->fresh()?->name);
    }

    public function test_falha_do_waha_no_job_registra_contato_e_erro(): void
    {
        Log::spy();
        $contact = Contact::factory()->create(['wa_id' => self::PHONE, 'name' => 'Maria']);
        $this->mock(FillContactName::class)->shouldReceive('__invoke')->andThrow(new RuntimeException('WAHA fora do ar'));

        (new FillContactNameJob($contact->id, $this->channel->id))->handle(app(FillContactName::class));

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === ['contato' => $contact->id, 'erro' => 'WAHA fora do ar']);
    }

    /** @return array<string, array{bool, bool}> */
    public static function ladoApagado(): array
    {
        return ['contato fundido antes do job' => [false, true], 'canal apagado antes do job' => [true, false]];
    }

    #[DataProvider('ladoApagado')]
    public function test_contato_ou_canal_que_sumiu_nao_consulta_o_waha_nem_registra_falha(bool $contatoExiste, bool $canalExiste): void
    {
        Http::fake();
        Log::spy();
        $contact = Contact::factory()->create(['wa_id' => self::PHONE, 'name' => 'Maria']);

        (new FillContactNameJob($contatoExiste ? $contact->id : 0, $canalExiste ? $this->channel->id : 0))->handle(app(FillContactName::class));

        Http::assertNothingSent();
        Log::shouldNotHaveReceived('warning');
        $this->assertSame('Maria', $contact->fresh()?->name);
    }

    public function test_preencher_o_nome_avisa_as_telas(): void
    {
        $agenda = Contact::factory()->create(['wa_id' => self::PHONE, 'name' => null]);
        $this->waha('Maria da Loja', null);
        Event::fake([ContactUpdated::class]);

        $this->fill($agenda);

        Event::assertDispatchedTimes(ContactUpdated::class, 1);
        Event::assertDispatched(ContactUpdated::class, fn (ContactUpdated $e) => $e->contactId === $agenda->id);

        $push = Contact::factory()->create(['wa_id' => '5516981110000@c.us', 'name' => null]);
        $this->waha(null, 'Maria');
        Event::fake([ContactUpdated::class]);

        $this->fill($push);

        Event::assertDispatched(ContactUpdated::class, fn (ContactUpdated $e) => $e->contactId === $push->id);
    }

    public function test_nada_a_preencher_nao_avisa(): void
    {
        $editado = Contact::factory()->create(['wa_id' => self::PHONE, 'edited_at' => now()]);
        $comNome = Contact::factory()->create(['wa_id' => '5516981110000@c.us', 'name' => 'Já tinha', 'name_source' => 'google']);
        $this->waha('Maria da Loja', 'Maria');
        Event::fake([ContactUpdated::class]);

        $this->fill($editado);
        $this->fill($comNome);

        Event::assertNotDispatched(ContactUpdated::class);
    }

    public function test_contato_com_telefone_e_lid_consulta_pelo_telefone(): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::PHONE, 'lid' => '98765@lid', 'name' => null]);
        $this->waha('Maria da Loja', null);

        $this->fill($contact);

        Http::assertSent(fn ($request): bool => str_contains(urldecode($request->url()), 'contactId='.self::PHONE));
    }

    /** @return array<string, array{?string, ?string, ?string}> */
    public static function semNadaParaGravar(): array
    {
        return [
            'WAHA sem nenhum nome' => [null, null, null],
            'só push, contato já com nome' => [null, 'Maria', 'Já tinha'],
        ];
    }

    #[DataProvider('semNadaParaGravar')]
    public function test_consulta_que_nao_grava_nada_nao_avisa_as_telas(?string $agenda, ?string $push, ?string $nome): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::PHONE, 'name' => $nome]);
        $this->waha($agenda, $push);
        Event::fake([ContactUpdated::class]);

        $this->fill($contact);

        Event::assertNotDispatched(ContactUpdated::class);
        $this->assertSame($nome, $contact->fresh()?->name);
    }

    public function test_push_name_preenche_nome_vazio(): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::PHONE, 'name' => '']);
        $this->waha(null, 'Maria');

        $this->fill($contact);

        $this->assertSame('Maria', $contact->fresh()?->name);
    }

    public function test_a_consulta_do_dia_fica_marcada_para_o_contato(): void
    {
        Queue::fake();
        $contact = Contact::factory()->create(['wa_id' => self::PHONE]);

        app(FillContactName::class)->queueFor($contact, $this->channel);

        $this->assertTrue(Cache::has('contact-name:'.$contact->id));
    }
}
