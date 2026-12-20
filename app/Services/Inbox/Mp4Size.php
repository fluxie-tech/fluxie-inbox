<?php

namespace App\Services\Inbox;

use function assert;
use function fopen;
use function fseek;
use function is_array;
use function is_int;
use function is_readable;
use function str_starts_with;
use function stream_get_contents;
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

        // Sem fclose: o PHP fecha o arquivo quando $handle sai de escopo, ao fim desta função.
        $moov = self::moov($handle);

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

            // Tamanho 0 é "até o fim do arquivo": no moov vale o teto; noutra caixa, não há moov depois.
            if ($type === 'moov' && $size === 0) {
                $size = $header + self::MAX_MOOV_BYTES;
            }

            // Menor que o cabeçalho é arquivo torto.
            if ($size < $header) {
                return null;
            }

            $length = $size - $header;

            if ($type === 'moov') {
                return $length <= self::MAX_MOOV_BYTES ? self::read($handle, $length) : null;
            }

            fseek($handle, $length, SEEK_CUR);
        }

        return null;
    }

    /**
     * @param  resource  $handle
     * @return array{type: string, size: int, header: int}|null
     */
    private static function boxHeader($handle): ?array
    {
        $head = self::read($handle, 8);

        if (strlen($head) !== 8) {
            return null;
        }

        $size = self::number('N', $head, 0);
        $type = substr($head, 4);

        if ($size !== 1) {
            return ['type' => $type, 'size' => $size, 'header' => 8];
        }

        // Tamanho 1: o tamanho real vem em 64 bits logo depois do tipo.
        $tail = self::read($handle, 8);

        if (strlen($tail) !== 8) {
            return null;
        }

        return ['type' => $type, 'size' => self::number('J', $tail, 0), 'header' => 16];
    }

    /** @return list<string> o conteúdo das caixas filhas do tipo pedido */
    private static function children(string $data, string $type): array
    {
        $found = [];

        for ($at = 0; strlen($head = substr($data, $at, 8)) === 8; $at += $size) {
            $size = self::number('N', $head, 0);

            if ($size < 8 || $at + $size > strlen($data)) {
                break;
            }

            if (substr($head, 4) === $type) {
                $found[] = substr($data, $at + 8, $size - 8);
            }
        }

        return $found;
    }

    /** @return array{int, int}|null nulo na faixa de áudio (largura e altura zero) ou no cabeçalho cortado */
    private static function trackSize(string $tkhd): ?array
    {
        // Versão 1 usa datas e duração de 64 bits: a matriz começa 12 bytes depois.
        $matrix = str_starts_with($tkhd, "\x01") ? 52 : 40;

        if (strlen($tkhd) < $matrix + 44) {
            return null;
        }

        $width = self::number('N', $tkhd, $matrix + 36) >> 16;
        $height = self::number('N', $tkhd, $matrix + 40) >> 16;

        if ($width === 0 || $height === 0) {
            return null;
        }

        // Matriz com a e d zerados gira 90 ou 270 graus: a caixa de exibição troca os lados.
        $turned = self::number('N', $tkhd, $matrix) === 0 && self::number('N', $tkhd, $matrix + 16) === 0;

        return $turned ? [$height, $width] : [$width, $height];
    }

    /** Lê o inteiro de 32 ('N') ou 64 ('J') bits em `$at`; quem chama já conferiu que os bytes existem. */
    private static function number(string $format, string $data, int $at): int
    {
        $value = unpack($format, $data, $at);
        assert(is_array($value) && is_int($value[1]));

        return $value[1];
    }

    /** @param  resource  $handle */
    private static function read($handle, int $length): string
    {
        $bytes = stream_get_contents($handle, $length);

        return "{$bytes}";
    }
}
