<?php

namespace Tests\Unit\Bot;

use App\Services\Bot\Flow\FlowGraph;
use App\Services\Bot\Flow\FlowValidator;
use App\Services\Bot\Flow\NodeData;
use App\Services\Bot\Flow\NodeType;
use App\Services\Bot\Flow\WaitBudget;
use App\Services\Bot\Vars;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FlowValidatorTest extends TestCase
{
    /**
     * @param  list<array{string, string, array<string, mixed>}>  $nodes  [id, tipo, dados]
     * @param  list<array{string, string, string}>  $edges  [de, porta, para]
     * @return array<string, mixed>
     */
    private function graph(array $nodes, array $edges): array
    {
        return [
            'nodes' => array_map(fn (array $n): array => ['id' => $n[0], 'type' => $n[1], 'x' => 0, 'y' => 0, 'data' => $n[2]], $nodes),
            'edges' => array_map(fn (array $e): array => ['from' => $e[0], 'port' => $e[1], 'to' => $e[2]], $edges),
        ];
    }

    /** @return array<string, mixed> */
    private function minimal(): array
    {
        return $this->graph(
            [['i', 'inicio', []], ['m', 'mensagem', ['texto' => 'Oi']], ['t', 'transferir', []]],
            [['i', 'out', 'm'], ['m', 'out', 't']],
        );
    }

    /** @param  list<string>  $errors */
    private function assertHasError(array $errors, string $needle): void
    {
        $this->assertTrue(
            collect($errors)->contains(fn (string $e): bool => str_contains($e, $needle)),
            "Esperava um erro com '{$needle}', veio: ".json_encode($errors, JSON_UNESCAPED_UNICODE),
        );
    }

    /** @return array<string, array{string, array<string, mixed>, list<string>}> */
    public static function ports(): array
    {
        return [
            'transferir nao tem saida' => ['transferir', [], []],
            'encerrar nao tem saida' => ['encerrar', [], []],
            'menu de setores' => ['menu_setores', [], ['setor']],
            'condicao' => ['condicao', [], ['true', 'false']],
            'menu sem opcoes tem a primeira' => ['menu', [], ['opt:1']],
            'menu com tres opcoes' => ['menu', ['opcoes' => ['a', 'b', 'c']], ['opt:1', 'opt:2', 'opt:3']],
            'mensagem' => ['mensagem', [], ['out']],
        ];
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('ports')]
    public function test_portas_que_precisam_estar_ligadas(string $type, array $data, array $expected): void
    {
        $this->assertSame($expected, NodeType::from($type)->ports(new NodeData($data)));
    }

    public function test_grafo_minimo_e_valido(): void
    {
        $this->assertSame([], (new FlowValidator)->validate($this->minimal()));
    }

    public function test_nota_exige_texto_de_ate_mil_caracteres(): void
    {
        $with = fn (string $text): array => $this->graph(
            [['i', 'inicio', []], ['n', 'nota', ['texto' => $text]], ['t', 'transferir', []]],
            [['i', 'out', 'n'], ['n', 'out', 't']],
        );

        $this->assertSame([], (new FlowValidator)->validate($with('Pedido {{pedido}}')));
        $this->assertHasError((new FlowValidator)->validate($with('  ')), 'n: escreva o texto.');
        $this->assertHasError((new FlowValidator)->validate($with(str_repeat('a', 1001))), 'n: a nota passa de 1000 caracteres.');
        $this->assertSame([], (new FlowValidator)->validate($with(str_repeat('a', 1000))));
    }

    public function test_atribuir_a_exige_pessoa_ativa(): void
    {
        $with = fn (mixed $user): array => $this->graph(
            [['i', 'inicio', []], ['t', 'transferir', $user === null ? [] : ['atribuir_a' => $user]]],
            [['i', 'out', 't']],
        );

        $this->assertSame([], (new FlowValidator)->validate($with(null), null, null, [1, 2]));
        $this->assertSame([], (new FlowValidator)->validate($with(2), null, null, [1, 2]));
        $this->assertHasError((new FlowValidator)->validate($with(9), null, null, [1, 2]), 't: a pessoa 9 não existe ou está inativa.');
        $this->assertSame([], (new FlowValidator)->validate($with(9)), 'sem lista de pessoas não confere (como setores e etiquetas)');
    }

    public function test_exige_exatamente_um_inicio(): void
    {
        $none = $this->graph([['m', 'mensagem', ['texto' => 'Oi']], ['t', 'transferir', []]], [['m', 'out', 't']]);
        $this->assertHasError((new FlowValidator)->validate($none), 'um bloco Início');

        $two = $this->minimal();
        $two['nodes'][] = ['id' => 'i2', 'type' => 'inicio', 'x' => 0, 'y' => 0, 'data' => []];
        $two['edges'][] = ['from' => 'i2', 'port' => 'out', 'to' => 'm'];
        $this->assertHasError((new FlowValidator)->validate($two), 'um bloco Início');
    }

    public function test_recusa_tipo_desconhecido(): void
    {
        $graph = $this->minimal();
        $graph['nodes'][] = ['id' => 'x', 'type' => 'magia', 'x' => 0, 'y' => 0, 'data' => []];

        $this->assertHasError((new FlowValidator)->validate($graph), 'tipo desconhecido');
    }

    public function test_bloco_inalcancavel(): void
    {
        $graph = $this->minimal();
        $graph['nodes'][] = ['id' => 'solto', 'type' => 'mensagem', 'x' => 0, 'y' => 0, 'data' => ['texto' => 'Ninguém chega aqui']];
        $graph['edges'][] = ['from' => 'solto', 'port' => 'out', 'to' => 't'];

        $this->assertHasError((new FlowValidator)->validate($graph), 'solto: não é alcançado');
    }

    public function test_saida_sem_ligacao(): void
    {
        $graph = $this->graph([['i', 'inicio', []], ['m', 'mensagem', ['texto' => 'Oi']], ['t', 'transferir', []]], [['i', 'out', 'm']]);
        $graph['edges'][] = ['from' => 'i', 'port' => 'out', 'to' => 't'];

        $this->assertHasError((new FlowValidator)->validate($graph), 'm: saída "out" sem ligação');
    }

    public function test_bloco_com_varios_problemas_devolve_todos(): void
    {
        $graph = $this->graph([['i', 'inicio', []], ['m', 'mensagem', []], ['t', 'transferir', []]], [['i', 'out', 'm'], ['m', 'extra', 'fantasma']]);
        $errors = (new FlowValidator)->validate($graph);

        $this->assertHasError($errors, 'm: escreva o texto.');
        $this->assertHasError($errors, 'm: saída "out" sem ligação');
        $this->assertHasError($errors, 'm: ligação para um bloco que não existe (fantasma).');
    }

    public function test_ligacao_para_bloco_que_nao_existe(): void
    {
        $graph = $this->minimal();
        $graph['edges'][] = ['from' => 'm', 'port' => 'extra', 'to' => 'fantasma'];

        $this->assertHasError((new FlowValidator)->validate($graph), 'm: ligação para um bloco que não existe (fantasma).');
    }

    public function test_exige_um_bloco_final(): void
    {
        $graph = $this->graph(
            [['i', 'inicio', []], ['p', 'pergunta', ['texto' => 'Nome?', 'variavel' => 'nome', 'validacao' => 'texto']]],
            [['i', 'out', 'p'], ['p', 'out', 'p']],
        );

        $this->assertHasError((new FlowValidator)->validate($graph), 'Transferir ou Encerrar');
    }

    public function test_ciclo_sem_bloco_que_espera_o_cliente_e_recusado(): void
    {
        $graph = $this->graph(
            [['i', 'inicio', []], ['a', 'mensagem', ['texto' => 'A']], ['b', 'mensagem', ['texto' => 'B']], ['t', 'transferir', []], ['c', 'condicao', ['kind' => 'horario']]],
            [['i', 'out', 'a'], ['a', 'out', 'b'], ['b', 'out', 'c'], ['c', 'true', 'a'], ['c', 'false', 't']],
        );

        $this->assertHasError((new FlowValidator)->validate($graph), 'ciclo');
    }

    public function test_ciclo_com_menu_e_valido(): void
    {
        $graph = $this->graph(
            [['i', 'inicio', []], ['m', 'menu', ['texto' => 'Escolha', 'opcoes' => ['Ver de novo', 'Falar com alguém']]], ['t', 'transferir', []]],
            [['i', 'out', 'm'], ['m', 'opt:1', 'm'], ['m', 'opt:2', 't']],
        );

        $this->assertSame([], (new FlowValidator)->validate($graph));
    }

    /** @return array<string, array{list<array{string, string, array<string, mixed>}>, list<array{string, string, string}>, bool}> */
    public static function esperas(): array
    {
        $wait = fn (string $id, int $seconds): array => [$id, 'esperar', ['segundos' => $seconds]];

        return [
            'seguidas acima de 60 s' => [[['i', 'inicio', []], $wait('a', 30), $wait('b', 30), $wait('c', 5), ['t', 'transferir', []]], [['i', 'out', 'a'], ['a', 'out', 'b'], ['b', 'out', 'c'], ['c', 'out', 't']], false],
            'exatos 60 s' => [[['i', 'inicio', []], $wait('a', 30), $wait('b', 30), ['t', 'transferir', []]], [['i', 'out', 'a'], ['a', 'out', 'b'], ['b', 'out', 't']], true],
            'acima de 30 s conta como 30' => [[['i', 'inicio', []], $wait('a', 999), $wait('b', 30), ['t', 'transferir', []]], [['i', 'out', 'a'], ['a', 'out', 'b'], ['b', 'out', 't']], true],
            // Cada resposta do cliente é uma execução nova: o teto vale entre duas perguntas, não no fluxo inteiro.
            'um menu no meio separa as execuções' => [
                [['i', 'inicio', []], $wait('a', 30), $wait('b', 30), ['m', 'menu', ['texto' => 'Escolha', 'opcoes' => ['Um', 'Dois']]], $wait('c', 30), $wait('d', 30), ['t', 'transferir', []]],
                [['i', 'out', 'a'], ['a', 'out', 'b'], ['b', 'out', 'm'], ['m', 'opt:1', 'c'], ['m', 'opt:2', 'c'], ['c', 'out', 'd'], ['d', 'out', 't']],
                true,
            ],
            'ramos de uma condição não se somam' => [
                [['i', 'inicio', []], ['c', 'condicao', ['kind' => 'horario']], $wait('a', 30), $wait('b', 30), $wait('x', 30), $wait('y', 30), ['t', 'transferir', []]],
                [['i', 'out', 'c'], ['c', 'true', 'a'], ['a', 'out', 'b'], ['b', 'out', 't'], ['c', 'false', 'x'], ['x', 'out', 'y'], ['y', 'out', 't']],
                true,
            ],
        ];
    }

    /**
     * @param  list<array{string, string, array<string, mixed>}>  $nodes
     * @param  list<array{string, string, string}>  $edges
     */
    #[DataProvider('esperas')]
    public function test_esperas_de_uma_execucao_tem_teto_de_60_segundos(array $nodes, array $edges, bool $valid): void
    {
        $errors = (new FlowValidator)->validate($this->graph($nodes, $edges));

        $valid ? $this->assertSame([], $errors) : $this->assertHasError($errors, 'Esperar');
    }

    public function test_menu_exige_uma_ligacao_por_opcao(): void
    {
        $graph = $this->graph(
            [['i', 'inicio', []], ['m', 'menu', ['texto' => 'Escolha', 'opcoes' => ['A', 'B']]], ['t', 'transferir', []]],
            [['i', 'out', 'm'], ['m', 'opt:1', 't']],
        );

        $this->assertHasError((new FlowValidator)->validate($graph), 'm: saída "opt:2" sem ligação');
    }

    public function test_setor_e_etiqueta_precisam_existir(): void
    {
        $graph = $this->graph(
            [['i', 'inicio', []], ['e', 'etiquetar', ['tag_id' => 99]], ['t', 'transferir', ['setor_id' => 77]]],
            [['i', 'out', 'e'], ['e', 'out', 't']],
        );

        $errors = (new FlowValidator)->validate($graph, sectorIds: [1, 2], tagIds: [5]);

        $this->assertHasError($errors, 't: o setor 77 não existe');
        $this->assertHasError($errors, 'e: a etiqueta 99 não existe');
        $this->assertSame([], (new FlowValidator)->validate($graph), 'sem listas, a existência não é conferida');
    }

    public function test_condicao_por_etiqueta_precisa_de_etiqueta_existente(): void
    {
        $graph = $this->graph(
            [['i', 'inicio', []], ['c', 'condicao', ['kind' => 'etiqueta', 'tag_id' => 99]], ['t', 'transferir', []], ['u', 'transferir', []]],
            [['i', 'out', 'c'], ['c', 'true', 't'], ['c', 'false', 'u']],
        );

        $this->assertHasError((new FlowValidator)->validate($graph, tagIds: [5]), 'c: a etiqueta 99 não existe');
        $this->assertSame([], (new FlowValidator)->validate($graph, tagIds: [99]));
    }

    public function test_campos_obrigatorios_dos_blocos(): void
    {
        $graph = $this->graph(
            [['i', 'inicio', []], ['m', 'mensagem', ['texto' => '  ']], ['t', 'transferir', []]],
            [['i', 'out', 'm'], ['m', 'out', 't']],
        );

        $this->assertHasError((new FlowValidator)->validate($graph), 'm: escreva o texto');
    }

    public function test_midia_exige_o_arquivo(): void
    {
        $graph = $this->graph(
            [['i', 'inicio', []], ['m', 'midia', ['path' => ' ']], ['t', 'transferir', []]],
            [['i', 'out', 'm'], ['m', 'out', 't']],
        );

        $this->assertHasError((new FlowValidator)->validate($graph), 'm: escolha o arquivo');
    }

    /** O bot preenche estas sozinho e sobrescreveria a resposta: {{nome}} nunca mostraria o que o cliente respondeu. */
    #[DataProvider('systemVariables')]
    public function test_pergunta_nao_guarda_em_variavel_do_sistema(string $name): void
    {
        $graph = $this->graph(
            [['i', 'inicio', []], ['p', 'pergunta', ['texto' => 'Seu nome?', 'variavel' => $name, 'validacao' => 'texto']], ['t', 'transferir', []]],
            [['i', 'out', 'p'], ['p', 'out', 't']],
        );

        $this->assertHasError((new FlowValidator)->validate($graph), "p: \"{$name}\" já é uma variável do sistema");
    }

    /** @return array<string, array{string}> */
    public static function systemVariables(): array
    {
        return array_map(fn (string $key): array => [$key], array_combine(array_keys(Vars::BUILTIN), array_keys(Vars::BUILTIN)));
    }

    public function test_midia_so_da_pasta_bot(): void
    {
        foreach (['.env', 'backups/fluxie.dump', 'bot/../segredo.txt'] as $path) {
            $graph = $this->graph(
                [['i', 'inicio', []], ['m', 'midia', ['path' => $path]], ['t', 'transferir', []]],
                [['i', 'out', 'm'], ['m', 'out', 't']],
            );

            $this->assertHasError((new FlowValidator)->validate($graph), 'm: o arquivo precisa estar na pasta bot/');
        }
    }

    public function test_flow_graph_navega_pelas_ligacoes(): void
    {
        $flow = FlowGraph::fromArray($this->minimal());

        $this->assertSame('i', $flow->start());
        $this->assertSame('m', $flow->next('i'));
        $this->assertSame('t', $flow->next('m', 'out'));
        $this->assertNull($flow->next('t'));
        $this->assertSame('mensagem', $flow->node('m')['type'] ?? null);
        $this->assertNull($flow->node('nao-existe'));
        $this->assertTrue(NodeType::Menu->waits());
        $this->assertTrue(NodeType::Encerrar->isFinal());
        $this->assertFalse(NodeType::Mensagem->waits());
    }

    /** O bot só troca `{{[a-z0-9_]+}}` (minúsculas) e descarta variável que começa por `_`: outro nome guardaria uma resposta que ninguém usa. */
    public function test_pergunta_so_guarda_em_variavel_que_o_bot_resolve(): void
    {
        foreach (['CPF', 'meu cpf', 'endereço', '_interna', 'a-b'] as $name) {
            $graph = $this->graph(
                [['i', 'inicio', []], ['p', 'pergunta', ['texto' => 'Qual?', 'variavel' => $name, 'validacao' => 'texto']], ['t', 'transferir', []]],
                [['i', 'out', 'p'], ['p', 'out', 't']],
            );

            $this->assertHasError((new FlowValidator)->validate($graph), 'p: o nome da variável');
        }

        $ok = $this->graph(
            [['i', 'inicio', []], ['p', 'pergunta', ['texto' => 'Qual?', 'variavel' => 'cpf_2', 'validacao' => 'texto']], ['t', 'transferir', []]],
            [['i', 'out', 'p'], ['p', 'out', 't']],
        );

        $this->assertSame([], array_filter((new FlowValidator)->validate($ok), fn (string $e): bool => str_contains($e, 'o nome da variável')));
    }

    /** @return array<string, array{list<mixed>}> */
    public static function opcoesInvalidas(): array
    {
        return ['sem opções' => [[]], 'só espaço' => [[' ']], 'não é texto' => [[5]], 'uma em branco' => [['A', '']]];
    }

    /** @param  list<mixed>  $options */
    #[DataProvider('opcoesInvalidas')]
    public function test_menu_exige_opcoes_com_texto(array $options): void
    {
        $graph = $this->graph(
            [['i', 'inicio', []], ['m', 'menu', ['texto' => 'Escolha', 'opcoes' => $options]], ['t', 'transferir', []]],
            [['i', 'out', 'm'], ['m', 'opt:1', 't']],
        );

        $this->assertContains('m: o menu precisa de ao menos uma opção, todas com texto.', (new FlowValidator)->validate($graph));
    }

    public function test_nota_conta_caracteres_e_nao_bytes(): void
    {
        $graph = $this->graph(
            [['i', 'inicio', []], ['n', 'nota', ['texto' => str_repeat('ã', 600)]], ['t', 'transferir', []]],
            [['i', 'out', 'n'], ['n', 'out', 't']],
        );

        $this->assertSame([], (new FlowValidator)->validate($graph));
    }

    public function test_midia_da_pasta_bot_e_valida_mesmo_com_espacos_nas_pontas(): void
    {
        foreach (['bot/foto.png', ' bot/foto.png '] as $path) {
            $graph = $this->graph(
                [['i', 'inicio', []], ['m', 'midia', ['path' => $path]], ['t', 'transferir', []]],
                [['i', 'out', 'm'], ['m', 'out', 't']],
            );

            $this->assertSame([], (new FlowValidator)->validate($graph), $path);
        }
    }

    public function test_pergunta_sem_variavel_so_pede_o_nome(): void
    {
        $graph = $this->graph(
            [['i', 'inicio', []], ['p', 'pergunta', ['texto' => 'Qual?', 'variavel' => '  ', 'validacao' => 'texto']], ['t', 'transferir', []]],
            [['i', 'out', 'p'], ['p', 'out', 't']],
        );

        $this->assertSame(['p: informe o nome da variável que guarda a resposta.'], (new FlowValidator)->validate($graph));
    }

    public function test_bloco_solto_e_ciclo_aparecem_juntos(): void
    {
        $graph = $this->graph(
            [['i', 'inicio', []], ['a', 'mensagem', ['texto' => 'A']], ['b', 'mensagem', ['texto' => 'B']], ['t', 'transferir', []], ['c', 'condicao', ['kind' => 'horario']], ['solto', 'transferir', []]],
            [['i', 'out', 'a'], ['a', 'out', 'b'], ['b', 'out', 'c'], ['c', 'true', 'a'], ['c', 'false', 't']],
        );

        $this->assertSame([
            'solto: não é alcançado a partir do Início.',
            'Há um ciclo sem bloco que espere o cliente (Menu, Menu de setores ou Pergunta): a Automação ficaria em laço.',
        ], (new FlowValidator)->validate($graph));
    }

    /** Um bloco já visitado, alcançado de novo, não interrompe a busca dos que ainda faltam. */
    public function test_alcance_segue_depois_de_um_bloco_ja_visitado(): void
    {
        $graph = $this->graph(
            [['i', 'inicio', []], ['m', 'menu', ['texto' => 'Escolha', 'opcoes' => ['A', 'B', 'C']]], ['a', 'mensagem', ['texto' => 'A']], ['b', 'mensagem', ['texto' => 'B']], ['c', 'mensagem', ['texto' => 'C']], ['t', 'transferir', []]],
            [['i', 'out', 'm'], ['m', 'opt:1', 'c'], ['m', 'opt:2', 'a'], ['m', 'opt:3', 'b'], ['b', 'out', 'a'], ['a', 'out', 't'], ['c', 'out', 't']],
        );

        $this->assertSame([], (new FlowValidator)->validate($graph));
    }

    /** O ciclo está na segunda saída da condição; a primeira vai a um Menu, que espera o cliente. */
    public function test_ciclo_na_segunda_saida_depois_de_um_menu(): void
    {
        $graph = $this->graph(
            [['i', 'inicio', []], ['c', 'condicao', ['kind' => 'horario']], ['m', 'menu', ['texto' => 'Escolha', 'opcoes' => ['A']]], ['a', 'mensagem', ['texto' => 'A']], ['t', 'transferir', []]],
            [['i', 'out', 'c'], ['c', 'true', 'm'], ['c', 'false', 'a'], ['a', 'out', 'c'], ['m', 'opt:1', 't']],
        );

        $this->assertHasError((new FlowValidator)->validate($graph), 'Há um ciclo sem bloco que espere o cliente');
    }

    public function test_bloco_de_tipo_desconhecido_alcancavel_so_gera_o_proprio_erro(): void
    {
        $graph = $this->minimal();
        $graph['nodes'][] = ['id' => 'x', 'type' => 'magia', 'x' => 0, 'y' => 0, 'data' => []];
        $graph['edges'][] = ['from' => 'm', 'port' => 'extra', 'to' => 'x'];

        $this->assertSame(['x: tipo desconhecido.'], (new FlowValidator)->validate($graph));
    }

    public function test_esperas_acima_do_teto_dizem_a_soma_exata(): void
    {
        $nodes = [['i', 'inicio', []], ['a', 'esperar', ['segundos' => 30]], ['m', 'mensagem', ['texto' => 'Oi']], ['b', 'esperar', ['segundos' => 30]], ['c', 'esperar', ['segundos' => 30]], ['t', 'transferir', []]];
        $edges = [['i', 'out', 'a'], ['a', 'out', 'm'], ['m', 'out', 'b'], ['b', 'out', 'c'], ['c', 'out', 't']];

        $this->assertSame(
            ['Os blocos Esperar somam 90 s sem uma pergunta ao cliente no meio; o máximo é 60 s.'],
            (new FlowValidator)->validate($this->graph($nodes, $edges)),
        );
    }

    public function test_soma_das_esperas_memoriza_bifurcacoes_que_reconvergem(): void
    {
        // 26 esperas de 3 s, cada uma com duas saídas para a seguinte: sem memória seriam 2^26 caminhos percorridos.
        $nodes = [['i', 'inicio', []]];
        $edges = [['i', 'out', 'e0']];

        for ($k = 0; $k < 26; $k++) {
            $nodes[] = ["e{$k}", 'esperar', ['segundos' => 3]];
            $next = $k === 25 ? 't' : 'e'.($k + 1);
            $edges[] = ["e{$k}", 'a', $next];
            $edges[] = ["e{$k}", 'b', $next];
        }

        $nodes[] = ['t', 'transferir', []];
        $flow = FlowGraph::fromArray($this->graph($nodes, $edges));

        $start = microtime(true);
        $errors = WaitBudget::check($flow, $flow->ids());

        $this->assertLessThan(1.0, microtime(true) - $start);
        $this->assertSame(['Os blocos Esperar somam 78 s sem uma pergunta ao cliente no meio; o máximo é 60 s.'], $errors);
    }

    public function test_espera_conta_a_partir_de_qualquer_bloco_da_lista(): void
    {
        $flow = FlowGraph::fromArray($this->graph(
            [['i', 'inicio', []], ['a', 'esperar', ['segundos' => 30]], ['b', 'esperar', ['segundos' => 30]], ['c', 'esperar', ['segundos' => 30]], ['t', 'transferir', []]],
            [['i', 'out', 'a'], ['a', 'out', 'b'], ['b', 'out', 'c'], ['c', 'out', 't']],
        ));

        $this->assertSame([], WaitBudget::check($flow, []));
        $this->assertCount(1, WaitBudget::check($flow, ['t', 'a']));
    }
}
