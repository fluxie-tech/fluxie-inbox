<?php

namespace Tests\Feature\Bot;

use App\Actions\Inbox\HandOverTicket;
use App\Actions\Inbox\TransferTicket;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\BotSession;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Models\WorkflowVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ExpireSessionsTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->channel = Channel::factory()->create();
        Sector::factory()->create(['name' => 'Vendas', 'menu_order' => 1]);
    }

    private function botSession(string $expires): BotSession
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatus::PENDENTE, 'channel_id' => $this->channel->id]);

        return BotSession::factory()->create([
            'ticket_id' => $ticket->id,
            'workflow_version_id' => WorkflowVersion::factory()->create()->id,
            'waiting' => 'menu',
            'expires_at' => now()->modify($expires),
        ]);
    }

    public function test_sessao_vencida_vai_a_fila_padrao_por_timeout_e_so_uma_vez(): void
    {
        $expired = $this->botSession('-1 minute');
        $fresh = $this->botSession('+5 minutes');

        $this->artisan('app:expire-bot-sessions')->assertSuccessful();
        $this->artisan('app:expire-bot-sessions')->assertSuccessful();

        $this->assertSame(BotSession::TRANSFERRED, $expired->fresh()?->state);
        $this->assertSame(TicketStatus::AGUARDANDO, $expired->ticket()->first()?->status);
        $this->assertSame(1, TicketEvent::query()->where('ticket_id', $expired->ticket_id)->where('type', 'bot_handoff')->count());
        $this->assertSame('timeout', TicketEvent::query()->where('ticket_id', $expired->ticket_id)->where('type', 'bot_handoff')->firstOrFail()->payload['reason']);
        $this->assertSame(BotSession::ACTIVE, $fresh->fresh()?->state);
        $this->assertSame(TicketStatus::PENDENTE, $fresh->ticket()->first()?->status);
    }

    /** Ticket 31: assumido pelo painel antes de o cliente escolher o setor; o prazo do menu não pode tirá-lo de quem assumiu. */
    public function test_sessao_vencida_de_ticket_que_ja_saiu_do_pendente_nao_mexe_no_ticket(): void
    {
        $support = Sector::factory()->create(['name' => 'Suporte', 'menu_order' => 2]);
        $agent = User::factory()->create();
        $agent->sectors()->attach($support);
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);

        // `endBot: false` com ator humano só exercita a guarda do `exclusive()`; o painel encerra a sessão na hora.
        $reassigned = $this->botSession('-1 minute');
        (new TransferTicket)($reassigned->ticket()->firstOrFail(), $agent, $support, endBot: false);
        (new HandOverTicket)($reassigned->ticket()->firstOrFail(), $supervisor, null, $agent);

        $queued = $this->botSession('-1 minute');
        (new TransferTicket)($queued->ticket()->firstOrFail(), $agent, $support, endBot: false);

        $this->artisan('app:expire-bot-sessions')->assertSuccessful();

        foreach ([$reassigned, $queued] as $session) {
            $this->assertSame(BotSession::ABANDONED, $session->fresh()?->state);
            $this->assertSame($support->id, $session->ticket()->first()?->sector_id);
            $this->assertSame(0, TicketEvent::query()->where('ticket_id', $session->ticket_id)->where('type', 'bot_handoff')->count());
            $this->assertSame(0, Message::query()->where('ticket_id', $session->ticket_id)->count());
        }

        $ticket = $reassigned->ticket()->firstOrFail();
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->status);
        $this->assertSame($agent->id, $ticket->assigned_user_id);
        $this->assertSame(TicketStatus::AGUARDANDO, $queued->ticket()->first()?->status);
    }
}
