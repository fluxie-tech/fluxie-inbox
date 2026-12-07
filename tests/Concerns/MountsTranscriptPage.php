<?php

namespace Tests\Concerns;

use App\Livewire\Inbox\TranscriptPage;
use App\Models\Ticket;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/** Monta uma página da conversa direto, para testar o que o casco só delega a ela (bolha, nota, animação). */
trait MountsTranscriptPage
{
    /**
     * A conversa inteira numa página só (`from` e `to` nulos, a mais antiga); `$props` sobrescreve qualquer propriedade.
     *
     * @param  array<string, mixed>  $props
     */
    protected function transcriptPage(User $user, Ticket $ticket, array $props = []): Testable
    {
        return Livewire::actingAs($user)->test(TranscriptPage::class, [
            'ticketId' => $ticket->id,
            'pageId' => 1,
            'from' => null,
            'to' => null,
            'oldest' => true,
            'highlightNotesAfter' => 0,
            ...$props,
        ]);
    }
}
