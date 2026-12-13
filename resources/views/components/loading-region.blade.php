@props(['target', 'busy' => null, 'label' => 'Carregando…'])

{{-- Região que recarrega (filtro, busca, página): o conteúdo de antes esmaece a partir de 100 ms e, passado 1 s (`.longest`), fica invisível mas ocupa o mesmo espaço (sem pulo de altura) enquanto o esqueleto o cobre. Resposta de até 1 s (a do staging leva 300 a 500 ms) não pisca esqueleto. O leitor de tela ouve o role="status", sempre renderizado e só com texto durante a carga; ele é irmão da região (fora do aria-busy: o leitor de tela pode segurar os avisos de uma região ocupada); aria-busy cai também quando o pedido falha. `busy` são ações que só avisam (abrir a ficha), sem esqueleto. --}}
@php($all = $busy ? $target.','.$busy : $target)
<p role="status" class="sr-only"><span wire:loading.delay.shorter wire:target="{{ $all }}">{{ $label }}</span></p>
<div {{ $attributes->class('relative') }} wire:loading.delay.shorter.attr="aria-busy" wire:target="{{ $all }}">
    <div wire:loading.delay.shorter.class="opacity-60" wire:loading.delay.longest.class="invisible" wire:target="{{ $target }}">{{ $slot }}</div>
    <div class="skeleton-fade pointer-events-none absolute inset-0 overflow-hidden" wire:loading.delay.longest wire:target="{{ $target }}">{{ $skeleton }}</div>
</div>
