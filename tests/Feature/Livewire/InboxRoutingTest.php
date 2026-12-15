<?php

namespace Tests\Feature\Livewire;

use App\Enums\SectorStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Team\UserActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InboxRoutingTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    private Sector $vendas;

    private Sector $financeiro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->create();
        $this->vendas = Sector::factory()->create(['name' => 'Vendas', 'menu_order' => 1]);
        $this->financeiro = Sector::factory()->create(['name' => 'Financeiro', 'menu_order' => 2]);
    }

    private function attendant(Sector $sector, bool $canTransfer = true, string $name = 'Atendente'): User
    {
        $user = User::factory()->create(['role' => UserRole::ATENDENTE, 'can_transfer' => $canTransfer, 'name' => $name]);
        $user->sectors()->attach($sector);

        return $user;
    }

    private function ticket(TicketStatus $status, ?Sector $sector, ?User $owner = null): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create(['name' => 'Maria Souza']),
            'status' => $status,
            'sector_id' => $sector?->id,
            'assigned_user_id' => $owner?->id,
        ]);
    }

    public function test_responsavel_transfere_o_ticket_e_ele_some_da_tela_dele(): void
    {
        $me = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $me);

        Livewire::actingAs($me)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->set('transferSectorId', $this->financeiro->id)
            ->set('transferNote', 'cliente quer boleto')
            ->call('transfer')
            ->assertSet('panel', null)
            ->assertDispatched('toast-show', $this->toast('Transferido para Financeiro'))
            ->assertDontSee('Maria Souza');
        Livewire::actingAs($me)->test(Queue::class)->assertDontSee('Maria Souza');

        $ticket->refresh();
        $this->assertSame($this->financeiro->id, $ticket->sector_id);
        $this->assertNull($ticket->assigned_user_id);
        $this->assertSame('cliente quer boleto', $ticket->events()->where('type', 'transferred')->sole()->payload['note']);
    }

    /** O toast que o Flux dispara: texto exato e 6 s. */
    private function toast(string $text): \Closure
    {
        return fn (string $event, array $params): bool => ($params['slots']['text'] ?? null) === $text && ($params['duration'] ?? null) === 6000;
    }

    public function test_abrir_o_painel_mostra_o_modal_e_fechar_esconde(): void
    {
        $me = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $me);

        Livewire::actingAs($me)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->assertSet('panel', 'transfer')
            ->assertDispatched('modal-show', name: 'transfer')
            ->set('transferNote', 'rascunho')
            ->call('closePanel')
            ->assertSet('panel', null)
            ->assertSet('transferNote', '')
            ->assertDispatched('modal-close', name: 'transfer');
    }

    public function test_transferir_exige_setor_valido_que_receba_tickets(): void
    {
        $closed = Sector::factory()->create(['name' => 'Antigo', 'status' => SectorStatus::DESATIVADO]);
        $me = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $me);

        Livewire::actingAs($me)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->set('transferSectorId', null)
            ->call('transfer')
            ->assertHasErrors('transferSectorId')
            ->set('transferSectorId', $closed->id)
            ->call('transfer')
            ->assertHasErrors('transferSectorId');

        $this->assertSame($this->vendas->id, $ticket->fresh()?->sector_id);
    }

    public function test_atendente_com_a_opcao_desligada_nao_ve_o_botao_nem_consegue_transferir(): void
    {
        $blocked = $this->attendant($this->vendas, canTransfer: false);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $blocked);

        Livewire::actingAs($blocked)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->assertForbidden();
    }

    public function test_atendente_com_a_chave_passa_o_proprio_ticket_para_colega_do_setor(): void
    {
        $me = $this->attendant($this->vendas);
        $colleague = $this->attendant($this->vendas, name: 'Colega');
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $me);

        Livewire::actingAs($me)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->assertSet('transferSectorId', $this->vendas->id)
            ->set('transferUserId', $colleague->id)
            ->call('transfer')
            ->assertSet('panel', null)
            ->assertSet('notice', null)
            ->assertDispatched('toast-show', $this->toast('Transferido para Vendas · Colega'));

        $this->assertSame($colleague->id, $ticket->fresh()?->assigned_user_id);
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->fresh()?->status);
    }

    public function test_supervisor_passa_para_pessoa_de_outro_setor_numa_acao(): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $owner = $this->attendant($this->vendas, name: 'Dono');
        $person = $this->attendant($this->financeiro, name: 'Fina');
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $owner);

        Livewire::actingAs($supervisor)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->set('transferSectorId', $this->financeiro->id)
            ->set('transferUserId', $person->id)
            ->call('transfer')
            ->assertSet('panel', null);

        $this->assertSame($this->financeiro->id, $ticket->fresh()?->sector_id);
        $this->assertSame($person->id, $ticket->fresh()?->assigned_user_id);
    }

    public function test_painel_lista_membros_do_setor_e_supervisao_com_a_carga(): void
    {
        $carla = User::factory()->create(['role' => UserRole::SUPERVISOR, 'name' => 'Carla']);
        $owner = $this->attendant($this->vendas, name: 'Dono');
        $ana = $this->attendant($this->vendas, name: 'Ana');
        $this->attendant($this->financeiro, name: 'Fina');
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->financeiro, $ana);
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $ana);
        $this->ticket(TicketStatus::AGUARDANDO, $this->vendas, $ana);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $owner);

        // Pelo html() e não pelo assertSeeInOrder do Livewire: ele compara com a resposta em JSON, onde as letras acentuadas e o ponto médio viram escape.
        $html = Livewire::actingAs($carla)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->html();

        foreach (['Qualquer pessoa do setor', 'Ana · 2 em atendimento', 'Supervisão', 'Carla · 0 em atendimento'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertLessThan(strpos($html, 'Supervisão'), strpos($html, 'Ana · 2 em atendimento'));
        $this->assertLessThan(strpos($html, 'Carla · 0 em atendimento'), strpos($html, 'Supervisão'));
        $this->assertStringNotContainsString('Dono ·', $html);
        $this->assertStringNotContainsString('Fina ·', $html);
    }

    /** @return array<string, array{0: ?int, 1: bool}> minutos sem uso (nulo: sem registro) e se aparece como ausente */
    public static function usos(): array
    {
        return ['parada há 10 min' => [10, true], 'usou há 9 min' => [9, false], 'sem registro (desconhecida)' => [null, false]];
    }

    #[DataProvider('usos')]
    public function test_a_lista_marca_ausente_quem_esta_sem_uso_ha_10_min(?int $minutes, bool $away): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $ana = $this->attendant($this->vendas, name: 'Ana');
        $dono = $this->attendant($this->vendas, name: 'Dono');
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $dono);

        if ($minutes !== null) {
            $this->travelTo(now()->subMinutes($minutes));
            (new UserActivity)->touch($ana);
            $this->travelBack();
        }

        $component = Livewire::actingAs($supervisor)->test(Inbox::class)->call('select', $ticket->id)->call('openPanel', 'transfer');

        $this->assertSame($away, $component->viewData('people')['members']->firstWhere('id', $ana->id)->away);
    }

    public function test_transferir_para_pessoa_ausente_funciona_e_entrega_a_ela(): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $ana = $this->attendant($this->vendas, name: 'Ana');
        $dono = $this->attendant($this->vendas, name: 'Dono');
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $dono);
        $this->travelTo(now()->subMinutes(30));
        (new UserActivity)->touch($ana);
        $this->travelBack();

        Livewire::actingAs($supervisor)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->set('transferUserId', $ana->id)
            ->call('transfer')
            ->assertSet('notice', null);

        $this->assertSame($ana->id, $ticket->fresh()?->assigned_user_id);
    }

    public function test_a_lista_do_transferir_nao_consulta_o_banco_por_pessoa_para_saber_quem_esta_ausente(): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $dono = $this->attendant($this->vendas, name: 'Dono');
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $dono);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $abrir = function () use (&$queries, $supervisor, $ticket): array {
            $queries = [];
            Livewire::actingAs($supervisor)->test(Inbox::class)->call('select', $ticket->id)->call('openPanel', 'transfer');

            return $queries;
        };

        $this->attendant($this->vendas, name: 'Ana');
        $abrir(); // aquece o que a tela guarda no cache
        $com1 = $abrir();
        foreach (['Bia', 'Caio', 'Duda'] as $name) {
            $this->attendant($this->vendas, name: $name);
        }
        $com4 = $abrir();

        $this->assertSame(array_count_values($com1), array_count_values($com4));
    }

    public function test_trocar_o_setor_zera_a_pessoa(): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $ana = $this->attendant($this->vendas, name: 'Ana');
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $this->attendant($this->vendas));

        Livewire::actingAs($supervisor)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->set('transferUserId', $ana->id)
            ->set('transferSectorId', $this->financeiro->id)
            ->assertSet('transferUserId', null);
    }

    public function test_atendente_sem_a_chave_em_triagem_ve_so_o_setor_e_forjar_pessoa_da_403(): void
    {
        $me = $this->attendant($this->vendas, canTransfer: false);
        $colleague = $this->attendant($this->financeiro, name: 'Fina');
        $ticket = $this->ticket(TicketStatus::PENDENTE, $this->vendas);

        Livewire::actingAs($me)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->assertDontSee('Qualquer pessoa do setor')
            ->set('transferSectorId', $this->financeiro->id)
            ->set('transferUserId', $colleague->id)
            ->call('transfer')
            ->assertForbidden();

        $this->assertSame($this->vendas->id, $ticket->fresh()?->sector_id);
        $this->assertNull($ticket->fresh()?->assigned_user_id);
    }

    public function test_atendente_com_a_chave_num_ticket_pendente_nao_se_ve_na_lista(): void
    {
        $me = $this->attendant($this->vendas, name: 'Eu Mesmo');
        $this->attendant($this->vendas, name: 'Colega');
        $ticket = $this->ticket(TicketStatus::PENDENTE, $this->vendas);

        Livewire::actingAs($me)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->assertSee('Colega')
            ->assertDontSee('Eu Mesmo');
    }

    public function test_atendente_forjando_o_proprio_id_da_erro_no_campo_e_o_ticket_fica_intacto(): void
    {
        $me = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::PENDENTE, $this->vendas);

        Livewire::actingAs($me)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->set('transferUserId', $me->id)
            ->call('transfer')
            ->assertHasErrors(['transferUserId' => 'in']);

        $this->assertNull($ticket->fresh()?->assigned_user_id);
        $this->assertSame(TicketStatus::PENDENTE, $ticket->fresh()?->status);
    }

    public function test_supervisor_ainda_se_ve_na_lista(): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR, 'name' => 'Super Visor']);
        $ticket = $this->ticket(TicketStatus::PENDENTE, $this->vendas);

        Livewire::actingAs($supervisor)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->assertSee('Super Visor');
    }

    public function test_pessoa_de_fora_da_lista_da_erro_no_campo_e_nada_muda(): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $outsider = $this->attendant($this->financeiro, name: 'Fina');
        $owner = $this->attendant($this->vendas, name: 'Dono');
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $owner);

        Livewire::actingAs($supervisor)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->set('transferUserId', $outsider->id)
            ->call('transfer')
            ->assertHasErrors(['transferUserId']);

        $this->assertSame($owner->id, $ticket->fresh()?->assigned_user_id);
        $this->assertSame($this->vendas->id, $ticket->fresh()?->sector_id);
    }

    public function test_pessoa_desativada_depois_de_abrir_da_erro_no_campo(): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $person = $this->attendant($this->vendas, name: 'Ana');
        $owner = $this->attendant($this->vendas, name: 'Dono');
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $owner);

        $component = Livewire::actingAs($supervisor)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->set('transferUserId', $person->id);
        $person->update(['active' => false]);

        $component->call('transfer')->assertHasErrors(['transferUserId']);

        $this->assertSame($owner->id, $ticket->fresh()?->assigned_user_id);
    }

    public function test_colega_tomou_o_ticket_com_o_painel_aberto_vira_aviso(): void
    {
        $me = $this->attendant($this->vendas);
        $colleague = $this->attendant($this->vendas, name: 'Colega');
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $me);

        $component = Livewire::actingAs($me)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->set('transferUserId', $colleague->id);
        $ticket->update(['assigned_user_id' => $colleague->id]);

        $component->call('transfer')
            ->assertSet('notice', 'Não foi possível transferir: o ticket mudou de responsável ou foi encerrado.')
            ->assertSet('panel', null)
            ->assertDispatched('modal-close', name: 'transfer')
            ->assertNotDispatched('toast-show');
    }

    public function test_setor_desativado_depois_de_abrir_com_pessoa_da_erro_no_setor(): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $person = $this->attendant($this->financeiro, name: 'Fina');
        $owner = $this->attendant($this->vendas, name: 'Dono');
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $owner);

        $component = Livewire::actingAs($supervisor)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->set('transferSectorId', $this->financeiro->id)
            ->set('transferUserId', $person->id);
        $this->financeiro->update(['status' => SectorStatus::DESATIVADO]);

        $component->call('transfer')->assertHasErrors(['transferSectorId']);

        $this->assertSame($this->vendas->id, $ticket->fresh()?->sector_id);
        $this->assertSame($owner->id, $ticket->fresh()?->assigned_user_id);
    }

    public function test_pessoa_que_virou_a_responsavel_com_o_painel_aberto_vira_aviso(): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $person = $this->attendant($this->vendas, name: 'Ana');
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $this->attendant($this->vendas, name: 'Dono'));

        $component = Livewire::actingAs($supervisor)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->set('transferUserId', $person->id);
        $ticket->update(['assigned_user_id' => $person->id]);

        $component->call('transfer')
            ->assertHasNoErrors()
            ->assertSet('notice', 'Não foi possível transferir: essa pessoa já está com o ticket ou ele foi encerrado.')
            ->assertNotDispatched('toast-show');
    }

    public function test_transferir_para_o_setor_em_que_o_ticket_ja_esta_vira_aviso(): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $ticket = $this->ticket(TicketStatus::AGUARDANDO, $this->vendas, null);

        Livewire::actingAs($supervisor)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->set('transferSectorId', $this->vendas->id)
            ->call('transfer')
            ->assertHasNoErrors()
            ->assertSet('notice', 'Não foi possível transferir: o ticket já está nesse setor ou foi encerrado.')
            ->assertNotDispatched('toast-show');

        $this->assertSame($this->vendas->id, $ticket->fresh()?->sector_id);
    }

    public function test_ticket_em_setor_desativado_vai_para_pessoa_mantendo_o_setor(): void
    {
        $old = Sector::factory()->create(['name' => 'Antigo', 'status' => SectorStatus::DESATIVADO]);
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $person = $this->attendant($old, name: 'Ana');
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $old, $this->attendant($old, name: 'Dono'));

        Livewire::actingAs($supervisor)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->assertSee('Antigo (atual)')
            ->set('transferUserId', $person->id)
            ->call('transfer')
            ->assertHasNoErrors()
            ->assertSet('panel', null);

        $this->assertSame($old->id, $ticket->fresh()?->sector_id);
        $this->assertSame($person->id, $ticket->fresh()?->assigned_user_id);
    }

    public function test_setor_atual_desativado_sem_pessoa_da_erro_no_setor(): void
    {
        $old = Sector::factory()->create(['name' => 'Antigo', 'status' => SectorStatus::DESATIVADO]);
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $old, $this->attendant($old, name: 'Dono'));

        Livewire::actingAs($supervisor)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->call('transfer')
            ->assertHasErrors(['transferSectorId'])
            ->assertSee('Escolha um setor que recebe tickets.');
    }

    public function test_ticket_sem_setor_vai_para_pessoa_e_o_setor_continua_nulo(): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $person = $this->attendant($this->vendas, name: 'Ana');
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, null, $this->attendant($this->vendas, name: 'Dono'));

        Livewire::actingAs($supervisor)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->assertSee('Fila geral (atual)')
            ->set('transferUserId', $person->id)
            ->call('transfer')
            ->assertHasNoErrors()
            ->assertSet('panel', null);

        $this->assertNull($ticket->fresh()?->sector_id);
        $this->assertSame($person->id, $ticket->fresh()?->assigned_user_id);
    }

    public function test_ticket_sem_setor_e_sem_pessoa_da_erro_no_setor(): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, null, $this->attendant($this->vendas, name: 'Dono'));

        $component = Livewire::actingAs($supervisor)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->call('transfer')
            ->assertHasErrors(['transferSectorId']);

        $this->assertSame(['Escolha um setor que recebe tickets.'], $component->errors()->get('transferSectorId'));
    }

    public function test_supervisor_do_setor_aparece_so_na_supervisao(): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR, 'name' => 'Sara']);
        $supervisor->sectors()->attach($this->vendas);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $this->attendant($this->vendas, name: 'Dono'));

        $html = Livewire::actingAs($supervisor)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer')
            ->html();

        $this->assertSame(1, substr_count($html, 'Sara · 0 em atendimento'));
        $this->assertGreaterThan(strpos($html, 'Supervisão'), strpos($html, 'Sara · 0 em atendimento'));
    }

    public function test_responsavel_aparece_ao_escolher_outro_setor_e_passar_para_ele_muda_so_o_setor(): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $owner = $this->attendant($this->vendas, name: 'Dono');
        $owner->sectors()->attach($this->financeiro);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $owner);

        $component = Livewire::actingAs($supervisor)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'transfer');
        $this->assertStringNotContainsString('Dono · ', $component->html());

        $component->set('transferSectorId', $this->financeiro->id);
        $this->assertStringContainsString('Dono · 1 em atendimento', $component->html());

        $component->set('transferUserId', $owner->id)->call('transfer')->assertHasNoErrors()->assertSet('panel', null);

        $this->assertSame($this->financeiro->id, $ticket->fresh()?->sector_id);
        $this->assertSame($owner->id, $ticket->fresh()?->assigned_user_id);
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->fresh()?->status);
    }

    public function test_atendente_toma_o_ticket_do_colega_do_mesmo_setor(): void
    {
        $colleague = $this->attendant($this->vendas, name: 'Colega');
        $me = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $colleague);

        Livewire::actingAs($me)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('takeover', $colleague->id)
            ->assertSet('notice', null);

        $this->assertSame($me->id, $ticket->fresh()?->assigned_user_id);
    }

    public function test_quem_toma_um_ticket_que_ja_mudou_de_mao_recebe_aviso(): void
    {
        $colleague = $this->attendant($this->vendas);
        $first = $this->attendant($this->vendas);
        $second = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $colleague);

        $slow = Livewire::actingAs($second)->test(Inbox::class)->call('select', $ticket->id);
        Livewire::actingAs($first)->test(Inbox::class)->call('select', $ticket->id)->call('takeover', $colleague->id);

        // O usuário autenticado é global no teste: volta a ser quem demorou.
        $this->actingAs($second);
        $slow->call('takeover', $colleague->id)->assertSet('notice', 'Este ticket mudou de responsável antes de você assumi-lo.');

        $this->assertSame($first->id, $ticket->fresh()?->assigned_user_id);
    }

    public function test_atendente_nao_toma_ticket_de_outro_setor_nem_sem_a_opcao(): void
    {
        $colleague = $this->attendant($this->financeiro);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->financeiro, $colleague);
        $blocked = $this->attendant($this->vendas, canTransfer: false);
        $sameSector = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $this->attendant($this->vendas));

        // Outro setor: nem enxerga o ticket.
        Livewire::actingAs($this->attendant($this->vendas))->test(Inbox::class)
            ->call('select', $ticket->id)
            ->assertForbidden();

        // Mesmo setor, mas com a opção desligada: vê, não toma.
        Livewire::actingAs($blocked)->test(Inbox::class)
            ->call('select', $sameSector->id)
            ->call('takeover', (int) $sameSector->assigned_user_id)
            ->assertForbidden();
    }
}
