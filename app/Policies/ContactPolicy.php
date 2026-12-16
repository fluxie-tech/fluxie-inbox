<?php

namespace App\Policies;

use App\Models\User;

class ContactPolicy
{
    /** Corrigir o número de WhatsApp: administrador e supervisor, de qualquer contato (contato não pertence a setor). */
    public function updatePhone(User $user): bool
    {
        return $user->active && $user->canSeeAllSectors();
    }
}
