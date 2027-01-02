<?php

namespace App\Livewire\Inbox\Concerns;

use App\Actions\Inbox\ReopenTicket;
use App\Enums\TicketStatus;
use Flux\Flux;

/**
 * O botão "Reabrir" da faixa do ticket encerrado. Usa `user()` e `selected()` do componente.
 */
trait ReopensTicket
{
    /** Recusa (prazo vencido, outro atendimento do cliente) vira aviso, não 403: a tela pode estar velha. */
    public function reopen(): void
    {
        $ticket = $this->selected();

        // Outra pessoa foi mais rápida (a tela ainda mostra a faixa do encerrado): o motivo é este, não o prazo.
        if ($ticket->status !== TicketStatus::ENCERRADO) {
            Flux::toast(text: 'Este atendimento já foi reaberto.', variant: 'warning', duration: 6000);

            return;
        }

        if (! $this->user()->can('reopen', $ticket) || ! app(ReopenTicket::class)($ticket, $this->user())) {
            Flux::toast(text: 'Não dá para reabrir: o prazo acabou ou o cliente já tem outro atendimento.', variant: 'warning', duration: 6000);

            return;
        }

        Flux::toast(text: 'Conversa '.$ticket->protocol.' reaberta.', variant: 'success', duration: 6000);
        $this->dispatch('ticket-moved');
        // O compositor monta com a resposta; o foco vai para o campo, pronto para escrever.
        $this->dispatch('composer-focus');
        $this->notice = null;
    }
}
