<?php

namespace Tests\Feature\Inbox;

use App\Actions\Inbox\HandOverTicket;
use App\Enums\SectorStatus;
use App\Enums\TicketStatus;
use App\Events\TicketQueued;
use App\Events\TicketUpdated;
use App\Models\BotSession;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketAssigned;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_map;
use function array_slice;
use function str_contains;
use function strtolower;

class HandOverTicketTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    private Sector $vendas;

    private Sector $financeiro;

    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->create();
        $this->vendas = Sector::factory()->create(['name' => 'Vendas']);
        $this->financeiro = Sector::factory()->create(['name' => 'Financeiro']);
        $this->supervisor = User::factory()->supervisor()->create();
    }

    private function attendant(Sector ...$sectors): User
    {
        $user = User::factory()->create();
        $user->sectors()->attach(array_map(fn (Sector $s): int => $s->id, $sectors));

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

    public function test_mesmo_setor_troca_o_responsavel_e_grava_reassigned_com_nota(): void
    {
        $before = $this->attendant($this->vendas);
        $after = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $before);

        $this->assertTrue((new HandOverTicket)($ticket, $this->supervisor, null, $after, 'cliente VIP'));

        $this->assertSame($after->id, $ticket->assigned_user_id);
        $this->assertSame($this->vendas->id, $ticket->sector_id);
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->status);
        $this->assertSame(['from_user' => $before->id, 'to_user' => $after->id, 'note' => 'cliente VIP'], Arr::except($ticket->events()->where('type', 'reassigned')->sole()->payload, 'before'));
        $this->assertSame(0, $ticket->events()->where('type', 'transferred')->count());
    }

    public function test_outro_setor_com_pessoa_muda_setor_e_dono_numa_acao_e_grava_um_transferred(): void
    {
        Notification::fake();
        Event::fake([TicketUpdated::class, TicketQueued::class]);
        $before = $this->attendant($this->vendas);
        $person = $this->attendant($this->financeiro);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $before);

        $this->assertTrue((new HandOverTicket)($ticket, $this->supervisor, $this->financeiro, $person, '  boleto  '));

        $this->assertSame($this->financeiro->id, $ticket->sector_id);
        $this->assertSame($person->id, $ticket->assigned_user_id);
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->status);
        $this->assertSame(1, $ticket->events()->count());
        $this->assertSame([
            'from_sector' => $this->vendas->id,
            'to_sector' => $this->financeiro->id,
            'from_user' => $before->id,
            'to_user' => $person->id,
            'note' => 'boleto',
        ], Arr::except($ticket->events()->where('type', 'transferred')->sole()->payload, 'before'));
        Notification::assertSentTo($person, TicketAssigned::class);
        Event::assertDispatchedTimes(TicketQueued::class, 0);
        Event::assertDispatchedTimes(TicketUpdated::class, 1);
    }

    public function test_outro_setor_mantendo_o_mesmo_responsavel_nao_avisa_ninguem(): void
    {
        Notification::fake();
        $owner = $this->attendant($this->vendas, $this->financeiro);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $owner);

        $this->assertTrue((new HandOverTicket)($ticket, $this->supervisor, $this->financeiro, $owner));

        $this->assertSame($this->financeiro->id, $ticket->sector_id);
        $this->assertSame($owner->id, $ticket->assigned_user_id);
        Notification::assertNothingSent();
    }

    public function test_triagem_para_pessoa_comeca_o_relogio_e_abandona_a_sessao_do_bot(): void
    {
        $person = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::PENDENTE, $this->vendas);
        $ticket->forceFill(['waiting_since' => null, 'sla_due_at' => now()->addHour()])->save();
        $session = BotSession::factory()->create(['ticket_id' => $ticket->id, 'state' => BotSession::ACTIVE, 'waiting' => 'menu', 'expires_at' => now()->addHour()]);

        $this->assertTrue((new HandOverTicket)($ticket, $this->supervisor, null, $person));

        $this->assertNotNull($ticket->waiting_since);
        $this->assertNull($ticket->sla_due_at);
        $this->assertSame(BotSession::ABANDONED, $session->fresh()?->state);
        $this->assertNull($session->fresh()?->waiting);
        $this->assertNull($session->fresh()?->expires_at);
        $this->assertSame(1, $ticket->events()->where('type', 'bot_ended_by_team')->count());
        $this->assertFalse(BotSession::query()->active()->where('ticket_id', $ticket->id)->exists());
    }

    public function test_recusa_pessoa_inativa_de_outro_setor_e_o_mesmo_responsavel_no_mesmo_setor(): void
    {
        $owner = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $owner);
        $inactive = $this->attendant($this->vendas);
        $inactive->forceFill(['active' => false])->save();

        $this->assertFalse((new HandOverTicket)($ticket, $this->supervisor, null, $inactive));
        $this->assertFalse((new HandOverTicket)($ticket, $this->supervisor, null, $this->attendant($this->financeiro)));
        $this->assertFalse((new HandOverTicket)($ticket, $this->supervisor, null, $owner));
        $this->assertSame($owner->id, $ticket->fresh()?->assigned_user_id);
        $this->assertSame(0, $ticket->events()->count());
    }

    public function test_pessoa_que_nao_atende_o_setor_de_destino_e_recusada_mesmo_atendendo_o_atual(): void
    {
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $this->attendant($this->vendas));
        $onlyVendas = $this->attendant($this->vendas);

        $this->assertFalse((new HandOverTicket)($ticket, $this->supervisor, $this->financeiro, $onlyVendas));

        $this->assertSame($this->vendas->id, $ticket->fresh()?->sector_id);
        $this->assertSame(0, $ticket->events()->count());
    }

    public function test_ticket_fora_da_triagem_nao_mexe_na_sessao_do_bot(): void
    {
        $person = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $this->attendant($this->vendas));
        $session = BotSession::factory()->create(['ticket_id' => $ticket->id, 'state' => BotSession::ACTIVE, 'waiting' => 'menu', 'expires_at' => now()->addHour()]);

        $this->assertTrue((new HandOverTicket)($ticket, $this->supervisor, null, $person));

        $this->assertSame(BotSession::ACTIVE, $session->fresh()?->state);
        $this->assertSame(0, $ticket->events()->where('type', 'bot_ended_by_team')->count());
    }

    public function test_setor_desativado_depois_de_carregado_e_recusado(): void
    {
        $stale = Sector::factory()->create(['name' => 'Antigo']);
        $person = $this->attendant($stale);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $this->attendant($this->vendas));
        Sector::query()->whereKey($stale->id)->update(['status' => SectorStatus::DESATIVADO]);

        $this->assertFalse((new HandOverTicket)($ticket, $this->supervisor, $stale, $person));

        $fresh = $ticket->fresh();
        $this->assertSame($this->vendas->id, $fresh?->sector_id);
        $this->assertNotSame($person->id, $fresh->assigned_user_id);
        $this->assertSame(0, $ticket->events()->count());
    }

    public function test_supervisor_de_fora_do_setor_pode_receber(): void
    {
        $ticket = $this->ticket(TicketStatus::AGUARDANDO, $this->vendas);

        $this->assertTrue((new HandOverTicket)($ticket, $this->attendant($this->vendas), $this->financeiro, $this->supervisor));

        $this->assertSame($this->supervisor->id, $ticket->assigned_user_id);
        $this->assertSame($this->financeiro->id, $ticket->sector_id);
    }

    public function test_trava_a_sessao_do_bot_antes_do_setor_e_do_ticket_na_mesma_ordem_da_automacao(): void
    {
        $person = $this->attendant($this->financeiro);
        $ticket = $this->ticket(TicketStatus::PENDENTE, $this->vendas);
        BotSession::factory()->create(['ticket_id' => $ticket->id, 'state' => BotSession::ACTIVE, 'waiting' => 'menu', 'expires_at' => now()->addHour()]);

        DB::enableQueryLog();
        $this->assertTrue((new HandOverTicket)($ticket, $this->supervisor, $this->financeiro, $person));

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

    public function test_ticket_aguardando_nao_trava_a_sessao_do_bot(): void
    {
        $person = $this->attendant($this->financeiro);
        $ticket = $this->ticket(TicketStatus::AGUARDANDO, $this->vendas);
        BotSession::factory()->create(['ticket_id' => $ticket->id]);

        DB::enableQueryLog();
        $this->assertTrue((new HandOverTicket)($ticket, $this->supervisor, $this->financeiro, $person));

        $this->assertFalse(collect(DB::getQueryLog())->contains(fn (array $q): bool => str_contains(strtolower($q['query']), 'from "bot_sessions"') && str_contains(strtolower($q['query']), 'for update')));
    }

    public function test_modelo_velho_com_setor_que_a_pessoa_nao_atende_mais_e_recusado_no_caminho_que_mantem_o_setor(): void
    {
        $person = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $this->attendant($this->vendas));
        Ticket::query()->whereKey($ticket->id)->update(['sector_id' => $this->financeiro->id]);

        $this->assertFalse((new HandOverTicket)($ticket, $this->supervisor, null, $person));
        $this->assertSame(0, $ticket->events()->count());
    }

    public function test_modelo_velho_com_setor_que_a_pessoa_atende_agora_e_aceito_no_caminho_que_mantem_o_setor(): void
    {
        $person = $this->attendant($this->financeiro);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $this->attendant($this->vendas));
        Ticket::query()->whereKey($ticket->id)->update(['sector_id' => $this->financeiro->id]);

        $this->assertTrue((new HandOverTicket)($ticket, $this->supervisor, null, $person));

        $this->assertSame($person->id, $ticket->assigned_user_id);
    }

    public function test_modelo_velho_usa_o_responsavel_real_do_banco_no_evento(): void
    {
        $loaded = $this->attendant($this->vendas);
        $real = $this->attendant($this->vendas);
        $person = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $loaded);
        Ticket::query()->whereKey($ticket->id)->update(['assigned_user_id' => $real->id]);

        $this->assertTrue((new HandOverTicket)($ticket, $this->supervisor, null, $person));

        $this->assertSame(['from_user' => $real->id, 'to_user' => $person->id], Arr::except($ticket->events()->where('type', 'reassigned')->sole()->payload, 'before'));
    }

    public function test_modelo_velho_nao_avisa_quando_a_pessoa_ja_era_a_responsavel_no_banco(): void
    {
        Notification::fake();
        $person = $this->attendant($this->vendas, $this->financeiro);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $this->attendant($this->vendas));
        Ticket::query()->whereKey($ticket->id)->update(['assigned_user_id' => $person->id]);

        $this->assertTrue((new HandOverTicket)($ticket, $this->supervisor, $this->financeiro, $person));

        $this->assertSame($person->id, $ticket->events()->where('type', 'transferred')->sole()->payload['from_user']);
        Notification::assertNothingSent();
    }

    public function test_ticket_encerrado_e_recusado_sem_evento(): void
    {
        $person = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::ENCERRADO, $this->vendas);

        $this->assertFalse((new HandOverTicket)($ticket, $this->supervisor, null, $person));

        $this->assertSame(0, $ticket->events()->count());
        $this->assertSame(TicketStatus::ENCERRADO, $ticket->fresh()?->status);
    }

    /** @return array<string, array{string, ?string}> */
    public static function notasDeEntrega(): array
    {
        return ['"0" segue gravada' => ['0', '0'], 'só espaços fica fora do payload' => ['   ', null]];
    }

    #[DataProvider('notasDeEntrega')]
    public function test_nota_da_entrega_so_some_quando_e_vazia(string $note, ?string $gravada): void
    {
        $before = $this->attendant($this->vendas);
        $after = $this->attendant($this->vendas);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->vendas, $before);

        $this->assertTrue((new HandOverTicket)($ticket, $this->supervisor, null, $after, $note));

        $this->assertSame(
            ['from_user' => $before->id, 'to_user' => $after->id] + ($gravada === null ? [] : ['note' => $gravada]),
            Arr::except($ticket->events()->where('type', 'reassigned')->sole()->payload, 'before'),
        );
    }
}
