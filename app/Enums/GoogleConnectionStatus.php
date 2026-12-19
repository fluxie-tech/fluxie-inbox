<?php

namespace App\Enums;

enum GoogleConnectionStatus: string
{
    case CONNECTED = 'connected';
    case NEEDS_REAUTH = 'needs_reauth';

    // Mapa e não `match`: o ramo "nenhum caso" do `match` exaustivo é inalcançável, e o PHPStan acusa chave faltando igual.
    private const LABELS = [
        'connected' => 'Conectado',
        'needs_reauth' => 'Precisa reconectar',
    ];

    private const TONES = [
        'connected' => 'ok',
        'needs_reauth' => 'warn',
    ];

    public function label(): string
    {
        return self::LABELS[$this->value];
    }

    /** Tom do selo (`x-status-badge`): neutral, bot, ok, warn, danger ou accent. Sem `default`: caso novo precisa de tom. */
    public function tone(): string
    {
        return self::TONES[$this->value];
    }
}
