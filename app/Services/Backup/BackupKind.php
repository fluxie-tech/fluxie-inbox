<?php

namespace App\Services\Backup;

enum BackupKind: string
{
    case Diario = 'diario';
    case Semanal = 'semanal';
    case Manual = 'manual';
    /** Backup de segurança que a restauração faz do estado atual antes de trocar o banco. */
    case Antes = 'antes';

    // Mapa e não `match`: o `match` exaustivo deixa um ramo de "nenhum caso" que nada alcança, e o PHPStan acusa chave faltando igual.
    private const LABELS = [
        'diario' => 'Diário',
        'semanal' => 'Semanal',
        'manual' => 'Manual',
        'antes' => 'Antes de restaurar',
    ];

    public function label(): string
    {
        return self::LABELS[$this->value];
    }
}
