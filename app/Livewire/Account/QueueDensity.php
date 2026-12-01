<?php

namespace App\Livewire\Account;

use App\Enums\QueueDensity as Density;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/** Grupo "Fila" do menu do usuário: grava a densidade na conta e avisa a fila aberta. */
class QueueDensity extends Component
{
    public string $density = '';

    public function mount(): void
    {
        $this->reload();
    }

    /** O menu do desktop e o do topo ficam no DOM ao mesmo tempo: o que não foi tocado relê o valor gravado. */
    #[On('queue-density-changed')]
    public function reload(): void
    {
        $this->density = $this->saved()->value;
    }

    public function updatedDensity(string $value): void
    {
        $chosen = Density::tryFrom($value);
        $user = Auth::user();

        if ($chosen === null || ! $user instanceof User) {
            $this->reload();

            return;
        }

        $user->forceFill(['queue_density' => $chosen])->save();
        $this->dispatch('queue-density-changed', density: $chosen->value);
    }

    public function render(): View
    {
        return view('livewire.account.queue-density');
    }

    private function saved(): Density
    {
        $user = Auth::user();

        return $user instanceof User ? $user->queue_density : Density::CONFORTAVEL;
    }
}
