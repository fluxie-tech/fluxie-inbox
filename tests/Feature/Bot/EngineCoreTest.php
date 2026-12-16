<?php

namespace Tests\Feature\Bot;

use App\Enums\ClosedReason;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Jobs\SendTicketMessageJob;
use App\Models\BotSession;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\WorkflowVersion;
use App\Services\Bot\BotEngine;
use App\Services\Bot\LiveSessions;
use App\Settings\CompanySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EngineCoreTest extends TestCase
{
    use RefreshDatabase;

    private Sector $vendas;

    private Sector $suporte;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->vendas = Sector::factory()->create(['name' => 'Vendas', 'menu_order' => 1]);
        $this->suporte = Sector::factory()->create(['name' => 'Suporte', 'menu_order' => 2]);
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create(['name' => 'Maria'])->id,
            'status' => TicketStatus::PENDENTE,
        ]);
    }

    /**
     * @param  list<array{string, string, array<string, mixed>}>  $nodes
     * @param  list<array{string, string, string}>  $edges
     */
    private function version(array $nodes, array $edges): WorkflowVersion
    {
        return WorkflowVersion::factory()->create(['graph' => [
            'nodes' => array_map(fn (array $n): array => ['id' => $n[0], 'type' => $n[1], 'x' => 0, 'y' => 0, 'data' => $n[2]], $nodes),
            'edges' => array_map(fn (array $e): array => ['from' => $e[0], 'port' => $e[1], 'to' => $e[2]], $edges),
        ]]);
    }

    private function simple(): WorkflowVersion
    {
        return $this->version(
            [
                ['i', 'inicio', []],
                ['g', 'mensagem', ['texto' => 'Olá {{nome}}!']],
                ['m', 'menu_setores', ['texto' => 'Escolha']],
                ['f', 'mensagem', ['texto' => 'Anotado. Protocolo {{protocolo}}, setor {{setor}}.']],
                ['t', 'transferir', []],
            ],
            [['i', 'out', 'g'], ['g', 'out', 'm'], ['m', 'setor', 'f'], ['f', 'out', 't']],
        );
    }

    /** @return list<string> */
    private function botTexts(): array
    {
        return Message::query()->where('ticket_id', $this->ticket->id)->where('origin', MessageOrigin::BOT->value)->orderBy('id')->pluck('body')->all();
    }

    private function say(BotSession $session, string $text, string $type = 'text'): void
    {
        $message = Message::factory()->create(['ticket_id' => $this->ticket->id, 'type' => $type, 'body' => $text]);
        app(BotEngine::class)->receive($session->fresh() ?? $session, $message);
    }

    private function event(string $type): ?TicketEvent
    {
        return TicketEvent::query()->where('ticket_id', $this->ticket->id)->where('type', $type)->latest('id')->first();
    }

    /** O job leu o ticket pendente; a fusão de contatos o encerrou como mesclado antes do `start`: o bot não nasce. */
    public function test_bot_nao_comeca_em_ticket_encerrado_pela_fusao(): void
    {
        Ticket::query()->whereKey($this->ticket->id)->update(['status' => TicketStatus::ENCERRADO->value, 'closed_reason' => ClosedReason::MESCLADO->value]);

        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->simple());

        $this->assertNull($session);
        $this->assertSame(0, BotSession::query()->count());
        $this->assertNull($this->event('bot_started'));
        $this->assertSame([], $this->botTexts());
        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    public function test_fluxo_simples_saudacao_menu_de_setores_e_encaminhamento(): void
    {
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->simple());

        $this->assertSame(['Olá Maria!', "Escolha\n\n1 - Vendas\n2 - Suporte\n\nPara falar com um atendente digite #sair"], $this->botTexts());
        $this->assertSame('menu', $session->fresh()?->waiting);
        $this->assertNotNull($session->fresh()?->expires_at);
        Queue::assertPushed(SendTicketMessageJob::class, 2);

        $this->say($session, '2');

        $this->assertSame(
            'Anotado. Protocolo '.$this->ticket->protocol.', setor Suporte.',
            $this->botTexts()[2],
        );
        $fresh = $this->ticket->fresh();
        $this->assertSame(TicketStatus::AGUARDANDO, $fresh?->status);
        $this->assertSame($this->suporte->id, $fresh?->sector_id);
        $this->assertSame(BotSession::TRANSFERRED, $session->fresh()?->state);
        $this->assertSame('fluxo', $this->event('bot_handoff')?->payload['reason'] ?? null);
        $this->assertNotNull($this->event('bot_started'));
    }

    public function test_opcao_invalida_repete_duas_vezes_e_na_terceira_vai_a_fila_padrao(): void
    {
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->simple());

        $this->say($session, '9');
        $this->say($session, 'oi');
        $this->assertSame(TicketStatus::PENDENTE, $this->ticket->fresh()?->status);
        $this->assertStringContainsString('Opção inválida', $this->botTexts()[2]);
        $this->assertStringContainsString('1 - Vendas', $this->botTexts()[3]);

        $this->say($session, 'x');

        $fresh = $this->ticket->fresh();
        $this->assertSame(TicketStatus::AGUARDANDO, $fresh?->status);
        $this->assertSame($this->vendas->id, $fresh?->sector_id);
        $this->assertSame('erros', $this->event('bot_handoff')?->payload['reason'] ?? null);
        $texts = $this->botTexts();
        $this->assertStringContainsString($this->ticket->protocol, (string) end($texts));
    }

    public function test_audio_no_menu_conta_como_opcao_invalida(): void
    {
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->simple());

        $this->say($session, '', 'media');

        $this->assertSame(TicketStatus::PENDENTE, $this->ticket->fresh()?->status);
        $this->assertSame(1, $session->fresh()?->attempts);
        $this->assertStringContainsString('Opção inválida', $this->botTexts()[2]);
    }

    public function test_sair_em_qualquer_caixa_vai_a_fila_padrao(): void
    {
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->simple());

        $this->say($session, '  #SAIR ');

        $fresh = $this->ticket->fresh();
        $this->assertSame(TicketStatus::AGUARDANDO, $fresh?->status);
        $this->assertSame($this->vendas->id, $fresh?->sector_id);
        $this->assertSame('sair', $this->event('bot_handoff')?->payload['reason'] ?? null);
        $this->assertSame(BotSession::TRANSFERRED, $session->fresh()?->state);
    }

    /** O `simple()` com `settings.mensagens` (e, se pedido, o bloco do menu com outros dados). */
    private function withMessages(array $messages, array $menuData = ['texto' => 'Escolha']): WorkflowVersion
    {
        $graph = $this->version(
            [['i', 'inicio', []], ['m', 'menu_setores', $menuData], ['t', 'transferir', []]],
            [['i', 'out', 'm'], ['m', 'setor', 't']],
        )->graph;
        $graph['settings'] = ['mensagens' => $messages];

        return WorkflowVersion::factory()->create(['graph' => $graph]);
    }

    public function test_aviso_de_encaminhamento_do_workflow_vence_o_padrao(): void
    {
        CompanySettings::save(['name' => 'Fluxie Distribuidora']);
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->withMessages(['encaminhamento_setor' => 'Oi {{nome}}, {{empresa}} vai te atender em {{setor}} (protocolo {{protocolo}}) {{xyz}}']));

        $this->say($session, '#sair');

        $texts = $this->botTexts();
        $this->assertSame('Oi Maria, Fluxie Distribuidora vai te atender em Vendas (protocolo '.$this->ticket->protocol.') {{xyz}}', end($texts));
    }

    public function test_aviso_de_encaminhamento_geral_do_workflow(): void
    {
        Sector::query()->update(['status' => 'desativado']);

        app(BotEngine::class)->startIfPending($this->ticket, $this->withMessages(['encaminhamento_geral' => 'Já já chamo alguém, {{nome}}. Protocolo {{protocolo}}.']));

        $texts = $this->botTexts();
        $this->assertSame('Já já chamo alguém, Maria. Protocolo '.$this->ticket->protocol.'.', end($texts));
    }

    public function test_opcao_invalida_do_workflow_vence_o_padrao(): void
    {
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->withMessages(['opcao_invalida' => 'Do workflow, {{nome}}.']));

        $this->say($session, '9');

        $this->assertSame('Do workflow, Maria.', $this->botTexts()[1]);
    }

    public function test_aviso_de_opcao_invalida_do_bloco_vence_o_do_workflow(): void
    {
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->withMessages(['opcao_invalida' => 'Do workflow'], ['texto' => 'Escolha', 'invalido' => 'Do bloco']));

        $this->say($session, '9');

        $this->assertSame('Do bloco', $this->botTexts()[1]);
    }

    public function test_resposta_invalida_da_pergunta_do_workflow(): void
    {
        $graph = $this->version(
            [['i', 'inicio', []], ['p', 'pergunta', ['texto' => 'Quantos?', 'variavel' => 'qtd', 'validacao' => 'numero']], ['t', 'transferir', []]],
            [['i', 'out', 'p'], ['p', 'out', 't']],
        )->graph;
        $graph['settings'] = ['mensagens' => ['resposta_invalida' => 'Só números, por favor.']];
        $session = app(BotEngine::class)->startIfPending($this->ticket, WorkflowVersion::factory()->create(['graph' => $graph]));

        $this->say($session, 'abc');

        $this->assertSame('Só números, por favor.', $this->botTexts()[1]);
    }

    public function test_rodape_do_workflow_e_rodape_vazio_some(): void
    {
        app(BotEngine::class)->startIfPending($this->ticket, $this->withMessages(['rodape_sair' => 'Digite #sair para falar com gente']));
        $this->assertSame("Escolha\n\n1 - Vendas\n2 - Suporte\n\nDigite #sair para falar com gente", $this->botTexts()[0]);

        Message::query()->where('ticket_id', $this->ticket->id)->delete();
        BotSession::query()->where('ticket_id', $this->ticket->id)->delete();
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->withMessages(['rodape_sair' => '']));
        $this->assertSame("Escolha\n\n1 - Vendas\n2 - Suporte", $this->botTexts()[0]);

        $this->say($session, '#sair');
        $this->assertSame($this->vendas->id, $this->ticket->fresh()?->sector_id);
    }

    public function test_empresa_e_variavel_das_mensagens_do_bot(): void
    {
        CompanySettings::save(['name' => 'Fluxie Distribuidora']);
        $version = $this->version(
            [['i', 'inicio', []], ['g', 'mensagem', ['texto' => 'Bem-vindo a {{empresa}}']], ['t', 'encerrar', []]],
            [['i', 'out', 'g'], ['g', 'out', 't']],
        );

        app(BotEngine::class)->startIfPending($this->ticket, $version);

        $this->assertSame(['Bem-vindo a Fluxie Distribuidora'], $this->botTexts());
    }

    public function test_numero_com_assinatura_do_cliente_escolhe_o_setor(): void
    {
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->simple());

        $this->say($session, "*#Jessé:*\n2");

        $fresh = $this->ticket->fresh();
        $this->assertSame(TicketStatus::AGUARDANDO, $fresh?->status);
        $this->assertSame($this->suporte->id, $fresh?->sector_id);
        $this->assertSame('fluxo', $this->event('bot_handoff')?->payload['reason'] ?? null);
    }

    public function test_valores_diferentes_na_mesma_mensagem_contam_como_opcao_invalida(): void
    {
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->simple());

        $this->say($session, "1\n2");

        $this->assertSame(TicketStatus::PENDENTE, $this->ticket->fresh()?->status);
        $this->assertSame(1, $session->fresh()?->attempts);
        $this->assertStringContainsString('Opção inválida', $this->botTexts()[2]);
    }

    public function test_assinatura_sem_numero_conta_como_opcao_invalida(): void
    {
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->simple());

        $this->say($session, "*#Jessé:*\nopa");

        $this->assertSame(TicketStatus::PENDENTE, $this->ticket->fresh()?->status);
        $this->assertSame(1, $session->fresh()?->attempts);
        $this->assertStringContainsString('Opção inválida', $this->botTexts()[2]);
    }

    public function test_sair_numa_linha_com_assinatura_vai_a_fila_padrao(): void
    {
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->simple());

        $this->say($session, "*#Jessé:*\n#sair");

        $fresh = $this->ticket->fresh();
        $this->assertSame(TicketStatus::AGUARDANDO, $fresh?->status);
        $this->assertSame($this->vendas->id, $fresh?->sector_id);
        $this->assertSame('sair', $this->event('bot_handoff')?->payload['reason'] ?? null);
    }

    public function test_sair_vence_o_numero_na_mesma_mensagem(): void
    {
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->simple());

        $this->say($session, "2\n#sair");

        $this->assertSame($this->vendas->id, $this->ticket->fresh()?->sector_id);
        $this->assertSame('sair', $this->event('bot_handoff')?->payload['reason'] ?? null);
    }

    public function test_sem_setor_no_menu_vai_para_aguardando_sem_setor(): void
    {
        Sector::query()->update(['status' => 'desativado']);

        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->simple());

        $fresh = $this->ticket->fresh();
        $this->assertSame(TicketStatus::AGUARDANDO, $fresh?->status);
        $this->assertNull($fresh?->sector_id);
        $this->assertSame('erros', $this->event('bot_handoff')?->payload['reason'] ?? null);
        $this->assertSame(BotSession::TRANSFERRED, $session->fresh()?->state);
    }

    public function test_setor_desativado_depois_de_publicar_cai_na_fila_padrao(): void
    {
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->simple());
        $this->suporte->update(['status' => 'desativado']);

        $this->say($session, '2');

        $this->assertSame($this->vendas->id, $this->ticket->fresh()?->sector_id);
    }

    public function test_setor_apagado_depois_de_publicar_cai_na_fila_padrao_sem_erro(): void
    {
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->simple());
        $this->suporte->delete();

        $this->say($session, '2');

        $this->assertSame($this->vendas->id, $this->ticket->fresh()?->sector_id);
        $this->assertSame('fluxo', $this->event('bot_handoff')?->payload['reason'] ?? null);
        $this->assertSame(BotSession::TRANSFERRED, $session->fresh()?->state);
    }

    public function test_teto_de_passos_encerra_laco_e_encaminha(): void
    {
        $version = $this->version(
            [['i', 'inicio', []], ['a', 'mensagem', ['texto' => 'de novo']]],
            [['i', 'out', 'a'], ['a', 'out', 'a']],
        );

        app(BotEngine::class)->startIfPending($this->ticket, $version);

        $this->assertLessThanOrEqual(50, count($this->botTexts()) - 1);
        $this->assertCount(49, array_slice($this->botTexts(), 0, -1), 'o Início e 49 mensagens esgotam os 50 passos; a última fala é o encaminhamento');
        $this->assertSame(TicketStatus::AGUARDANDO, $this->ticket->fresh()?->status);
        $this->assertSame('erros', $this->event('bot_handoff')?->payload['reason'] ?? null);
    }

    public function test_resposta_a_sessao_que_ja_saiu_do_bot_e_ignorada(): void
    {
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->simple());
        $session?->update(['state' => BotSession::TRANSFERRED]);

        $this->say($session, '2');

        $this->assertCount(2, $this->botTexts());
        $this->assertSame(TicketStatus::PENDENTE, $this->ticket->fresh()?->status);
    }

    public function test_resposta_com_a_sessao_num_bloco_que_nao_espera_e_ignorada(): void
    {
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->simple());
        $session?->update(['node_id' => 'g']);

        $this->say($session, '2');

        $this->assertCount(2, $this->botTexts());
        $this->assertSame(BotSession::ACTIVE, $session?->fresh()?->state);
        $this->assertSame(TicketStatus::PENDENTE, $this->ticket->fresh()?->status);
    }

    public function test_bloco_sem_ligacao_de_saida_encaminha_por_erros(): void
    {
        $version = $this->version(
            [['i', 'inicio', []], ['a', 'mensagem', ['texto' => 'Sem saída']]],
            [['i', 'out', 'a']],
        );

        app(BotEngine::class)->startIfPending($this->ticket, $version);

        $this->assertSame(['Sem saída'], array_slice($this->botTexts(), 0, 1));
        $this->assertSame(TicketStatus::AGUARDANDO, $this->ticket->fresh()?->status);
        $this->assertSame('erros', $this->event('bot_handoff')?->payload['reason'] ?? null);
    }

    public function test_resposta_com_a_sessao_num_bloco_que_sumiu_do_fluxo_e_ignorada(): void
    {
        $session = app(BotEngine::class)->startIfPending($this->ticket, $this->simple());
        $session?->update(['node_id' => 'sumiu']);

        $this->say($session, '2');

        $this->assertCount(2, $this->botTexts());
        $this->assertSame(BotSession::ACTIVE, $session?->fresh()?->state);
        $this->assertSame(TicketStatus::PENDENTE, $this->ticket->fresh()?->status);
    }

    public function test_ligacao_para_bloco_que_nao_existe_encaminha_por_erros(): void
    {
        $version = $this->version(
            [['i', 'inicio', []], ['a', 'mensagem', ['texto' => 'Indo']]],
            [['i', 'out', 'a'], ['a', 'out', 'sumiu']],
        );

        app(BotEngine::class)->startIfPending($this->ticket, $version);

        $this->assertSame(TicketStatus::AGUARDANDO, $this->ticket->fresh()?->status);
        $this->assertSame('erros', $this->event('bot_handoff')?->payload['reason'] ?? null);
    }

    public function test_resposta_valida_sem_ligacao_de_saida_encaminha_por_erros_com_tentativas_zeradas(): void
    {
        $version = $this->version(
            [['i', 'inicio', []], ['m', 'menu_setores', ['texto' => 'Escolha']]],
            [['i', 'out', 'm']],
        );
        $session = app(BotEngine::class)->startIfPending($this->ticket, $version);

        $this->say($session, '9');
        $this->assertSame(1, $session->fresh()?->attempts);
        $this->say($session, '1');

        $this->assertSame('erros', $this->event('bot_handoff')?->payload['reason'] ?? null);
        $this->assertSame(0, $session->fresh()?->attempts);
    }

    public function test_sessao_que_espera_vence_no_prazo_do_bloco(): void
    {
        $this->travelTo(now()->startOfSecond());
        $version = $this->version([['i', 'inicio', []], ['m', 'menu_setores', ['texto' => 'Escolha', 'timeout_min' => 3]]], [['i', 'out', 'm']]);

        $session = app(BotEngine::class)->startIfPending($this->ticket, $version);

        $this->assertTrue(now()->addMinutes(3)->equalTo($session?->fresh()?->expires_at));
    }

    public function test_sessao_nasce_no_inicio_com_o_evento_da_versao(): void
    {
        $version = $this->simple();

        $session = app(LiveSessions::class)->start(app(BotEngine::class), $this->ticket, $version)?->session;

        $this->assertSame('i', $session?->fresh()?->node_id);
        $this->assertSame(['workflow_version_id' => $version->id], $this->event('bot_started')?->payload);
    }

    public function test_ticket_que_sumiu_antes_do_inicio_nao_abre_sessao(): void
    {
        $version = $this->simple();
        Ticket::query()->whereKey($this->ticket->id)->delete();

        $run = app(LiveSessions::class)->start(app(BotEngine::class), $this->ticket, $version);

        $this->assertNull($run);
        $this->assertSame(0, BotSession::query()->count());
    }

    public function test_encerrar_fecha_o_ticket_como_bot(): void
    {
        $version = $this->version(
            [['i', 'inicio', []], ['a', 'mensagem', ['texto' => 'Até logo']], ['e', 'encerrar', []]],
            [['i', 'out', 'a'], ['a', 'out', 'e']],
        );

        $session = app(BotEngine::class)->startIfPending($this->ticket, $version);

        $fresh = $this->ticket->fresh();
        $this->assertSame(TicketStatus::ENCERRADO, $fresh?->status);
        $this->assertSame(ClosedReason::BOT, $fresh?->closed_reason);
        $this->assertSame(BotSession::CLOSED, $session->fresh()?->state);
    }
}
