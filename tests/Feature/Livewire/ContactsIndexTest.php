<?php

namespace Tests\Feature\Livewire;

use App\Enums\UserRole;
use App\Livewire\Contacts\Index;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ContactsIndexTest extends TestCase
{
    use RefreshDatabase;

    private function page(): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => UserRole::ATENDENTE]))->test(Index::class);
    }

    public function test_visitante_vai_para_o_login_e_atendente_entra(): void
    {
        $this->get('/contatos')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['role' => UserRole::ATENDENTE]))->get('/contatos')->assertOk();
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

    public function test_grade_da_lista_usa_minmax_para_nome_longo_nao_estourar_a_largura(): void
    {
        Contact::factory()->create(['name' => str_repeat('Distribuidora', 7)]);

        $this->page()->assertSeeHtml('grid-cols-[minmax(0,1fr)]');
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
        $this->page()->set('newPhone', '12')->set('newName', 'Ana')->call('createContact')->assertHasErrors(['newPhone']);

        $this->assertSame(0, Contact::query()->count());
    }

    public function test_contatos_em_tabela_com_as_colunas_do_app(): void
    {
        $contact = Contact::factory()->create(['name' => 'Maria Souza', 'wa_id' => '5516997524950@c.us']);

        $html = $this->page()->html();

        $this->assertStringContainsString('data-testid="contacts-table"', $html);
        $this->assertMatchesRegularExpression('/<thead.*Contato.*Telefone.*Etiquetas.*<\/thead>/s', $html);
        $this->assertMatchesRegularExpression('/<tr[^>]*wire:key="contact-'.$contact->id.'"[^>]*>.*Maria Souza.*'.preg_quote($contact->phoneLabel(), '/').'.*Conversar.*<\/tr>/s', $html);
    }

    public function test_linha_inteira_abre_a_ficha_e_conversar_fica_acima(): void
    {
        $contact = Contact::factory()->create();

        $html = $this->page()->html();

        $this->assertMatchesRegularExpression('/<button[^>]*wire:click="select\('.$contact->id.'\)"[^>]*class="[^"]*after:inset-0/', $html);
        $this->assertMatchesRegularExpression('/<td[^>]*class="[^"]*\bz-10\b[^"]*"[^>]*data-flux-cell>(?:(?!<\/td>).)*Conversar/s', $html);
    }

    public function test_celula_das_etiquetas_fica_acima_da_area_de_clique(): void
    {
        $contact = Contact::factory()->create();
        $contact->tags()->attach(Tag::factory()->create());

        $html = $this->page()->html();

        $this->assertMatchesRegularExpression('/<td[^>]*class="[^"]*\bz-10\b[^"]*"[^>]*data-flux-cell>(?:(?!<\/td>).)*data-testid="contact-chip"/s', $html);
    }

    public function test_tabela_ocupa_o_cartao_e_trunca_nome_longo(): void
    {
        $name = str_repeat('Maria Aparecida Fernanda ', 4);
        Contact::factory()->create(['name' => $name, 'company' => 'Distribuidora Longa']);

        $html = $this->page()->html();

        $this->assertMatchesRegularExpression('/<table[^>]*class="[^"]*\bw-full\b[^"]*"[^>]*data-testid="contacts-table"|<table[^>]*data-testid="contacts-table"[^>]*class="[^"]*\bw-full\b/', $html);
        $this->assertMatchesRegularExpression('/<span[^>]*class="[^"]*\btruncate\b[^"]*"[^>]*title="'.preg_quote(e(trim($name)), '/').'"|<span[^>]*title="'.preg_quote(e(trim($name)), '/').'"[^>]*class="[^"]*\btruncate\b/', $html);
        $this->assertMatchesRegularExpression('/<span[^>]*title="Distribuidora Longa"/', $html);
        $this->assertMatchesRegularExpression('/<th[^>]*class="[^"]*\brelative\b[^"]*"[^>]*data-flux-column>\s*<div[^>]*>\s*<span class="sr-only">Ações<\/span>/', $html);
    }

    public function test_linha_selecionada_usa_muted(): void
    {
        $contact = Contact::factory()->create();

        $html = $this->page()->set('selectedId', $contact->id)->html();

        preg_match('/<tr[^>]*wire:key="contact-'.$contact->id.'"[^>]*>/', $html, $row);
        $this->assertMatchesRegularExpression('/class="(?:[^"]*\s)?bg-muted[\s"]/', $row[0] ?? '');
        foreach (glob(resource_path('views/livewire/contacts/*.blade.php')) ?: [] as $view) {
            $this->assertStringNotContainsString('surface-2', (string) file_get_contents($view), $view);
        }
    }

    public function test_pagina_usa_a_largura_de_gestao(): void
    {
        $this->page()->assertSeeHtml('max-w-[120rem]')->assertDontSeeHtml('max-w-4xl');
    }

    public function test_busca_sem_resultado_mostra_estado_vazio_na_tabela(): void
    {
        $html = $this->page()->set('search', 'ninguém')->html();

        $this->assertMatchesRegularExpression('/data-testid="contacts-table".*<tbody.*Nenhum contato encontrado\..*<\/tbody>/s', $html);
    }

    public function test_no_celular_a_tabela_mostra_so_contato_e_acoes_e_o_telefone_vai_dentro_do_contato(): void
    {
        Contact::factory()->create(['name' => 'Maria Souza']);
        $html = $this->page()->html();

        $this->assertStringContainsString('sm:min-w-[52rem]', $html);
        $this->assertStringNotContainsString(' min-w-[52rem]', $html, 'sem largura mínima abaixo de sm');
        $this->assertSame(4, substr_count($html, 'hidden sm:table-cell'), 'Telefone e Etiquetas, cabeçalho e célula');
        $this->assertMatchesRegularExpression('/<td[^>]*hidden sm:table-cell[^>]*>\s*<span[^>]*tabular-nums/', $html);
        $this->assertStringContainsString('sm:hidden', $html, 'telefone dentro da célula Contato');
        $this->assertStringContainsString('p-0 sm:p-6', $html, 'o wrapper do layout já dá a margem no celular');
        $this->assertStringContainsString('sm:w-44', $html);
        $this->assertDoesNotMatchRegularExpression('/[\s"]w-44[\s"]/', $html, 'ações sem largura fixa no celular, para o nome caber');
    }

    public function test_novo_contato_exige_nome(): void
    {
        $this->page()->set('newPhone', '16997524950')->set('newName', '')->call('createContact')->assertHasErrors(['newName']);
    }
}
