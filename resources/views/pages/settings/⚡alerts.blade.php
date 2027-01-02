<?php

use App\Support\AlertSettings;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Meus alertas')] class extends Component {
    public bool $soundMessage = true;
    public bool $soundQueue = true;
    public bool $soundAssigned = true;
    public bool $soundSla = true;
    public bool $repeat = true;
    public bool $desktop = false;
    public int $volume = AlertSettings::DEFAULT_VOLUME;

    public function mount(): void
    {
        $s = Auth::user()->alertSettings();

        $this->soundMessage = $s->soundMessage;
        $this->soundQueue = $s->soundQueue;
        $this->soundAssigned = $s->soundAssigned;
        $this->soundSla = $s->soundSla;
        $this->repeat = $s->repeat;
        $this->desktop = $s->desktopNotifications;
        $this->volume = $s->volume;
    }

    #[Computed]
    public function mutedUntil(): ?CarbonImmutable
    {
        $s = Auth::user()->alertSettings();

        return $s->criticalMuted() ? $s->muteCriticalUntil : null;
    }

    public function save(): void
    {
        $this->validate([
            'volume' => ['required', 'integer', 'between:0,100'],
            'soundMessage' => ['boolean'], 'soundQueue' => ['boolean'], 'soundAssigned' => ['boolean'],
            'soundSla' => ['boolean'], 'repeat' => ['boolean'], 'desktop' => ['boolean'],
        ]);

        $user = Auth::user();
        // O silêncio do crítico tem botão próprio; salvar as escolhas não o apaga.
        $data = AlertSettings::fromArray([
            'sound' => ['message' => $this->soundMessage, 'queue' => $this->soundQueue, 'assigned' => $this->soundAssigned, 'sla' => $this->soundSla],
            'volume' => $this->volume,
            'repeat' => $this->repeat,
            'desktop_notifications' => $this->desktop,
            'mute_critical_until' => $user->alertSettings()->muteCriticalUntil?->toIso8601String(),
        ])->toArray();

        $user->forceFill(['alert_settings' => $data])->save();
        $this->dispatch('alert-settings-updated', settings: $data);

        Flux::toast(variant: 'success', text: 'Alertas salvos.', duration: 6000);
    }

    public function mute(int $minutes): void
    {
        $user = Auth::user();

        if ($user->muteCriticalFor($minutes)) {
            $this->dispatch('alert-settings-updated', settings: $user->alertSettings()->toArray());
            unset($this->mutedUntil);
        }
    }
}; ?>

<section class="w-full">
    <x-pages::settings.layout route="alerts.edit" heading="Meus alertas" subheading="Som, repetição e balão do navegador. Valem só para o seu usuário.">
        <form wire:submit="save" class="grid gap-5">
            <x-panel title="Som por tipo" subtitle="Escolha o que toca para você.">
                <div class="grid gap-3 p-4 sm:grid-cols-2">
                    @foreach ([
                        ['soundMessage', 'Mensagem em conversa minha', 'Toca quando o cliente escreve numa conversa que é sua.'],
                        ['soundQueue', 'Conversa nova na minha fila', 'Toca quando entra uma conversa no setor em que você atende.'],
                        ['soundAssigned', 'Conversa atribuída ou transferida a mim', 'Toca quando alguém passa uma conversa para você.'],
                        ['soundSla', 'Conversa que vence logo ou está atrasada', 'Toca quando o prazo de uma conversa sua está acabando ou acabou. Desligar também cala o balão de conversa atrasada.'],
                    ] as [$model, $label, $hint])
                        <div class="rounded-lg border border-line bg-surface px-4 py-3">
                            <flux:switch wire:model="{{ $model }}" label="{{ $label }}" description="{{ $hint }}" />
                        </div>
                    @endforeach
                </div>
            </x-panel>

            <x-panel title="Repetição e balão">
                <div class="grid gap-3 p-4">
                    <div class="rounded-lg border border-line bg-surface px-4 py-3">
                        <flux:switch wire:model="repeat" label="Repetir até resolver" description="Só conversa atrasada e WhatsApp caído repetem." />
                    </div>
                    <div class="rounded-lg border border-line bg-surface px-4 py-3" x-data="desktopAlerts" x-on:click="ask()">
                        <flux:switch wire:model="desktop" label="Balão do navegador" description="Só WhatsApp caído e conversa atrasada, sem texto do cliente." />
                        <p class="mt-2 text-xs text-ink-2" role="status">
                            <span x-show="granted">Permissão do navegador: permitida.</span>
                            <span x-show="notAsked" x-cloak>Permissão do navegador: ainda não pedida. Ao ligar a chave, o navegador pergunta.</span>
                            <span x-show="denied" x-cloak>Permissão do navegador: bloqueada. Para liberar, clique no cadeado ao lado do endereço do site, abra as configurações do site e mude Notificações para Permitir. Depois, volte aqui e ligue a chave.</span>
                            <span x-show="unsupported" x-cloak>Este navegador não mostra balões.</span>
                        </p>
                    </div>
                </div>
            </x-panel>

            <x-panel title="Volume e prévia">
                <div class="space-y-2 border-b border-line px-4 py-3">
                    <label for="alert-volume" class="text-sm text-ink-2">Volume</label>
                    <div class="flex items-center gap-3">
                        <input id="alert-volume" type="range" min="0" max="100" step="5" wire:model="volume" class="h-6 w-full accent-accent" />
                        <span class="w-10 text-end tabular-nums text-xs font-semibold text-ink" x-text="$wire.volume + '%'">{{ $volume }}%</span>
                    </div>
                    <flux:error name="volume" />
                </div>

                <div class="space-y-2 px-4 py-3">
                    <p class="text-sm text-ink-2">Prévia dos sons</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach (['comum' => 'Comum', 'sla' => 'Atraso', 'critico' => 'Crítico'] as $kind => $label)
                            <flux:button type="button" icon="speaker-wave" size="sm" x-on:click="$dispatch('alerts-preview', { kind: '{{ $kind }}' })">{{ $label }}</flux:button>
                        @endforeach
                    </div>
                </div>
            </x-panel>

            <x-panel title="Silenciar o alerta crítico" subtitle="Cala só o som do WhatsApp caído. O aviso no sino continua até a conexão voltar.">
                <div class="flex flex-wrap items-center gap-2 px-4 py-3">
                    <flux:button type="button" wire:click="mute(15)" icon="bell-slash" size="sm">15 minutos</flux:button>
                    <flux:button type="button" wire:click="mute(60)" icon="bell-slash" size="sm">1 hora</flux:button>
                    @if ($this->mutedUntil)
                        <span class="text-xs text-ink-3" role="status">Silenciado até {{ $this->mutedUntil->setTimezone(config('app.display_timezone'))->format('H:i') }}</span>
                    @endif
                </div>
            </x-panel>

            <flux:button variant="primary" type="submit" size="sm" data-test="save-alerts-button" class="justify-self-start">Salvar</flux:button>
        </form>
    </x-pages::settings.layout>
</section>
