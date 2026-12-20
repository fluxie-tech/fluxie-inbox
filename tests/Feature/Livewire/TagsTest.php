<?php

namespace Tests\Feature\Livewire;

use App\Enums\TagColor;
use App\Enums\TagScope;
use App\Enums\TicketStatus;
use App\Events\TagsChanged;
use App\Livewire\Inbox\Queue;
use App\Livewire\Settings\Tags;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TagsTest extends TestCase
{
    use RefreshDatabase;

    private function supervisor(): User
    {
        return User::factory()->supervisor()->create();
    }

    public function test_nova_etiqueta_com_escopo_invalido_ou_ausente_vira_da_conversa(): void
    {
        Livewire::actingAs($this->supervisor())->test(Tags::class)
            ->call('newTag', 'qualquer')->assertSet('scope', 'conversa')
            ->call('newTag')->assertSet('scope', 'conversa')
            ->call('newTag', 'contato')->assertSet('scope', 'contato');
    }

    public function test_cancelar_fecha_o_formulario_e_limpa_o_que_foi_digitado_e_os_erros(): void
    {
        $tag = Tag::factory()->create(['name' => 'Urgente']);

        Livewire::actingAs($this->supervisor())->test(Tags::class)
            ->call('edit', $tag->id)
            ->set('name', '')
            ->call('save')
            ->assertHasErrors('name')
            ->call('cancel')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSet('editingId', null)
            ->assertSet('name', '');
        $this->assertSame('Urgente', $tag->fresh()?->name);
    }

    public function test_atendente_nao_abre_o_componente(): void
    {
        Livewire::actingAs(User::factory()->create())->test(Tags::class)->assertForbidden();
    }

    public function test_cria_edita_e_apaga_removendo_os_dois_vinculos(): void
    {
        $page = Livewire::actingAs($this->supervisor())->test(Tags::class);

        $page->call('newTag', 'conversa')->set('name', 'VIP')->set('color', 'azul')->call('save')->assertHasNoErrors();
        $page->call('newTag', 'contato')->set('name', 'Revenda')->call('save')->assertHasNoErrors();
        $ticketTag = Tag::query()->where('name', 'VIP')->firstOrFail();
        $contactTag = Tag::query()->where('name', 'Revenda')->firstOrFail();
        $ticket = Ticket::factory()->create();
        $ticket->tags()->attach($ticketTag);
        $contact = Contact::factory()->create();
        $contact->tags()->attach($contactTag);

        $page->call('edit', $ticketTag->id)->set('name', 'Cliente VIP')->call('save');
        $this->assertSame('Cliente VIP', $ticketTag->fresh()?->name);

        $page->call('delete', $ticketTag->id)->call('delete', $contactTag->id);
        $this->assertSame(0, Tag::query()->count());
        $this->assertSame(0, $ticket->tags()->count());
        $this->assertSame(0, $contact->tags()->count());
    }

    public function test_renomear_etiqueta_avisa_as_telas(): void
    {
        $tag = Tag::factory()->create(['name' => 'VIP']);
        Event::fake([TagsChanged::class]);
        $page = Livewire::actingAs($this->supervisor())->test(Tags::class);

        $page->call('edit', $tag->id)->call('save');
        Event::assertNotDispatched(TagsChanged::class);

        $page->call('edit', $tag->id)->set('name', 'Cliente VIP')->call('save');
        Event::assertDispatchedTimes(TagsChanged::class, 1);
    }

    public function test_mudar_so_o_escopo_de_etiqueta_sem_uso_avisa_as_telas(): void
    {
        $tag = Tag::factory()->create(['scope' => TagScope::CONVERSA]);
        Event::fake([TagsChanged::class]);

        Livewire::actingAs($this->supervisor())->test(Tags::class)->call('edit', $tag->id)->set('scope', 'contato')->call('save');

        $this->assertSame(TagScope::CONTATO, $tag->fresh()?->scope);
        Event::assertDispatchedTimes(TagsChanged::class, 1);
    }

    public function test_criar_etiqueta_nao_avisa_e_apagar_avisa(): void
    {
        Event::fake([TagsChanged::class]);
        $page = Livewire::actingAs($this->supervisor())->test(Tags::class);

        $page->call('newTag', 'conversa')->set('name', 'Nova')->call('save');
        Event::assertNotDispatched(TagsChanged::class);

        $page->call('delete', Tag::query()->firstOrFail()->id);
        Event::assertDispatchedTimes(TagsChanged::class, 1);

        $page->call('delete', 999999);
        Event::assertDispatchedTimes(TagsChanged::class, 1);
    }

    public function test_etiqueta_nova_guarda_escopo_e_tom_da_paleta(): void
    {
        Livewire::actingAs($this->supervisor())->test(Tags::class)
            ->call('newTag', 'contato')->set('name', 'Inadimplente')->set('color', 'rosa')->call('save')->assertHasNoErrors();

        $tag = Tag::query()->firstOrFail();
        $this->assertSame(TagScope::CONTATO, $tag->scope);
        $this->assertSame(TagColor::ROSA, $tag->color);
    }

    public function test_nome_e_unico_entre_os_dois_escopos_e_a_cor_e_da_paleta(): void
    {
        Tag::factory()->contato()->create(['name' => 'VIP']);

        Livewire::actingAs($this->supervisor())->test(Tags::class)
            ->call('newTag', 'conversa')->set('name', 'VIP')->call('save')->assertHasErrors(['name' => 'unique'])
            ->set('name', 'Outra')->set('color', '#2F855A')->call('save')->assertHasErrors(['color'])
            ->set('color', 'azul')->set('scope', 'qualquer')->call('save')->assertHasErrors(['scope']);
    }

    public function test_escopo_so_muda_enquanto_a_etiqueta_nao_esta_em_uso(): void
    {
        $free = Tag::factory()->create(['name' => 'Livre']);
        $used = Tag::factory()->create(['name' => 'Usada']);
        Ticket::factory()->create()->tags()->attach($used);
        $page = Livewire::actingAs($this->supervisor())->test(Tags::class);

        $page->call('edit', $free->id)->set('scope', 'contato')->call('save')->assertHasNoErrors();
        $this->assertSame(TagScope::CONTATO, $free->fresh()?->scope);

        $page->call('edit', $used->id)->set('scope', 'contato')->call('save')->assertHasErrors(['scope']);
        $this->assertSame(TagScope::CONVERSA, $used->fresh()?->scope);
    }

    public function test_chip_aparece_na_lista_do_inbox_e_o_filtro_esconde_os_outros(): void
    {
        $channel = Channel::factory()->create();
        $tag = Tag::factory()->create(['name' => 'Orçamento']);
        $tagged = Ticket::factory()->create(['channel_id' => $channel->id, 'status' => TicketStatus::AGUARDANDO, 'contact_id' => Contact::factory()->create(['name' => 'Com Etiqueta'])->id]);
        $tagged->tags()->attach($tag);
        Ticket::factory()->create(['channel_id' => $channel->id, 'status' => TicketStatus::AGUARDANDO, 'contact_id' => Contact::factory()->create(['name' => 'Sem Etiqueta'])->id]);

        $page = Livewire::actingAs($this->supervisor())->test(Queue::class)
            ->assertSee('Com Etiqueta')->assertSee('Sem Etiqueta')->assertSee('Orçamento');

        $page->set('tagId', $tag->id)->assertSee('Com Etiqueta')->assertDontSee('Sem Etiqueta');
    }

    public function test_abrir_o_formulario_abre_limpo_e_salvar_fecha_e_limpa(): void
    {
        $tag = Tag::factory()->create(['name' => 'Urgente', 'color' => TagColor::ROSA]);
        $page = Livewire::actingAs($this->supervisor())->test(Tags::class);

        $page->call('edit', $tag->id)
            ->assertSet('showForm', true)
            ->assertSet('editingId', $tag->id)
            ->assertSet('color', 'rosa')
            ->call('newTag')
            ->assertSet('showForm', true)
            ->assertSet('editingId', null)
            ->assertSet('name', '')
            ->assertSet('color', 'ardosia');

        $page->set('name', '  Com espacos  ')->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSet('name', '')
            ->assertSet('editingId', null);
        $this->assertSame(1, Tag::query()->where('name', 'Com espacos')->count());

        // O formulário de edição também se zera: nada do que foi aberto antes sobra no próximo.
        $page->call('edit', $tag->id)->set('name', 'Urgente 2')->call('save')->assertSet('showForm', false)->assertSet('name', '');
    }

    public function test_abrir_uma_etiqueta_para_editar_limpa_o_erro_do_formulario_anterior(): void
    {
        $tag = Tag::factory()->create(['name' => 'Urgente']);

        Livewire::actingAs($this->supervisor())->test(Tags::class)
            ->call('newTag')->call('save')->assertHasErrors('name')
            ->call('edit', $tag->id)->assertHasNoErrors();
    }

    /** @return array<string, array{string, string, string, string}> */
    public static function camposObrigatorios(): array
    {
        return [
            'nome vazio' => ['name', '', 'name', 'Informe o nome da etiqueta.'],
            'nome so com espacos' => ['name', '   ', 'name', 'Informe o nome da etiqueta.'],
            'escopo vazio' => ['scope', '', 'scope', ''],
            'cor vazia' => ['color', '', 'color', ''],
            'escopo fora da lista' => ['scope', 'outro', 'scope', 'Escolha se a etiqueta é do contato ou da conversa.'],
            'cor fora da lista' => ['color', 'verde-limao', 'color', 'Escolha uma das cores da lista.'],
        ];
    }

    #[DataProvider('camposObrigatorios')]
    public function test_campo_obrigatorio_vazio_mostra_o_erro_e_nao_grava(string $campo, string $valor, string $erro, string $texto): void
    {
        $page = Livewire::actingAs($this->supervisor())->test(Tags::class)
            ->call('newTag')
            ->set('name', 'Valida')
            ->set($campo, $valor)
            ->call('save')
            ->assertHasErrors($erro);

        if ($texto !== '') {
            $this->assertStringContainsString($texto, $page->html());
        }

        $this->assertSame(0, Tag::query()->count());
    }

    public function test_a_lista_conta_as_conversas_e_os_contatos_de_cada_etiqueta(): void
    {
        $conversa = Tag::factory()->create(['name' => 'Da conversa']);
        $contato = Tag::factory()->contato()->create(['name' => 'Do contato']);
        $channel = Channel::factory()->create();
        $conversa->tickets()->attach(Ticket::factory()->count(2)->create(['channel_id' => $channel->id]));
        $contato->contacts()->attach(Contact::factory()->create());

        Livewire::actingAs($this->supervisor())->test(Tags::class)
            ->assertSee('2 tickets')
            ->assertSee('1 contato');
    }
}
