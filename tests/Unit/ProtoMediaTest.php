<?php

namespace Tests\Unit;

use App\Services\Inbox\ProtoMedia;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function array_fill;
use function chr;
use function count;
use function file_put_contents;
use function imagecreatetruecolor;
use function imagepng;
use function implode;
use function ob_get_clean;
use function ob_start;
use function pack;
use function range;
use function str_repeat;
use function strlen;
use function substr;
use function substr_replace;
use function sys_get_temp_dir;
use function tempnam;
use function uniqid;
use function unlink;

class ProtoMediaTest extends TestCase
{
    public function test_dimensions_le_camel_e_pascal_case_e_descarta_lado_invalido(): void
    {
        $this->assertSame([640, 480], ProtoMedia::dimensions(['imageMessage' => ['width' => 640, 'height' => 480]]));
        $this->assertSame([320, 240], ProtoMedia::dimensions(['VideoMessage' => ['Width' => 320, 'Height' => 240]]));
        $this->assertSame([null, null], ProtoMedia::dimensions(['stickerMessage' => ['width' => 0, 'height' => 512]]));
        $this->assertSame([null, null], ProtoMedia::dimensions('x'));
        $this->assertSame([null, null], ProtoMedia::dimensions([]));
    }

    /** @return iterable<string, array{mixed, mixed, array{?int, ?int}}> */
    public static function lados(): iterable
    {
        yield 'menor lado válido' => [1, 1, [1, 1]];
        yield 'maior lado válido' => [20000, 20000, [20000, 20000]];
        yield 'largura zero' => [0, 5, [null, null]];
        yield 'altura zero' => [5, 0, [null, null]];
        yield 'largura acima do limite' => [20001, 5, [null, null]];
        yield 'altura acima do limite' => [5, 20001, [null, null]];
        yield 'texto numérico, só a parte inteira' => ['640', '480.9', [640, 480]];
        yield 'não numérico' => ['abc', 5, [null, null]];
        yield 'sem altura' => [5, null, [null, null]];
    }

    /**
     * @param  array{?int, ?int}  $esperado
     */
    #[DataProvider('lados')]
    public function test_medida_so_vale_inteira_entre_1_e_20000(mixed $width, mixed $height, array $esperado): void
    {
        $this->assertSame($esperado, ProtoMedia::dimensions(['imageMessage' => ['width' => $width, 'height' => $height]]));
    }

    public function test_key_prefere_o_camel_case_ao_pascal_case(): void
    {
        $this->assertSame('camel', ProtoMedia::key(['audioMessage' => 'camel', 'AudioMessage' => 'pascal'], 'audioMessage'));
        $this->assertSame('pascal', ProtoMedia::key(['AudioMessage' => 'pascal'], 'audioMessage'));
        $this->assertNull(ProtoMedia::key(['outra' => 1], 'audioMessage'));
        $this->assertNull(ProtoMedia::key('texto', 'audioMessage'));
    }

    /** @return iterable<string, array{mixed, ?int}> */
    public static function tamanhos(): iterable
    {
        yield 'no próprio nó' => [['fileLength' => 1234], 1234];
        yield 'em PascalCase' => [['FileLength' => 77], 77];
        yield 'texto numérico' => [['fileLength' => '2048'], 2048];
        yield 'menor valor válido' => [['fileLength' => 1], 1];
        yield 'zero não vale' => [['fileLength' => 0], null];
        yield 'maior valor válido' => [['fileLength' => 1.0E+15], 1_000_000_000_000_000];
        yield 'acima do maior valor' => [['fileLength' => 2.0E+15], null];
        yield 'não numérico' => [['fileLength' => 'abc'], null];
        yield 'camelCase vale antes do PascalCase' => [['fileLength' => 5, 'FileLength' => 9], 5];
        yield 'inválido em camelCase cai para o PascalCase' => [['fileLength' => 0, 'FileLength' => 9], 9];
        yield 'dentro de outro nó' => [['videoMessage' => ['fileLength' => 55]], 55];
        yield 'o primeiro nó que tem' => [['a' => ['x' => 1], 'b' => ['fileLength' => 3], 'c' => ['fileLength' => 4]], 3];
        yield 'a mensagem citada não conta' => [['contextInfo' => ['fileLength' => 99]], null];
        yield 'a mensagem citada em PascalCase não conta' => [['ContextInfo' => ['fileLength' => 99]], null];
        yield 'depois da citada, o resto conta' => [['contextInfo' => ['fileLength' => 99], 'audioMessage' => ['fileLength' => 8]], 8];
        yield 'nó que não é lista' => ['texto', null];
        yield 'sem tamanho' => [['audioMessage' => ['seconds' => 3]], null];
        yield 'no quarto nível' => [self::fundo(4), 42];
        yield 'no quinto nível já não conta' => [self::fundo(5), null];
    }

    /** O tamanho (42) a `$niveis` níveis de profundidade da raiz. */
    private static function fundo(int $niveis): array
    {
        $node = ['fileLength' => 42];

        for ($i = 0; $i < $niveis; $i++) {
            $node = ['filho' => $node];
        }

        return $node;
    }

    #[DataProvider('tamanhos')]
    public function test_file_length_acha_o_tamanho_do_arquivo_da_mensagem(mixed $node, ?int $esperado): void
    {
        $this->assertSame($esperado, ProtoMedia::fileLength($node));
    }

    public function test_video_inexistente_fica_sem_medida(): void
    {
        $this->assertSame([null, null], ProtoMedia::videoFile(sys_get_temp_dir().'/nao-existe-'.uniqid().'.mp4'));
    }

    // ---- foto: o JPEG é montado byte a byte (SOI, SOF0 de 40x30 e os segmentos de cada caso) ----

    private static function jpeg(string ...$segments): string
    {
        $sof = "\xFF\xC0".pack('n', 11)."\x08".pack('n', 30).pack('n', 40)."\x01\x01\x11\x00";

        return "\xFF\xD8".$sof.implode('', $segments);
    }

    private static function segment(int $marker, string $payload): string
    {
        return "\xFF".chr($marker).pack('n', 2 + strlen($payload)).$payload;
    }

    private static function app1(string $tiff): string
    {
        return self::segment(0xE1, "Exif\x00\x00".$tiff);
    }

    /**
     * TIFF com as entradas dadas (tag, valor), o IFD0 em `$ifd` e enchimento diferente de zero entre o cabeçalho e o IFD.
     *
     * @param  list<array{int, int}>  $entries
     */
    private static function tiff(string $order, array $entries, int $ifd = 8, int $magic = 42, int $high = 0, ?int $count = null): string
    {
        $little = $order === 'II';
        $u16 = fn (int $n): string => pack($little ? 'v' : 'n', $n);
        $u32 = fn (int $n): string => pack($little ? 'V' : 'N', $n);
        $body = $u16($count ?? count($entries));

        foreach ($entries as [$tag, $value]) {
            $body .= $u16($tag).$u16(3).$u32(1).$u16($value).$u16(0x0102);
        }

        return $order.$u16($magic).($little ? $u16($ifd).$u16($high) : $u16($high).$u16($ifd)).str_repeat("\xCC", $ifd - 8).$body.$u32(0);
    }

    /** @return array{?int, ?int} */
    private function medir(string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'dim');
        file_put_contents($path, $bytes);

        try {
            return ProtoMedia::imageFile($path);
        } finally {
            unlink($path);
        }
    }

    private const CRUA = [40, 30];

    private const GIRADA = [30, 40];

    /** @return iterable<string, array{string, array{int, int}}> */
    public static function fotos(): iterable
    {
        foreach (['II', 'MM'] as $order) {
            foreach (range(1, 9) as $orientation) {
                yield "orientação {$orientation} ({$order})" => [self::jpeg(self::app1(self::tiff($order, [[0x0112, $orientation]]))), $orientation >= 5 && $orientation <= 8 ? self::GIRADA : self::CRUA];
            }

            yield "IFD0 depois de enchimento ({$order})" => [self::jpeg(self::app1(self::tiff($order, [[0x0112, 6]], ifd: 20))), self::GIRADA];
            yield "orientação na segunda entrada ({$order})" => [self::jpeg(self::app1(self::tiff($order, [[0x010F, 3], [0x0112, 6]]))), self::GIRADA];
            yield "entrada de outra tag com valor girado, orientação normal ({$order})" => [self::jpeg(self::app1(self::tiff($order, [[0x010F, 6], [0x0112, 1]]))), self::CRUA];
            yield "tag vizinha da orientação ({$order})" => [self::jpeg(self::app1(self::tiff($order, [[0x0111, 6], [0x0113, 6]]))), self::CRUA];
            yield "sem a tag de orientação ({$order})" => [self::jpeg(self::app1(self::tiff($order, [[0x010F, 6]]))), self::CRUA];
            yield "sem entradas ({$order})" => [self::jpeg(self::app1(self::tiff($order, []))), self::CRUA];
            yield "número mágico diferente de 42 ({$order})" => [self::jpeg(self::app1(self::tiff($order, [[0x0112, 6]], magic: 43))), self::CRUA];
            yield "offset do IFD0 com a parte alta ({$order})" => [self::jpeg(self::app1(self::tiff($order, [[0x0112, 6]], high: 1))), self::CRUA];

            // A contagem só é lida até a 64ª entrada.
            $decoys = array_fill(0, 63, [0x010F, 3]);
            yield "orientação na 64ª entrada ({$order})" => [self::jpeg(self::app1(self::tiff($order, [...$decoys, [0x0112, 6]]))), self::GIRADA];
            yield "orientação na 65ª entrada ({$order})" => [self::jpeg(self::app1(self::tiff($order, [...$decoys, [0x010F, 3], [0x0112, 6]], count: 65))), self::CRUA];
            yield "contagem maior que as entradas ({$order})" => [self::jpeg(self::app1(self::tiff($order, [[0x0112, 6]], count: 500))), self::GIRADA];
        }

        // Ordem desconhecida: o cabeçalho é 'XX' mas o resto é um TIFF big-endian válido com orientação 6.
        yield 'ordem de bytes desconhecida' => [self::jpeg(self::app1('XX'.substr(self::tiff('MM', [[0x0112, 6]]), 2))), self::CRUA];

        // Entrada falsa logo antes do IFD (onde estaria a entrada -1): só vale a entrada real, com orientação 1.
        $fake = self::tiff('II', [[0x0112, 1]], ifd: 40);
        $fake = substr($fake, 0, 30)."\x12\x01".substr($fake, 32, 6)."\x06\x00".substr($fake, 40);
        yield 'entrada falsa antes do IFD' => [self::jpeg(self::app1($fake)), self::CRUA];

        // Segmentos antes do APP1.
        $exif = self::app1(self::tiff('II', [[0x0112, 6]]));
        yield 'JFIF antes do EXIF' => [self::jpeg(self::segment(0xE0, "JFIF\x00".str_repeat("\x01", 9)), $exif), self::GIRADA];
        yield 'comentário e JFIF antes do EXIF' => [self::jpeg(self::segment(0xFE, 'abc'), self::segment(0xE0, 'JFIF'), $exif), self::GIRADA];
        yield 'XMP (também APP1) antes do EXIF' => [self::jpeg(self::segment(0xE1, "http://ns.adobe.com/xap/1.0/\x00<x/>"), $exif), self::GIRADA];
        yield 'APP2 que começa com Exif' => [self::jpeg(self::segment(0xE2, "Exif\x00\x00".self::tiff('II', [[0x0112, 6]]))), self::CRUA];
        yield 'SOS encerra os metadados' => [self::jpeg(self::segment(0xDA, 'ab'), $exif), self::CRUA];
        yield 'sem EXIF' => [self::jpeg(self::segment(0xE0, 'JFIF')), self::CRUA];
        yield 'sem nenhum segmento depois do SOF' => [self::jpeg(), self::CRUA];
        yield 'marcador FF no último byte' => [self::jpeg("\xFF"), self::CRUA];
        yield 'lixo depois do SOF' => [self::jpeg("\x00\x01\x02"), self::CRUA];

        // O APP1 pode terminar exatamente no fim do arquivo; declarar um byte a mais que o arquivo tem é EXIF torto.
        yield 'APP1 que termina no fim do arquivo' => [self::jpeg($exif), self::GIRADA];
        yield 'APP1 que declara um byte a mais' => [self::jpeg(substr_replace($exif, pack('n', strlen($exif) - 2 + 1), 2, 2)), self::CRUA];
        yield 'APP1 que declara só o cabeçalho Exif' => [self::jpeg(self::segment(0xE1, "Exif\x00\x00").self::tiff('II', [[0x0112, 6]])), self::CRUA];
        yield 'APP1 que declara menos que o cabeçalho Exif' => [self::jpeg(substr_replace($exif, pack('n', 5), 2, 2)), self::CRUA];

        // TIFF cortado dentro do APP1 (e outro segmento depois, que um corte frouxo leria como continuação).
        $tiff = self::tiff('II', [[0x0112, 6]]);

        foreach ([22 => self::GIRADA, 21 => self::CRUA, 20 => self::CRUA, 19 => self::CRUA, 12 => self::CRUA, 10 => self::CRUA, 9 => self::CRUA, 8 => self::CRUA, 5 => self::CRUA, 3 => self::CRUA, 2 => self::CRUA, 0 => self::CRUA] as $keep => $expected) {
            yield "TIFF cortado em {$keep} bytes" => [self::jpeg(self::app1(substr($tiff, 0, $keep)), self::segment(0xFE, "\x00\x00\x00\x00\x00\x00")), $expected];
        }

        // O arquivo só é lido até 65536 bytes: o APP1 que termina ali vale, o que termina um byte depois não.
        foreach ([65536 => self::GIRADA, 65537 => self::CRUA] as $end => $expected) {
            $app1 = self::app1(self::tiff('II', [[0x0112, 6]]));
            $fill = $end - strlen(self::jpeg()) - strlen($app1) - 4;
            yield "APP1 que termina no byte {$end}" => [self::jpeg(self::segment(0xFE, str_repeat('a', $fill)), $app1).'zz', $expected];
        }
    }

    /**
     * @param  array{int, int}  $esperado
     */
    #[DataProvider('fotos')]
    public function test_foto_do_painel_respeita_a_orientacao_exif(string $bytes, array $esperado): void
    {
        $this->assertSame($esperado, $this->medir($bytes));
    }

    public function test_png_nao_tem_orientacao(): void
    {
        $image = imagecreatetruecolor(40, 30);
        ob_start();
        imagepng($image);

        $this->assertSame(self::CRUA, $this->medir((string) ob_get_clean()));
    }
}
