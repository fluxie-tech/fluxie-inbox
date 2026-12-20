<?php

namespace Tests\Unit;

use App\Services\Inbox\Mp4Size;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function chr;
use function file_put_contents;
use function implode;
use function pack;
use function str_repeat;
use function strlen;
use function substr;
use function substr_replace;
use function sys_get_temp_dir;
use function tempnam;
use function uniqid;
use function unlink;

/**
 * Os arquivos são montados byte a byte aqui. O enchimento é sempre diferente de zero (0xAB) para que uma leitura deslocada veja outro
 * valor. Com o Laravel no ar, o aviso do unpack() vira ErrorException: é assim que a produção o vê.
 */
class Mp4SizeTest extends TestCase
{
    private const UPRIGHT = [0x00010000, 0x1111, 0x2222, 0x3333, 0x00010000, 0x4444, 0x5555, 0x6666, 0x40000000];

    private const TURNED = [0, 0x00010000, 0x2222, 0xFFFF0000, 0, 0x4444, 0x5555, 0x6666, 0x40000000];

    private static function box(string $type, string $payload): string
    {
        return pack('N', 8 + strlen($payload)).$type.$payload;
    }

    /** Caixa com tamanho 1: o tamanho real (16 de cabeçalho mais os dados) vem em 64 bits depois do tipo. */
    private static function wideBox(string $type, string $payload): string
    {
        return pack('N', 1).$type.pack('J', 16 + strlen($payload)).$payload;
    }

    /**
     * Cabeçalho de faixa com a medida em ponto fixo 16.16 (com fração, que a leitura descarta) e a matriz de exibição.
     *
     * @param  list<int>  $matrix  a, b, u, c, d, v, x, y, w
     */
    private static function tkhd(int $width, int $height, array $matrix = self::UPRIGHT, int $version = 0, int $cut = 0): string
    {
        $lead = chr($version)."\x00\x00\x07".str_repeat("\xAB", ($version === 1 ? 52 : 40) - 4);

        $payload = $lead.pack('N9', ...$matrix).pack('N2', $width << 16 | 0x1234, $height << 16 | 0x1234);

        return self::box('tkhd', substr($payload, 0, strlen($payload) - $cut));
    }

    private static function trak(string $tkhd): string
    {
        return self::box('trak', $tkhd);
    }

    private static function video(int $width = 576, int $height = 1024): string
    {
        return self::trak(self::tkhd($width, $height));
    }

    private static function audio(): string
    {
        return self::trak(self::tkhd(0, 0));
    }

    private static function moov(string ...$children): string
    {
        return self::box('moov', self::box('mvhd', str_repeat("\xAB", 100)).implode('', $children));
    }

    private function measure(string $bytes): ?array
    {
        $path = tempnam(sys_get_temp_dir(), 'mp4');
        file_put_contents($path, $bytes);

        try {
            return Mp4Size::of($path);
        } finally {
            unlink($path);
        }
    }

    /** @return iterable<string, array{string, ?array{int, int}}> */
    public static function arquivos(): iterable
    {
        $ftyp = self::box('ftyp', 'mp42isom');
        $mdat = self::box('mdat', str_repeat("\xCD", 40));
        $moovPayload = self::box('mvhd', str_repeat("\xAB", 100)).self::audio().self::video();

        yield 'vertical' => [$ftyp.self::moov(self::video()).$mdat, [576, 1024]];
        yield 'faixa de áudio antes da de vídeo' => [self::moov(self::audio(), self::video(640, 360)), [640, 360]];
        yield 'tkhd versão 1' => [self::moov(self::trak(self::tkhd(720, 1280, version: 1))), [720, 1280]];
        yield 'duas faixas de vídeo: vale a primeira' => [self::moov(self::video(320, 240), self::video(640, 360)), [320, 240]];
        yield 'tkhd vazio antes do bom' => [self::moov(self::trak(self::box('tkhd', '')), self::video()), [576, 1024]];
        yield 'moov depois dos dados' => [$ftyp.$mdat.self::moov(self::video()), [576, 1024]];
        yield 'moov com tamanho 0 vai até o fim' => [$ftyp.pack('N', 0).'moov'.$moovPayload, [576, 1024]];
        yield 'moov de 64 bits' => [$ftyp.self::wideBox('moov', $moovPayload), [576, 1024]];
        yield 'caixa de 64 bits antes do moov' => [$ftyp.self::wideBox('mdat', str_repeat("\xCD", 9)).self::moov(self::video()), [576, 1024]];
        yield 'caixa de 64 bits só com o cabeçalho antes do moov' => [self::wideBox('free', '').self::moov(self::video()), [576, 1024]];
        yield 'caixa de 32 bits só com o cabeçalho antes do moov' => [self::box('free', '').self::moov(self::video()), [576, 1024]];
        yield 'moov com tamanho no teto de 16 MiB' => [$ftyp.pack('N', 16 * 1024 * 1024 + 8).'moov'.$moovPayload, [576, 1024]];

        yield 'girado 90 graus: a caixa troca os lados' => [self::moov(self::trak(self::tkhd(1024, 576, self::TURNED))), [576, 1024]];
        // a e d zerados, com bytes vizinhos diferentes de zero: só a leitura exata de a (0) e d (16) enxerga a rotação.
        yield 'girado com bytes vizinhos' => [self::moov(self::trak(self::tkhd(1024, 576, [0, 0x00010000, 0, 0xFF, 0, 0x80000000, 0, 0, 0x40000000]))), [576, 1024]];
        yield 'só a zerado' => [self::moov(self::trak(self::tkhd(1024, 576, [0, 0x00010000, 0, 0, 0x01000000, 0x4444, 0, 0, 1]))), [1024, 576]];
        yield 'só a zerado, d mínimo' => [self::moov(self::trak(self::tkhd(1024, 576, [0, 0x00010000, 0, 0, 1, 0, 0, 0, 1]))), [1024, 576]];
        yield 'só d zerado' => [self::moov(self::trak(self::tkhd(1024, 576, [1, 0, 0, 0, 0, 0, 0, 0, 1]))), [1024, 576]];
        yield 'girado, tkhd versão 1' => [self::moov(self::trak(self::tkhd(1024, 576, self::TURNED, 1))), [576, 1024]];

        yield 'largura zero' => [self::moov(self::trak(self::tkhd(0, 360))), null];
        yield 'altura zero' => [self::moov(self::trak(self::tkhd(640, 0))), null];
        yield 'só faixa de áudio' => [self::moov(self::audio()), null];
        yield 'tkhd sem o último byte (versão 0)' => [self::moov(self::trak(self::tkhd(640, 360, cut: 1))), null];
        yield 'tkhd sem o último byte (versão 1)' => [self::moov(self::trak(self::tkhd(640, 360, version: 1, cut: 1))), null];
        // Outra caixa logo depois: quem lê um byte a mais do tkhd completa a medida com o cabeçalho dela.
        yield 'tkhd sem o último byte e outra caixa depois' => [self::moov(self::trak(self::tkhd(640, 360, cut: 1).self::box('free', ''))), null];
        yield 'caixa vazia no moov antes da faixa' => [self::moov(self::box('free', ''), self::video()), [576, 1024]];

        yield 'moov sem faixas' => [self::box('moov', self::box('mvhd', str_repeat("\xAB", 100))), null];
        yield 'moov vazio (tamanho do cabeçalho)' => [$ftyp.pack('N', 8).'moov'.self::video(), null];
        yield 'moov menor que o cabeçalho' => [$ftyp.pack('N', 4).'moov'.self::video(), null];
        yield 'moov um byte acima do teto de 16 MiB' => [$ftyp.pack('N', 16 * 1024 * 1024 + 9).'moov'.$moovPayload, null];
        yield 'moov de 64 bits com tamanho negativo' => [$ftyp.pack('N', 1).'moov'.pack('J', -1).$moovPayload, null];
        yield 'faixa de vídeo fora do moov' => [self::moov(self::audio()).self::video(), null];
        yield 'faixa que declara mais do que o moov tem' => [
            self::moov(substr_replace(self::video(), pack('N', 108 + 10), 0, 4)).str_repeat("\xCD", 16),
            null,
        ];
        yield 'caixa menor que o cabeçalho antes do moov' => [pack('N', 4).'free'.self::moov(self::video()), null];
        yield 'caixa de 64 bits menor que o cabeçalho antes do moov' => [pack('N', 1).'free'.pack('J', 12).self::moov(self::video()), null];
        // O desalinhamento de 5 bytes leva a leitura teimosa a uma caixa moov que o arquivo certo não tem.
        yield 'caixa de 5 bytes antes do moov' => [pack('N', 5)."\x00\x00\x00\x00".chr(8 + strlen(self::moov(self::video())) - 8).'moov'.substr(self::moov(self::video()), 8), null];
        yield 'filho menor que o cabeçalho dentro do moov' => [
            self::box('moov', pack('N', 5)."\x00\x00\x00\x00".chr(strlen(self::video())).'trak'.substr(self::video(), 8)),
            null,
        ];
        yield 'filho de 7 bytes seguido de faixa' => [self::box('moov', pack('N', 7).'fre'.self::video()), null];
        yield 'filho de 7 bytes dentro do moov' => [self::box('moov', self::audio().pack('N', 7).'free'), null];
        yield 'filho que passa do fim do moov' => [self::box('moov', self::audio().pack('N', 9999).'trak'.substr(self::video(), 8)), null];
        yield 'moov truncado' => [substr($ftyp.self::moov(self::video()), 0, 60), null];
        yield 'só uma caixa sem moov' => [$ftyp, null];
    }

    /** @param  ?array{int, int}  $esperado */
    #[DataProvider('arquivos')]
    public function test_le_a_medida_de_exibicao_do_cabecalho_da_faixa(string $bytes, ?array $esperado): void
    {
        $this->assertSame($esperado, $this->measure($bytes));
    }

    /** @return array<string, array{string}> */
    public static function arquivosTortos(): array
    {
        $head = pack('N', 1).'free';

        return [
            'vazio' => [''],
            'cabeçalho cortado em 7 bytes' => ["\x00\x00\x00\x18ftyp"."\x00"],
            'cabeçalho de 8 bytes sem mais nada' => [self::box('free', '')],
            'caixa de 64 bits sem o tamanho' => [$head],
            'caixa de 64 bits com o tamanho cortado' => [$head.'abc'],
            'caixa de 64 bits com o tamanho cortado em 7 bytes' => [$head.'abcdefg'],
        ];
    }

    #[DataProvider('arquivosTortos')]
    public function test_arquivo_torto_ou_cortado_no_cabecalho_nao_tem_medida(string $bytes): void
    {
        $this->assertNull($this->measure($bytes));
    }

    public function test_arquivo_que_nao_existe_nao_tem_medida(): void
    {
        $this->assertNull(Mp4Size::of(sys_get_temp_dir().'/nao-existe-'.uniqid().'.mp4'));
    }
}
