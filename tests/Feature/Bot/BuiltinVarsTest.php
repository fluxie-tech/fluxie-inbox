<?php

namespace Tests\Feature\Bot;

use App\Models\BotSession;
use App\Services\Bot\BotEngine;
use App\Services\Bot\BotRun;
use App\Services\Bot\Effects\SimulatedEffects;
use App\Services\Bot\Flow\FlowGraph;
use App\Services\Bot\Simulation\SimulationState;
use App\Services\Bot\Vars;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

use function array_keys;

class BuiltinVarsTest extends TestCase
{
    use RefreshDatabase;

    public function test_variaveis_da_sessao_entram_como_texto_menos_as_internas_e_as_que_nao_sao_escalares(): void
    {
        $session = new BotSession(['vars' => ['qtd' => 5, 'ativo' => true, 'preco' => 1.5, '_interna' => 'x', 'lista' => ['a'], 'setor' => 7]]);
        $run = new BotRun(app(BotEngine::class), $session, FlowGraph::fromArray([]), new SimulatedEffects(new SimulationState('Teste', 'real')));

        $vars = $run->vars();

        $this->assertSame('5', $vars['qtd']);
        $this->assertSame('1', $vars['ativo']);
        $this->assertSame('1.5', $vars['preco']);
        $this->assertSame('7', $vars['setor']);
        $this->assertArrayNotHasKey('_interna', $vars);
        $this->assertArrayNotHasKey('lista', $vars);

        $run->set('setor', ['Vendas']);
        $this->assertSame('', $run->vars()['setor']);
    }

    /** O "Inserir variável" do editor lista `Vars::BUILTIN`: se o bot deixar de resolver uma delas, o cliente receberia `{{x}}` literal. */
    public function test_as_variaveis_do_editor_sao_exatamente_as_que_o_bot_resolve_sem_sessao(): void
    {
        $run = new BotRun(app(BotEngine::class), new BotSession(['vars' => []]), FlowGraph::fromArray([]), new SimulatedEffects(new SimulationState('Teste', 'real')));

        $this->assertSame(array_keys(Vars::BUILTIN), array_keys($run->vars()));
    }
}
