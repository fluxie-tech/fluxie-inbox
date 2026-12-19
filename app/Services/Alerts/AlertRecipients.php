<?php

namespace App\Services\Alerts;

use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** A regra de quem recebe cada alerta. Sempre só usuários ativos. */
final class AlertRecipients
{
    /** @return Collection<int, User> */
    public function everyone(): Collection
    {
        return $this->active()->get();
    }

    /** @return Collection<int, User> */
    public function admins(): Collection
    {
        return $this->active()->where('role', UserRole::ADMIN->value)->get();
    }

    /**
     * Quem vê a fila do ticket: o mesmo critério de {@see User::canHandleSector()}, numa consulta só.
     *
     * @return Collection<int, User>
     */
    public function queue(Ticket $ticket): Collection
    {
        return $this->active()->where(fn (Builder $q) => $this->seesQueue($q, $ticket))->get();
    }

    /** @return Collection<int, User> */
    public function sla(Ticket $ticket): Collection
    {
        return $this->active()->where(function (Builder $q) use ($ticket): void {
            $q->whereIn('role', [UserRole::SUPERVISOR->value, UserRole::ADMIN->value]);

            if ($ticket->assigned_user_id !== null) {
                $q->orWhere('id', $ticket->assigned_user_id);

                return;
            }

            $q->orWhere(fn (Builder $sub) => $this->seesQueue($sub, $ticket));
        })->get();
    }

    /**
     * Tickets com SLA estourado cujo alerta este usuário recebe: a regra de {@see self::sla()} vista do outro lado
     * (o responsável, ou a fila quando não há responsável; supervisor e admin, todos). Alimenta a faixa e o som repetido.
     *
     * @return Builder<Ticket>
     */
    public function breachedFor(User $user): Builder
    {
        return Ticket::query()->slaBreachedFor($user);
    }

    /** @return Builder<User> */
    private function active(): Builder
    {
        return User::query()->where('active', true);
    }

    /** @param  Builder<User>  $q */
    private function seesQueue(Builder $q, Ticket $ticket): void
    {
        $q->where('role', '<>', UserRole::ATENDENTE->value);

        $q->when(
            $ticket->sector_id === null,
            fn (Builder $query) => $query->orWhere('role', UserRole::ATENDENTE->value),
            fn (Builder $query) => $query->orWhereHas('sectors', fn (Builder $s) => $s->whereKey($ticket->sector_id)),
        );
    }
}
