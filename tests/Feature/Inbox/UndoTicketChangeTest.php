<?php

namespace Tests\Feature\Inbox;

use App\Actions\Inbox\CloseTicket;
use App\Actions\Inbox\HandOverTicket;
use App\Actions\Inbox\ReopenTicket;
use App\Actions\Inbox\TransferTicket;
use App\Actions\Inbox\UndoTicketChange;
use App\Enums\ClosedReason;
use App\Enums\MessageDirection;
use App\Enums\SectorStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UndoTicketChangeTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    private Sector $vendas;

    private Sector $financeiro;

    private User $owner;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->startOfSecond());
        $this->channel = Channel::factory()->create();
        $this->vendas = Sector::factory()->create();
        $this->financeiro = Sector::factory()->create();
        $this->owner = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->owner->sectors()->attach([$this->vendas->id, $this->financeiro->id]);
        $this->other = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->other->sectors()->attach([$this->vendas->id, $this->financeiro->id]);
    }

    private function third(): User
    {
        $user = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $user->sectors()->attach($this->vendas->id);

        return $user;
    }

    /** @return array<string, mixed> */
    private function state(Ticket $ticket): array
    {
        $ticket = $ticket->fresh() ?? $ticket;

        return [
            'status' => $ticket->status->value,
            'sector_id' => $ticket->sector_id,
            'assigned_user_id' => $ticket->assigned_user_id,
            'closed_at' => $ticket->closed_at?->toIso8601String(),
            'closed_reason' => $ticket->closed_reason?->value,
            'close_reason_id' => $ticket->close_reason_id,
            'close_summary' => $ticket->close_summary,
            'auto_close_paused_at' => $ticket->auto_close_paused_at?->toIso8601String(),
        ];
    }

    private function ticket(TicketStatus $status = TicketStatus::EM_ATENDIMENTO): Ticket
    {
        $ticket = Ticket::factory()->create([
            'channel_id' => $this->channel->id,
            'status' => $status,
            'sector_id' => $this->vendas->id,
            'assigned_user_id' => $status === TicketStatus::EM_ATENDIMENTO ? $this->owner->id : null,
            'auto_close_paused_at' => now()->subHour(),
        ]);
        Message::factory()->create(['ticket_id' => $ticket->id]);

        return $ticket;
    }

    private function act(string $action, Ticket $ticket): TicketEvent
    {
        match ($action) {
            'transferir' => (new TransferTicket)($ticket, $this->owner, $this->financeiro),
            'entregar_outro_setor' => (new HandOverTicket)($ticket, $this->owner, $this->financeiro, $this->other),
            'reatribuir' => (new HandOverTicket)($ticket, $this->owner, null, $this->other),
            'reatribuir_por_outro' => (new HandOverTicket)($ticket, $this->other, null, $this->third()),
            'encerrar' => (new CloseTicket)($ticket, $this->owner, ClosedReason::MANUAL, null, 'resolvido'),
            'encerrar_sem_ator' => (new CloseTicket)($ticket, null, ClosedReason::INATIVIDADE),
        };

        return $ticket->events()->latest('id')->firstOrFail();
    }

    /** @return array<string, array{string, string}|array{string, string, int}> */
    public static function desfazimentos(): array
    {
        return [
            'transferir para a fila' => ['transferir', 'transfer_undone'],
            'entregar a uma pessoa em outro setor' => ['entregar_outro_setor', 'transfer_undone'],
            'reatribuir' => ['reatribuir', 'transfer_undone'],
            'encerrar' => ['encerrar', 'close_undone'],
            'encerrar depois de 59 segundos (aviso pausado)' => ['encerrar', 'close_undone', 59],
        ];
    }

    #[DataProvider('desfazimentos')]
    public function test_desfazer_devolve_o_ticket_ao_estado_de_antes_e_grava_o_evento(string $action, string $undoType, int $wait = 0): void
    {
        $ticket = $this->ticket();
        $original = $this->state($ticket);
        $event = $this->act($action, $ticket);
        $this->travel($wait)->seconds();

        $this->assertTrue((new UndoTicketChange)($event, $this->owner));

        $this->assertSame($original, $this->state($ticket));
        $undo = $ticket->events()->where('type', $undoType)->sole();
        $this->assertSame($this->owner->id, $undo->actor_user_id);
        $this->assertSame(['undone_event_id' => $event->id], $undo->payload);
        $this->assertNotNull(TicketEvent::query()->find($event->id));
    }

    /** @return array<string, array{string, string}> */
    public static function recusas(): array
    {
        return [
            '61 segundos depois' => ['transferir', 'atrasado'],
            'mensagem nova do cliente no ticket' => ['transferir', 'mensagem_do_cliente'],
            'mensagem que abriu ticket novo depois do encerramento' => ['encerrar', 'ticket_novo'],
            'mensagem de saida nova' => ['transferir', 'mensagem_de_saida'],
            'outro usuario' => ['transferir', 'outro_usuario'],
            'evento posterior' => ['transferir', 'evento_posterior'],
            'nota interna do novo dono' => ['transferir', 'nota_interna'],
            'acao feita em ticket pendente' => ['transferir', 'pendente'],
            'setor de origem apagado' => ['transferir', 'setor_apagado'],
            'setor de origem que deixou de receber tickets' => ['transferir', 'setor_sem_receber'],
            'outro ticket aberto do mesmo contato, sem mensagem nova' => ['encerrar', 'outro_aberto'],
            'dono anterior inativo' => ['reatribuir_por_outro', 'dono_inativo'],
            'evento sem ator' => ['encerrar_sem_ator', 'sem_ator'],
            'ticket reaberto depois do encerramento' => ['encerrar', 'reaberto'],
            'ticket apagado' => ['transferir', 'ticket_apagado'],
        ];
    }

    #[DataProvider('recusas')]
    public function test_desfazer_recusado_nao_muda_o_ticket_nem_grava_evento(string $action, string $cenario): void
    {
        $ticket = $this->ticket($cenario === 'pendente' ? TicketStatus::PENDENTE : TicketStatus::EM_ATENDIMENTO);
        $event = $this->act($action, $ticket);
        $by = $cenario === 'dono_inativo' ? $this->other : $this->owner;

        match ($cenario) {
            'atrasado' => $this->travel(61)->seconds(),
            'mensagem_do_cliente' => Message::factory()->create(['ticket_id' => $ticket->id]),
            'ticket_novo' => Message::factory()->create(['ticket_id' => Ticket::factory()->create([
                'contact_id' => $ticket->contact_id,
                'channel_id' => $ticket->channel_id,
                'status' => TicketStatus::AGUARDANDO,
            ])->id]),
            'mensagem_de_saida' => Message::factory()->create(['ticket_id' => $ticket->id, 'direction' => MessageDirection::OUT]),
            'outro_usuario' => $by = $this->other,
            'evento_posterior' => TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'tag_added', 'actor_user_id' => $this->owner->id]),
            'nota_interna' => TicketNote::factory()->create(['ticket_id' => $ticket->id]),
            'setor_apagado' => $this->vendas->delete(),
            'setor_sem_receber' => $this->vendas->update(['status' => SectorStatus::DESATIVADO]),
            'outro_aberto' => Ticket::factory()->create(['contact_id' => $ticket->contact_id, 'channel_id' => $ticket->channel_id, 'status' => TicketStatus::AGUARDANDO]),
            'dono_inativo' => $this->owner->update(['active' => false]),
            'reaberto' => (new ReopenTicket)($ticket, $this->owner),
            'ticket_apagado' => $ticket->delete(),
            'pendente', 'sem_ator' => null,
        };
        $state = $this->state($ticket);
        $events = $ticket->events()->count();

        $this->assertFalse((new UndoTicketChange)($event, $by));

        $this->assertSame($state, $this->state($ticket));
        $this->assertSame($events, $ticket->events()->count());
    }
}
