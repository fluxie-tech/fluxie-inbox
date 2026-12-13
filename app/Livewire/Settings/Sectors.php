<?php

namespace App\Livewire\Settings;

use App\Actions\Sectors\DeleteSector;
use App\Actions\Sectors\SectorInUse;
use App\Enums\SectorStatus;
use App\Livewire\Concerns\MovesRows;
use App\Models\Sector;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Os setores: criar, renomear, apagar (sem uso), estado e ordem no menu. O padrão (Vendas, Financeiro...) é instalado uma vez
 * por `DefaultSectors` e daí em diante é do admin.
 */
#[Title('Setores')]
class Sectors extends Component
{
    use MovesRows;

    private const NAME_LIMIT = 60;

    private const DUPLICATE_MESSAGE = 'Já existe um setor com esse nome.';

    public string $newName = '';

    /** Sobe a cada recusa do estado: troca a chave do seletor para o navegador redesenhá-lo com o estado do servidor. */
    public int $refusals = 0;

    public function mount(): void
    {
        $this->authorize('admin');
    }

    public function create(string $name): void
    {
        $this->authorize('admin');
        $this->resetErrorBag();

        $name = trim($name);

        $error = $this->nameError($name, null);

        if ($error !== null) {
            $this->addError('newName', $error);

            return;
        }

        $last = Sector::query()->max('menu_order');

        try {
            DB::transaction(fn () => Sector::query()->create([
                'name' => $name,
                'menu_order' => (is_numeric($last) ? (int) $last : 0) + 1,
                'status' => SectorStatus::ATIVO,
            ]));
        } catch (UniqueConstraintViolationException) {
            // Outro admin criou o mesmo nome entre a validação e o insert: o índice barrou, a tela explica.
            $this->addError('newName', self::DUPLICATE_MESSAGE);

            return;
        }

        $this->newName = '';
    }

    /** Verdadeiro só se gravou: o campo da tela fecha com isso. */
    public function rename(int $id, string $name): bool
    {
        $this->authorize('admin');
        $this->resetErrorBag();

        $sector = Sector::query()->findOrFail($id);
        $name = trim($name);

        $error = $this->nameError($name, $sector->id);

        if ($error !== null) {
            $this->addError('rename.'.$id, $error);

            return false;
        }

        try {
            DB::transaction(fn () => $sector->update(['name' => $name]));
        } catch (UniqueConstraintViolationException) {
            $this->addError('rename.'.$id, self::DUPLICATE_MESSAGE);

            return false;
        }

        return true;
    }

    public function remove(int $id, DeleteSector $delete): void
    {
        $this->authorize('admin');
        $this->resetErrorBag();

        try {
            $delete(Sector::query()->findOrFail($id));
        } catch (SectorInUse $e) {
            $this->addError('remove.'.$id, $e->getMessage());
        }
    }

    public function setStatus(int $id, string $status): void
    {
        $this->authorize('admin');
        $this->resetErrorBag();

        $sector = Sector::query()->findOrFail($id);
        $new = SectorStatus::tryFrom($status);

        if ($new === null) {
            $this->addError('status.'.$id, 'Estado inválido.');
            $this->refusals++;

            return;
        }

        $count = $new === SectorStatus::DESATIVADO ? $sector->openTicketsCount() : 0;

        if ($count > 0) {
            $this->addError('status.'.$id, 'Há '.$count.($count === 1 ? ' ticket aberto' : ' tickets abertos').' neste setor. Transfira ou encerre antes de desativá-lo.');
            $this->refusals++;

            return;
        }

        $sector->update(['status' => $new]);
    }

    // `$press` (o contador do clique) só distingue cliques seguidos: o Livewire junta ações iguais na fila e engoliria o segundo Enter.
    public function move(int $id, string $direction, int|float $press = 0): void
    {
        $this->authorize('admin');

        $this->moveRow(Sector::query()->orderBy('menu_order')->orderBy('id'), 'menu_order', $id, $direction);
    }

    /** Mensagem de erro do nome (vazio, longo ou repetido entre os setores não apagados) ou `null`. */
    private function nameError(string $name, ?int $ignoreId): ?string
    {
        return Validator::make(['name' => $name], [
            'name' => ['required', 'string', 'max:'.self::NAME_LIMIT, Rule::unique('sectors', 'name')->whereNull('deleted_at')->ignore($ignoreId)],
        ], [
            'name.required' => 'Informe o nome do setor.',
            'name.max' => 'O nome pode ter até '.self::NAME_LIMIT.' caracteres.',
            'name.unique' => self::DUPLICATE_MESSAGE,
        ])->errors()->first('name') ?: null;
    }

    public function render(): View
    {
        $this->skipTransitionUnlessMoved();

        return view('livewire.settings.sectors', [
            'sectors' => Sector::query()->withCount('users')->orderBy('menu_order')->orderBy('id')->get(),
            'statuses' => SectorStatus::cases(),
        ]);
    }
}
