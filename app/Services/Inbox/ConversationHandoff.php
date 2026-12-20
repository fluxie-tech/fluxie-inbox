<?php

namespace App\Services\Inbox;

use App\Enums\TicketStatus;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Str;

use function is_string;
use function trim;

/**
 * Recado da janela "Nova conversa" para o Inbox quando o contato já tinha conversa aberta: o aviso de quem é o ticket e, se o
 * usuário pode responder, o texto que ele digitou (que vai ao campo de resposta, sem ser enviado). Viaja na sessão (um redirect).
 */
final class ConversationHandoff
{
    private const NOTICE = 'inbox-notice';

    private const DRAFT = 'inbox-draft';

    private static function flash(string $notice, string $draft, bool $canReply): void
    {
        session()->flash(self::NOTICE, $notice);

        if ($canReply && $draft !== '') {
            session()->flash(self::DRAFT, $draft);
        }
    }

    /** Já havia conversa aberta: o aviso diz de quem é e, se o usuário pode responder, o texto digitado vai para o campo dele. */
    public static function flashExisting(User $user, Ticket $ticket, Contact $contact, string $text): void
    {
        $owner = $ticket->assignee->name ?? 'a fila';
        $text = trim($text);
        // Sem texto digitado (o desvio do `open` leva direto ao ticket) não há mensagem para levar ao campo.
        $carriesText = $text !== '' && $user->can('reply', $ticket);

        self::flash('Já existe uma conversa aberta com '.$contact->label().' (de '.$owner.').'.($carriesText ? ' Sua mensagem está no campo de resposta.' : ''), $text, $carriesText);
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
        $notice = session()->pull(self::NOTICE);
        $draft = session()->pull(self::DRAFT);

        return [
            'notice' => is_string($notice) ? $notice : null,
            'draft' => is_string($draft) && $user->can('reply', $ticket) ? $draft : null,
        ];
    }
}
