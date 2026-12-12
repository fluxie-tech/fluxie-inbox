<?php

namespace App\Livewire\Inbox\Concerns;

use App\Actions\Inbox\UndoTicketChange;
use App\Models\TicketEvent;
use Flux\Flux;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/**
 * O "Desfazer" do aviso de transferir e encerrar. Usa `user()`, `lookup()`, `open()` e `$ticketId` do componente.
 */
trait UndoesTicketChange
{
    /** O evento da última transferência ou encerramento que ofereceu "Desfazer"; o aviso só vale para ele. */
    #[Locked]
    public ?int $lastUndoableEventId = null;

    /** O aviso de 6 s; com `$undoEventId`, traz o "Desfazer" que chama `undo` (ação feita na triagem da Automação não se desfaz: sem id). */
    private function toast(string $text, ?string $variant, ?int $undoEventId): void
    {
        $this->lastUndoableEventId = $undoEventId;

        Flux::toast(
            text: $text,
            variant: $variant,
            duration: 6000,
            action: $undoEventId === null ? null : ['label' => 'Desfazer', 'event' => 'ticket-undo', 'params' => ['eventId' => $undoEventId]],
        );
    }

    /** Só vale para o último aviso desta tela e para quem fez a ação; recusado vira aviso, não erro 403. */
    #[On('ticket-undo')]
    public function undo(int $eventId): void
    {
        $event = $eventId === $this->lastUndoableEventId ? TicketEvent::query()->find($eventId) : null;
        $this->lastUndoableEventId = null;

        if ($event === null || ! $this->user()->can('undo', $event) || ! app(UndoTicketChange::class)($event, $this->user())) {
            Flux::toast(text: 'Não dá mais para desfazer: o ticket mudou.', variant: 'warning', duration: 6000);

            return;
        }

        $closed = $event->type === 'closed';
        Flux::toast(text: $closed ? 'Encerramento desfeito.' : 'Transferência desfeita.', variant: 'success', duration: 6000);
        $this->dispatch('ticket-moved');

        // Encerrar fecha a conversa na tela: desfazer a reabre, a menos que a pessoa já tenha aberto outra.
        $ticket = $closed && $this->ticketId === null ? $this->lookup()->readable($this->user(), $event->ticket_id) : null;

        if ($ticket !== null) {
            $this->open($ticket);
        }
    }
}
