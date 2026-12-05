<?php

namespace App\Services\Bot\Effects;

use App\Actions\Contacts\ContactTags;
use App\Enums\TagScope;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Log;

/** As etiquetas que o bot aplica e consulta, no contato ou no ticket conforme o escopo. */
final class LiveTags
{
    public function __construct(private readonly Ticket $ticket) {}

    public function tag(Tag $tag): void
    {
        if ($tag->scope !== TagScope::CONTATO) {
            $this->ticket->tags()->syncWithoutDetaching([$tag->id]);

            return;
        }

        $contact = $this->ticket->contact()->first();

        // Pelo `ContactTags`: trava, limite de etiquetas e aviso às telas. O limite não derruba o fluxo, só fica no log.
        if ($contact !== null && app(ContactTags::class)->add($contact, $tag->id) === ContactTags::LIMIT) {
            Log::info('Bot não aplicou a etiqueta: o contato já tem o máximo de etiquetas.', ['ticket_id' => $this->ticket->id, 'tag_id' => $tag->id]);
        }
    }

    public function hasTag(Tag $tag): bool
    {
        return $this->tagOwner($tag)?->whereKey($tag->id)->exists() ?? false;
    }

    /**
     * Onde a etiqueta mora, ou nulo se o contato não existe mais: efeito opcional, o fluxo do bot segue.
     *
     * @return BelongsToMany<Tag, Contact>|BelongsToMany<Tag, Ticket>|null
     */
    private function tagOwner(Tag $tag): ?BelongsToMany
    {
        return $tag->scope === TagScope::CONTATO ? $this->ticket->contact()->first()?->tags() : $this->ticket->tags();
    }
}
