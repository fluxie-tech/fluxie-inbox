@props([
    'title',
    'description',
])

{{-- Alinhado ao título do Entrar: à esquerda, h1 de 20/600 e frase em ink-2. --}}
<div class="flex w-full flex-col gap-1">
    <h1 data-page-title tabindex="-1" class="text-xl font-semibold tracking-tight focus:outline-none">{{ $title }}</h1>
    <p class="text-sm text-ink-2">{{ $description }}</p>
</div>
