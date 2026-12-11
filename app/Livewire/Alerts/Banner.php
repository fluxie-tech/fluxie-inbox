<?php

namespace App\Livewire\Alerts;

use App\Models\Channel;
use App\Services\Alerts\AlertRecipients;
use App\Support\ConnectionState;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A fonte dos estados do sino e do toast (`alertState`, lidos pelo alerts.js): WhatsApp fora do ar (lido do banco, então quem abre a tela depois também vê)
 * e SLA estourado dos tickets que o usuário vê. Não desenha nada: o anúncio ao leitor de tela é do toast (`role="alert"`, alert-toast.blade.php) e o texto do sino é do `alertBell`.
 */
class Banner extends Component
{
    /** O último número de estourados desenhado: o `ticket.updated` só redesenha se ele mudou. */
    #[Locked]
    public int $breached = 0;

    /** Marca "o número mudou nesta requisição": `onTicketUpdated` a liga para o `render()` da mesma requisição não contar de novo (não persiste). */
    private bool $counted = false;

    /** @return array<string, string> */
    public function getListeners(): array
    {
        return [
            'echo-private:inbox,.channel.status' => '$refresh',
            'echo-private:users.'.Auth::id().',.Illuminate\Notifications\Events\BroadcastNotificationCreated' => '$refresh',
            'echo-private:inbox,.ticket.updated' => 'onTicketUpdated',
            'alerts-refresh' => '$refresh',
            // O "Silenciar som" do painel do sino (outro componente) chama este mesmo método.
            'mute-critical' => 'mute',
        ];
    }

    public function onTicketUpdated(): void
    {
        $count = $this->breachedCount();

        if ($count === $this->breached) {
            $this->skipRender();

            return;
        }

        $this->breached = $count;
        $this->counted = true;
    }

    private function breachedCount(): int
    {
        $user = Auth::user();

        return $user === null ? 0 : app(AlertRecipients::class)->breachedFor($user)->count();
    }

    public function mute(int $minutes): void
    {
        $user = Auth::user();

        if ($user?->muteCriticalFor($minutes)) {
            $this->dispatch('alert-settings-updated', settings: $user->alertSettings()->toArray());
        }
    }

    public function render(): View
    {
        if (! $this->counted) {
            $this->breached = $this->breachedCount();
        }

        $down = ConnectionState::down();
        // Muda quando outro canal cai ou o mesmo cai de novo: é a ocorrência que o toast que fica conta como fechada.
        $downSignature = $down->map(fn (Channel $channel): string => $channel->id.'@'.($channel->down_since->timestamp ?? 0))->sort()->values()->join(',');

        return view('livewire.alerts.banner', [
            // O que o navegador publica no sino ("Agora") e usa para o som repetido: só nomes e número, nunca texto de cliente.
            'alertState' => ['down' => $down->pluck('name')->values()->all(), 'breached' => $this->breached, 'signature' => $downSignature],
        ]);
    }
}
