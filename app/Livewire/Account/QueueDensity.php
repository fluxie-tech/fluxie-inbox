<?php

namespace App\Livewire\Account;

use App\Enums\QueueDensity as Density;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** Seletor de densidade (cabeçalho da Fila e página Aparência): grava a densidade na conta e avisa a fila aberta. */
class QueueDensity extends Component
{
    public string $density = '';

    /** 'button' (cabeçalho da Fila) ou 'segmented' (página Aparência). */
    public string $variant = 'button';

    public function mount(): void
    {
        $this->reload();
    }

    private function reload(): void
    {
        $this->density = $this->saved()->value;
    }

    /** Botão único do cabeçalho: alterna entre Confortável e Compacto. */
    public function toggle(): void
    {
        $this->density = $this->density === Density::COMPACTO->value ? Density::CONFORTAVEL->value : Density::COMPACTO->value;
        $this->updatedDensity($this->density);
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
