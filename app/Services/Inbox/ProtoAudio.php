<?php

namespace App\Services\Inbox;

use App\Support\BoundedInt;

use function array_map;
use function array_unique;
use function base64_decode;
use function count;
use function is_string;
use function max;
use function str_split;
use function strlen;

/** O que o proto cru do GOWS (`_data.Message`) diz sobre um áudio: a onda e a duração. */
final class ProtoAudio
{
    /**
     * Onda (64 valores de 0 a 100) e duração (s) do `audioMessage`; cada uma é nula se faltar ou for inválida (duração: parte
     * inteira de 1 a 86400). Onda toda igual (zerada ou constante) também é nula: o GOWS não calcula a onda do que foi gravado no painel.
     *
     * @return array{?list<int>, ?int}
     */
    public static function read(mixed $message): array
    {
        $node = ProtoMedia::key($message, 'audioMessage');
        $seconds = ProtoMedia::key($node, 'seconds');
        $raw = ProtoMedia::key($node, 'waveform');
        $bytes = is_string($raw) ? base64_decode($raw, true) : false;
        $wave = $bytes === false || strlen($bytes) !== 64 ? [] : array_map('ord', str_split($bytes));
        $valid = count($wave) === 64 && max($wave) <= 100 && count(array_unique($wave)) > 1;

        // Compara antes de converter: (int) de 1e30 vira exceção no PHP 8.5.
        return [$valid ? $wave : null, BoundedInt::from($seconds, 1, 86400)];
    }
}
