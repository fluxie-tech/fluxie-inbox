<?php

namespace App\Livewire\Inbox;

use App\Enums\QueueSort;
use App\Livewire\Concerns\ForgetsMissingTag;
use App\Livewire\Inbox\Concerns\RefreshesOnContactUpdate;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\QueueOverview;
use App\Services\Inbox\TicketQueueQuery;
use App\Support\QueueDigest;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * A Fila (cabeçalho, abas, lista e cards), filha do `Inbox`: clicar num card, enviar ou abrir painel não a redesenha; ela só
 * se redesenha por evento da fila, busca, aba, etiqueta, ordem ou densidade. O card aberto é destacado pelo navegador (store
 * `openTicket`); `$openTicketId` só o informa ao servidor (filtrar `showsContact`).
 *
 * Ela sabe o que desenhou (`$drawnIds`, `$unreadIds`): `ticket.updated` de ticket que ela não mostra nem pode mostrar e
 * `ticket.seen` de cartão sem selo não a redesenham. Canal, `contact-saved`, `tags-changed` do painel, reconexão e densidade caem em
 * `refresh()` (com digest); `contact.updated` vai ao trait `RefreshesOnContactUpdate` (sem digest: só relê se a Fila mostra o contato) e
 * `.tags.changed` ao `tagsChanged()` daqui, que esquece a etiqueta do filtro apagada e só redesenha se o digest mudou.
 * Antes de redesenhar, compara o digest dos dados visíveis (`QueueDigest`) com o do último desenho.
 *
 * @phpstan-import-type QueueData from QueueDigest
 */
class Queue extends Component
{
    use ForgetsMissingTag;
    use RefreshesOnContactUpdate;

    private const SEARCH_MAX = 100;

    /** Vale só nesta requisição (propriedade privada não persiste): `messageArrived` a liga. */
    private bool $animate = false;

    #[Url]
    public string $tab = 'todos';

    /** Busca da Fila por nome, telefone ou protocolo (a lupa do cabeçalho); vazia não filtra. */
    public string $search = '';

    /** Filtro da lista por etiqueta. */
    #[Url]
    public ?int $tagId = null;

    /** Botão "Na automação" ligado: a lista mostra só os tickets da Automação (Todos e Aguardando). */
    #[Url]
    public bool $bot = false;

    /** Ordem da conta (botão de ordem do cabeçalho); espelha a da conta (`render()` a relê; quem a grava é `setQueueSort()`). */
    public string $sort = '';

    /** O ticket aberto na conversa; o navegador o acerta sem requisição (`$set(..., false)`), então não é `#[Locked]`. */
    public ?int $openTicketId = null;

    /** @var list<int> Ids dos cartões desenhados por último (vazio na aba Encerrados); só o servidor escreve. */
    #[Locked]
    public array $drawnIds = [];

    /** @var list<int> Dos `$drawnIds`, os desenhados com não lidas. */
    #[Locked]
    public array $unreadIds = [];

    /** @var list<int> Tickets cuja mensagem do cliente chegou e cujo `ticket.updated` ainda não veio (no máximo 10). */
    #[Locked]
    public array $arriving = [];

    /** Digest (`QueueDigest`) do que foi desenhado por último; vazio na aba Encerrados. Só o servidor escreve. */
    #[Locked]
    public string $digest = '';

    /**
     * Dados lidos nesta requisição, que `unchanged()` e `render()` compartilham (propriedade privada não persiste); valem
     * só com a mesma `$dataKey`, para um `setQueueSort` na mesma requisição não desenhar a ordem velha.
     *
     * @var QueueData|null
     */
    private ?array $data = null;

    /** @var list<int|string|bool|null>|null */
    private ?array $dataKey = null;

    public function mount(?int $openTicketId = null): void
    {
        $this->openTicketId = $openTicketId;
        $this->forgetMissingTag();
        $this->normalizeTab();
    }

    /** A aba Pendentes saiu (os pendentes são o grupo "Na automação"): um link ou valor antigo abre Todos. O `#[Url]` hidrata depois do `mount`, então também se confere ao ler. */
    private function normalizeTab(): void
    {
        if ($this->tab === 'pendentes') {
            $this->tab = 'todos';
        }
    }

    /**
     * Esses eventos só pedem nova leitura do banco; o texto nunca viaja pelo websocket.
     * `ticket.updated` e `ticket.seen` têm ouvinte próprio (`ticketUpdated`, `seen`), que pula o que a Fila não desenhou.
     */
    #[On('echo-private:inbox,.channel.status')]
    #[On('contact-saved')]
    #[On('realtime-reconnected')]
    // As etiquetas mudaram no painel (ficha do contato ou etiquetas da conversa): o card se atualiza na hora, sem esperar o websocket.
    #[On('tags-changed')]
    // A densidade da fila mudou no menu do usuário: o card se redesenha no modo novo.
    #[On('queue-density-changed')]
    // Quem encerrou ou transferiu vê o card mudar na hora; o `ticket.updated` do websocket passa pela fila `realtime` e chega depois.
    #[On('ticket-moved')]
    public function refresh(): void
    {
        if ($this->unchanged()) {
            $this->skipRender();
        }
    }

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

    /**
     * Depois de Assumir/enviar, o card troca de seção: redesenha e só então avisa o navegador, que rola até o card na seção nova.
     * O `Inbox` despacha `queue-reveal` com `id`.
     */
    #[On('queue-reveal')]
    public function reveal(int $id): void
    {
        $this->dispatch('queue-revealed', ticketId: $id);
    }

    /** Etiqueta mudou em Configurações: só redesenha se algo que a Fila mostra (nome, cor, filtro) mudou. */
    #[On('echo-private:inbox,.tags.changed')]
    public function tagsChanged(): void
    {
        $this->forgetMissingTag();

        if ($this->unchanged()) {
            $this->skipRender();
        }
    }

    /** "Fora do SLA" do resumo: abre Todos em "Mais urgente", sem busca nem etiqueta, e pede ao navegador que foque o primeiro card. */
    public function showOverdue(): void
    {
        $this->tab = 'todos';
        $this->search = '';
        $this->tagId = null;
        $this->bot = false;
        $this->user()->chooseQueueSort(QueueSort::URGENTE->value);
        $this->dispatch('queue-focus-first');
    }

    /** "Limpar filtro" do estado vazio: busca, etiqueta e botão "Na automação" voltam ao padrão. */
    public function clearFilters(): void
    {
        $this->search = '';
        $this->tagId = null;
        $this->bot = false;
    }

    /** Trocar de aba desliga o botão "Na automação": voltar a Todos não o religa sozinho. */
    public function updatedTab(): void
    {
        $this->bot = false;
    }

    /** Campo da busca com teto: texto colado além do limite é cortado no servidor. */
    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, self::SEARCH_MAX);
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

    /**
     * Pula quando nada visível mudou desde o último desenho; a aba Encerrados sempre redesenha. Grava o digest lido: se a requisição
     * redesenha por outra chamada, o `render()` lê os mesmos dados (mesma `$dataKey`) e grava o mesmo digest.
     */
    private function unchanged(): bool
    {
        if ($this->tab === 'encerrados') {
            return false;
        }

        $digest = $this->digestOf($this->read());
        $same = $digest === $this->digest;
        $this->digest = $digest;

        return $same;
    }

    /** @param  QueueData  $data */
    private function digestOf(array $data): string
    {
        $user = $this->user();

        return QueueDigest::of($data, [
            'compact' => $user->prefersCompactQueue(),
            'sort' => $user->queue_sort->value,
            'tab' => $this->tab,
            'tagId' => $this->tagId,
            'search' => $this->search,
        ]);
    }

    /** O botão só vale em Todos e Aguardando; nas outras abas o valor da URL é ignorado. */
    private function botOn(): bool
    {
        return $this->bot && in_array($this->tab, ['todos', 'aguardando'], true);
    }

    /** @return list<int|string|bool|null> */
    private function dataKey(): array
    {
        return [$this->tab, $this->tagId, $this->search, $this->user()->queue_sort->value, $this->openTicketId, $this->botOn()];
    }

    /** @return QueueData */
    private function query(User $user): array
    {
        return app(TicketQueueQuery::class)->queue($user, $this->tab, $this->tagId, $this->search, $user->queue_sort, $this->botOn());
    }

    /**
     * A leitura da Fila, uma vez por requisição e por `$dataKey`. O selo do cartão aberto é zerado aqui, para o digest e o desenho
     * verem o mesmo número.
     *
     * @return QueueData
     */
    private function read(): array
    {
        $this->normalizeTab();
        $user = $this->user();
        $key = $this->dataKey();

        if ($this->data !== null && $this->dataKey === $key) {
            return $this->data;
        }

        $data = $this->query($user);

        // A Automação esvaziou com o botão ligado: ele some, e a Fila volta à lista normal em vez de ficar vazia.
        if ($this->bot && $data['tabCounts']['automacao'] === 0) {
            $this->bot = false;
            $key = $this->dataKey();
            $data = $this->query($user);
        }

        // O responsável (ou qualquer um, sem responsável) está com a conversa aberta: o visto zera o selo em instantes, e desenhá-lo
        // custaria um segundo redesenho no `ticket.seen`. Quem só espia vê o número real.
        $open = $this->drawn($data)->first(fn (Ticket $t): bool => $t->id === $this->openTicketId);
        if ($open !== null && in_array($open->assigned_user_id, [null, $user->id], true)) {
            $open->setAttribute('unread', 0);
        }

        $this->dataKey = $key;

        return $this->data = $data;
    }

    /**
     * @param  QueueData  $data
     * @return EloquentCollection<int, Ticket>
     */
    private function drawn(array $data): EloquentCollection
    {
        return $this->tab === 'encerrados' ? new EloquentCollection : $data['list'];
    }

    public function render(): View
    {
        if (! $this->animate) {
            $this->skipTransition();
        }

        $user = $this->user();
        $data = $this->read();
        $drawn = $this->drawn($data);

        $this->sort = $user->queue_sort->value;
        $this->digest = $this->tab === 'encerrados' ? '' : $this->digestOf($data);
        $this->drawnIds = array_values(array_map(intval(...), $drawn->modelKeys()));
        $this->unreadIds = array_values(array_map(intval(...), $drawn->filter(fn (Ticket $t): bool => $t->getAttribute('unread') > 0)->modelKeys()));

        return view('livewire.inbox.queue', [
            ...$data,
            'compact' => $user->prefersCompactQueue(),
            'dividerBefore' => $this->botOn() || trim($this->search) !== '' ? null : QueueOverview::dividerBefore($data['list'], $user->queue_sort),
            'botOn' => $this->botOn(),
        ]);
    }
}
