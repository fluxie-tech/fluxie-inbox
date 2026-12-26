<?php

namespace App\Services\Inbox;

use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketNote;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

use function is_array;
use function is_string;

/** Apagar uma nota interna e desfazer: a nota fica guardada no cache do usuário sob um token aleatório. */
final class TicketNoteTrash
{
    /** Quanto tempo o "Desfazer" de uma nota apagada vale. */
    private const UNDO_SECONDS = 60;

    public function find(int $ticketId, int $noteId): ?TicketNote
    {
        return TicketNote::query()->where('ticket_id', $ticketId)->find($noteId);
    }

    /** Guarda a nota no cache, apaga, deixa o rastro na auditoria e devolve o token do "Desfazer". */
    public function delete(TicketNote $note, User $by): string
    {
        $token = Str::random(32);
        $ticket = Ticket::query()->find($note->ticket_id);
        Cache::put($this->undoKey($by->id, $token), ['ticket_id' => $note->ticket_id, 'user_id' => $note->user_id, 'origin' => $note->origin->value, 'body' => $note->body, 'mentions' => $note->mentions, 'created_at' => $note->created_at->toIso8601String(), 'closed' => $ticket?->status === TicketStatus::ENCERRADO], self::UNDO_SECONDS);

        $note->delete();
        TicketEvent::create(['ticket_id' => $note->ticket_id, 'type' => 'note_deleted', 'actor_user_id' => $by->id, 'payload' => ['note_id' => $note->id]]);

        if ($ticket !== null) {
            $this->touchTicket($ticket);
        }

        return $token;
    }

    /** Recria a nota idêntica (mesmo autor, origem e horário), uma vez só, e só neste ticket; false se nada foi recriado. */
    public function restore(User $by, int $ticketId, string $token): bool
    {
        $saved = $this->saved($by, $ticketId, $token);
        $createdAt = $saved['created_at'] ?? null;

        if ($saved === null || ! is_string($createdAt)) {
            return false;
        }

        $ticket = Ticket::query()->find($ticketId);

        // Quem apagou pode ter sido inativado, o ticket encerrado ou ter sumido (mesclado, apagado), na janela de 60 s: nada é recriado e o token não é gasto.
        // No ticket que já estava encerrado ao apagar, a nota volta para onde estava.
        $allowed = $ticket !== null && ($by->can('note', $ticket) || (! empty($saved['closed']) && $by->can('view', $ticket)));

        if (! $allowed || ! Cache::forget($this->undoKey($by->id, $token))) {
            return false;
        }

        $note = new TicketNote(['ticket_id' => $ticketId, 'user_id' => $saved['user_id'], 'origin' => $saved['origin'], 'body' => $saved['body'], 'mentions' => $saved['mentions'] ?? null]);
        $note->created_at = CarbonImmutable::parse($createdAt);
        $note->save();

        TicketEvent::create(['ticket_id' => $ticketId, 'type' => 'note_restored', 'actor_user_id' => $by->id, 'payload' => ['note_id' => $note->id]]);
        $this->touchTicket($ticket);

        return true;
    }

    /**
     * O que o token ainda guarda para este ticket (o evento chega a todo painel aberto). Depois de um `restore` falso, diz que a
     * nota existia e foi recusada, e não que o token é de outro ticket, de outra pessoa, já usado ou vencido.
     *
     * @return array<mixed>|null
     */
    public function saved(User $by, int $ticketId, string $token): ?array
    {
        $saved = Cache::get($this->undoKey($by->id, $token));

        return is_array($saved) && ($saved['ticket_id'] ?? null) === $ticketId ? $saved : null;
    }

    /** Por usuário: o token de outra pessoa não acha nada. */
    private function undoKey(int $userId, string $token): string
    {
        return 'undo-note:'.$userId.':'.$token;
    }

    private function touchTicket(Ticket $ticket): void
    {
        TicketUpdated::dispatch($ticket);
    }
}
