<?php

namespace Tests\Feature\Recovery;

use App\Enums\ClosedReason;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\WahaEvent;
use App\Services\Inbox\ImportedTicket;
use App\Services\Inbox\ImportHistory;
use App\Services\Inbox\IncomingMessage;
use App\Services\Inbox\IngestMode;
use App\Services\Inbox\RecoverMessages;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ArrangesImportChannel;
use Tests\TestCase;

use function str_contains;

class ImportedTicketTest extends TestCase
{
    use ArrangesImportChannel;
    use RefreshDatabase;

    private const A = '5516997524950@c.us';

    protected function setUp(): void
    {
        parent::setUp();

        $this->arrangeImportChannel(10);
    }

    /** @return array<string, mixed> */
    private function in(string $id, DateTimeInterface $at): array
    {
        return ['id' => 'false_'.self::A.'_'.$id, 'from' => self::A, 'fromMe' => false, 'body' => 'm '.$id, 'timestamp' => $at->getTimestamp(), 'hasMedia' => false];
    }

    /** @param  list<array<string, mixed>>  $messages */
    private function import(array $messages): void
    {
        // Um `fake` novo só vale se o anterior sair: o primeiro que casa responde.
        Http::swap(new HttpFactory);
        Http::fake(['*/api/main/chats/all/messages*' => Http::response($messages, 200)]);
        app(ImportHistory::class)($this->channel);
    }

    /** Fim de papo há mais de 48 h, para a importação não abrir ticket de espera. */
    private function base(): CarbonImmutable
    {
        return now()->toImmutable()->subDays(6);
    }

    public function test_pausa_maior_que_6h_abre_outro_ticket(): void
    {
        $t = $this->base();

        $this->import([$this->in('1', $t), $this->in('2', $t->addHours(6)), $this->in('3', $t->addHours(13))]);

        $tickets = Ticket::query()->orderBy('opened_at')->get();
        $this->assertCount(2, $tickets);
        $this->assertSame(ClosedReason::IMPORTADO, $tickets[0]->closed_reason);
        $this->assertSame($t->addHours(6)->getTimestamp(), $tickets[0]->closed_at?->getTimestamp());
        $this->assertSame($t->addHours(13)->getTimestamp(), $tickets[1]->opened_at->getTimestamp());
        $this->assertSame(2, Message::query()->where('ticket_id', $tickets[0]->id)->count());
    }

    public function test_mensagem_fora_de_ordem_funde_dois_tickets(): void
    {
        $t = $this->base();
        $this->import([$this->in('1', $t), $this->in('3', $t->addHours(8))]);
        $this->assertSame(2, Ticket::query()->count());
        Ticket::query()->each(fn (Ticket $ticket) => Cache::put('presence-last-in:'.$ticket->id, 999999, now()->addDay()));

        app(RecoverMessages::class)->ingest($this->channel, $this->in('2', $t->addHours(4)), IngestMode::IMPORTED);

        $ticket = Ticket::query()->sole();
        $this->assertSame($t->getTimestamp(), $ticket->opened_at->getTimestamp());
        $this->assertSame($t->addHours(8)->getTimestamp(), $ticket->closed_at?->getTimestamp());
        $this->assertSame(3, Message::query()->where('ticket_id', $ticket->id)->count());
        $this->assertLessThan(999999, (int) Cache::get('presence-last-in:'.$ticket->id), 'a marca do visto do ticket que ficou não cobre as mensagens que chegaram a ele');
    }

    public function test_pega_a_trava_de_abertura_do_contato_no_canal(): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::A]);
        $incoming = IncomingMessage::fromEvent(new WahaEvent(['waha_event_id' => 'x', 'payload' => ['payload' => $this->in('1', $this->base())], 'received_at' => now()]));
        $this->assertNotNull($incoming);
        $locks = [];
        DB::listen(function ($query) use (&$locks): void {
            if (str_contains($query->sql, 'pg_advisory_xact_lock')) {
                $locks[] = $query->bindings;
            }
        });

        DB::transaction(fn () => app(ImportedTicket::class)($this->channel, $contact, $incoming));

        $this->assertSame([['ticket:'.$contact->id.':'.$this->channel->id]], $locks);
    }
}
