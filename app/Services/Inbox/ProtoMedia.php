<?php

namespace App\Services\Inbox;

use App\Support\BoundedInt;
use RuntimeException;
use Throwable;

use function file_get_contents;
use function getimagesize;
use function in_array;
use function is_array;
use function is_scalar;
use function min;
use function ord;
use function strlen;
use function substr;
use function ucfirst;

/** O que o proto cru do GOWS (`_data.Message`) diz sobre uma mídia quando o evento normalizado do WAHA não diz. */
final class ProtoMedia
{
    /**
     * Cópia HD de vídeo (tipo 5) ou foto (tipo 10): duplicata da mensagem normal, não conta nem como ignorada.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function isHdChild(array $data): bool
    {
        $message = data_get($data, '_data.Message');
        $association = self::key(self::key($message, 'messageContextInfo'), 'messageAssociation');
        $type = self::key($association, 'associationType');

        return is_scalar($type) && in_array((string) $type, ['5', '10'], true)
            && self::key(self::key($message, 'associatedChildMessage'), 'message') !== null;
    }

    /** O filho de um nó do proto, em camelCase ou PascalCase (o GOWS manda das duas formas). */
    public static function key(mixed $node, string $key): mixed
    {
        return is_array($node) ? ($node[$key] ?? $node[ucfirst($key)] ?? null) : null;
    }

    /**
     * Largura e altura (px) de foto, vídeo ou figurinha, do primeiro desses tipos presente; nulas fora de 1..20000.
     *
     * @return array{?int, ?int}
     */
    public static function dimensions(mixed $message): array
    {
        foreach (['imageMessage', 'videoMessage', 'stickerMessage'] as $kind) {
            $node = self::key($message, $kind);

            if (is_array($node)) {
                return self::pair(self::key($node, 'width'), self::key($node, 'height'));
            }
        }

        return [null, null];
    }

    /**
     * Largura e altura de exibição de um vídeo local (MP4/MOV) enviado pelo painel; nulas se não der para ler.
     *
     * @return array{?int, ?int}
     */
    public static function videoFile(string $path): array
    {
        $size = Mp4Size::of($path);

        return $size === null ? [null, null] : self::pair($size[0], $size[1]);
    }

    /**
     * Largura e altura de um arquivo de imagem local (o painel não tem proto); nulas se não der para ler.
     *
     * @return array{?int, ?int}
     */
    public static function imageFile(string $path): array
    {
        try {
            $size = getimagesize($path);
        } catch (Throwable) {
            $size = false; // imagem corrompida: sem medida, o envio segue
        }

        if ($size === false) {
            return [null, null];
        }

        try {
            $turned = $size[2] === IMAGETYPE_JPEG && self::exifTurned($path);
        } catch (Throwable) {
            $turned = false; // EXIF de ordem desconhecida ou arquivo ilegível: fica a medida crua
        }

        return $turned ? self::pair($size[1], $size[0]) : self::pair($size[0], $size[1]);
    }

    /**
     * Foto em pé do celular grava deitada com a orientação (tag 0x0112 do APP1/Exif) de 5 a 8, que giram 90 graus: o JPEG diz se a
     * caixa de exibição troca os lados. Lido à mão porque a imagem Docker não tem a extensão exif; falso se faltar ou se o dado
     * acabar antes do esperado (byte que falta lê como zero, e zero nunca chega a uma orientação).
     */
    private static function exifTurned(string $path): bool
    {
        $head = file_get_contents($path, length: 65536);
        $head = "{$head}";

        // Anda pelos segmentos (marcador FF xx, tamanho de 2 bytes) até achar o APP1 com "Exif"; o SOS (DA) encerra os metadados.
        for ($at = 2; ($head[$at] ?? '') === "\xFF" && ($head[$at + 1] ?? "\xDA") !== "\xDA"; $at += 2 + self::u16($head, 'n', $at + 2)) {
            if ($head[$at + 1] === "\xE1" && substr($head, $at + 4, 6) === "Exif\x00\x00") {
                $end = $at + 2 + self::u16($head, 'n', $at + 2);

                // Segmento que declara mais bytes do que o arquivo tem: EXIF torto, medida crua.
                return $end <= strlen($head) && self::tiffTurned(substr(substr($head, 0, $end), $at + 10));
            }
        }

        return false;
    }

    /** Inteiro de 16 bits em `$at` ('v' é little-endian, 'n' big-endian); o que passa do fim lê como zero. */
    private static function u16(string $data, string $format, int $at): int
    {
        $first = ord($data[$at] ?? "\x00");
        $second = ord($data[$at + 1] ?? "\x00");

        return $format === 'v' ? $second * 256 + $first : $first * 256 + $second;
    }

    /** A tag Orientation do primeiro IFD de um TIFF está entre 5 e 8? Falso se o cabeçalho ou a tag não estiverem lá. */
    private static function tiffTurned(string $tiff): bool
    {
        // Ordem desconhecida (nem II nem MM): lança e o imageFile deixa a medida crua.
        $short = match (substr($tiff, 0, 2)) {
            'II' => 'v',
            'MM' => 'n',
            default => throw new RuntimeException('ordem de bytes desconhecida'),
        };

        // Cabeçalho TIFF: ordem (2 bytes), número mágico 42 (2) e o offset do IFD0 (4), que não é sempre 8.
        if (self::u16($tiff, $short, 2) !== 42) {
            return false;
        }

        $first = self::u16($tiff, $short, 4);
        $second = self::u16($tiff, $short, 6);
        [$high, $ifd] = $short === 'v' ? [$second, $first] : [$first, $second];

        // O EXIF cabe em 64 KB: offset com a parte alta diferente de zero cai fora do dado.
        if ($high !== 0) {
            return false;
        }

        $count = self::u16($tiff, $short, $ifd);

        for ($i = 0; $i < min($count, 64); $i++) {
            $entry = substr($tiff, $ifd + 2 + 12 * $i, 12);

            if (strlen($entry) === 12 && self::u16($entry, $short, 0) === 0x0112) {
                return in_array(self::u16($entry, $short, 8), [5, 6, 7, 8], true);
            }
        }

        return false;
    }

    /**
     * Medida só vale inteira: um lado fora de 1..20000 ou não numérico descarta os dois.
     *
     * @return array{?int, ?int}
     */
    private static function pair(mixed $width, mixed $height): array
    {
        $w = self::pixels($width);
        $h = self::pixels($height);

        return $w === null || $h === null ? [null, null] : [$w, $h];
    }

    private static function pixels(mixed $value): ?int
    {
        return BoundedInt::from($value, 1, 20000);
    }

    /**
     * O tamanho do arquivo (`fileLength`, número ou texto, em qualquer tipo de mídia). A mensagem citada (`contextInfo`) tem o
     * tamanho dela, não o desta.
     */
    public static function fileLength(mixed $node, int $depth = 0): ?int
    {
        if (! is_array($node) || $depth > 4) {
            return null;
        }

        foreach (['fileLength', 'FileLength'] as $key) {
            $length = BoundedInt::from($node[$key] ?? null, 1, 1.0E+15);

            if ($length !== null) {
                return $length;
            }
        }

        foreach ($node as $key => $child) {
            $found = in_array($key, ['contextInfo', 'ContextInfo'], true) ? null : self::fileLength($child, $depth + 1);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
