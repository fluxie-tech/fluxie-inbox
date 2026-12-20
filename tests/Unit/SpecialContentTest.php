<?php

namespace Tests\Unit;

use App\Services\Inbox\IncomingMedia;
use App\Services\Inbox\SpecialContent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function mb_strlen;
use function str_repeat;

/** O que é conteúdo especial (visualização única, cartão de contato, localização) e o que segue o caminho normal. */
class SpecialContentTest extends TestCase
{
    private const CARD = "BEGIN:VCARD\r\nVERSION:3.0\r\nFN:Maria Souza\r\nTEL;type=CELL:+55 16 99999-0001\r\nEND:VCARD";

    /**
     * @param  array<string, mixed>  $data
     */
    private function classify(array $data, bool $hasMedia = false): ?array
    {
        return SpecialContent::classify($data, $hasMedia);
    }

    public function test_visualizacao_unica_guarda_so_o_tipo_do_arquivo_sem_espacos(): void
    {
        $special = $this->classify(['_data' => ['IsViewOnce' => true], 'media' => ['mimetype' => ' video/mp4 ; codecs=avc1']], true);

        $this->assertSame('view_once', $special['type'] ?? null);
        $this->assertSame('', $special['body'] ?? null);
        $this->assertEquals(new IncomingMedia(null, 'video/mp4', null), $special['media'] ?? null);
    }

    public function test_visualizacao_unica_sem_tipo_de_arquivo_fica_sem_mime(): void
    {
        $special = $this->classify(['_data' => ['IsViewOnceV2' => true]]);

        $this->assertEquals(new IncomingMedia(null, null, null), $special['media'] ?? null);
    }

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function conteudoQueSegueOCaminhoNormal(): array
    {
        $card = ['vCards' => [self::CARD]];
        $local = ['location' => ['latitude' => 1, 'longitude' => 2]];

        return [
            'mídia com cartão' => [$card, true],
            'mídia com localização' => [$local, true],
            'legenda com cartão' => [[...$card, 'body' => 'texto'], false],
            'legenda com localização' => [[...$local, 'body' => 'texto'], false],
            'mídia com legenda e cartão' => [[...$card, 'body' => 'texto'], true],
            'texto simples' => [['body' => 'oi'], false],
            'sem corpo e sem nada especial' => [['body' => ''], false],
            'corpo que não é texto' => [['body' => ['x']], false],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    #[DataProvider('conteudoQueSegueOCaminhoNormal')]
    public function test_o_que_tem_midia_ou_texto_nao_e_especial(array $data, bool $hasMedia): void
    {
        $this->assertNull($this->classify($data, $hasMedia));
    }

    public function test_corpo_vazio_com_cartao_ou_localizacao_e_especial(): void
    {
        $this->assertSame('contact', $this->classify(['body' => '', 'vCards' => [self::CARD]])['type'] ?? null);
        $this->assertSame('location', $this->classify(['body' => '', 'location' => ['latitude' => 1, 'longitude' => 2]])['type'] ?? null);
        $this->assertSame('contact', $this->classify(['vCards' => [self::CARD]])['type'] ?? null);
    }

    /** @return array<string, array{string, string}> */
    public static function cartoes(): array
    {
        return [
            'nome e telefone, com quebra de linha do Windows' => [self::CARD, 'Contato: Maria Souza (+55 16 99999-0001)'],
            'chaves em minúsculas' => ["begin:vcard\nfn:Ana\ntel:+55 11 90000-0002\nend:vcard", 'Contato: Ana (+55 11 90000-0002)'],
            'vários telefones, um deles de item agrupado' => ["FN:Beto\nTEL:+55 11 1\nitem1.TEL;type=CELL:+55 11 2", 'Contato: Beto (+55 11 1, +55 11 2)'],
            'sem telefone' => ["FN:Beto\nEND:VCARD", 'Contato: Beto'],
            'sem nome' => ["TEL:+55 11 3\nEND:VCARD", 'Contato: sem nome (+55 11 3)'],
            'nome só de espaços' => ["FN:   \nTEL:+55 11 3", 'Contato: sem nome (+55 11 3)'],
            'nome com espaços nas bordas' => ["FN:  Carla  \r\nTEL:  +55 11 4  \r\n", 'Contato: Carla (+55 11 4)'],
            'FN e TEL só valem no começo da linha' => ["NOTE:FN:Falso\nX-TEL:+55 11 5", 'Contato: sem nome'],
        ];
    }

    #[DataProvider('cartoes')]
    public function test_cartao_vira_uma_linha_de_contato(string $card, string $expected): void
    {
        $this->assertSame($expected, $this->classify(['vCards' => [$card]])['body'] ?? null);
    }

    public function test_varios_cartoes_viram_uma_linha_cada_e_o_que_nao_e_texto_e_ignorado(): void
    {
        $special = $this->classify(['vCards' => ['FN:A', 42, 'FN:B']]);

        $this->assertSame("Contato: A\nContato: B", $special['body'] ?? null);
    }

    public function test_cartao_sem_lista_de_cartoes_nao_e_contato(): void
    {
        $this->assertNull($this->classify(['vCards' => 'FN:A']));
        $this->assertNull($this->classify(['vCards' => []]));
    }

    public function test_resumo_dos_cartoes_para_em_mil_caracteres_com_reticencias(): void
    {
        $limit = fn (int $name): array => $this->classify(['vCards' => ['FN:'.str_repeat('x', $name)]]) ?? [];

        // "Contato: " tem 9 caracteres: com 991 do nome o resumo cabe inteiro; com 992 perde o último e ganha "…".
        $inteiro = $limit(991)['body'] ?? '';
        $this->assertSame(1000, mb_strlen($inteiro));
        $this->assertStringEndsWith('x', $inteiro);

        $cortado = $limit(992)['body'] ?? '';
        $this->assertSame(1001, mb_strlen($cortado));
        $this->assertStringEndsWith('x…', $cortado);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function localizacoesValidas(): array
    {
        return [
            'latitude e longitude' => [['latitude' => '-21.161800384521', 'longitude' => -47.795787811279], '-21.1618,-47.795788'],
            'lat e lng' => [['lat' => 10.5, 'lng' => '20'], '10.5,20'],
            'nomes do protocolo' => [['degreesLatitude' => 1.1234567, 'degreesLongitude' => 2.1234564], '1.123457,2.123456'],
            'latitude vence lat e o protocolo' => [['latitude' => 1, 'lat' => 2, 'degreesLatitude' => 3, 'longitude' => 4, 'lng' => 5, 'degreesLongitude' => 6], '1,4'],
            'lat vence o protocolo' => [['lat' => 2, 'degreesLatitude' => 3, 'lng' => 5, 'degreesLongitude' => 6], '2,5'],
            'limites da latitude e da longitude' => [['latitude' => 90, 'longitude' => 180], '90,180'],
            'limites negativos' => [['latitude' => -90, 'longitude' => -180], '-90,-180'],
        ];
    }

    /**
     * @param  array<string, mixed>  $location
     */
    #[DataProvider('localizacoesValidas')]
    public function test_localizacao_valida_vira_coordenadas(array $location, string $coordinates): void
    {
        $special = $this->classify(['location' => $location]);

        $this->assertSame('location', $special['type'] ?? null);
        $this->assertSame($coordinates, $special['body'] ?? null);
        $this->assertEquals(new IncomingMedia(null, null, null), $special['media'] ?? null);
    }

    /** @return array<string, array{mixed}> */
    public static function localizacoesInvalidas(): array
    {
        return [
            'latitude acima de 90' => [['latitude' => 90.0001, 'longitude' => 0]],
            'latitude abaixo de -90' => [['latitude' => -90.0001, 'longitude' => 0]],
            'longitude acima de 180' => [['latitude' => 0, 'longitude' => 180.0001]],
            'longitude abaixo de -180' => [['latitude' => 0, 'longitude' => -180.0001]],
            'as duas fora' => [['latitude' => 91, 'longitude' => 181]],
            'latitude que não é número' => [['latitude' => 'abc', 'longitude' => 10]],
            'longitude que não é número' => [['latitude' => 10, 'longitude' => 'abc']],
            'sem latitude' => [['longitude' => 10]],
            'sem longitude' => [['latitude' => 10]],
            'sem nada' => [[]],
            'texto no lugar da localização' => ['latitude'],
            'número no lugar da localização' => [10],
        ];
    }

    #[DataProvider('localizacoesInvalidas')]
    public function test_localizacao_invalida_nao_vira_conteudo_especial(mixed $location): void
    {
        $this->assertNull($this->classify(['location' => $location]));
    }

    public function test_localizacao_sem_o_campo_nao_e_especial(): void
    {
        $this->assertNull($this->classify(['body' => '']));
    }

    /** @return array<string, array{array<string, mixed>, ?string}> */
    public static function nomesDeLocal(): array
    {
        return [
            'nome' => [['name' => 'Praça'], 'Praça'],
            'endereço quando falta o nome' => [['address' => 'Rua A, 10'], 'Rua A, 10'],
            'o nome vence o endereço' => [['name' => 'Praça', 'address' => 'Rua A'], 'Praça'],
            'nome vazio' => [['name' => ''], null],
            'nome que não é texto' => [['name' => 123], null],
            'sem nome' => [[], null],
            'nome grande é cortado em 255' => [['name' => str_repeat('a', 300)], str_repeat('a', 255)],
        ];
    }

    /**
     * @param  array<string, mixed>  $label
     */
    #[DataProvider('nomesDeLocal')]
    public function test_nome_do_local(array $label, ?string $expected): void
    {
        $special = $this->classify(['location' => ['latitude' => 1, 'longitude' => 2, ...$label]]);

        $this->assertEquals(new IncomingMedia(null, null, null, $expected), $special['media'] ?? null);
    }
}
