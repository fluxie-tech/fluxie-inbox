<?php

namespace Tests\Feature\History;

use App\Enums\TicketStatus;
use App\Livewire\History\Index;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

use function array_replace;

class HistoryContactFilterTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->create();
    }

    private function closed(string $name, array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create(['name' => $name])->id,
            'status' => TicketStatus::ENCERRADO,
            'closed_at' => now(),
        ], $override));
    }

    /** "Ver todos" do cartão do contato serve justamente para os antigos: sem a janela padrão de 30 dias. */
    public function test_url_com_contact_id_mostra_so_o_contato_e_o_selo(): void
    {
        $a = $this->closed('Ana Lima', ['closed_at' => now()->subDays(90)]);
        $b = $this->closed('Bruno Reis');

        Livewire::actingAs(User::factory()->supervisor()->create())
            ->withQueryParams(['contactId' => $a->contact_id])
            ->test(Index::class)
            ->assertSee('Contato: Ana Lima')
            ->assertSee($a->protocol)
            ->assertDontSee($b->protocol)
            ->set('contactId', null)
            ->assertSee($a->protocol)
            ->assertSee($b->protocol)
            ->assertDontSee('Contato: Ana Lima');
    }

    public function test_contato_de_ticket_que_o_atendente_nao_ve_fica_vazio(): void
    {
        $a = $this->closed('Ana Lima', ['sector_id' => Sector::factory()->create()->id]);

        Livewire::actingAs(User::factory()->create())
            ->withQueryParams(['contactId' => $a->contact_id])
            ->test(Index::class)
            ->assertDontSee($a->protocol);
    }
}
