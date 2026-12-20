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
use App\Services\Inbox\LastInboundMark;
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

        $this->import([$this->in('1', $t), $this->in('2', $t->addHour()), $this->in('3', $t->addHours(8))]);

        $tickets = Ticket::query()->orderBy('opened_at')->get();
        $this->assertCount(2, $tickets);
        $this->assertSame(ClosedReason::IMPORTADO, $tickets[0]->closed_reason);
        $this->assertSame($t->addHour()->getTimestamp(), $tickets[0]->closed_at?->getTimestamp());
        $this->assertSame($t->addHours(8)->getTimestamp(), $tickets[1]->opened_at->getTimestamp());
        $this->assertSame(2, Message::query()->where('ticket_id', $tickets[0]->id)->count());
    }

    public function test_pausa_de_exatamente_6h_continua_no_mesmo_ticket(): void
    {
        $t = $this->base();

        $this->import([$this->in('1', $t), $this->in('2', $t->addHours(6))]);

        $this->assertSame(1, Ticket::query()->count());
    }

    public function test_mensagem_fora_de_ordem_funde_dois_tickets(): void
    {
        $t = $this->base();
        $this->import([$this->in('1', $t), $this->in('3', $t->addHours(8))]);
        $this->assertSame(2, Ticket::query()->count());

        app(RecoverMessages::class)->ingest($this->channel, $this->in('2', $t->addHours(4)), IngestMode::IMPORTED);

        $ticket = Ticket::query()->sole();
        $this->assertSame($t->getTimestamp(), $ticket->opened_at->getTimestamp());
        $this->assertSame($t->addHours(8)->getTimestamp(), $ticket->closed_at?->getTimestamp());
        $this->assertSame(3, Message::query()->where('ticket_id', $ticket->id)->count());
    }

    public function test_fundir_tickets_apaga_a_marca_do_visto_do_que_fica(): void
    {
        $t = $this->base();
        $this->import([$this->in('1', $t), $this->in('3', $t->addHours(8))]);
        Ticket::query()->each(fn (Ticket $ticket) => Cache::put('presence-last-in:'.$ticket->id, 999999, now()->addDay()));

        app(RecoverMessages::class)->ingest($this->channel, $this->in('2', $t->addHours(4)), IngestMode::IMPORTED);

        $ticket = Ticket::query()->sole();
        $this->assertLessThan(999999, (int) Cache::get('presence-last-in:'.$ticket->id), 'a marca velha do ticket que ficou foi apagada na fusão');
    }

    public function test_importar_sem_fusao_mantem_a_marca_do_visto(): void
    {
        $t = $this->base();
        $this->import([$this->in('1', $t)]);
        $ticket = Ticket::query()->sole();
        LastInboundMark::note($ticket->id, 999_999_999);

        $this->import([$this->in('2', $t->addHour())]);

        $this->assertSame($ticket->id, Ticket::query()->sole()->id);
        $this->assertSame(2, Message::query()->where('ticket_id', $ticket->id)->count());
        $this->assertSame(999_999_999, (int) Cache::get('presence-last-in:'.$ticket->id));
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

    public function test_reimportar_nao_cria_tickets(): void
    {
        $t = $this->base();
        $messages = [$this->in('1', $t), $this->in('3', $t->addHours(8))];
        $this->import($messages);

        $this->import($messages);

        $this->assertSame(2, Ticket::query()->count());
        $this->assertSame(2, Message::query()->count());
    }
}
