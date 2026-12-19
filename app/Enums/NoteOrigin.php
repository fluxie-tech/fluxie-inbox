<?php

namespace App\Enums;

/** Quem escreveu a nota interna. Só `EQUIPE` tem autor (`user_id`); a automação e, no futuro, a IA escrevem sem autor. */
enum NoteOrigin: string
{
    case EQUIPE = 'equipe';
    case BOT = 'bot';

    // Mapa e não `match`: o ramo "nenhum caso" do `match` exaustivo é inalcançável, e o PHPStan acusa chave faltando igual.
    private const LABELS = [
        'equipe' => 'Equipe',
        'bot' => 'Automação',
    ];

    public function label(): string
    {
        return self::LABELS[$this->value];
    }
}
