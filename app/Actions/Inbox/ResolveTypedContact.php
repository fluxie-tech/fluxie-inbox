<?php

namespace App\Actions\Inbox;

use App\Actions\Contacts\CreateContact;
use App\Models\Channel;
use App\Models\Contact;
use App\Services\Inbox\ConversationNotStarted;
use App\Services\Inbox\ResolveContact;
use App\Services\Inbox\WhatsAppNumber;
use App\Support\PhoneFormat;
use Illuminate\Support\Facades\DB;

use function explode;
use function str_ends_with;

/** Telefone digitado na "Nova conversa": confere no WhatsApp antes de cadastrar, para um número sem conta não virar contato. */
final class ResolveTypedContact
{
    public function __construct(private readonly WhatsAppNumber $number, private readonly CreateContact $createContact, private readonly ResolveContact $identities) {}

    /**
     * @return array{contact: ?Contact, phoneError: ?string} contato nulo = o erro do campo telefone vem pronto
     *
     * @throws ConversationNotStarted número sem WhatsApp ou consulta indisponível
     */
    public function __invoke(string $phone, string $name, Channel $channel): array
    {
        $waId = PhoneFormat::toWaId($phone);

        if ($waId === null) {
            return ['contact' => null, 'phoneError' => 'Telefone inválido: informe o DDD e o número.'];
        }

        $known = Contact::query()->whereIn('wa_id', PhoneFormat::variants($waId))->first();

        if ($known !== null) {
            return ['contact' => $known, 'phoneError' => null];
        }

        $found = $this->number->assertExists($waId, $channel);

        // O WhatsApp registra o número como quer (sem o 9, por exemplo): o `pn` vale mais que o digitado.
        $pn = $found['pn'] ?? $waId;
        $lid = str_ends_with($found['chatId'], '@lid') ? $found['chatId'] : null;

        // Com "+", o cadastro não reinterpreta número estrangeiro como nacional (sem ele, 14155552671 ganharia o 55).
        $phone = '+'.explode('@', $pn)[0];

        $contact = DB::transaction(function () use ($pn, $phone, $lid, $name): Contact {
            $this->identities->lockIdentities($lid ?? $pn, $pn);
            // O dono do lid só serve se ainda não tem telefone: com outro telefone, é outra pessoa.
            $contact = $this->identities->findExisting($pn, null)
                ?? ($lid === null ? null : Contact::query()->where('lid', $lid)->whereNull('wa_id')->first());

            if ($contact === null) {
                // O `toWaId` acima já validou o telefone: o cadastro não recusa mais nada.
                $contact = ($this->createContact)($phone, $name)['contact'];
            } elseif ($contact->wa_id === null) {
                $contact->update(['wa_id' => $pn]);
            }

            if ($lid !== null) {
                $this->identities->adoptLid($contact, $lid);
            }

            return $contact;
        });

        return ['contact' => $contact, 'phoneError' => null];
    }
}
