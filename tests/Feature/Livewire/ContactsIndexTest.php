<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Contacts\Index;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function count;
use function range;
use function sprintf;
use function substr_count;

class ContactsIndexTest extends TestCase
{
    use RefreshDatabase;

    private function page(): Testable
    {
        return Livewire::actingAs(User::factory()->create())->test(Index::class);
    }

    public function test_visitante_vai_para_o_login_e_atendente_entra(): void
    {
        $this->get('/contatos')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/contatos')->assertOk();
    }

    public function test_busca_por_nome_telefone_email_e_empresa(): void
    {
        Contact::factory()->create(['name' => 'Maria Souza', 'wa_id' => '5511911112222@c.us']);
        Contact::factory()->create(['name' => 'João Lima', 'wa_id' => '5516997524950@c.us']);
        Contact::factory()->create(['name' => 'Pedro', 'wa_id' => '5521933334444@c.us', 'email' => 'pedro@tornearia.com.br']);
        Contact::factory()->create(['name' => 'Ana', 'wa_id' => '5531955556666@c.us', 'company' => 'Aços Brasil']);

        $this->page()->set('search', 'souza')->assertSee('Maria Souza')->assertDontSee('João Lima');
        $this->page()->set('search', '16997')->assertSee('João Lima')->assertDontSee('Maria Souza');
        $this->page()->set('search', '(16) 99752')->assertSee('João Lima');
        $this->page()->set('search', 'tornearia')->assertSee('Pedro')->assertDontSee('João Lima');
        $this->page()->set('search', 'aços')->assertSee('Ana')->assertDontSee('Pedro');
    }

    public function test_curinga_digitado_nao_vira_curinga_da_busca(): void
    {
        Contact::factory()->create(['name' => 'Maria']);
        Contact::factory()->create(['name' => '100% Aço']);

        $this->page()->set('search', '%')->assertSee('100% Aço')->assertDontSee('Maria');
        $this->page()->set('search', '_')->assertDontSee('Maria');
    }

    public function test_lista_pagina_de_25_em_25_por_nome(): void
    {
        foreach (range(1, 30) as $n) {
            Contact::factory()->create(['name' => sprintf('Cliente %02d', $n)]);
        }

        $this->page()->assertSee('Cliente 25')->assertDontSee('Cliente 26');
    }

    public function test_novo_contato_cria_e_abre_a_ficha(): void
    {
        $page = $this->page()->set('newPhone', '(16) 99752-4950')->set('newName', 'Ana Paula')->call('createContact')->assertHasNoErrors();

        $contact = Contact::query()->where('wa_id', '5516997524950@c.us')->firstOrFail();
        $page->assertSet('selectedId', $contact->id)->assertSeeLivewire('contacts.contact-card');
        $this->assertSame('Ana Paula', $contact->name);
    }

    public function test_telefone_repetido_abre_o_existente_com_aviso_sem_duplicar(): void
    {
        $existing = Contact::factory()->create(['wa_id' => '5516997524950@c.us', 'name' => 'Dona Maria']);

        $this->page()->set('newPhone', '+55 16 99752-4950')->set('newName', 'Outra')->call('createContact')
            ->assertSet('selectedId', $existing->id)
            ->assertSee('já estava cadastrado');

        $this->assertSame(1, Contact::query()->count());
        $this->assertSame('Dona Maria', $existing->fresh()?->name);
    }

    public function test_telefone_invalido_mostra_erro(): void
    {
        $page = $this->page()->set('newPhone', '12')->set('newName', 'Ana')->call('createContact')->assertHasErrors(['newPhone']);

        $this->assertSame('Telefone inválido: informe o DDD e o número.', $page->errors()->first('newPhone'));

        $this->assertSame(0, Contact::query()->count());
    }

    public function test_lista_mostra_nome_telefone_e_conversar(): void
    {
        $contact = Contact::factory()->create(['name' => 'Maria Souza', 'wa_id' => '5516997524950@c.us']);

        $this->page()->assertSee('Maria Souza')->assertSee($contact->phoneLabel())->assertSee('Conversar');
    }

    public function test_busca_sem_resultado_mostra_estado_vazio_na_tabela(): void
    {
        $this->page()->set('search', 'ninguém')->assertSee('Nenhum contato encontrado.');
    }

    public function test_novo_contato_exige_nome(): void
    {
        $page = $this->page()->set('newPhone', '16997524950')->set('newName', '')->call('createContact')->assertHasErrors(['newName' => 'required']);

        $this->assertSame('Informe o nome.', $page->errors()->first('newName'));
    }

    public function test_novo_contato_exige_telefone(): void
    {
        $page = $this->page()->set('newPhone', '')->set('newName', 'Ana')->call('createContact')->assertHasErrors(['newPhone' => 'required']);

        $this->assertSame('Informe o telefone.', $page->errors()->first('newPhone'));
        $this->assertSame(0, Contact::query()->count());
    }

    public function test_cadastrar_fecha_o_formulario_e_limpa_os_campos(): void
    {
        $this->page()->set('showNew', true)->set('newPhone', '(16) 99752-4950')->set('newName', 'Ana Paula')->call('createContact')
            ->assertSet('showNew', false)->assertSet('newPhone', '')->assertSet('newName', '');
    }

    public function test_buscar_ou_filtrar_por_etiqueta_volta_para_a_primeira_pagina(): void
    {
        foreach (range(1, 30) as $n) {
            Contact::factory()->create(['name' => sprintf('Cliente %02d', $n)]);
        }
        $tag = Tag::factory()->contato()->create();

        $this->page()->call('gotoPage', 2)->assertSet('paginators.page', 2)->set('search', 'Cliente')->assertSet('paginators.page', 1);
        $this->page()->call('gotoPage', 2)->set('tagId', $tag->id)->assertSet('paginators.page', 1);
    }

    public function test_abrir_com_contato_na_url_mostra_a_ficha_e_id_inexistente_e_ignorado(): void
    {
        $contact = Contact::factory()->create();
        $user = User::factory()->create();

        Livewire::actingAs($user)->withQueryParams(['contato' => $contact->id])->test(Index::class)
            ->assertSet('selectedId', $contact->id)->assertSet('showCard', true);
        Livewire::actingAs($user)->withQueryParams(['contato' => $contact->id + 1000])->test(Index::class)
            ->assertOk()->assertSet('selectedId', null)->assertSet('showCard', false);
    }

    /** @return array<string, array{string, string}> */
    public static function ultimoAtendimento(): array
    {
        return [
            'sem atendimento' => ['nenhum', 'Sem atendimento'],
            'só encerrado: data do último' => ['encerrado', '03/12/2026'],
            'com aberto: em atendimento' => ['aberto', 'Em atendimento'],
        ];
    }

    #[DataProvider('ultimoAtendimento')]
    public function test_coluna_ultimo_atendimento_mostra_a_data_certa(string $caso, string $esperado): void
    {
        $contact = Contact::factory()->create(['name' => 'Maria Souza']);
        $channel = Channel::factory()->create();
        $ticket = fn (array $attrs) => Ticket::factory()->create(['contact_id' => $contact->id, 'channel_id' => $channel->id, ...$attrs]);

        if ($caso !== 'nenhum') {
            $ticket(['status' => TicketStatus::ENCERRADO, 'closed_at' => '2026-11-20 15:00:00']);
            $ticket(['status' => TicketStatus::ENCERRADO, 'closed_at' => '2026-12-03 15:00:00']);
        }
        if ($caso === 'aberto') {
            $ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'closed_at' => null]);
        }

        $this->page()->assertSee($esperado)->assertDontSee($caso === 'encerrado' ? '20/11/2026' : '__nada__');
    }

    public function test_a_lista_faz_o_mesmo_numero_de_consultas_com_1_ou_50_contatos(): void
    {
        $channel = Channel::factory()->create();
        $queries = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->page();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $seed = fn (int $n) => Contact::factory()->count($n)->create()->each(fn (Contact $c) => Ticket::factory()->create([
            'contact_id' => $c->id, 'channel_id' => $channel->id, 'status' => TicketStatus::ENCERRADO, 'closed_at' => now(),
        ]));

        $seed(1);
        $with1 = $queries();
        $seed(24);
        $with25 = $queries();

        $this->assertSame($with1, $with25);
    }

    /** @return array<string, array{UserRole, bool}> */
    public static function papeisNoVazio(): array
    {
        return [
            'admin vê' => [UserRole::ADMIN, true],
            'supervisor não vê' => [UserRole::SUPERVISOR, false],
            'atendente não vê' => [UserRole::ATENDENTE, false],
        ];
    }

    #[DataProvider('papeisNoVazio')]
    public function test_vazio_sem_contatos_so_oferece_conectar_google_ao_admin(UserRole $role, bool $ve): void
    {
        $component = Livewire::actingAs(User::factory()->create(['role' => $role]))->test(Index::class)
            ->assertSee('Nenhum contato ainda')->assertSee('Novo contato');

        $ve ? $component->assertSee('Conectar Google Contatos') : $component->assertDontSee('Conectar Google Contatos');
        $this->assertSame(1, substr_count($component->html(), 'Novo contato'), 'um botão "Novo contato" só: o do cabeçalho');
    }

    public function test_busca_sem_resultado_nao_oferece_conectar_google(): void
    {
        Contact::factory()->create(['name' => 'Maria']);

        $this->page()->set('search', 'ninguém')->assertSee('Nenhum contato encontrado.')->assertDontSee('Nenhum contato ainda');
    }
}
