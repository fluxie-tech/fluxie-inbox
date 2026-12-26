<?php

namespace App\Services\Inbox;

use App\Enums\TicketStatus;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

use function trim;

/**
 * Recado da janela "Nova conversa" para o Inbox quando o contato já tinha conversa aberta: o aviso de quem é o ticket e, se o
 * usuário pode responder, o texto que ele digitou (que vai ao campo de resposta, sem ser enviado). Viaja no cache e não na sessão:
 * o clique que envia também dispara o `POST /atividade`, e quem grava a sessão por último apagava o texto do atendente.
 */
final class ConversationHandoff
{
    /** Só o tempo do redirect: recado velho não pode aparecer numa abertura posterior do ticket. */
    private const TTL_SECONDS = 60;

    private static function key(User $user, Ticket $ticket): string
    {
        return "inbox-handoff:{$user->id}:{$ticket->id}";
    }

    /** Já havia conversa aberta: o aviso diz de quem é e, se o usuário pode responder, o texto digitado vai para o campo dele. */
    public static function flashExisting(User $user, Ticket $ticket, Contact $contact, string $text): void
    {
        $where = $ticket->assignee === null ? 'na fila' : "de {$ticket->assignee->name}";
        $text = trim($text);
        // Sem texto digitado (o desvio do `open` leva direto ao ticket) não há mensagem para levar ao campo.
        $carriesText = $text !== '' && $user->can('reply', $ticket);

        Cache::put(self::key($user, $ticket), [
            'notice' => 'Já existe uma conversa aberta com '.$contact->label()." ({$where}).".($carriesText ? ' Sua mensagem está no campo de resposta.' : ''),
            'draft' => $carriesText ? $text : null,
        ], self::TTL_SECONDS);
    }

    /**
     * O aviso de quem digitou a primeira mensagem de um contato que já tem conversa aberta que ele não pode responder: nada foi
     * enviado e o texto fica na janela. Quem não lê o ticket (outro setor) nunca ouve o nome do responsável.
     */
    public static function blocked(Ticket $ticket, bool $canSee): string
    {
        $kept = ' Sua mensagem continua aqui.';

        return match (true) {
            ! $canSee => 'Já existe uma conversa aberta com esta pessoa em outro setor. Sua mensagem não foi enviada e continua aqui.',
            $ticket->status === TicketStatus::PENDENTE => 'Esta pessoa está na Automação. Abra pela Fila para transferir.'.$kept,
            $ticket->assignee === null => 'Já existe uma conversa sem responsável com esta pessoa. Abra pela Fila; ao responder por lá, você assume.'.$kept,
            default => 'Conversa de '.Str::before(trim($ticket->assignee->name), ' ').'. Assuma antes de responder. Sua mensagem não foi enviada e continua aqui.',
        };
    }

    /** @return array{notice: ?string, draft: ?string} o texto só sai se o usuário ainda pode responder o ticket */
    public static function pull(User $user, Ticket $ticket): array
    {
        /** @var array{notice: string, draft: ?string}|null $handoff */
        $handoff = Cache::pull(self::key($user, $ticket));
        $draft = $handoff['draft'] ?? null;

        return [
            'notice' => $handoff['notice'] ?? null,
            'draft' => $draft !== null && $user->can('reply', $ticket) ? $draft : null,
        ];
    }
}
