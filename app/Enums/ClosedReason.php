<?php

namespace App\Enums;

enum ClosedReason: string
{
    case MANUAL = 'manual';
    case INATIVIDADE = 'inatividade';
    case MESCLADO = 'mesclado';
    case BOT = 'bot';
    /** Conversa trazida da importação inicial do histórico: nunca foi atendimento deste sistema. */
    case IMPORTADO = 'importado';

    // Mapa e não `match`: o ramo "nenhum caso" do `match` exaustivo é inalcançável, e o PHPStan acusa chave faltando igual.
    private const LABELS = [
        'manual' => 'Encerrado por atendente',
        'inatividade' => 'Encerrado por inatividade',
        'mesclado' => 'Mesclado em outro ticket do mesmo cliente',
        'bot' => 'Encerrado pela Automação',
        'importado' => 'Histórico importado',
    ];

    public function label(): string
    {
        return self::LABELS[$this->value];
    }
}
