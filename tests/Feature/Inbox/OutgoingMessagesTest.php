<?php

namespace Tests\Feature\Inbox;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Events\TicketSeen;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\OutgoingMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OutgoingMessagesTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->agent = User::factory()->create();
        $this->ticket = Ticket::factory()->create(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->agent->id]);
        Message::factory()->create(['ticket_id' => $this->ticket->id, 'direction' => MessageDirection::IN]);
    }

    public function test_linha_gravada_sem_pedir_nao_e_resposta_automatica(): void
    {
        $message = app(OutgoingMessages::class)->record($this->ticket, $this->agent, 'text', 'Oi');

        $this->assertFalse($message->auto_reply);
        $this->assertTrue(app(OutgoingMessages::class)->record($this->ticket, null, 'text', 'Oi', MessageOrigin::BOT, autoReply: true)->auto_reply);
    }

    /** @return array<string, array{bool, MessageOrigin, bool}> tem autor, origem, se zera as não lidas */
    public static function quemViuAConversa(): array
    {
        return [
            'atendente pelo painel' => [true, MessageOrigin::PAINEL, true],
            'painel sem autor' => [false, MessageOrigin::PAINEL, false],
            'autor com origem de automação' => [true, MessageOrigin::BOT, false],
        ];
    }

    #[DataProvider('quemViuAConversa')]
    public function test_so_quem_responde_pelo_painel_zera_as_nao_lidas_sem_avisar_a_fila_duas_vezes(bool $comAutor, MessageOrigin $origem, bool $viu): void
    {
        Event::fake([TicketSeen::class]);

        app(OutgoingMessages::class)->record($this->ticket, $comAutor ? $this->agent : null, 'text', 'Oi', $origem);

        $this->assertSame($viu, $this->ticket->fresh()?->agent_seen_at !== null);
        Event::assertNotDispatched(TicketSeen::class);
    }
}
