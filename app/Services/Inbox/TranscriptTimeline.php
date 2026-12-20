<?php

namespace App\Services\Inbox;

use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketNote;
use App\Models\User;
use App\Support\TicketTimeline;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

use function array_keys;
use function array_map;
use function usort;

/** Monta a linha do tempo da conversa: mensagens, notas e eventos de sistema em ordem, com separador de dia e mensagens seguidas agrupadas por autor. */
final class TranscriptTimeline
{
    private const GROUP_SECONDS = 300;

    private const WEEKDAYS = ['dom.', 'seg.', 'ter.', 'qua.', 'qui.', 'sex.', 'sáb.'];

    /**
     * As mensagens chegam com `author` já carregado (sem isso cada bolha com nome faz uma consulta).
     *
     * @param  Collection<int, Message>  $messages
     * @param  Collection<int, TicketNote>  $notes
     * @param  array{at: CarbonInterface, message: Message|null}|null  $lead
     * @param  Ticket|null  $ticket  o ticket da página, já lido; sem ele a primeira mensagem o carrega
     * @param  Collection<int, TicketEvent>|null  $events  com `actor` já carregado; a frase de cada um vem de `TicketTimeline::sentence`
     * @return list<TimelineRow>
     */
    public function build(Collection $messages, Collection $notes, string $tz, CarbonInterface $now, ?User $viewer, bool $readonly = false, ?array $lead = null, ?Ticket $ticket = null, ?Collection $events = null): array
    {
        $replies = $this->replies($messages, $viewer, $readonly, $ticket);
        $known = $this->knownContacts($messages, $readonly);
        $items = $this->ordered($messages, $notes, $events);
        // Os nomes de setor e de pessoa dos eventos vêm de uma consulta por tipo para a lista toda.
        $sentences = new TicketTimeline($events ?? new Collection);

        $today = CarbonImmutable::instance($now)->setTimezone($tz);
        $rows = [];
        // O lead (último item antes desta página) semeia o dia e o grupo; nota no lead deixa o grupo vazio.
        $day = $lead === null ? null : CarbonImmutable::instance($lead['at'])->setTimezone($tz)->toDateString();
        $previous = $lead['message'] ?? null;

        foreach ($items as [$at, $item]) {
            $local = CarbonImmutable::instance($at)->setTimezone($tz);
            $key = $local->toDateString();

            if ($key !== $day) {
                $rows[] = new TimelineRow('day', dayLabel: $this->dayLabel($local, $today));
                $day = $key;
                $previous = null;
            }

            if ($item instanceof TicketEvent) {
                $rows[] = new TimelineRow('event', $item, sentence: $sentences->sentence($item), time: $local->format('H:i'));
                $previous = null;

                continue;
            }

            if ($item instanceof TicketNote) {
                $rows[] = new TimelineRow('note', $item);
                $previous = null;

                continue;
            }

            $rows[] = $this->messageRow($item, $previous, $tz, $now, $viewer, $replies, $readonly, $known);
            $previous = $item;
        }

        return $rows;
    }

    /**
     * Mensagens, notas e eventos juntos por horário. Estável: empate fica na ordem de chegada (mensagens, depois notas, depois eventos).
     *
     * @param  Collection<int, Message>  $messages
     * @param  Collection<int, TicketNote>  $notes
     * @param  Collection<int, TicketEvent>|null  $events
     * @return list<array{0: CarbonInterface, 1: Message|TicketNote|TicketEvent}>
     */
    private function ordered(Collection $messages, Collection $notes, ?Collection $events): array
    {
        $items = [];

        foreach ([...$messages, ...$notes, ...($events ?? [])] as $item) {
            $items[] = [$item instanceof Message ? $item->sent_at : $item->created_at, $item];
        }

        $order = array_keys($items);
        usort($order, fn (int $a, int $b) => [$items[$a][0]->getTimestamp(), $a] <=> [$items[$b][0]->getTimestamp(), $b]);

        return array_map(fn (int $index): array => $items[$index], $order);
    }

    /** @param  array<string, true>  $known */
    private function messageRow(Message $item, ?Message $previous, string $tz, CarbonInterface $now, ?User $viewer, bool $replies, bool $readonly, array $known): TimelineRow
    {
        $continues = $previous !== null
            && $previous->direction === $item->direction
            && $previous->origin === $item->origin
            && $previous->author_user_id === $item->author_user_id
            && $item->sent_at->getTimestamp() - $previous->sent_at->getTimestamp() <= self::GROUP_SECONDS;

        $view = new MessageView($item, $continues, $viewer, $replies, $readonly, $now, $known);
        $stamp = fn (CarbonInterface $at): string => $at->copy()->timezone($tz)->format('d/m H:i');
        $stamps = [
            'sent' => $stamp($item->sent_at),
            'delivered' => $view->out && $item->delivered_at !== null ? $stamp($item->delivered_at) : null,
            'read' => $view->out && $item->read_at !== null ? $stamp($item->read_at) : null,
        ];

        return new TimelineRow('message', $item, continues: $continues, author: $continues ? null : MessageAuthor::label($item, $viewer), view: $view, stamps: $stamps);
    }

    private function dayLabel(CarbonImmutable $day, CarbonInterface $now): string
    {
        if ($day->isSameDay($now)) {
            return 'Hoje';
        }

        if ($day->isSameDay($now->subDay())) {
            return 'Ontem';
        }

        return $day->year === $now->year
            ? self::WEEKDAYS[$day->dayOfWeek].', '.$day->format('d/m')
            : $day->format('d/m/Y');
    }

    /**
     * "Pode responder ao ticket", uma vez por render (todas as mensagens são do mesmo ticket). Somente leitura não chama o Gate nem consulta.
     *
     * @param  Collection<int, Message>  $messages
     */
    private function replies(Collection $messages, ?User $viewer, bool $readonly, ?Ticket $ticket): bool
    {
        $ticket = $readonly || $viewer === null ? null : $ticket ?? $messages->first()?->ticket;

        return $ticket !== null && $viewer->can('reply', $ticket);
    }

    /**
     * Quais cartões de contato da página já são cadastrados, numa consulta só. Somente leitura (Histórico) mostra só o link do
     * WhatsApp, sem "já está nos contatos": nem consulta.
     *
     * @param  Collection<int, Message>  $messages
     * @return array<string, true>
     */
    private function knownContacts(Collection $messages, bool $readonly): array
    {
        return $readonly ? [] : SpecialContent::knownWaIds($messages->where('type', 'contact')->map(fn (Message $message): string => $message->body)->values()->all());
    }
}
