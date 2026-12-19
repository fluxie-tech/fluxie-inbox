<?php

namespace Tests\Feature\Contacts;

use App\Support\ContactFieldRules;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_combine;
use function array_flip;
use function array_intersect_key;
use function array_keys;
use function array_map;
use function explode;
use function range;
use function str_repeat;

class ContactFieldRulesTest extends TestCase
{
    /** @param  array<string, mixed>  $dados */
    private function passa(array $dados): bool
    {
        $regras = ContactFieldRules::all();
        $campos = array_intersect_key($regras, array_flip(array_map(fn (string $k): string => explode('.', $k)[0], array_keys($dados))));

        return Validator::make($dados, $campos + ['urls.*' => $regras['urls.*']])->passes();
    }

    /** @return array<string, array{string}> */
    public static function camposOpcionais(): array
    {
        return array_combine($campos = ['nickname', 'phone2', 'email', 'company', 'jobTitle', 'address', 'notes', 'birthday'], array_map(fn (string $c): array => [$c], $campos));
    }

    #[DataProvider('camposOpcionais')]
    public function test_campo_opcional_aceita_nulo(string $campo): void
    {
        $this->assertTrue($this->passa([$campo => null]));
    }

    public function test_nome_e_obrigatorio(): void
    {
        $this->assertFalse($this->passa(['name' => null]));
        $this->assertFalse($this->passa(['name' => '']));
        $this->assertFalse($this->passa(['name' => '   ']));
        $this->assertTrue($this->passa(['name' => 'Ana']));
    }

    public function test_texto_dos_campos_tem_tamanho_maximo_e_tipo(): void
    {
        $this->assertTrue($this->passa(['nickname' => str_repeat('a', 120)]));
        $this->assertFalse($this->passa(['nickname' => str_repeat('a', 121)]));
        $this->assertFalse($this->passa(['nickname' => 5]));
        $this->assertFalse($this->passa(['phone2' => str_repeat('1', 33)]));
        $this->assertFalse($this->passa(['company' => str_repeat('a', 121)]));
        $this->assertFalse($this->passa(['jobTitle' => str_repeat('a', 121)]));
        $this->assertFalse($this->passa(['address' => str_repeat('a', 501)]));
        $this->assertFalse($this->passa(['notes' => str_repeat('a', 4001)]));
        $this->assertTrue($this->passa(['notes' => str_repeat('a', 4000)]));
        $this->assertFalse($this->passa(['email' => 'sem-arroba']));
        $this->assertFalse($this->passa(['email' => 'a@'.str_repeat('b', 250).'.com']));
    }

    public function test_so_endereco_e_observacoes_aceitam_quebra_de_linha(): void
    {
        $this->assertTrue($this->passa(['address' => "Rua A\nCasa 2", 'notes' => "a\nb"]));
        $this->assertFalse($this->passa(['nickname' => "a\nb"]));
        $this->assertFalse($this->passa(['urls' => ["https://a.test/\n"]]));
    }

    public function test_aniversario_e_ano_mes_dia(): void
    {
        $this->assertTrue($this->passa(['birthday' => '1990-05-17']));
        $this->assertFalse($this->passa(['birthday' => '17/05/1990']));
    }

    public function test_urls_e_uma_lista_de_ate_cinco(): void
    {
        $url = fn (int $n): string => "https://site{$n}.test";

        $this->assertTrue($this->passa(['urls' => array_map($url, range(1, ContactFieldRules::MAX_URLS))]));
        $this->assertFalse($this->passa(['urls' => array_map($url, range(1, ContactFieldRules::MAX_URLS + 1))]));
        $this->assertFalse($this->passa(['urls' => 'https://a.test']));
        $this->assertFalse($this->passa(['urls' => 'ab']));
    }

    public function test_cada_endereco_da_lista_e_texto_curto_ou_vazio(): void
    {
        $this->assertTrue($this->passa(['urls' => [null]]));
        $this->assertFalse($this->passa(['urls' => [5]]));
        $this->assertFalse($this->passa(['urls' => ['https://a.test/'.str_repeat('a', 2048)]]));
    }

    /** @return array<string, array{string, bool}> */
    public static function enderecos(): array
    {
        return [
            'https comum' => ['https://a.test/x', true],
            'http comum' => ['http://a.test', true],
            'só espaços' => ['   ', true],
            'com espaços em volta' => ['  https://a.test  ', true],
            'sem protocolo' => ['a.test', false],
            'outro protocolo' => ['ftp://a.test', false],
            'sem host' => ['http:/caminho', false],
            'só com usuário' => ['http://ana@a.test', false],
            'com usuário e senha' => ['http://ana:segredo@a.test', false],
            'só com senha' => ['http://:segredo@a.test', false],
        ];
    }

    #[DataProvider('enderecos')]
    public function test_endereco_de_site(string $endereco, bool $vale): void
    {
        $this->assertSame($vale, $this->passa(['urls' => [$endereco]]));
    }

    public function test_a_mensagem_de_endereco_invalido(): void
    {
        $v = Validator::make(['urls' => ['a.test']], ['urls.*' => ContactFieldRules::all()['urls.*']]);

        $this->assertSame(['Endereço de site inválido: use http:// ou https:// e sem usuário e senha.'], $v->errors()->get('urls.0'));
    }
}
