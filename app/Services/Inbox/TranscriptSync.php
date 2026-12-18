<?php

namespace App\Services\Inbox;

use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use Illuminate\Support\Collection;

use function array_column;
use function array_diff;
use function array_filter;
use function array_key_last;
use function array_map;
use function array_unique;
use function array_values;
use function filter_var;
use function max;

/**
 * A decisão do casco da conversa a cada evento: quais páginas avisar, se as páginas foram reconstruídas ou seladas e o estado novo.
 * Não conhece Livewire: recebe o estado `#[Locked]` do casco e devolve o novo.
 *
 * @phpstan-type Cursor array{sent_at: string, id: int}
 * @phpstan-type Page array{id: int, from: Cursor|null, to: Cursor|null, notes: string, events?: string}
 * @phpstan-type State array{pages: non-empty-list<Page>, nextPage: int, newestId: int, syncedAt: string, seenUpdates: array<int, string>, canReply: bool, day: string, empty: bool}
 */
final class TranscriptSync
{
    private const TS = 'Y-m-d H:i:s';

    public function __construct(private readonly TranscriptQuery $query) {}

    /**
     * O estado de quem abre a conversa agora (ticket nulo: ilegível, abre vazio) e o maior id de nota, fixo, para o destaque da nota nova.
     *
     * @return array{state: State, newestNoteId: int}
     */
    public function open(User $viewer, ?Ticket $ticket): array
    {
        // Antes de qualquer consulta: o que mudar depois deste instante o delta encontra.
        $now = now()->format(self::TS);

        if ($ticket === null) {
            $state = ['pages' => [['id' => 1, 'from' => null, 'to' => null, 'notes' => '0:0', 'events' => '0:0']], 'nextPage' => 2, 'newestId' => 0, 'syncedAt' => $now, 'seenUpdates' => [],
                'canReply' => false, 'day' => $this->today(), 'empty' => true];

            return ['state' => $state, 'newestNoteId' => 0];
        }

        $open = $this->query->opening($ticket);
        $pages = [['id' => 1, 'from' => $open['from'], 'to' => $open['live'], 'notes' => '0:0', 'events' => '0:0']];
        $nextPage = 2;

        if ($open['live'] !== null) {
            $pages[] = ['id' => $nextPage++, 'from' => $open['live'], 'to' => null, 'notes' => '0:0', 'events' => '0:0'];
        }

        $pages = $this->signed($ticket, $pages);
        $messages = Message::query()->where('ticket_id', $ticket->id);
        $newestId = (clone $messages)->latest('id')->first(['id'])->id ?? 0;

        return [
            'state' => [
                'pages' => $pages, 'nextPage' => $nextPage, 'newestId' => $newestId, 'syncedAt' => $now,
                'seenUpdates' => $this->seen($messages->where('updated_at', '>=', $now)->get(['id', 'updated_at']), $now),
                'canReply' => $viewer->can('reply', $ticket), 'day' => $this->today(),
                'empty' => $newestId === 0 && ! array_filter(array_column($pages, 'notes'), fn (string $signature): bool => $signature !== '0:0'),
            ],
            'newestNoteId' => TicketNote::query()->where('ticket_id', $ticket->id)->latest('id')->first(['id'])->id ?? 0,
        ];
    }

    /**
     * @param  State  $state
     * @param  array<string, mixed>  $payload
     * @return array{state: State, notify: list<int>, render: bool}
     */
    public function run(User $viewer, ?Ticket $ticket, array $state, array $payload, bool $all = false, bool $liveListens = false): array
    {
        // O ticket sumiu ou o usuário perdeu o `read`: o casco esvazia e as páginas, que consultam pelo `range`, redesenham vazias.
        if ($ticket === null) {
            return ['state' => [...$state, 'empty' => true], 'notify' => array_column($state['pages'], 'id'), 'render' => true];
        }

        $ticketId = $ticket->id;
        $status = $this->status($ticketId, $state, $payload);

        if ($status !== null) {
            return $status;
        }

        // Antes da consulta: o que mudar depois deste instante o próximo delta encontra.
        // shortcut: o delta compara `updated_at` por segundo; edição criada no mesmo segundo de `seenUpdates` e que chega só por `ticket.updated`
        // é rejeitada como repetida (edição e reação passam por `status()`); migrar para `updated_at` com fração se isso aparecer.
        $now = now()->format(self::TS);
        $fetched = $this->delta($ticketId, $state);
        $plan = $this->plan($ticketId, $state, $fetched->reject(fn (Message $m): bool => $m->id <= $state['newestId'] && ($state['seenUpdates'][$m->id] ?? null) === $this->stamp($m)));

        $pages = $this->signed($ticket, $plan['pages']);
        $context = ['canReply' => $viewer->can('reply', $ticket), 'day' => $this->today()];
        $newestId = max([$state['newestId'], ...$fetched->map(fn (Message $m): int => $m->id)->all()]);
        // Evento sozinho não é conversa: só a nota tira o estado vazio.
        $empty = $newestId === 0 && ! array_filter(array_column($pages, 'notes'), fn (string $signature): bool => $signature !== '0:0');

        $everyone = $all || $context !== ['canReply' => $state['canReply'], 'day' => $state['day']];
        $notify = $everyone ? array_column($pages, 'id') : [...$plan['notify'], ...$this->changedSignatures($state['pages'], $pages)];

        // A viva que ouve o Echo já se redesenha com o `message.created`.
        $skip = $liveListens ? [$pages[array_key_last($pages)]['id']] : [];

        return [
            'state' => [
                'pages' => $pages, 'nextPage' => $plan['nextPage'], 'newestId' => $newestId, 'syncedAt' => $now, 'seenUpdates' => $this->seen($fetched, $now),
                'empty' => $empty, ...$context,
            ],
            // Página remontada ou montada nesta resposta não recebe o aviso.
            'notify' => array_values(array_diff(array_unique($notify), $plan['mounted'], $skip)),
            'render' => $plan['mounted'] !== [] || $empty !== $state['empty'],
        ];
    }

    /**
     * Reação ou edição (`message.status` com `message_id`): só a página dona da mensagem avisa, sem nada mais.
     *
     * @param  State  $state
     * @param  array<string, mixed>  $payload
     * @return array{state: State, notify: list<int>, render: bool}|null
     */
    private function status(int $ticketId, array $state, array $payload): ?array
    {
        $id = filter_var($payload['message_id'] ?? null, FILTER_VALIDATE_INT);

        if (($payload['type'] ?? null) !== 'message.status' || $id === false) {
            return null;
        }

        $message = Message::query()->select(['id', 'sent_at', 'updated_at'])->where('ticket_id', $ticketId)->find($id);
        $owner = $this->ownerOf($message, $state['pages']);

        // O delta seguinte não avisa de novo a página por esta mesma versão da mensagem.
        if ($message !== null) {
            $state['seenUpdates'][$message->id] = $this->stamp($message);
        }

        return ['state' => $state, 'notify' => $owner === null ? [] : [$owner], 'render' => false];
    }

    /**
     * O que mudou na estrutura das páginas: reconstruídas (id novo, mesmas fronteiras) ou a viva selada, os avisos dos donos do delta e as
     * páginas remontadas por isso.
     *
     * @param  State  $state
     * @param  Collection<int, Message>  $fresh
     * @return array{pages: non-empty-list<Page>, nextPage: int, notify: list<int>, mounted: list<int>}
     */
    private function plan(int $ticketId, array $state, Collection $fresh): array
    {
        $pages = $state['pages'];
        $nextPage = $state['nextPage'];
        $liveId = $pages[array_key_last($pages)]['id'];
        [$rebuild, $notify] = $this->owners($fresh, $state, $liveId);

        if ($rebuild) {
            $pages = array_map(function (array $page) use (&$nextPage): array {
                $page['id'] = $nextPage++;

                return $page;
            }, $pages);
            $liveId = $pages[array_key_last($pages)]['id'];
        }

        $sealed = $this->seal($ticketId, $pages, $nextPage);
        $mounted = $rebuild ? array_column($pages, 'id') : ($sealed === null ? [] : [$liveId, $sealed[array_key_last($sealed)]['id']]);

        return ['pages' => $sealed ?? $pages, 'nextPage' => $nextPage, 'notify' => $notify, 'mounted' => $mounted];
    }

    /**
     * @param  Collection<int, Message>  $fetched
     * @return array<int, string>
     */
    private function seen(Collection $fetched, string $now): array
    {
        return $fetched->filter(fn (Message $m): bool => $this->stamp($m) >= $now)->mapWithKeys(fn (Message $m): array => [$m->id => $this->stamp($m)])->all();
    }

    /**
     * Mensagens novas ou mexidas desde a última sincronização; `>=` em `syncedAt` não perde a edição do mesmo segundo da consulta anterior.
     *
     * @param  State  $state
     * @return Collection<int, Message>
     */
    private function delta(int $ticketId, array $state): Collection
    {
        return Message::query()->select(['id', 'sent_at', 'updated_at'])->where('ticket_id', $ticketId)
            ->where(fn ($q) => $q->where('id', '>', $state['newestId'])->orWhere('updated_at', '>=', $state['syncedAt']))->get();
    }

    /** O dia de hoje no fuso de exibição, para o separador de dia da viva virar à meia-noite. */
    private function today(): string
    {
        return now()->timezone(config()->string('app.display_timezone'))->format('Y-m-d');
    }

    private function stamp(Message $message): string
    {
        return (string) $message->updated_at?->format(self::TS);
    }

    /**
     * Páginas donas do delta; mensagem nova antes da viva e dentro das páginas pede reconstrução.
     *
     * @param  Collection<int, Message>  $messages
     * @param  State  $state
     * @return array{bool, list<int>}
     */
    private function owners(Collection $messages, array $state, int $liveId): array
    {
        $rebuild = false;
        $notify = [];

        foreach ($messages as $message) {
            $owner = $this->ownerOf($message, $state['pages']);
            $rebuild = $rebuild || ($message->id > $state['newestId'] && $owner !== null && $owner !== $liveId);
            $notify[] = $owner;
        }

        return [$rebuild, $rebuild ? [] : array_values(array_filter($notify, fn (?int $owner): bool => $owner !== null))];
    }

    /**
     * O id da página que contém a mensagem, ou nulo (antes da mais antiga carregada).
     *
     * @param  list<Page>  $pages
     */
    private function ownerOf(?Message $message, array $pages): ?int
    {
        if ($message === null) {
            return null;
        }

        $at = [$message->sent_at->format(self::TS), $message->id];

        foreach ($pages as $page) {
            $from = $page['from'];
            $to = $page['to'];

            if (($from === null || $at >= [$from['sent_at'], $from['id']]) && ($to === null || $at < [$to['sent_at'], $to['id']])) {
                return $page['id'];
            }
        }

        return null;
    }

    /**
     * A viva com mais de `SEAL` mensagens vira selada nas `SEAL` primeiras; a (`SEAL`+1)ª abre a nova viva. No máximo uma vez; nulo sem selar.
     *
     * @param  non-empty-list<Page>  $pages
     * @return non-empty-list<Page>|null
     */
    private function seal(int $ticketId, array $pages, int &$nextPage): ?array
    {
        $last = array_key_last($pages);
        $from = $pages[$last]['from'];

        $first = Message::query()->where('ticket_id', $ticketId)
            ->when($from !== null, fn ($q) => $q->whereRaw('(sent_at, id) >= (?::timestamp, ?)', [$from['sent_at'] ?? null, $from['id'] ?? null]))
            ->orderBy('sent_at')->orderBy('id')->offset(TranscriptQuery::SEAL)->limit(1)->first();

        if ($first === null) {
            return null;
        }

        $cursor = TranscriptQuery::cursor($first);
        $pages[$last]['to'] = $cursor;
        $pages[] = ['id' => $nextPage++, 'from' => $cursor, 'to' => null, 'notes' => '0:0', 'events' => '0:0'];

        return $pages;
    }

    /**
     * As páginas com as assinaturas de notas e de eventos de agora, de uma consulta só.
     *
     * @param  non-empty-list<Page>  $pages
     * @return non-empty-list<Page>
     */
    private function signed(Ticket $ticket, array $pages): array
    {
        $signatures = $this->query->signatures($ticket, $pages);

        return array_map(fn (array $page): array => [...$page, ...$signatures[$page['id']]], $pages);
    }

    /** @param  Page  $page */
    private function signature(array $page): string
    {
        return $page['notes'].'/'.($page['events'] ?? '0:0');
    }

    /**
     * Página com assinatura de notas ou de eventos diferente avisa, e a seguinte também (o lead dela pode ter mudado).
     *
     * @param  list<Page>  $before
     * @param  list<Page>  $after
     * @return list<int>
     */
    private function changedSignatures(array $before, array $after): array
    {
        $old = array_map($this->signature(...), array_column($before, null, 'id'));
        $notify = [];

        foreach ($after as $index => $page) {
            if (isset($old[$page['id']]) && $old[$page['id']] !== $this->signature($page)) {
                $notify[] = $page['id'];

                if (isset($after[$index + 1])) {
                    $notify[] = $after[$index + 1]['id'];
                }
            }
        }

        return $notify;
    }
}
