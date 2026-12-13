{{-- Nota privada: só a equipe vê, nunca vai ao WhatsApp. Cartão amarelo de nota (token `warn-soft`) no fluxo da conversa, sem tiques. --}}
<div wire:key="note-{{ $note->id }}" id="note-{{ $note->id }}" wire:transition="note-{{ $note->id }}" data-testid="note-card" class="group/note {{ ($first ?? false) ? '' : 'mt-2' }} rounded-xl border border-warn-line bg-warn-soft px-3 py-2 text-sm text-ink" @if ($isNew ?? false) data-new-note="{{ $note->id }}" @endif>
    <p class="mb-0.5 flex items-center gap-1 font-mono text-xs tracking-wide text-warn uppercase">
        <flux:icon.lock-closed class="size-3" />
        Nota privada · {{ $note->origin === \App\Enums\NoteOrigin::EQUIPE ? ($note->author?->name ?? 'Usuário removido') : $note->origin->label() }} · {{ $note->created_at->timezone($tz)->format('d/m H:i') }}
    </p>
    <p class="break-words whitespace-pre-wrap">{{ \App\Support\NoteBody::html($note) }}</p>
    @if ($note->user_id === auth()->id())
        <flux:button type="button" size="xs" variant="ghost" class="mt-1" wire:click="deleteNote({{ $note->id }})">Apagar</flux:button>
    @endif
</div>
