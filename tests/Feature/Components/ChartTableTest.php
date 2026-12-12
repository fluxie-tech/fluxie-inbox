<?php

namespace Tests\Feature\Components;

use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChartTableTest extends TestCase
{
    /** @return array<string, array{0: string, 1: array<string, mixed>, 2: list<string>}> */
    public static function charts(): array
    {
        $cells = fn (int $count): array => [['hour' => '7h', 'count' => $count, 'business' => true], ['hour' => 'fora', 'count' => 0, 'business' => false]];

        return [
            'setor' => ['<x-bar-chart :rows="$rows" caption="Volume por setor" />', ['rows' => [['label' => 'Vendas', 'value' => 6], ['label' => 'Suporte', 'value' => 2]]], ['Vendas', '6', '75%']],
            'atendente' => ['<x-agent-chart :rows="$rows" :sla-seconds="600" caption="Mediana" />', ['rows' => [['name' => 'Ana', 'seconds' => 300], ['name' => 'Bia', 'seconds' => null]]], ['Ana', '5 min', 'dentro do SLA', 'Bia', 'sem resposta medida']],
            'tendência' => ['<x-trend-chart :points="$points" :target="90" caption="SLA por dia" />', ['points' => [['day' => '2026-10-27', 'label' => '27/10', 'percent' => 50.0], ['day' => '2026-10-28', 'label' => '28/10', 'percent' => null]]], ['27/10', '50%', 'abaixo da meta', '28/10', 'sem resposta medida']],
            'mapa de calor' => ['<x-heatmap :rows="$rows" :max="4" caption="Mensagens por hora" />', ['rows' => [['day' => 'seg', 'cells' => $cells(4)]]], ['7h', 'fora', 'seg', '4']],
        ];
    }

    /** @param array<string, mixed> $data @param list<string> $cells */
    #[DataProvider('charts')]
    public function test_cada_grafico_tem_a_tabela_dos_dados_uma_vez_so_num_bloco_fechado(string $template, array $data, array $cells): void
    {
        $html = Blade::render($template, $data);

        $this->assertSame(1, preg_match_all('#<table#', $html), 'a tabela aparece uma vez só (nada de cópia para leitor de tela)');
        // Fechado por padrão: o <details> que guarda a tabela não tem o atributo open.
        $this->assertMatchesRegularExpression('#<details(?![^>]*\sopen[\s>])[^>]*>\s*<summary[^>]*>.*?Ver como tabela.*?</summary>.*?<table#s', $html);
        $this->assertSame(1, substr_count(strip_tags($html), 'Ver como tabela'));
        $this->assertSeeInOrderIn(strip_tags(substr($html, strpos($html, '<table'))), $cells);
    }

    public function test_a_legenda_do_mapa_de_calor_diz_pouco_e_muito_em_texto(): void
    {
        $html = Blade::render('<x-heatmap :rows="$rows" :max="4" caption="x" />', ['rows' => [['day' => 'seg', 'cells' => [['hour' => '7h', 'count' => 1, 'business' => false]]]]]);

        $this->assertMatchesRegularExpression('/pouco.*muito/s', strip_tags(substr($html, 0, strpos($html, '<details'))));
    }

    /** @param list<string> $needles */
    private function assertSeeInOrderIn(string $text, array $needles): void
    {
        $offset = 0;
        foreach ($needles as $needle) {
            $found = mb_strpos($text, $needle, $offset);
            $this->assertNotFalse($found, "não achei \"{$needle}\" na tabela, nessa ordem");
            $offset = $found + mb_strlen($needle);
        }
    }
}
