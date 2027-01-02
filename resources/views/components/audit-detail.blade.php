@props(['detail', 'code', 'ip' => null])

@php
    // O começo do texto é o resumo e o resto abre embaixo dele: o texto aparece uma vez só, também para o leitor de tela.
    $long = mb_strlen($detail) > 70;
    $head = $long && preg_match('/^.{1,45}(?=\s)/su', $detail, $match) === 1 ? $match[0] : mb_substr($detail, 0, 45);
@endphp

@if ($long)
    <x-disclosure :open="false" class="border-t-0! py-0! text-sm wrap-anywhere text-ink-2 [&>summary]:font-normal [&>summary]:text-ink-2">
        <x-slot:title>{{ $head }}<span class="group-open:hidden">…</span></x-slot:title>
        {{ mb_substr($detail, mb_strlen($head)) }}
    </x-disclosure>
@else
    <span class="text-sm wrap-anywhere text-ink-2">{{ $detail }}</span>
@endif
{{-- Onde as colunas Código e IP se ocultam, os valores ficam aqui. A faixa vem de quem usa, no `class`, e é a mesma do `hidden` das colunas: cada valor é lido uma vez só. --}}
<span data-narrow-line {{ $attributes->class('hidden font-mono text-xs break-words text-ink-2') }}><span class="sr-only">Código: </span>{{ $code }}@if ($ip !== null) · <span class="sr-only">IP: </span>{{ $ip }}@endif</span>
