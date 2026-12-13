<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-accent="{{ \App\Settings\CompanySettings::accentPalette()->value }}">
    <head>
        @include('partials.head', ['semFila' => true])
    </head>
    <body class="min-h-screen bg-canvas text-ink antialiased">
        <main class="flex min-h-svh flex-col items-center gap-8 px-4 py-8 sm:py-12">
            {{-- Conteúdo no topo, com o mesmo respiro em todas as telas de Acesso e de erro (não centraliza na vertical). --}}
            <div class="flex w-full max-w-[400px] flex-col gap-6">
                {{-- Ação no topo (ex.: "Sair" dos Primeiros passos), opcional: <x-slot:actions>. --}}
                @isset($actions)
                    <div class="-mb-2 flex justify-end" data-auth-actions>{{ $actions }}</div>
                @endisset

                <a href="{{ route('home') }}" class="flex flex-col items-center gap-3 self-center" wire:navigate data-auth-brand>
                    <x-avatar :src="\App\Settings\CompanySettings::logoUrl()" :name="\App\Settings\CompanySettings::name()" shape="rounded" size="lg" single accent decorative />
                    <span class="text-base font-semibold tracking-tight">{{ \App\Settings\CompanySettings::name() }}</span>
                </a>

                {{-- Indicador de passos ("1 de 3"), opcional: <x-slot:steps>. --}}
                @isset($steps)
                    <div class="text-center text-xs text-ink-3" data-auth-steps>{{ $steps }}</div>
                @endisset

                {{-- Abaixo de sm não há cartão: o conteúdo cai direto sobre o canvas. --}}
                <div class="w-full sm:rounded-xl sm:border sm:border-line sm:bg-surface sm:p-8 sm:shadow-xs" data-auth-card>
                    {{ $slot }}
                </div>
            </div>

            <footer class="text-center text-xs leading-relaxed text-ink-3" data-auth-footer>
                <p>{{ \App\Settings\CompanySettings::name() }}</p>
                <p>Todo acesso é registrado na auditoria</p>
            </footer>
        </main>

        @persist('toast')
            <flux:toast.group position="bottom center">
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
