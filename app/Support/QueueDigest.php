<?php

namespace App\Support;

use App\Models\Tag;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * @phpstan-type QueueData array{contactTags: Collection<int, Tag>, ticketTags: Collection<int, Tag>, list: EloquentCollection<int, Ticket>, tabCounts: array{aguardando: int, meus: int, automacao: int}, urgency: array{overdue: int, oldest: ?Ticket}}
 *
 * Impressão do que a Fila desenha: se não mudou entre duas leituras, redesenhar daria o mesmo HTML. Só entram dados que o cartão e o
 * cabeçalho mostram; a presença do cliente fica fora, porque vive na store do navegador.
 */
final class QueueDigest
{
    /**
     * @param  QueueData  $data  o retorno de `TicketQueueQuery::queue`
     * @param  array{compact: bool, sort: string, tab: string, tagId: ?int, search: string}  $view
     */
    public static function of(array $data, array $view): string
    {
        $tickets = [];

        // A ordem entra no digest: trocar dois tickets de lugar muda o desenho.
        foreach ($data['list'] as $ticket) {
            $tickets[] = self::ticket($ticket);
        }

        return sha1(serialize([
            $view,
            $tickets,
            $data['tabCounts'],
            // O mais antigo entra como instante, não como minutos: o passar do tempo sozinho não muda o desenho gravado.
            [$data['urgency']['overdue'], $data['urgency']['oldest']?->waiting_since?->toIso8601String()],
            TagList::visible($data['contactTags']),
            TagList::visible($data['ticketTags']),
        ]));
    }

    /** @return list<mixed> */
    private static function ticket(Ticket $t): array
    {
        return [
            $t->id,
            $t->status->value,
            $t->contact?->label(),
            $t->contact?->avatarUrl(),
            $t->getAttribute('unread'),
            $t->getAttribute('preview'),
            $t->slaState(),
            // Os três instantes, não só o que vale: responder zera `waiting_since` sem mexer em `last_inbound_at`, e o divisor muda de lugar.
            $t->waiting_since?->toIso8601String(),
            $t->last_inbound_at?->toIso8601String(),
            $t->opened_at->toIso8601String(),
            $t->auto_close_paused_at?->toIso8601String(),
            $t->isSlaAlarmMuted(),
            // O id junto do nome: o card diz "Com você" pelo responsável, e dois colegas podem ter o mesmo nome.
            $t->assigned_user_id,
            $t->assignee?->name,
            $t->sector?->name,
        ];
    }
}
