<?php

namespace App\Enums;

enum UserRole: string
{
    case ADMIN = 'admin';
    case SUPERVISOR = 'supervisor';
    case ATENDENTE = 'atendente';

    // Mapa e não `match`: o ramo "nenhum caso" do `match` exaustivo é inalcançável, e o PHPStan acusa chave faltando igual.
    private const LABELS = [
        'admin' => 'Administrador',
        'supervisor' => 'Supervisor',
        'atendente' => 'Atendente',
    ];

    public function label(): string
    {
        return self::LABELS[$this->value];
    }
}
