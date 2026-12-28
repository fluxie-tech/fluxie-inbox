<?php

namespace App\Livewire\Inbox\Concerns;

use App\Models\Ticket;
use Livewire\Attributes\On;

/**
 * Os ouvintes da Fila que pulam o redesenho quando o evento não muda nada do que ela mostra (`ticket.updated`, `ticket.seen`,
 * `message.created`). O componente precisa de `user()`, `unchanged()` e das propriedades `tab`, `tagId`, `search`, `drawnIds`,
 * `unreadIds`.
 */
trait SkipsUnseenTicketEvents
{
    /**
     * Pula quando o ticket nem está na lista nem a Fila poderia mostrá-lo; sem payload válido, redesenha.
     *
     * @param  array{ticket_id?: int|string}  $payload
     */
    #[On('echo-private:inbox,.ticket.updated')]
    public function ticketUpdated(array $payload = []): void
    {
        $id = $this->ticketFrom($payload);

        // Sem `$id` o ouvinte redesenha; dados iguais não redesenham: nada visível se moveu.
        if ($id !== null && ($this->ignores($id) || $this->unchanged())) {
            $this->skipRender();
        }
    }

    /**
     * O visto só zera o selo de não lidas (vai só ao canal `inbox`, e só a Fila o ouve): sem selo desenhado, nada muda.
     *
     * @param  array{ticket_id?: int|string}  $payload
     */
    #[On('echo-private:inbox,.ticket.seen')]
    public function seen(array $payload = []): void
    {
        $id = $this->ticketFrom($payload);

        if ($id === null || ! in_array($id, $this->unreadIds, true) || $this->unchanged()) {
            $this->skipRender();
        }
    }

    /** @param  array{ticket_id?: int|string}  $payload */
    private function ticketFrom(array $payload): ?int
    {
        $id = filter_var($payload['ticket_id'] ?? null, FILTER_VALIDATE_INT);

        return $id === false ? null : $id;
    }

    /** Fora da Fila: sem filtro ativo (a aba Encerrados conta como filtro), não desenhado e não visível agora. */
    private function ignores(int $id): bool
    {
        if ($this->tab !== 'todos' || $this->tagId !== null || trim($this->search) !== '') {
            return false;
        }

        return ! in_array($id, $this->drawnIds, true)
            && ! Ticket::query()->open()->visibleTo($this->user())->whereKey($id)->exists();
    }

    /**
     * O `message.created` só pede nova leitura e chega pelo navegador (`queueEvents`, em inbox-events.js), que já deixa o de entrada
     * de fora para não gastar um pedido. O de entrada espera o `ticket.updated` que o `AnnounceInbound` sempre despacha em
     * seguida (um redesenho só). O de saída redesenha na hora (se algo visível mudou; com dados iguais o digest pula): o
     * `ticket.updated` do envio pelo painel (`OutboundStatus::sent`) só vem depois da resposta do WAHA, e não vem se o envio falhar
     * ou ficar na caixa de saída. Quem anima é `Queue::render`, pela contagem de mudanças na lista.
     *
     * @param  array{ticket_id?: int|string, direction?: string|null}  $payload
     */
    public function messageArrived(array $payload = []): void
    {
        $id = $this->ticketFrom($payload);

        if ($id !== null && ($this->ignores($id) || ($payload['direction'] ?? null) === 'in' || $this->unchanged())) {
            $this->skipRender();
        }
    }
}
