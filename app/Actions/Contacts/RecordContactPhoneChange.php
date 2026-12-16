<?php

namespace App\Actions\Contacts;

use App\Enums\AuditAction;
use App\Jobs\SyncContactToGoogleJob;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\Audit\Auditor;

/** O rastro de uma troca de número já gravada: auditoria, evento nos tickets abertos e envio ao Google. Roda dentro da transação da correção. */
final class RecordContactPhoneChange
{
    public function __invoke(User $actor, Contact $contact, ?string $from, string $to): void
    {
        $detail = ['from' => $from, 'to' => $to];
        Auditor::record(AuditAction::ContactPhoneChanged, $actor, $contact->label(), $detail);

        foreach (Ticket::query()->open()->where('contact_id', $contact->id)->get(['id']) as $ticket) {
            TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'contact_phone_changed', 'actor_user_id' => $actor->id, 'payload' => $detail]);
        }

        SyncContactToGoogleJob::dispatchWhenConnected($contact);
    }
}
