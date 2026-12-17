<?php

namespace Tests\Unit\Bot;

use App\Services\Bot\Flow\FlowGraph;
use PHPUnit\Framework\TestCase;

/** O grafo vem do banco e do editor, sem garantia de formato: o que não casa é ignorado, nunca quebra. */
class FlowGraphTest extends TestCase
{
    public function test_so_entram_blocos_com_id_e_tipo_em_texto(): void
    {
        $flow = FlowGraph::fromArray(['nodes' => [
            ['id' => 'a', 'type' => 'inicio'],
            ['type' => 'inicio'],
            ['id' => 5, 'type' => 'inicio'],
            ['id' => 'b'],
            'texto',
        ]]);

        $this->assertSame(['a'], $flow->ids());
    }

    public function test_so_entram_ligacoes_com_origem_e_destino_em_texto(): void
    {
        $flow = FlowGraph::fromArray(['edges' => [
            ['from' => 'a', 'to' => 'b'],
            ['from' => 'c'],
            ['to' => 'b'],
            ['from' => 5, 'to' => 'b'],
            'texto',
        ]]);

        $this->assertSame(['b'], $flow->successors('a'));
        $this->assertSame([], $flow->successors('c'));
        $this->assertSame([], $flow->successors(''));
        $this->assertSame([], $flow->successors('5'));
    }

    public function test_mensagens_so_valem_com_chave_de_texto_e_settings_sem_mensagens_nao_quebra(): void
    {
        $this->assertNull(FlowGraph::fromArray(['settings' => []])->message('a'));
        $this->assertNull(FlowGraph::fromArray(['settings' => ['mensagens' => 'texto']])->message('a'));

        $flow = FlowGraph::fromArray(['settings' => ['mensagens' => ['a' => 'ok', 5 => 'numerica']]]);

        $this->assertSame('ok', $flow->message('a'));
        $this->assertNull($flow->message('5'));
    }
}
