<?php

namespace App\Livewire\Navigation;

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
     * Os últimos números desenhados: o `ticket.updated` só redesenha se algum mudou.
     *
     * @var array{waiting: int, breached: int}
     */
    #[Locked]
    public array $counts = ['waiting' => 0, 'breached' => 0];

    /** Marca "os números mudaram nesta requisição": `onTicketUpdated` a liga para o `render()` da mesma requisição não contar de novo (não persiste). */
    private bool $counted = false;

    /** @return array<string, string> */
    public function getListeners(): array
    {
        return [
            'echo-private:inbox,.ticket.updated' => 'onTicketUpdated',
            'echo-private:users.'.Auth::id().',.Illuminate\Notifications\Events\BroadcastNotificationCreated' => '$refresh',
            'realtime-reconnected' => '$refresh',
            'alerts-refresh' => '$refresh',
        ];
    }

    public function onTicketUpdated(): void
    {
        $counts = $this->currentCounts();

        if ($counts === $this->counts) {
            $this->skipRender();

            return;
        }

        $this->counts = $counts;
        $this->counted = true;
    }

    /** @return array{waiting: int, breached: int} */
    private function currentCounts(): array
    {
        $user = Auth::user();

        return $user === null ? ['waiting' => 0, 'breached' => 0] : app(SidebarState::class)->counts($user);
    }

    /** Enquanto a cópia da barra (`lazy`) não chegou: o link sem selo, no mesmo lugar. */
    public function placeholder(): View
    {
        return view('livewire.navigation.queue-item-bar', ['item' => $this->item(), 'counts' => ['waiting' => 0, 'breached' => 0], 'current' => request()->routeIs('inbox')]);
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

        return view($this->bar ? 'livewire.navigation.queue-item-bar' : 'livewire.navigation.queue-item', [
            'item' => $this->item(),
            'counts' => $this->counts,
            'current' => $this->current,
        ]);
    }
}
