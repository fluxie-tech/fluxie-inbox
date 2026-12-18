<?php

namespace App\Services\Inbox;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

use function trim;

/**
 * Alguém respondeu ao cliente enquanto o atendente escrevia? A tela manda a âncora (o maior id de mensagem que ela mostrava ao
 * começar a escrever); o que chegou depois dela, de outro atendente do painel ou do celular, vira a pergunta "Enviar mesmo assim?".
 * Não contam o próprio usuário (nem outra aba dele), o bot e as respostas automáticas (o encerramento automático grava as suas
 * como `bot` + `auto_reply`).
 */
final class ConcurrentReply
{
    public function question(Ticket $ticket, User $by, ?int $anchorId): ?string
    {
        if ($anchorId === null) {
            return null;
        }

        $reply = Message::query()
            ->where('ticket_id', $ticket->id)
            ->where('id', '>', $anchorId)
            ->where('direction', MessageDirection::OUT->value)
            ->where('auto_reply', false)
            ->where(fn ($query) => $query
                ->where('origin', MessageOrigin::FORA_DO_PAINEL->value)
                ->orWhere(fn ($panel) => $panel->where('origin', MessageOrigin::PAINEL->value)->where(fn (Builder $other) => $other->whereNull('author_user_id')->orWhere('author_user_id', '<>', $by->id))))
            ->with('author:id,name')
            ->orderBy('id')
            ->first();

        if ($reply === null) {
            return null;
        }

        $who = match (true) {
            $reply->origin === MessageOrigin::FORA_DO_PAINEL => 'Chegou uma resposta pelo celular',
            $reply->author === null => 'Outra pessoa respondeu',
            default => Str::before(trim($reply->author->name), ' ').' respondeu',
        };

        return $who.' enquanto você escrevia. Enviar mesmo assim?';
    }
}
