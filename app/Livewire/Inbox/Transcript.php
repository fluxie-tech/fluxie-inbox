<?php

namespace App\Livewire\Inbox;

use App\Actions\Inbox\MarkTicketSeenByAgent;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\TicketLookup;
use App\Services\Inbox\TicketNoteTrash;
use App\Services\Inbox\TranscriptQuery;
use App\Services\Inbox\TranscriptSync;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * O casco da conversa do ticket aberto: guarda a lista de páginas (cada uma, um `TranscriptPage` com o seu intervalo) e só se redesenha
 * quando a lista muda. Vive fora do `Inbox` para que digitar, abrir painéis e eventos da lista não o toquem; o evento de mensagem (ou o
 * `transcript-refresh` do `Inbox`) apenas avisa as páginas. Os valores padrão são seguros: uma aba aberta antes do deploy pode mandar um
 * snapshot sem as propriedades novas, e o casco então se reconstrói em vez de quebrar.
 */
class Transcript extends Component
{
    private const TS = 'Y-m-d H:i:s';

    #[Locked]
    public int $ticketId;

    /** A aba está visível? O navegador atualiza (resources/js/transcript-visibility.js): em segundo plano a mensagem fica não lida. */
    public bool $visible = true;

    /**
     * As páginas, da mais antiga à viva (a última, `to === null`); `notes` é a assinatura `"{quantidade}:{maior id}"` das notas dela.
     *
     * @var list<array{id: int, from: array{sent_at: string, id: int}|null, to: array{sent_at: string, id: int}|null, notes: string}>
     */
    #[Locked]
    public array $pages = [];

    #[Locked]
    public int $nextPage = 1;

    /** O maior id de mensagem já distribuído às páginas. */
    #[Locked]
    public int $newestId = 0;

    /** O `newestId` de antes do último evento: a viva que monta agora (ao selar) anima só o que passa disso. */
    #[Locked]
    public ?int $liveBase = null;

    #[Locked]
    public string $syncedAt = '';

    /** @var array<int, string> `id => updated_at` do último delta (as mensagens mexidas desde `syncedAt`) */
    #[Locked]
    public array $seenUpdates = [];

    /** Maior id de nota ao abrir (fixo): só nota com id maior e criada há pouco ganha destaque. */
    #[Locked]
    public int $newestNoteId = 0;

    #[Locked]
    public bool $canReply = false;

    /** O dia de hoje no fuso de exibição, para o separador de dia da viva virar à meia-noite. */
    #[Locked]
    public string $day = '';

    /** Sem mensagem nem nota: a conversa mostra o estado vazio. */
    #[Locked]
    public bool $empty = true;

    /** Só nesta requisição (propriedade privada não vai ao snapshot): o ticket legível, lido uma vez. */
    private ?Ticket $ticket = null;

    /** @var array{hasMore: bool, capped: bool}|null O `more` que o `loadOlder` já calculou, para o `render` da mesma requisição. */
    private ?array $more = null;

    public function mount(int $ticketId, TranscriptQuery $query): void
    {
        $this->ticketId = $ticketId;
        $this->open($query);
    }

    /** Monta o estado de quem abre a conversa agora; também reconstrói o casco quando o snapshot veio sem ele. */
    private function open(TranscriptQuery $query): void
    {
        $user = auth()->user();
        assert($user instanceof User);

        // Antes de qualquer consulta: o que mudar depois deste instante o delta encontra.
        $now = now()->format(self::TS);
        $ticket = $this->readable();
        $open = $ticket === null ? ['from' => null, 'live' => null] : $query->opening($ticket);

        $this->nextPage = 1;
        $pages = [['id' => $this->nextPage++, 'from' => $open['from'], 'to' => $open['live'], 'notes' => '0:0']];

        if ($open['live'] !== null) {
            $pages[] = ['id' => $this->nextPage++, 'from' => $open['live'], 'to' => null, 'notes' => '0:0'];
        }

        $signatures = $query->noteSignatures($ticket, $pages);
        $this->pages = array_map(fn (array $page): array => [...$page, 'notes' => $signatures[$page['id']]], $pages);

        $messages = Message::query()->where('ticket_id', $this->ticketId);
        $this->newestId = $ticket === null ? 0 : (clone $messages)->latest('id')->first(['id'])->id ?? 0;
        $this->seenUpdates = $ticket === null ? [] : $messages->where('updated_at', '>=', $now)->get()
            ->mapWithKeys(fn (Message $message): array => [$message->id => (string) $message->updated_at?->format(self::TS)])->all();
        $this->newestNoteId = $ticket === null ? 0 : TicketNote::query()->where('ticket_id', $this->ticketId)->latest('id')->first(['id'])->id ?? 0;
        $this->canReply = $ticket !== null && $user->can('reply', $ticket);
        $this->day = now()->timezone(config()->string('app.display_timezone'))->format('Y-m-d');
        $this->empty = $this->newestId === 0 && ! array_filter($signatures, fn (string $signature): bool => $signature !== '0:0');
        $this->syncedAt = $now;
    }

    private function readable(): ?Ticket
    {
        $user = auth()->user();

        return $user instanceof User ? $this->ticket ??= app(TicketLookup::class)->readable($user, $this->ticketId) : null;
    }

    /** @return array<string, string> */
    public function getListeners(): array
    {
        $channel = 'echo-private:ticket.'.$this->ticketId;

        return [
            $channel.',.message.created' => 'messageCreated',
            $channel.',.message.status' => 'refreshForEvent',
            $channel.',.ticket.updated' => 'ticketUpdated',
        ];
    }

    /** @param  array<string, mixed>  $payload */
    public function refreshForEvent(array $payload = []): void
    {
        $this->handleEvent($payload, liveListens: false);
    }

    /**
     * Troca de responsável com a conversa aberta (assumir, transferir, soltar): a Fila já zerou o cartão, então o visto se grava aqui.
     *
     * @param  array<string, mixed>  $payload
     */
    public function ticketUpdated(array $payload = []): void
    {
        $id = $payload['ticket_id'] ?? null;

        if ($this->visible && is_numeric($id) && (int) $id === $this->ticketId) {
            $this->markSeenByAgent();
        }

        $this->handleEvent($payload, liveListens: false);
    }

    /**
     * A viva ouve este evento sozinha: o casco só cuida do resto (selar, notas, o que mudou nas outras páginas).
     *
     * @param  array<string, mixed>  $payload
     */
    public function messageCreated(array $payload = []): void
    {
        $this->handleEvent($payload, liveListens: true);
    }

    /** @param  array<string, mixed>  $payload */
    private function handleEvent(array $payload, bool $liveListens): void
    {
        $id = $payload['ticket_id'] ?? null;

        if (! is_numeric($id) || (int) $id !== $this->ticketId) {
            $this->skipRender();

            return;
        }

        // Só `message.created` traz `direction`. Mensagem do cliente no ticket que está na tela: o atendente a vê, o cliente recebe o "visto".
        if (($payload['direction'] ?? null) === 'in') {
            $user = auth()->user();
            $ticket = $this->readable();

            if ($ticket !== null) {
                assert($user instanceof User); // `readable()` só devolve ticket com usuário logado
                app(MarkTicketSeenByAgent::class)->tellClient($ticket, $user);

                if ($this->visible) {
                    $this->markSeenByAgent();
                }
            }
        }

        $this->sync($payload, liveListens: $liveListens);
    }

    /** A aba voltou a ficar visível: o que chegou em segundo plano conta como visto agora. */
    #[Renderless]
    public function seen(): void
    {
        $this->markSeenByAgent();
    }

    /** Só vale para quem pode ver o ticket (e, dentro da ação, só para o responsável ou em ticket sem responsável). */
    private function markSeenByAgent(): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return;
        }

        $ticket = $this->readable();

        if ($ticket !== null) {
            app(MarkTicketSeenByAgent::class)($ticket, $user);
        }
    }

    public function loadOlder(TranscriptQuery $query): void
    {
        $user = auth()->user();
        assert($user instanceof User);

        $ticket = $this->readable();
        $from = $this->pages[0]['from'] ?? null;
        $cursor = $ticket === null || $from === null ? null : $query->older($ticket, $from);

        if ($ticket === null || $cursor === null) {
            return;
        }

        $this->more = $query->more($ticket, $cursor);
        $page = ['id' => $this->nextPage++, 'from' => $this->more['hasMore'] || $this->more['capped'] ? $cursor : null, 'to' => $from, 'notes' => '0:0'];
        $page['notes'] = $query->noteSignatures($ticket, [$page])[$page['id']];

        array_unshift($this->pages, $page);
        // A que era a mais antiga deixa de ser a primeira: a chave do laço muda e ela remonta aqui, já com o lead (`oldest=false`).
        // A viva remontada não pode animar de novo a última bolha.
        $this->liveBase = null;
    }

    #[On('transcript-refresh')]
    public function refresh(): void
    {
        $this->sync([]);
    }

    #[On('realtime-reconnected')]
    public function reconnected(): void
    {
        $this->sync([], all: true);
    }

    /** O "Desfazer" do aviso: recria a nota idêntica (mesmo autor, origem e horário), uma vez só, e só neste ticket. */
    #[On('undo-note-delete')]
    public function restoreNote(string $token, TicketNoteTrash $trash): void
    {
        $user = auth()->user();

        if ($user instanceof User) {
            $trash->restore($user, $this->ticketId, $token);
        }

        $this->sync([]);
    }

    private function event(int $pageId): string
    {
        return 'transcript-page.'.$this->ticketId.'.'.$pageId;
    }

    /**
     * Aplica a decisão da `TranscriptSync`: grava o estado, avisa só as páginas que mudaram e só redesenha o casco quando as páginas mudam.
     * Snapshot de antes do deploy (sem as páginas): o `render` reconstrói.
     *
     * @param  array<string, mixed>  $payload
     */
    private function sync(array $payload, bool $all = false, bool $liveListens = false): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            $this->skipRender();

            return;
        }

        if ($this->pages === [] || $this->syncedAt === '') {
            return;
        }

        $this->liveBase = $this->newestId;

        $result = app(TranscriptSync::class)->run($user, $this->readable(), [
            'pages' => $this->pages, 'nextPage' => $this->nextPage, 'newestId' => $this->newestId, 'syncedAt' => $this->syncedAt,
            'seenUpdates' => $this->seenUpdates, 'canReply' => $this->canReply, 'day' => $this->day, 'empty' => $this->empty,
        ], $payload, $all, $liveListens);

        ['pages' => $this->pages, 'nextPage' => $this->nextPage, 'newestId' => $this->newestId, 'syncedAt' => $this->syncedAt,
            'seenUpdates' => $this->seenUpdates, 'canReply' => $this->canReply, 'day' => $this->day, 'empty' => $this->empty] = $result['state'];

        foreach ($result['notify'] as $pageId) {
            $this->dispatch($this->event($pageId));
        }

        if (! $result['render']) {
            $this->skipRender();
        }
    }

    public function render(TranscriptQuery $query): View
    {
        if ($this->pages === [] || $this->syncedAt === '') {
            $this->open($query);
        }

        // O casco não tem bolha com nome de transição: quem anima a mensagem nova é a página viva.
        $this->skipTransition();

        // O "Ver anteriores" e o teto olham a partir da página mais antiga carregada.
        $ticket = $this->readable();
        $more = $this->more ?? ($ticket === null ? ['hasMore' => false, 'capped' => false] : $query->more($ticket, $this->pages[0]['from']));

        return view('livewire.inbox.messages', [
            'pages' => $this->pages,
            'hasMore' => $more['hasMore'],
            'capped' => $more['capped'],
            'empty' => $this->empty,
            'newestId' => $this->newestId,
            'liveBase' => $this->liveBase,
            'newestNoteId' => $this->newestNoteId,
            'ticketId' => $this->ticketId,
        ]);
    }
}
