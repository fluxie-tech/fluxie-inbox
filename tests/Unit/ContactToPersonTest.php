<?php

namespace Tests\Unit;

use App\Models\Contact;
use App\Services\Google\ContactToPerson;
use App\Services\Google\GoogleAgenda;
use App\Services\Google\GooglePerson;
use App\Settings\GoogleSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

use function array_keys;
use function array_replace;
use function array_values;
use function hash;
use function json_encode;

class ContactToPersonTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function contact(array $attributes = []): Contact
    {
        return new Contact(array_replace(['wa_id' => '5516997524950@c.us', 'name' => 'Maria Silva', 'edited_at' => now()], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function map(array $attributes = []): array
    {
        return (new ContactToPerson)->map($this->contact($attributes));
    }

    private function google(GoogleAgenda $agenda = new GoogleAgenda, string ...$emails): GooglePerson
    {
        return new GooglePerson('people/c1', 'E1', ['+5516997524950'], array_values($emails), agenda: $agenda);
    }

    public function test_fields_to_send_tira_o_que_ja_e_igual_no_google_e_mantem_telefones_e_o_que_mudou(): void
    {
        $mapper = new ContactToPerson;
        $contact = $this->contact([
            'name' => 'Maria S.', 'email' => 'a@x.com', 'company' => 'Acme', 'job_title' => 'Gerente', 'address' => 'Rua A, 1',
            'notes' => 'nota', 'birthday' => '1990-05-10', 'urls' => ['https://a.com', 'https://b.com'],
        ]);
        $google = $this->google(new GoogleAgenda(
            name: 'Maria Silva', email: 'a@x.com', company: 'Acme', jobTitle: 'Gerente', address: 'Rua A, 1', addresses: ['Rua A, 1', 'Rua B, 2'],
            notes: 'nota', birthday: ['year' => 1990, 'month' => 5, 'day' => 10], urls: ['https://a.com', 'https://b.com', 'https://c.com'],
            entries: [
                'emailAddresses' => [['value' => 'a@x.com'], ['value' => 'b@x.com']],
                'organizations' => [['name' => 'Acme', 'title' => 'Gerente']],
                'addresses' => [['formattedValue' => 'Rua A, 1'], ['formattedValue' => 'Rua B, 2']],
                'urls' => [['value' => 'https://a.com'], ['value' => 'https://b.com'], ['value' => 'https://c.com']],
            ],
        ), 'a@x.com', 'b@x.com');

        $fields = $mapper->fieldsToSend($mapper->map($contact), $google);

        $this->assertSame(['names', 'phoneNumbers'], $fields);
    }

    public function test_fields_to_send_so_leva_o_que_o_app_tem_e_difere_e_nunca_limpa_campo_vazio(): void
    {
        $mapper = new ContactToPerson;
        $google = $this->google(new GoogleAgenda(email: 'a@x.com', company: 'Acme', entries: ['emailAddresses' => [['value' => 'a@x.com']], 'organizations' => [['name' => 'Acme']]]), 'a@x.com');
        $person = $mapper->map($this->contact(['email' => 'novo@x.com', 'company' => 'Acme']));

        $this->assertSame(['names', 'phoneNumbers', 'emailAddresses'], $mapper->fieldsToSend($person, $google));
        $this->assertSame(['names', 'phoneNumbers', 'emailAddresses', 'organizations'], $mapper->fieldsToSend($person));
    }

    public function test_perfil_completo(): void
    {
        $person = $this->map([
            'phone2' => '(16) 3333-4444',
            'email' => 'maria@silva.com.br',
            'company' => 'Silva Aços',
            'job_title' => 'Compras',
            'address' => "Rua A, 10\nCentro",
            'notes' => "Cliente antigo\nPaga em 28 dias",
            'birthday' => '1990-02-28',
            'urls' => ['https://silva.com.br'],
        ]);

        $this->assertSame([['unstructuredName' => 'Maria Silva']], $person['names']);
        $this->assertSame([['value' => '+5516997524950'], ['value' => '(16) 3333-4444']], $person['phoneNumbers']);
        $this->assertSame([['value' => 'maria@silva.com.br']], $person['emailAddresses']);
        $this->assertSame([['name' => 'Silva Aços', 'title' => 'Compras']], $person['organizations']);
        $this->assertSame([['formattedValue' => "Rua A, 10\nCentro"]], $person['addresses']);
        $this->assertSame([['value' => "Cliente antigo\nPaga em 28 dias", 'contentType' => 'TEXT_PLAIN']], $person['biographies']);
        $this->assertSame([['date' => ['year' => 1990, 'month' => 2, 'day' => 28]]], $person['birthdays']);
        $this->assertSame([['value' => 'https://silva.com.br']], $person['urls']);
    }

    public function test_campos_vazios_ficam_ausentes_e_apelido_nunca_vai(): void
    {
        $person = $this->map(['nickname' => 'Maria da chapa', 'company' => null, 'email' => '']);

        $this->assertSame(['names', 'phoneNumbers'], array_keys($person));
        $this->assertStringNotContainsString('chapa', (string) json_encode($person));
    }

    public function test_segundo_telefone_igual_ao_do_whatsapp_nao_repete(): void
    {
        $this->assertCount(1, $this->map(['phone2' => '+55 16 99752-4950'])['phoneNumbers']);
        $this->assertCount(1, $this->map(['phone2' => '16997524950'])['phoneNumbers']);
    }

    public function test_segundo_telefone_vai_sozinho_quando_o_contato_nao_tem_whatsapp(): void
    {
        $person = $this->map(['wa_id' => null, 'lid' => '1@lid', 'phone2' => '(16) 3333-4444']);

        $this->assertSame([['value' => '(16) 3333-4444']], $person['phoneNumbers']);
    }

    public function test_empresa_ou_cargo_sozinhos(): void
    {
        $this->assertSame([['name' => 'Silva']], $this->map(['company' => 'Silva'])['organizations']);
        $this->assertSame([['title' => 'Compras']], $this->map(['job_title' => 'Compras'])['organizations']);
    }

    public function test_texto_com_caractere_de_controle_e_descartado(): void
    {
        $person = $this->map(['name' => 'Maria', 'company' => "Ac\x00me", 'notes' => "ok\x07"]);

        $this->assertArrayNotHasKey('organizations', $person);
        $this->assertArrayNotHasKey('biographies', $person);
    }

    public function test_marca_de_direcao_e_removida_e_o_texto_segue(): void
    {
        $person = $this->map(['name' => "\u{202A}Maria\u{202E} Silva\u{200F}", 'company' => "\u{2066}Acme\u{2069}", 'email' => "a@b.com\u{200E}"]);

        $this->assertSame([['unstructuredName' => 'Maria Silva']], $person['names']);
        $this->assertSame([['name' => 'Acme']], $person['organizations']);
        $this->assertSame([['value' => 'a@b.com']], $person['emailAddresses']);
    }

    public function test_quebra_de_linha_so_vale_em_endereco_e_observacoes(): void
    {
        $person = $this->map(['name' => "Maria\nSilva", 'company' => "A\tB"]);

        $this->assertArrayNotHasKey('names', $person);
        $this->assertArrayNotHasKey('organizations', $person);
    }

    public function test_url_com_credencial_ou_esquema_invalido_e_descartada(): void
    {
        $person = $this->map(['urls' => ['https://u:p@x.com', 'ftp://x.com', 'javascript:alert(1)', 'https://ok.com', 'sem-esquema.com']]);

        $this->assertSame([['value' => 'https://ok.com']], $person['urls']);
    }

    public function test_so_um_nome_aniversario_e_biografia(): void
    {
        $person = $this->map(['birthday' => '1990-02-28', 'notes' => 'x']);

        $this->assertCount(1, $person['names']);
        $this->assertCount(1, $person['birthdays']);
        $this->assertCount(1, $person['biographies']);
    }

    public function test_hash_igual_para_o_mesmo_conteudo_em_qualquer_ordem(): void
    {
        $mapper = new ContactToPerson;

        $this->assertSame($mapper->hash(['b' => 1, 'a' => ['y' => 2, 'x' => 3]]), $mapper->hash(['a' => ['x' => 3, 'y' => 2], 'b' => 1]));
        $this->assertNotSame($mapper->hash(['a' => 1]), $mapper->hash(['a' => 2]));
    }

    public function test_elegibilidade(): void
    {
        $mapper = new ContactToPerson;

        $this->assertTrue($mapper->isEligible($this->contact()));
        $this->assertTrue($mapper->isEligible($this->contact(['wa_id' => null, 'lid' => '123@lid', 'email' => 'a@b.com'])));
        $this->assertFalse($mapper->isEligible($this->contact(['wa_id' => null, 'lid' => '123@lid'])), 'só LID e sem e-mail');
        $this->assertFalse($mapper->isEligible($this->contact(['edited_at' => null])), 'nunca editado');
    }

    public function test_automatico_so_e_elegivel_com_a_chave_ligada_e_enquanto_nao_espelhado(): void
    {
        $mapper = new ContactToPerson;
        $auto = $this->contact(['edited_at' => null]);
        $auto->forceFill(['google_auto_at' => now()]);

        $this->assertTrue($mapper->isAuto($auto));
        $this->assertFalse($mapper->isEligible($auto), 'chave desligada');

        GoogleSettings::setAutoCreate(true);
        $this->assertTrue($mapper->isEligible($auto));

        $auto->google_resource_name = 'people/c1';
        $this->assertFalse($mapper->isAuto($auto), 'já espelhado');
        $this->assertFalse($mapper->isEligible($auto));

        $this->assertFalse($mapper->isEligible($this->contact(['edited_at' => null, 'wa_id' => null, 'lid' => '1@lid'])->forceFill(['google_auto_at' => now()])), 'sem como ser achado');
    }

    public function test_fields_to_send_devolve_lista_mesmo_quando_o_primeiro_campo_sai(): void
    {
        $mapper = new ContactToPerson;
        $google = $this->google(new GoogleAgenda(name: 'Maria Silva'));

        $this->assertSame(['phoneNumbers'], $mapper->fieldsToSend($mapper->map($this->contact()), $google));
    }

    public function test_hash_nao_escapa_acento_nem_barra(): void
    {
        $this->assertSame(hash('sha256', '{"a":"ç/b"}'), (new ContactToPerson)->hash(['a' => 'ç/b']));
    }

    public function test_espacos_nas_pontas_saem_e_texto_so_de_espacos_some(): void
    {
        $person = $this->map(['name' => "  Maria Silva \n", 'company' => '   ', 'email' => ' a@b.com ']);

        $this->assertSame([['unstructuredName' => 'Maria Silva']], $person['names']);
        $this->assertSame([['value' => 'a@b.com']], $person['emailAddresses']);
        $this->assertArrayNotHasKey('organizations', $person);
    }

    public function test_sites_descarta_o_invalido_e_leva_todos_os_validos(): void
    {
        $person = $this->map(['urls' => ["https://a.com\x07", 'https://b.com', ' https://c.com ', 'https://d.com/x']]);

        $this->assertSame([['value' => 'https://b.com'], ['value' => 'https://c.com'], ['value' => 'https://d.com/x']], $person['urls']);
    }

    public function test_segundo_telefone_nunca_e_igual_ao_do_whatsapp_sem_whatsapp_e_texto_estranho_passa(): void
    {
        $this->assertSame([['value' => 'ramal 12']], $this->map(['wa_id' => null, 'lid' => '1@lid', 'phone2' => 'ramal 12'])['phoneNumbers']);
        $this->assertSame([['value' => '+5516997524950'], ['value' => '16 3333-4444']], $this->map(['phone2' => '16 3333-4444'])['phoneNumbers']);
        $this->assertSame([['value' => '+5516997524950'], ['value' => 'ramal 12']], $this->map(['phone2' => 'ramal 12'])['phoneNumbers']);
    }
}
