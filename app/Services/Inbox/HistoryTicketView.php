<?php

namespace App\Services\Inbox;

use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Support\TicketTimeline;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

use function in_array;

/** O ticket aberto no histórico: o ticket (só se estiver no histórico do usuário), as últimas mensagens, os eventos e quem encerrou. */
final class HistoryTicketView
{
    /** O Inbox abre com 50 e tem "Ver anteriores"; aqui ficam as últimas 200, com aviso. */
    public const MESSAGE_LIMIT = 200;

    /** Uma a mais que o limite: a sobra só mostra que há anteriores. */
    private const FETCH_LIMIT = self::MESSAGE_LIMIT + 1;

    public function __construct(private readonly TranscriptTimeline $transcript) {}

    /**
     * Os eventos que a conversa mostra como linha central, só do período das mensagens carregadas (com mais antigas fora, os anteriores à primeira ficam de fora).
     *
     * @param  SupportCollection<int, TicketEvent>  $events
     * @param  Collection<int, Message>  $messages
     * @return SupportCollection<int, TicketEvent>
     */
    private function inConversation(SupportCollection $events, Collection $messages, bool $hasMore): SupportCollection
    {
        $first = $hasMore ? $messages->firstOrFail()->sent_at : null;

        return $events->filter(fn (TicketEvent $event): bool => in_array($event->type, TranscriptQuery::EVENTS, true) && ($first === null || $event->created_at >= $first))->values();
    }

    /**
     * `conversation` é a conversa montada (somente leitura, no fuso de exibição); `quoted` dá a âncora de cada citada que está na página
     * (a que ficou para trás aparece sem rolar até ela); `timeline` é o `TicketTimeline` dos eventos.
     *
     * @return array{ticket: ?Ticket, hasMore: bool, events: SupportCollection<int, TicketEvent>, timeline: TicketTimeline, closer: ?string, limit: int, conversation: list<TimelineRow>, quoted: array<string, int>}
     */
    public function for(User $user, ?int $ticketId): array
    {
        $ticket = $ticketId === null
            ? null
            : Ticket::query()->inHistoryOf($user)->with(['contact.tags', 'channel', 'assignee', 'sector', 'closeReason'])->find($ticketId);

        $messages = new Collection;
        $hasMore = false;
        $events = new Collection;
        $closer = null;

        if ($ticket !== null) {
            $latest = $ticket->messages()->with(['reactions', 'edits', 'author'])->orderByDesc('sent_at')->orderByDesc('id')->limit(self::FETCH_LIMIT)->get();
            $hasMore = $latest->count() > self::MESSAGE_LIMIT;
            $messages = $latest->take(self::MESSAGE_LIMIT)->reverse()->values();
            // Os eventos de conversa (um por mensagem) não entram na linha do tempo: nem saem do banco.
            $events = $ticket->events()->whereNotIn('type', TicketTimeline::CONVERSATION)->with('actor')->orderBy('created_at')->orderBy('id')->get();
            $closer = $events->last(fn (TicketEvent $event) => $event->type === 'closed')?->actor?->name;
        }

        return [
            'ticket' => $ticket,
            'hasMore' => $hasMore,
            'events' => TicketTimeline::changes($events),
            'timeline' => new TicketTimeline($events),
            'closer' => $closer,
            'limit' => self::MESSAGE_LIMIT,
            'conversation' => $this->transcript->build($messages, new SupportCollection, config()->string('app.display_timezone'), now(), $user, true, events: $this->inConversation($events, $messages, $hasMore)),
            'quoted' => $messages->mapWithKeys(fn (Message $message): array => [$message->wa_message_id => $message->id])->all(),
        ];
    }
}
