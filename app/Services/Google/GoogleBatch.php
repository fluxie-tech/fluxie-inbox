<?php

namespace App\Services\Google;

use function array_filter;
use function in_array;
use function is_array;
use function is_int;
use function is_string;

/**
 * A resposta do `people:batchGet` como mapa nome pedido => pessoa. `null` é item que não vai melhorar (não existe mais, erro
 * permanente ou pessoa ilegível); item com erro passageiro (código gRPC em `TRANSIENT`) fica fora, para tentar de novo depois.
 */
final class GoogleBatch
{
    /** Códigos gRPC que podem passar sozinhos: cancelado, desconhecido, prazo, esgotado, aborto, indisponível, interno. */
    private const TRANSIENT = [1, 2, 4, 8, 10, 13, 14];

    /** Código gRPC `INTERNAL` (13): resposta ilegível ou 429/5xx do formato antigo; está em `TRANSIENT`. */
    private const INTERNAL = 13;

    /** @return array<string, ?GooglePerson> */
    public static function parse(mixed $responses): array
    {
        $found = [];

        $named = array_filter(is_array($responses) ? $responses : [], fn (mixed $item): bool => is_array($item) && is_string($item['requestedResourceName'] ?? null));

        foreach ($named as $item) {
            $name = (string) $item['requestedResourceName'];
            $code = self::code($item);

            if ($code === 0 && is_array($item['person'] ?? null)) {
                try {
                    $found[$name] = GooglePerson::fromApi($item['person']);
                } catch (GooglePeopleException) {
                    $found[$name] = null; // pessoa sem `resourceName`: não melhora numa nova passada.
                }
            } elseif (! in_array($code, self::TRANSIENT, true)) { // inclui o ok sem `person`
                $found[$name] = null;
            }
        }

        return $found;
    }

    /**
     * Resultado de um item como código gRPC: 0 ok, outro = erro (os de `TRANSIENT` ficam fora do mapa em `parse`, o resto vira `null`). `status` é o campo atual do Google;
     * `httpStatusCode` (obsoleto) só vale quando `status` não vem.
     *
     * @param  array<mixed>  $item
     */
    private static function code(array $item): int
    {
        if (is_array($item['status'] ?? null)) {
            $code = $item['status']['code'] ?? 0;

            return is_int($code) ? $code : self::INTERNAL;
        }

        return match ($item['httpStatusCode'] ?? 200) {
            200 => 0,
            429 => self::INTERNAL,
            default => is_int($item['httpStatusCode']) && $item['httpStatusCode'] < 500 ? 3 : self::INTERNAL,
        };
    }
}
