<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Concerns\ReadsBladeViews;

use function implode;
use function preg_match;
use function preg_match_all;
use function substr_count;

/**
 * Guarda do `flux:switch`: o `ui-switch` do Flux só dispara `change` e `input` quando o interruptor é ligado pelo teclado (Espaço e
 * Enter chamam `press()` sem `click`). Um `wire:click` no interruptor muda a tela e não chega ao servidor, então o correto é
 * `wire:change`. Este teste varre `resources/views` e falha com arquivo:linha para qualquer `<flux:switch>` com `wire:click`.
 */
class FluxSwitchBindingTest extends TestCase
{
    use ReadsBladeViews;

    public function test_o_scanner_acusa_wire_click_no_flux_switch(): void
    {
        $blade = <<<'BLADE'
            <div>
                <flux:switch :checked="$a->ativo" wire:click="setActive({{ $a->id }}, {{ $a->ativo ? 'false' : 'true' }})" label="Ativo" />
            </div>
            BLADE;

        $this->assertSame([2], self::linhasComWireClick($blade));
    }

    public function test_o_scanner_aceita_wire_change_no_flux_switch(): void
    {
        $blade = '<flux:switch :checked="$a->ativo" wire:change="setActive({{ $a->id }}, true)" label="Ativo" />';

        $this->assertSame([], self::linhasComWireClick($blade));
    }

    public function test_o_scanner_ignora_wire_click_fora_do_flux_switch(): void
    {
        $blade = '<flux:button wire:click="salvar()">Salvar</flux:button>';

        $this->assertSame([], self::linhasComWireClick($blade));
    }

    public function test_nenhuma_view_usa_wire_click_em_flux_switch(): void
    {
        $achados = [];

        foreach (self::views() as $relativo => $conteudo) {
            foreach (self::linhasComWireClick($conteudo) as $linha) {
                $achados[] = "{$relativo}:{$linha} flux:switch com wire:click (use wire:change: o teclado não dispara click)";
            }
        }

        $this->assertSame([], $achados, "Interruptor com wire:click não grava pelo teclado:\n".implode("\n", $achados));
    }

    /** @return list<int> linha de cada `<flux:switch>` que tem o atributo `wire:click` */
    private static function linhasComWireClick(string $blade): array
    {
        $linhas = [];

        // `(?<!-)` evita fechar a tag no `->` de `$modelo->campo` dentro de `{{ }}`.
        preg_match_all('/<flux:switch\b(.*?)(?<!-)\/?>/s', $blade, $tags, PREG_OFFSET_CAPTURE);

        foreach ($tags[0] as [$tag, $posicao]) {
            if (preg_match('/\swire:click\s*=/', $tag) === 1) {
                $linhas[] = substr_count($blade, "\n", 0, $posicao) + 1;
            }
        }

        return $linhas;
    }
}
