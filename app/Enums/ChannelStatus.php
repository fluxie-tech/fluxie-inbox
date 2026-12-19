<?php

namespace App\Enums;

enum ChannelStatus: string
{
    case STOPPED = 'STOPPED';
    case STARTING = 'STARTING';
    case SCAN_QR_CODE = 'SCAN_QR_CODE';
    case PASSKEY_REQUIRED = 'PASSKEY_REQUIRED';
    case PASSKEY_CONFIRMATION_REQUIRED = 'PASSKEY_CONFIRMATION_REQUIRED';
    case WORKING = 'WORKING';
    case FAILED = 'FAILED';

    // Mapa e não `match`: o ramo "nenhum caso" do `match` exaustivo é inalcançável, e o PHPStan acusa chave faltando igual.
    private const LABELS = [
        'STOPPED' => 'Parado',
        'STARTING' => 'Iniciando',
        'SCAN_QR_CODE' => 'Aguardando QR',
        'PASSKEY_REQUIRED' => 'Senha do aparelho',
        'PASSKEY_CONFIRMATION_REQUIRED' => 'Confirmar senha do aparelho',
        'WORKING' => 'Conectado',
        'FAILED' => 'Falhou',
    ];

    private const TONES = [
        'STOPPED' => 'neutral',
        'STARTING' => 'neutral',
        'SCAN_QR_CODE' => 'warn',
        'PASSKEY_REQUIRED' => 'warn',
        'PASSKEY_CONFIRMATION_REQUIRED' => 'warn',
        'WORKING' => 'ok',
        'FAILED' => 'danger',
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

    public function needsQr(): bool
    {
        return $this === self::SCAN_QR_CODE;
    }
}
