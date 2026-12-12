<?php

namespace App\Livewire\Inbox\Concerns;

use App\Models\Ticket;
use Livewire\Attributes\On;

/**
 * Os atalhos E e A da Fila (resources/js/queue-keys.js). Usa `user()`, `claim()` e `openPanel()` do componente.
 */
trait AnswersShortcuts
{
    /**
     * Só age onde o botão também apareceria; política negada, ticket sumido ou ação desconhecida não dizem nada (a tela pode estar velha).
     * A paleta manda o `$ticketId` do rótulo que mostrou ("Assumir 2026-0009"): se a conversa aberta já é outra, não age nela.
     */
    #[On('ticket-shortcut')]
    public function shortcut(string $action, ?int $ticketId = null): void
    {
        $ticket = Ticket::find($this->ticketId);

        if ($ticket === null || ($ticketId !== null && $ticketId !== $ticket->id)) {
            return;
        }

        if ($action === 'claim' && $this->user()->can('claim', $ticket)) {
            $this->claim();
        } elseif ($action === 'close' && $this->user()->can('close', $ticket)) {
            $this->openPanel('close');
        }
    }
}
