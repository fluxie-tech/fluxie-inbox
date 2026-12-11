{{-- Um destino da barra inferior do celular: ícone com rótulo embaixo, alvo de 44 px ou mais. `href` vira link; sem ele, botão (o "Mais", gatilho da folha). --}}
@props(['icon', 'label', 'href' => null, 'current' => false, 'badge' => 0, 'name' => null])

@php
    $classes = ['flex min-h-11 flex-1 flex-col-reverse items-center justify-end gap-0.5 pb-1.5 pt-1 text-xs font-medium focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent-content', $current ? 'text-accent-content' : 'text-ink-2'];
@endphp

@if ($href)
    <a href="{{ $href }}" wire:navigate @if ($current) aria-current="page" @endif @if ($name) aria-label="{{ $name }}" @endif {{ $attributes->class($classes) }}>
        @include('components.bottom-bar.face')
    </a>
@else
    <button type="button" @if ($current) aria-current="true" @endif @if ($name) aria-label="{{ $name }}" @endif {{ $attributes->class($classes) }}>
        @include('components.bottom-bar.face')
    </button>
@endif
