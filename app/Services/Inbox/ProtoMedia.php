<?php

namespace App\Services\Inbox;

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
        return in_array(data_get($data, '_data.Message.messageContextInfo.messageAssociation.associationType'), [5, 10], true)
            && data_get($data, '_data.Message.associatedChildMessage.message') !== null;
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

        return $size === false ? [null, null] : self::pair($size[0], $size[1]);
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
