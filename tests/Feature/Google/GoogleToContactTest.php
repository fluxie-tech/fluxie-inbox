<?php

namespace Tests\Feature\Google;

use App\Events\ContactUpdated;
use App\Models\Contact;
use App\Services\Google\GoogleAgenda;
use App\Services\Google\GooglePerson;
use App\Services\Google\GoogleToContact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

use function array_map;
use function mb_strlen;
use function range;
use function str_repeat;

class GoogleToContactTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '5516997524950@c.us';

    /** @param  list<array{value: string, type?: string}>  $phones */
    private function person(GoogleAgenda $agenda = new GoogleAgenda, array $phones = []): GooglePerson
    {
        return new GooglePerson('people/c1', 'etag', [], [], ['CONTACT'], 'c1', $phones, $agenda);
    }

    private function apply(Contact $contact, GooglePerson $person, bool $overwrite = false): void
    {
        app(GoogleToContact::class)->apply($contact, $person, $overwrite);
    }

    public function test_automatico_troca_push_name_e_nome_de_agenda_e_marca_google(): void
    {
        $push = Contact::factory()->create(['name' => 'Mari 😎']);
        $agenda = Contact::factory()->create(['name' => 'Maria da Loja', 'name_source' => 'agenda']);

        $this->apply($push, $this->person(new GoogleAgenda(name: 'Ana Souza')));
        $this->apply($agenda, $this->person(new GoogleAgenda(name: 'Ana Souza')));

        $this->assertSame(['Ana Souza', 'google'], [$push->fresh()?->name, $push->fresh()?->name_source]);
        $this->assertSame(['Ana Souza', 'google'], [$agenda->fresh()?->name, $agenda->fresh()?->name_source]);
    }

    public function test_automatico_nao_troca_nome_editado(): void
    {
        $contact = Contact::factory()->edited()->create(['name' => 'Do atendente']);

        $this->apply($contact, $this->person(new GoogleAgenda(name: 'Ana Souza')));

        $this->assertSame('Do atendente', $contact->fresh()?->name);
        $this->assertNull($contact->fresh()?->name_source);
    }

    public function test_automatico_preenche_so_os_vazios(): void
    {
        $contact = Contact::factory()->create(['email' => 'meu@app.com', 'company' => null]);
        $agenda = new GoogleAgenda(email: 'g@google.com', company: 'Metal SA', jobTitle: 'Dona', address: 'Rua A, 1', notes: 'VIP', birthday: ['year' => 1990, 'month' => 5, 'day' => 17], urls: ['https://metal.com']);

        $this->apply($contact, $this->person($agenda));

        $fresh = $contact->fresh();
        $this->assertSame('meu@app.com', $fresh?->email);
        $this->assertSame(['Metal SA', 'Dona', 'Rua A, 1', 'VIP', '1990-05-17', ['https://metal.com']], [$fresh?->company, $fresh?->job_title, $fresh?->address, $fresh?->notes, $fresh?->birthday?->toDateString(), $fresh?->urls]);
        $this->assertNotNull($fresh?->google_pulled_at);
    }

    public function test_segundo_telefone_pula_o_numero_do_whatsapp(): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::PHONE]);

        $this->apply($contact, $this->person(phones: [['value' => '(16) 99752-4950'], ['value' => '(16) 3333-4444', 'type' => 'work']]));

        $this->assertSame('(16) 3333-4444', $contact->fresh()?->phone2);
    }

    public function test_botao_troca_tudo_inclusive_editado_e_valor_nulo_nao_apaga(): void
    {
        $contact = Contact::factory()->edited()->create(['name' => 'Do atendente', 'email' => 'meu@app.com', 'company' => 'Minha']);

        $this->apply($contact, $this->person(new GoogleAgenda(name: 'Ana Souza', email: 'g@google.com')), true);

        $fresh = $contact->fresh();
        $this->assertSame(['Ana Souza', 'google', 'g@google.com', 'Minha'], [$fresh?->name, $fresh?->name_source, $fresh?->email, $fresh?->company]);
    }

    public function test_valor_invalido_e_ignorado_e_nome_longo_e_cortado(): void
    {
        $contact = Contact::factory()->create();

        $this->apply($contact, $this->person(new GoogleAgenda(name: str_repeat('a', 200), email: 'nao-e-email', company: 'Metal', urls: ['ftp://x.com'])));

        $fresh = $contact->fresh();
        $this->assertSame(120, mb_strlen((string) $fresh?->name));
        $this->assertNull($fresh?->email);
        $this->assertNull($fresh?->urls);
        $this->assertSame('Metal', $fresh?->company);
    }

    public function test_contato_em_dia_continua_em_dia(): void
    {
        $contact = Contact::factory()->edited()->create(['wa_id' => self::PHONE]);
        $past = now()->subMinutes(10)->startOfSecond();
        Contact::query()->whereKey($contact->id)->toBase()->update(['google_synced_at' => $past, 'updated_at' => $past]);

        $this->apply($contact->fresh() ?? $contact, $this->person(new GoogleAgenda(name: 'Ana Souza')), true);

        $fresh = $contact->fresh();
        $this->assertTrue($fresh?->google_synced_at?->gt($past));
        $this->assertEquals($fresh?->google_synced_at, $fresh?->updated_at);
        $this->assertSame(0, Contact::query()->pendingGoogle()->count());
    }

    public function test_contato_editado_pendente_continua_pendente(): void
    {
        $contact = Contact::factory()->edited()->create(['wa_id' => self::PHONE]);
        $synced = now()->subMinutes(10)->startOfSecond();
        Contact::query()->whereKey($contact->id)->toBase()->update(['google_synced_at' => $synced, 'updated_at' => now()->subMinutes(5)]);

        $this->apply($contact->fresh() ?? $contact, $this->person(new GoogleAgenda(company: 'Metal')));

        $this->assertEquals($synced, $contact->fresh()?->google_synced_at);
        $this->assertTrue(Contact::query()->pendingGoogle()->whereKey($contact->id)->exists());
    }

    public function test_urls_invalida_nao_derruba_as_boas(): void
    {
        $contact = Contact::factory()->create();

        $this->apply($contact, $this->person(new GoogleAgenda(urls: ['ftp://x.com', ' https://a.com ', 'https://b.com'])));

        $this->assertSame(['https://a.com', 'https://b.com'], $contact->fresh()?->urls);
    }

    public function test_urls_limitadas_a_cinco(): void
    {
        $contact = Contact::factory()->create();

        $this->apply($contact, $this->person(new GoogleAgenda(urls: array_map(fn (int $i): string => "https://s{$i}.com", range(1, 7)))));

        $this->assertCount(5, $contact->fresh()?->urls ?? []);
    }

    public function test_segundo_telefone_pula_entrada_sem_numero_util(): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::PHONE]);

        $this->apply($contact, $this->person(phones: [['value' => 'ramal 12'], ['value' => '(16) 3333-4444']]));

        $this->assertSame('(16) 3333-4444', $contact->fresh()?->phone2);
    }

    public function test_botao_substitui_segundo_telefone_e_aniversario(): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::PHONE, 'phone2' => '(11) 1111-1111', 'birthday' => '1980-01-01']);

        $this->apply($contact, $this->person(new GoogleAgenda(birthday: ['year' => 1990, 'month' => 5, 'day' => 17]), [['value' => '(16) 3333-4444']]), true);

        $this->assertSame(['(16) 3333-4444', '1990-05-17'], [$contact->fresh()?->phone2, $contact->fresh()?->birthday?->toDateString()]);
    }

    public function test_edicao_gravada_por_fora_antes_do_apply_protege_o_nome(): void
    {
        $contact = Contact::factory()->create(['name' => 'Mari']);
        Contact::query()->whereKey($contact->id)->toBase()->update(['edited_at' => now(), 'name' => 'Do atendente']);

        $this->apply($contact, $this->person(new GoogleAgenda(name: 'Ana Souza')));

        $this->assertSame('Do atendente', $contact->fresh()?->name);
    }

    public function test_diff_nao_grava(): void
    {
        $contact = Contact::factory()->create(['name' => 'Mari']);

        $changes = app(GoogleToContact::class)->diff($contact, $this->person(new GoogleAgenda(name: 'Ana Souza')), false);

        $this->assertSame(['name' => ['Mari', 'Ana Souza']], $changes);
        $this->assertSame('Mari', $contact->fresh()?->name);
        $this->assertNull($contact->fresh()?->google_pulled_at);
    }

    public function test_pull_que_muda_o_nome_avisa_as_telas_e_sem_mudanca_nao(): void
    {
        $contact = Contact::factory()->create(['name' => 'Antes']);
        Event::fake([ContactUpdated::class]);

        $this->apply($contact, $this->person(new GoogleAgenda(name: 'Ana Souza')));

        Event::assertDispatchedTimes(ContactUpdated::class, 1);
        Event::assertDispatched(ContactUpdated::class, fn (ContactUpdated $e) => $e->contactId === $contact->id);

        Event::fake([ContactUpdated::class]);
        $this->apply($contact, $this->person(new GoogleAgenda(name: 'Ana Souza')));

        Event::assertNotDispatched(ContactUpdated::class);
    }
}
