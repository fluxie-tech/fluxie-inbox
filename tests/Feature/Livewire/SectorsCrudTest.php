<?php

namespace Tests\Feature\Livewire;

use App\Enums\SectorStatus;
use App\Enums\TicketStatus;
use App\Events\QuickRepliesChanged;
use App\Livewire\Settings\Sectors;
use App\Models\Channel;
use App\Models\QuickReply;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_column;
use function array_map;
use function array_search;
use function str_contains;
use function str_repeat;
use function strtolower;

class SectorsCrudTest extends TestCase
{
    use RefreshDatabase;

    private function page(): Testable
    {
        return Livewire::actingAs(User::factory()->admin()->create())->test(Sectors::class);
    }

    /** @return array<string, mixed> */
    private function graphTransferringTo(int $sectorId): array
    {
        return [
            'nodes' => [
                ['id' => 'ini', 'type' => 'inicio', 'x' => 0, 'y' => 0, 'data' => []],
                ['id' => 'tr', 'type' => 'transferir', 'x' => 0, 'y' => 0, 'data' => ['setor_id' => $sectorId]],
            ],
            'edges' => [['from' => 'ini', 'port' => 'out', 'to' => 'tr']],
        ];
    }

    public function test_admin_cria_setor_no_fim_da_ordem_e_ativo(): void
    {
        Sector::factory()->create(['menu_order' => 1]);
        Sector::factory()->create(['menu_order' => 2]);

        $this->page()->call('create', '  Logística ')->assertHasNoErrors();

        $new = Sector::query()->where('name', 'Logística')->firstOrFail();
        $this->assertSame(3, $new->menu_order);
        $this->assertSame(SectorStatus::ATIVO, $new->status);
    }

    public function test_nome_vazio_longo_ou_repetido_e_recusado_na_criacao(): void
    {
        Sector::factory()->create(['name' => 'Vendas']);

        $this->page()->call('create', '   ')->assertHasErrors('newName');
        $this->page()->call('create', str_repeat('a', 61))->assertHasErrors('newName');
        $this->page()->call('create', 'Vendas')->assertHasErrors('newName');

        $this->assertSame(1, Sector::query()->count());
    }

    /** @return array<string, array{string, list<string>}> ação e o que vai depois do id */
    public static function acoesNoutroSetor(): array
    {
        return ['renomear' => ['rename', ['Compras']], 'apagar' => ['remove', []], 'mudar o estado' => ['setStatus', ['desativado']]];
    }

    /** @param  list<string>  $args */
    #[DataProvider('acoesNoutroSetor')]
    public function test_o_erro_do_nome_novo_some_na_acao_seguinte(string $action, array $args): void
    {
        Sector::factory()->create(['name' => 'Vendas']);
        $other = Sector::factory()->create(['name' => 'Logística']);

        $page = $this->page()->set('newName', 'Vendas')->call('create', 'Vendas')->assertHasErrors('newName');

        $page->call($action, $other->id, ...$args)->assertHasNoErrors();
    }

    public function test_renomear_mantem_vinculos_e_tickets(): void
    {
        $sector = Sector::factory()->create(['name' => 'Antigo']);
        $user = User::factory()->create();
        $user->sectors()->attach($sector->id);
        $ticket = Ticket::factory()->create(['sector_id' => $sector->id]);

        $this->page()->call('rename', $sector->id, 'Novo nome')->assertHasNoErrors();

        $this->assertSame('Novo nome', $sector->fresh()?->name);
        $this->assertSame($sector->id, $ticket->fresh()?->sector_id);
        $this->assertSame(1, $user->sectors()->count());
    }

    public function test_renomear_com_nome_de_outro_setor_ou_vazio_e_recusado_mas_o_proprio_nome_passa(): void
    {
        $a = Sector::factory()->create(['name' => 'Alfa']);
        Sector::factory()->create(['name' => 'Beta']);

        $this->page()->call('rename', $a->id, 'Beta')->assertReturned(fn ($v) => $v === false)->assertHasErrors('rename.'.$a->id);
        $this->page()->call('rename', $a->id, '')->assertHasErrors('rename.'.$a->id);
        $this->page()->call('rename', $a->id, 'Alfa')->assertReturned(fn ($v) => $v === true)->assertHasNoErrors();

        $this->assertSame('Alfa', $a->fresh()?->name);
    }

    public function test_apagar_sem_uso_funciona_e_solta_os_usuarios(): void
    {
        $sector = Sector::factory()->create();
        $user = User::factory()->create();
        $user->sectors()->attach($sector->id);

        $this->page()->call('remove', $sector->id)->assertHasNoErrors();

        $this->assertSoftDeleted($sector);
        $this->assertSame(0, DB::table('sector_user')->where('sector_id', $sector->id)->count());
    }

    public function test_a_recusa_lista_todos_os_motivos_na_ordem_e_com_o_texto_da_tela(): void
    {
        $sector = Sector::factory()->create();
        Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'sector_id' => $sector->id, 'status' => TicketStatus::AGUARDANDO]);
        Workflow::factory()->create(['name' => 'Fluxo A', 'draft' => $this->graphTransferringTo($sector->id)]);
        Workflow::factory()->create(['name' => 'Fluxo B', 'draft' => $this->graphTransferringTo($sector->id)]);
        QuickReply::query()->create(['shortcut' => 'oi', 'body' => 'Olá', 'sector_id' => $sector->id]);

        $page = $this->page()->call('remove', $sector->id);

        $this->assertSame(
            'Não dá para apagar: há 1 ticket aberto neste setor (transfira ou encerre antes); ele é destino de transferência nos fluxos da Automação: Fluxo A, Fluxo B; há respostas rápidas deste setor (mude ou apague em Respostas rápidas).',
            $page->errors()->first('remove.'.$sector->id),
        );
    }

    public function test_bloco_que_nao_e_transferir_com_o_id_do_setor_nao_impede(): void
    {
        $sector = Sector::factory()->create();
        $graph = $this->graphTransferringTo(0);
        $graph['nodes'][1] = ['id' => 'tr', 'type' => 'mensagem', 'x' => 0, 'y' => 0, 'data' => ['setor_id' => $sector->id, 'texto' => 'oi']];
        Workflow::factory()->create(['draft' => $graph]);

        $this->page()->call('remove', $sector->id)->assertHasNoErrors();

        $this->assertSoftDeleted($sector);
    }

    public function test_apagar_setor_avisa_as_respostas_rapidas(): void
    {
        Event::fake([QuickRepliesChanged::class]);
        $sector = Sector::factory()->create();

        $this->page()->call('remove', $sector->id)->assertHasNoErrors();

        Event::assertDispatchedTimes(QuickRepliesChanged::class, 1);
    }

    public function test_apagar_com_ticket_aberto_e_recusado_mas_encerrado_nao_impede(): void
    {
        $sector = Sector::factory()->create();
        Ticket::factory()->create(['sector_id' => $sector->id, 'status' => TicketStatus::AGUARDANDO]);

        $this->page()->call('remove', $sector->id)->assertHasErrors('remove.'.$sector->id);
        $this->assertNotSoftDeleted($sector);

        Ticket::query()->update(['status' => TicketStatus::ENCERRADO->value, 'closed_at' => now()]);

        $this->page()->call('remove', $sector->id)->assertHasNoErrors();
        $this->assertSoftDeleted($sector);
    }

    /** @return array<string, array{int, string}> */
    public static function ticketsAbertos(): array
    {
        return ['um' => [1, 'há 1 ticket aberto neste setor'], 'tres' => [3, 'há 3 tickets abertos neste setor']];
    }

    #[DataProvider('ticketsAbertos')]
    public function test_o_aviso_de_exclusao_bloqueada_diz_quantos_tickets_estao_abertos(int $abertos, string $texto): void
    {
        $sector = Sector::factory()->create();
        $channel = Channel::factory()->create();
        Ticket::factory()->count($abertos)->create(['channel_id' => $channel->id, 'sector_id' => $sector->id, 'status' => TicketStatus::AGUARDANDO]);
        Ticket::factory()->create(['channel_id' => $channel->id, 'sector_id' => $sector->id, 'status' => TicketStatus::ENCERRADO, 'closed_at' => now()]);

        $this->page()->call('remove', $sector->id)->assertHasErrors('remove.'.$sector->id)->assertSee($texto);
    }

    public function test_apagar_com_no_transferir_no_rascunho_e_recusado(): void
    {
        $sector = Sector::factory()->create();
        Workflow::factory()->create(['name' => 'Fluxo A', 'draft' => $this->graphTransferringTo($sector->id)]);

        $this->page()->call('remove', $sector->id)->assertHasErrors('remove.'.$sector->id);

        $this->assertNotSoftDeleted($sector);
    }

    public function test_apagar_com_no_transferir_na_ultima_versao_publicada_e_recusado(): void
    {
        $sector = Sector::factory()->create();
        $workflow = Workflow::factory()->create(['name' => 'Fluxo B']);
        WorkflowVersion::factory()->create(['workflow_id' => $workflow->id, 'number' => 1, 'graph' => $this->graphTransferringTo($sector->id)]);

        $this->page()->call('remove', $sector->id)->assertHasErrors('remove.'.$sector->id);

        $this->assertNotSoftDeleted($sector);
    }

    public function test_workflow_que_aponta_para_outro_setor_nao_impede(): void
    {
        $sector = Sector::factory()->create();
        $other = Sector::factory()->create();
        Workflow::factory()->create(['draft' => $this->graphTransferringTo($other->id)]);

        $this->page()->call('remove', $sector->id)->assertHasNoErrors();

        $this->assertSoftDeleted($sector);
    }

    public function test_apagar_com_resposta_rapida_do_setor_e_recusado(): void
    {
        $sector = Sector::factory()->create();
        QuickReply::query()->create(['shortcut' => 'oi', 'body' => 'Olá', 'sector_id' => $sector->id]);

        $this->page()->call('remove', $sector->id)->assertHasErrors('remove.'.$sector->id);

        $this->assertNotSoftDeleted($sector);
        $this->assertSame(1, QuickReply::query()->count());
    }

    public function test_corrida_ao_criar_com_o_mesmo_nome_mostra_a_mensagem_e_nao_estoura(): void
    {
        // Entre a validação e o insert, outro admin cria o mesmo nome: o índice único barra e a tela explica.
        Sector::creating(function (Sector $sector): void {
            if ($sector->name === 'Logística') {
                DB::table('sectors')->insert(['name' => 'Logística', 'menu_order' => 9, 'status' => 'ativo', 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        $this->page()->set('newName', 'Logística')->call('create', 'Logística')
            ->assertHasErrors('newName')
            ->assertSee('Já existe um setor com esse nome.')
            ->assertSet('newName', 'Logística');
    }

    public function test_corrida_ao_renomear_para_um_nome_que_acabou_de_existir_mostra_a_mensagem(): void
    {
        $sector = Sector::factory()->create(['name' => 'Antigo']);
        Sector::updating(function (Sector $changing): void {
            if ($changing->name === 'Novo') {
                DB::table('sectors')->insert(['name' => 'Novo', 'menu_order' => 9, 'status' => 'ativo', 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        $this->page()->call('rename', $sector->id, 'Novo')->assertReturned(fn ($v) => $v === false)->assertHasErrors('rename.'.$sector->id);

        $this->assertSame('Antigo', $sector->fresh()?->name);
    }

    public function test_o_primeiro_setor_recebe_a_posicao_1_e_o_pedido_novo_limpa_o_erro_anterior(): void
    {
        Sector::query()->forceDelete();

        $page = $this->page()->call('create', '   ')
            ->assertHasErrors('newName')
            ->assertSee('Informe o nome do setor.');
        $this->assertSame(0, Sector::query()->count());

        $page->call('create', 'Primeiro')->assertHasNoErrors();

        $this->assertSame(1, Sector::query()->firstOrFail()->menu_order);
    }

    public function test_nome_com_60_caracteres_passa_e_com_61_mostra_o_limite(): void
    {
        $this->page()->call('create', str_repeat('a', 61))->assertSee('O nome pode ter até 60 caracteres.');
        $this->assertSame(0, Sector::query()->where('name', str_repeat('a', 61))->count());

        $this->page()->call('create', str_repeat('b', 60))->assertHasNoErrors();
        $this->assertSame(1, Sector::query()->where('name', str_repeat('b', 60))->count());
    }

    public function test_renomear_tira_os_espacos_e_nome_vazio_nao_grava(): void
    {
        $sector = Sector::factory()->create(['name' => 'Antigo']);

        $page = $this->page()->call('rename', $sector->id, '')->assertReturned(fn ($v) => $v === false)->assertHasErrors('rename.'.$sector->id);
        $this->assertSame('Antigo', $sector->fresh()?->name);

        $page->call('rename', $sector->id, '  Novo  ')->assertHasNoErrors();
        $this->assertSame('Novo', $sector->fresh()?->name);
    }

    /** @return array<string, array{int, string}> */
    public static function ticketsAbertosNaDesativacao(): array
    {
        return ['um' => [1, 'Há 1 ticket aberto neste setor.'], 'dois' => [2, 'Há 2 tickets abertos neste setor.']];
    }

    #[DataProvider('ticketsAbertosNaDesativacao')]
    public function test_desativar_com_tickets_abertos_diz_quantos_sao(int $abertos, string $texto): void
    {
        $sector = Sector::factory()->create();
        Ticket::factory()->count($abertos)->create(['channel_id' => Channel::factory()->create()->id, 'sector_id' => $sector->id, 'status' => TicketStatus::AGUARDANDO]);

        $page = $this->page()->call('setStatus', $sector->id, 'desativado')
            ->assertHasErrors('status.'.$sector->id)
            ->assertSee($texto);

        // Só desativar é barrado: outro estado vale mesmo com ticket aberto.
        $page->call('setStatus', $sector->id, 'fora_do_menu')->assertHasNoErrors();
        $this->assertSame(SectorStatus::FORA_DO_MENU, $sector->fresh()?->status);
    }

    public function test_apagar_trava_a_linha_do_setor_antes_de_conferir_o_uso(): void
    {
        $sector = Sector::factory()->create();
        DB::enableQueryLog();

        $this->page()->call('remove', $sector->id)->assertHasNoErrors();

        $queries = array_column(DB::getQueryLog(), 'query');
        $lock = array_search(true, array_map(fn (string $q): bool => str_contains(strtolower($q), 'from "sectors"') && str_contains(strtolower($q), 'for update'), $queries), true);
        $check = array_search(true, array_map(fn (string $q): bool => str_contains(strtolower($q), 'from "tickets"'), $queries), true);

        $this->assertNotFalse($lock, 'O setor deveria ser lido com FOR UPDATE.');
        $this->assertNotFalse($check);
        $this->assertLessThan($check, $lock, 'A trava vem antes de conferir os tickets abertos.');
    }
}
