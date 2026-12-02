<?php

namespace Tests\Feature\Google;

use App\Models\Contact;
use App\Services\Google\GoogleAgenda;
use App\Services\Google\GooglePerson;
use App\Services\Google\GoogleToContact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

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
        $contact->forceFill(['google_synced_at' => now(), 'updated_at' => now()])->save();

        $this->apply($contact->fresh() ?? $contact, $this->person(new GoogleAgenda(name: 'Ana Souza')), true);

        $this->assertSame(0, Contact::query()->pendingGoogle()->count());
    }

    public function test_contato_editado_pendente_continua_pendente(): void
    {
        $contact = Contact::factory()->edited()->create(['wa_id' => self::PHONE]);
        $contact->forceFill(['google_synced_at' => now()->subMinutes(5), 'updated_at' => now()->subMinute()])->save();
        $synced = $contact->fresh()?->google_synced_at;

        $this->apply($contact->fresh() ?? $contact, $this->person(new GoogleAgenda(company: 'Metal')));

        $this->assertSame(1, Contact::query()->pendingGoogle()->count());
        $this->assertEquals($synced, $contact->fresh()?->google_synced_at);
    }

    public function test_diff_nao_grava(): void
    {
        $contact = Contact::factory()->create(['name' => 'Mari']);

        $changes = app(GoogleToContact::class)->diff($contact, $this->person(new GoogleAgenda(name: 'Ana Souza')), false);

        $this->assertSame(['name' => ['Mari', 'Ana Souza']], $changes);
        $this->assertSame('Mari', $contact->fresh()?->name);
        $this->assertNull($contact->fresh()?->google_pulled_at);
    }
}
