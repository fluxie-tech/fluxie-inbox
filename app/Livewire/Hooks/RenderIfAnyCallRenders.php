<?php

namespace App\Livewire\Hooks;

use Closure;
use Illuminate\Support\Arr;
use Livewire\Component;
use Livewire\ComponentHook;
use Livewire\Features\SupportEvents\SupportEvents;
use Livewire\Mechanisms\DataStore;

/**
 * O `skipRender()` de uma chamada vale para a requisição inteira no Livewire, e com vários eventos agrupados o que o componente
 * ignora apagaria o redesenho do que ele trata. Aqui a requisição só pula o render se todas as chamadas pediram (a regra do `#[Renderless]`).
 * Um `skipRender` gravado antes das chamadas (hydrate, mount, hooks `updated*` do `updateProperties`: placeholder do lazy, filho que o pai
 * descartou) é do Livewire e vale até o fim. A chamada `#[Renderless]` não grava `skipRender` sozinha, e aqui conta como voto de skip.
 * Registrado no `register` do AppServiceProvider para rodar antes do SupportEvents, que executa o listener de `__dispatch` no próprio `call`.
 *
 * Custo: uma chamada `#[Json]` ou de island, agrupada com uma que renderiza, passa a renderizar a página. O projeto não usa nenhum dos dois.
 */
class RenderIfAnyCallRenders extends ComponentHook
{
    private const RENDERS = 'renderIfAnyCall.renders';

    private const SEEN = 'renderIfAnyCall.seen';

    private const ORIGIN = 'renderIfAnyCall.origin';

    /**
     * A assinatura é a do `ComponentHook::callCall`.
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     *
     * @param  array<int, mixed>  $params
     * @param  array<string, mixed>  $metadata
     */
    public function call(string $method = '', array $params = [], mixed $returnEarly = null, array $metadata = []): Closure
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

        $renderless = $this->isRenderless($method, $params, $metadata);

        return function () use ($store, $renderless): void {
            // `#[Renderless]` é voto de skip mesmo sem gravar nada.
            if ($renderless && ! $store->has($this->component, 'skipRender')) {
                $store->set($this->component, 'skipRender', true);
            }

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

    /**
     * Como o `HandleComponents::isCallRenderless`: no `__dispatch` vale o método do listener.
     *
     * @param  array<int, mixed>  $params
     * @param  array<string, mixed>  $metadata
     */
    private function isRenderless(string $method, array $params, array $metadata): bool
    {
        $component = $this->component;

        if (! $component instanceof Component) {
            return false;
        }

        $event = $params[0] ?? null;

        if ($method === '__dispatch' && is_string($event) && in_array($event, Arr::wrap(SupportEvents::getListenerEventNames($component)), true)) {
            $method = SupportEvents::getListenerMethodName($component, $event);
        }

        return ($metadata['renderless'] ?? false) || $component->isRenderlessMethod($method);
    }
}
