<?php

namespace App\Actions\Inbox;

use App\Actions\Contacts\CreateContact;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\SpecialContent;
use App\Support\PhoneFormat;

/** O cartão `$index` de uma mensagem de contato DESTE ticket (o id vem do navegador), já como contato cadastrado; só para quem ainda lê o ticket. */
final class ContactFromCard
{
    public function __construct(private readonly CreateContact $create) {}

    public function __invoke(User $user, int $ticketId, int $messageId, int $index): ?Contact
    {
        $readable = Ticket::query()->readableBy($user)->whereKey($ticketId)->exists();
        $message = $readable ? Message::query()->where('ticket_id', $ticketId)->where('type', 'contact')->find($messageId) : null;
        $card = $message === null ? null : (SpecialContent::contacts($message->body)[$index] ?? null);
        $phone = $card['phones'][0] ?? '';

        if ($card === null || PhoneFormat::toWaId($phone) === null) {
            return null;
        }

        return ($this->create)($phone, $card['name'])['contact'];
    }
}
