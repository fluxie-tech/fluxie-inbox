<?php

namespace Tests\Feature\Timeline;

use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Support\TicketEventText;
use App\Support\TicketTimeline;
use DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_map;
use function range;

class TicketTimelineTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ticket = Ticket::factory()->for(Channel::factory()->create())->create();
        $this->ana = User::factory()->create(['name' => 'Ana Atendente']);
    }

    /** @param  array<string, mixed>|null  $payload */
    private function event(string $type, ?User $actor = null, ?array $payload = null): TicketEvent
    {
        return TicketEvent::create(['ticket_id' => $this->ticket->id, 'type' => $type, 'actor_user_id' => $actor?->id, 'payload' => $payload]);
    }

    /** @param  list<TicketEvent>  $events */
    private function timeline(array $events): TicketTimeline
    {
        return new TicketTimeline(new Collection($events));
    }

    public function test_transferencia_vira_frase_com_os_nomes_e_a_nota(): void
    {
        $from = Sector::factory()->create(['name' => 'Comercial']);
        $to = Sector::factory()->create(['name' => 'Financeiro']);
        $event = $this->event('transferred', $this->ana, ['from_sector' => $from->id, 'to_sector' => $to->id, 'note' => 'cliente pediu boleto']);

        $this->assertSame('Ana Atendente transferiu de Comercial para Financeiro · cliente pediu boleto', $this->timeline([$event])->sentence($event));
    }

    public function test_reacao_vira_frase_com_o_emoji_ou_com_a_remocao(): void
    {
        $added = $this->event('message_reacted', $this->ana, ['message_id' => 1, 'emoji' => '👍']);
        $removed = $this->event('message_reacted', $this->ana, ['message_id' => 1, 'emoji' => null]);

        $this->assertSame('Ana Atendente reagiu a uma mensagem com 👍', $this->timeline([$added])->sentence($added));
        $this->assertSame('Ana Atendente reagiu a uma mensagem (reação removida)', $this->timeline([$removed])->sentence($removed));
    }

    public function test_editar_e_apagar_para_todos_viram_frase_com_o_autor(): void
    {
        $edited = $this->event('message_edited', $this->ana, ['message_id' => 1]);
        $revoked = $this->event('message_revoked_by_agent', $this->ana, ['message_id' => 1]);

        $this->assertSame('Ana Atendente editou uma mensagem', $this->timeline([$edited])->sentence($edited));
        $this->assertSame('Ana Atendente apagou uma mensagem para todos', $this->timeline([$revoked])->sentence($revoked));
    }

    public function test_sem_setor_de_origem_vira_fila_geral(): void
    {
        $to = Sector::factory()->create(['name' => 'Financeiro']);
        $event = $this->event('transferred', $this->ana, ['to_sector' => $to->id]);

        $this->assertSame('de Fila geral para Financeiro', $this->timeline([$event])->detail($event));
    }

    public function test_transferido_com_pessoa_diz_os_setores_a_pessoa_e_a_nota(): void
    {
        $from = Sector::factory()->create(['name' => 'Vendas']);
        $to = Sector::factory()->create(['name' => 'Financeiro']);
        $ana = User::factory()->create(['name' => 'Ana']);
        $event = $this->event('transferred', $this->ana, ['from_sector' => $from->id, 'to_sector' => $to->id, 'to_user' => $ana->id, 'note' => 'ligar amanhã']);

        $this->assertSame('de Vendas para Financeiro · para Ana · ligar amanhã', $this->timeline([$event])->detail($event));
    }

    public function test_reatribuido_com_nota_mostra_a_nota(): void
    {
        $ana = User::factory()->create(['name' => 'Ana']);
        $event = $this->event('reassigned', $this->ana, ['from_user' => $this->ana->id, 'to_user' => $ana->id, 'note' => 'cliente VIP']);

        $this->assertSame('para Ana · cliente VIP', $this->timeline([$event])->detail($event));
    }

    public function test_reatribuicao_e_tomada_mostram_quem_recebeu(): void
    {
        $beto = User::factory()->create(['name' => 'Beto Souza']);
        $reassigned = $this->event('reassigned', $this->ana, ['from_user' => $this->ana->id, 'to_user' => $beto->id]);
        $taken = $this->event('taken_over', $beto, ['from_user' => $this->ana->id, 'to_user' => $beto->id]);
        $timeline = $this->timeline([$reassigned, $taken]);

        $this->assertSame('Ana Atendente reatribuiu para Beto Souza', $timeline->sentence($reassigned));
        $this->assertSame('Beto Souza assumiu a conversa de Ana Atendente', $timeline->sentence($taken));
    }

    public function test_setor_ou_usuario_apagado_vira_removido_sem_erro(): void
    {
        $transfer = $this->event('transferred', $this->ana, ['from_sector' => 999_999, 'to_sector' => 999_998]);
        $reassign = $this->event('reassigned', $this->ana, ['to_user' => 999_997]);
        $timeline = $this->timeline([$transfer, $reassign]);

        $this->assertSame('de setor removido para setor removido', $timeline->detail($transfer));
        $this->assertSame('para usuário removido', $timeline->detail($reassign));
    }

    public function test_reabertura_le_com_o_ator_e_sem_ele_como_rotulo(): void
    {
        $byAna = $this->event('reopened', $this->ana, ['previous' => ['closed_at' => '2026-10-30T13:00:00+00:00', 'assigned_user_id' => 1]]);
        $system = $this->event('reopened');
        $timeline = $this->timeline([$byAna, $system]);

        $this->assertSame('Ana Atendente reabriu o ticket', $timeline->sentence($byAna));
        $this->assertSame('Reaberto', $timeline->sentence($system));
    }

    public function test_eventos_do_sistema_leem_como_rotulo(): void
    {
        $opened = $this->event('opened');
        $inactive = $this->event('closed', null, ['reason' => 'inatividade']);
        $sla = $this->event('sla_breached', null, ['waiting_since' => '2026-10-30T13:00:00Z', 'due_at' => '2026-10-30T13:10:00Z']);
        $merged = $this->event('merged');
        $timeline = $this->timeline([$opened, $inactive, $sla, $merged]);

        $this->assertSame('Ticket aberto', $timeline->sentence($opened));
        $this->assertSame('em outro ticket do mesmo cliente', $timeline->detail($merged));
        $this->assertSame('Encerrado por inatividade', $timeline->sentence($inactive));
        $this->assertSame('SLA estourado (esperando desde 30/10 10:00, limite 30/10 10:10)', $timeline->sentence($sla));
    }

    public function test_aviso_e_despedida_do_encerramento_automatico_aparecem_na_linha_do_tempo(): void
    {
        $warned = $this->event('auto_close_warned');
        $farewell = $this->event('closed', null, ['reason' => 'inatividade', 'farewell' => true]);
        $timeline = $this->timeline([$warned, $farewell]);

        $this->assertSame('Automação avisou o cliente do encerramento por inatividade', $timeline->sentence($warned));
        $this->assertSame('Encerrado por inatividade · despedida enviada', $timeline->sentence($farewell));
        $this->assertSame([$warned->id, $farewell->id], TicketTimeline::changes(new Collection([$warned, $farewell]))->pluck('id')->all());
    }

    public function test_encerramento_por_atendente_mostra_motivo_e_resumo(): void
    {
        $event = $this->event('closed', $this->ana, ['reason' => 'manual', 'close_reason_id' => CloseReason::query()->where('name', 'Resolvido')->value('id'), 'summary' => 'Orcamento aprovado']);

        $this->assertSame('Ana Atendente encerrou: Resolvido · Orcamento aprovado', $this->timeline([$event])->sentence($event));
    }

    public function test_renomear_o_motivo_muda_o_texto_do_evento_antigo(): void
    {
        $motivo = CloseReason::query()->where('name', 'Resolvido')->firstOrFail();
        $event = $this->event('closed', $this->ana, ['reason' => 'manual', 'close_reason_id' => $motivo->id]);
        $motivo->update(['name' => 'Concluído']);

        $this->assertSame('Concluído', $this->timeline([$event])->detail($event));
    }

    public function test_motivo_apagado_aparece_como_motivo_removido(): void
    {
        $event = $this->event('closed', $this->ana, ['reason' => 'manual', 'close_reason_id' => 999999]);

        $this->assertSame('motivo removido', $this->timeline([$event])->detail($event));
    }

    public function test_mensagens_nao_mostram_json_e_a_recebida_tem_rotulo(): void
    {
        $in = $this->event('message_in', null, ['message_id' => 55]);
        $out = $this->event('message_out', $this->ana, ['message_id' => 56]);
        $timeline = $this->timeline([$in, $out]);

        $this->assertSame('', $timeline->detail($in));
        $this->assertSame('', $timeline->detail($out));
        $this->assertSame('Mensagem recebida', TicketEventText::label('message_in'));
    }

    public function test_todo_tipo_gravado_pelo_app_tem_rotulo(): void
    {
        foreach (['opened', 'claimed', 'closed', 'transferred', 'reassigned', 'taken_over', 'merged', 'message_out', 'message_in', 'after_hours_reply', 'media_purged', 'sla_breached', 'bot_started', 'bot_abandoned', 'bot_ended_by_team', 'bot_handoff'] as $type) {
            $this->assertArrayHasKey($type, TicketEventText::TYPES);
        }
    }

    public function test_tipo_desconhecido_nao_despeja_o_json(): void
    {
        $event = $this->event('tipo-novo', null, ['n' => 1]);

        $this->assertSame('', $this->timeline([$event])->detail($event));
        $this->assertSame('', TicketEventText::detail($event));
        $this->assertSame('tipo-novo', $this->timeline([$event])->sentence($event));
    }

    public function test_ator_apagado_com_a_relacao_carregada_le_como_rotulo(): void
    {
        $event = $this->event('opened', $this->ana);
        $event->setRelation('actor', null);

        $this->assertSame('Ticket aberto', $this->timeline([$event])->sentence($event));
    }

    public function test_ator_com_a_relacao_carregada_usa_o_nome_dela(): void
    {
        $event = $this->event('claimed', $this->ana);
        $event->load('actor');

        $this->assertSame('Ana Atendente assumiu', $this->timeline([$event])->sentence($event));
    }

    public function test_detalhe_sem_ator_entre_parenteses_e_so_o_do_encerramento_vai_sem(): void
    {
        $tag = $this->event('tag_added', null, ['tag' => 'por exemplo']);
        $closed = $this->event('closed', null, ['summary' => 'resolvido']);
        $auto = $this->event('closed', null, ['reason' => 'inatividade']);

        $this->assertSame('Etiqueta adicionada (por exemplo)', $this->timeline([$tag])->sentence($tag));
        $this->assertSame('Encerrado (resolvido)', $this->timeline([$closed])->sentence($closed));
        $this->assertSame('Encerrado por inatividade', $this->timeline([$auto])->sentence($auto));
    }

    public function test_tipo_desconhecido_com_ator_vira_verbo_em_minusculas_com_acento(): void
    {
        $event = $this->event('ÁREA-nova', $this->ana);

        $this->assertSame('Ana Atendente área-nova', $this->timeline([$event])->sentence($event));
    }

    public function test_etiqueta_sem_nome_no_payload_fica_sem_detalhe_e_reatribuicao_sem_pessoa_diz_ninguem(): void
    {
        $semNome = $this->event('tag_removed', $this->ana, ['tag' => 5]);
        $semPessoa = $this->event('reassigned', $this->ana);

        $this->assertSame('', $this->timeline([$semNome])->detail($semNome));
        $this->assertSame('Ana Atendente removeu a etiqueta', $this->timeline([$semNome])->sentence($semNome));
        $this->assertSame('para ninguém', $this->timeline([$semPessoa])->detail($semPessoa));
    }

    public function test_changes_descarta_tipo_sem_rotulo(): void
    {
        $events = new Collection([$this->event('opened'), $this->event('tipo-novo', null, ['n' => 1]), $this->event('bot_started', null, ['workflow_version_id' => 2])]);

        $this->assertSame(['opened', 'bot_started'], TicketTimeline::changes($events)->pluck('type')->all());
    }

    public function test_bot_iniciou_e_equipe_assumiu_pelo_celular_viram_frase_sem_json(): void
    {
        $started = $this->event('bot_started', null, ['workflow_version_id' => 2]);
        $abandoned = $this->event('bot_abandoned');
        $timeline = $this->timeline([$started, $abandoned]);

        $this->assertSame('Automação iniciou o atendimento', $timeline->sentence($started));
        $this->assertSame('Equipe respondeu pelo celular; a triagem da Automação acabou', $timeline->sentence($abandoned));
    }

    /** @return array<string, array{array<string, mixed>, string}> o texto @-setor vira o id do setor Comercial criado no teste */
    public static function encaminhamentosDoBot(): array
    {
        return [
            'fluxo' => [['reason' => 'fluxo', 'sector_id' => '@setor'], 'Automação encaminhou para Comercial'],
            'cliente pediu atendente' => [['reason' => 'sair', 'sector_id' => '@setor'], 'Automação encaminhou para Comercial (cliente pediu atendente)'],
            'respostas inválidas' => [['reason' => 'erros', 'sector_id' => '@setor'], 'Automação encaminhou para Comercial (respostas inválidas)'],
            'sem resposta do cliente' => [['reason' => 'timeout', 'sector_id' => '@setor'], 'Automação encaminhou para Comercial (sem resposta do cliente)'],
            'sem automação ativa' => [['reason' => 'sem_workflow'], 'Automação encaminhou para Fila geral (sem automação ativa)'],
            'motivo desconhecido' => [['reason' => 'motivo-novo', 'sector_id' => '@setor'], 'Automação encaminhou para Comercial'],
            'setor apagado' => [['reason' => 'fluxo', 'sector_id' => 999_999], 'Automação encaminhou para setor removido'],
            'sem payload' => [[], 'Automação encaminhou para Fila geral'],
            'motivo e setor que não são texto' => [['reason' => ['x'], 'sector_id' => 'abc'], 'Automação encaminhou para Fila geral'],
        ];
    }

    /** @param  array<string, mixed>  $payload */
    #[DataProvider('encaminhamentosDoBot')]
    public function test_bot_encaminhou_diz_o_setor_e_o_motivo(array $payload, string $sentence): void
    {
        $sector = Sector::factory()->create(['name' => 'Comercial']);
        $payload = array_map(fn ($value) => $value === '@setor' ? $sector->id : $value, $payload);
        $event = $this->event('bot_handoff', null, $payload === [] ? null : $payload);

        $this->assertSame($sentence, $this->timeline([$event])->sentence($event));
    }

    public function test_changes_descarta_so_os_eventos_de_conversa(): void
    {
        $events = new Collection([
            $this->event('opened'), $this->event('message_in'), $this->event('message_out'), $this->event('after_hours_reply'),
            $this->event('media_purged'), $this->event('claimed', $this->ana),
        ]);

        $this->assertSame(['opened', 'claimed'], TicketTimeline::changes($events)->pluck('type')->all());
    }

    public function test_os_nomes_vem_de_uma_consulta_por_tipo(): void
    {
        $sector = Sector::factory()->create();
        $events = [];
        foreach (range(1, 5) as $unused) {
            $events[] = $this->event('transferred', $this->ana, ['to_sector' => $sector->id, 'to_user' => $this->ana->id]);
        }

        $events = TicketEvent::query()->with('actor')->get()->all();

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $timeline = $this->timeline($events);
        foreach ($events as $event) {
            $timeline->sentence($event);
        }

        // Sem evento de encerramento na lista, a consulta dos motivos nem sai.
        $this->assertSame(2, $queries, 'um select de setores e um de usuários, não um por evento');
    }

    public function test_nota_restaurada_tem_rotulo_e_frase(): void
    {
        $event = $this->event('note_restored', $this->ana);

        $this->assertSame('Nota privada restaurada', TicketEventText::label('note_restored'));
        $this->assertSame('Ana Atendente restaurou uma nota privada', $this->timeline([$event])->sentence($event));
    }
}
