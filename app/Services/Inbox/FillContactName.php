<?php

namespace App\Services\Inbox;

use App\Events\ContactUpdated;
use App\Jobs\FillContactNameJob;
use App\Models\Channel;
use App\Models\Contact;
use App\Services\Waha\WahaClient;
use App\Services\Waha\WahaContacts;
use Illuminate\Support\Facades\Cache;

use function in_array;

/**
 * Dá ao contato o nome que o WhatsApp tem para ele: primeiro o salvo na agenda do celular, senão o push name (que só preenche
 * contato sem nome). Contato editado à mão nunca muda. O nome da agenda fica marcado (`name_source`) para o push name das
 * próximas mensagens não o apagar.
 */
class FillContactName
{
    public function __invoke(Contact $contact, Channel $channel): void
    {
        $id = $contact->wa_id ?? $contact->lid;

        if ($id === null || $contact->edited_at !== null || $contact->name_source === 'google') {
            return;
        }

        $names = (new WahaContacts(new WahaClient($channel)))->contactNames($id);

        // Update condicional no banco: o nome do Google pode ter chegado durante a consulta ao WAHA, e o modelo em memória é velho.
        $open = Contact::query()->whereKey($contact->id)->whereNull('edited_at')
            ->where(fn ($q) => $q->whereNull('name_source')->orWhere('name_source', '!=', 'google'));

        $updated = 0;

        if ($names['agenda'] !== null) {
            $updated = $open->update(['name' => $names['agenda'], 'name_source' => 'agenda']);
        } elseif ($names['push'] !== null && ($contact->name === null || $contact->name === '')) {
            $updated = $open->where(fn ($q) => $q->whereNull('name')->orWhere('name', ''))->update(['name' => $names['push']]);
        }

        // Update por query não passa pelos ganchos do modelo: o aviso às telas é explícito.
        if ($updated > 0) {
            ContactUpdated::dispatch($contact->id);
        }
    }

    /** Enfileira a consulta, no máximo uma vez por dia por contato, enquanto ele não tem nome da agenda e ninguém o editou. */
    public function queueFor(Contact $contact, Channel $channel): void
    {
        if ($contact->edited_at !== null || in_array($contact->name_source, ['agenda', 'google'], true) || ! Cache::add('contact-name:'.$contact->id, 1, now()->addDay())) {
            return;
        }

        FillContactNameJob::dispatch($contact->id, $channel->id);
    }
}
