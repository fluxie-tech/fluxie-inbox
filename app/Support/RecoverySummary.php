<?php

namespace App\Support;

use function implode;
use function is_array;
use function is_int;
use function number_format;
use function sprintf;

/** A frase do sino para um import ou recuperação de mensagens: quantas mensagens e conversas, quantas aguardam e o que ficou de fora. */
final class RecoverySummary
{
    /**
     * @param  array<mixed>  $data
     */
    public static function detail(array $data, string $channel): string
    {
        $messages = is_int($data['messages'] ?? null) ? $data['messages'] : 0;
        $conversations = is_int($data['conversations'] ?? null) ? $data['conversations'] : 0;

        $open = is_int($data['open'] ?? null) ? $data['open'] : 0;
        $detail = sprintf('%s: %d %s em %d %s', $channel, $messages, $messages === 1 ? 'mensagem' : 'mensagens', $conversations, $conversations === 1 ? 'conversa' : 'conversas');

        $detail = $open > 0 ? sprintf('%s · %d aguardando resposta', $detail, $open) : $detail;

        $limit = $data['limit'] ?? null;
        $detail = is_int($limit) ? sprintf('%s · limitada a %s mensagens', $detail, number_format($limit, 0, ',', '.')) : $detail;

        return self::withIgnored($detail, $data['ignored'] ?? null);
    }

    /** "ignoradas: 3 de grupo, 1 sem conteúdo": o que a importação leu e não virou conversa. */
    private static function withIgnored(string $detail, mixed $ignored): string
    {
        if (! is_array($ignored) || $ignored === []) {
            return $detail;
        }

        $parts = [];

        foreach ($ignored as $reason => $count) {
            $parts[] = sprintf('%d %s', is_int($count) ? $count : 0, $reason === 'grupo' || $reason === 'transmissão' ? 'de '.$reason : $reason);
        }

        return $detail.' · ignoradas: '.implode(', ', $parts);
    }
}
