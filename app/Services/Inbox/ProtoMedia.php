<?php

namespace App\Services\Inbox;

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
