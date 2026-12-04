<?php

namespace App\Services\Inbox;

use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** O que a conversa do ticket mostra: as últimas mensagens e as notas internas do mesmo período (sem teto: nota nova não some). */
final class TranscriptQuery
{
    /** Mensagens que a conversa abre mostrando; cada "Ver anteriores" soma mais uma página. */
    public const PAGE = 50;

    /**
     * Ticket que o usuário não pode ver (ou que sumiu) não devolve nada.
     *
     * @return array{messages: Collection<int, Message>, notes: Collection<int, TicketNote>, hasMore: bool}
     */
    public function for(User $user, int $ticketId, int $limit = self::PAGE): array
    {
        // O filho não confia no pai: confere de novo se o usuário pode ver este ticket.
        $ticket = Ticket::query()->readableBy($user)->find($ticketId);

        if ($ticket === null) {
            return ['messages' => new Collection, 'notes' => new Collection, 'hasMore' => false];
        }

        // Uma a mais que o pedido: sobrou, então há anteriores (o mesmo padrão do HistoryTicketView).
        $latest = $ticket->messages()->with(['reactions', 'edits', 'ticket.channel', 'author'])->orderByDesc('sent_at')->orderByDesc('id')->limit($limit + 1)->get();
        $hasMore = $latest->count() > $limit;
        $messages = $latest->take($limit)->reverse()->values();

        // Só as notas desde a mensagem mais antiga da página, para a conversa não ganhar notas soltas do passado.
        $oldest = $messages->first()?->sent_at;
        $notes = TicketNote::query()->where('ticket_id', $ticket->id)->with('author')
            ->when($oldest !== null, fn ($query) => $query->where('created_at', '>=', $oldest))
            ->orderBy('created_at')->orderBy('id')->get();

        // Os nomes das @menções de todas as notas da página, numa consulta só (a nota os usa em NoteBody).
        $ids = $notes->flatMap(fn (TicketNote $n): array => $n->mentions ?? [])->unique()->values()->all();
        $names = $ids === [] ? [] : User::query()->whereKey($ids)->get()->mapWithKeys(fn (User $u): array => [$u->id => $u->name])->all();

        foreach ($notes as $note) {
            $note->setRelation('mentionedNames', array_values(array_intersect_key($names, array_flip($note->mentions ?? []))));
        }

        return ['messages' => $messages, 'notes' => $notes, 'hasMore' => $hasMore];
    }
}
