<?php

namespace App\Livewire\Inbox\Concerns;

use App\Enums\NoteOrigin;
use App\Events\TicketUpdated;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\NoteMentions;
use Livewire\Attributes\Renderless;
use Throwable;

use function array_is_list;
use function assert;
use function trim;

/**
 * Nota interna: usa o mesmo campo (`draft`) da resposta, mas grava em `ticket_notes` e não toca no fluxo de envio.
 * O componente que usa precisa de `ComposesMessages` (campo e freio de ritmo) e de `selected()`/`user()`.
 */
trait TakesNotes
{
    private const NOTE_LIMIT = 4096;

    /** @param  list<int|string>  $mentionIds  os escolhidos na lista do @; o servidor confere cada um (ver NoteMentions) */
    public function saveNote(array $mentionIds = []): void
    {
        $ticket = $this->selected();
        $this->authorize('note', $ticket);

        $this->draft = trim($this->draft);
        $this->validate(
            ['draft' => ['required', 'string', 'max:'.self::NOTE_LIMIT]],
            ['draft.required' => 'Escreva a nota.', 'draft.max' => 'A nota passa de '.self::NOTE_LIMIT.' caracteres.'],
        );

        if (! $this->reserveSends(1)) {
            $this->addError('draft', 'Você está enviando mensagens rápido demais. Aguarde alguns segundos.');

            return;
        }

        $mentions = app(NoteMentions::class);
        $valid = $mentions->valid($ticket, $this->user(), $mentionIds);
        $note = TicketNote::create(['ticket_id' => $ticket->id, 'user_id' => $this->user()->id, 'origin' => NoteOrigin::EQUIPE, 'body' => $this->draft, 'mentions' => $valid === [] ? null : $valid]);
        TicketUpdated::dispatch($ticket);

        // Melhor esforço: a nota já existe e aparece a todos; se o aviso falhar, o atendente não reenvia nem duplica.
        try {
            $mentions->notify($note);
        } catch (Throwable $e) {
            report($e);
        }

        $this->reset('draft');
        $this->dispatch('transcript-refresh');
    }

    /**
     * A lista do @ no campo de nota: quem pode ser mencionado nesta conversa.
     *
     * @return list<array{id: int, name: string}>
     */
    #[Renderless]
    public function mentionable(): array
    {
        $ticket = $this->selected();
        $this->authorize('note', $ticket);

        $list = app(NoteMentions::class)->candidates($ticket, $this->user())->map(fn (User $u): array => ['id' => $u->id, 'name' => $u->name])->all();
        // `get()` devolve as chaves 0, 1, 2…: sem `array_values`, o JSON segue sendo uma lista.
        assert(array_is_list($list));

        return $list;
    }
}
