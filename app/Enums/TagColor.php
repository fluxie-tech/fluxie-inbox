<?php

namespace App\Enums;

use function array_map;
use function array_sum;
use function hexdec;
use function preg_match;
use function substr;

/**
 * Paleta fixa das etiquetas (sem cor livre). Nenhum tom é verde, âmbar ou vermelho: essas são as cores de estado do app.
 * Os estilos de cada tom ficam em `resources/css/app.css` (`.tag-<tom>`, claro e escuro) e são medidos em `ThemeTokensTest`.
 */
enum TagColor: string
{
    case AZUL = 'azul';
    case CEU = 'ceu';
    case ANIL = 'anil';
    case VIOLETA = 'violeta';
    case LILAS = 'lilas';
    case FUCSIA = 'fucsia';
    case ROSA = 'rosa';
    case TURQUESA = 'turquesa';
    case CIANO = 'ciano';
    case OLIVA = 'oliva';
    case ARDOSIA = 'ardosia';
    case PEDRA = 'pedra';

    // Mapa e não `match`: o ramo "nenhum caso" do `match` exaustivo é inalcançável, e o PHPStan acusa chave faltando igual.
    private const LABELS = [
        'azul' => 'Azul',
        'ceu' => 'Céu',
        'anil' => 'Anil',
        'violeta' => 'Violeta',
        'lilas' => 'Lilás',
        'fucsia' => 'Fúcsia',
        'rosa' => 'Rosa',
        'turquesa' => 'Turquesa',
        'ciano' => 'Ciano',
        'oliva' => 'Oliva',
        'ardosia' => 'Ardósia',
        'pedra' => 'Pedra',
    ];

    private const SWATCHES = [
        'azul' => '#6395d1',
        'ceu' => '#4d9bc3',
        'anil' => '#848fd3',
        'violeta' => '#9a88cc',
        'lilas' => '#ae83c2',
        'fucsia' => '#bd7eb0',
        'rosa' => '#c97a95',
        'turquesa' => '#45a297',
        'ciano' => '#439fb1',
        'oliva' => '#8f984f',
        'ardosia' => '#87929e',
        'pedra' => '#9c9185',
    ];

    public function label(): string
    {
        return self::LABELS[$this->value];
    }

    /** O tom como bolinha do seletor: o mesmo `--tag-line` do tema claro. */
    public function swatch(): string
    {
        return self::SWATCHES[$this->value];
    }

    public static function default(): self
    {
        return self::ARDOSIA;
    }

    /** O tom mais próximo de uma cor `#RRGGBB` antiga; texto que não é hex cai no padrão. */
    public static function nearest(string $hex): self
    {
        if (preg_match('/^#[0-9a-f]{6}$/i', $hex) !== 1) {
            return self::default();
        }

        $target = self::rgb($hex);
        $best = self::default();
        $bestDistance = PHP_INT_MAX;

        foreach (self::cases() as $tone) {
            $distance = array_sum(array_map(fn (int $a, int $b): int => ($a - $b) ** 2, $target, self::rgb($tone->swatch())));

            if ($distance < $bestDistance) {
                [$best, $bestDistance] = [$tone, $distance];
            }
        }

        return $best;
    }

    /** @return array{int, int, int} */
    private static function rgb(string $hex): array
    {
        return [(int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2))];
    }
}
