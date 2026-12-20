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
use App\Events\TicketUpdated;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketNote;
use App\Models\User;
use ArrayObject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function str_contains;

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
        $this->owner = User::factory()->create();
        $this->owner->sectors()->attach([$this->vendas->id, $this->financeiro->id]);
        $this->other = User::factory()->create();
        $this->other->sectors()->attach([$this->vendas->id, $this->financeiro->id]);
    }

    private function third(): User
    {
        $user = User::factory()->create();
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
        Event::fake([TicketUpdated::class]);
        $locks = $this->advisoryLocks();

        $this->assertTrue((new UndoTicketChange)($event, $this->owner));
        Event::assertDispatchedTimes(TicketUpdated::class, 1);
        $this->assertSame($undoType === 'close_undone' ? ['ticket:'.$ticket->contact_id.':'.$ticket->channel_id] : [], $locks->getArrayCopy());

        $this->assertSame($original, $this->state($ticket));
        $undo = $ticket->events()->where('type', $undoType)->sole();
        $this->assertSame($this->owner->id, $undo->actor_user_id);
        $this->assertSame(['undone_event_id' => $event->id], $undo->payload);
        $this->assertNotNull(TicketEvent::query()->find($event->id));
    }

    /** @return ArrayObject<int, string> as chaves das travas consultivas tomadas daqui em diante */
    private function advisoryLocks(): ArrayObject
    {
        $locks = new ArrayObject;
        DB::listen(function ($query) use ($locks): void {
            if (str_contains($query->sql, 'pg_advisory_xact_lock')) {
                $locks->append($query->bindings[0]);
            }
        });

        return $locks;
    }

    public function test_retrato_de_encerramento_devolve_a_data_e_o_motivo_gravados(): void
    {
        $ticket = $this->ticket(TicketStatus::ENCERRADO);
        $closedAt = now()->subDay()->startOfSecond();
        $before = [
            'status' => 'em_atendimento', 'sector_id' => $this->vendas->id, 'assigned_user_id' => $this->owner->id, 'last_message_id' => $ticket->messages()->max('id'),
            'closed_at' => $closedAt->toIso8601String(), 'closed_reason' => 'inatividade', 'close_reason_id' => null, 'close_summary' => 'antigo', 'auto_close_paused_at' => null,
        ];
        $event = TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'closed', 'actor_user_id' => $this->owner->id, 'payload' => ['reason' => 'manual', 'before' => $before]]);

        $this->assertTrue((new UndoTicketChange)($event, $this->owner));

        $fresh = $ticket->fresh();
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $fresh?->status);
        $this->assertTrue($closedAt->equalTo($fresh?->closed_at));
        $this->assertSame(ClosedReason::INATIVIDADE, $fresh->closed_reason);
        $this->assertSame('antigo', $fresh->close_summary);
        $this->assertNull($fresh->auto_close_paused_at);
    }

    public function test_evento_de_tipo_sem_retrato_nao_se_desfaz_mesmo_do_mesmo_usuario(): void
    {
        $ticket = $this->ticket();
        $before = ['status' => 'em_atendimento', 'sector_id' => $this->vendas->id, 'assigned_user_id' => $this->owner->id, 'last_message_id' => $ticket->messages()->max('id')];
        $event = TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'tag_added', 'actor_user_id' => $this->owner->id, 'payload' => ['to_user' => $this->owner->id, 'to_sector' => $this->vendas->id, 'before' => $before]]);
        $state = $this->state($ticket);

        $this->assertFalse((new UndoTicketChange)($event, $this->owner));

        $this->assertSame($state, $this->state($ticket));
        $this->assertSame(1, $ticket->events()->count());
    }

    public function test_retrato_sem_mensagem_aceita_ticket_sem_mensagem_e_recusa_qualquer_mensagem_nova(): void
    {
        $ticket = Ticket::factory()->create(['channel_id' => $this->channel->id, 'status' => TicketStatus::AGUARDANDO, 'sector_id' => $this->vendas->id]);
        $first = (new TransferTicket)($ticket, $this->owner, $this->financeiro);
        $event = $ticket->events()->where('type', 'transferred')->sole();

        $this->assertTrue($first);
        $this->assertNull($event->payload['before']['last_message_id']);
        $this->assertTrue((new UndoTicketChange)($event, $this->owner));

        $second = Ticket::factory()->create(['channel_id' => $this->channel->id, 'status' => TicketStatus::AGUARDANDO, 'sector_id' => $this->vendas->id]);
        (new TransferTicket)($second, $this->owner, $this->financeiro);
        Message::factory()->create(['ticket_id' => $second->id]);

        $this->assertFalse((new UndoTicketChange)($second->events()->where('type', 'transferred')->sole(), $this->owner));
    }

    /** @return array<string, array{string, string}> */
    public static function recusas(): array
    {
        return [
            'so o setor mudou, sem evento' => ['transferir', 'setor_mudou_sem_evento'],
            'status e setor mudaram, sem evento' => ['transferir', 'status_e_setor_mudaram_sem_evento'],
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
            'setor_mudou_sem_evento' => Ticket::query()->whereKey($ticket->id)->update(['sector_id' => $this->vendas->id]),
            'status_e_setor_mudaram_sem_evento' => Ticket::query()->whereKey($ticket->id)->update(['sector_id' => $this->vendas->id, 'status' => TicketStatus::EM_ATENDIMENTO->value]),
            'pendente', 'sem_ator' => null,
        };
        $state = $this->state($ticket);
        $events = $ticket->events()->count();
        Event::fake([TicketUpdated::class]);

        $this->assertFalse((new UndoTicketChange)($event, $by));
        Event::assertNotDispatched(TicketUpdated::class);

        $this->assertSame($state, $this->state($ticket));
        $this->assertSame($events, $ticket->events()->count());
    }
}
