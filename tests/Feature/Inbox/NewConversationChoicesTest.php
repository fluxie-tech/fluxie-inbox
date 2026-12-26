<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\NewConversationChoices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NewConversationChoicesTest extends TestCase
{
    use RefreshDatabase;

    private NewConversationChoices $choices;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->choices = new NewConversationChoices;
        $this->agent = User::factory()->create();
    }

    /** @param  array<string, mixed>  $attributes */
    private function channel(array $attributes): Channel
    {
        static $n = 0;

        return Channel::factory()->create($attributes + ['waha_session' => 'sessao'.++$n]);
    }

    public function test_a_busca_so_roda_com_duas_letras_depois_de_aparar(): void
    {
        $contacts = Contact::factory()->count(10)->sequence(fn ($s) => ['name' => 'Ana '.$s->index])->create();
        $matches = fn (?int $chosen, string $search): int => $this->choices->forView($this->agent, $chosen, $search)['matches']->count();
        $chosen = $contacts->firstOrFail();

        $this->assertSame(0, $matches(null, '  A '));
        $this->assertSame(8, $matches(null, ' An '), 'a lista tem teto');
        $this->assertSame(0, $matches($chosen->id, 'Ana'), 'com contato escolhido não busca');
        $this->assertSame($chosen->id, $this->choices->forView($this->agent, $chosen->id, 'Ana')['contact']?->id);
    }

    public function test_so_oferece_canais_ativos_em_ordem_de_nome(): void
    {
        $this->channel(['name' => 'Zeta', 'active' => true]);
        $this->channel(['name' => 'Beta', 'active' => true]);
        $this->channel(['name' => 'Inativo', 'active' => false]);

        $names = $this->choices->forView($this->agent, null, '')['channels']->pluck('name')->all();

        $this->assertSame(['Beta', 'Zeta'], $names);
    }

    public function test_canal_do_ultimo_ticket_so_vale_se_estiver_ativo(): void
    {
        $contact = Contact::factory()->create();
        $inactive = $this->channel(['active' => false]);
        Channel::factory()->count(2)->sequence(fn ($s) => ['waha_session' => 'ativo'.$s->index])->create(['active' => true]);
        Ticket::factory()->create(['contact_id' => $contact->id, 'channel_id' => $inactive->id, 'status' => TicketStatus::ENCERRADO]);

        $this->assertNull($this->choices->defaults($this->agent, $contact)['channelId']);
    }
}
