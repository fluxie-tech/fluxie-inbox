<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-accent="{{ \App\Settings\CompanySettings::accentPalette()->value }}">
    <head>
        @include('partials.head')
        {{-- Antes do flux.js: o menu lê o recolhido ao montar (public/js/sidebar-memory.js). --}}
        <script src="{{ asset('js/sidebar-memory.js') }}?v={{ \App\Support\AssetVersion::current() }}"></script>
    </head>
    <body class="min-h-dvh bg-surface">
        {{-- Primeiro foco da página: pula a barra lateral (WCAG 2.4.1). --}}
        <a href="#conteudo" class="sr-only focus:not-sr-only focus:fixed focus:start-2 focus:top-2 focus:z-50 focus:rounded-md focus:bg-surface focus:px-3 focus:py-2 focus:text-sm focus:text-ink focus:shadow-md focus:outline-2 focus:outline-accent-content">Pular para o conteúdo</a>
        {{-- --sidebar-bg: fundo da sidebar, também usado no anel do ponto da Fila (uma só fonte para as duas cores). --}}
        <flux:sidebar sticky collapsible class="w-60 max-lg:hidden border-e border-line bg-(--sidebar-bg) [--sidebar-bg:var(--color-canvas)]">
            <flux:sidebar.header class="flex-wrap in-data-flux-sidebar-collapsed-desktop:flex-col in-data-flux-sidebar-collapsed-desktop:flex-nowrap in-data-flux-sidebar-collapsed-desktop:items-center in-data-flux-sidebar-collapsed-desktop:gap-3">
                {{-- Aberto, a marca ocupa a primeira linha inteira (nome em até 2 linhas); na segunda ficam "Pessoa · Papel", o botão e o sino. Fechada, o Flux tira a marca do fluxo no hover e só então mostra o botão de colapso: sem mouse (toque, teclado) não haveria como
                     reabrir, e o sino pulava de lugar. Aqui a marca fica fixa e o botão fica sempre à vista. A ordem do DOM é a ordem visual nos dois
                     estados (marca, botão, sino): o Tab segue o que se vê. --}}
                <x-app-logo :sidebar="true" href="{{ route('inbox') }}" aria-label="{{ \App\Settings\CompanySettings::logoUrl() === null ? mb_strtoupper(mb_substr(trim(\App\Settings\CompanySettings::name()), 0, 1)).' ' : '' }}{{ trim(\App\Settings\CompanySettings::name()) }}" wire:navigate title="{{ trim(\App\Settings\CompanySettings::name()) }}" class="w-full in-data-flux-sidebar-collapsed-desktop:in-data-flux-sidebar-active:static! in-data-flux-sidebar-collapsed-desktop:in-data-flux-sidebar-active:opacity-100!" />
                {{-- Quem está logado e o papel: some com o menu recolhido. --}}
                <p data-test="sidebar-identity" title="{{ auth()->user()->name }} · {{ auth()->user()->role->label() }}" class="min-w-0 flex-1 line-clamp-2 break-words px-2 text-xs leading-4 text-ink-2 in-data-flux-sidebar-collapsed-desktop:hidden">{{ auth()->user()->name }} · {{ auth()->user()->role->label() }}</p>
                <flux:sidebar.collapse tooltip="Recolher ou expandir menu" class="in-data-flux-sidebar-collapsed-desktop:static! in-data-flux-sidebar-collapsed-desktop:opacity-100!" />
                {{-- Abaixo de `lg` o sino é o da barra superior; o `lazy` só carrega o que está à vista, então esta cópia escondida nunca pede nada (um sino, um id de áudio por tela). shortcut: girar o tablet (cruzar `lg` sem recarregar) carrega a outra cópia e o id duplica até a próxima navegação; atualizar quando isso incomodar. --}}
                <div class="max-lg:hidden" data-test="bell-slot"><livewire:alerts.bell lazy /></div>
            </flux:sidebar.header>

            @php
                $nav = app(\App\Support\Navigation::class);
                $entry = $nav->settingsEntry(auth()->user());
            @endphp

            <flux:sidebar.nav aria-label="Menu principal">
                {{-- Busca Ctrl+K (resources/js/command-palette.js): o atalho abre o mesmo modal. --}}
                <flux:sidebar.item icon="magnifying-glass" as="button" type="button" data-palette-open aria-label="Buscar Ctrl K" aria-keyshortcuts="Control+K Meta+K" data-test="palette-open">
                    Buscar
                    <x-slot:icon-trailing><span data-palette-hint aria-hidden="true" class="font-mono text-xs text-ink-3 in-data-flux-sidebar-collapsed-desktop:hidden">Ctrl K</span></x-slot:icon-trailing>
                </flux:sidebar.item>

                @foreach ($nav->primaryGroups(auth()->user()) as $groupTitle => $items)
                    {{-- O título some com o menu recolhido (trilho); o nome do grupo continua no `aria-labelledby`. --}}
                    <div role="group" aria-labelledby="nav-group-{{ \Illuminate\Support\Str::slug($groupTitle) }}" class="mt-3 flex flex-col">
                        <p id="nav-group-{{ \Illuminate\Support\Str::slug($groupTitle) }}" class="px-3 pb-1 text-xs font-semibold text-ink-3 in-data-flux-sidebar-collapsed-desktop:hidden">{{ $groupTitle }}</p>
                        @foreach ($items as $item)
                            {{-- A Fila é um componente próprio: os selos se atualizam ao vivo (Livewire), o resto do menu só ao navegar. `lazy`, como a cópia da barra: só a que está à vista carrega, e cada `ticket.updated` conta uma vez só. --}}
                            @if ($item->route === 'inbox')
                                <livewire:navigation.queue-item lazy :current="request()->routeIs($item->match)" />
                            @else
                                <flux:sidebar.item :href="route($item->route)" :current="request()->routeIs($item->match)" :aria-current="request()->routeIs($item->match) ? 'page' : null" aria-label="{{ $item->label }}" wire:navigate.hover>
                                    <x-slot:icon>
                                        <flux:icon :icon="$item->icon" class="size-4" />
                                    </x-slot:icon>
                                    {{ $item->label }}
                                </flux:sidebar.item>
                            @endif
                        @endforeach
                    </div>
                @endforeach
            </flux:sidebar.nav>

            <flux:spacer />

            @if ($entry !== null)
                <flux:sidebar.nav aria-label="Configuração">
                    <flux:sidebar.item icon="cog-6-tooth" :href="route($entry->route)" :current="$nav->settingsActive(auth()->user())" :aria-current="$nav->settingsActive(auth()->user()) ? 'page' : null" data-test="settings-entry" aria-label="Configuração" wire:navigate.hover>
                        Configuração
                    </flux:sidebar.item>
                </flux:sidebar.nav>
            @endif

            <x-desktop-user-menu :name="auth()->user()->name" />
        </flux:sidebar>

        {{-- Barra superior do celular (56 px): marca, título da tela, busca e sino. A navegação é a barra inferior; abaixo de `lg` a barra lateral fica escondida. Dentro da conversa as duas somem (app.css). --}}
        <flux:header data-top-bar class="sticky top-0 h-14 gap-1 border-b border-line bg-surface px-2! lg:hidden">
            <a href="{{ route('inbox') }}" wire:navigate aria-label="{{ trim(\App\Settings\CompanySettings::name()) }}" class="flex size-10 shrink-0 items-center justify-center rounded-lg">
                <x-avatar :src="\App\Settings\CompanySettings::logoUrl()" :name="\App\Settings\CompanySettings::name()" shape="rounded" size="sm" single accent decorative />
            </a>
            <p class="min-w-0 flex-1 truncate ps-1 text-base font-semibold text-ink">{{ $title }}</p>
            <flux:button type="button" size="sm" variant="ghost" icon="magnifying-glass" data-palette-open aria-label="Buscar" class="shrink-0" />
            <livewire:alerts.bell lazy />
        </flux:header>

        {{ $slot }}

        @include('layouts.app.bottom-bar')

        <x-confirm-dialog />

        <template data-load-error-template><x-load-error /></template>

        <dialog id="command-palette" aria-label="Busca" class="m-auto mt-[12vh] w-[calc(100vw-2rem)] max-w-[35rem] overflow-hidden rounded-xl border border-line bg-surface p-0 text-ink shadow-xl backdrop:bg-black/40">
            <livewire:search.palette defer.bundle />
        </dialog>

        {{-- A janela "Nova conversa" (evento `start-conversation`): uma vez no layout, para abrir de qualquer tela e pela paleta Ctrl+K. `defer.bundle`: carrega junto com a paleta, numa requisição só. --}}
        <livewire:inbox.new-conversation defer.bundle />

        @persist('toast')
            <flux:toast.group position="bottom center">
                <flux:toast />
            </flux:toast.group>
        @endpersist

        {{-- Fora do toast do Flux: fecha por código e conta o "fechar" por ocorrência. --}}
        @persist('alert-toast')
            <x-alert-toast />
        @endpersist

        <x-update-banner />

        <x-restart-overlay />

        @fluxScripts
    </body>
</html>
