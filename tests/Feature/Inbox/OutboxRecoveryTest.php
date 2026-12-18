<?php

namespace Tests\Feature\Inbox;

use App\Enums\DeliveryStatus;
use App\Enums\TicketStatus;
use App\Events\MessageStatusChanged;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\OutboxRecovery;
use App\Services\Inbox\OutgoingMessages;
use App\Services\Inbox\SendFailure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

use function range;

class OutboxRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();

        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $this->ticket = Ticket::factory()->for(Contact::factory()->create(['wa_id' => '5516997524950@c.us']))->for($channel)->create(['status' => TicketStatus::EM_ATENDIMENTO]);
        $this->author = User::factory()->create();
    }

    /** Linha de saída do painel, sem id nem estado, com `updated_at` de `$minutesAgo` minutos atrás. */
    private function sendingSince(int $minutesAgo, ?string $waMessageId = null): Message
    {
        $message = app(OutgoingMessages::class)->create($this->ticket, $this->author, 'olá');
        $message->update(['delivery_status' => null, 'wa_message_id' => $waMessageId]);
        DB::table('messages')->where('id', $message->id)->update(['updated_at' => now()->subMinutes($minutesAgo)]);

        return $message->refresh();
    }

    public function test_envio_parado_ha_onze_minutos_vira_falha_sem_resposta(): void
    {
        Event::fake([MessageStatusChanged::class]);
        $message = $this->sendingSince(11);

        app(OutboxRecovery::class)->recoverStuck();

        $message->refresh();
        $this->assertSame(DeliveryStatus::FAILED, $message->delivery_status);
        $this->assertSame(SendFailure::UNKNOWN, $message->failure_code);
        $this->assertSame(SendFailure::reason(SendFailure::UNKNOWN, new RuntimeException), $message->failure_reason);
        Event::assertDispatched(MessageStatusChanged::class, fn (MessageStatusChanged $e) => $e->messageId === $message->id);
    }

    public function test_envio_de_nove_minutos_ou_com_id_fica_como_esta(): void
    {
        $recent = $this->sendingSince(9);
        $withId = $this->sendingSince(11, 'false_5516997524950@c.us_ABC');
        Event::fake([MessageStatusChanged::class]);

        app(OutboxRecovery::class)->recoverStuck();

        $this->assertNull($recent->refresh()->delivery_status);
        $this->assertNull($recent->failure_code);
        $this->assertSame('false_5516997524950@c.us_ABC', $withId->refresh()->wa_message_id);
        $this->assertNull($withId->delivery_status);
        $this->assertNull($withId->failure_code);
        Event::assertNotDispatched(MessageStatusChanged::class);
    }

    public function test_recolher_mais_de_mil_presas_falha_todas_numa_passada(): void
    {
        $old = now()->subMinutes(OutboxRecovery::STUCK_AFTER_MINUTES + 1);
        $rows = collect(range(1, 1001))->map(fn (int $i) => [
            'ticket_id' => $this->ticket->id,
            'channel_id' => $this->ticket->channel_id,
            'contact_id' => $this->ticket->contact_id,
            'direction' => 'out',
            'type' => 'text',
            'body' => "m{$i}",
            'origin' => 'painel',
            'sent_at' => $old,
            'created_at' => $old,
            'updated_at' => $old,
        ])->all();
        Message::insert($rows);

        app(OutboxRecovery::class)->recoverStuck();

        $this->assertSame(0, Message::query()->whereNull('delivery_status')->count());
    }
}
