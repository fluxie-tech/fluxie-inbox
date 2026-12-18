<?php

namespace Tests\Feature\Inbox;

use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function str_ends_with;

/** O cliente só recebe o "visto" quando o atendente responde (o envio o manda antes da mensagem); abrir ou ler a conversa não manda. */
class MarkTicketSeenTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function lendo(): array
    {
        return [
            'abrir o ticket' => ['abrir'],
            'mensagem nova com a conversa aberta' => ['mensagem nova'],
        ];
    }

    #[DataProvider('lendo')]
    public function test_ler_a_conversa_nao_manda_visto_ao_cliente(string $acao): void
    {
        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        Http::fake();

        $owner = User::factory()->create();
        $ticket = Ticket::factory()
            ->for(Contact::factory()->create(['wa_id' => '5516997524950@c.us']))
            ->for(Channel::factory()->connected()->create(['waha_session' => 'main']))
            ->create(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $owner->id]);
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::IN, 'wa_message_id' => 'AAA']);

        if ($acao === 'abrir') {
            Livewire::actingAs($owner)->test(Inbox::class)->call('select', $ticket->id);
        } else {
            Livewire::actingAs($owner)->test(Transcript::class, ['ticketId' => $ticket->id])
                ->dispatch('echo-private:ticket.'.$ticket->id.',.message.created', ['ticket_id' => $ticket->id, 'direction' => 'in']);
        }

        Http::assertNotSent(fn (Request $r): bool => str_ends_with($r->url(), '/api/sendSeen'));
        $this->assertNotNull($ticket->fresh()?->agent_seen_at); // a equipe continua vendo como lida
    }
}
