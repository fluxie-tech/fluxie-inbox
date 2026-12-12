<?php

namespace App\Livewire\Account;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** Interruptor "Atalhos de teclado" da página Aparência: grava a preferência na conta. */
class KeyboardShortcuts extends Component
{
    public bool $on = true;

    public function mount(): void
    {
        $user = Auth::user();

        $this->on = $user instanceof User ? $user->keyboard_shortcuts : true;
    }

    public function updatedOn(bool $value): void
    {
        $user = Auth::user();

        if ($user instanceof User) {
            $user->forceFill(['keyboard_shortcuts' => $value])->save();
        }
    }

    public function render(): View
    {
        return view('livewire.account.keyboard-shortcuts');
    }
}
