@props([
    'src' => null,
    'name' => '',
    'shape' => 'round',
    'size' => 'md',
    'single' => false,
    'decorative' => false,
    'accent' => false,
])

@php
    $round = $shape === 'round';
    // 96 px (Perfil): o Flux para em `xl` (64 px), então o tamanho e a letra crescem por classe.
    $big = $size === '2xl';
    $fluxSize = $big ? 'xl' : $size;
    // O mesmo raio que o `flux:avatar` aplica ao monograma, para a foto cobrir exatamente a moldura dele.
    $radius = $round ? 'rounded-full' : match ($size) {
        'xl' => 'rounded-xl',
        'sm' => 'rounded-md',
        'xs' => 'rounded-sm',
        default => 'rounded-lg',
    };
    // Sem nome não há o que anunciar (e `aria-label=""` seria ruído): o avatar vira decorativo.
    $decorative = $decorative || trim((string) $name) === '';
    $initials = $single && trim((string) $name) !== '' ? mb_strtoupper(mb_substr(trim((string) $name), 0, 1)) : null;
@endphp

{{-- O monograma está sempre embaixo; a foto o cobre e, se falhar ao carregar (URL vencida, 404), some e deixa o monograma à vista. --}}
<span
    @if ($src) x-data="{ failed: false }" @endif
    @if ($decorative) aria-hidden="true" @else role="img" aria-label="{{ $name }}" @endif
    {{ $attributes->class('relative inline-flex flex-none') }}
>
    <flux:avatar :name="$name" :initials="$initials" :circle="$round" :size="$fluxSize" :class="($accent ? 'bg-accent text-accent-foreground' : 'bg-accent-soft text-ink-2').($big ? ' size-24 text-3xl' : '')" aria-hidden="true" />
    @if ($src)
        <img
            src="{{ $src }}"
            alt=""
            loading="lazy"
            x-show="! failed"
            x-on:error="failed = true"
            class="absolute inset-0 size-full object-cover {{ $radius }}"
        >
    @endif
</span>
