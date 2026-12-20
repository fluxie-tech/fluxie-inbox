<?php

namespace Tests\Feature\Inbox;

use App\Actions\Inbox\HandOverTicket;
use App\Actions\Inbox\TransferTicket;
use App\Enums\TicketStatus;
use App\Events\TicketQueued;
use App\Models\BotSession;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Models\WorkflowVersion;
use App\Notifications\TicketAssigned;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function str_contains;
use function str_starts_with;

/**
 * O Postgres pode abortar a transação por deadlock com o bot; a ação repete. O Laravel só repete na transação mais externa,
 * por isso sem RefreshDatabase (a transação do teste viraria a externa e a repetição não agiria).
 */
class TransferDeadlockRetryTest extends TestCase
{
    use DatabaseTruncation;

    /** Os motivos de encerramento vêm da migração: truncar apagaria os dados de base que os outros testes do mesmo banco usam. */
    protected $exceptTables = ['close_reasons'];

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();

        parent::tearDown();
    }

    /** Ticket pendente com sessão ativa do bot; o deadlock é forçado na primeira escrita em `bot_sessions` (o abandono pela equipe). */
    private function pendingTicket(Sector $sector): Ticket
    {
        $ticket = Ticket::factory()->for(Channel::factory())->create(['status' => TicketStatus::PENDENTE, 'sector_id' => $sector->id]);
        BotSession::factory()->create(['ticket_id' => $ticket->id, 'workflow_version_id' => WorkflowVersion::factory()->create()->id]);

        return $ticket;
    }

    private function deadlockOnFirstBotSessionUpdate(int $times = 1): void
    {
        $thrown = 0;

        DB::beforeExecuting(function (string $query, array $bindings) use (&$thrown, $times): void {
            if ($thrown >= $times || ! str_starts_with($query, 'update "bot_sessions"')) {
                return;
            }

            $thrown++;

            throw new QueryException('pgsql', $query, $bindings, new PDOException('SQLSTATE[40P01]: Deadlock detected: 7 ERROR:  deadlock detected'));
        });
    }

    /** @return array<string, array{string}> */
    public static function acoes(): array
    {
        return ['transferir' => ['transferir'], 'entregar' => ['entregar']];
    }

    private function runAction(string $action, Ticket $ticket): bool
    {
        $sector = $ticket->sector()->firstOrFail();
        if ($action === 'transferir') {
            return (new TransferTicket)($ticket, null, Sector::factory()->create());
        }

        $person = User::factory()->create();
        $person->sectors()->attach($sector);

        return (new HandOverTicket)($ticket, User::factory()->supervisor()->create(), null, $person);
    }

    #[DataProvider('acoes')]
    public function test_com_deadlock_nas_duas_primeiras_tentativas_a_terceira_vale(string $action): void
    {
        Event::fake([TicketQueued::class]);
        Notification::fake();
        User::factory()->supervisor()->create();
        $this->deadlockOnFirstBotSessionUpdate(2);

        $this->assertTrue($this->runAction($action, $this->pendingTicket(Sector::factory()->create())));
    }

    #[DataProvider('acoes')]
    public function test_com_deadlock_nas_tres_tentativas_a_excecao_sobe(string $action): void
    {
        Event::fake([TicketQueued::class]);
        Notification::fake();
        User::factory()->supervisor()->create();
        $this->deadlockOnFirstBotSessionUpdate(3);
        $ticket = $this->pendingTicket(Sector::factory()->create());

        $this->expectException(QueryException::class);

        $this->runAction($action, $ticket);
    }

    public function test_transferir_repete_a_transacao_no_deadlock(): void
    {
        Event::fake([TicketQueued::class]);
        $sector = Sector::factory()->create();
        $target = Sector::factory()->create();
        User::factory()->supervisor()->create();
        $ticket = $this->pendingTicket($sector);
        $this->deadlockOnFirstBotSessionUpdate();

        $moved = (new TransferTicket)($ticket, null, $target);

        $this->assertTrue($moved);
        $this->assertSame(1, TicketEvent::query()->where('ticket_id', $ticket->id)->where('type', 'transferred')->count());
        $this->assertSame(1, TicketEvent::query()->where('ticket_id', $ticket->id)->where('type', 'bot_ended_by_team')->count());
        Event::assertDispatchedTimes(TicketQueued::class, 1);
    }

    public function test_transferir_trava_a_sessao_do_bot_de_novo_quando_o_deadlock_vem_depois_do_refresh(): void
    {
        Event::fake([TicketQueued::class]);
        $sector = Sector::factory()->create();
        $target = Sector::factory()->create();
        User::factory()->supervisor()->create();
        $ticket = $this->pendingTicket($sector);
        $thrown = false;
        $locks = 0;

        DB::beforeExecuting(function (string $query, array $bindings) use (&$thrown, &$locks): void {
            if (str_contains($query, 'from "bot_sessions"') && str_contains($query, 'for update')) {
                $locks++;
            }

            // A consulta dos destinatários do alerta de fila roda depois do refresh() do ticket.
            if (! $thrown && str_contains($query, 'from "users"')) {
                $thrown = true;

                throw new QueryException('pgsql', $query, $bindings, new PDOException('SQLSTATE[40P01]: Deadlock detected: 7 ERROR:  deadlock detected'));
            }
        });

        $moved = (new TransferTicket)($ticket, null, $target);

        $this->assertTrue($thrown);
        $this->assertTrue($moved);
        $this->assertSame(2, $locks);
    }

    public function test_entregar_repete_a_transacao_no_deadlock(): void
    {
        Notification::fake();
        $sector = Sector::factory()->create();
        $actor = User::factory()->supervisor()->create();
        $person = User::factory()->create();
        $person->sectors()->attach($sector);
        $ticket = $this->pendingTicket($sector);
        $this->deadlockOnFirstBotSessionUpdate();

        $changed = (new HandOverTicket)($ticket, $actor, null, $person);

        $this->assertTrue($changed);
        $this->assertSame(1, TicketEvent::query()->where('ticket_id', $ticket->id)->where('type', 'reassigned')->count());
        $this->assertSame(1, TicketEvent::query()->where('ticket_id', $ticket->id)->where('type', 'bot_ended_by_team')->count());
        Notification::assertSentToTimes($person, TicketAssigned::class, 1);
    }

    public function test_entregar_trava_a_sessao_do_bot_de_novo_quando_o_deadlock_vem_depois_do_refresh(): void
    {
        $sector = Sector::factory()->create();
        $actor = User::factory()->supervisor()->create();
        $person = User::factory()->create();
        $person->sectors()->attach($sector);
        $ticket = $this->pendingTicket($sector);
        $thrown = false;
        $locks = 0;

        DB::beforeExecuting(function (string $query, array $bindings) use (&$thrown, &$locks): void {
            if (str_contains($query, 'from "bot_sessions"') && str_contains($query, 'for update')) {
                $locks++;
            }

            // O aviso de atribuição grava a notificação depois do refresh() do ticket.
            if (! $thrown && str_starts_with($query, 'insert into "notifications"')) {
                $thrown = true;

                throw new QueryException('pgsql', $query, $bindings, new PDOException('SQLSTATE[40P01]: Deadlock detected: 7 ERROR:  deadlock detected'));
            }
        });

        $changed = (new HandOverTicket)($ticket, $actor, null, $person);

        $this->assertTrue($thrown);
        $this->assertTrue($changed);
        $this->assertSame(2, $locks);
        $this->assertSame(1, $person->notifications()->where('type', TicketAssigned::class)->count());
    }
}
