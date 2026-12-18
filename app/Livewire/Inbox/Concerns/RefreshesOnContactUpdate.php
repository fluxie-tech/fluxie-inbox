<?php

namespace App\Livewire\Inbox\Concerns;

use App\Services\Inbox\TicketQueueQuery;
use Livewire\Attributes\On;

use function filter_var;

/** Só o ouvinte do `contact.updated`; a regra de "a fila mostra o contato" é do `TicketQueueQuery`. O componente precisa de `user()` e `openTicketIdForContact()` (o ticket que ele mostra aberto). */
trait RefreshesOnContactUpdate
{
    /**
     * Nome do contato mudou (ficha, agenda, Google): só relê se a fila mostra o contato; o resto não redesenha.
     *
     * @param  array{contact_id?: int|string}  $payload
     */
    #[On('echo-private:inbox,.contact.updated')]
    public function contactUpdated(array $payload = []): void
    {
        $contactId = filter_var($payload['contact_id'] ?? null, FILTER_VALIDATE_INT);

        if ($contactId === false || ! app(TicketQueueQuery::class)->showsContact($this->user(), $contactId, $this->openTicketIdForContact())) {
            $this->skipRender();
        }
    }
}
