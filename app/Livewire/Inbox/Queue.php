<?php

namespace App\Livewire\Inbox;

use App\Enums\QueueSort;
use App\Enums\TagScope;
use App\Livewire\Concerns\ForgetsMissingTag;
use App\Livewire\Inbox\Concerns\RefreshesOnContactUpdate;
use App\Livewire\Inbox\Concerns\SkipsUnseenTicketEvents;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\QueueOverview;
use App\Services\Inbox\TicketQueueQuery;
use App\Support\ListChange;
use App\Support\QueueDigest;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

use function assert;
use function compact;
use function in_array;
use function mb_substr;
use function trim;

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
    use SkipsUnseenTicketEvents;

    /** A Fila filtra por etiqueta do contato ou da conversa. */
    private const FILTER_SCOPES = [TagScope::CONTATO, TagScope::CONVERSA];

    private const SEARCH_MAX = 100;

    /** Mais mudanças que isso no mesmo desenho: a lista inteira troca, e animar tudo só confunde (e pesa). */
    private const MAX_ANIMATED_CHANGES = 20;

    /** Selo do cartão aberto que o responsável já está vendo. */
    private const NO_UNREAD = 0;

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

    /** Já houve um desenho: o primeiro nunca anima (a lista vazia de antes não é "tudo entrou"). */
    #[Locked]
    public bool $hasDrawn = false;

    /** Este desenho mudou de 1 a 20 cards: o navegador pode deslizar a lista. Só o servidor escreve. */
    #[Locked]
    public bool $animate = false;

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

    /**
     * Pula quando nada visível mudou desde o último desenho; a aba Encerrados sempre redesenha. Grava o digest lido: se a requisição
     * redesenha por outra chamada, o `render()` lê os mesmos dados (mesma `$dataKey`) e grava o mesmo digest.
     */
    private function unchanged(): bool
    {
        return $this->tab !== 'encerrados' && $this->remembered($this->digestOf($this->read()));
    }

    /** Grava o digest lido e diz se era o mesmo do último desenho. */
    private function remembered(string $digest): bool
    {
        $same = $digest === $this->digest;
        $this->digest = $digest;

        return $same;
    }

    /** @param  QueueData  $data */
    private function digestOf(array $data): string
    {
        $user = $this->user();
        $compact = $user->prefersCompactQueue();
        $sort = $user->queue_sort->value;
        $tab = $this->tab;
        $tagId = $this->tagId;
        $search = $this->search;

        // `compact()` e não um array com chaves: a chave de um `=>` trocado por `>` ainda mudaria o digest e esconderia o esquecimento da entrada.
        return QueueDigest::of($data, compact('compact', 'sort', 'tab', 'tagId', 'search'));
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
            $open->setAttribute('unread', self::NO_UNREAD);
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
        $user = $this->user();
        $data = $this->read();
        $drawn = $this->drawn($data);

        $this->sort = $user->queue_sort->value;
        $this->digest = $this->tab === 'encerrados' ? '' : $this->digestOf($data);
        $ids = [...$drawn->map(fn (Ticket $t): int => $t->id)];

        // O navegador só desliza a lista com 1 a 20 mudanças; a conta usa os ids que a Fila já tem, sem consulta nova.
        $changes = ListChange::count($this->drawnIds, $ids);
        $this->animate = $this->hasDrawn && $changes >= 1 && $changes <= self::MAX_ANIMATED_CHANGES;

        $this->hasDrawn = true;
        $this->drawnIds = $ids;
        $this->unreadIds = [...$drawn->filter(fn (Ticket $t): bool => $t->getAttribute('unread') > 0)->map(fn (Ticket $t): int => $t->id)->all()];

        return view('livewire.inbox.queue', [
            ...$data,
            'compact' => $user->prefersCompactQueue(),
            'dividerBefore' => $this->botOn() || trim($this->search) !== '' ? null : QueueOverview::dividerBefore($data['list'], $user->queue_sort),
            'botOn' => $this->botOn(),
        ]);
    }
}
