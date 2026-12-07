{{-- Avatar do card da Fila: um `span` próprio no lugar do `x-avatar` (era 39% do custo do card). Recebe `$item` (o ticket). A chave muda com a foto: o elemento é trocado em vez de ganhar `x-data` depois de o Alpine já ter ligado. --}}
@php($src = $item->contact->avatarUrl())
<span data-testid="card-avatar" class="queue-avatar" wire:key="card-avatar-{{ $item->id }}-{{ $src ? 'f' : 'i' }}" aria-hidden="true" @if ($src) x-data="{ failed: false }" @endif>
    <span>{{ \App\Support\Initials::of($item->contact->label()) }}</span>
    @if ($src)<img src="{{ $src }}" alt="" loading="lazy" x-show="! failed" x-on:error="failed = true">@endif
</span>
