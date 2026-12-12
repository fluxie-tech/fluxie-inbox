<?php

namespace App\Livewire\Inbox\Concerns;

use App\Models\Ticket;
use Livewire\Attributes\On;

/**
 * Os ouvintes da Fila que pulam o redesenho quando o evento não muda nada do que ela mostra (`ticket.updated`, `ticket.seen`,
 * `message.created`). O componente precisa de `user()`, `unchanged()` e das propriedades `tab`, `tagId`, `search`, `drawnIds`,
 * `unreadIds`, `arriving` e `animate`.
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
        $ignored = $id !== null && $this->ignores($id);

        // A marca é consumida mesmo quando o render é pulado, mas ticket ignorado não anima o redesenho de outra chamada da requisição.
        if ($id !== null && in_array($id, $this->arriving, true)) {
            $this->arriving = array_values(array_diff($this->arriving, [$id]));
            $this->animate = $this->animate || ! $ignored;
        }

        if ($ignored) {
            $this->skipRender();
        } elseif ($id !== null && $this->unchanged()) {
            // Sem `$id` o ouvinte redesenha. Dados iguais não redesenham nem com a animação ligada: nada visível se moveu.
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
     * Só a mensagem que chegou anima a fila (View Transition do Livewire); toda outra requisição pula a transição no `render()`.
     *
     * A de entrada espera o `ticket.updated` que o `AnnounceInbound` sempre despacha em seguida (`ticketUpdated` redesenha e anima).
     * A de saída redesenha na hora (se algo visível mudou; com dados iguais o digest pula): o `ticket.updated` do envio pelo painel (`OutboundStatus::sent`) só vem depois da resposta do
     * WAHA, e não vem se o envio falhar ou ficar na caixa de saída. Efeito aceito: se o `ticket.updated` chegar antes do
     * `message.created` (a fila `realtime` pode ter mais de um worker), o id fica em `$arriving` e o próximo `ticket.updated`
     * daquele ticket anima sem mensagem nova; o limite de 10 contém o dano.
     *
     * @param  array{ticket_id?: int|string, direction?: string|null}  $payload
     */
    #[On('echo-private:inbox,.message.created')]
    public function messageArrived(array $payload = []): void
    {
        $id = $this->ticketFrom($payload);

        if ($id !== null && $this->ignores($id)) {
            $this->skipRender();

            return;
        }

        if ($id !== null && ($payload['direction'] ?? null) === 'in') {
            $this->arriving = array_slice(array_values(array_unique([...$this->arriving, $id])), -10);
            $this->skipRender();

            return;
        }

        $this->animate = true;

        if ($id !== null && $this->unchanged()) {
            $this->skipRender();
        }
    }
}
