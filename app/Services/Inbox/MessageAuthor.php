<?php

namespace App\Services\Inbox;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Models\Message;
use App\Models\User;

/** O nome que a bolha mostra acima da primeira mensagem de um grupo, ou nada quando o cabeçalho da conversa já diz quem é. */
final class MessageAuthor
{
    public static function label(Message $message, ?User $viewer): ?string
    {
        // O cliente não leva nome: o cabeçalho da conversa já diz quem é. Automação e celular também não.
        if ($message->direction === MessageDirection::IN || $message->origin !== MessageOrigin::PAINEL) {
            return null;
        }

        return $message->author_user_id !== null && $message->author_user_id === $viewer?->id
            ? 'Você'
            : ($message->author->name ?? 'Equipe');
    }
}
