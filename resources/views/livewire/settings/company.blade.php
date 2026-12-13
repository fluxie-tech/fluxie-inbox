<x-settings-page route="configuracoes.empresa" title="Empresa" subtitle="Nome, logotipo e assinatura que aparecem no sistema e nas mensagens.">
    <div class="mt-6 space-y-5">
        <x-panel title="Logotipo" subtitle="Aparece no menu, na tela de login e no centro do QR do WhatsApp. Imagem quadrada com cantos arredondados; sem logotipo, usamos a inicial do nome.">
            <div class="p-4">
                <div class="mb-4 flex flex-wrap items-center gap-6">
                    <div class="flex items-center gap-2">
                        <x-avatar :src="\App\Settings\CompanySettings::logoUrl()" :name="$name" shape="rounded" size="sm" single accent decorative />
                        <span class="text-xs text-ink-3">No menu</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <x-avatar :src="\App\Settings\CompanySettings::logoUrl()" :name="$name" shape="rounded" size="lg" single accent decorative />
                        <span class="text-xs text-ink-3">Na tela de login</span>
                    </div>
                </div>
                <x-avatar-uploader model="photo" action="saveLogo" :current="\App\Settings\CompanySettings::logoUrl()" :name="$name" shape="rounded" single accent>
                    @if (\App\Settings\CompanySettings::logoUrl())
                        <flux:button size="sm" type="button" variant="ghost" icon="trash" wire:click="removeLogo" data-confirm="Remover o logotipo da empresa?" data-confirm-label="Remover" data-confirm-tone="danger" class="hover:text-danger! focus-visible:text-danger!">Remover</flux:button>
                    @endif
                </x-avatar-uploader>
            </div>
        </x-panel>

        <x-panel title="Cor do sistema" subtitle="Vale para todos. Muda a cor dos botões, da seleção e das suas mensagens; avisos e a Automação mantêm as cores próprias.">
            <div class="p-4">
                <div role="radiogroup" aria-label="Cor do sistema" class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach (\App\Enums\AccentPalette::cases() as $palette)
                        <label class="relative flex min-h-11 cursor-pointer flex-col gap-2 rounded-lg border border-line-strong bg-surface p-2 has-checked:border-accent has-checked:bg-accent-soft forced-colors:has-checked:outline-4 forced-colors:has-checked:outline-[Highlight] has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent-content">
                            <input type="radio" name="accentPalette" value="{{ $palette->value }}" wire:model.live="accentPalette" class="peer sr-only">
                            <svg viewBox="0 0 20 20" class="pointer-events-none absolute -right-2 -top-2 hidden size-5 rounded-full bg-accent p-0.5 text-accent-foreground ring-2 ring-surface peer-checked:block" aria-hidden="true"><path d="M5 10.5l3.2 3.2L15 7" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            <svg viewBox="0 0 96 60" class="block h-auto w-full rounded-md" aria-hidden="true">
                                <defs><clipPath id="cor-{{ $palette->value }}-l"><rect width="48" height="60"/></clipPath><clipPath id="cor-{{ $palette->value }}-d"><rect x="48" width="48" height="60"/></clipPath></defs>
                                <g clip-path="url(#cor-{{ $palette->value }}-l)" data-accent="{{ $palette->value }}">
                                    <rect x="0" width="48" height="60" fill="#F4F7FB"/><rect x="5" y="8" width="20" height="9" rx="3" class="fill-accent"/><rect x="9" y="11.5" width="12" height="2" rx="1" class="fill-accent-foreground"/><circle cx="37" cy="12.5" r="4.5" class="fill-accent"/><rect x="5" y="26" width="36" height="14" rx="3" class="fill-bubble-out"/><rect x="9" y="31" width="22" height="2" rx="1" fill="#0F1B2D"/><rect x="9" y="35" width="14" height="2" rx="1" fill="#0F1B2D"/>
                                </g>
                                <g clip-path="url(#cor-{{ $palette->value }}-d)" class="dark" data-accent="{{ $palette->value }}">
                                    <rect x="48" width="48" height="60" fill="#0D131D"/><rect x="53" y="8" width="20" height="9" rx="3" class="fill-accent"/><rect x="57" y="11.5" width="12" height="2" rx="1" class="fill-accent-foreground"/><circle cx="85" cy="12.5" r="4.5" class="fill-accent"/><rect x="53" y="26" width="36" height="14" rx="3" class="fill-bubble-out"/><rect x="57" y="31" width="22" height="2" rx="1" fill="#EEF3FA"/><rect x="57" y="35" width="14" height="2" rx="1" fill="#EEF3FA"/>
                                </g>
                            </svg>
                            <span class="text-sm font-medium text-ink">{{ $palette->label() }}@if ($palette === \App\Enums\AccentPalette::OCEANO) (padrão)@endif</span>
                        </label>
                    @endforeach
                </div>
                @error('accentPalette')
                    <p class="mt-2 text-xs text-danger" role="alert">{{ $message }}</p>
                @enderror
            </div>
        </x-panel>

        <x-panel title="Nome e assinatura">
            <form wire:submit="save">
                <div class="border-b border-line p-4">
                    <flux:input label="Nome fantasia" wire:model.live.debounce.300ms="name" />
                </div>

                <div data-switch-row class="flex items-center justify-between gap-3 border-b border-line px-4 py-3">
                    <div class="min-w-0">
                        <p id="signature-switch-label" class="text-sm font-medium text-ink">Assinar com o nome de quem enviou</p>
                        <p class="text-xs text-ink-3">Adicionada às mensagens enviadas pelo painel. Não vale para a Automação, legendas de arquivo nem reenvios.</p>
                    </div>
                    <flux:switch wire:model.live="signatureEnabled" aria-labelledby="signature-switch-label" />
                </div>

                <div x-data="signatureToolbar" class="border-b border-line p-4">
                    <div class="mb-1 flex gap-1" role="toolbar" aria-label="Formatação">
                        <flux:button type="button" size="sm" variant="subtle" square x-on:click="wrap('*')" aria-label="Negrito"><span class="font-bold">B</span></flux:button>
                        <flux:button type="button" size="sm" variant="subtle" square x-on:click="wrap('_')" aria-label="Itálico"><span class="italic">I</span></flux:button>
                        <flux:button type="button" size="sm" variant="subtle" square x-on:click="wrap('~')" aria-label="Tachado"><span class="line-through">S</span></flux:button>
                        <flux:button type="button" size="sm" variant="subtle" square x-on:click="wrap('```')" aria-label="Monoespaçado"><span class="font-mono">M</span></flux:button>
                    </div>
                    <div x-ref="template"><flux:textarea rows="3" aria-label="Modelo da assinatura" wire:model.live.debounce.300ms="signatureTemplate" /></div>
                    <x-char-counter :value="$signatureTemplate" :max="300" />
                    <p class="mt-1 text-xs text-ink-3">Variáveis: <code>@{{atendente}}</code> <code>@{{setor}}</code> <code>@{{empresa}}</code>. O WhatsApp não tem sublinhado.</p>
                    @error('signatureTemplate')
                        <p class="mt-1 text-xs text-danger" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="border-b border-line p-4">
                    <flux:select wire:model.live="signaturePosition" label="Posição">
                        <flux:select.option value="inicio">No início da mensagem</flux:select.option>
                        <flux:select.option value="fim">No fim da mensagem</flux:select.option>
                    </flux:select>
                </div>

                <div class="border-b border-line p-4">
                    <flux:select wire:model.live="accessContactUserId" label="Contato para acesso" description="Aparece na tela de login, só o primeiro nome.">
                        <flux:select.option value="">Automático (o administrador mais antigo)</flux:select.option>
                        @foreach ($this->admins as $admin)
                            <flux:select.option value="{{ $admin->id }}">{{ $admin->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    @error('accessContactUserId')
                        <p class="mt-1 text-xs text-danger" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="p-4">
                    <div data-preview class="rounded-lg bg-surface-2 p-3 text-sm">
                        <p class="mb-2 text-xs text-ink-3">Prévia</p>
                        <x-bubble-preview :text="$this->preview()" />
                    </div>
                </div>

                <div data-panel-footer class="flex items-center gap-3 border-t border-line px-4 py-3">
                    <flux:button size="sm" type="submit" variant="primary">Salvar alterações</flux:button>
                    @if ($saved)
                        <p class="text-sm text-ink-2" role="status">Salvo.</p>
                    @endif
                </div>
            </form>
        </x-panel>
    </div>
</x-settings-page>
