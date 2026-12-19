<?php

namespace App\Enums;

/** De quem é a etiqueta: do contato (quem é o cliente; segue o cliente entre atendimentos) ou da conversa (assunto do atendimento). */
enum TagScope: string
{
    case CONTATO = 'contato';
    case CONVERSA = 'conversa';

    // Mapa e não `match`: o ramo "nenhum caso" do `match` exaustivo é inalcançável, e o PHPStan acusa chave faltando igual.
    private const LABELS = [
        'contato' => 'Do contato',
        'conversa' => 'Da conversa',
    ];

    public function label(): string
    {
        return self::LABELS[$this->value];
    }
}
