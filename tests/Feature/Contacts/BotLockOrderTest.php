<?php

namespace Tests\Feature\Contacts;

use App\Actions\Inbox\CloseTicket;
use App\Models\BotSession;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Services\AutoClose\AutoCloseClock;
use App\Services\AutoClose\AutoCloseDecision;
use App\Services\Inbox\MergeLidContact;
use App\Settings\AutoCloseSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Ordem das travas (sessão do bot, contato, ticket), com duas conexões ao Postgres: quem espera a sessão não pode já ter pegado o resto. */
class BotLockOrderTest extends TestCase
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

    /** Ordem do bot: sessão, contato, ticket. Com a sessão e o contato do lid presos, a fusão tem que esperar na sessão (não no contato). */
    public function test_a_fusao_espera_a_sessao_do_bot_antes_do_contato(): void
    {
        $phone = Contact::factory()->create();
        $lid = Contact::factory()->create(['wa_id' => null, 'lid' => '123@lid']);
        $ticket = Ticket::factory()->for(Channel::factory())->create(['contact_id' => $lid->id]);
        $session = BotSession::factory()->create(['ticket_id' => $ticket->id]);

        config(['database.connections.pgsql_b' => config('database.connections.pgsql')]);
        $bot = DB::connection('pgsql_b');
        $bot->beginTransaction();
        $bot->table('bot_sessions')->where('id', $session->id)->lock('for update')->first();
        $bot->table('contacts')->where('id', $lid->id)->lock('for no key update')->first();

        try {
            DB::transaction(function () use ($phone, $lid): void {
                DB::statement("set local lock_timeout = '300ms'");
                (new MergeLidContact)($phone, $lid);
            });
            $this->fail('A fusão devia esperar o bot.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('bot_sessions', $e->getMessage());
        } finally {
            $bot->rollBack();
        }
    }

    /** O ticket do lid vai para o telefone: a fusão espera quem está abrindo ticket do telefone no mesmo canal (ingestão, Nova conversa). */
    public function test_a_fusao_espera_a_abertura_de_ticket_do_telefone_no_canal(): void
    {
        $phone = Contact::factory()->create();
        $lid = Contact::factory()->create(['wa_id' => null, 'lid' => '123@lid']);
        $ticket = Ticket::factory()->for(Channel::factory())->create(['contact_id' => $lid->id]);

        config(['database.connections.pgsql_b' => config('database.connections.pgsql')]);
        $other = DB::connection('pgsql_b');
        $other->beginTransaction();
        $other->select('select pg_advisory_xact_lock(hashtext(?))', ['ticket:'.$phone->id.':'.$ticket->channel_id]);

        try {
            DB::transaction(function () use ($phone, $lid): void {
                DB::statement("set local lock_timeout = '300ms'");
                (new MergeLidContact)($phone, $lid);
            });
            $this->fail('A fusão devia esperar a abertura do ticket.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('pg_advisory_xact_lock', $e->getMessage());
        } finally {
            $other->rollBack();
        }
    }

    /** Ordem do bot: sessão antes do ticket. Com a sessão e o ticket presos, o encerramento espera na sessão. */
    public function test_encerrar_espera_a_sessao_do_bot_antes_do_ticket(): void
    {
        $ticket = Ticket::factory()->for(Channel::factory())->create();
        $session = BotSession::factory()->create(['ticket_id' => $ticket->id]);

        $this->assertWaitsOnBotSessions($session, $ticket, fn () => (new CloseTicket)($ticket, null));
    }

    public function test_o_encerramento_automatico_espera_a_sessao_do_bot_antes_do_ticket(): void
    {
        $ticket = Ticket::factory()->for(Channel::factory())->create();
        $session = BotSession::factory()->create(['ticket_id' => $ticket->id]);
        $decision = app(AutoCloseDecision::class);

        $this->assertWaitsOnBotSessions($session, $ticket, fn () => $decision($ticket->id, new AutoCloseClock, new AutoCloseSnapshot(true, 60, false, '', 60, false, '', false), CarbonImmutable::now(), true, true));
    }

    private function assertWaitsOnBotSessions(BotSession $session, Ticket $ticket, \Closure $action): void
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
