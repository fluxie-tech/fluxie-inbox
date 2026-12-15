<?php

namespace Tests\Unit\Bot;

use App\Models\BotSession;
use App\Services\Bot\BotEngine;
use App\Services\Bot\BotRun;
use App\Services\Bot\Effects\BotEffects;
use App\Services\Bot\Flow\FlowGraph;
use App\Services\Bot\Flow\NodeData;
use App\Services\Bot\Nodes\MensagemNode;
use LogicException;
use Mockery;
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
}
