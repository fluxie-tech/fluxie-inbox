<?php

use Livewire\Component;
use Livewire\Attributes\Title;

new #[Title('Aparência')] class extends Component {
    //
}; ?>

@php($accent = \App\Settings\CompanySettings::accentPalette()->value)

<section class="w-full">
    <x-pages::settings.layout route="appearance.edit" :heading="__('Appearance')" :subheading="__('Update the appearance settings for your account')">
        <div class="space-y-6">
            <x-panel title="Tema">
                {{-- O Flux guarda a escolha no navegador (localStorage) e aplica a classe `dark` na hora; as miniaturas são só desenho. --}}
                <div class="p-4">
                    <div x-data role="radiogroup" aria-label="Tema" class="grid grid-cols-3 gap-3">
                    <label class="group/tema relative flex min-h-11 cursor-pointer flex-col gap-2 rounded-lg border border-line-strong bg-surface p-2 has-checked:border-accent has-checked:bg-accent-soft forced-colors:has-checked:outline-4 forced-colors:has-checked:outline-[Highlight] has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent-content">
                        <input type="radio" name="tema" value="light" x-model="$flux.appearance" class="peer sr-only">
                        <svg viewBox="0 0 20 20" class="pointer-events-none absolute -right-2 -top-2 hidden size-5 rounded-full bg-accent p-0.5 text-accent-foreground ring-2 ring-surface peer-checked:block" aria-hidden="true"><path d="M5 10.5l3.2 3.2L15 7" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <svg viewBox="0 0 96 60" class="block h-auto w-full rounded-md" aria-hidden="true"><g data-accent="{{ $accent }}"><rect width="96" height="60" fill="#F4F7FB"/><rect width="22" height="60" fill="#FFFFFF"/><rect x="4" y="8" width="14" height="4" rx="2" class="fill-accent"/><rect x="4" y="18" width="14" height="3" rx="1.5" fill="#DFE6EF"/><rect x="4" y="25" width="14" height="3" rx="1.5" fill="#DFE6EF"/><rect x="28" y="8" width="62" height="12" rx="3" fill="#DFE6EF"/><rect x="28" y="24" width="40" height="8" rx="3" class="fill-accent"/><rect x="28" y="36" width="52" height="8" rx="3" fill="#DFE6EF"/></g></svg>
                        <span class="text-sm font-medium text-ink">{{ __('Light') }}</span>
                    </label>
                    <label class="group/tema relative flex min-h-11 cursor-pointer flex-col gap-2 rounded-lg border border-line-strong bg-surface p-2 has-checked:border-accent has-checked:bg-accent-soft forced-colors:has-checked:outline-4 forced-colors:has-checked:outline-[Highlight] has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent-content">
                        <input type="radio" name="tema" value="dark" x-model="$flux.appearance" class="peer sr-only">
                        <svg viewBox="0 0 20 20" class="pointer-events-none absolute -right-2 -top-2 hidden size-5 rounded-full bg-accent p-0.5 text-accent-foreground ring-2 ring-surface peer-checked:block" aria-hidden="true"><path d="M5 10.5l3.2 3.2L15 7" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <svg viewBox="0 0 96 60" class="block h-auto w-full rounded-md" aria-hidden="true"><g class="dark" data-accent="{{ $accent }}"><rect width="96" height="60" fill="#0D131D"/><rect width="22" height="60" fill="#151D2A"/><rect x="4" y="8" width="14" height="4" rx="2" class="fill-accent"/><rect x="4" y="18" width="14" height="3" rx="1.5" fill="#283346"/><rect x="4" y="25" width="14" height="3" rx="1.5" fill="#283346"/><rect x="28" y="8" width="62" height="12" rx="3" fill="#283346"/><rect x="28" y="24" width="40" height="8" rx="3" class="fill-accent"/><rect x="28" y="36" width="52" height="8" rx="3" fill="#283346"/></g></svg>
                        <span class="text-sm font-medium text-ink">{{ __('Dark') }}</span>
                    </label>
                    <label class="group/tema relative flex min-h-11 cursor-pointer flex-col gap-2 rounded-lg border border-line-strong bg-surface p-2 has-checked:border-accent has-checked:bg-accent-soft forced-colors:has-checked:outline-4 forced-colors:has-checked:outline-[Highlight] has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent-content">
                        <input type="radio" name="tema" value="system" x-model="$flux.appearance" class="peer sr-only">
                        <svg viewBox="0 0 20 20" class="pointer-events-none absolute -right-2 -top-2 hidden size-5 rounded-full bg-accent p-0.5 text-accent-foreground ring-2 ring-surface peer-checked:block" aria-hidden="true"><path d="M5 10.5l3.2 3.2L15 7" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <svg viewBox="0 0 96 60" class="block h-auto w-full rounded-md" aria-hidden="true"><defs><clipPath id="sys-l"><path d="M0 0H96L0 60Z"/></clipPath><clipPath id="sys-d"><path d="M96 0V60H0Z"/></clipPath></defs><g clip-path="url(#sys-l)" data-accent="{{ $accent }}"><rect width="96" height="60" fill="#F4F7FB"/><rect width="22" height="60" fill="#FFFFFF"/><rect x="4" y="8" width="14" height="4" rx="2" class="fill-accent"/><rect x="4" y="18" width="14" height="3" rx="1.5" fill="#DFE6EF"/><rect x="4" y="25" width="14" height="3" rx="1.5" fill="#DFE6EF"/><rect x="28" y="8" width="62" height="12" rx="3" fill="#DFE6EF"/><rect x="28" y="24" width="40" height="8" rx="3" class="fill-accent"/><rect x="28" y="36" width="52" height="8" rx="3" fill="#DFE6EF"/></g><g clip-path="url(#sys-d)" class="dark" data-accent="{{ $accent }}"><rect width="96" height="60" fill="#0D131D"/><rect width="22" height="60" fill="#151D2A"/><rect x="4" y="8" width="14" height="4" rx="2" class="fill-accent"/><rect x="4" y="18" width="14" height="3" rx="1.5" fill="#283346"/><rect x="4" y="25" width="14" height="3" rx="1.5" fill="#283346"/><rect x="28" y="8" width="62" height="12" rx="3" fill="#283346"/><rect x="28" y="24" width="40" height="8" rx="3" class="fill-accent"/><rect x="28" y="36" width="52" height="8" rx="3" fill="#283346"/></g></svg>
                        <span class="text-sm font-medium text-ink">{{ __('System') }}</span>
                    </label>
                    </div>
                </div>
            </x-panel>

            <x-panel title="Densidade da Fila" subtitle="Quanto cabe de conversas na tela. O botão no topo da Fila mostra a mesma escolha.">
                <div class="p-4">
                    <livewire:account.queue-density variant="segmented" />
                </div>
            </x-panel>

            <x-panel title="Atalhos de teclado" subtitle="J e K trocam de conversa, E encerra, A assume e R vai para a resposta. Aperte ? na Fila para ver todos.">
                <div class="p-4">
                    <livewire:account.keyboard-shortcuts />
                </div>
            </x-panel>
        </div>
    </x-pages::settings.layout>
</section>
