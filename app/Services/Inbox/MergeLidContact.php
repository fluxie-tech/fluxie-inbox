<?php

namespace App\Services\Inbox;

use App\Actions\Contacts\ContactTags;
use App\Enums\ClosedReason;
use App\Enums\TicketStatus;
use App\Events\ContactUpdated;
use App\Events\TicketUpdated;
use App\Models\BotSession;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

use function array_combine;
use function array_fill_keys;
use function array_filter;
use function array_map;
use function max;
use function usort;

/**
 * Funde o registro que só tem o lid no registro do telefone, quando o WhatsApp revela os dois do mesmo cliente.
 * Roda dentro da transação e do lock de `ResolveContact`. Nenhuma mensagem se perde: tickets e mensagens do lid passam para
 * o telefone e, se os dois tinham ticket aberto no mesmo canal, as conversas viram uma só.
 */
class MergeLidContact
{
    private const PROFILE_FIELDS = ['name', 'name_source', 'nickname', 'phone2', 'email', 'company', 'job_title', 'address', 'notes', 'birthday', 'urls', 'edited_at'];

    /** O espelho do Google do registro do lid não fica órfão: o telefone passa a apontar para o mesmo contato lá. */
    private const MIRROR_FIELDS = ['google_resource_name', 'google_etag', 'google_payload_hash', 'google_synced_at'];

    public function __invoke(Contact $phone, Contact $lid): void
    {
        $this->lockTicketOpening($phone, $lid);
        $this->lockBotSessions($phone, $lid);
        $this->lockContacts($phone, $lid);
        // Lidos antes das travas: o perfil mesclado parte do que o banco tem agora.
        $phone->refresh();
        $lid->refresh();
        $this->mergeOpenTickets($phone, $lid);

        Ticket::query()->where('contact_id', $lid->id)->update(['contact_id' => $phone->id]);
        Message::query()->where('contact_id', $lid->id)->update(['contact_id' => $phone->id]);

        $this->mergeProfile($phone, $lid);

        // Antes de apagar o lid (o pivô cai junto): as etiquetas do contato dos dois registros ficam no telefone.
        $this->mergeTags($phone, $lid);

        // Antes de o telefone ser salvo: o `google_resource_name` é único.
        $lid->delete();

        // As listas que ainda mostram o lid (Contatos, Histórico) se releem; o aviso sai depois do commit da fusão.
        ContactUpdated::dispatch($lid->id);
    }

    /**
     * A chave de abertura de ticket (`InboundTicket`, `StartConversation`) do telefone em cada canal em que o lid tem ticket aberto:
     * um ticket do telefone que nascesse ali durante a fusão bateria no índice único de um aberto por contato e canal.
     * Antes de qualquer outra trava, como lá; em ordem de canal.
     */
    private function lockTicketOpening(Contact $phone, Contact $lid): void
    {
        $tickets = Ticket::query()->where('contact_id', $lid->id)->where('status', '<>', TicketStatus::ENCERRADO->value)->distinct()->orderBy('channel_id')->get(['channel_id']);

        foreach ($tickets as $ticket) {
            RoutingLocks::opening($phone->id, $ticket->channel_id);
        }
    }

    /** A ordem do bot (`LiveEffects::exclusive`): sessão, contato, ticket. O `mergeTickets` abandona a sessão do ticket perdedor, então ela é travada antes de qualquer contato. */
    private function lockBotSessions(Contact $phone, Contact $lid): void
    {
        $tickets = Ticket::query()->whereIn('contact_id', [$phone->id, $lid->id])->where('status', '<>', TicketStatus::ENCERRADO->value)->select('id');

        BotSession::query()->whereIn('ticket_id', $tickets)->active()->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * Os contatos primeiro, depois os tickets: a mesma ordem do bot (`ContactTags::add` trava o contato e só então o ticket é
     * atualizado), então os dois não se esperam em ciclo. Em ordem de id; mesmo modo da tela, que não barra mensagem nem ticket.
     */
    private function lockContacts(Contact $phone, Contact $lid): void
    {
        Contact::query()->whereKey([$phone->id, $lid->id])->orderBy('id')->lock('for no key update')->get();
    }

    /** Roda dentro da transação do `ResolveContact`, com os contatos já travados. Até `ContactTags::MAX_TAGS`: o excedente do lid (as de maior id) é descartado, por decisão do dono. */
    private function mergeTags(Contact $phone, Contact $lid): void
    {
        $room = max(0, ContactTags::MAX_TAGS - $phone->tags()->count());
        $missing = $lid->tags()->whereNotIn('tags.id', $phone->tags()->select('tags.id'))->orderBy('tags.id')->limit($room)->pluck('tags.id')->all();

        $phone->tags()->attach($missing);
    }

    private function mergeOpenTickets(Contact $phone, Contact $lid): void
    {
        $phoneTickets = $this->openTickets($phone);

        foreach ($this->openTickets($lid) as $channelId => $lidTicket) {
            $phoneTicket = $phoneTickets->get($channelId);

            if ($phoneTicket !== null) {
                $this->mergeTickets($phoneTicket, $lidTicket);
            }
        }
    }

    /**
     * @return Collection<int, Ticket> abertos do contato, por canal
     */
    private function openTickets(Contact $contact): Collection
    {
        return Ticket::query()->where('contact_id', $contact->id)->where('status', '<>', TicketStatus::ENCERRADO->value)->get()->keyBy('channel_id');
    }

    /** Fica o ticket que já tem atendente; empatando, o mais antigo. O outro é encerrado como "mesclado". */
    private function mergeTickets(Ticket $first, Ticket $second): void
    {
        $ordered = [$first, $second];
        usort($ordered, fn (Ticket $x, Ticket $y): int => [$x->assigned_user_id === null, $x->opened_at->getTimestamp(), $x->id] <=> [$y->assigned_user_id === null, $y->opened_at->getTimestamp(), $y->id]);
        [$survivor, $loser] = $ordered;

        Message::query()->where('ticket_id', $loser->id)->update(['ticket_id' => $survivor->id]);
        LastInboundMark::forget($survivor->id);

        $survivor->forceFill([
            'last_inbound_at' => $this->later($survivor->last_inbound_at, $loser->last_inbound_at),
            'last_outbound_at' => $this->later($survivor->last_outbound_at, $loser->last_outbound_at),
            'first_human_reply_at' => $this->earlier($survivor->first_human_reply_at, $loser->first_human_reply_at),
            'auto_close_paused_at' => $survivor->auto_close_paused_at ?? $loser->auto_close_paused_at,
        ])->forceFill($this->mergedWait($survivor, $loser))->save();

        $loser->forceFill(['status' => TicketStatus::ENCERRADO, 'closed_at' => now(), 'closed_reason' => ClosedReason::MESCLADO, 'auto_close_paused_at' => null, 'sla_alarm_muted_at' => null])->save();
        BotSession::query()->where('ticket_id', $loser->id)->active()->update(['state' => BotSession::ABANDONED, 'waiting' => null, 'expires_at' => null, 'updated_at' => now()]);
        TicketEvent::create(['ticket_id' => $loser->id, 'type' => 'merged', 'payload' => ['into_ticket_id' => $survivor->id]]);

        TicketUpdated::dispatch($survivor);
        TicketUpdated::dispatch($loser);
    }

    /**
     * A espera do cliente na conversa única: vale a mais antiga, com as marcas de SLA dela, e só se nenhuma resposta humana
     * (de qualquer um dos dois tickets) veio depois dela. Sem isto, a espera do ticket que perdeu sumiria do painel.
     *
     * @return array<string, mixed>
     */
    private function mergedWait(Ticket $survivor, Ticket $loser): array
    {
        $columns = ['waiting_since', 'sla_warn_at', 'sla_due_at', 'sla_warned_at', 'sla_breached_at', 'sla_alarm_muted_at'];
        $waiting = array_filter([$survivor, $loser], fn (Ticket $t): bool => $t->waiting_since !== null);
        usort($waiting, fn (Ticket $x, Ticket $y): int => $x->waiting_since <=> $y->waiting_since);
        $source = $waiting[0] ?? null;
        $since = $source?->waiting_since;

        if ($source === null || $since === null || ($survivor->last_outbound_at !== null && $survivor->last_outbound_at->gte($since))) {
            return array_fill_keys($columns, null);
        }

        return array_combine($columns, array_map(fn (string $column) => $source->getAttribute($column), $columns));
    }

    private function later(?CarbonImmutable $a, ?CarbonImmutable $b): ?CarbonImmutable
    {
        return $a === null || ($b !== null && $b->gt($a)) ? $b : $a;
    }

    private function earlier(?CarbonImmutable $a, ?CarbonImmutable $b): ?CarbonImmutable
    {
        return $a === null || ($b !== null && $b->lt($a)) ? $b : $a;
    }

    /**
     * O que só o registro do lid tinha (nome editado, apelido, perfil) não se perde. Se foi o lid quem recebeu a edição
     * humana e o telefone ainda tem só o push name, os dados do lid valem: o push name não pode virar "nome editado".
     */
    private function mergeProfile(Contact $phone, Contact $lid): void
    {
        $lidWins = $lid->edited_at !== null && $phone->edited_at === null;

        foreach (self::PROFILE_FIELDS as $field) {
            if ($lid->getAttribute($field) !== null && ($lidWins || $phone->getAttribute($field) === null)) {
                $phone->setAttribute($field, $lid->getAttribute($field));
            }
        }

        if ($phone->google_resource_name === null) {
            foreach (self::MIRROR_FIELDS as $field) {
                $phone->setAttribute($field, $lid->getAttribute($field));
            }
        }
    }
}
