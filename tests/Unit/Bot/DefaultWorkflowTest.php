<?php

namespace Tests\Unit\Bot;

use App\Services\Bot\DefaultWorkflow;
use PHPUnit\Framework\TestCase;

class DefaultWorkflowTest extends TestCase
{
    /** Os blocos do fluxo padrão, na ordem, e nenhum por cima do outro no editor (o bloco tem 230 px de largura no CSS do `.flow-node`). */
    public function test_o_fluxo_padrao_tem_os_blocos_sem_um_cobrir_o_outro(): void
    {
        $nodes = DefaultWorkflow::graph()['nodes'];

        $this->assertSame([
            ['inicio', 'inicio'], ['horario', 'condicao'], ['saudacao', 'mensagem'], ['menu', 'menu_setores'],
            ['encaminhamento', 'mensagem'], ['transferir', 'transferir'], ['fora', 'mensagem'], ['transferir_fora', 'transferir'],
        ], array_map(fn (array $node): array => [$node['id'], $node['type']], $nodes));

        // shortcut: a altura do bloco depende do texto; 240 px é o espaço entre as linhas do próprio fluxo padrão. Se um bloco crescer além disso, medir no navegador.
        foreach ($nodes as $i => $a) {
            foreach (array_slice($nodes, $i + 1) as $b) {
                $this->assertTrue(abs($a['x'] - $b['x']) >= 230 || abs($a['y'] - $b['y']) >= 240, "{$a['id']} cobre {$b['id']}");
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
