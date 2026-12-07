{{-- Raiz `contents` para não mudar o layout; a viva leva a âncora do envio (`ConcurrentReply`), a selada não. --}}
<div @if ($live) data-newest-message-id="{{ $anchor }}" @endif class="contents">
    @include('livewire.inbox.timeline', ['timeline' => $timeline, 'quoted' => $quoted, 'hasLead' => ! $oldest, 'readonly' => false, 'animate' => $live, 'recentIds' => $recentIds, 'tz' => $tz, 'highlightNotesAfter' => $highlightNotesAfter, 'highlightNotesSince' => $highlightNotesSince, 'resendOn' => '$parent.$parent'])
</div>
