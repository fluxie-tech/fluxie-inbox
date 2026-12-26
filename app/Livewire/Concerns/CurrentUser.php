<?php

namespace App\Livewire\Concerns;

use App\Models\User;

trait CurrentUser
{
    private function user(): User
    {
        $user = auth()->user();
        assert($user instanceof User);

        return $user;
    }
}
