<div data-newest-message-id="{{ $messages->max('id') }}" class="has-[[data-empty-state]]:flex has-[[data-empty-state]]:flex-1 has-[[data-empty-state]]:flex-col">
    @include('livewire.inbox.transcript', ['messages' => $messages, 'notes' => $notes, 'highlightNotesAfter' => $highlightNotesAfter, 'highlightNotesSince' => $highlightNotesSince, 'readonly' => false, 'animate' => true])
</div>
