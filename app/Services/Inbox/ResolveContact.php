<?php

namespace App\Services\Inbox;

use App\Models\Contact;
use App\Support\PhoneFormat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

use function array_map;
use function array_unique;
use function in_array;
use function mb_substr;
use function preg_match;
use function sort;
use function str_ends_with;
use function trim;

/**
 * Acha ou cria o contato de um remetente do WhatsApp.
 *
 * O WhatsApp entrega parte dos remetentes como `<id>@lid`. Quando o payload traz o telefone real em
 * `SenderAlt`, ele vira a identidade do contato e o lid fica guardado ao lado.
 *
 * Duas mensagens do mesmo remetente podem chegar em workers diferentes; o lock por remetente evita
 * que ambos façam "procura, não acha, insere" e um deles estoure o índice único.
 */
class ResolveContact
{
    private const NAME_LIMIT = 120;

    public function __invoke(string $from, ?string $senderAlt = null, ?string $displayName = null): Contact
    {
        return DB::transaction(function () use ($from, $senderAlt, $displayName): Contact {
            $lid = str_ends_with($from, '@lid') ? $from : null;
            $waId = $lid === null ? $from : $this->phoneFromSenderAlt($senderAlt);
            $this->lockIdentities($from, $waId);
            $name = $displayName === null ? null : mb_substr(trim($displayName), 0, self::NAME_LIMIT);

            $contact = $this->findExisting($waId, $lid) ?? new Contact;

            $contact->wa_id ??= $waId;

            // O lid também pode mudar para o mesmo telefone: o atual substitui o guardado (e funde o registro só de lid dele).
            if ($lid !== null && $contact->lid !== $lid) {
                $this->takeLid($contact, $lid);
            }

            // O push name é o que o cliente escolheu no WhatsApp: serve de nome até alguém editar o contato; depois, nunca.
            if ($name !== null && $name !== '' && $contact->edited_at === null && ! in_array($contact->name_source, ['agenda', 'google'], true)) {
                $contact->name = $name;
            }

            $contact->save();

            return $contact;
        });
    }

    /**
     * O lid que o WAHA devolve ao consultar um número (nova conversa) segue a mesma regra da entrada: o contato ganha o lid;
     * um registro só de lid dele é fundido; o lid de outro contato com telefone fica onde está.
     */
    public function adoptLid(Contact $contact, string $lid): void
    {
        DB::transaction(function () use ($contact, $lid): void {
            $this->lockIdentities($lid, $contact->wa_id);
            // Sob a trava o estado é o do banco: outro processo pode ter dado este lid ao próprio contato.
            $contact->refresh();

            if ($contact->lid !== $lid) {
                $this->claimLid($contact, $lid);
                $contact->save();
            }
        });
    }

    /** O contato já cadastrado do telefone (com ou sem o nono dígito) ou, na falta dele, o dono do lid. */
    public function findExisting(?string $waId, ?string $lid): ?Contact
    {
        // Com e sem o nono dígito é o mesmo celular (ver `PhoneFormat::variants`); o id exato tem preferência.
        $byPhone = $waId === null ? null : Contact::query()->whereIn('wa_id', PhoneFormat::variants($waId))->orderByRaw('wa_id = ? desc', [$waId])->first();

        return $byPhone ?? ($lid === null ? null : Contact::query()->where('lid', $lid)->first());
    }

    /**
     * Contato novo recebe o lid direto: o `findExisting`, sob a trava consultiva `contact:<lid>` do `lockIdentities`, já
     * provou que o lid não tem dono. Contato existente passa pelo `claimLid`, que trata o dono anterior do lid.
     */
    private function takeLid(Contact $contact, string $lid): void
    {
        if ($contact->exists) {
            $this->claimLid($contact, $lid);

            return;
        }

        $contact->lid = $lid;
    }

    /**
     * O lid pode já pertencer a outro registro (criado antes de o telefone aparecer). Sendo um registro só de lid, ele é
     * fundido neste; qualquer outro dono (que já tem telefone) o mantém, sem violar o índice único e travar a ingestão.
     */
    private function claimLid(Contact $contact, string $lid): void
    {
        $owner = Contact::query()->where('lid', $lid)->first();

        if ($owner === null) {
            $contact->lid = $lid;

            return;
        }

        if ($owner->wa_id === null) {
            app(MergeLidContact::class)($contact, $owner);
            $contact->lid = $lid;

            return;
        }

        Log::info('Lid pertence a outro contato com telefone; mantido onde está.', ['contact_id' => $contact->id, 'owner_id' => $owner->id, 'lid' => $lid]);
    }

    /**
     * Trava o remetente e, quando o lid revela o telefone, o telefone também (em ordem fixa, para duas ingestões não se
     * travarem uma à outra): a mensagem do lid e a do telefone do mesmo cliente não correm juntas.
     */
    public function lockIdentities(string $from, ?string $waId): void
    {
        $phones = $waId === null ? [] : array_map(fn (string $id): string => 'contact:'.$id, PhoneFormat::variants($waId));
        $keys = array_unique(['contact:'.$from, ...$phones]);
        sort($keys);

        foreach ($keys as $key) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [$key]);
        }
    }

    private function phoneFromSenderAlt(?string $senderAlt): ?string
    {
        if ($senderAlt === null || ! preg_match('/^([1-9]\d{7,14})(?::\d+)?@s\.whatsapp\.net$/', $senderAlt, $m)) {
            return null;
        }

        return $m[1].'@c.us';
    }
}
