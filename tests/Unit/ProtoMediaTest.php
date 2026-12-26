<?php

namespace Tests\Unit;

use App\Services\Inbox\ProtoMedia;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function chr;
use function count;
use function file_put_contents;
use function implode;
use function pack;
use function str_repeat;
use function strlen;
use function substr;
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
        yield 'largura zero' => [0, 5, [null, null]];
        yield 'altura acima do limite' => [5, 20001, [null, null]];
        yield 'texto numérico, só a parte inteira' => ['640', '480.9', [640, 480]];
    }

    /**
     * @param  array{?int, ?int}  $esperado
     */
    #[DataProvider('lados')]
    public function test_medida_so_vale_inteira_entre_1_e_20000(mixed $width, mixed $height, array $esperado): void
    {
        $this->assertSame($esperado, ProtoMedia::dimensions(['imageMessage' => ['width' => $width, 'height' => $height]]));
    }

    /** @return iterable<string, array{mixed, ?int}> */
    public static function tamanhos(): iterable
    {
        yield 'em PascalCase' => [['FileLength' => 77], 77];
        yield 'texto numérico' => [['fileLength' => '2048'], 2048];
        yield 'zero não vale' => [['fileLength' => 0], null];
        yield 'dentro de outro nó' => [['videoMessage' => ['fileLength' => 55]], 55];
        yield 'a mensagem citada não conta' => [['contextInfo' => ['fileLength' => 99]], null];
        yield 'a mensagem citada em PascalCase não conta' => [['ContextInfo' => ['fileLength' => 99]], null];
        yield 'depois da citada, o resto conta' => [['contextInfo' => ['fileLength' => 99], 'audioMessage' => ['fileLength' => 8]], 8];
        yield 'nó que não é lista' => ['texto', null];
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
    private static function tiff(string $order, array $entries, int $ifd = 8, int $high = 0): string
    {
        $little = $order === 'II';
        $u16 = fn (int $n): string => pack($little ? 'v' : 'n', $n);
        $u32 = fn (int $n): string => pack($little ? 'V' : 'N', $n);
        $body = $u16(count($entries));

        foreach ($entries as [$tag, $value]) {
            $body .= $u16($tag).$u16(3).$u32(1).$u16($value).$u16(0x0102);
        }

        return $order.$u16(42).($little ? $u16($ifd).$u16($high) : $u16($high).$u16($ifd)).str_repeat("\xCC", $ifd - 8).$body.$u32(0);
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
        foreach ([1 => self::CRUA, 4 => self::CRUA, 5 => self::GIRADA, 6 => self::GIRADA, 7 => self::GIRADA, 8 => self::GIRADA] as $orientation => $esperado) {
            yield "orientação {$orientation}" => [self::jpeg(self::app1(self::tiff('II', [[0x0112, $orientation]]))), $esperado];
        }

        $exif = self::app1(self::tiff('II', [[0x0112, 6]]));
        yield 'big-endian' => [self::jpeg(self::app1(self::tiff('MM', [[0x0112, 6]]))), self::GIRADA];
        yield 'IFD0 depois de enchimento' => [self::jpeg(self::app1(self::tiff('II', [[0x0112, 6]], ifd: 20))), self::GIRADA];
        yield 'orientação na segunda entrada' => [self::jpeg(self::app1(self::tiff('II', [[0x010F, 3], [0x0112, 6]]))), self::GIRADA];
        yield 'sem a tag de orientação' => [self::jpeg(self::app1(self::tiff('II', [[0x010F, 6]]))), self::CRUA];
        yield 'offset do IFD0 com a parte alta' => [self::jpeg(self::app1(self::tiff('II', [[0x0112, 6]], high: 1))), self::CRUA];
        yield 'ordem de bytes desconhecida' => [self::jpeg(self::app1('XX'.substr(self::tiff('MM', [[0x0112, 6]]), 2))), self::CRUA];
        yield 'TIFF cortado' => [self::jpeg(self::app1(substr(self::tiff('II', [[0x0112, 6]]), 0, 9))), self::CRUA];
        yield 'JFIF antes do EXIF' => [self::jpeg(self::segment(0xE0, "JFIF\x00".str_repeat("\x01", 9)), $exif), self::GIRADA];
        yield 'XMP (também APP1) antes do EXIF' => [self::jpeg(self::segment(0xE1, "http://ns.adobe.com/xap/1.0/\x00<x/>"), $exif), self::GIRADA];
        yield 'SOS encerra os metadados' => [self::jpeg(self::segment(0xDA, 'ab'), $exif), self::CRUA];
        yield 'sem EXIF' => [self::jpeg(self::segment(0xE0, 'JFIF')), self::CRUA];
    }

    /**
     * @param  array{int, int}  $esperado
     */
    #[DataProvider('fotos')]
    public function test_foto_do_painel_respeita_a_orientacao_exif(string $bytes, array $esperado): void
    {
        $this->assertSame($esperado, $this->medir($bytes));
    }
}
