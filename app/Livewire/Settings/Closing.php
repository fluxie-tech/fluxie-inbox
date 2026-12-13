<?php

namespace App\Livewire\Settings;

use App\Actions\CloseReasons\CloseReasonRejected;
use App\Actions\CloseReasons\SaveCloseReason;
use App\Livewire\Concerns\MovesRows;
use App\Models\CloseReason;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Os motivos do Encerrar: criar, renomear, pedir resumo, ativar, ordenar e apagar o que nunca foi usado. */
#[Title('Motivos de encerramento')]
class Closing extends Component
{
    use MovesRows;

    public string $newName = '';

    /** Sobe a cada recusa: troca a chave dos interruptores para o navegador redesenhá-los com o estado do servidor. */
    public int $refusals = 0;

    /** Chave do erro da última recusa: o interruptor recriado dessa linha pega o foco de volta. */
    public string $refocus = '';

    public function mount(): void
    {
        $this->authorize('admin');
    }

    public function create(string $name, SaveCloseReason $save): void
    {
        $this->authorize('admin');
        $this->resetErrorBag();

        $this->attempt('newName', function () use ($save, $name): void {
            $save->create($name);
            $this->newName = '';
        });
    }

    /** Verdadeiro só se gravou: o campo da tela fecha com isso. */
    public function rename(int $id, string $name, SaveCloseReason $save): bool
    {
        $this->authorize('admin');
        $this->resetErrorBag();

        return $this->attempt('rename.'.$id, fn () => $save->rename(CloseReason::query()->findOrFail($id), $name));
    }

    public function toggleSummary(int $id, bool $required): void
    {
        $this->authorize('admin');

        CloseReason::query()->findOrFail($id)->update(['requires_summary' => $required]);
    }

    public function setActive(int $id, bool $active, SaveCloseReason $save): void
    {
        $this->authorize('admin');
        $this->resetErrorBag();

        $this->attempt('active.'.$id, fn () => $save->setActive(CloseReason::query()->findOrFail($id), $active));
    }

    public function remove(int $id, SaveCloseReason $save): void
    {
        $this->authorize('admin');
        $this->resetErrorBag();

        $this->attempt('remove.'.$id, fn () => $save->delete(CloseReason::query()->findOrFail($id)));
    }

    // `$press` (o contador do clique) só distingue cliques seguidos: o Livewire junta ações iguais na fila e engoliria o segundo Enter.
    public function move(int $id, string $direction, int|float $press = 0): void
    {
        $this->authorize('admin');

        $this->moveRow(CloseReason::query()->ordered(), 'position', $id, $direction);
    }

    private function attempt(string $errorKey, callable $action): bool
    {
        try {
            $action();

            return true;
        } catch (CloseReasonRejected $e) {
            $this->addError($errorKey, $e->getMessage());
            $this->refusals++;
            $this->refocus = $errorKey;

            return false;
        }
    }

    public function render(): View
    {
        $this->skipTransitionUnlessMoved();

        return view('livewire.settings.closing', ['reasons' => CloseReason::query()->ordered()->get()]);
    }
}
