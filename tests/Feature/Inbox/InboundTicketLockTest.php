<?php

namespace Tests\Feature\Inbox;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Services\Inbox\InboundTicket;
use App\Services\Inbox\IncomingMessage;
use App\Services\Inbox\IngestMode;
use Carbon\CarbonImmutable;
use Tests\Concerns\WaitsOnPostgresLocks;
use Tests\TestCase;

/** Duas mensagens simultâneas do mesmo cliente não abrem ticket ao mesmo tempo: a segunda espera a primeira terminar. */
class InboundTicketLockTest extends TestCase
{
    use WaitsOnPostgresLocks;

    public function test_a_abertura_do_ticket_espera_quem_ja_esta_abrindo_o_do_mesmo_contato_e_canal(): void
    {
        $channel = Channel::factory()->create();
        $contact = Contact::factory()->create();
        $incoming = new IncomingMessage('WAID1', false, '5516997524950@c.us', 'text', 'Oi', CarbonImmutable::now(), null, null);

        $other = $this->blockingConnection();
        $other->select('select pg_advisory_xact_lock(hashtext(?))', ['ticket:'.$contact->id.':'.$channel->id]);

        $this->assertWaitsOn($other, 'pg_advisory_xact_lock', fn () => app(InboundTicket::class)->for($channel, $contact, $incoming, IngestMode::LIVE, now(), now()), 'A abertura devia esperar a outra.');

        $this->assertSame(0, Ticket::query()->count());
    }
}
