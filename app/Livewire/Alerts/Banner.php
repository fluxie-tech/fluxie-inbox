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
 * As faixas fixas do topo (e a fonte dos estados do sino, `alertState`, lidos pelo alerts.js): WhatsApp fora do ar (crítico, lido do banco, então quem abre a tela depois também vê),
 * confirmação de que voltou (dispensada em 10 s no navegador) e SLA estourado dos tickets que o usuário vê.
 * A região `role="alert"` fica sempre na página, vazia, para o leitor de tela anunciar o texto quando ele aparecer.
 */
class Banner extends Component
{
    public bool $inset = false;

    public string $recovered = '';

    /** O último número de estourados desenhado: o `ticket.updated` só redesenha se ele mudou. */
    #[Locked]
    public int $breached = 0;

    /** Marca "o número mudou nesta requisição": `onTicketUpdated` a liga para o `render()` da mesma requisição não contar de novo (não persiste). */
    private bool $counted = false;

    /** @return array<string, string> */
    public function getListeners(): array
    {
        return [
            'echo-private:inbox,.channel.status' => 'onChannelStatus',
            'echo-private:users.'.Auth::id().',.Illuminate\Notifications\Events\BroadcastNotificationCreated' => '$refresh',
            'echo-private:inbox,.ticket.updated' => 'onTicketUpdated',
            'alerts-refresh' => '$refresh',
            // O "Silenciar som" do painel do sino (outro componente) chama este mesmo método.
            'mute-critical' => 'mute',
        ];
    }

    /** @param  array<string, mixed>  $payload */
    public function onChannelStatus(array $payload): void
    {
        $id = $payload['channel_id'] ?? null;
        $channel = is_numeric($id) ? Channel::query()->find((int) $id) : null;

        if (($payload['status'] ?? '') === 'WORKING' && $channel !== null) {
            $this->recovered = $channel->name;
        }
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

    public function dismissRecovered(): void
    {
        $this->recovered = '';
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
        $downSignature = $down->map(fn (Channel $channel): string => $channel->id.'@'.($channel->down_since->timestamp ?? 0))->sort()->values()->join(',');

        return view('livewire.alerts.banner', [
            'down' => $down,
            // Muda quando outro canal cai ou o mesmo cai de novo: a faixa dispensada volta (resources/js/alert-dismiss.js).
            'downSignature' => $downSignature,
            // Voltou, mas outro canal segue caído: a faixa crítica já diz isso, não mostra a confirmação por cima.
            'recovered' => $down->isEmpty() ? $this->recovered : '',
            'breached' => $this->breached,
            // O que o navegador publica no sino ("Agora") e usa para o som repetido: só nomes e número, nunca texto de cliente.
            'alertState' => ['down' => $down->pluck('name')->values()->all(), 'breached' => $this->breached, 'signature' => $downSignature],
            'canSeeChannels' => Auth::user()?->isAdmin() ?? false,
        ]);
    }
}
