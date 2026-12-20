<?php

namespace Tests\Feature\Inbox;

use App\Actions\Inbox\CloseTicket;
use App\Actions\Inbox\TakeoverTicket;
use App\Actions\Inbox\TransferTicket;
use App\Enums\ClosedReason;
use App\Enums\SectorStatus;
use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Models\BotSession;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\RoutingLocks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_key_exists;
use function array_slice;
use function str_contains;
use function strtolower;

class RoutingActionsTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    private Sector $vendas;

    private Sector $financeiro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->create();
        $this->vendas = Sector::factory()->create(['name' => 'Vendas']);
        $this->financeiro = Sector::factory()->create(['name' => 'Financeiro']);
    }

    private function attendant(Sector $sector): User
    {
        $user = User::factory()->create();
        $user->sectors()->attach($sector);

        return $user;
    }

    private function ticket(TicketStatus $status, ?Sector $sector, ?User $owner = null): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => $this->channel->id,
            'status' => $status,
            'sector_id' => $sector?->id,
            'assigned_user_id' => $owner?->id,
        ]);
    }

    public function test_transferir_devolve_o_ticket_a_fila_do_setor_sem_responsavel_e_registra_o_evento(): void
    {
        $owner = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $owner);

        $this->assertTrue((new TransferTicket)($ticket, $owner, $this->financeiro, '  cliente quer boleto  '));

        $this->assertSame($this->financeiro->id, $ticket->sector_id);
        $this->assertNull($ticket->assigned_user_id);
        $this->assertSame(TicketStatus::AGUARDANDO, $ticket->status);

        $event = $ticket->events()->where('type', 'transferred')->sole();
        $this->assertSame($owner->id, $event->actor_user_id);
        $this->assertSame([
            'from_sector' => $this->vendas->id,
            'to_sector' => $this->financeiro->id,
            'from_user' => $owner->id,
            'note' => 'cliente quer boleto',
        ], Arr::except($event->payload, 'before'));
    }

    /** @return array<string, array{string, ?string}> */
    public static function notasDeTransferencia(): array
    {
        return ['"0" segue gravada' => ['0', '0'], 'só espaços fica fora do payload' => ['   ', null]];
    }

    #[DataProvider('notasDeTransferencia')]
    public function test_nota_da_transferencia_so_some_quando_e_vazia(string $note, ?string $gravada): void
    {
        $owner = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $owner);

        $this->assertTrue((new TransferTicket)($ticket, $owner, $this->financeiro, $note));

        $payload = $ticket->events()->where('type', 'transferred')->sole()->payload;
        $this->assertSame($gravada !== null, array_key_exists('note', $payload));
        $this->assertSame($gravada, $payload['note'] ?? null);
    }

    /** @return array<string, array{SectorStatus, string}> status ao criar e o que acontece com o setor depois de o modelo ser carregado */
    public static function setoresQueNaoRecebem(): array
    {
        return [
            'já desativado' => [SectorStatus::DESATIVADO, 'nada'],
            'apagado depois de carregado' => [SectorStatus::ATIVO, 'apagar'],
            'desativado depois de carregado' => [SectorStatus::ATIVO, 'desativar'],
        ];
    }

    #[DataProvider('setoresQueNaoRecebem')]
    public function test_transferir_para_setor_que_nao_recebe_e_recusado(SectorStatus $status, string $depois): void
    {
        $stale = Sector::factory()->create(['name' => 'Antigo', 'status' => $status]);
        $ticket = $this->ticket(TicketStatus::AGUARDANDO, $this->vendas);
        match ($depois) {
            'apagar' => Sector::query()->whereKey($stale->id)->delete(),
            'desativar' => Sector::query()->whereKey($stale->id)->update(['status' => SectorStatus::DESATIVADO]),
            default => null,
        };

        $this->assertFalse((new TransferTicket)($ticket, User::factory()->create(), $stale));
        $this->assertSame($this->vendas->id, $ticket->fresh()?->sector_id);
        $this->assertSame(0, $ticket->events()->count());
    }

    public function test_setor_para_receber_e_relido_com_for_share(): void
    {
        $active = Sector::factory()->create();
        $hidden = Sector::factory()->create(['status' => SectorStatus::FORA_DO_MENU]);
        $off = Sector::factory()->create(['status' => SectorStatus::DESATIVADO]);
        $gone = Sector::factory()->create();
        $gone->delete();

        DB::transaction(function () use ($active, $hidden, $off, $gone): void {
            DB::enableQueryLog();

            $this->assertSame($active->id, RoutingLocks::receivingSector($active->id)?->id);
            $this->assertTrue(collect(DB::getQueryLog())->contains(fn (array $q): bool => str_contains(strtolower($q['query']), 'for share')));
            $this->assertSame($hidden->id, RoutingLocks::receivingSector($hidden->id)?->id);
            $this->assertNull(RoutingLocks::receivingSector($off->id));
            $this->assertNull(RoutingLocks::receivingSector($gone->id));
            $this->assertNull(RoutingLocks::receivingSector(0));
        });
    }

    public function test_transferir_para_setor_fora_do_menu_e_aceito(): void
    {
        $hidden = Sector::factory()->create(['name' => 'Interno', 'status' => SectorStatus::FORA_DO_MENU]);
        $ticket = $this->ticket(TicketStatus::AGUARDANDO, $this->vendas);

        $this->assertTrue((new TransferTicket)($ticket, User::factory()->create(), $hidden));
        $this->assertSame($hidden->id, $ticket->sector_id);
    }

    public function test_transferir_avisa_a_tela_so_quando_moveu(): void
    {
        Event::fake([TicketUpdated::class]);
        $actor = User::factory()->create();
        $ticket = $this->ticket(TicketStatus::AGUARDANDO, $this->vendas);

        $this->assertTrue((new TransferTicket)($ticket, $actor, $this->financeiro));
        Event::assertDispatchedTimes(TicketUpdated::class, 1);

        $this->assertFalse((new TransferTicket)($ticket, $actor, $this->financeiro));
        Event::assertDispatchedTimes(TicketUpdated::class, 1);
    }

    public function test_transferir_nao_muda_nada_quando_ja_esta_no_destino_sem_dono_ou_encerrado(): void
    {
        $actor = User::factory()->create();
        $parked = $this->ticket(TicketStatus::AGUARDANDO, $this->vendas);
        $closed = $this->ticket(TicketStatus::ENCERRADO, $this->vendas);

        $this->assertFalse((new TransferTicket)($parked, $actor, $this->vendas));
        $this->assertFalse((new TransferTicket)($closed, $actor, $this->financeiro));
        $this->assertSame(0, $parked->events()->count() + $closed->events()->count());
    }

    public function test_transferir_ticket_sem_setor_grava_so_o_setor_de_destino(): void
    {
        $ticket = $this->ticket(TicketStatus::AGUARDANDO, null);

        $this->assertTrue((new TransferTicket)($ticket, User::factory()->create(), $this->vendas));

        $this->assertSame(['to_sector' => $this->vendas->id], Arr::except($ticket->events()->where('type', 'transferred')->sole()->payload, 'before'));
    }

    public function test_transferir_com_modelo_velho_grava_o_dono_e_o_setor_reais(): void
    {
        $loaded = $this->attendant($this->vendas);
        $real = $this->attendant($this->financeiro);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $loaded);
        Ticket::query()->whereKey($ticket->id)->update(['sector_id' => $this->financeiro->id, 'assigned_user_id' => $real->id]);
        $destino = Sector::factory()->create(['name' => 'Suporte']);

        $this->assertTrue((new TransferTicket)($ticket, $real, $destino));

        $this->assertSame(
            ['from_sector' => $this->financeiro->id, 'to_sector' => $destino->id, 'from_user' => $real->id],
            Arr::except($ticket->events()->where('type', 'transferred')->sole()->payload, 'before'),
        );
    }

    public function test_transferir_ticket_da_triagem_encerra_o_bot_com_evento_proprio(): void
    {
        $actor = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::PENDENTE, $this->vendas);
        $session = BotSession::factory()->create(['ticket_id' => $ticket->id, 'waiting' => 'menu', 'expires_at' => now()->addHour()]);

        $this->assertTrue((new TransferTicket)($ticket, $actor, $this->financeiro));

        $this->assertSame(BotSession::ABANDONED, $session->fresh()?->state);
        $this->assertNull($session->fresh()?->waiting);
        $this->assertNull($session->fresh()?->expires_at);
        $this->assertSame(1, $ticket->events()->where('type', 'bot_ended_by_team')->count());
    }

    public function test_transferir_ticket_pendente_sem_sessao_nao_grava_evento_do_bot(): void
    {
        $ticket = $this->ticket(TicketStatus::PENDENTE, $this->vendas);

        $this->assertTrue((new TransferTicket)($ticket, $this->attendant($this->vendas), $this->financeiro));

        $this->assertSame(0, $ticket->events()->where('type', 'bot_ended_by_team')->count());
    }

    public function test_trava_a_sessao_do_bot_antes_do_setor_e_do_ticket_na_mesma_ordem_da_automacao(): void
    {
        $ticket = $this->ticket(TicketStatus::PENDENTE, $this->vendas);
        BotSession::factory()->create(['ticket_id' => $ticket->id]);

        DB::enableQueryLog();
        $this->assertTrue((new TransferTicket)($ticket, $this->attendant($this->vendas), $this->financeiro));

        $locks = collect(DB::getQueryLog())->map(fn (array $q): string => strtolower($q['query']))
            ->filter(fn (string $q): bool => str_contains($q, 'for update') || str_contains($q, 'for share'))
            ->map(fn (string $q): string => match (true) {
                str_contains($q, 'from "bot_sessions"') && str_contains($q, 'for update') => 'sessao',
                str_contains($q, 'from "sectors"') && str_contains($q, 'for share') => 'setor',
                str_contains($q, 'from "tickets"') && str_contains($q, 'for update') => 'ticket',
                default => 'outro',
            })->values()->all();

        $this->assertSame(['sessao', 'setor', 'ticket'], array_slice($locks, 0, 3));
    }

    public function test_ticket_fora_do_pendente_nao_trava_a_sessao_do_bot(): void
    {
        $owner = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $owner);
        BotSession::factory()->create(['ticket_id' => $ticket->id]);

        DB::enableQueryLog();
        $this->assertTrue((new TransferTicket)($ticket, $owner, $this->financeiro));

        $this->assertFalse(collect(DB::getQueryLog())->contains(fn (array $q): bool => str_contains(strtolower($q['query']), 'from "bot_sessions"') && str_contains(strtolower($q['query']), 'for update')));
    }

    public function test_bot_transferindo_nao_grava_evento_da_equipe(): void
    {
        $ticket = $this->ticket(TicketStatus::PENDENTE, $this->vendas);
        BotSession::factory()->create(['ticket_id' => $ticket->id]);

        $this->assertTrue((new TransferTicket)($ticket, null, $this->financeiro, endBot: false));

        $this->assertSame(0, $ticket->events()->where('type', 'bot_ended_by_team')->count());
    }

    public function test_tomar_passa_o_ticket_para_quem_tomou(): void
    {
        Event::fake([TicketUpdated::class]);
        $colleague = $this->attendant($this->vendas);
        $me = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $colleague);

        $this->assertTrue((new TakeoverTicket)($ticket, $me, $colleague->id));

        $this->assertSame($me->id, $ticket->assigned_user_id);
        $this->assertSame(['from_user' => $colleague->id, 'to_user' => $me->id], $ticket->events()->where('type', 'taken_over')->sole()->payload);
        $this->assertSame($me->id, $ticket->events()->where('type', 'taken_over')->sole()->actor_user_id);
        Event::assertDispatchedTimes(TicketUpdated::class, 1);
    }

    public function test_dois_tomando_o_mesmo_ticket_so_o_primeiro_vence(): void
    {
        Event::fake([TicketUpdated::class]);
        $colleague = $this->attendant($this->vendas);
        [$a, $b] = [$this->attendant($this->vendas), $this->attendant($this->vendas)];
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $colleague);

        // Os dois viram o ticket com o colega como responsável.
        $this->assertTrue((new TakeoverTicket)($ticket, $a, $colleague->id));
        $this->assertFalse((new TakeoverTicket)(Ticket::findOrFail($ticket->id), $b, $colleague->id));

        $this->assertSame($a->id, $ticket->fresh()?->assigned_user_id);
        $this->assertSame(1, $ticket->events()->where('type', 'taken_over')->count());
        Event::assertDispatchedTimes(TicketUpdated::class, 1);
    }

    public function test_encerrar_grava_o_motivo(): void
    {
        $user = User::factory()->create();
        $manual = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $user);
        $auto = $this->ticket(TicketStatus::AGUARDANDO, $this->vendas);

        (new CloseTicket)($manual, $user);
        (new CloseTicket)($auto, $user, ClosedReason::INATIVIDADE);

        $this->assertSame(ClosedReason::MANUAL, $manual->closed_reason);
        $this->assertSame(['reason' => 'manual'], Arr::except($manual->events()->where('type', 'closed')->sole()->payload, 'before'));
        $this->assertSame(ClosedReason::INATIVIDADE, $auto->closed_reason);
    }
}
