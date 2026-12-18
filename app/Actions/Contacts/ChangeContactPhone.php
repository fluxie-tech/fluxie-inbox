<?php

namespace App\Actions\Contacts;

use App\Enums\AuditAction;
use App\Jobs\SyncContactToGoogleJob;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\Audit\Auditor;
use App\Services\Inbox\ConversationNotStarted;
use App\Services\Inbox\ResolveContact;
use App\Services\Inbox\WhatsAppNumber;
use App\Support\PhoneFormat;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

use function str_ends_with;

/** Corrige o número de WhatsApp de um contato: confere no WhatsApp, recusa número alheio e deixa o rastro (auditoria e linha do tempo). */
final class ChangeContactPhone
{
    private const UNAVAILABLE = 'Não foi possível confirmar o número agora. Tente de novo em instantes.';

    public function __construct(private readonly WhatsAppNumber $number, private readonly ResolveContact $identities) {}

    /**
     * @throws ValidationException campo `phone`, com o texto pronto para a tela
     * @throws AuthorizationException ator sem permissão (a tela já barra; aqui é a defesa em profundidade)
     */
    public function __invoke(User $actor, Contact $contact, string $phone): Contact
    {
        Gate::forUser($actor)->authorize('updatePhone', $contact);

        $typed = PhoneFormat::toWaId($phone) ?? $this->refuse('Telefone inválido: informe o DDD e o número.');
        $channel = $this->channel($contact) ?? $this->refuse(self::UNAVAILABLE);

        try {
            $found = $this->number->assertExists($typed, $channel);
        } catch (ConversationNotStarted $e) {
            $this->refuse($e->getMessage());
        }

        // O WhatsApp registra o número como quer (sem o 9, por exemplo): o `pn` vale mais que o digitado.
        $waId = $found['pn'] ?? $typed;
        $lid = str_ends_with($found['chatId'], '@lid') ? $found['chatId'] : null;

        DB::transaction(function () use ($actor, &$contact, $waId, $lid): void {
            $this->identities->lockIdentities($lid ?? $waId, $waId);
            // Relê com trava: duas correções simultâneas não gravam por cima com o mesmo "de" na auditoria.
            $contact = Contact::query()->lockForUpdate()->findOrFail($contact->id);
            $from = $contact->wa_id;
            $numberChanged = $from !== $waId;

            if (! $numberChanged && ($lid === null || $lid === $contact->lid)) {
                return;
            }

            $other = Contact::query()->whereKeyNot($contact->id)
                ->where(fn ($query) => $query->whereIn('wa_id', PhoneFormat::variants($waId))->when($lid, fn ($q) => $q->orWhere('lid', $lid)))
                ->first();

            if ($other !== null) {
                $this->refuse('Outro contato já usa este número: '.$other->label().'.');
            }

            $contact->wa_id = $waId;
            // Sem LID na consulta, fica o atual: o LID identifica a conta e a entrada de mensagens depende dele.
            $contact->lid = $lid ?? $contact->lid;
            $contact->save();

            if (! $numberChanged) {
                return;
            }

            $this->recordChange($actor, $contact, $from, $waId);
        });

        return $contact;
    }

    /** O canal do ticket mais recente do contato; sem ticket, o primeiro canal ativo e conectado. */
    private function channel(Contact $contact): ?Channel
    {
        $latest = Ticket::query()->where('contact_id', $contact->id)->latest('opened_at')->latest('id')->first(['channel_id']);

        return Channel::query()->where('active', true)->find($latest?->channel_id)
            ?? Channel::query()->where('active', true)->orderBy('id')->get()->first(fn (Channel $channel): bool => $channel->isConnected());
    }

    /** O rastro de uma troca de número já gravada: auditoria, evento nos tickets abertos e envio ao Google. Roda dentro da transação da correção. */
    private function recordChange(User $actor, Contact $contact, ?string $from, string $to): void
    {
        $detail = ['from' => $from, 'to' => $to];
        Auditor::record(AuditAction::ContactPhoneChanged, $actor, $contact->label(), $detail);

        foreach (Ticket::query()->open()->where('contact_id', $contact->id)->get(['id']) as $ticket) {
            TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'contact_phone_changed', 'actor_user_id' => $actor->id, 'payload' => $detail]);
        }

        SyncContactToGoogleJob::dispatchWhenConnected($contact);
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['phone' => $message]);
    }
}
