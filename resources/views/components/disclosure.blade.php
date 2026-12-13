@props(['title', 'open' => true, 'testid' => null, 'remember' => null])

{{-- Bloco recolhível (visual do accordion do Flux, que é Pro). `wire:ignore.self`: o re-render do Livewire não desfaz o que o usuário abriu ou fechou. Com `remember` (chave estável), o navegador guarda a escolha (resources/js/details-memory.js). --}}
<details wire:ignore.self @if ($remember) x-data="detailsMemory('{{ $remember }}', {{ $open ? 'true' : 'false' }})" x-on:toggle="remember" @endif @if ($testid) data-testid="{{ $testid }}" @endif @if ($open) open @endif {{ $attributes->class('group border-t border-line py-0.5 first:border-t-0') }}>
    <summary class="flex min-h-9 cursor-pointer list-none items-center justify-between gap-2 text-sm font-semibold text-ink-3 [&::-webkit-details-marker]:hidden">
        <span>{{ $title }}</span>
        <flux:icon.chevron-down variant="micro" class="transition-transform duration-(--duration-fast) ease-(--ease-spring) group-open:rotate-180 motion-reduce:transition-none" />
    </summary>
    <div class="pb-2">
        {{ $slot }}
    </div>
</details>
