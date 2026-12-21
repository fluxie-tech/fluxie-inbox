@props(['route', 'title', 'subtitle' => null, 'groups' => null, 'label' => 'Configuração', 'width' => 'form'])

{{-- A rota vem do chamador: numa ação do Livewire a requisição é `livewire/update`, e o nome da rota atual não serve.
     Toda a Configuração é uma coluna de 720 px (`form`, decisão 31); `account` (Minha conta) é uma coluna de 640 px. --}}
@php
    $groups ??= app(\App\Support\Navigation::class)->settingsGroups(auth()->user());
    // Um grupo só (Minha conta, 4 itens): abaixo de `sm` o item perde o ícone e encolhe o espaço, para os quatro caberem a 390 px sem rolar; a faixa só sobra 8 px à direita.
    $single = count($groups) === 1;
@endphp

<div class="mx-auto flex w-full max-w-[120rem] flex-col gap-4 max-lg:p-0 p-6 lg:flex-row lg:gap-8">
    @if ($groups !== [])
        {{-- Abaixo de `lg` a faixa rola na horizontal, sem a barra de rolagem, e vai até a borda da tela à direita (-me-4 pe-4 é o p-4 da página): o item que não cabe aparece cortado na borda, sinal de que rola. --}}
        {{-- O título do grupo é nosso: o heading do flux:navlist.group pinta zinc. Item com 40 px em toda largura. --}}
        <flux:navlist :aria-label="$label" class="shrink-0 lg:w-56">
            <div x-data="currentInView" class="flex gap-6 overflow-x-auto max-lg:-me-4 {{ $single ? 'max-lg:pe-2' : 'max-lg:pe-4' }} max-lg:[scrollbar-width:none] max-lg:[&::-webkit-scrollbar]:hidden lg:flex-col lg:gap-5 lg:overflow-visible">
                @foreach ($groups as $group => $items)
                    <div class="shrink-0">
                        {{-- Com um grupo só (Minha conta) o título repete o nome da navegação: no celular fica só para o leitor de tela, e a faixa não ganha uma linha em branco. --}}
                        <p data-test="settings-group-title" @class(['px-3 pb-1 text-xs font-semibold text-ink-3', 'max-lg:sr-only' => count($groups) === 1])>{{ $group }}</p>
                        <ul class="flex gap-1 lg:flex-col">
                            @foreach ($items as $item)
                                <li>
                                    <flux:navlist.item
                                        :href="route($item->route)"
                                        :icon="$item->icon"
                                        :current="$item->route === $route"
                                        :aria-current="$item->route === $route ? 'page' : null"
                                        {{-- Sem `.hover`: o pré-carregamento no passar do mouse é um GET de verdade, e a "última tela aberta" (RememberSettingsPage) guardaria a que só foi apontada. --}}
                                        wire:navigate
                                        class="{{ $single ? 'max-sm:px-2! max-sm:gap-0! max-sm:[&>div:first-child]:hidden' : '' }} my-0! h-10! [@media(hover:none)]:h-11! gap-2! text-ink-2! transition-colors duration-(--duration-fast) ease-(--ease-out) not-data-current:hover:bg-canvas! not-data-current:hover:text-ink! data-current:bg-accent-soft! data-current:text-accent-content!"
                                    >{{ $item->label }}</flux:navlist.item>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </flux:navlist>
    @endif

    <section @class(['w-full min-w-0 flex-1', 'max-w-180' => $width !== 'account', 'max-w-160' => $width === 'account'])>
        <x-page-header :title="$title" :subtitle="$subtitle">@isset($actions){{ $actions }}@endisset</x-page-header>

        {{ $slot }}
    </section>
</div>
