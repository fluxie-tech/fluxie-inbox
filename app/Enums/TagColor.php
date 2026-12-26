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

    public function label(): string
    {
        return self::LABELS[$this->value];
    }

    public static function default(): self
    {
        return self::ARDOSIA;
    }
}
