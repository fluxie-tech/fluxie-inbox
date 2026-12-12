<?php

namespace App\Livewire\Account;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** Interruptor "Atalhos de teclado" da página Aparência: grava a preferência na conta. */
class KeyboardShortcuts extends Component
{
    // Não `on`: no navegador `$wire.on` é a função que ouve eventos do Livewire e esconderia a propriedade.
    public bool $enabled = true;

    public function mount(): void
    {
        $user = Auth::user();

        $this->enabled = $user instanceof User ? $user->keyboard_shortcuts : true;
    }

    public function updatedEnabled(bool $value): void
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
