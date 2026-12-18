<?php

namespace Tests\Feature\Components;

use Tests\TestCase;

use function strip_tags;

class BarChartTest extends TestCase
{
    /** @param  list<array{label: string, value: int}>  $rows */
    private function chart(array $rows): string
    {
        return (string) $this->blade('<x-bar-chart :rows="$rows" caption="Volume por setor" />', ['rows' => $rows]);
    }

    public function test_cada_item_diz_o_valor_e_a_fatia_do_total_na_dica(): void
    {
        $html = $this->chart([['label' => 'Vendas', 'value' => 6], ['label' => 'Suporte', 'value' => 2]]);

        $this->assertStringContainsString('75% do total', strip_tags($html));
        $this->assertStringContainsString('25% do total', strip_tags($html));
    }

    public function test_tudo_zero_nao_divide_por_zero(): void
    {
        $html = $this->chart([['label' => 'A', 'value' => 0]]);

        $this->assertStringContainsString('0% do total', strip_tags($html));
    }

    public function test_rotulo_e_escapado(): void
    {
        $html = $this->chart([['label' => '<script>x</script>', 'value' => 1], ['label' => 'a" onmouseover="x', 'value' => 1]]);

        $this->assertStringNotContainsString('<script>x</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        // As aspas do rótulo não fecham um atributo nem abrem outro.
        $this->assertStringNotContainsString('" onmouseover="x"', $html);
        $this->assertStringContainsString('&quot;', $html);
    }
}
