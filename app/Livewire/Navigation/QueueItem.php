<?php

namespace App\Livewire\Navigation;

use App\Models\Ticket;
use App\Support\Navigation;
use App\Support\NavItem;
use App\Support\SidebarState;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** O item "Fila" do menu com os selos de aguardando e de SLA estourado, que se atualizam sem recarregar a página. */
class QueueItem extends Component
{
    /** Se a página aberta é a Fila: o layout diz ao montar (no pedido de atualização do Livewire a rota não é a da página). */
    public bool $current = false;

    /** A cópia da barra inferior do celular (`lazy`, só carrega onde está à vista): só o selo vermelho de estourados, o mesmo número do menu lateral. */
    public bool $bar = false;

    /**
     * Os últimos números desenhados: o `ticket.updated` só redesenha se algum mudou. `unread` é o "(N)" do título da aba (vai ao navegador, não ao menu).
     *
     * @var array{waiting: int, breached: int, unread: int}
     */
    #[Locked]
    public array $counts = ['waiting' => 0, 'breached' => 0, 'unread' => 0];

    /** Marca "os números mudaram nesta requisição": `onTicketUpdated` a liga para o `render()` da mesma requisição não contar de novo (não persiste). */
    private bool $counted = false;

    /** Hora de antes da última contagem, em segundos (não persiste). */
    private float $readAt = 0.0;

    /** @return array<string, string> */
    protected function getListeners(): array
    {
        return [
            'echo-private:inbox,.ticket.updated' => 'onTicketUpdated',
            // Zerar as não lidas muda o "(N)": noutra aba vem pelo websocket; nesta, a conversa aberta avisa (`ticket-seen`, do Transcript).
            'echo-private:inbox,.ticket.seen' => 'onTicketSeen',
            'ticket-seen' => 'onTicketUpdated',
            'echo-private:users.'.Auth::id().',.Illuminate\Notifications\Events\BroadcastNotificationCreated' => '$refresh',
            'realtime-reconnected' => '$refresh',
            'alerts-refresh' => '$refresh',
        ];
    }

    /**
     * O visto de quem não pode ver o ticket (ou de ticket fechado) não muda o "(N)" desta pessoa: uma busca pela chave em vez de recontar.
     *
     * @param  array{ticket_id?: int|string}  $payload
     */
    public function onTicketSeen(array $payload = []): void
    {
        $id = filter_var($payload['ticket_id'] ?? null, FILTER_VALIDATE_INT);
        $user = Auth::user();

        if ($id !== false && $user !== null && ! Ticket::query()->open()->visibleTo($user)->whereKey($id)->exists()) {
            $this->skipRender();

            return;
        }

        $this->onTicketUpdated();
    }

    public function onTicketUpdated(): void
    {
        $counts = $this->currentCounts();

        if ($counts === $this->counts) {
            $this->skipRender();
            // Abrir uma conversa muda o título sem passar por aqui (`Inbox::open`): sem este aviso, o próximo número igual ao antigo não o corrigiria.
            $this->announceUnread($counts['unread']);
        }

        $this->counts = $counts;
        $this->counted = true;
    }

    /** `at` é a hora da leitura: a resposta que contou antes de a conversa ser aberta não pode desfazer o número que chegou depois. */
    private function announceUnread(int $count): void
    {
        $this->dispatch('queue-unread', count: $count, at: $this->readAt);
    }

    /** @return array{waiting: int, breached: int, unread: int} */
    private function currentCounts(): array
    {
        $this->readAt = microtime(true);
        $user = Auth::user();

        return $user === null ? ['waiting' => 0, 'breached' => 0, 'unread' => 0] : app(SidebarState::class)->counts($user);
    }

    /**
     * Enquanto a cópia (`lazy`, do menu lateral ou da barra) não chegou: o link sem selo, no mesmo lugar.
     *
     * @param  array<string, mixed>  $params  os parâmetros do mount (`bar`)
     */
    public function placeholder(array $params = []): View
    {
        $current = request()->routeIs('inbox');

        return ($params['bar'] ?? false)
            ? view('livewire.navigation.queue-item-bar', ['item' => $this->item(), 'badge' => 0, 'current' => $current])
            : view('livewire.navigation.queue-item', ['item' => $this->item(), 'counts' => ['waiting' => 0, 'breached' => 0, 'unread' => 0], 'current' => $current]);
    }

    private function item(): ?NavItem
    {
        $user = Auth::user();

        return $user === null ? null : collect(app(Navigation::class)->primary($user))->first(fn (NavItem $nav): bool => $nav->route === 'inbox');
    }

    public function render(): View
    {
        if (! $this->counted) {
            $this->counts = $this->currentCounts();
        }

        // O título da aba (resources/js/tab-title.js) mostra o "(N)" em qualquer tela; só chega aqui quando os números mudaram.
        $this->announceUnread($this->counts['unread']);

        // `counts` e `current` são propriedades públicas: o Livewire já as entrega à view.
        // A barra só tem o selo vermelho: o número é o de estourados, nunca o de aguardando (decisão 3).
        return $this->bar
            ? view('livewire.navigation.queue-item-bar', ['item' => $this->item(), 'badge' => $this->counts['breached']])
            : view('livewire.navigation.queue-item', ['item' => $this->item()]);
    }
}
