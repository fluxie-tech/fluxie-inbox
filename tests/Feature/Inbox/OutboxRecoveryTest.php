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
use App\Services\Inbox\OutgoingMessages;
use App\Services\Inbox\SendFailure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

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
        $message = $this->sendingSince(11);
        $recent = $this->sendingSince(9);
        $withId = $this->sendingSince(11, 'false_5516997524950@c.us_ABC');
        Event::fake([MessageStatusChanged::class]);

        $this->artisan('app:drain-outbox')->assertSuccessful();

        $message->refresh();
        $this->assertSame(DeliveryStatus::FAILED, $message->delivery_status);
        $this->assertSame(SendFailure::UNKNOWN, $message->failure_code);
        $this->assertSame(SendFailure::reason(SendFailure::UNKNOWN, new RuntimeException), $message->failure_reason);
        $this->assertNull($recent->refresh()->delivery_status);
        $this->assertNull($withId->refresh()->delivery_status);
        Event::assertDispatchedTimes(MessageStatusChanged::class, 1);
        Event::assertDispatched(MessageStatusChanged::class, fn (MessageStatusChanged $e) => $e->messageId === $message->id);
    }
}
