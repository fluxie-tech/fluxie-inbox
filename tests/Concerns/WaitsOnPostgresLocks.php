<?php

namespace Tests\Concerns;

use App\Models\BotSession;
use App\Models\Ticket;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;

/**
 * Testes de ordem das travas com duas conexões ao Postgres: a segunda (`pgsql_b`) segura as travas numa transação aberta e a
 * conexão do teste tem que esperar nelas. Sem `RefreshDatabase`: a transação do teste esconderia as linhas da outra conexão.
 */
trait WaitsOnPostgresLocks
{
    use DatabaseTruncation;

    /**
     * Os motivos de encerramento vêm da migração: truncar apagaria os dados de base que os outros testes do mesmo banco usam.
     *
     * @var list<string>
     */
    protected $exceptTables = ['close_reasons'];

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();
        DB::purge('pgsql_b');

        parent::tearDown();
    }

    /** A outra conexão, já numa transação: o teste pega as travas por ela e entrega a `assertWaitsOn`. */
    protected function blockingConnection(): Connection
    {
        config(['database.connections.pgsql_b' => config('database.connections.pgsql')]);
        $blocker = DB::connection('pgsql_b');
        $blocker->beginTransaction();

        return $blocker;
    }

    /**
     * Roda `$action` na conexão do teste com as travas de `$blocker` presas: ela tem que estourar o lock_timeout. O Postgres só diz a
     * tabela (ou a função, no caso das travas de aviso) no texto da mensagem, porque o SQLSTATE 55P03 é o mesmo para todas.
     */
    protected function assertWaitsOn(Connection $blocker, string $lockName, Closure $action, string $failure): void
    {
        try {
            DB::transaction(function () use ($action): void {
                DB::statement("set local lock_timeout = '300ms'");
                $action();
            });
            $this->fail($failure);
        } catch (QueryException $e) {
            $this->assertStringContainsString($lockName, $e->getMessage());
        } finally {
            $blocker->rollBack();
        }
    }

    /** Ordem do bot: sessão antes do ticket. Com a sessão e o ticket presos, a ação espera na sessão. */
    protected function assertWaitsOnBotSessions(BotSession $session, Ticket $ticket, Closure $action): void
    {
        $bot = $this->blockingConnection();
        $bot->table('bot_sessions')->where('id', $session->id)->lock('for update')->first();
        $bot->table('tickets')->where('id', $ticket->id)->lock('for update')->first();

        $this->assertWaitsOn($bot, 'bot_sessions', $action, 'Devia esperar o bot.');
    }
}
