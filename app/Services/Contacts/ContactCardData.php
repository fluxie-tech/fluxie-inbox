<?php

namespace App\Services\Contacts;

use App\Enums\TicketStatus;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Google\ContactSyncStatus;
use App\Services\Google\GoogleAccount;
use App\Support\TagList;
use Illuminate\Database\Eloquent\Collection;

use function in_array;

/** O que a ficha do contato mostra além do formulário: etiquetas, sincronização com o Google e atendimentos anteriores. */
class ContactCardData
{
    private const HISTORY_LIMIT = 5;

    public function __construct(private readonly ContactSyncStatus $syncStatus, private readonly GoogleAccount $account) {}

    /**
     * `links` diz, por atendimento anterior, se o usuário o lê (`mine`) e como abri-lo. Na Fila (`compact` sem `readonly`, o único com
     * `$parent.select`): o aberto seleciona (`select`) e o encerrado abre a folha por cima da conversa (`preview`, sem `href`). Nos outros,
     * encerrado vai ao Histórico e aberto à Inbox, por link.
     *
     * @return array<string, mixed>
     */
    public function for(Contact $contact, ?int $currentTicketId, User $user, bool $compact, bool $readonly): array
    {
        $others = Ticket::query()->where('contact_id', $contact->id)->when($currentTicketId !== null, fn ($query) => $query->whereKeyNot($currentTicketId));
        $history = (clone $others)->with(['sector', 'channel', 'closeReason', 'assignee'])->latest('opened_at')->limit(self::HISTORY_LIMIT)->get();
        $historyTotal = $others->count();

        $contactTags = TagList::sortedByName($contact->tags()->get());

        $links = $this->links($history, $user, $compact, $readonly);
        $current = $currentTicketId === null ? null : Ticket::query()->select(['id', 'channel_id', 'status'])->find($currentTicketId);

        return [
            'contactTags' => $contactTags,
            'availableTags' => TagList::sortedByName(Tag::query()->ofContact()->whereNotIn('id', $contactTags->pluck('id'))->get()),
            'google' => $this->syncStatus->describe($contact),
            'canPullGoogle' => $contact->google_resource_name !== null && $this->account->isConnected(),
            'history' => $history,
            'historyTotal' => $historyTotal,
            'hasMore' => $historyTotal > self::HISTORY_LIMIT,
            'links' => $links,
            // Quem atendeu cada um, com o nome inteiro, só de quem o usuário lê (a mesma regra do setor e do link).
            'attendants' => $history->mapWithKeys(fn (Ticket $past): array => [$past->id => $links[$past->id]['mine'] ? $past->assignee?->name : null])->all(),
            // "Conversar" abre Nova conversa com o contato: em ticket ativo a conversa já está aberta, então só serve em encerrado ou sem ticket.
            'canChat' => $current === null || $current->status === TicketStatus::ENCERRADO,
            'currentChannelId' => $current?->channel_id,
        ];
    }

    /**
     * @param  Collection<int, Ticket>  $history
     * @return array<int, array{mine: bool, href: ?string, select: bool, preview: bool}>
     */
    private function links(Collection $history, User $user, bool $compact, bool $readonly): array
    {
        $readable = Ticket::query()->readableBy($user)->whereIn('id', $history->modelKeys())->pluck('id')->all();

        return $history->mapWithKeys(function (Ticket $past) use ($readable, $compact, $readonly): array {
            $mine = in_array($past->id, $readable, true);
            $closed = $past->status === TicketStatus::ENCERRADO;
            $inQueue = $compact && ! $readonly;
            $select = $mine && ! $closed && $inQueue;
            $preview = $mine && $closed && $inQueue;
            $href = match (true) {
                $preview => null,
                $mine && $closed => route('historico', ['ticketId' => $past->id]),
                $mine && ! $select => route('inbox', ['ticket' => $past->id]),
                default => null,
            };

            return [$past->id => ['mine' => $mine, 'href' => $href, 'select' => $select, 'preview' => $preview]];
        })->all();
    }

    public function hasTicket(int $contactId, int $ticketId): bool
    {
        return Ticket::query()->whereKey($ticketId)->where('contact_id', $contactId)->exists();
    }
}
