<?php

namespace App\Support;

use App\Models\User;

/** O que os canais de presença revelam de quem está dentro: só o necessário para mostrar o avatar. */
class PresenceMember
{
    /**
     * @return array{id: int, name: string, initials: string}
     */
    public static function of(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'initials' => $user->initials()];
    }
}
