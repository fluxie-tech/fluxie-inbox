<?php

namespace Tests\Unit\Bot;

use App\Services\Bot\DefaultWorkflow;
use PHPUnit\Framework\TestCase;

class DefaultWorkflowTest extends TestCase
{
    /** O editor abre o fluxo padrão sem um bloco por cima do outro (o bloco tem 230 px de largura no CSS do `.flow-node`). */
    public function test_nenhum_bloco_do_fluxo_padrao_cobre_outro(): void
    {
        // shortcut: 200 px é a altura estimada do bloco (ela depende do texto); se o editor ganhar blocos mais altos, subir aqui.
        $nodes = DefaultWorkflow::graph()['nodes'];

        $this->assertCount(8, $nodes);

        foreach ($nodes as $i => $a) {
            foreach (array_slice($nodes, $i + 1) as $b) {
                $this->assertTrue(
                    abs($a['x'] - $b['x']) >= 230 || abs($a['y'] - $b['y']) >= 200,
                    "{$a['id']} cobre {$b['id']}",
                );
            }
        }
    }

    /** O menu espera 5 minutos pela resposta do cliente antes de o fluxo seguir sem ela. */
    public function test_o_menu_do_fluxo_padrao_espera_cinco_minutos(): void
    {
        $menu = array_values(array_filter(DefaultWorkflow::graph()['nodes'], fn (array $node): bool => $node['id'] === 'menu'));

        $this->assertSame(5, $menu[0]['data']['timeout_min']);
    }
}
