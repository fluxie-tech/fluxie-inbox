<?php

namespace App\Livewire\Inbox\Concerns;

use App\Actions\Inbox\ReopenTicket;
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

        if (! $this->user()->can('reopen', $ticket) || ! app(ReopenTicket::class)($ticket, $this->user())) {
            Flux::toast(text: 'Não dá para reabrir: o prazo acabou ou o cliente já tem outro atendimento.', variant: 'warning', duration: 6000);

            return;
        }

        Flux::toast(text: 'Ticket '.$ticket->protocol.' reaberto.', variant: 'success', duration: 6000);
        $this->dispatch('ticket-moved');
        // O compositor monta com a resposta; o foco vai para o campo, pronto para escrever.
        $this->dispatch('composer-focus');
        $this->notice = null;
    }
}
