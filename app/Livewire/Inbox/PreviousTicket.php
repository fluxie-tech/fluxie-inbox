<?php

namespace App\Livewire\Inbox;

use App\Models\User;
use App\Services\Inbox\HistoryTicketView;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

use function assert;

/**
 * A folha do atendimento anterior (só leitura), por cima da conversa aberta no Inbox. Lê só o que a pessoa lê no Histórico e nada passa
 * por `Inbox::open()`: abrir a folha não marca visto, não grava evento, não troca o ticket do Inbox nem mexe no rascunho.
 */
class PreviousTicket extends Component
{
    #[Locked]
    public ?int $ticketId = null;

    #[On('previous-ticket')]
    public function show(int $id): void
    {
        $this->ticketId = $id;
    }

    /** Ao fechar a folha: solta o ticket (e o canal de presença da transcrição) e a próxima abertura começa no esqueleto, sem o anterior. */
    public function hide(): void
    {
        $this->ticketId = null;
    }

    public function render(HistoryTicketView $ticketView): View
    {
        $user = auth()->user();
        assert($user instanceof User);

        return view('livewire.inbox.previous-ticket', $ticketView->for($user, $this->ticketId));
    }
}
