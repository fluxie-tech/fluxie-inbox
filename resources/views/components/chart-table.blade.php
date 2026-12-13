@props(['caption'])

{{-- "Ver como tabela": os dados do gráfico em tabela, fechada por padrão. É a única tabela do gráfico (o desenho fica fora do leitor de tela). `wire:ignore.self`: o re-render do Livewire não fecha o que a pessoa abriu. O `summary.min-h-9` ganha 44 px no toque pelo app.css. --}}
<details wire:ignore.self {{ $attributes->class('group mt-3') }}>
    <summary class="inline-flex min-h-9 cursor-pointer list-none items-center gap-1 rounded-sm text-xs font-medium text-ink-2 hover:text-ink [&::-webkit-details-marker]:hidden">
        <flux:icon.chevron-right variant="micro" class="transition-transform duration-(--duration-fast) ease-(--ease-spring) group-open:rotate-90 motion-reduce:transition-none" />
        Ver como tabela
    </summary>
    <div class="mt-2 overflow-x-auto">
        <table class="w-full text-start text-sm tabular-nums [&_td]:py-1 [&_td]:pe-4 [&_th]:py-1 [&_th]:pe-4 [&_th]:text-start [&_th]:font-medium [&_th]:text-ink-2 [&_td]:text-ink [&_thead_th]:text-xs [&_thead_th]:text-ink-3">
            <caption class="sr-only">{{ $caption }}</caption>
            {{ $slot }}
        </table>
    </div>
</details>
