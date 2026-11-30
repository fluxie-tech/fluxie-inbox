<?php

namespace App\Services\Inbox;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Models\Message;
use App\Models\TicketNote;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Monta a linha do tempo da conversa: mensagens e notas em ordem, com separador de dia e mensagens seguidas agrupadas por autor. */
final class TranscriptTimeline
{
    private const GROUP_SECONDS = 300;

    private const WEEKDAYS = ['dom.', 'seg.', 'ter.', 'qua.', 'qui.', 'sex.', 'sáb.'];

    /**
     * As mensagens chegam com `contact` e `author` já carregados (sem isso cada bolha faz uma consulta).
     *
     * @param  Collection<int, Message>  $messages
     * @param  Collection<int, TicketNote>  $notes
     * @return list<TimelineRow>
     */
    public function build(Collection $messages, Collection $notes, string $tz, CarbonInterface $now, ?int $viewerId): array
    {
        $items = [];

        foreach ([...$messages, ...$notes] as $item) {
            $items[] = [$item instanceof Message ? $item->sent_at : $item->created_at, $item];
        }

        // Estável: empate fica na ordem de chegada (mensagens antes de notas).
        $order = array_keys($items);
        usort($order, fn (int $a, int $b) => [$items[$a][0]->getTimestamp(), $a] <=> [$items[$b][0]->getTimestamp(), $b]);

        $today = CarbonImmutable::instance($now)->setTimezone($tz);
        $rows = [];
        $day = null;
        $previous = null;

        foreach ($order as $index) {
            [$at, $item] = $items[$index];
            $local = CarbonImmutable::instance($at)->setTimezone($tz);
            $key = $local->toDateString();

            if ($key !== $day) {
                $rows[] = new TimelineRow('day', dayLabel: $this->dayLabel($local, $today));
                $day = $key;
                $previous = null;
            }

            if ($item instanceof TicketNote) {
                $rows[] = new TimelineRow('note', $item);
                $previous = null;

                continue;
            }

            $continues = $previous !== null
                && $this->groupKey($previous) === $this->groupKey($item)
                && $item->sent_at->getTimestamp() - $previous->sent_at->getTimestamp() <= self::GROUP_SECONDS;

            $rows[] = new TimelineRow('message', $item, continues: $continues, author: $continues ? null : $this->author($item, $viewerId));
            $previous = $item;
        }

        return $rows;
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

    private function groupKey(Message $message): string
    {
        return $message->direction->value.'|'.$message->origin->value.'|'.$message->author_user_id;
    }

    private function author(Message $message, ?int $viewerId): ?string
    {
        if ($message->direction === MessageDirection::IN) {
            // `label()` nunca volta vazio; o 'Cliente' cobre só mensagem sem contato.
            return $message->contact?->label() ?? 'Cliente';
        }

        if ($message->origin !== MessageOrigin::PAINEL) {
            return null;
        }

        return $message->author_user_id !== null && $message->author_user_id === $viewerId
            ? 'Você'
            : ($message->author->name ?? 'Equipe');
    }
}
