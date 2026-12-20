<?php

namespace Tests\Feature\Bot;

use App\Actions\Inbox\HandOverTicket;
use App\Actions\Inbox\TransferTicket;
use App\Enums\TicketStatus;
use App\Models\BotSession;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Models\WorkflowVersion;
use App\Services\Bot\BotEngine;
use App\Services\Bot\LiveSessions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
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
        $this->assertSame(Sector::query()->where('name', 'Vendas')->value('id'), $expired->ticket()->first()?->sector_id, 'o silêncio leva ao setor padrão, não à fila geral');
        $this->assertSame(1, TicketEvent::query()->where('ticket_id', $expired->ticket_id)->where('type', 'bot_handoff')->count());
        $this->assertSame('timeout', TicketEvent::query()->where('ticket_id', $expired->ticket_id)->where('type', 'bot_handoff')->firstOrFail()->payload['reason']);
        $this->assertSame(BotSession::ACTIVE, $fresh->fresh()?->state);
        $this->assertSame(TicketStatus::PENDENTE, $fresh->ticket()->first()?->status);
    }

    /** A primeira execução morreu antes de o bot chegar a um bloco que espera (job estourou o tempo): o cliente não fica preso no Início. */
    public function test_sessao_que_parou_antes_de_esperar_tambem_vence(): void
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatus::PENDENTE, 'channel_id' => $this->channel->id]);
        $session = app(LiveSessions::class)->start(app(BotEngine::class), $ticket, WorkflowVersion::factory()->create())?->session;

        $this->travel(11)->minutes();
        $this->artisan('app:expire-bot-sessions')->assertSuccessful();

        $this->assertSame(BotSession::TRANSFERRED, $session?->fresh()?->state);
        $this->assertSame(TicketStatus::AGUARDANDO, $ticket->fresh()?->status);
    }

    /** Uma sessão que falha ao ir para a fila (registro sumido, erro de banco) não segura as outras a cada minuto. */
    public function test_falha_numa_sessao_nao_trava_as_seguintes(): void
    {
        $primeira = $this->botSession('-2 minutes');
        $segunda = $this->botSession('-1 minute');
        $this->mock(BotEngine::class, function ($mock) use ($primeira, $segunda): void {
            $mock->shouldReceive('handoff')->once()->withArgs(fn (BotSession $s): bool => $s->id === $primeira->id)->andThrow(new RuntimeException('falhou'));
            $mock->shouldReceive('handoff')->once()->withArgs(fn (BotSession $s): bool => $s->id === $segunda->id);
        });

        $this->artisan('app:expire-bot-sessions')->assertSuccessful();
    }

    /** O job do bot está processando uma resposta do cliente agora: a varredura não passa por cima, e pega a sessão na próxima rodada. */
    public function test_sessao_com_o_ticket_travado_pelo_bot_fica_para_a_proxima_rodada(): void
    {
        $session = $this->botSession('-1 minute');
        $lock = Cache::lock('bot-ticket-'.$session->ticket_id, 120);
        $this->assertTrue($lock->get());

        $this->artisan('app:expire-bot-sessions')->expectsOutput('Sessões encaminhadas por silêncio: 0')->assertSuccessful();

        $this->assertSame(BotSession::ACTIVE, $session->fresh()?->state);
        $this->assertSame(0, TicketEvent::query()->where('ticket_id', $session->ticket_id)->where('type', 'bot_handoff')->count());

        $lock->release();
        $this->artisan('app:expire-bot-sessions')->assertSuccessful();

        $this->assertSame(BotSession::TRANSFERRED, $session->fresh()?->state);
    }

    /** Ticket 31: assumido pelo painel antes de o cliente escolher o setor; o prazo do menu não pode tirá-lo de quem assumiu. */
    public function test_sessao_vencida_de_ticket_que_ja_saiu_do_pendente_nao_mexe_no_ticket(): void
    {
        $support = Sector::factory()->create(['name' => 'Suporte', 'menu_order' => 2]);
        $agent = User::factory()->create();
        $agent->sectors()->attach($support);
        $supervisor = User::factory()->supervisor()->create();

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

    public function test_conta_as_encaminhadas_e_solta_a_trava_de_cada_uma(): void
    {
        $um = $this->botSession('-2 minutes');
        $dois = $this->botSession('-1 minute');

        $this->artisan('app:expire-bot-sessions')->expectsOutputToContain('silêncio: 2')->assertSuccessful();

        foreach ([$um, $dois] as $session) {
            $lock = Cache::lock('bot-ticket-'.$session->ticket_id, 5);
            $this->assertTrue($lock->get(), 'a trava ficou presa');
            $lock->release();
        }
    }

    public function test_sessao_que_falha_e_reportada_e_solta_a_trava_e_nao_conta(): void
    {
        Exceptions::fake();
        $session = $this->botSession('-1 minute');
        $this->mock(BotEngine::class)->shouldReceive('handoff')->once()->andThrow(new RuntimeException('falhou'));

        $this->artisan('app:expire-bot-sessions')->expectsOutputToContain('silêncio: 0')->assertSuccessful();

        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'falhou');
        $lock = Cache::lock('bot-ticket-'.$session->ticket_id, 5);
        $this->assertTrue($lock->get(), 'a trava ficou presa');
        $lock->release();
    }
}
