<?php

namespace App\Services\Inbox;

use function fclose;
use function fopen;
use function fread;
use function fseek;
use function is_array;
use function is_int;
use function is_readable;
use function strlen;
use function substr;
use function unpack;

/**
 * Largura e altura de exibição de um MP4/MOV, lidas do cabeçalho da faixa de vídeo (`moov > trak > tkhd`), já com a rotação
 * da matriz (vídeo em pé gravado deitado). Só lê os cabeçalhos das caixas de topo e o `moov`; os dados (`mdat`) são pulados.
 */
final class Mp4Size
{
    /** Teto do `moov` lido para a memória: o de um vídeo de minutos tem poucos KB a alguns MB. */
    private const MAX_MOOV_BYTES = 16 * 1024 * 1024;

    /** @return array{int, int}|null nulo quando o arquivo não é um MP4 legível ou não tem faixa de vídeo */
    public static function of(string $path): ?array
    {
        $handle = is_readable($path) ? fopen($path, 'rb') : false;

        if ($handle === false) {
            return null;
        }

        try {
            $moov = self::moov($handle);
        } finally {
            fclose($handle);
        }

        foreach ($moov === null ? [] : self::children($moov, 'trak') as $trak) {
            foreach (self::children($trak, 'tkhd') as $tkhd) {
                $size = self::trackSize($tkhd);

                if ($size !== null) {
                    return $size;
                }
            }
        }

        return null;
    }

    /** @param  resource  $handle */
    private static function moov($handle): ?string
    {
        while (($box = self::boxHeader($handle)) !== null) {
            ['type' => $type, 'size' => $size, 'header' => $header] = $box;

            if ($type === 'moov') {
                $length = $size === 0 ? self::MAX_MOOV_BYTES : $size - $header;

                return $length > 0 && $length <= self::MAX_MOOV_BYTES ? (string) fread($handle, $length) : null;
            }

            // Tamanho 0 é "até o fim do arquivo" (sem moov depois); menor que o cabeçalho é arquivo torto.
            if ($size < $header || fseek($handle, $size - $header, SEEK_CUR) !== 0) {
                return null;
            }
        }

        return null;
    }

    /**
     * @param  resource  $handle
     * @return array{type: string, size: int, header: int}|null
     */
    private static function boxHeader($handle): ?array
    {
        $head = (string) fread($handle, 8);

        if (strlen($head) !== 8) {
            return null;
        }

        $size = self::u32($head, 0);

        if ($size !== 1) {
            return ['type' => substr($head, 4, 4), 'size' => $size, 'header' => 8];
        }

        // Tamanho 1: o tamanho real vem em 64 bits logo depois do tipo.
        $tail = (string) fread($handle, 8);

        if (strlen($tail) !== 8) {
            return null;
        }

        $wide = unpack('J', $tail);

        return ['type' => substr($head, 4, 4), 'size' => is_array($wide) && is_int($wide[1]) ? $wide[1] : 0, 'header' => 16];
    }

    /** @return list<string> o conteúdo das caixas filhas do tipo pedido */
    private static function children(string $data, string $type): array
    {
        $found = [];

        for ($at = 0; $at + 8 <= strlen($data); $at += $size) {
            $size = self::u32($data, $at);

            if ($size < 8 || $at + $size > strlen($data)) {
                break;
            }

            if (substr($data, $at + 4, 4) === $type) {
                $found[] = substr($data, $at + 8, $size - 8);
            }
        }

        return $found;
    }

    /** @return array{int, int}|null nulo na faixa de áudio (largura e altura zero) ou no cabeçalho cortado */
    private static function trackSize(string $tkhd): ?array
    {
        // Versão 1 usa datas e duração de 64 bits: a matriz começa 12 bytes depois.
        $matrix = ($tkhd[0] ?? "\x00") === "\x01" ? 52 : 40;

        if (strlen($tkhd) < $matrix + 44) {
            return null;
        }

        $width = self::u32($tkhd, $matrix + 36) >> 16;
        $height = self::u32($tkhd, $matrix + 40) >> 16;

        if ($width === 0 || $height === 0) {
            return null;
        }

        // Matriz com a e d zerados gira 90 ou 270 graus: a caixa de exibição troca os lados.
        $turned = self::u32($tkhd, $matrix) === 0 && self::u32($tkhd, $matrix + 16) === 0;

        return $turned ? [$height, $width] : [$width, $height];
    }

    private static function u32(string $data, int $at): int
    {
        $value = unpack('N', $data, $at);

        return is_array($value) && is_int($value[1]) ? $value[1] : 0;
    }
}
