<?php

namespace App\Services\Inbox;

use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketNote;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

use function array_column;
use function array_fill_keys;
use function array_flip;
use function array_intersect_key;
use function array_map;
use function array_values;
use function implode;
use function json_encode;
use function min;

/**
 * O que a conversa do ticket mostra: as últimas mensagens (ou tudo desde o cursor), as notas internas e os eventos de sistema do mesmo
 * período (sem teto: nota e evento novos não somem). O cursor é a dupla `(sent_at, id)` da mensagem mais antiga mostrada: `sent_at` tem precisão de segundo e uma mensagem
 * recuperada pode ter id alto e horário antigo.
 */
final class TranscriptQuery
{
    /** Mensagens que a conversa abre mostrando; cada "Ver anteriores" recua o cursor por mais uma página. */
    public const PAGE = 50;

    /** Teto de mensagens na tela: acima disso o navegador pesa. As mais antigas ficam no Histórico, depois de encerrar. */
    public const MAX = 1000;

    /** Mensagens da página viva ao abrir; as outras das `PAGE` formam a página selada. */
    public const LIVE = 15;

    /** A viva sela quando passa de tantas mensagens (invariante `LIVE < SEAL`). */
    public const SEAL = 30;

    /** Os eventos que viram linha central na conversa; o resto (SLA, etiqueta, nota apagada…) fica só na auditoria e no Histórico. */
    public const EVENTS = ['claimed', 'transferred', 'reassigned', 'taken_over', 'closed', 'transfer_undone', 'close_undone', 'reopened'];

    /** Uma mensagem a mais que a página: basta para saber se há anteriores. */
    private const PEEK = self::PAGE + 1;

    private const WITH = ['reactions', 'edits', 'author'];

    private const AT_OR_AFTER = '(messages.sent_at, messages.id) >= (?::timestamp, ?)';

    private const BEFORE = '(messages.sent_at, messages.id) < (?::timestamp, ?)';

    /**
     * Os nomes das @menções de todas as notas, numa consulta só (a nota os usa em NoteBody).
     *
     * @param  Collection<int, TicketNote>  $notes
     */
    private function mentionedNames(Collection $notes): void
    {
        $ids = $notes->flatMap(fn (TicketNote $n): array => $n->mentions ?? [])->unique()->values()->all();
        $names = $ids === [] ? [] : User::query()->whereKey($ids)->pluck('name', 'id')->all();

        foreach ($notes as $note) {
            $note->setRelation('mentionedNames', array_values(array_intersect_key($names, array_flip($note->mentions ?? []))));
        }
    }

    /**
     * Onde a conversa abre: `from` é a mais antiga das últimas `PAGE` (nulo sem mensagem antes dela) e `live` a primeira das últimas
     * `LIVE` (nulo com até `LIVE`).
     *
     * @return array{from: array{sent_at: string, id: int}|null, live: array{sent_at: string, id: int}|null}
     */
    public function opening(Ticket $ticket): array
    {
        $latest = $ticket->messages()->select(['id', 'sent_at'])->orderByDesc('sent_at')->orderByDesc('id')->limit(self::PEEK)->get();

        $at = fn (int $n): ?array => ($message = $latest->count() > $n ? $latest->get($n - 1) : null) === null ? null : self::cursor($message);

        return ['from' => $at(self::PAGE), 'live' => $at(self::LIVE)];
    }

    /**
     * Mensagens com `from <= (sent_at, id) < to` e notas com `from.sent_at <= created_at < to.sent_at` (limite nulo = aberto; no empate de
     * segundo a nota e o evento ficam na página do cursor). `lead`: o último item antes de `from`, para a página continuar o dia e o grupo. `quoted`:
     * `wa_message_id => id` das originais citadas que existem no ticket. `$withLead` falso (a página mais antiga carregada) nem consulta o lead.
     *
     * @param  array{sent_at: string, id: int}|null  $from
     * @param  array{sent_at: string, id: int}|null  $to
     * @return array{messages: Collection<int, Message>, notes: Collection<int, TicketNote>, events: Collection<int, TicketEvent>, lead: array{at: CarbonInterface, message: Message|null}|null, quoted: array<string, int>, ticket: Ticket|null}
     */
    public function range(User $user, int $ticketId, ?array $from, ?array $to, bool $withLead = true): array
    {
        $ticket = Ticket::query()->readableBy($user)->with('channel')->find($ticketId);

        // Cursor sem as chaves (snapshot antigo ou adulterado): intervalo vazio, nunca "undefined key" nem erro de SQL.
        $broken = fn (?array $cursor): bool => $cursor !== null && ! isset($cursor['sent_at'], $cursor['id']);

        if ($ticket === null || $broken($from) || $broken($to)) {
            return ['messages' => new Collection, 'notes' => new Collection, 'events' => new Collection, 'lead' => null, 'quoted' => [], 'ticket' => null];
        }

        $messages = $ticket->messages()->with(self::WITH)
            ->when($from !== null, fn ($q) => $q->whereRaw(self::AT_OR_AFTER, [$from['sent_at'] ?? null, $from['id'] ?? null]))
            ->when($to !== null, fn ($q) => $q->whereRaw(self::BEFORE, [$to['sent_at'] ?? null, $to['id'] ?? null]))
            ->orderBy('sent_at')->orderBy('id')->get();

        $notes = TicketNote::query()->where('ticket_id', $ticket->id)->with('author')
            ->when($from !== null, fn ($q) => $q->where('created_at', '>=', $from['sent_at'] ?? null))
            ->when($to !== null, fn ($q) => $q->where('created_at', '<', $to['sent_at'] ?? null))
            ->orderBy('created_at')->orderBy('id')->get();

        $events = TicketEvent::query()->where('ticket_id', $ticket->id)->whereIn('type', self::EVENTS)
            ->when($from !== null, fn ($q) => $q->where('created_at', '>=', $from['sent_at'] ?? null))
            ->when($to !== null, fn ($q) => $q->where('created_at', '<', $to['sent_at'] ?? null))
            ->orderBy('created_at')->orderBy('id')->get();

        $this->mentionedNames($notes);

        $refs = $messages->pluck('quoted_wa_message_id')->filter()->unique()->values()->all();
        $quoted = [];

        foreach ($refs === [] ? [] : $ticket->messages()->whereIn('wa_message_id', $refs)->get(['id', 'wa_message_id']) as $original) {
            $quoted["{$original->wa_message_id}"] = $original->id;
        }

        return ['messages' => $messages, 'notes' => $notes, 'events' => $events, 'lead' => $from === null || ! $withLead ? null : $this->lead($ticket, $from), 'quoted' => $quoted, 'ticket' => $ticket];
    }

    /**
     * @param  array{sent_at: string, id: int}  $from
     * @return array{at: CarbonInterface, message: Message|null}|null
     */
    private function lead(Ticket $ticket, array $from): ?array
    {
        $message = $ticket->messages()->select(['id', 'sent_at', 'direction', 'origin', 'author_user_id'])->whereRaw(self::BEFORE, [$from['sent_at'], $from['id']])->orderByDesc('sent_at')->orderByDesc('id')->first();
        $note = TicketNote::query()->where('ticket_id', $ticket->id)->where('created_at', '<', $from['sent_at'])->orderByDesc('created_at')->orderByDesc('id')->first();

        $event = TicketEvent::query()->where('ticket_id', $ticket->id)->whereIn('type', self::EVENTS)->where('created_at', '<', $from['sent_at'])->orderByDesc('created_at')->orderByDesc('id')->first();
        $system = collect([$note, $event])->filter()->sortBy('created_at')->last();

        // Na linha do tempo a nota e o evento vêm depois da mensagem do mesmo segundo (e o evento depois da nota), então vencem o empate.
        if ($system !== null && ($message === null || $system->created_at >= $message->sent_at)) {
            return ['at' => $system->created_at, 'message' => null];
        }

        return $message === null ? null : ['at' => $message->sent_at, 'message' => $message];
    }

    /**
     * Há anteriores a `$from`? `capped`: há, mas a tela já tem `MAX`. Sem `$from`, os dois falsos.
     *
     * @param  array{sent_at: string, id: int}|null  $from
     * @return array{hasMore: bool, capped: bool}
     */
    public function more(Ticket $ticket, ?array $from): array
    {
        if ($from === null || ! $ticket->messages()->whereRaw(self::BEFORE, [$from['sent_at'], $from['id']])->exists()) {
            return ['hasMore' => false, 'capped' => false];
        }

        $capped = $ticket->messages()->whereRaw(self::AT_OR_AFTER, [$from['sent_at'], $from['id']])->count() >= self::MAX;

        return ['hasMore' => ! $capped, 'capped' => $capped];
    }

    /**
     * `pageId => ['notes' => "{quantidade}:{maior id}", 'events' => "{quantidade}:{maior id}"]` das notas e dos eventos de cada página (regra
     * "Nota e evento pertencem à página"), numa consulta só; `"0:0"` sem nenhum ou com ticket ilegível (nulo). Mudou a assinatura, mudou o
     * que a página mostra.
     *
     * @param  list<array{id: int, from: array{sent_at: string, id: int}|null, to: array{sent_at: string, id: int}|null}>  $pages
     * @return array<int, array{notes: string, events: string}>
     */
    public function signatures(?Ticket $ticket, array $pages): array
    {
        $none = array_fill_keys(array_column($pages, 'id'), ['notes' => '0:0', 'events' => '0:0']);

        if ($pages === [] || $ticket === null) {
            return $none;
        }

        // Uma linha por página, a partir de um JSON só: a consulta não cresce com o número de páginas nem de eventos.
        $bounds = array_map(fn (array $page): array => ['id' => $page['id'], 'f' => $page['from']['sent_at'] ?? null, 't' => $page['to']['sent_at'] ?? null], $pages);
        $types = implode(', ', array_fill_keys(self::EVENTS, '?'));
        $rows = DB::select(
            "select p.id, n.total as notes_total, n.newest as notes_newest, e.total as events_total, e.newest as events_newest
             from jsonb_to_recordset(?::jsonb) as p(id int, f timestamp, t timestamp)
             cross join lateral (select count(x.id) as total, coalesce(max(x.id), 0) as newest from ticket_notes x
                 where x.ticket_id = ? and (p.f is null or x.created_at >= p.f) and (p.t is null or x.created_at < p.t)) n
             cross join lateral (select count(x.id) as total, coalesce(max(x.id), 0) as newest from ticket_events x
                 where x.ticket_id = ? and x.type in ({$types}) and (p.f is null or x.created_at >= p.f) and (p.t is null or x.created_at < p.t)) e",
            [json_encode($bounds), $ticket->id, $ticket->id, ...self::EVENTS],
        );

        foreach ($rows as $row) {
            $row = (array) $row;
            $none[Arr::integer($row, 'id')] = [
                'notes' => Arr::integer($row, 'notes_total').':'.Arr::integer($row, 'notes_newest'),
                'events' => Arr::integer($row, 'events_total').':'.Arr::integer($row, 'events_newest'),
            ];
        }

        return $none;
    }

    /**
     * O cursor de "Ver anteriores": a `(sent_at, id)` da `$page`-ésima mensagem antes de `$from` (ou da mais antiga que houver). Nulo
     * quando não há anteriores ou a tela já está no teto.
     *
     * @param  array{sent_at: string, id: int}  $from
     * @return array{sent_at: string, id: int}|null
     */
    public function older(Ticket $ticket, array $from, int $page = self::PAGE): ?array
    {
        $shown = $ticket->messages()->whereRaw(self::AT_OR_AFTER, [$from['sent_at'], $from['id']])->count();

        if ($shown >= self::MAX) {
            return null;
        }

        $before = $ticket->messages()->whereRaw(self::BEFORE, [$from['sent_at'], $from['id']])
            ->orderByDesc('sent_at')->orderByDesc('id')->limit(min($page, self::MAX - $shown))->get();

        return $before->isEmpty() ? null : self::cursor($before->last());
    }

    /** @return array{sent_at: string, id: int} */
    public static function cursor(Message $message): array
    {
        // `Y-m-d H:i:s` basta: `sent_at` é `timestamp` sem fração, no fuso do app.
        return ['sent_at' => $message->sent_at->format('Y-m-d H:i:s'), 'id' => $message->id];
    }
}
