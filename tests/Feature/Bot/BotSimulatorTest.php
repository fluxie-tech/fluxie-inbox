<?php

namespace Tests\Feature\Bot;

use App\Enums\TicketStatus;
use App\Models\BotSession;
use App\Models\BusinessHour;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Bot\DefaultWorkflow;
use App\Services\Bot\Effects\SimulatedEffects;
use App\Services\Bot\Simulation\BotSimulator;
use App\Services\Bot\Simulation\SimulationState;
use App\Services\Inbox\BusinessHours;
use App\Services\Team\UserActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BotSimulatorTest extends TestCase
{
    use RefreshDatabase;

    private Sector $vendas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendas = Sector::factory()->create(['name' => 'Vendas', 'menu_order' => 1]);
    }

    /**
     * @param  list<array{string, string, array<string, mixed>}>  $nodes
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

    /** @return list<string> */
    private function texts(SimulationState $state, string $kind): array
    {
        return array_values(array_map(fn (array $l): string => $l['text'], array_filter($state->log, fn (array $l): bool => $l['kind'] === $kind)));
    }

    private function sim(): BotSimulator
    {
        return app(BotSimulator::class);
    }

    /** @return array<string, mixed> Início → Menu(Vendas) → Transferir(Vendas) */
    private function menuGraph(): array
    {
        return $this->graph(
            [['i', 'inicio', []], ['m', 'mensagem', ['texto' => 'Oi {{nome}}']], ['mn', 'menu', ['texto' => 'Escolha', 'opcoes' => ['Vendas']]], ['t', 'transferir', ['setor_id' => $this->vendas->id]]],
            [['i', 'out', 'm'], ['m', 'out', 'mn'], ['mn', 'opt:1', 't']],
        );
    }

    public function test_mensagem_menu_e_transferir_registram_log_trilha_e_desfecho(): void
    {
        $state = $this->sim()->start($this->menuGraph(), 'Maria', 'real');

        $this->assertSame('menu', $state->session['waiting']);
        $this->assertSame(['Oi Maria', "Escolha\n\n1 - Vendas\n\nPara falar com um atendente digite #sair"], $this->texts($state, 'bot'));
        $this->assertSame(['i', 'm', 'mn'], $state->trail);
        $this->assertNull($state->outcome);

        $this->sim()->reply($this->menuGraph(), $state, '1');

        $this->assertSame('fila', $state->outcome);
        $this->assertContains('entraria na fila de Vendas', $this->texts($state, 'efeito'));
        $this->assertSame(['i', 'm', 'mn', 't'], $state->trail);
        $this->assertSame(['1'], $this->texts($state, 'cliente'));
    }

    public function test_menu_usa_a_mesma_regra_de_numero_e_sair_do_motor_real(): void
    {
        $state = $this->sim()->start($this->menuGraph(), 'Maria', 'real');
        $this->sim()->reply($this->menuGraph(), $state, 'opção 1.');
        $this->assertSame('fila', $state->outcome);

        $other = $this->sim()->start($this->menuGraph(), 'Maria', 'real');
        $this->sim()->reply($this->menuGraph(), $other, '#sair');
        $this->assertSame('fila', $other->outcome);
        $this->assertContains('entraria na fila de Vendas', $this->texts($other, 'efeito'));
        $this->assertContains('Vou encaminhar você para o setor Vendas. Seu protocolo é TESTE.', $this->texts($other, 'bot'));
    }

    public function test_pergunta_valida_cnpj_e_guarda_formatado(): void
    {
        $g = $this->graph(
            [['i', 'inicio', []], ['p', 'pergunta', ['texto' => 'CNPJ?', 'variavel' => 'cnpj', 'validacao' => 'cnpj']], ['t', 'transferir', []]],
            [['i', 'out', 'p'], ['p', 'out', 't']],
        );

        $state = $this->sim()->start($g, 'Maria', 'real');
        $this->sim()->reply($g, $state, '11222333000181');

        $this->assertSame('11.222.333/0001-81', $state->session['vars']['cnpj']);
    }

    public function test_pergunta_errada_tres_vezes_sai_por_erros(): void
    {
        $g = $this->graph(
            [['i', 'inicio', []], ['p', 'pergunta', ['texto' => 'CNPJ?', 'variavel' => 'cnpj', 'validacao' => 'cnpj']], ['t', 'transferir', []]],
            [['i', 'out', 'p'], ['p', 'out', 't']],
        );

        $state = $this->sim()->start($g, 'Maria', 'real');
        foreach (['a', 'b', 'c'] as $wrong) {
            $this->sim()->reply($g, $state, $wrong);
        }

        $this->assertSame('fila', $state->outcome);
        $this->assertSame(2, count(array_filter($this->texts($state, 'bot'), fn (string $t): bool => $t === 'Resposta inválida. Tente de novo.')));
        $this->assertContains('entraria na fila de Vendas', $this->texts($state, 'efeito'));
    }

    public function test_bloco_apagado_entre_respostas_vai_para_erros(): void
    {
        $state = $this->sim()->start($this->menuGraph(), 'Maria', 'real');
        $without = $this->graph([['i', 'inicio', []], ['t', 'transferir', []]], [['i', 'out', 't']]);

        $this->sim()->reply($without, $state, '1');

        $this->assertSame('fila', $state->outcome);
    }

    public function test_relogio_forcado_escolhe_o_ramo_do_horario(): void
    {
        $g = $this->graph(
            [['i', 'inicio', []], ['c', 'condicao', ['kind' => 'horario']], ['a', 'mensagem', ['texto' => 'Aberto']], ['f', 'mensagem', ['texto' => 'Fechado']], ['t', 'transferir', []]],
            [['i', 'out', 'c'], ['c', 'true', 'a'], ['c', 'false', 'f'], ['a', 'out', 't'], ['f', 'out', 't']],
        );

        $this->assertContains('Aberto', $this->texts($this->sim()->start($g, 'Maria', 'aberto'), 'bot'));
        $this->assertContains('Fechado', $this->texts($this->sim()->start($g, 'Maria', 'fechado'), 'bot'));
    }

    public function test_relogio_fechado_sem_horario_cadastrado_renderiza_proximo_horario(): void
    {
        $g = $this->graph(
            [['i', 'inicio', []], ['m', 'mensagem', ['texto' => 'Voltamos {{proximo_horario}}']], ['t', 'transferir', []]],
            [['i', 'out', 'm'], ['m', 'out', 't']],
        );

        $state = $this->sim()->start($g, 'Maria', 'fechado');

        $this->assertCount(1, array_filter($this->texts($state, 'bot'), fn (string $t): bool => str_starts_with($t, 'Voltamos')));
    }

    /** Três respostas humanas recentes no setor, cada uma com `$wait` segundos de espera. */
    private function repliedRecently(Sector $sector, int $wait): void
    {
        $channel = Channel::query()->first() ?? Channel::factory()->create();

        for ($i = 0; $i < 3; $i++) {
            $replied = now()->subMinutes(10);
            Ticket::factory()->create([
                'channel_id' => $channel->id,
                'sector_id' => $sector->id,
                'status' => TicketStatus::ENCERRADO,
                'first_wait_started_at' => $replied->copy()->subSeconds($wait),
                'first_human_reply_at' => $replied,
            ]);
        }
    }

    /** @return array<string, array{string, int|null, string}> */
    public static function espera(): array
    {
        return [
            'aberto com respostas recentes' => ['aberto', 180, 'Tempo de resposta agora: cerca de 5 min.'],
            'aberto sem respostas recentes' => ['aberto', null, 'Tempo de resposta agora: em breve.'],
            'fechado diz quando abre' => ['fechado', 180, 'Tempo de resposta agora: a partir de {proximo}.'],
        ];
    }

    #[DataProvider('espera')]
    public function test_espera_usa_o_setor_escolhido_no_menu_e_o_relogio_do_simulador(string $clock, ?int $wait, string $expected): void
    {
        if ($clock === 'fechado') {
            foreach (range(0, 6) as $weekday) {
                BusinessHour::create(['weekday' => $weekday, 'opens_at' => '08:00', 'closes_at' => '18:00']);
            }
        }
        // Outro setor com resposta lenta: a conta do setor escolhido não pode misturar com ele.
        $this->repliedRecently(Sector::factory()->create(['name' => 'Suporte', 'menu_order' => 2]), 3000);
        if ($wait !== null) {
            $this->repliedRecently($this->vendas, $wait);
        }
        $g = $this->graph(
            [['i', 'inicio', []], ['ms', 'menu_setores', ['texto' => 'Setor?']], ['m', 'mensagem', ['texto' => 'Tempo de resposta agora: {{espera}}.']], ['t', 'transferir', []]],
            [['i', 'out', 'ms'], ['ms', 'setor', 'm'], ['m', 'out', 't']],
        );

        $state = $this->sim()->start($g, 'Maria', $clock);
        $this->sim()->reply($g, $state, '1');

        $expected = str_replace('{proximo}', app(BusinessHours::class)->nextOpeningLabel(now()), $expected);
        $this->assertContains($expected, $this->texts($state, 'bot'));
    }

    /** @return array<string, array{string, string}> hora local (segunda-feira, 2 faixas: 8h–12h e 13h–18h) e o texto */
    public static function esperaPertoDoFechamento(): array
    {
        return [
            '17:55 com fechamento às 18h' => ['2026-12-14 17:55', 'a partir de amanhã às 8h'],
            'antes do almoço' => ['2026-12-14 11:55', 'a partir de hoje às 13h'],
            'meio do expediente' => ['2026-12-14 14:00', 'cerca de 10 min'],
        ];
    }

    #[DataProvider('esperaPertoDoFechamento')]
    public function test_espera_que_atravessa_o_fechamento_diz_quando_abre(string $local, string $expected): void
    {
        $this->travelTo(Carbon::parse($local, config()->string('app.display_timezone')));
        foreach (range(0, 6) as $weekday) {
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '08:00', 'closes_at' => '12:00']);
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '13:00', 'closes_at' => '18:00']);
        }
        $this->repliedRecently($this->vendas, 600);
        $g = $this->graph(
            [['i', 'inicio', []], ['m', 'mensagem', ['texto' => 'Tempo: {{espera}}.']], ['t', 'transferir', []]],
            [['i', 'out', 'm'], ['m', 'out', 't']],
        );

        $state = $this->sim()->start($g, 'Maria', 'real');

        $this->assertContains("Tempo: {$expected}.", $this->texts($state, 'bot'));
    }

    public function test_atendimento_padrao_avisa_a_espera_do_setor_escolhido(): void
    {
        $this->repliedRecently($this->vendas, 180);
        $g = DefaultWorkflow::graph();

        $state = $this->sim()->start($g, 'Maria', 'aberto');
        $this->sim()->reply($g, $state, '1');

        $this->assertContains('Certo! Seu protocolo é TESTE. Você entrou na fila de Vendas. Tempo de resposta agora: cerca de 5 min.', $this->texts($state, 'bot'));
    }

    public function test_aviso_de_encaminhamento_usa_a_espera_do_setor_entregue(): void
    {
        $this->repliedRecently($this->vendas, 180);
        // Setor lento com mais respostas: a mediana da empresa inteira sairia "mais de 30 min", diferente da de Vendas.
        $suporte = Sector::factory()->create(['name' => 'Suporte', 'menu_order' => 2]);
        $this->repliedRecently($suporte, 3000);
        $this->repliedRecently($suporte, 3000);
        $g = [...$this->menuGraph(), 'settings' => ['mensagens' => ['encaminhamento_setor' => 'Entrando na fila de {{setor}}: {{espera}}.']]];

        $state = $this->sim()->start($g, 'Maria', 'aberto');
        $this->sim()->reply($g, $state, '#sair');

        $this->assertContains('Entrando na fila de Vendas: cerca de 5 min.', $this->texts($state, 'bot'));
    }

    public function test_silencio_encaminha_por_timeout_e_so_uma_vez(): void
    {
        $state = $this->sim()->start($this->menuGraph(), 'Maria', 'real');

        $this->sim()->silence($this->menuGraph(), $state);
        $this->assertSame('fila', $state->outcome);

        $before = $state->log;
        $this->sim()->silence($this->menuGraph(), $state);
        $this->assertSame($before, $state->log);
    }

    public function test_resposta_depois_do_desfecho_e_ignorada(): void
    {
        $state = $this->sim()->start($this->menuGraph(), 'Maria', 'real');
        $this->sim()->reply($this->menuGraph(), $state, '1');
        $before = $state->toArray();

        $this->sim()->reply($this->menuGraph(), $state, 'oi de novo');

        $this->assertSame($before, $state->toArray());
    }

    public function test_efeitos_dos_blocos_viram_linhas(): void
    {
        $tag = Tag::factory()->create(['name' => 'VIP']);
        $agent = User::factory()->create(['name' => 'Fulano', 'active' => true]);
        $agent->sectors()->attach($this->vendas);
        app(UserActivity::class)->touch($agent);
        Storage::fake('local');
        Storage::disk('local')->put('bot/catalogo.pdf', '%PDF');

        $g = $this->graph(
            [
                ['i', 'inicio', []],
                ['p', 'pergunta', ['texto' => 'Seu nome?', 'variavel' => 'nome_digitado']],
                ['sc', 'salvar_contato', ['campo' => 'name', 'variavel' => 'nome_digitado']],
                ['tg', 'etiquetar', ['tag_id' => $tag->id]],
                ['nt', 'nota', ['texto' => 'Nome: {{nome_digitado}}']],
                ['e', 'esperar', ['segundos' => 3]],
                ['md', 'midia', ['path' => 'bot/catalogo.pdf', 'legenda' => 'Catálogo']],
                ['m', 'mensagem', ['texto' => 'Obrigado, {{nome}}']],
                ['t', 'transferir', ['setor_id' => $this->vendas->id, 'atribuir_a' => $agent->id]],
            ],
            [['i', 'out', 'p'], ['p', 'out', 'sc'], ['sc', 'out', 'tg'], ['tg', 'out', 'nt'], ['nt', 'out', 'e'], ['e', 'out', 'md'], ['md', 'out', 'm'], ['m', 'out', 't']],
        );

        $state = $this->sim()->start($g, 'Maria', 'real');
        $this->sim()->reply($g, $state, 'Ana');

        $this->assertSame([
            'gravaria no contato: name = Ana',
            'etiquetaria "VIP"',
            'registraria a nota: Nome: Ana',
            'esperaria 3 s',
            'enviaria a mídia catalogo.pdf (legenda: Catálogo)',
            'entraria na fila de Vendas, atribuído a Fulano',
        ], $this->texts($state, 'efeito'));
        $this->assertContains('Obrigado, Ana', $this->texts($state, 'bot'), 'o nome salvo no contato vale nas mensagens seguintes');
    }

    /** @return array<string, array{string, string}> */
    public static function gravacoesQueNaoAcontecem(): array
    {
        return [
            'campo fora da lista' => ['wa_id', 'x'],
            'valor só com espaços' => ['name', '   '],
        ];
    }

    #[DataProvider('gravacoesQueNaoAcontecem')]
    public function test_salvar_no_contato_nao_grava_campo_fora_da_lista_nem_valor_em_branco(string $campo, string $resposta): void
    {
        $g = $this->graph(
            [['i', 'inicio', []], ['p', 'pergunta', ['texto' => 'Algo?', 'variavel' => 'x']], ['sc', 'salvar_contato', ['campo' => $campo, 'variavel' => 'x']], ['m', 'mensagem', ['texto' => 'Fim']]],
            [['i', 'out', 'p'], ['p', 'out', 'sc'], ['sc', 'out', 'm']],
        );

        $state = $this->sim()->start($g, 'Maria', 'real');
        $this->sim()->reply($g, $state, $resposta);

        $this->assertSame(['entraria na fila de Vendas'], $this->texts($state, 'efeito'), 'só a fila; nada gravado no contato');
        $this->assertContains('Fim', $this->texts($state, 'bot'));
    }

    public function test_pessoa_ausente_nao_recebe_no_simulador_como_na_entrega(): void
    {
        $agent = User::factory()->create(['name' => 'Fulano', 'active' => true]);
        $agent->sectors()->attach($this->vendas);
        $this->travelTo(now()->subMinutes(UserActivity::AWAY_AFTER_MINUTES));
        app(UserActivity::class)->touch($agent);
        $this->travelBack();

        $g = $this->graph(
            [['i', 'inicio', []], ['t', 'transferir', ['setor_id' => $this->vendas->id, 'atribuir_a' => $agent->id]]],
            [['i', 'out', 't']],
        );

        $state = $this->sim()->start($g, 'Maria', 'real');

        $this->assertSame(['entraria na fila de Vendas'], $this->texts($state, 'efeito'));
    }

    public function test_condicao_por_etiqueta_enxerga_a_etiqueta_aplicada_antes_no_teste(): void
    {
        $tag = Tag::factory()->contato()->create(['name' => 'VIP']);
        $g = $this->graph(
            [['i', 'inicio', []], ['tg', 'etiquetar', ['tag_id' => $tag->id]], ['c', 'condicao', ['kind' => 'etiqueta', 'tag_id' => $tag->id]], ['s', 'mensagem', ['texto' => 'SIM']], ['n', 'mensagem', ['texto' => 'NAO']], ['e', 'encerrar', []]],
            [['i', 'out', 'tg'], ['tg', 'out', 'c'], ['c', 'true', 's'], ['c', 'false', 'n'], ['s', 'out', 'e'], ['n', 'out', 'e']],
        );

        $state = $this->sim()->start($g, 'Maria', 'real');

        $this->assertSame(['SIM'], $this->texts($state, 'bot'));
    }

    public function test_condicao_de_retorno_no_simulador_segue_o_caminho_de_quem_nunca_foi_atendido(): void
    {
        $g = $this->graph(
            [['i', 'inicio', []], ['c', 'condicao', ['kind' => 'retorno']], ['s', 'mensagem', ['texto' => 'VOLTOU']], ['n', 'mensagem', ['texto' => 'NOVO']], ['e', 'encerrar', []]],
            [['i', 'out', 'c'], ['c', 'true', 's'], ['c', 'false', 'n'], ['s', 'out', 'e'], ['n', 'out', 'e']],
        );

        $state = $this->sim()->start($g, 'Maria', 'real');

        $this->assertSame(['NOVO'], $this->texts($state, 'bot'));
    }

    public function test_encerrar_marca_o_desfecho(): void
    {
        $g = $this->graph([['i', 'inicio', []], ['e', 'encerrar', []]], [['i', 'out', 'e']]);

        $state = $this->sim()->start($g, 'Maria', 'real');

        $this->assertSame('encerrada', $state->outcome);
        $this->assertSame(BotSession::CLOSED, $state->session['state']);
        $this->assertContains('encerraria a conversa', $this->texts($state, 'efeito'));
    }

    public function test_passos_acima_do_teto_vao_para_erros(): void
    {
        $g = $this->graph(
            [['i', 'inicio', []], ['a', 'mensagem', ['texto' => 'a']], ['b', 'mensagem', ['texto' => 'b']], ['t', 'transferir', []]],
            [['i', 'out', 'a'], ['a', 'out', 'b'], ['b', 'out', 'a']],
        );

        $state = $this->sim()->start($g, 'Maria', 'real');

        $this->assertSame('fila', $state->outcome);
        $this->assertLessThanOrEqual(60, count($state->log));
    }

    public function test_estado_vira_array_e_volta(): void
    {
        $state = $this->sim()->start($this->menuGraph(), 'Maria', 'real');

        $this->assertEquals($state, SimulationState::fromArray($state->toArray()));
    }

    public function test_efeitos_ignoram_fala_em_branco_e_guardam_a_etiqueta_aplicada(): void
    {
        $tag = Tag::factory()->create(['name' => 'VIP']);
        $state = new SimulationState('Maria', 'real');
        $fx = new SimulatedEffects($state);

        $fx->say("  \n");
        $fx->say('Oi');
        $fx->tag($tag);

        $this->assertSame([['kind' => 'bot', 'text' => 'Oi'], ['kind' => 'efeito', 'text' => 'etiquetaria "VIP"']], $state->log);
        $this->assertSame([$tag->id => true], $state->tags);
    }

    public function test_salvar_a_sessao_copia_o_estado_dela_para_o_teste(): void
    {
        $state = new SimulationState('Maria', 'real');
        $session = new BotSession(['node_id' => 'mn', 'vars' => ['a' => 'b'], 'attempts' => 2, 'waiting' => 'menu', 'state' => BotSession::ACTIVE]);

        (new SimulatedEffects($state))->save($session);

        $this->assertSame(['node_id' => 'mn', 'vars' => ['a' => 'b'], 'attempts' => 2, 'waiting' => 'menu', 'state' => BotSession::ACTIVE], $state->session);
    }

    /** @return array<string, array{string, string|null}> */
    public static function motivosDeEncaminhamento(): array
    {
        return [
            'sair' => ['sair', 'Encaminhado à fila: o cliente pediu um atendente (#sair).'],
            'timeout' => ['timeout', 'Encaminhado à fila: o cliente ficou em silêncio.'],
            'erros' => ['erros', 'Encaminhado à fila: o cliente errou as respostas ou o fluxo não tem saída.'],
            'fluxo (sem aviso)' => ['fluxo', null],
        ];
    }

    #[DataProvider('motivosDeEncaminhamento')]
    public function test_aviso_de_encaminhamento_do_sistema_diz_o_motivo(string $reason, ?string $expected): void
    {
        $state = new SimulationState('Maria', 'real');

        (new SimulatedEffects($state))->logHandoff($reason, null, null);

        $this->assertSame($expected === null ? [] : [['kind' => 'sistema', 'text' => $expected]], $state->log);
    }

    public function test_relogio_aberto_ignora_o_horario_cadastrado_e_o_fechado_nunca_abre(): void
    {
        // Segunda-feira 03:00 (hora local), fora do único horário cadastrado.
        $this->travelTo(Carbon::parse('2026-12-14 03:00', config()->string('app.display_timezone')));
        foreach (range(0, 6) as $weekday) {
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '08:00', 'closes_at' => '18:00']);
        }

        $this->assertTrue((new SimulatedEffects(new SimulationState('M', 'aberto')))->isOpen());
        $this->assertFalse((new SimulatedEffects(new SimulationState('M', 'fechado')))->isOpen());
        $this->assertFalse((new SimulatedEffects(new SimulationState('M', 'real')))->isOpen());
    }

    public function test_espera_do_teste_olha_so_as_respostas_das_ultimas_duas_horas(): void
    {
        $channel = Channel::factory()->create();
        // Três respostas de 3 min há 90 min (dentro da janela) e três de 50 min há 150 min (fora dela).
        foreach ([[90, 180], [150, 3000]] as [$ago, $wait]) {
            for ($i = 0; $i < 3; $i++) {
                $replied = now()->subMinutes($ago);
                Ticket::factory()->create([
                    'channel_id' => $channel->id,
                    'sector_id' => $this->vendas->id,
                    'status' => TicketStatus::ENCERRADO,
                    'first_wait_started_at' => $replied->copy()->subSeconds($wait),
                    'first_human_reply_at' => $replied,
                ]);
            }
        }

        $this->assertSame(180, (new SimulatedEffects(new SimulationState('M', 'aberto')))->firstResponseMedian($this->vendas));
    }

    public function test_silencio_so_vale_com_conversa_ativa_esperando(): void
    {
        $g = $this->menuGraph();
        $esperando = ['node_id' => 'mn', 'vars' => [], 'attempts' => 0, 'waiting' => 'menu', 'state' => BotSession::ACTIVE];

        // Ativa mas sem nada esperando: o silêncio não muda nada.
        $semEspera = new SimulationState('Maria', 'real', [...$esperando, 'waiting' => null]);
        $this->assertSame([...$semEspera->toArray()], $this->sim()->silence($g, $semEspera)->toArray());

        // Esperando, mas a conversa de teste já terminou (desfecho, ou sessão já encerrada): também não.
        foreach ([new SimulationState('Maria', 'real', $esperando, outcome: 'fila'), new SimulationState('Maria', 'real', [...$esperando, 'state' => BotSession::CLOSED])] as $terminada) {
            $antes = $terminada->toArray();
            $this->assertSame($antes, $this->sim()->silence($g, $terminada)->toArray());
        }
    }

    public function test_resposta_so_vale_com_conversa_ativa_sem_desfecho(): void
    {
        $g = $this->menuGraph();
        $esperando = ['node_id' => 'mn', 'vars' => [], 'attempts' => 0, 'waiting' => 'menu', 'state' => BotSession::ACTIVE];

        foreach ([new SimulationState('Maria', 'real', $esperando, outcome: 'fila'), new SimulationState('Maria', 'real', [...$esperando, 'state' => BotSession::CLOSED])] as $terminada) {
            $antes = $terminada->toArray();
            $this->assertSame($antes, $this->sim()->reply($g, $terminada, '1')->toArray());
        }
    }

    public function test_estado_novo_comeca_ativo_sem_bloco_e_sem_tentativas(): void
    {
        $state = new SimulationState('Maria', 'real');

        $this->assertSame(['node_id' => null, 'vars' => [], 'attempts' => 0, 'waiting' => null, 'state' => BotSession::ACTIVE], $state->session);
        $this->assertSame(['node_id' => null, 'vars' => [], 'attempts' => 0, 'waiting' => null, 'state' => BotSession::ACTIVE], $state->toSession()->only(['node_id', 'vars', 'attempts', 'waiting', 'state']));
    }

    public function test_etiquetas_aplicadas_vao_e_voltam_no_array(): void
    {
        $state = new SimulationState('Maria', 'real', tags: [7 => true]);

        $this->assertSame([7 => true], $state->toArray()['tags']);
        $this->assertSame([7 => true], SimulationState::fromArray($state->toArray())->tags);

        $semTags = $state->toArray();
        unset($semTags['tags']);
        $this->assertSame([], SimulationState::fromArray($semTags)->tags);
    }
}
