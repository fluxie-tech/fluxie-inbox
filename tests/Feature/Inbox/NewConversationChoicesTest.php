<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\NewConversationChoices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /** @return array<string, array{string, int}> o que foi digitado e quantos contatos a busca devolve */
    public static function buscas(): array
    {
        return [
            'uma letra não busca' => ['A', 0],
            'espaços não contam' => ['  A ', 0],
            'uma letra com acento não busca' => ['Ç', 0],
            'duas letras buscam' => ['An', 1],
            'duas letras com acento buscam' => ['Çe', 1],
            'espaços nas pontas e duas letras buscam' => ['  An ', 1],
        ];
    }

    #[DataProvider('buscas')]
    public function test_a_busca_so_roda_com_duas_letras_depois_de_aparar(string $search, int $expected): void
    {
        Contact::factory()->create(['name' => 'Ana Lima']);
        Contact::factory()->create(['name' => 'Çelia Souza']);

        $view = $this->choices->forView($this->agent, null, $search);

        $this->assertCount($expected, $view['matches']);
    }

    public function test_com_contato_escolhido_nao_busca_e_devolve_o_contato(): void
    {
        $contact = Contact::factory()->create(['name' => 'Ana Lima']);

        $chosen = $this->choices->forView($this->agent, $contact->id, 'Ana');
        $none = $this->choices->forView($this->agent, null, 'Ana');

        $this->assertSame($contact->id, $chosen['contact']?->id);
        $this->assertCount(0, $chosen['matches']);
        $this->assertNull($none['contact']);
        $this->assertCount(1, $none['matches']);
    }

    public function test_a_busca_mostra_no_maximo_oito_contatos(): void
    {
        Contact::factory()->count(10)->sequence(fn ($s) => ['name' => 'Ana '.$s->index])->create();

        $this->assertCount(8, $this->choices->forView($this->agent, null, 'Ana')['matches']);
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

    public function test_sem_historico_o_unico_canal_ativo_e_o_unico_setor_vem_escolhidos(): void
    {
        $channel = $this->channel(['active' => true]);
        $this->channel(['active' => false]);
        $sector = Sector::factory()->create();
        $this->agent->sectors()->attach($sector);

        $this->assertSame(['channelId' => $channel->id, 'sectorId' => $sector->id], $this->choices->defaults($this->agent, null));

        $this->channel(['active' => true]);
        $other = Sector::factory()->create();
        $this->agent->sectors()->attach($other);

        $this->assertSame(['channelId' => null, 'sectorId' => null], $this->choices->defaults($this->agent, null));
    }
}
