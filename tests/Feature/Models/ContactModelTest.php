<?php

namespace Tests\Feature\Models;

use App\Models\Contact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function parse_url;
use function sha1;
use function strlen;
use function substr;

class ContactModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_foto_vai_pela_rota_com_a_versao_de_10_caracteres_da_url(): void
    {
        $url = 'https://cdn.test/foto.jpg';
        $contact = Contact::factory()->create(['avatar_url' => $url]);

        $this->assertSame(route('avatar', ['contacts', $contact->id, 'v' => substr(sha1($url), 0, 10)]), $contact->avatarUrl());
        $this->assertSame(10, strlen(substr((string) parse_url((string) $contact->avatarUrl(), PHP_URL_QUERY), 2)));
        $this->assertNull(Contact::factory()->create(['avatar_url' => null])->avatarUrl());
    }

    public function test_edicao_no_mesmo_segundo_do_envio_ao_google_fica_1s_a_frente(): void
    {
        $this->travelTo(now()->startOfSecond());
        $contact = Contact::factory()->create(['google_synced_at' => now()]);

        $contact->update(['notes' => 'editado']);

        $this->assertEquals(now()->addSecond(), $contact->fresh()?->updated_at);
    }

    public function test_edicao_depois_do_segundo_do_envio_nao_e_empurrada(): void
    {
        $this->travelTo(now()->startOfSecond());
        $contact = Contact::factory()->create(['google_synced_at' => now()->subSeconds(5)]);

        $contact->update(['notes' => 'editado']);

        $this->assertEquals(now(), $contact->fresh()?->updated_at);
    }

    public function test_o_proprio_envio_grava_os_dois_horarios_juntos(): void
    {
        $this->travelTo(now()->startOfSecond());
        $contact = Contact::factory()->create(['google_synced_at' => now()]);

        $contact->forceFill(['google_synced_at' => now(), 'updated_at' => now()])->save();

        $this->assertEquals(now(), $contact->fresh()?->updated_at);
    }

    public function test_busca_ignora_espacos_e_termo_vazio_traz_todos_inclusive_sem_nome(): void
    {
        $maria = Contact::factory()->create(['name' => 'Maria Souza']);
        $semNada = Contact::factory()->create(['name' => null, 'nickname' => null, 'email' => null, 'company' => null]);

        $this->assertSame([$maria->id], Contact::query()->search('  maria  ')->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$maria->id, $semNada->id], Contact::query()->search(" \n ")->pluck('id')->all());
    }

    /** @return array<string, array{array<string, string>, string, bool}> */
    public static function termosComAcento(): array
    {
        return [
            'nome, digitado sem acento' => [['name' => 'Jessé Pasqualin'], 'jesse', true],
            'nome, digitado com acento e salvo sem' => [['name' => 'Jesse Lima'], 'JESSÉ', true],
            'apelido' => [['nickname' => 'Conceição'], 'conceicao', true],
            'empresa' => [['company' => 'Construções São João'], 'sao joao', true],
            'porcento vale como texto' => [['name' => 'José 50% off'], 'jose 50%', true],
            'porcento não é curinga' => [['name' => 'José 50 off'], 'jose 50%', false],
            'sublinhado não é curinga' => [['name' => 'José'], 'jos_', false],
        ];
    }

    /** @param  array<string, string>  $campos */
    #[DataProvider('termosComAcento')]
    public function test_busca_ignora_acento_no_nome_apelido_e_empresa(array $campos, string $term, bool $found): void
    {
        $contact = Contact::factory()->create(['name' => 'Zed', 'nickname' => null, 'company' => null, 'email' => null, ...$campos]);

        $this->assertSame($found ? [$contact->id] : [], Contact::query()->search($term)->pluck('id')->all());
    }

    /** @return array<string, array{string, bool}> */
    public static function termosDeTelefone(): array
    {
        return [
            'telefone com máscara' => ['(55) 11 98765-4321', true],
            'três dígitos' => ['432', true],
            'dois dígitos' => ['43', false],
            'texto antes dos dígitos' => ['abc 987', false],
            'texto depois dos dígitos' => ['987 abc', false],
        ];
    }

    #[DataProvider('termosDeTelefone')]
    public function test_busca_por_telefone_so_quando_o_termo_parece_telefone(string $term, bool $found): void
    {
        $contact = Contact::factory()->create(['name' => 'Zed', 'wa_id' => '5511987654321@c.us']);

        $this->assertSame($found ? [$contact->id] : [], Contact::query()->search($term)->pluck('id')->all());
    }

    public function test_rotulo_tira_espacos_do_nome_e_cai_no_telefone_sem_nome(): void
    {
        $this->assertSame('Maria', (new Contact(['name' => "  Maria \n", 'wa_id' => '5511987654321@c.us']))->label());
        $this->assertSame((new Contact(['wa_id' => '5511987654321@c.us']))->phoneLabel(), (new Contact(['name' => '  ', 'wa_id' => '5511987654321@c.us']))->label());
    }

    public function test_chat_do_contato_e_o_wa_id_ou_o_lid(): void
    {
        $this->assertSame('5511@c.us', (new Contact(['wa_id' => '5511@c.us', 'lid' => '99@lid']))->chatId());
        $this->assertSame('99@lid', (new Contact(['lid' => '99@lid']))->chatId());
        $this->assertSame('', (new Contact)->chatId());
    }
}
