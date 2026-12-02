<x-settings-page route="configuracoes.google" title="Google Contatos" subtitle="Os contatos que você edita no sistema são copiados para o Google Contatos da empresa (só de ida). Contato que nunca foi editado não é enviado.">
    @if (session('google_error'))
        <flux:callout class="mt-4" variant="danger" icon="exclamation-triangle" :text="session('google_error')" />
    @endif

    <x-panel class="mt-6" title="Conta do Google" :subtitle="$connection ? 'Conectado em '.$connection->connected_at?->timezone(config('app.display_timezone'))->format('d/m/Y H:i') : null">
        @if ($connection)
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
                <p class="min-w-0 text-sm font-semibold break-all text-ink">{{ $connection->account_email }}</p>
                <x-status-badge :status="$connection->status" />
            </div>

            @if ($connection->last_error)
                <p class="px-4 pt-3 text-xs text-danger" role="alert">Último erro: {{ $connection->last_error }}</p>
            @endif

            <dl class="grid grid-cols-1 gap-3 p-4 text-sm sm:grid-cols-3">
                <div><dt class="text-xs text-ink-3">Enviados</dt><dd class="tabular-nums text-xs text-ink">{{ $synced }} sincronizado{{ $synced === 1 ? '' : 's' }}</dd></div>
                <div><dt class="text-xs text-ink-3">Na fila</dt><dd class="tabular-nums text-xs text-ink">{{ $pending }} pendente{{ $pending === 1 ? '' : 's' }}</dd></div>
                <div><dt class="text-xs text-ink-3">Com erro</dt><dd class="tabular-nums text-xs text-ink">{{ $failed }}</dd></div>
            </dl>

            <div data-panel-footer class="flex flex-wrap gap-2 border-t border-line px-4 py-3">
                <flux:button size="sm" :href="route('configuracoes.google.redirect')" icon="arrow-path">Reconectar</flux:button>
                <flux:button size="sm" variant="danger" wire:click="disconnect" data-confirm="Desconectar o Google? O que já foi enviado continua lá." data-confirm-label="Desconectar" data-confirm-tone="danger">Desconectar</flux:button>
            </div>
        @else
            <p class="p-4 text-sm text-ink-2">Nenhuma conta conectada.</p>

            <div data-panel-footer class="border-t border-line px-4 py-3">
                <flux:button size="sm" variant="primary" icon="link" :href="route('configuracoes.google.redirect')">Conectar conta Google</flux:button>
            </div>
        @endif
    </x-panel>

    <x-panel class="mt-6" title="Novos clientes">
        <div class="space-y-2 p-4">
            <flux:switch wire:model.live="autoCreate" label="Cadastrar e trazer do Google automaticamente" description="Quem chegar pelo WhatsApp com nome e celular entra na agenda do Google, e o cadastro que já está lá (nome, e-mail, empresa e outros) vem para a ficha do cliente. O app nunca apaga nada no Google." />
            <p class="text-xs tabular-nums text-ink-3">{{ $autoCreated }} cadastrado{{ $autoCreated === 1 ? '' : 's' }} automaticamente</p>
            <p class="text-xs tabular-nums text-ink-3">{{ $pulled }} trazido{{ $pulled === 1 ? '' : 's' }} do Google</p>
        </div>
    </x-panel>
</x-settings-page>
