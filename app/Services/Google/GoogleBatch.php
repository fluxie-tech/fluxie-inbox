<?php

namespace App\Services\Google;

/** A resposta do `people:batchGet` como mapa nome pedido => pessoa (ou null se não existe mais). */
final class GoogleBatch
{
    /** @return array<string, ?GooglePerson> */
    public static function parse(mixed $responses): array
    {
        $found = [];

        foreach (is_array($responses) ? $responses : [] as $item) {
            $name = is_array($item) ? ($item['requestedResourceName'] ?? null) : null;

            if (! is_string($name)) {
                continue;
            }

            $code = self::code($item);

            if ($code === 5) {
                $found[$name] = null;
            } elseif ($code === 0 && is_array($item['person'] ?? null)) {
                try {
                    $found[$name] = GooglePerson::fromApi($item['person']);
                } catch (GooglePeopleException) {
                    // pessoa sem `resourceName`: fica fora, como o item com erro, e o resto do lote segue.
                }
            }
        }

        return $found;
    }

    /**
     * Resultado de um item como código gRPC: 0 ok, 5 não existe, outro = erro. `status` é o campo atual do Google;
     * `httpStatusCode` (obsoleto) só vale quando `status` não vem.
     *
     * @param  array<mixed>  $item
     */
    private static function code(array $item): int
    {
        if (is_array($item['status'] ?? null)) {
            return is_int($item['status']['code'] ?? 0) ? ($item['status']['code'] ?? 0) : 13;
        }

        return match ($item['httpStatusCode'] ?? 200) {
            200 => 0,
            404 => 5,
            default => 13,
        };
    }
}
