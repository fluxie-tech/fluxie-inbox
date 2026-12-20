<?php

namespace Tests\Feature\Search;

use App\Enums\TicketStatus;
use App\Livewire\Contacts\Index as ContactsIndex;
use App\Livewire\Search\Palette;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Attributes\Url;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionAttribute;
use ReflectionProperty;
use Tests\TestCase;

use function array_column;
use function array_keys;
use function array_map;
use function mb_strlen;
use function preg_replace;
use function str_repeat;

/** A busca Ctrl+K: telas, contatos e protocolos, sempre pelo que o usuário já pode ver. */
class PaletteTest extends TestCase
{
    use RefreshDatabase;

    private function palette(User $user, string $q = ''): Testable
    {
        return Livewire::actingAs($user)->test(Palette::class)->set('q', $q);
    }

    /** @return array<string, array{string, string, string}> */
    public static function destaques(): array
    {
        return [
            'trecho no meio, sem caixa' => ['ana', 'Mariana Souza', 'Mari<b>ana</b> Souza'],
            'sinal de menor vira texto' => ['<b', 'A<b>Z', 'A<b>&lt;b</b>&gt;Z'],
            'e comercial vira texto' => ['r&', 'R&D Ltda', '<b>R&amp;</b>D Ltda'],
            'nome com tag nao destaca nada e sai escapado' => ['zz', '<script>x</script>', '&lt;script&gt;x&lt;/script&gt;'],
            'busca vazia nao destaca' => ['', 'Ana', 'Ana'],
            'espacos em volta do termo sao ignorados' => ['  ana ', 'Mariana Souza', 'Mari<b>ana</b> Souza'],
            'ponto vale como texto e nao como curinga' => ['a.', 'Ba.c Bab', 'B<b>a.</b>c Bab'],
            'barra vale como texto' => ['a/b', 'xa/by', 'x<b>a/b</b>y'],
            'sem acento destaca o trecho acentuado' => ['jesse', 'Jessé Lima', '<b>Jessé</b> Lima'],
            'com acento destaca o trecho sem acento' => ['JOÃO', 'joao', '<b>joao</b>'],
            'todos os trechos sao destacados' => ['ana', 'ana e ana', '<b>ana</b> e <b>ana</b>'],
        ];
    }

    #[DataProvider('destaques')]
    public function test_o_trecho_digitado_sai_destacado_e_o_resto_escapado(string $term, string $text, string $expected): void
    {
        // Só a regra (trecho em <b>, resto escapado): a classe do destaque é visual e não entra na comparação.
        $html = $this->palette($this->atendente(), $term)->instance()->highlight($text)->toHtml();

        $this->assertSame($expected, preg_replace('/<b class="[^"]*">/', '<b>', $html));
    }

    public function test_busca_longa_e_cortada_em_100_caracteres(): void
    {
        $this->assertSame(100, mb_strlen($this->palette($this->atendente(), str_repeat('ã', 5000))->get('q')));
    }

    private function atendente(?Sector $sector = null): User
    {
        $user = User::factory()->create();
        $sector === null || $user->sectors()->attach($sector);

        return $user;
    }

    /** @return list<string> */
    private function labels(Testable $palette, string $group): array
    {
        return array_column($palette->instance()->results()[$group], 'label');
    }

    public function test_os_grupos_vem_na_ordem_tickets_contatos_acoes(): void
    {
        Contact::factory()->create(['name' => 'Tema Silva']);
        Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'status' => TicketStatus::AGUARDANDO, 'protocol' => 'TEMA-1']);
        $results = $this->palette(User::factory()->admin()->create(), 'tema')->instance()->results();

        $this->assertSame(['tickets', 'contacts', 'actions'], array_keys($results));
        $this->assertNotSame([], $results['tickets']);
        $this->assertNotSame([], $results['contacts']);
        $this->assertNotSame([], $results['actions']);
    }

    public function test_o_protocolo_igual_ao_termo_vem_antes_dos_parciais_mais_novos(): void
    {
        $channel = Channel::factory()->create();
        $exact = Ticket::factory()->create(['channel_id' => $channel->id, 'status' => TicketStatus::AGUARDANDO, 'protocol' => 'PROT-1', 'opened_at' => now()->subDay()]);
        Ticket::factory()->create(['channel_id' => $channel->id, 'status' => TicketStatus::AGUARDANDO, 'protocol' => 'PROT-12', 'opened_at' => now()]);

        $found = $this->palette(User::factory()->admin()->create(), 'prot-1');

        $this->assertSame(['PROT-1', 'PROT-12'], $this->labels($found, 'tickets'));
        $this->assertSame(route('inbox', ['ticket' => $exact->id]), $found->instance()->results()['tickets'][0]['url']);
    }

    public function test_o_ticket_aberto_vindo_do_navegador_chega_ao_servico_das_acoes(): void
    {
        $mine = Sector::factory()->create();
        $ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->create()->id,
            'sector_id' => $mine->id,
            'status' => TicketStatus::AGUARDANDO,
            'protocol' => 'PROT-3333',
        ]);

        $palette = $this->palette($this->atendente($mine))->set('ticketId', $ticket->id);

        $this->assertContains('Assumir PROT-3333', $this->labels($palette, 'actions'));
    }

    public function test_acha_contato_por_nome_e_por_telefone_e_porcento_nao_e_curinga(): void
    {
        $ana = Contact::factory()->create(['name' => 'Ana Paula', 'wa_id' => '5516997524950@c.us']);
        Contact::factory()->create(['name' => 'Bruno', 'wa_id' => '5511911112222@c.us']);
        $user = $this->atendente();

        $this->assertSame(['Ana Paula'], $this->labels($this->palette($user, 'ana p'), 'contacts'));
        $this->assertSame(['Ana Paula'], $this->labels($this->palette($user, '99752'), 'contacts'));
        $this->assertSame([], $this->labels($this->palette($user, '%'), 'contacts'));
        $this->assertSame(
            ['label' => 'Ana Paula', 'detail' => $ana->phoneLabel(), 'url' => route('contatos', ['contato' => $ana->id])],
            $this->palette($user, 'ana')->instance()->results()['contacts'][0],
        );
    }

    public function test_protocolo_so_aparece_para_quem_ve_o_ticket(): void
    {
        $channel = Channel::factory()->create();
        $mine = Sector::factory()->create();
        $other = Sector::factory()->create();
        $visible = Ticket::factory()->create(['channel_id' => $channel->id, 'sector_id' => $mine->id, 'status' => TicketStatus::AGUARDANDO, 'protocol' => 'PROT-1111']);
        Ticket::factory()->create(['channel_id' => $channel->id, 'sector_id' => $other->id, 'status' => TicketStatus::AGUARDANDO, 'protocol' => 'PROT-2222']);
        $user = $this->atendente($mine);

        $found = $this->palette($user, 'PROT');

        $this->assertSame(['PROT-1111'], $this->labels($found, 'tickets'));
        $this->assertSame(route('inbox', ['ticket' => $visible->id]), $found->instance()->results()['tickets'][0]['url']);
        $this->assertSame([], $this->labels($this->palette($user, 'PROT-2222'), 'tickets'));
        $this->assertSame(['PROT-1111'], $this->labels($this->palette($user, 'ROT-1'), 'tickets'));
    }

    public function test_usuario_inativo_nao_acha_nada(): void
    {
        Contact::factory()->create(['name' => 'Ana']);
        $user = User::factory()->admin()->create(['active' => false]);

        $results = $this->palette($user, 'ana')->instance()->results();

        $this->assertSame([], $results['contacts']);
        $this->assertSame([], $results['tickets']);
    }

    public function test_sem_resultado_mostra_nada_encontrado_e_cada_grupo_tem_no_maximo_5(): void
    {
        Contact::factory()->count(8)->create(['name' => 'Maria Teste']);
        $user = $this->atendente();

        $this->palette($user, 'zzzz')->assertSee('Nada encontrado');
        $this->assertCount(5, $this->labels($this->palette($user, 'maria'), 'contacts'));
    }

    public function test_contatos_abre_a_ficha_pelo_parametro_contato(): void
    {
        $contact = Contact::factory()->create();
        $user = $this->atendente();

        Livewire::withQueryParams(['contato' => $contact->id])->actingAs($user)->test(ContactsIndex::class)
            ->assertSet('showCard', true)->assertSet('selectedId', $contact->id);

        Livewire::withQueryParams(['contato' => 999999])->actingAs($user)->test(ContactsIndex::class)->assertSet('showCard', false);
    }

    public function test_o_markup_e_um_combobox_com_listbox_e_opcoes_com_id(): void
    {
        $html = $this->palette(User::factory()->admin()->create(), 'rel')->html();

        $this->assertStringContainsString('role="combobox"', $html);
        $this->assertStringContainsString('aria-controls="palette-list"', $html);
        $this->assertStringContainsString('id="palette-list"', $html);
        $this->assertStringContainsString('role="listbox"', $html);
        $this->assertStringContainsString('id="palette-option-0"', $html);
        $this->assertStringContainsString('role="group"', $html);
    }

    public function test_nada_encontrado_fica_fora_do_listbox_e_e_anunciado(): void
    {
        $html = $this->palette($this->atendente(), 'zzzz')->html();

        $this->assertStringContainsString('role="status"', $html);
        $this->assertStringNotContainsString('id="palette-option-0"', $html);
    }

    public function test_fechar_a_ficha_tira_o_contato_da_url(): void
    {
        $contact = Contact::factory()->create();

        Livewire::withQueryParams(['contato' => $contact->id])->actingAs($this->atendente())->test(ContactsIndex::class)
            ->assertSet('showCard', true)
            ->set('showCard', false)
            ->assertSet('selectedId', null)
            ->assertSet('showCard', false);
    }

    public function test_o_parametro_contato_e_ligado_a_url(): void
    {
        $property = new ReflectionProperty(ContactsIndex::class, 'selectedId');
        $attributes = array_map(fn (ReflectionAttribute $a): string => $a->getName(), $property->getAttributes());

        $this->assertContains(Url::class, $attributes);
    }

    public function test_contato_na_url_que_nao_e_numero_nao_quebra_a_tela(): void
    {
        $this->actingAs($this->atendente())->get('/contatos?contato=abc')->assertOk();
    }

    public function test_busca_so_de_espacos_nao_procura_e_espacos_em_volta_sao_ignorados(): void
    {
        Contact::factory()->create(['name' => 'Ana Paula']);
        $user = $this->atendente();

        $vazia = $this->palette($user, ' ');
        $this->assertSame([], $vazia->instance()->results()['contacts']);
        $vazia->assertViewHas('searching', false);

        $busca = $this->palette($user, ' ana ');
        $this->assertSame(['Ana Paula'], $this->labels($busca, 'contacts'));
        $busca->assertViewHas('searching', true);
    }

    public function test_o_resultado_de_protocolo_traz_o_contato_no_detalhe(): void
    {
        $contact = Contact::factory()->create(['name' => 'Ana Paula']);
        $ticket = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'contact_id' => $contact->id, 'status' => TicketStatus::AGUARDANDO, 'protocol' => 'PROT-7']);

        $this->assertSame(
            [['label' => 'PROT-7', 'detail' => 'Ana Paula', 'url' => route('inbox', ['ticket' => $ticket->id])]],
            $this->palette(User::factory()->admin()->create(), 'PROT-7')->instance()->results()['tickets'],
        );
    }
}
