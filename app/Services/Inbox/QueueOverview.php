<?php

namespace App\Services\Inbox;

use App\Enums\QueueSort;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Collection;

/** O que a Fila decide a partir da lista que mostra: onde cai o divisor dos respondidos e o resumo do dia da coluna vazia. */
final class QueueOverview
{
    /**
     * O id do ticket antes do qual vai o divisor "Já respondidas": o primeiro que não espera resposta, em "Mais urgente" (quem espera
     * vem antes). `null` sem divisor: em "Mais recente", se ninguém espera ou se todos esperam.
     *
     * @param  Collection<int, Ticket>  $list
     */
    public static function dividerBefore(Collection $list, QueueSort $sort): ?int
    {
        if ($sort !== QueueSort::URGENTE) {
            return null;
        }

        $first = $list->search(fn (Ticket $t): bool => $t->waiting_since === null);

        return is_int($first) && $first > 0 ? $list[$first]->id : null;
    }

    /**
     * O resumo da Fila sem ticket aberto: quantos ninguém assumiu, quantos do usuário esperam a resposta dele e o ticket com o prazo de resposta mais perto (ou já
     * vencido) entre os que cabe a ele responder: os dele e os sem responsável; supervisor e admin, todos. Só olha tickets que o usuário vê, sem os
     * filtros da lista: é um retrato do dia, não da busca. `null` com ticket aberto.
     *
     * @param  array{aguardando: int, meus: int}  $counts
     * @return array{waiting: int, mine: int, nearest: ?Ticket}|null
     */
    public static function summary(?Ticket $open, User $user, array $counts): ?array
    {
        if ($open !== null) {
            return null;
        }

        return [
            'waiting' => $counts['aguardando'],
            'mine' => $counts['meus'],
            // Os dois escopos: `answerableBy` sozinho traria o em atendimento sem responsável e sem setor, que o atendente não pode abrir.
            'nearest' => Ticket::query()->open()->visibleTo($user)->answerableBy($user)->whereNotNull('waiting_since')->whereNotNull('sla_due_at')
                ->with('contact')->orderBy('sla_due_at')->orderBy('id')->first(),
        ];
    }
}
