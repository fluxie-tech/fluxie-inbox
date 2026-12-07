<?php

namespace App\Services\Inbox;

use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * O que a conversa do ticket mostra: as últimas mensagens (ou tudo desde o cursor) e as notas internas do mesmo período (sem teto: nota
 * nova não some). O cursor é a dupla `(sent_at, id)` da mensagem mais antiga mostrada: `sent_at` tem precisão de segundo e uma mensagem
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

    private const WITH = ['reactions', 'edits', 'ticket.channel', 'author'];

    private const AT_OR_AFTER = '(messages.sent_at, messages.id) >= (?::timestamp, ?)';

    private const BEFORE = '(messages.sent_at, messages.id) < (?::timestamp, ?)';

    /**
     * Ticket que o usuário não pode ver (ou que sumiu) não devolve nada. Com `$from` traz tudo de `(sent_at, id) >= $from` até a mais
     * nova; sem ele, as últimas `$page`. `capped`: há anteriores, mas a tela já tem `MAX`.
     *
     * @param  array{sent_at: string, id: int}|null  $from
     * @return array{messages: Collection<int, Message>, notes: Collection<int, TicketNote>, hasMore: bool, capped: bool, oldest: array{sent_at: string, id: int}|null}
     */
    public function for(User $user, int $ticketId, ?array $from = null, int $page = self::PAGE): array
    {
        // O filho não confia no pai: confere de novo se o usuário pode ver este ticket.
        $ticket = Ticket::query()->readableBy($user)->find($ticketId);

        if ($ticket === null) {
            return ['messages' => new Collection, 'notes' => new Collection, 'hasMore' => false, 'capped' => false, 'oldest' => null];
        }

        [$messages, $more] = $this->window($ticket, $from, $page);

        $capped = $more && $messages->count() >= self::MAX;

        // Só as notas desde a mensagem mais antiga da página, para a conversa não ganhar notas soltas do passado; sem anteriores, sem limite.
        $first = $messages->first();
        $notes = TicketNote::query()->where('ticket_id', $ticket->id)->with('author')
            ->when($more && $first !== null, fn ($query) => $query->where('created_at', '>=', $first?->sent_at))
            ->orderBy('created_at')->orderBy('id')->get();

        $this->mentionedNames($notes);

        return ['messages' => $messages, 'notes' => $notes, 'hasMore' => $more && ! $capped, 'capped' => $capped, 'oldest' => $first === null ? null : self::cursor($first)];
    }

    /**
     * Os nomes das @menções de todas as notas, numa consulta só (a nota os usa em NoteBody).
     *
     * @param  Collection<int, TicketNote>  $notes
     */
    private function mentionedNames(Collection $notes): void
    {
        $ids = $notes->flatMap(fn (TicketNote $n): array => $n->mentions ?? [])->unique()->values()->all();
        $names = $ids === [] ? [] : User::query()->whereKey($ids)->get()->mapWithKeys(fn (User $u): array => [$u->id => $u->name])->all();

        foreach ($notes as $note) {
            $note->setRelation('mentionedNames', array_values(array_intersect_key($names, array_flip($note->mentions ?? []))));
        }
    }

    /**
     * Onde a conversa abre: `from` é a mais antiga das últimas `PAGE` (nulo sem mensagem antes dela) e `live` a primeira das últimas
     * `LIVE` (nulo com até `LIVE`). Ticket ilegível: os dois nulos.
     *
     * @return array{from: array{sent_at: string, id: int}|null, live: array{sent_at: string, id: int}|null}
     */
    public function opening(User $user, int $ticketId): array
    {
        $ticket = Ticket::query()->readableBy($user)->find($ticketId);
        $latest = $ticket?->messages()->select(['id', 'sent_at'])->orderByDesc('sent_at')->orderByDesc('id')->limit(self::PAGE + 1)->get() ?? new Collection;

        $at = fn (int $n): ?array => ($message = $latest->count() > $n ? $latest->get($n - 1) : null) === null ? null : self::cursor($message);

        return ['from' => $at(self::PAGE), 'live' => $at(self::LIVE)];
    }

    /**
     * Mensagens com `from <= (sent_at, id) < to` e notas com `from.sent_at <= created_at < to.sent_at` (limite nulo = aberto; no empate de
     * segundo a nota fica na página do cursor). `lead`: o último item antes de `from`, para a página continuar o dia e o grupo. `quoted`:
     * `wa_message_id => id` das originais citadas que existem no ticket.
     *
     * @param  array{sent_at: string, id: int}|null  $from
     * @param  array{sent_at: string, id: int}|null  $to
     * @return array{messages: Collection<int, Message>, notes: Collection<int, TicketNote>, lead: array{at: CarbonInterface, message: Message|null}|null, quoted: array<string, int>}
     */
    public function range(User $user, int $ticketId, ?array $from, ?array $to): array
    {
        $ticket = Ticket::query()->readableBy($user)->find($ticketId);

        // Cursor sem as chaves (snapshot antigo ou adulterado): intervalo vazio, nunca "undefined key" nem erro de SQL.
        $broken = fn (?array $cursor): bool => $cursor !== null && ! isset($cursor['sent_at'], $cursor['id']);

        if ($ticket === null || $broken($from) || $broken($to)) {
            return ['messages' => new Collection, 'notes' => new Collection, 'lead' => null, 'quoted' => []];
        }

        $messages = $ticket->messages()->with(self::WITH)
            ->when($from !== null, fn ($q) => $q->whereRaw(self::AT_OR_AFTER, [$from['sent_at'] ?? null, $from['id'] ?? null]))
            ->when($to !== null, fn ($q) => $q->whereRaw(self::BEFORE, [$to['sent_at'] ?? null, $to['id'] ?? null]))
            ->orderBy('sent_at')->orderBy('id')->get();

        $notes = TicketNote::query()->where('ticket_id', $ticket->id)->with('author')
            ->when($from !== null, fn ($q) => $q->where('created_at', '>=', $from['sent_at'] ?? null))
            ->when($to !== null, fn ($q) => $q->where('created_at', '<', $to['sent_at'] ?? null))
            ->orderBy('created_at')->orderBy('id')->get();

        $this->mentionedNames($notes);

        $refs = $messages->pluck('quoted_wa_message_id')->filter()->unique()->values()->all();
        $quoted = [];

        foreach ($refs === [] ? [] : $ticket->messages()->whereIn('wa_message_id', $refs)->get(['id', 'wa_message_id']) as $original) {
            $quoted[(string) $original->wa_message_id] = $original->id;
        }

        return ['messages' => $messages, 'notes' => $notes, 'lead' => $from === null ? null : $this->lead($ticket, $from), 'quoted' => $quoted];
    }

    /**
     * @param  array{sent_at: string, id: int}  $from
     * @return array{at: CarbonInterface, message: Message|null}|null
     */
    private function lead(Ticket $ticket, array $from): ?array
    {
        $message = $ticket->messages()->with(self::WITH)->whereRaw(self::BEFORE, [$from['sent_at'], $from['id']])->orderByDesc('sent_at')->orderByDesc('id')->first();
        $note = TicketNote::query()->where('ticket_id', $ticket->id)->where('created_at', '<', $from['sent_at'])->orderByDesc('created_at')->orderByDesc('id')->first();

        // Na linha do tempo a nota vem depois da mensagem do mesmo segundo, então ela vence o empate.
        if ($note !== null && ($message === null || $note->created_at >= $message->sent_at)) {
            return ['at' => $note->created_at, 'message' => null];
        }

        return $message === null ? null : ['at' => $message->sent_at, 'message' => $message];
    }

    /**
     * Há anteriores a `$from`? `capped`: há, mas a tela já tem `MAX`. Sem `$from` (ou sem acesso), os dois falsos.
     *
     * @param  array{sent_at: string, id: int}|null  $from
     * @return array{hasMore: bool, capped: bool}
     */
    public function more(User $user, int $ticketId, ?array $from): array
    {
        $ticket = Ticket::query()->readableBy($user)->find($ticketId);

        if ($from === null || $ticket === null || ! $ticket->messages()->whereRaw(self::BEFORE, [$from['sent_at'], $from['id']])->exists()) {
            return ['hasMore' => false, 'capped' => false];
        }

        $capped = $ticket->messages()->whereRaw(self::AT_OR_AFTER, [$from['sent_at'], $from['id']])->count() >= self::MAX;

        return ['hasMore' => ! $capped, 'capped' => $capped];
    }

    /**
     * @param  array{sent_at: string, id: int}|null  $from
     * @return array{0: Collection<int, Message>, 1: bool} as mensagens da janela, da mais antiga à mais nova, e se há anteriores
     */
    private function window(Ticket $ticket, ?array $from, int $page): array
    {
        $query = $ticket->messages()->with(self::WITH);

        if ($from !== null) {
            $before = $ticket->messages()->whereRaw(self::BEFORE, [$from['sent_at'], $from['id']])->exists();

            return [$query->whereRaw(self::AT_OR_AFTER, [$from['sent_at'], $from['id']])->orderBy('sent_at')->orderBy('id')->get(), $before];
        }

        // Uma a mais que o pedido: sobrou, então há anteriores (o mesmo padrão do HistoryTicketView).
        $latest = $query->orderByDesc('sent_at')->orderByDesc('id')->limit($page + 1)->get();

        return [$latest->take($page)->reverse()->values(), $latest->count() > $page];
    }

    /**
     * O cursor de "Ver anteriores": a `(sent_at, id)` da `$page`-ésima mensagem antes de `$from` (ou da mais antiga que houver). Nulo
     * quando não há anteriores, a tela já está no teto ou o usuário não vê o ticket.
     *
     * @param  array{sent_at: string, id: int}  $from
     * @return array{sent_at: string, id: int}|null
     */
    public function older(User $user, int $ticketId, array $from, int $page = self::PAGE): ?array
    {
        $ticket = Ticket::query()->readableBy($user)->find($ticketId);

        $shown = $ticket?->messages()->whereRaw(self::AT_OR_AFTER, [$from['sent_at'], $from['id']])->count() ?? self::MAX;

        if ($ticket === null || $shown >= self::MAX) {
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
