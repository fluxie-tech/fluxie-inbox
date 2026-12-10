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
    <x-pages::settings.layout route="alerts.edit" width="split" heading="Meus alertas" subheading="Som, repetição e balão do navegador. Valem só para o seu usuário.">
        <form wire:submit="save" data-testid="split-grid" class="grid gap-5 2xl:grid-cols-2 2xl:items-start">
            <x-panel title="Som por tipo">
                <div class="border-b border-line px-4 py-3"><flux:switch wire:model="soundMessage" label="Mensagem em ticket meu" /></div>
                <div class="border-b border-line px-4 py-3"><flux:switch wire:model="soundQueue" label="Ticket novo na minha fila" /></div>
                <div class="border-b border-line px-4 py-3"><flux:switch wire:model="soundAssigned" label="Ticket atribuído ou transferido a mim" /></div>
                <div class="px-4 py-3"><flux:switch wire:model="soundSla" label="SLA perto de estourar ou estourado" description="Desligar cala o som e o balão do SLA." /></div>
            </x-panel>

            <x-panel title="Repetição e balão">
                <div class="border-b border-line px-4 py-3"><flux:switch wire:model="repeat" label="Repetir até resolver" description="Só SLA estourado e WhatsApp caído repetem." /></div>
                <div
                    class="px-4 py-3"
                    x-data="desktopAlerts"
                    x-on:click="ask()">
                    <flux:switch wire:model="desktop" label="Balão do navegador" description="Só WhatsApp caído e SLA estourado, sem texto do cliente. O navegador pede permissão." />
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
                        @foreach (['comum' => 'Comum', 'sla' => 'SLA', 'critico' => 'Crítico'] as $kind => $label)
                            <flux:button type="button" icon="speaker-wave" size="sm" x-on:click="$dispatch('alerts-preview', { kind: '{{ $kind }}' })">{{ $label }}</flux:button>
                        @endforeach
                    </div>
                </div>
            </x-panel>

            <x-panel title="Silenciar o alerta crítico" subtitle="Cala só o som do WhatsApp caído. A faixa vermelha continua até a conexão voltar.">
                <div class="flex flex-wrap items-center gap-2 px-4 py-3">
                    <flux:button type="button" wire:click="mute(15)" icon="bell-slash" size="sm">15 minutos</flux:button>
                    <flux:button type="button" wire:click="mute(60)" icon="bell-slash" size="sm">1 hora</flux:button>
                    @if ($this->mutedUntil)
                        <span class="text-xs text-ink-3" role="status">Silenciado até {{ $this->mutedUntil->setTimezone(config('app.display_timezone'))->format('H:i') }}</span>
                    @endif
                </div>
            </x-panel>

            <flux:button variant="primary" type="submit" size="sm" data-test="save-alerts-button" class="justify-self-start 2xl:col-span-2">Salvar</flux:button>
        </form>
    </x-pages::settings.layout>
</section>
