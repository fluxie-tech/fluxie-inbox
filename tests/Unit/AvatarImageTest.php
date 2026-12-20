<?php

namespace Tests\Unit;

use App\Services\Media\AvatarImage;
use App\Services\Media\InvalidImage;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function getimagesizefromstring;
use function imagecolorallocate;
use function imagecreatetruecolor;
use function imagefill;
use function imagejpeg;
use function imagepng;
use function ob_get_clean;
use function ob_start;
use function pack;
use function str_repeat;
use function strlen;
use function substr;

class AvatarImageTest extends TestCase
{
    private static function pngBytes(): string
    {
        $image = imagecreatetruecolor(10, 10);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 30, 30));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function jpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    public function test_png_retangular_vira_webp_quadrado_do_tamanho_pedido(): void
    {
        $out = (new AvatarImage)->fromBinary($this->png(600, 300), 256);

        $info = getimagesizefromstring($out);
        $this->assertSame(256, $info[0]);
        $this->assertSame(256, $info[1]);
        $this->assertSame('image/webp', $info['mime']);
    }

    /** @return array<string, array{string}> */
    public static function invalidContents(): array
    {
        return [
            'png truncado' => [substr(self::pngBytes(), 0, 5)],
            'gif' => ["GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;"],
            'svg' => ['<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>'],
            'texto' => ['oi, sou texto'],
            'vazio' => [''],
        ];
    }

    #[DataProvider('invalidContents')]
    public function test_gif_svg_texto_e_vazio_sao_recusados(string $content): void
    {
        $this->expectException(InvalidImage::class);

        (new AvatarImage)->fromBinary($content, 256);
    }

    public function test_cabecalho_valido_com_corpo_corrompido_pede_outro_arquivo(): void
    {
        // Assinatura PNG e IHDR 40x40 válidos (o tipo e o tamanho passam), mas sem dados de imagem.
        $png = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 40, 40)."\x08\x02\x00\x00\x00".pack('N', 0).'lixo';

        try {
            (new AvatarImage)->fromBinary($png, 256);
            $this->fail('devia recusar a imagem');
        } catch (InvalidImage $e) {
            $this->assertSame('Não foi possível ler a imagem. Tente outro arquivo.', $e->getMessage());
        }
    }

    public function test_arquivo_acima_do_limite_e_recusado(): void
    {
        $this->expectException(InvalidImage::class);

        (new AvatarImage)->fromBinary($this->png(600, 300), 256, maxBytes: 100);
    }

    public function test_imagem_gigante_em_pixels_e_recusada_antes_de_decodificar(): void
    {
        $this->expectException(InvalidImage::class);

        (new AvatarImage)->fromBinary($this->png(5000, 5000), 256, maxBytes: 5_000_000);
    }

    public function test_limite_padrao_de_1_mb_vale_nos_dois_lados(): void
    {
        $png = $this->png(10, 10);
        $noLimite = $png.str_repeat("\0", 1_048_576 - strlen($png));

        $this->assertSame('image/webp', getimagesizefromstring((new AvatarImage)->fromBinary($noLimite, 64))['mime']);

        try {
            (new AvatarImage)->fromBinary($noLimite.'x', 64);
            $this->fail('devia recusar a imagem');
        } catch (InvalidImage $e) {
            $this->assertSame('A imagem é maior que o limite de 1 MB.', $e->getMessage());
        }
    }

    /** @return array<string, array{int, string}> */
    public static function limitMessages(): array
    {
        return [
            'meio mega' => [524_288, '0.5'],
            'um e pouco' => [1_310_719, '1.2'],
            'um e vinte e cinco' => [1_310_720, '1.3'],
            'um e vinte e cinco e um byte' => [1_310_721, '1.3'],
        ];
    }

    #[DataProvider('limitMessages')]
    public function test_a_mensagem_do_limite_mostra_os_megabytes_com_uma_casa(int $maxBytes, string $mb): void
    {
        try {
            (new AvatarImage)->fromBinary(str_repeat('a', $maxBytes + 1), 64, $maxBytes);
            $this->fail('devia recusar a imagem');
        } catch (InvalidImage $e) {
            $this->assertSame("A imagem é maior que o limite de {$mb} MB.", $e->getMessage());
        }
    }

    public function test_extensao_mente_mas_o_conteudo_vale(): void
    {
        $file = UploadedFile::fake()->createWithContent('foto.png', $this->jpeg(300, 200));

        $out = (new AvatarImage)->fromUpload($file, AvatarImage::SIZE_PERSON);

        $this->assertSame('image/webp', getimagesizefromstring($out)['mime']);
    }

    /** @return array<string, array{int, int, bool}> */
    public static function sides(): array
    {
        return [
            'largura 3000' => [3000, 10, true],
            'altura 3000' => [10, 3000, true],
            'largura 3001' => [3001, 10, false],
            'altura 3001' => [10, 3001, false],
        ];
    }

    #[DataProvider('sides')]
    public function test_lado_acima_de_3000_px_e_recusado_mas_3000_passa(int $width, int $height, bool $passes): void
    {
        $bytes = $this->png($width, $height);

        if ($passes) {
            $this->assertSame(256, getimagesizefromstring((new AvatarImage)->fromBinary($bytes, 256))[0]);

            return;
        }

        try {
            (new AvatarImage)->fromBinary($bytes, 256);
            $this->fail('devia recusar a imagem');
        } catch (InvalidImage $e) {
            $this->assertSame('A imagem é grande demais (máximo de 3000 pixels por lado).', $e->getMessage());
        }
    }
}
