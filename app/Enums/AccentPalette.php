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

    // Mapa e não `match`: o ramo "nenhum caso" do `match` exaustivo é inalcançável, e o PHPStan acusa chave faltando igual.
    private const LABELS = [
        'oceano' => 'Oceano',
        'indigo' => 'Índigo',
        'roxo' => 'Roxo',
        'fucsia' => 'Fúcsia',
    ];

    private const THEME_COLORS = [
        'oceano' => '#1763D1',
        'indigo' => '#4F39F6',
        'roxo' => '#9810FA',
        'fucsia' => '#C800DE',
    ];

    public function label(): string
    {
        return self::LABELS[$this->value];
    }

    /** O `accent` do tema claro, para a `<meta name="theme-color">` (o `ThemeTokensTest` confere com o CSS). */
    public function themeColor(): string
    {
        return self::THEME_COLORS[$this->value];
    }
}
