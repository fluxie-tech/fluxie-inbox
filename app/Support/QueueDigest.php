<?php

namespace App\Support;

use App\Models\Tag;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * @phpstan-type QueueData array{contactTags: Collection<int, Tag>, ticketTags: Collection<int, Tag>, list: EloquentCollection<int, Ticket>, pending: EloquentCollection<int, Ticket>, tabCounts: array{aguardando: int, meus: int}, urgency: array{waiting: int, overdue: int, oldestSince: ?CarbonImmutable}, showSector: bool, showChannel: bool}
 *
 * Impressão do que a Fila desenha: se não mudou entre duas leituras, redesenhar daria o mesmo HTML. Só entram dados que o cartão e o
 * cabeçalho mostram; a presença do cliente fica fora, porque vive na store do navegador.
 */
final class QueueDigest
{
    /**
     * @param  QueueData  $data  o retorno de `TicketQueueQuery::queue`
     * @param  array{compact: bool, sort: string, tab: string, tagId: ?int, search: string, openInPending: bool}  $view
     */
    public static function of(array $data, array $view): string
    {
        $tickets = [];

        // A ordem entra no digest: o grupo da Automação primeiro, depois a lista; trocar dois tickets de lugar muda o desenho.
        foreach (['pending', 'list'] as $group) {
            foreach ($data[$group] as $ticket) {
                $tickets[] = self::ticket($ticket);
            }
        }

        return sha1(serialize([
            $view,
            $tickets,
            $data['tabCounts'],
            // O mais antigo entra como instante, não como minutos: o passar do tempo sozinho não muda o desenho gravado.
            [$data['urgency']['waiting'], $data['urgency']['overdue'], $data['urgency']['oldestSince']?->toIso8601String()],
            self::tags($data['contactTags']),
            self::tags($data['ticketTags']),
            $data['showSector'],
            $data['showChannel'],
        ]));
    }

    /** @return list<mixed> */
    private static function ticket(Ticket $t): array
    {
        $channel = $t->channel;

        return [
            $t->id,
            $t->status->value,
            $t->contact?->label(),
            $t->contact?->avatarUrl(),
            $t->getAttribute('unread'),
            $t->getAttribute('preview'),
            $t->slaState(),
            ($t->waiting_since ?? $t->last_inbound_at ?? $t->opened_at)->toIso8601String(),
            // Responder zera `waiting_since` sem mexer em `last_inbound_at`: o instante acima fica igual, mas o divisor muda de lugar.
            $t->waiting_since !== null,
            $t->auto_close_paused_at !== null,
            $t->isSlaAlarmMuted(),
            $t->assignee?->name,
            $t->sector?->name,
            [$channel?->id, $channel?->name, $channel?->phoneLabel(), $channel?->kind->value],
            self::tags(Tag::sortedByName($t->contact->tags ?? new EloquentCollection)),
            self::tags(Tag::sortedByName($t->tags)),
        ];
    }

    /**
     * @param  Collection<int, Tag>  $tags
     * @return array<int, array{int, string, string, string}>
     */
    private static function tags(Collection $tags): array
    {
        return $tags->map(fn (Tag $tag): array => [$tag->id, $tag->name, $tag->scope->value, $tag->color->value])->values()->all();
    }
}
