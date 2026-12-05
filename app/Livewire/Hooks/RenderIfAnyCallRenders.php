<?php

namespace App\Livewire\Hooks;

use Closure;
use Livewire\ComponentHook;
use Livewire\Mechanisms\DataStore;

/**
 * O `skipRender()` de uma chamada vale para a requisição inteira no Livewire, e com vários eventos agrupados o que o componente
 * ignora apagaria o redesenho do que ele trata. Aqui a requisição só pula o render se todas as chamadas pediram (a regra do `#[Renderless]`).
 * Um `skipRender` gravado antes das chamadas (placeholder do lazy, filho que o pai descartou) é do Livewire e vale até o fim.
 * Registrado no `register` do AppServiceProvider para rodar antes do SupportEvents, que executa o listener de `__dispatch` no próprio `call`.
 *
 * Custo: uma chamada `#[Json]` ou de island, agrupada com uma que renderiza, passa a renderizar a página. O projeto não usa nenhum dos dois.
 */
class RenderIfAnyCallRenders extends ComponentHook
{
    private const RENDERS = 'renderIfAnyCall.renders';

    private const SEEN = 'renderIfAnyCall.seen';

    private const ORIGIN = 'renderIfAnyCall.origin';

    public function call(): Closure
    {
        $store = app(DataStore::class);

        // Na primeira chamada da requisição, o que já estava gravado é de origem (hydrate/mount), com o valor original.
        if (! $store->has($this->component, self::SEEN)) {
            $store->set($this->component, self::SEEN, true);

            if ($store->has($this->component, 'skipRender')) {
                $store->set($this->component, self::ORIGIN, $store->get($this->component, 'skipRender'));
            }
        }

        // Limpo antes da chamada, o `skipRender` que aparecer depois é o voto dela.
        $store->unset($this->component, 'skipRender');

        return function () use ($store): void {
            if ($store->has($this->component, self::ORIGIN)) {
                $store->set($this->component, 'skipRender', $store->get($this->component, self::ORIGIN));

                return;
            }

            // Sem voto de skip: a chamada quer o redesenho, e ele vale para o resto da requisição.
            if (! $store->has($this->component, 'skipRender')) {
                $store->set($this->component, self::RENDERS, true);
            }

            if ($store->get($this->component, self::RENDERS, false)) {
                $store->unset($this->component, 'skipRender');
            }
        };
    }
}
