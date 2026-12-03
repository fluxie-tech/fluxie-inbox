<?php

use App\Models\Ticket;
use App\Models\User;
use App\Support\PresenceMember;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('inbox', fn (User $user): bool => $user->active);

Broadcast::channel('users.{id}', fn (User $user, int $id): bool => $user->active && $user->id === $id);

// Canais de presença: o retorno é o membro que os outros veem; ticket inexistente nega (403), sem 404.
Broadcast::channel('ticket.{id}', function (User $user, string $id): array|false {
    // O id vem do nome do canal: só número que caiba em bigint vira consulta, o resto nega em vez de dar erro.
    $ticket = $user->active && filter_var($id, FILTER_VALIDATE_INT) !== false && ctype_digit($id) ? Ticket::find((int) $id) : null;

    return $ticket !== null && $user->can('view', $ticket) ? PresenceMember::of($user) : false;
});

Broadcast::channel('team', fn (User $user): array|false => $user->active ? PresenceMember::of($user) : false);
