<?php

namespace App\Support;

use function array_map;
use function assert;
use function is_string;
use function preg_quote;
use function preg_replace;

/**
 * Busca sem diferenciar acento nem caixa. No banco, só com funções nativas e imutáveis: o índice aceita e a restauração de backup
 * também (ela recusa função própria e extensão além da `pg_trgm`, por isso não é `unaccent`).
 */
final class AccentFold
{
    /** Cada letra de `FROM` vira a da mesma posição em `TO`. Mudar aqui exige refazer os índices `*_fold_trgm`. */
    private const FROM = 'áàâãäéèêëíìîïóòôõöúùûüçñ';

    private const TO = 'aaaaaeeeeiiiiooooouuuucn';

    /** As mesmas letras, em grupos que valem uma pela outra. */
    private const GROUPS = ['aáàâãä', 'eéèêë', 'iíìîï', 'oóòôõö', 'uúùûü', 'cç', 'nñ'];

    /**
     * Os dois lados do `like` passam por aqui.
     *
     * @param  literal-string  $expression  coluna ou `?`, nunca texto de usuário
     * @return literal-string
     */
    public static function sql(string $expression): string
    {
        return "translate(lower({$expression}), '".self::FROM."', '".self::TO."')";
    }

    /** O termo como texto numa expressão regular (delimitador `/`, usar com `iu`), com cada letra valendo também pelas acentuadas. */
    public static function pattern(string $term): string
    {
        $pattern = preg_replace(
            array_map(fn (string $group): string => "/[{$group}]/iu", self::GROUPS),
            array_map(fn (string $group): string => "[{$group}]", self::GROUPS),
            preg_quote($term, '/'),
        );
        // Só falha com UTF-8 inválido; o termo vem do Livewire (JSON).
        assert(is_string($pattern));

        return $pattern;
    }
}
