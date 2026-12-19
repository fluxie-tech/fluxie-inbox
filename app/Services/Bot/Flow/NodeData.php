<?php

declare(strict_types=1);

namespace App\Services\Bot\Flow;

use function abs;
use function array_map;
use function array_values;
use function in_array;
use function is_array;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;
use function trim;

/** Os dados de um bloco como vêm do grafo (não confiáveis): cada leitura devolve o tipo pedido ou o padrão, nunca quebra. */
final class NodeData
{
    /** @param  array<string, mixed>  $raw */
    public function __construct(private readonly array $raw = []) {}

    public function string(string $key, string $default = ''): string
    {
        return self::text($this->raw[$key] ?? null, $default);
    }

    /** @return list<string> a lista do campo, com texto vazio no lugar do que não é texto nem número */
    public function strings(string $key): array
    {
        return array_map(fn (mixed $value): string => self::text($value, ''), $this->list($key));
    }

    private static function text(mixed $value, string $default): string
    {
        return match (true) {
            is_string($value) => $value,
            is_int($value), is_float($value) => (string) $value,
            default => $default,
        };
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->raw[$key] ?? null;

        if (! is_numeric($value)) {
            return $default;
        }

        $number = +$value; // int quando o texto cabe num int; float quando tem fração ou não cabe

        // Fora do intervalo do int o cast dá aviso no PHP 8.5, e o Laravel transforma aviso em exceção: vale o padrão.
        return is_int($number) || abs($number) < PHP_INT_MAX ? (int) $number : $default;
    }

    /** Verdadeiro só para `true` (ou `1`/`"1"`); qualquer outra coisa, inclusive ausente, é falso. */
    public function bool(string $key): bool
    {
        return in_array($this->raw[$key] ?? null, [true, 1, '1'], true);
    }

    /** O texto do campo tem conteúdo (não só espaços). */
    public function filled(string $key): bool
    {
        return trim($this->string($key)) !== '';
    }

    /** O campo existe e não é nulo (ou vazio, no caso de número de seleção). */
    public function has(string $key): bool
    {
        $value = $this->raw[$key] ?? null;

        return $value !== null && $value !== '';
    }

    /** @return list<mixed> */
    public function list(string $key): array
    {
        $value = $this->raw[$key] ?? null;

        return is_array($value) ? array_values($value) : [];
    }
}
