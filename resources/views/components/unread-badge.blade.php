@props(['count'])

<span data-unread-badge data-testid="card-unread" class="min-w-5 shrink-0 rounded-full bg-accent px-1.5 text-center tabular-nums text-xs font-semibold text-accent-foreground">@php($shown = $count > 99 ? '99+' : $count)<span x-data="countTo" data-count-to="{{ $shown }}"><span data-count-live aria-hidden="true" wire:ignore>{{ $shown }}</span></span><span class="sr-only">mensagens não lidas: {{ $count }}</span></span>
