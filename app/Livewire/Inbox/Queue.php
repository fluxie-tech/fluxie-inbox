<?php

namespace App\Livewire\Inbox;

use App\Livewire\Concerns\ForgetsMissingTag;
use App\Livewire\Inbox\Concerns\RefreshesOnContactUpdate;
use App\Models\User;
use App\Services\Inbox\TicketQueueQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * A Fila (cabeçalho, abas, lista e cards), filha do `Inbox`: clicar num card, enviar ou abrir painel não a redesenha; ela só
 * se redesenha por evento da fila, busca, aba, etiqueta, ordem ou densidade. O card aberto é destacado pelo navegador (store
 * `openTicket`); `$openTicketId` só o informa ao servidor (abrir o grupo da automação, filtrar `showsContact`).
 */
class Queue extends Component
{
    use ForgetsMissingTag;
    use RefreshesOnContactUpdate;

    /** Vale só nesta requisição (propriedade privada não persiste): `messageArrived` a liga. */
    private bool $animate = false;

    #[Url]
    public string $tab = 'todos';

    /** Busca da Fila por nome, telefone ou protocolo (a lupa do cabeçalho); vazia não filtra. */
    public string $search = '';

    /** Filtro da lista por etiqueta. */
    #[Url]
    public ?int $tagId = null;

    /** O ticket aberto na conversa; o navegador o acerta sem requisição (`$set(..., false)`), então não é `#[Locked]`. */
    public ?int $openTicketId = null;

    public function mount(?int $openTicketId = null): void
    {
        $this->openTicketId = $openTicketId;
        $this->forgetMissingTag();
    }

    /**
     * Qualquer evento da fila só pede nova leitura do banco; o texto nunca viaja pelo websocket.
     * Só a Fila ouve o visto (`.ticket.seen`): o selo de não lidas some, nada mais muda.
     */
    #[On('echo-private:inbox,.ticket.updated')]
    #[On('echo-private:inbox,.ticket.seen')]
    #[On('echo-private:inbox,.channel.status')]
    #[On('contact-saved')]
    #[On('realtime-reconnected')]
    // As etiquetas mudaram no painel (ficha do contato ou etiquetas da conversa): o card se atualiza na hora, sem esperar o websocket.
    #[On('tags-changed')]
    // A densidade da fila mudou no menu do usuário: o card se redesenha no modo novo.
    #[On('queue-density-changed')]
    public function refresh(): void {}

    /** Só a mensagem que chegou anima a fila (View Transition do Livewire); toda outra requisição pula a transição no `render()`. */
    #[On('echo-private:inbox,.message.created')]
    public function messageArrived(): void
    {
        $this->animate = true;
    }

    /**
     * Depois de Assumir/enviar, o card troca de seção: redesenha e só então avisa o navegador, que rola até o card na seção nova.
     * O `Inbox` despacha `queue-reveal` com `id`.
     */
    #[On('queue-reveal')]
    public function reveal(int $id): void
    {
        $this->dispatch('queue-revealed', ticketId: $id);
    }

    /** Ordem da Fila gravada na conta; valor que não é uma das ordens é ignorado. */
    public function setQueueSort(string $sort): void
    {
        $this->user()->chooseQueueSort($sort);
    }

    private function user(): User
    {
        $user = auth()->user();
        assert($user instanceof User);

        return $user;
    }

    protected function openTicketIdForContact(): ?int
    {
        return $this->openTicketId;
    }

    public function render(): View
    {
        if (! $this->animate) {
            $this->skipTransition();
        }

        $user = $this->user();

        return view('livewire.inbox.queue', [
            ...app(TicketQueueQuery::class)->queue($user, $this->tab, $this->tagId, $this->search, $user->queue_sort),
            'compact' => $user->prefersCompactQueue(),
            'queueSort' => $user->queue_sort,
        ]);
    }
}
