<?php

use App\Models\Ticket;
use App\Models\User;
use App\Support\PresenceMember;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('inbox', fn (User $user): bool => $user->active);

Broadcast::channel('users.{id}', fn (User $user, int $id): bool => $user->active && $user->id === $id);

// Canais de presença: o retorno é o membro que os outros veem; ticket inexistente nega (403), sem 404.
Broadcast::channel('ticket.{id}', function (User $user, int $id): array|false {
    $ticket = Ticket::find($id);

    return $user->active && $ticket !== null && $user->can('view', $ticket) ? PresenceMember::of($user) : false;
});

Broadcast::channel('team', fn (User $user): array|false => $user->active ? PresenceMember::of($user) : false);
