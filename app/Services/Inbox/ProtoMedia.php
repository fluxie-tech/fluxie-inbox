<?php

namespace App\Services\Inbox;

use RuntimeException;
use Throwable;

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
    private static function key(mixed $node, string $key): mixed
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
            $node = is_array($message) ? ($message[$kind] ?? $message[ucfirst($kind)] ?? null) : null;

            if (is_array($node)) {
                return self::pair($node['width'] ?? $node['Width'] ?? null, $node['height'] ?? $node['Height'] ?? null);
            }
        }

        return [null, null];
    }

    /**
     * Onda (64 valores de 0 a 100) e duração (s) do áudio, do `audioMessage`; cada uma é nula se faltar ou for inválida (duração: parte inteira de 1 a 86400). Onda
     * toda igual (zerada ou constante) também é nula: o GOWS não calcula a onda do que foi gravado no painel.
     *
     * @return array{?list<int>, ?int}
     */
    public static function audio(mixed $message): array
    {
        $node = self::key($message, 'audioMessage');
        $seconds = self::key($node, 'seconds');
        $raw = self::key($node, 'waveform');
        $bytes = is_string($raw) ? base64_decode($raw, true) : false;
        $wave = $bytes === false || strlen($bytes) !== 64 ? [] : array_map('ord', str_split($bytes));
        $valid = count($wave) === 64 && max($wave) <= 100 && count(array_unique($wave)) > 1;

        return [$valid ? $wave : null, is_numeric($seconds) && (int) $seconds >= 1 && (int) $seconds <= 86400 ? (int) $seconds : null];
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
            $orientation = self::exifOrientation($path);
        } catch (Throwable) {
            $orientation = 0; // EXIF truncado ou torto: fica a medida crua
        }

        // Foto em pé do celular grava deitada com a orientação no EXIF (5 a 8 giram 90 graus): a caixa usa o lado já girado.
        return in_array($orientation, [5, 6, 7, 8], true) ? self::pair($size[1], $size[0]) : self::pair($size[0], $size[1]);
    }

    /**
     * Orientação (tag 0x0112) do APP1/Exif de um JPEG, lida à mão porque a imagem Docker não tem a extensão exif; 0 se faltar ou
     * qualquer leitura falhar.
     */
    private static function exifOrientation(string $path): int
    {
        $head = file_get_contents($path, false, null, 0, 65536);

        if ($head === false || ! str_starts_with($head, "\xFF\xD8")) {
            return 0;
        }

        // Anda pelos segmentos (marcador FF xx, tamanho de 2 bytes) até achar o APP1 com "Exif"; o SOS (DA) encerra os metadados.
        for ($at = 2; ($head[$at] ?? '') === "\xFF" && ($head[$at + 1] ?? "\xDA") !== "\xDA"; $at += 2 + self::u16($head, 'n', $at + 2)) {
            if ($head[$at + 1] === "\xE1" && substr($head, $at + 4, 6) === "Exif\x00\x00") {
                $length = self::u16($head, 'n', $at + 2);

                // Segmento menor que o cabeçalho "Exif" ou que declara mais bytes do que o arquivo tem: EXIF torto, medida crua.
                return $length < 8 || $at + 2 + $length > strlen($head) ? 0 : self::tiffOrientation(substr($head, $at + 10, $length - 8));
            }
        }

        return 0;
    }

    /** Inteiro de 16 bits em `$at`; lança se o dado acabou antes (quem chama trata como EXIF ilegível). */
    private static function u16(string $data, string $format, int $at): int
    {
        $bytes = substr($data, $at, 2);

        if (strlen($bytes) < 2) {
            throw new RuntimeException('leitura além do fim');
        }

        // 'v' é little-endian, 'n' big-endian.
        return $format === 'v' ? ord($bytes[1]) * 256 + ord($bytes[0]) : ord($bytes[0]) * 256 + ord($bytes[1]);
    }

    /** Lê a tag Orientation do primeiro IFD de um TIFF; 0 se o cabeçalho ou a tag não estiverem lá. */
    private static function tiffOrientation(string $tiff): int
    {
        $short = match (substr($tiff, 0, 2)) {
            'II' => 'v',
            'MM' => 'n',
            default => null,
        };

        // Cabeçalho TIFF: ordem (2 bytes), número mágico 42 (2) e o offset do IFD0 (4), que não é sempre 8.
        if ($short === null || self::u16($tiff, $short, 2) !== 42) {
            return 0;
        }

        $high = self::u16($tiff, $short, $short === 'v' ? 6 : 4);
        $low = self::u16($tiff, $short, $short === 'v' ? 4 : 6);
        $ifd = $high * 65536 + $low;
        $count = self::u16($tiff, $short, $ifd); // fora do buffer lança: medida crua

        for ($i = 0; $i < min($count, 64); $i++) {
            $entry = substr($tiff, $ifd + 2 + 12 * $i, 12);

            if (strlen($entry) === 12 && self::u16($entry, $short, 0) === 0x0112) {
                return self::u16($entry, $short, 8);
            }
        }

        return 0;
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
        return is_numeric($value) && (int) $value >= 1 && (int) $value <= 20000 ? (int) $value : null;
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
            $length = $node[$key] ?? null;

            if (is_numeric($length) && (int) $length > 0) {
                return (int) $length;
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
