<?php

namespace App\Enums;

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

    public function label(): string
    {
        return match ($this) {
            self::AZUL => 'Azul',
            self::CEU => 'Céu',
            self::ANIL => 'Anil',
            self::VIOLETA => 'Violeta',
            self::LILAS => 'Lilás',
            self::FUCSIA => 'Fúcsia',
            self::ROSA => 'Rosa',
            self::TURQUESA => 'Turquesa',
            self::CIANO => 'Ciano',
            self::OLIVA => 'Oliva',
            self::ARDOSIA => 'Ardósia',
            self::PEDRA => 'Pedra',
        };
    }

    public static function default(): self
    {
        return self::ARDOSIA;
    }
}
