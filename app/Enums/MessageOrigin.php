<?php

namespace App\Enums;

use function in_array;

enum MessageOrigin: string
{
    case CONTATO = 'contato';
    case PAINEL = 'painel';
    /** Resposta automática do sistema (fora do horário hoje, o bot depois): sem autor e sem contar como resposta humana. */
    case BOT = 'bot';
    case FORA_DO_PAINEL = 'fora_do_painel';

    /** Lista positiva: só a equipe (painel ou celular) marca a primeira resposta; a Automação e uma IA futura não são trabalho humano. */
    public function countsAsHumanReply(): bool
    {
        return in_array($this, [self::PAINEL, self::FORA_DO_PAINEL], true);
    }
}
