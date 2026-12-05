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

        // `counted`: um evento anterior desta requisição já mudou os números; o `skipRender` valeria para a requisição toda e os perderia.
        if (! $this->counted && $counts === $this->counts) {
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

    public function render(): View
    {
        $user = Auth::user();
        if (! $this->counted) {
            $this->counts = $this->currentCounts();
        }

        $item = $user === null ? null : collect(app(Navigation::class)->primary($user))->first(fn (NavItem $nav): bool => $nav->route === 'inbox');

        return view('livewire.navigation.queue-item', [
            'item' => $item,
            'counts' => $this->counts,
        ]);
    }
}
