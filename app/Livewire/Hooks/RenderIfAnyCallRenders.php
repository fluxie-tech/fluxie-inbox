<?php

namespace App\Livewire\Hooks;

use Closure;
use Livewire\ComponentHook;
use Livewire\Mechanisms\DataStore;

/**
 * O `skipRender()` de uma chamada vale para a requisição inteira no Livewire, e com vários eventos agrupados o que o componente
 * ignora apagaria o redesenho do que ele trata. Aqui a requisição só pula o render se todas as chamadas pediram (a regra do `#[Renderless]`).
 * Registrado no `register` do AppServiceProvider para rodar antes do SupportEvents, que executa o listener de `__dispatch` no próprio `call`.
 */
class RenderIfAnyCallRenders extends ComponentHook
{
    private const RENDERS = 'renderIfAnyCall.renders';

    public function call(): Closure
    {
        $store = app(DataStore::class);
        $store->unset($this->component, 'skipRender');

        return function () use ($store): void {
            // Sem `skipRender` gravado pela chamada: ela quer o redesenho, e ele vale para o resto da requisição.
            if (! $store->has($this->component, 'skipRender')) {
                $store->set($this->component, self::RENDERS, true);
            }

            if ($store->get($this->component, self::RENDERS, false)) {
                $store->unset($this->component, 'skipRender');
            }
        };
    }
}
