<?php

namespace Tests\Feature\Sla;

use App\Enums\ClosedReason;
use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Models\BotSession;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\WahaEvent;
use App\Services\Inbox\IngestMessage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

use function array_replace;
use function uniqid;

class FirstWaitTest extends TestCase
{
    use RefreshDatabase;

    private const PEER = '5516997524950@c.us';

    private const MIGRATION = 'database/migrations/2026_12_01_000001_add_first_wait_started_at_to_tickets.php';

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
    }

    private function utc(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-10-30 '.$time, 'UTC');
    }

    private function ticket(array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create(['wa_id' => self::PEER])->id,
            'status' => TicketStatus::AGUARDANDO,
        ], $override));
    }

    private function started(Ticket $ticket): ?string
    {
        return $ticket->fresh()?->first_wait_started_at?->format('H:i:s');
    }

    /** @param  array<string, mixed>  $payload */
    private function ingest(array $payload): void
    {
        app(IngestMessage::class)(WahaEvent::create([
            'waha_event_id' => 'evt_'.uniqid(),
            'channel_id' => $this->channel->id,
            'event' => 'message',
            'session' => 'main',
            'payload' => ['event' => 'message', 'session' => 'main', 'payload' => $payload],
            'received_at' => now(),
        ]));
    }

    public function test_guarda_a_espera_que_a_primeira_resposta_atendeu(): void
    {
        $ticket = $this->ticket();
        $ticket->recordInbound($this->utc('10:00:00'));

        $ticket->recordOutbound($this->utc('10:20:00'));

        $this->assertSame('10:00:00', $this->started($ticket));
    }

    public function test_depois_da_triagem_conta_da_entrada_na_fila(): void
    {
        $ticket = $this->ticket(['status' => TicketStatus::PENDENTE]);
        $ticket->recordInbound($this->utc('09:00:00'));
        $ticket->forceFill(['status' => TicketStatus::AGUARDANDO, 'waiting_since' => $this->utc('10:00:00')])->save();

        $ticket->recordOutbound($this->utc('10:20:00'));

        $this->assertSame('10:00:00', $this->started($ticket));
    }

    public function test_resposta_pelo_celular_na_triagem_nao_guarda(): void
    {
        $this->ticket(['status' => TicketStatus::PENDENTE, 'waiting_since' => $this->utc('09:00:00'), 'last_inbound_at' => $this->utc('09:00:00'), 'sla_warn_at' => $this->utc('09:07:00'), 'sla_due_at' => $this->utc('09:10:00'), 'sla_warned_at' => $this->utc('09:08:00'), 'sla_breached_at' => $this->utc('09:11:00')]);

        $this->ingest(['id' => 'true_5516997524950@c.us_B1', 'from' => '5516999990001@c.us', 'to' => self::PEER, 'fromMe' => true, 'body' => 'Oi', 'timestamp' => 1_793_352_000, 'hasMedia' => false]);

        $ticket = Ticket::query()->sole();
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->status);
        $this->assertNotNull($ticket->first_human_reply_at);
        $this->assertNull($ticket->first_wait_started_at);
        foreach (['waiting_since', 'sla_warn_at', 'sla_due_at', 'sla_warned_at', 'sla_breached_at'] as $column) {
            $this->assertNull($ticket->{$column}, $column);
        }
    }

    public function test_conversa_iniciada_pela_equipe_nao_guarda(): void
    {
        $ticket = $this->ticket();

        $ticket->recordOutbound($this->utc('10:20:00'));

        $this->assertNotNull($ticket->first_human_reply_at);
        $this->assertNull($ticket->first_wait_started_at);
    }

    public function test_equipe_fala_primeiro_e_cliente_responde_depois_nao_guarda(): void
    {
        $ticket = $this->ticket();
        $ticket->recordOutbound($this->utc('10:00:00'));
        $ticket->recordInbound($this->utc('10:10:00'));

        $ticket->recordOutbound($this->utc('10:20:00'));

        $this->assertSame('10:00:00', $ticket->fresh()->first_human_reply_at->format('H:i:s'));
        $this->assertNull($this->started($ticket));
    }

    public function test_segunda_resposta_nao_muda_o_valor(): void
    {
        $ticket = $this->ticket();
        $ticket->recordInbound($this->utc('10:00:00'));
        $ticket->recordOutbound($this->utc('10:20:00'));
        $ticket->recordInbound($this->utc('11:00:00'));

        $ticket->recordOutbound($this->utc('11:10:00'));

        $this->assertSame('10:00:00', $this->started($ticket));
    }

    private function inbound(int $ticketId, string $sentAt): void
    {
        $message = Message::factory()->create(['ticket_id' => $ticketId, 'channel_id' => $this->channel->id, 'direction' => MessageDirection::IN]);
        DB::table('messages')->where('id', $message->id)->update(['sent_at' => $sentAt]);
    }

    public function test_backfill_segue_as_tres_regras(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);
        $make = fn (array $o): int => DB::table('tickets')->insertGetId(array_replace(
            Ticket::factory()->make(['channel_id' => $this->channel->id, 'contact_id' => Contact::factory()->create()->id])->getAttributes(),
            ['opened_at' => '2026-10-30 08:00:00', 'first_human_reply_at' => '2026-10-30 10:20:00', 'created_at' => now(), 'updated_at' => now()],
            $o,
        ));
        $withBot = $make([]);
        $noBot = $make([]);
        $staffStarted = $make([]);
        $this->inbound($noBot, '2026-10-30 09:00:00');
        $this->inbound($noBot, '2026-10-30 09:30:00');
        $this->inbound($staffStarted, '2026-10-30 11:00:00');
        $late = $make(['first_human_reply_at' => '2026-10-30 07:00:00']);
        $imported = $make(['closed_reason' => ClosedReason::IMPORTADO->value]);
        $noReply = $make(['first_human_reply_at' => null]);
        BotSession::factory()->create(['ticket_id' => $withBot]);
        foreach ([$withBot, $late] as $id) {
            TicketEvent::create(['ticket_id' => $id, 'type' => 'transferred']);
            DB::table('ticket_events')->where('ticket_id', $id)->update(['created_at' => '2026-10-30 10:00:00']);
        }
        BotSession::factory()->create(['ticket_id' => $late]);

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $value = fn (int $id) => DB::table('tickets')->where('id', $id)->value('first_wait_started_at');
        $this->assertSame('2026-10-30 10:00:00', $value($withBot), 'com Automação: da transferência');
        $this->assertSame('2026-10-30 09:00:00', $value($noBot), 'sem Automação: da primeira mensagem do cliente');
        $this->assertNull($value($staffStarted), 'sem Automação, equipe iniciou: nulo');
        $this->assertNull($value($late), 'depois da resposta: nulo');
        $this->assertNull($value($imported));
        $this->assertNull($value($noReply));
    }
}
