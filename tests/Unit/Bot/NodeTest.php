<?php

namespace Tests\Unit\Bot;

use App\Models\BotSession;
use App\Services\Bot\BotEngine;
use App\Services\Bot\BotRun;
use App\Services\Bot\Effects\BotEffects;
use App\Services\Bot\Flow\FlowGraph;
use App\Services\Bot\Flow\NodeData;
use App\Services\Bot\Nodes\CondicaoNode;
use App\Services\Bot\Nodes\MensagemNode;
use LogicException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NodeTest extends TestCase
{
    public function test_bloco_que_nao_espera_o_cliente_recusa_resposta(): void
    {
        $run = new BotRun(Mockery::mock(BotEngine::class), new BotSession, FlowGraph::fromArray([]), Mockery::mock(BotEffects::class));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(MensagemNode::class.' não espera resposta do cliente.');

        (new MensagemNode)->answer($run, new NodeData, 'oi');
    }

    /** @return array<string, array{array<string, mixed>, string, string, string}> variáveis da conversa, operador, valor, porta */
    public static function comparacoes(): array
    {
        return [
            'espaços em volta não contam' => [['x' => ' Vendas '], 'igual', 'vendas', 'true'],
            'número compara como texto' => [['x' => 7], 'igual', '7', 'true'],
            'variável que não existe está vazia' => [[], 'preenchida', '', 'false'],
            'lista não vale como texto' => [['x' => ['a']], 'preenchida', '', 'false'],
        ];
    }

    /** @param  array<string, mixed>  $vars */
    #[DataProvider('comparacoes')]
    public function test_condicao_compara_a_variavel_como_texto(array $vars, string $op, string $valor, string $porta): void
    {
        $run = new BotRun(Mockery::mock(BotEngine::class), new BotSession(['vars' => $vars]), FlowGraph::fromArray([]), Mockery::mock(BotEffects::class));

        $step = (new CondicaoNode)->enter($run, new NodeData(['kind' => 'variavel', 'var' => 'x', 'op' => $op, 'valor' => $valor]));

        $this->assertSame($porta, $step->port);
    }
}
