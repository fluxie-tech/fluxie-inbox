<div data-newest-message-id="{{ $messages->max('id') }}" class="has-[[data-empty-state]]:flex has-[[data-empty-state]]:flex-1 has-[[data-empty-state]]:flex-col">
    @if ($hasMore)
        <div class="flex justify-center py-2" x-data="loadOlder">
            <flux:button size="sm" variant="subtle" x-on:click="run()" data-testid="load-older">Ver anteriores</flux:button>
        </div>
    @elseif ($capped)
        <flux:text size="sm" class="py-2 text-center" data-testid="load-older-capped">Para ver mensagens mais antigas, abra a conversa no Histórico depois de encerrar.</flux:text>
    @endif
    @include('livewire.inbox.transcript', ['messages' => $messages, 'notes' => $notes, 'highlightNotesAfter' => $highlightNotesAfter, 'highlightNotesSince' => $highlightNotesSince, 'readonly' => false, 'animate' => true])
</div>
