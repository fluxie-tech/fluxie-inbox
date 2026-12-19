<?php

namespace App\Enums;

use function array_filter;
use function array_values;
use function in_array;

/** Onde uma atualização do sistema está. Aberta = ainda ocupa a trava com backup e restauração. */
enum UpdateStatus: string
{
    case Conferindo = 'conferindo';
    case Backup = 'backup';
    case Aplicando = 'aplicando';
    case Reiniciando = 'reiniciando';
    case Concluida = 'concluida';
    case Falhou = 'falhou';
    case Revertida = 'revertida';

    // Mapa e não `match`: o ramo "nenhum caso" do `match` exaustivo é inalcançável, e o PHPStan acusa chave faltando igual.
    private const LABELS = [
        'conferindo' => 'Conferindo',
        'backup' => 'Fazendo backup',
        'aplicando' => 'Aplicando',
        'reiniciando' => 'Reiniciando',
        'concluida' => 'Concluída',
        'falhou' => 'Falhou',
        'revertida' => 'Revertida',
    ];

    /** @return list<self> */
    public static function openCases(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => $s->isOpen()));
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Conferindo, self::Backup, self::Aplicando, self::Reiniciando], true);
    }

    public function label(): string
    {
        return self::LABELS[$this->value];
    }
}
