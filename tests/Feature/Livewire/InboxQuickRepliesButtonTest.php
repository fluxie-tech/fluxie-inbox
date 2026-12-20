<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Jobs\SendTicketMessageJob;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\QuickReply;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

use function count;
use function range;
use function sprintf;

/** O botão "Respostas rápidas" do compositor: lista as do usuário e entrega o texto ao Alpine, que o insere no cursor. */
class InboxQuickRepliesButtonTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->me = User::factory()->create();
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
    }

    private function inbox(): Testable
    {
        return Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id);
    }

    public function test_a_lista_vem_em_ordem_de_atalho_e_sem_teto(): void
    {
        foreach (range(60, 1) as $n) {
            QuickReply::query()->create(['shortcut' => sprintf('r%02d', $n), 'body' => 'Corpo '.$n]);
        }

        $this->inbox()->call('quickReplyList')->assertReturned(fn (array $list): bool => count($list) === 60
            && $list[0]['shortcut'] === 'r01' && $list[59]['shortcut'] === 'r60');
    }

    public function test_cada_resposta_chega_com_id_atalho_e_corpo(): void
    {
        $ola = QuickReply::query()->create(['shortcut' => 'ola', 'body' => 'Olá']);
        $bye = QuickReply::query()->create(['shortcut' => 'bye', 'body' => 'Tchau']);

        $this->inbox()->call('quickReplyList')->assertReturned([
            ['id' => $bye->id, 'shortcut' => 'bye', 'body' => 'Tchau'],
            ['id' => $ola->id, 'shortcut' => 'ola', 'body' => 'Olá'],
        ]);
    }

    public function test_lista_vazia_orienta_a_cadastrar(): void
    {
        $this->inbox()->assertSee('Nenhuma resposta rápida. Cadastre em Configuração.');
    }

    public function test_abrir_e_escolher_nao_envia_mensagem(): void
    {
        QuickReply::query()->create(['shortcut' => 'ola', 'body' => 'Olá']);

        $this->inbox()->call('quickReplyList');

        $this->assertSame(0, Message::query()->where('direction', 'out')->count());
        Queue::assertNotPushed(SendTicketMessageJob::class);
    }
}
