<?php

namespace Tests\Feature\Contacts;

use App\Actions\Inbox\CloseTicket;
use App\Enums\TicketStatus;
use App\Models\BotSession;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\WorkflowVersion;
use App\Services\AutoClose\AutoCloseClock;
use App\Services\AutoClose\AutoCloseDecision;
use App\Services\Bot\BotEngine;
use App\Services\Bot\BotEntry;
use App\Services\Bot\LiveSessions;
use App\Services\Inbox\MergeLidContact;
use App\Settings\AutoCloseSnapshot;
use Carbon\CarbonImmutable;
use Tests\Concerns\WaitsOnPostgresLocks;
use Tests\TestCase;

/** Ordem das travas (sessão do bot, contato, ticket), com duas conexões ao Postgres: quem espera a sessão não pode já ter pegado o resto. */
class BotLockOrderTest extends TestCase
{
    use WaitsOnPostgresLocks;

    /** Ordem do bot: sessão, contato, ticket. Com a sessão e o contato do lid presos, a fusão tem que esperar na sessão (não no contato). */
    public function test_a_fusao_espera_a_sessao_do_bot_antes_do_contato(): void
    {
        $phone = Contact::factory()->create();
        $lid = Contact::factory()->create(['wa_id' => null, 'lid' => '123@lid']);
        $ticket = Ticket::factory()->for(Channel::factory())->create(['contact_id' => $lid->id]);
        $session = BotSession::factory()->create(['ticket_id' => $ticket->id]);

        $bot = $this->blockingConnection();
        $bot->table('bot_sessions')->where('id', $session->id)->lock('for update')->first();
        $bot->table('contacts')->where('id', $lid->id)->lock('for no key update')->first();

        $this->assertWaitsOn($bot, 'bot_sessions', fn () => (new MergeLidContact)($phone, $lid), 'A fusão devia esperar o bot.');
    }

    /** O ticket do lid vai para o telefone: a fusão espera quem está abrindo ticket do telefone no mesmo canal (ingestão, Nova conversa). */
    public function test_a_fusao_espera_a_abertura_de_ticket_do_telefone_no_canal(): void
    {
        $phone = Contact::factory()->create();
        $lid = Contact::factory()->create(['wa_id' => null, 'lid' => '123@lid']);
        $ticket = Ticket::factory()->for(Channel::factory())->create(['contact_id' => $lid->id]);

        $other = $this->blockingConnection();
        $other->select('select pg_advisory_xact_lock(hashtext(?))', ['ticket:'.$phone->id.':'.$ticket->channel_id]);

        $this->assertWaitsOn($other, 'pg_advisory_xact_lock', fn () => (new MergeLidContact)($phone, $lid), 'A fusão devia esperar a abertura do ticket.');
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

    public function test_resposta_pelo_celular_espera_a_sessao_do_bot_antes_do_ticket(): void
    {
        $ticket = Ticket::factory()->for(Channel::factory())->create(['status' => TicketStatus::PENDENTE]);
        $session = BotSession::factory()->create(['ticket_id' => $ticket->id]);

        $this->assertWaitsOnBotSessions($session, $ticket, fn () => app(BotEntry::class)->humanTookOver($ticket));
    }

    /** Contato e depois ticket (a ordem da fusão): com o ticket preso pela fusão, o início do bot espera nele. */
    public function test_inicio_do_bot_espera_o_ticket(): void
    {
        $this->assertInicioDoBotEspera('tickets', '"tickets"', 'O início devia esperar o ticket.');
    }

    /** O início trava o contato antes do ticket: com o contato preso pela fusão, ele espera nele. */
    public function test_inicio_do_bot_espera_o_contato(): void
    {
        $this->assertInicioDoBotEspera('contacts', '"contacts"', 'O início devia esperar o contato.');
    }

    private function assertInicioDoBotEspera(string $table, string $lockName, string $failure): void
    {
        $ticket = Ticket::factory()->for(Channel::factory())->create(['status' => TicketStatus::PENDENTE]);
        $version = WorkflowVersion::factory()->create();

        $merge = $this->blockingConnection();
        $merge->table($table)->where('id', $table === 'tickets' ? $ticket->id : $ticket->contact_id)->lock('for update')->first();

        $this->assertWaitsOn($merge, $lockName, fn () => app(LiveSessions::class)->start(app(BotEngine::class), $ticket, $version), $failure);

        $this->assertSame(0, BotSession::query()->count());
    }

    /** A fusão trava o contato do telefone, não só o do lid: com ele preso, ela espera. */
    public function test_a_fusao_espera_o_contato_do_telefone(): void
    {
        $phone = Contact::factory()->create();
        $lid = Contact::factory()->create(['wa_id' => null, 'lid' => '123@lid']);

        $other = $this->blockingConnection();
        $other->table('contacts')->where('id', $phone->id)->lock('for no key update')->first();

        $this->assertWaitsOn($other, '"contacts"', fn () => (new MergeLidContact)($phone, $lid), 'A fusão devia esperar o contato do telefone.');
    }

    /** A sessão do bot do ticket do telefone também é travada antes de qualquer contato. */
    public function test_a_fusao_espera_a_sessao_do_bot_do_ticket_do_telefone(): void
    {
        $phone = Contact::factory()->create();
        $lid = Contact::factory()->create(['wa_id' => null, 'lid' => '123@lid']);
        $ticket = Ticket::factory()->for(Channel::factory())->create(['contact_id' => $phone->id]);
        $session = BotSession::factory()->create(['ticket_id' => $ticket->id]);

        $bot = $this->blockingConnection();
        $bot->table('bot_sessions')->where('id', $session->id)->lock('for update')->first();

        $this->assertWaitsOn($bot, 'bot_sessions', fn () => (new MergeLidContact)($phone, $lid), 'A fusão devia esperar a sessão do bot do telefone.');
    }
}
