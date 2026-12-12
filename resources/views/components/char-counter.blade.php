@props(['value', 'max'])

{{-- Contador "n / máx" de um campo de texto; passa do máximo em `danger` (o número já diz, a cor só reforça). --}}
@php($length = mb_strlen((string) $value))
<p {{ $attributes->class(['text-end text-xs tabular-nums', $length > $max ? 'text-danger' : 'text-ink-3']) }}>{{ $length }} / {{ $max }}</p>
