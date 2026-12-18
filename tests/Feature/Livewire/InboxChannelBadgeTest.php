<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

use function preg_match_all;
use function preg_replace;
use function strip_tags;

class InboxChannelBadgeTest extends TestCase
{
    use RefreshDatabase;

    private function channel(string $name, string $session, string $phone, bool $active = true): Channel
    {
        return Channel::factory()->connected()->create(['name' => $name, 'waha_session' => $session, 'phone' => $phone, 'active' => $active]);
    }

    private function ticketOn(Channel $channel): Ticket
    {
        return Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => Contact::factory()->create()->id, 'status' => TicketStatus::AGUARDANDO]);
    }

    public function test_com_um_canal_ativo_o_numero_nao_aparece(): void
    {
        $channel = $this->channel('Comercial', 'a', '5516999990001');
        $this->channel('Antigo', 'b', '5516988887777', active: false);
        $ticket = $this->ticketOn($channel);

        Livewire::actingAs(User::factory()->admin()->create())->test(Inbox::class)->call('select', $ticket->id)
            ->assertDontSee('(16) 99999-0001')->assertDontSee('(16) 98888-7777');
        Livewire::actingAs(User::factory()->admin()->create())->test(Queue::class)->assertDontSee('(16) 99999-0001')->assertDontSee('(16) 98888-7777');
    }

    public function test_com_dois_canais_ativos_lista_e_cabecalho_mostram_nome_e_numero(): void
    {
        $first = $this->channel('Comercial', 'a', '5516999990001');
        $second = $this->channel('Suporte', 'b', '5516988887777');
        $this->ticketOn($first);
        $ticket = $this->ticketOn($second);

        $queue = Livewire::actingAs(User::factory()->admin()->create())->test(Queue::class);

        $list = preg_replace('/\s+/', ' ', strip_tags($queue->html()));
        $this->assertStringContainsString('Comercial · (16) 99999-0001', $list);
        $this->assertStringContainsString('Suporte · (16) 98888-7777', $list);

        $header = Livewire::actingAs(User::factory()->admin()->create())->test(Inbox::class)->call('select', $ticket->id)->html();
        $this->assertStringContainsString($ticket->protocol.' ·', $header);
        // Só o texto visível (atributos como `data-line` e `title` repetem a linha): o item da lista e o cabeçalho (o painel não repete o canal).
        $this->assertSame(2, preg_match_all('/Suporte · \(16\) 98888-7777/', preg_replace('/\s+/', ' ', strip_tags($queue->html().$header))), 'item da lista e cabeçalho');
    }
}
