<?php

namespace Tests\Feature\Bot;

use App\Enums\SectorStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\BusinessHour;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Bot\BotEngine;
use App\Services\Bot\Simulation\BotSimulator;
use App\Services\Bot\WorkflowPublisher;
use App\Services\Bot\WorkflowTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WorkflowTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Sector $vendas;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->user = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $this->vendas = Sector::factory()->create(['name' => 'Vendas', 'menu_order' => 1]);
        Sector::factory()->create(['name' => 'Suporte', 'menu_order' => 2]);
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create(['name' => 'Maria'])->id,
            'status' => TicketStatus::PENDENTE,
        ]);
    }

    /** @return list<string> */
    private function botTexts(): array
    {
        return Message::query()->where('ticket_id', $this->ticket->id)->where('origin', 'bot')->orderBy('id')->pluck('body')->all();
    }

    /** @return array<string, mixed> */
    private function graphWithSectors(string ...$names): array
    {
        return ['nodes' => array_map(fn (string $name): array => ['id' => 't_'.md5($name), 'type' => 'transferir', 'data' => ['setor' => $name]], $names), 'edges' => []];
    }

    public function test_resolve_troca_o_nome_do_setor_pelo_id_sem_diferenciar_caixa(): void
    {
        $sac = Sector::factory()->create(['name' => 'SAC']);

        $result = WorkflowTemplates::resolveGraph($this->graphWithSectors(' sac '));

        $this->assertSame([], $result['missing']);
        $this->assertSame($sac->id, $result['graph']['nodes'][0]['data']['setor_id']);
        $this->assertArrayNotHasKey('setor', $result['graph']['nodes'][0]['data']);
    }

    public function test_resolve_compara_nome_com_acento_e_espaco_nas_pontas_do_setor_cadastrado(): void
    {
        $otica = Sector::factory()->create(['name' => ' Ótica ']);

        $result = WorkflowTemplates::resolveGraph($this->graphWithSectors('ÓTICA'));

        $this->assertSame([], $result['missing']);
        $this->assertSame($otica->id, $result['graph']['nodes'][0]['data']['setor_id']);
    }

    public function test_em_branco_e_so_o_inicio_na_origem(): void
    {
        $this->assertSame(
            ['nodes' => [['id' => 'inicio', 'type' => 'inicio', 'x' => 0, 'y' => 0, 'data' => []]], 'edges' => []],
            WorkflowTemplates::graph(WorkflowTemplates::BLANK),
        );
    }

    public function test_resolve_trata_setor_que_nao_recebe_tickets_como_ausente(): void
    {
        Sector::factory()->create(['name' => 'SAC', 'status' => SectorStatus::DESATIVADO]);

        $result = WorkflowTemplates::resolveGraph($this->graphWithSectors('SAC'));

        $this->assertSame(['SAC'], $result['missing']);
        $this->assertArrayNotHasKey('setor_id', $result['graph']['nodes'][0]['data']);
        $this->assertArrayNotHasKey('setor', $result['graph']['nodes'][0]['data']);
    }

    public function test_resolve_lista_cada_setor_faltante_uma_vez(): void
    {
        $graph = $this->graphWithSectors('Financeiro');
        $graph['nodes'][] = ['id' => 'outro', 'type' => 'transferir', 'data' => ['setor' => 'Financeiro']];
        $graph['nodes'][] = ['id' => 'mais', 'type' => 'transferir', 'data' => ['setor' => 'Vendas']];

        $this->assertSame(['Financeiro'], WorkflowTemplates::resolveGraph($graph)['missing']);
    }

    public function test_all_marca_os_modelos_basicos_no_grupo_basicos(): void
    {
        $basicos = array_values(array_filter(WorkflowTemplates::all(), fn (array $t): bool => $t['group'] === 'Básicos'));

        $this->assertSame(['em_branco', 'padrao'], array_column($basicos, 'key'));
    }

    public function test_a_lista_traz_os_modelos_na_ordem(): void
    {
        $all = WorkflowTemplates::all();

        $this->assertSame(['em_branco', 'padrao', 'distribuidora'], array_column($all, 'key'));
        $this->assertSame(['Em branco', 'Atendimento padrão', 'Distribuidora'], array_column($all, 'name'));

        foreach ($all as $template) {
            $this->assertNotSame('', $template['description']);
        }
    }

    public function test_cada_modelo_cria_rascunho_valido_sem_publicar(): void
    {
        $publisher = app(WorkflowPublisher::class);

        foreach (WorkflowTemplates::all() as $template) {
            $workflow = $publisher->create('Fluxo '.$template['key'], $this->user, $template['key']);

            $this->assertSame(WorkflowTemplates::graph($template['key']), $workflow->draft);
            $this->assertSame(0, $workflow->versions()->count());
            $this->assertSame(0, Channel::query()->whereNotNull('workflow_id')->count());

            if ($template['key'] !== WorkflowTemplates::BLANK) {
                $this->assertSame([], $publisher->check($workflow), $template['key']);
            }
        }

        $this->assertCount(8, WorkflowTemplates::graph(WorkflowTemplates::STANDARD)['nodes']);
    }

    public function test_chave_desconhecida_cria_em_branco(): void
    {
        $workflow = app(WorkflowPublisher::class)->create('Qualquer', $this->user, 'magia');

        $this->assertCount(1, $workflow->draft['nodes']);
    }

    public function test_padrao_dentro_do_horario_passa_pelo_menu(): void
    {
        Setting::put('company.name', 'Loja Teste');
        BusinessHour::create(['weekday' => 1, 'opens_at' => '08:00:00', 'closes_at' => '18:00:00']);
        $this->travelTo(Carbon::parse('2026-11-09 10:00:00', config()->string('app.display_timezone')));
        $publisher = app(WorkflowPublisher::class);
        $workflow = $publisher->create('Padrão', $this->user, WorkflowTemplates::STANDARD);

        app(BotEngine::class)->startIfPending($this->ticket, $publisher->publish($workflow, $this->user));

        $texts = $this->botTexts();
        $this->assertSame('Olá, Maria! Bem-vindo a Loja Teste.', $texts[0]);
        $this->assertStringStartsWith('Com qual setor você quer falar?', $texts[1]);
        $this->assertStringContainsString('1 - Vendas', $texts[1]);
        $this->assertSame(TicketStatus::PENDENTE, $this->ticket->fresh()?->status);
    }

    public function test_padrao_fora_do_horario_avisa_e_vai_a_fila_geral_sem_setor(): void
    {
        BusinessHour::create(['weekday' => 1, 'opens_at' => '08:00:00', 'closes_at' => '18:00:00']);
        $this->travelTo(Carbon::parse('2026-11-09 22:00:00', config()->string('app.display_timezone')));
        $publisher = app(WorkflowPublisher::class);
        $workflow = $publisher->create('Padrão', $this->user, WorkflowTemplates::STANDARD);

        app(BotEngine::class)->startIfPending($this->ticket, $publisher->publish($workflow, $this->user));

        $this->assertStringContainsString('segunda, das 8h às 18h', $this->botTexts()[0]);
        $fresh = $this->ticket->fresh();
        $this->assertSame(TicketStatus::AGUARDANDO, $fresh?->status);
        $this->assertNull($fresh?->sector_id);
    }

    /** @return array{0: list<string>, 1: ?string} textos do bot e o outcome */
    private function simulatedBotTexts(string $clock, string ...$replies): array
    {
        $graph = WorkflowTemplates::graph(WorkflowTemplates::STANDARD);
        $sim = app(BotSimulator::class);
        $state = $sim->start($graph, 'Maria', $clock);

        foreach ($replies as $reply) {
            $state = $sim->reply($graph, $state, $reply);
        }

        return [array_values(array_map(fn (array $l): string => $l['text'], array_filter($state->log, fn (array $l): bool => $l['kind'] === 'bot'))), $state->outcome];
    }

    public function test_padrao_resposta_invalida_repete_o_menu_com_o_aviso_do_beta(): void
    {
        [$texts, $outcome] = $this->simulatedBotTexts('aberto', '9');

        $this->assertContains('Resposta inválida.', $texts);
        $this->assertNull($outcome);
    }

    public function test_padrao_sem_nome_de_empresa_nao_deixa_variavel_crua(): void
    {
        [$texts] = $this->simulatedBotTexts('fechado');
        foreach ($texts as $text) {
            $this->assertStringNotContainsString('{{empresa}}', $text);
        }
        $this->assertStringContainsString('Bem-vindo a ', $texts[0]);
    }

    public function test_padrao_traz_a_mensagem_de_encaminhamento_do_beta(): void
    {
        $this->assertStringStartsWith('Vou encaminhar você para o setor:', WorkflowTemplates::graph('padrao')['settings']['mensagens']['encaminhamento_setor']);
    }
}
