<?php

namespace App\Policies;

use App\Models\Contact;
use App\Models\User;

class ContactPolicy
{
    /** Corrigir o número de WhatsApp: administrador e supervisor, de qualquer contato (contato não pertence a setor). */
    public function updatePhone(User $user, Contact $contact): bool
    {
        return $user->active && $user->canSeeAllSectors();
    }
}
