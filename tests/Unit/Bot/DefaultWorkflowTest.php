<?php

namespace Tests\Unit\Bot;

use App\Services\Bot\DefaultWorkflow;
use PHPUnit\Framework\TestCase;

use function array_filter;
use function array_map;
use function array_values;

class DefaultWorkflowTest extends TestCase
{
    /** O layout entregue ao cliente: o editor abre o fluxo padrão com os blocos exatamente nestas posições. */
    public function test_o_fluxo_padrao_chega_com_o_layout_de_cada_bloco(): void
    {
        $layout = array_map(
            fn (array $node): array => [$node['id'], $node['type'], $node['x'], $node['y']],
            DefaultWorkflow::graph()['nodes'],
        );

        $this->assertSame([
            ['inicio', 'inicio', 0, 0],
            ['horario', 'condicao', 260, 0],
            ['saudacao', 'mensagem', 520, 0],
            ['menu', 'menu_setores', 780, 0],
            ['encaminhamento', 'mensagem', 1040, 0],
            ['transferir', 'transferir', 1300, 0],
            ['fora', 'mensagem', 520, 240],
            ['transferir_fora', 'transferir', 780, 240],
        ], $layout);
    }

    /** O menu espera 5 minutos pela resposta do cliente antes de o fluxo seguir sem ela. */
    public function test_o_menu_do_fluxo_padrao_espera_cinco_minutos(): void
    {
        $menu = array_values(array_filter(DefaultWorkflow::graph()['nodes'], fn (array $node): bool => $node['id'] === 'menu'));

        $this->assertSame(5, $menu[0]['data']['timeout_min']);
    }
}
