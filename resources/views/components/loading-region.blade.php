@props(['target', 'busy' => null, 'label' => 'Carregando…'])

{{-- Região que recarrega (filtro, busca, página): o conteúdo de antes esmaece a partir de 100 ms e, passados 300 ms, fica invisível mas ocupa o mesmo espaço (sem pulo de altura) enquanto o esqueleto o cobre. Resposta rápida não pisca. O leitor de tela ouve o role="status", sempre renderizado e só com texto durante a carga; aria-busy cai também quando o pedido falha. `busy` são ações que só avisam (abrir a ficha), sem esqueleto. --}}
@php($all = $busy ? $target.','.$busy : $target)
<div {{ $attributes->class('relative') }} wire:loading.delay.shorter.attr="aria-busy" wire:target="{{ $all }}">
    <p role="status" class="sr-only"><span wire:loading.delay.shorter wire:target="{{ $all }}">{{ $label }}</span></p>
    <div wire:loading.delay.shorter.class="opacity-60" wire:loading.delay.long.class="invisible" wire:target="{{ $target }}">{{ $slot }}</div>
    <div class="pointer-events-none absolute inset-0 overflow-hidden" wire:loading.delay.long wire:target="{{ $target }}">{{ $skeleton }}</div>
</div>
