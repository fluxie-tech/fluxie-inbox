<?php

namespace App\Livewire\Inbox\Concerns;

use App\Models\Ticket;
use Livewire\Attributes\On;

/** O componente que usa precisa de `user()`. */
trait RefreshesForVisibleContact
{
    /**
     * Nome do contato mudou (ficha, agenda, Google): só relê se ele tem ticket que o usuário vê na fila; o resto não redesenha.
     *
     * @param  array{contact_id?: int|string}  $payload
     */
    #[On('echo-private:inbox,.contact.updated')]
    public function contactUpdated(array $payload = []): void
    {
        $contactId = filter_var($payload['contact_id'] ?? null, FILTER_VALIDATE_INT);

        if ($contactId === false || ! Ticket::query()->visibleTo($this->user())->where('contact_id', $contactId)->exists()) {
            $this->skipRender();
        }
    }
}
