<?php

namespace Tests\Feature\Contacts;

use App\Enums\TicketStatus;
use App\Models\BotSession;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\WorkflowVersion;
use App\Services\Bot\BotEngine;
use App\Services\Bot\BotEntry;
use App\Services\Bot\LiveSessions;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Ordem das travas do início do bot e da resposta pelo celular (sessão, contato, ticket), com duas conexões ao Postgres. */
class BotStartLockOrderTest extends TestCase
{
    use DatabaseTruncation;

    /** @var list<string> */
    protected $exceptTables = ['close_reasons'];

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();
        DB::purge('pgsql_b');

        parent::tearDown();
    }

    public function test_resposta_pelo_celular_espera_a_sessao_do_bot_antes_do_ticket(): void
    {
        $ticket = Ticket::factory()->for(Channel::factory())->create(['status' => TicketStatus::PENDENTE]);
        $session = BotSession::factory()->create(['ticket_id' => $ticket->id]);

        $this->assertWaitsOnBotSessions($session, $ticket, fn () => app(BotEntry::class)->humanTookOver($ticket));
    }

    /** Contato e depois ticket (a ordem da fusão): com o ticket preso pela fusão, o início do bot espera nele. */
    public function test_inicio_do_bot_espera_o_ticket(): void
    {
        $ticket = Ticket::factory()->for(Channel::factory())->create(['status' => TicketStatus::PENDENTE]);
        $version = WorkflowVersion::factory()->create();

        config(['database.connections.pgsql_b' => config('database.connections.pgsql')]);
        $merge = DB::connection('pgsql_b');
        $merge->beginTransaction();
        $merge->table('tickets')->where('id', $ticket->id)->lock('for update')->first();

        try {
            DB::transaction(function () use ($ticket, $version): void {
                DB::statement("set local lock_timeout = '300ms'");
                app(LiveSessions::class)->start(app(BotEngine::class), $ticket, $version);
            });
            $this->fail('O início devia esperar o ticket.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('"tickets"', $e->getMessage());
        } finally {
            $merge->rollBack();
        }

        $this->assertSame(0, BotSession::query()->count());
    }

    /** O início trava o contato antes do ticket: com o contato preso pela fusão, ele espera nele. */
    public function test_inicio_do_bot_espera_o_contato(): void
    {
        $ticket = Ticket::factory()->for(Channel::factory())->create(['status' => TicketStatus::PENDENTE]);
        $version = WorkflowVersion::factory()->create();

        config(['database.connections.pgsql_b' => config('database.connections.pgsql')]);
        $merge = DB::connection('pgsql_b');
        $merge->beginTransaction();
        $merge->table('contacts')->where('id', $ticket->contact_id)->lock('for update')->first();

        try {
            DB::transaction(function () use ($ticket, $version): void {
                DB::statement("set local lock_timeout = '300ms'");
                app(LiveSessions::class)->start(app(BotEngine::class), $ticket, $version);
            });
            $this->fail('O início devia esperar o contato.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('"contacts"', $e->getMessage());
        } finally {
            $merge->rollBack();
        }

        $this->assertSame(0, BotSession::query()->count());
    }

    private function assertWaitsOnBotSessions(BotSession $session, Ticket $ticket, Closure $action): void
    {
        config(['database.connections.pgsql_b' => config('database.connections.pgsql')]);
        $bot = DB::connection('pgsql_b');
        $bot->beginTransaction();
        $bot->table('bot_sessions')->where('id', $session->id)->lock('for update')->first();
        $bot->table('tickets')->where('id', $ticket->id)->lock('for update')->first();

        try {
            DB::transaction(function () use ($action): void {
                DB::statement("set local lock_timeout = '300ms'");
                $action();
            });
            $this->fail('Devia esperar o bot.');
        } catch (QueryException $e) {
            // O Postgres só diz a tabela no texto da mensagem (o SQLSTATE 55P03 é o mesmo para todas).
            $this->assertStringContainsString('bot_sessions', $e->getMessage());
        } finally {
            $bot->rollBack();
        }
    }
}
