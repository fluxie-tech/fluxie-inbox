<?php

namespace Tests\Feature\Inbox;

use App\Enums\SectorStatus;
use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\Inbox\TicketPanel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

use function array_keys;

/** As regras, listas e ações dos painéis Transferir e Encerrar, direto no serviço. */
class TicketPanelTest extends TestCase
{
    use RefreshDatabase;

    private TicketPanel $panel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->panel = app(TicketPanel::class);
    }

    public function test_regras_da_transferencia_so_aceitam_pessoa_da_lista_e_nota_nula(): void
    {
        $sector = Sector::factory()->create();
        $person = User::factory()->create();
        $person->sectors()->attach($sector);
        $ticket = Ticket::factory()->create(['sector_id' => $sector->id]);
        $rules = $this->panel->transferRules($ticket, User::factory()->admin()->create(), $sector->id, $person->id);

        $valid = ['transferSectorId' => $sector->id, 'transferUserId' => $person->id, 'transferNote' => null];

        $this->assertTrue(Validator::make($valid, $rules)->passes());
        $this->assertTrue(Validator::make(['transferUserId' => User::factory()->create()->id] + $valid, $rules)->fails());
    }

    public function test_aviso_da_transferencia_cita_setor_e_pessoa_que_existem(): void
    {
        $sector = Sector::factory()->create(['name' => 'Vendas']);
        $person = User::factory()->create(['name' => 'Marina']);

        $this->assertSame('Transferido para Vendas · Marina', TicketPanel::transferToast($sector->id, $person->id));
        $this->assertSame('Transferido para Vendas', TicketPanel::transferToast($sector->id, null));
        $this->assertSame('Transferido para Marina', TicketPanel::transferToast(null, $person->id));
        $this->assertSame('Transferido para ', TicketPanel::transferToast(0, 0));
    }

    public function test_mensagens_da_transferencia_trocam_so_as_do_setor_atual(): void
    {
        $ticket = Ticket::factory()->create(['sector_id' => Sector::factory()->create()->id]);
        $own = [
            ...TicketPanel::TRANSFER_MESSAGES,
            'transferSectorId.required' => 'Escolha um setor que recebe tickets.',
            'transferSectorId.exists' => 'Escolha um setor que recebe tickets.',
        ];

        $this->assertSame($own, TicketPanel::transferMessages($ticket, $ticket->sector_id));
        $this->assertSame(TicketPanel::TRANSFER_MESSAGES, TicketPanel::transferMessages($ticket, null));
    }

    public function test_formulario_de_encerrar_so_traz_motivos_com_o_painel_aberto(): void
    {
        $required = CloseReason::factory()->create(['requires_summary' => true]);
        $free = CloseReason::factory()->create(['requires_summary' => false]);

        $closed = $this->panel->closeForm('transfer', $required->id);
        $open = $this->panel->closeForm('close', $required->id);

        $this->assertSame(['closeReasons' => [], 'summaryRequired' => false], ['closeReasons' => $closed['closeReasons']->all(), 'summaryRequired' => $closed['summaryRequired']]);
        $this->assertContains($required->id, $open['closeReasons']->modelKeys());
        $this->assertContains($free->id, $open['closeReasons']->modelKeys());
        $this->assertTrue($open['summaryRequired']);
        $this->assertFalse($this->panel->closeForm('close', $free->id)['summaryRequired']);
    }

    public function test_formulario_de_transferir_so_traz_listas_com_ticket_e_painel_abertos(): void
    {
        $sector = Sector::factory()->create();
        Sector::factory()->create(['status' => SectorStatus::DESATIVADO]);
        $admin = User::factory()->admin()->create();
        $person = User::factory()->create();
        $person->sectors()->attach($sector);
        $ticket = Ticket::factory()->create(['sector_id' => $sector->id]);

        $open = $this->panel->transferForm('transfer', $ticket, $admin, $sector->id);

        $this->assertSame([$sector->id], $open['sectors']->modelKeys());
        $this->assertSame([$person->id], $open['people']['members']->modelKeys());
        $this->assertSame([$admin->id], $open['people']['supervision']->modelKeys());

        $empty = ['sectors' => [], 'members' => [], 'supervision' => []];
        foreach ([$this->panel->transferForm(null, $ticket, $admin, $sector->id), $this->panel->transferForm('transfer', null, $admin, $sector->id)] as $form) {
            $this->assertSame($empty, ['sectors' => $form['sectors']->all(), 'members' => $form['people']['members']->all(), 'supervision' => $form['people']['supervision']->all()]);
            $this->assertSame(['members', 'supervision'], array_keys($form['people']));
        }
    }

    public function test_transferir_e_encerrar_devolvem_o_evento_gravado_ou_nulo_se_ele_sumiu(): void
    {
        $sector = Sector::factory()->create();
        $by = User::factory()->admin()->create();
        $reason = CloseReason::factory()->create();
        $channel = Channel::factory()->create();
        $ticket = fn (): Ticket => Ticket::factory()->create(['channel_id' => $channel->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $by->id, 'sector_id' => Sector::factory()->create()->id]);

        $transferred = $this->panel->transfer($ticket(), $by, $sector->id, null, '');
        $this->assertSame(TicketEvent::query()->where('type', 'transferred')->sole()->id, $transferred);

        $closed = $this->panel->close($ticket(), $by, $reason->id, '');
        $this->assertSame(TicketEvent::query()->where('type', 'closed')->sole()->id, $closed);

        // Se o evento não está mais lá, não há id para o "Desfazer" apontar.
        TicketEvent::created(fn (TicketEvent $event) => $event->delete());
        $this->assertNull($this->panel->close($ticket(), $by, $reason->id, ''));
    }
}
