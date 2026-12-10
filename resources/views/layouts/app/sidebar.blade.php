<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-surface">
        {{-- Primeiro foco da página: pula a barra lateral (WCAG 2.4.1). --}}
        <a href="#conteudo" class="sr-only focus:not-sr-only focus:fixed focus:start-2 focus:top-2 focus:z-50 focus:rounded-md focus:bg-surface focus:px-3 focus:py-2 focus:text-sm focus:text-ink focus:shadow-md focus:outline-2 focus:outline-accent-content">Pular para o conteúdo</a>
        {{-- --sidebar-bg: fundo da sidebar, também usado no anel do ponto da Fila (uma só fonte para as duas cores). --}}
        <flux:sidebar sticky collapsible class="border-e border-line bg-(--sidebar-bg) [--sidebar-bg:var(--color-canvas)]">
            <flux:sidebar.header class="in-data-flux-sidebar-collapsed-desktop:flex-col in-data-flux-sidebar-collapsed-desktop:items-center in-data-flux-sidebar-collapsed-desktop:gap-3">
                {{-- Fechada, o Flux tira a marca do fluxo no hover e só então mostra o botão de colapso: sem mouse (toque, teclado) não haveria como
                     reabrir, e o sino pulava de lugar. Aqui a marca fica fixa e o botão fica sempre à vista. A ordem do DOM é a ordem visual nos dois
                     estados (marca, botão, sino): o Tab segue o que se vê. --}}
                <x-app-logo :sidebar="true" href="{{ route('inbox') }}" aria-label="{{ \App\Settings\CompanySettings::logoUrl() === null ? mb_strtoupper(mb_substr(trim(\App\Settings\CompanySettings::name()), 0, 1)).' ' : '' }}{{ trim(\App\Settings\CompanySettings::name()) }}" wire:navigate class="in-data-flux-sidebar-collapsed-desktop:in-data-flux-sidebar-active:static! in-data-flux-sidebar-collapsed-desktop:in-data-flux-sidebar-active:opacity-100!" />
                <flux:sidebar.collapse tooltip="Recolher ou expandir menu" class="in-data-flux-sidebar-collapsed-desktop:static! in-data-flux-sidebar-collapsed-desktop:opacity-100!" />
                <livewire:alerts.bell />
            </flux:sidebar.header>

            @php
                $nav = app(\App\Support\Navigation::class);
                $entry = $nav->settingsEntry(auth()->user());
            @endphp

            <flux:sidebar.nav>
                {{-- Busca Ctrl+K (resources/js/command-palette.js): o atalho abre o mesmo modal. --}}
                <flux:sidebar.item icon="magnifying-glass" as="button" type="button" data-palette-open aria-label="Buscar Ctrl K" aria-keyshortcuts="Control+K Meta+K" data-test="palette-open">
                    Buscar
                    <x-slot:icon-trailing><span data-palette-hint aria-hidden="true" class="font-mono text-xs text-ink-3 in-data-flux-sidebar-collapsed-desktop:hidden">Ctrl K</span></x-slot:icon-trailing>
                </flux:sidebar.item>

                @foreach ($nav->primary(auth()->user()) as $item)
                    {{-- A Fila é um componente próprio: os selos se atualizam ao vivo (Livewire), o resto do menu só ao navegar. --}}
                    @if ($item->route === 'inbox')
                        <livewire:navigation.queue-item :current="request()->routeIs($item->match)" />
                    @else
                        <flux:sidebar.item :href="route($item->route)" :current="request()->routeIs($item->match)" aria-label="{{ $item->label }}" wire:navigate>
                            <x-slot:icon>
                                <flux:icon :icon="$item->icon" class="size-4" />
                            </x-slot:icon>
                            {{ $item->label }}
                        </flux:sidebar.item>
                    @endif
                @endforeach

                @if ($entry !== null)
                    <flux:sidebar.item icon="cog-6-tooth" :href="route($entry->route)" :current="$nav->settingsActive(auth()->user())" class="mt-3" data-test="settings-entry" aria-label="Configuração" wire:navigate>
                        Configuração
                    </flux:sidebar.item>
                @endif
            </flux:sidebar.nav>

            <flux:spacer />

            <x-desktop-user-menu :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Cabeçalho de celular: só o botão da gaveta; o menu de usuário fica na gaveta -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />
        </flux:header>

        {{ $slot }}

        <x-confirm-dialog />

        <dialog id="command-palette" aria-label="Busca" class="m-auto mt-[12vh] w-[calc(100vw-2rem)] max-w-lg rounded-xl border border-line bg-surface p-4 text-ink shadow-xl backdrop:bg-black/40">
            <livewire:search.palette defer />
        </dialog>

        @persist('toast')
            <flux:toast.group position="bottom center">
                <flux:toast />
            </flux:toast.group>
        @endpersist

        <x-restart-overlay />

        @fluxScripts
    </body>
</html>
