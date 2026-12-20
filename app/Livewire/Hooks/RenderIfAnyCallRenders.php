<?php

namespace App\Livewire\Hooks;

use Closure;
use Livewire\Component;
use Livewire\ComponentHook;
use Livewire\Features\SupportEvents\SupportEvents;
use Livewire\Mechanisms\DataStore;

use function is_int;
use function is_string;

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

    private const ORIGIN = 'renderIfAnyCall.origin';

    private const LISTENERS = 'renderIfAnyCall.listeners';

    /** Uma instância por componente: a primeira chamada da requisição guarda a origem do `skipRender`. */
    private bool $seen = false;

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
        if (! $this->seen) {
            $this->seen = true;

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

            // Com origem gravada o `skipRender` volta a ser o dela, não sobra voto de redesenho e o resto deste fecho não muda nada.
            if ($store->has($this->component, self::ORIGIN)) {
                $store->set($this->component, 'skipRender', $store->get($this->component, self::ORIGIN));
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
        /** @var Component $component o Livewire só liga o gancho a um componente */
        $component = $this->component;

        $event = $params[0] ?? null;

        if ($method === '__dispatch' && is_string($event)) {
            $method = $this->listeners($component)[$event] ?? $method;
        }

        return ($metadata['renderless'] ?? false) || $component->isRenderlessMethod($method);
    }

    /**
     * Evento => método do ouvinte, lido uma vez por requisição (cada leitura chama `getListeners()` e resolve os `#[On]`).
     * Premissa: o nome com placeholder (`{prop}`) também é lido uma vez; se a prop mudar no meio do commit, o evento fica fora do
     * mapa e cai em "redesenha", o lado seguro.
     *
     * @return array<array-key, string>
     */
    private function listeners(Component $component): array
    {
        $store = app(DataStore::class);

        /** @var array<array-key, string>|null $map */
        $map = $store->get($component, self::LISTENERS);

        if ($map === null) {
            $map = [];
            /** @var array<array-key, string> $all */
            $all = SupportEvents::getComponentListeners($component);

            foreach ($all as $event => $method) {
                $name = is_int($event) ? $method : $event;

                // O primeiro que casa vale, como no `SupportEvents::getListenerMethodName`.
                if (! isset($map[$name])) {
                    $map[$name] = $method;
                }
            }

            $store->set($component, self::LISTENERS, $map);
        }

        return $map;
    }
}
