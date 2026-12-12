<?php

namespace App\Enums;

/**
 * Cor de destaque do sistema, escolhida pela empresa. Os valores de cada paleta ficam em `resources/css/app.css`
 * (`[data-accent="x"]` e `.dark[data-accent="x"]`) e são medidos em `ThemeTokensTest`. Nenhuma lembra cor de estado.
 */
enum AccentPalette: string
{
    case OCEANO = 'oceano';
    case INDIGO = 'indigo';
    case ROXO = 'roxo';
    case FUCSIA = 'fucsia';

    public function label(): string
    {
        return match ($this) {
            self::OCEANO => 'Oceano',
            self::INDIGO => 'Índigo',
            self::ROXO => 'Roxo',
            self::FUCSIA => 'Fúcsia',
        };
    }

    /** O `accent` do tema claro, para a `<meta name="theme-color">` (o `ThemeTokensTest` confere com o CSS). */
    public function themeColor(): string
    {
        return match ($this) {
            self::OCEANO => '#1763D1',
            self::INDIGO => '#4F39F6',
            self::ROXO => '#9810FA',
            self::FUCSIA => '#C800DE',
        };
    }
}
