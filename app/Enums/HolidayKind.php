<?php

namespace App\Enums;

enum HolidayKind: string
{
    case NACIONAL = 'nacional';
    case ESTADUAL = 'estadual';
    case MUNICIPAL = 'municipal';
    case FACULTATIVO = 'facultativo';
    case MANUAL = 'manual';

    // Mapa e não `match`: o ramo "nenhum caso" do `match` exaustivo é inalcançável, e o PHPStan acusa chave faltando igual.
    private const LABELS = [
        'nacional' => 'Nacional',
        'estadual' => 'Estadual',
        'municipal' => 'Municipal',
        'facultativo' => 'Facultativo',
        'manual' => 'Da empresa',
    ];

    private const TONES = [
        'nacional' => 'neutral',
        'estadual' => 'neutral',
        'municipal' => 'neutral',
        'facultativo' => 'warn',
        'manual' => 'neutral',
    ];

    public function label(): string
    {
        return self::LABELS[$this->value];
    }

    /** Tom do selo (`x-status-badge`). Sem `default`: caso novo precisa de tom. */
    public function tone(): string
    {
        return self::TONES[$this->value];
    }
}
