<?php

namespace Tests\Feature\Livewire;

use App\Actions\Inbox\StartConversation;
use App\Enums\TicketStatus;
use App\Jobs\SendTicketMessageJob;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\NewConversation;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\ConversationHandoff;
use App\Settings\CompanySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function mb_strlen;
use function str_repeat;
use function substr_count;

class NewConversationModalTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    private Sector $sector;

    private User $agent;

    private Contact $contact;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        $this->fakeCheck(true);

        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $this->sector = Sector::factory()->create(['name' => 'Vendas']);
        CompanySettings::save(['signatureEnabled' => false]);
        $this->agent = User::factory()->create();
        $this->agent->sectors()->attach($this->sector);
        $this->contact = Contact::factory()->create(['wa_id' => '5516999999999@c.us', 'name' => 'Maria Souza']);
    }

    private function fakeCheck(bool $exists): void
    {
        Http::swap(new HttpFactory);
        Http::fake(['*/api/contacts/check-exists*' => Http::response(['numberExists' => $exists])]);
    }

    public function test_abrir_com_contato_preseleciona_o_unico_canal_e_o_unico_setor(): void
    {
        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation', contactId: $this->contact->id)
            ->assertSet('contactId', $this->contact->id)
            ->assertSet('channelId', $this->channel->id)
            ->assertSet('sectorId', $this->sector->id)
            ->call('clearContact')
            ->assertSet('contactId', null);
    }

    public function test_etiqueta_alterada_so_redesenha_a_janela_que_mostra_contatos(): void
    {
        Tag::factory()->create(['name' => 'Cliente VIP']);
        $this->contact->tags()->attach(Tag::query()->where('name', 'Cliente VIP')->sole());
        $screen = Livewire::actingAs($this->agent)->test(NewConversation::class);

        $screen->dispatch('echo-private:inbox,.tags.changed')->assertRenderSkipped();

        $screen->set('search', 'Maria');
        Tag::query()->where('name', 'Cliente VIP')->update(['name' => 'Cliente Ouro']);
        $screen->dispatch('echo-private:inbox,.tags.changed')->assertSee('Cliente Ouro');
    }

    public function test_canal_do_ticket_mais_recente_do_contato_vem_preselecionado(): void
    {
        $other = Channel::factory()->connected()->create(['waha_session' => 'outro']);
        Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $other->id, 'status' => TicketStatus::ENCERRADO, 'opened_at' => now()->subDay()]);

        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation', contactId: $this->contact->id)
            ->assertSet('channelId', $other->id);
    }

    public function test_atendente_com_dois_setores_escolhe_e_nao_forja_outro(): void
    {
        $second = Sector::factory()->create(['name' => 'Financeiro']);
        $foreign = Sector::factory()->create(['name' => 'Diretoria']);
        $this->agent->sectors()->attach($second);

        $screen = Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation', contactId: $this->contact->id)
            ->assertSet('sectorId', null)
            ->assertSee('Vendas')
            ->assertSee('Financeiro')
            ->assertDontSee('Diretoria');

        $screen->set('sectorId', $foreign->id)->set('text', 'Olá')->call('submit')->assertSet('failure', 'Escolha um setor que receba tickets e que você atenda.');

        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_selects_de_canal_e_setor_tem_opcao_vazia_visivel_e_o_erro_aparece_uma_vez(): void
    {
        $second = Sector::factory()->create(['name' => 'Financeiro']);
        $this->agent->sectors()->attach($second);

        $screen = Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation', contactId: $this->contact->id);

        $this->assertMatchesRegularExpression('/value="null"[^>]*>Escolha o setor<\/option>/', $screen->html());

        $html = $screen->set('text', 'Olá')->call('submit')->assertHasErrors('sectorId')->html();

        $this->assertSame(1, substr_count($html, 'Escolha o setor.'));
    }

    public function test_busca_por_nome_lista_contatos(): void
    {
        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation')
            ->set('search', 'Maria')
            ->assertSee('Maria Souza')
            ->assertSeeHtml('aria-label="Contatos"');
    }

    public function test_teto_conta_caracteres_e_nao_bytes(): void
    {
        $component = Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation')
            ->set('search', str_repeat('ã', 150));

        $this->assertSame(100, mb_strlen($component->get('search')));
    }

    public function test_inicia_pelo_contato_escolhido_e_vai_para_o_ticket(): void
    {
        $screen = Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation', contactId: $this->contact->id)
            ->set('text', 'Bom dia, Maria!')
            ->call('submit');

        $ticket = Ticket::query()->firstOrFail();
        $screen->assertRedirect(route('inbox', ['ticket' => $ticket->id]));
        $this->assertSame('Bom dia, Maria!', Message::query()->firstOrFail()->body);
        Queue::assertPushed(SendTicketMessageJob::class);
    }

    public function test_telefone_novo_cadastra_o_contato_e_inicia(): void
    {
        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation')
            ->set('phone', '(16) 98888-7777')
            ->set('name', '')
            ->set('channelId', $this->channel->id)
            ->set('sectorId', $this->sector->id)
            ->set('text', 'Olá!')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertTrue(Contact::query()->where('wa_id', '5516988887777@c.us')->exists());
        $this->assertSame(1, Ticket::query()->count());
    }

    public function test_telefone_de_contato_ja_cadastrado_inicia_sem_conferir_duas_vezes_nem_duplicar(): void
    {
        $before = Contact::query()->count();

        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation')
            ->set('phone', '(16) 99999-9999')
            ->set('channelId', $this->channel->id)
            ->set('sectorId', $this->sector->id)
            ->set('text', 'Olá!')
            ->call('submit')
            ->assertHasNoErrors();

        Http::assertSentCount(1); // só a conferência do início da conversa; o contato conhecido não é conferido de novo ao digitar
        $this->assertSame($before, Contact::query()->count());
        $this->assertSame($this->contact->id, Ticket::query()->sole()->contact_id);
    }

    public function test_telefone_novo_sem_whatsapp_nao_cadastra_contato_nem_ticket(): void
    {
        $this->fakeCheck(false);
        $before = Contact::query()->count();

        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation')
            ->set('phone', '(16) 98888-7777')
            ->set('channelId', $this->channel->id)
            ->set('sectorId', $this->sector->id)
            ->set('text', 'Olá!')
            ->call('submit')
            ->assertSet('failure', 'Este número não tem WhatsApp.');

        $this->assertSame($before, Contact::query()->count());
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_o_aviso_do_desvio_nao_promete_texto_no_campo_quando_nada_foi_digitado(): void
    {
        $open = Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id, 'sector_id' => $this->sector->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->agent->id]);

        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation', contactId: $this->contact->id)
            ->assertRedirect(route('inbox', ['ticket' => $open->id]))
            ->assertSet('contactId', null)
            ->assertNotDispatched('modal-show');

        $notice = (string) ConversationHandoff::pull($this->agent, $open)['notice'];
        $this->assertStringContainsString('Já existe uma conversa aberta com Maria Souza', $notice);
        $this->assertStringNotContainsString('campo de resposta', $notice);
    }

    public function test_com_ticket_aberto_em_dois_canais_vai_ao_mais_recente(): void
    {
        $other = Channel::factory()->connected()->create(['waha_session' => 'outro']);
        Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id, 'sector_id' => $this->sector->id, 'status' => TicketStatus::AGUARDANDO, 'opened_at' => now()->subDays(2)]);
        $recent = Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $other->id, 'sector_id' => $this->sector->id, 'status' => TicketStatus::AGUARDANDO, 'opened_at' => now()->subHour()]);

        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation', contactId: $this->contact->id)
            ->assertRedirect(route('inbox', ['ticket' => $recent->id]));
    }

    public function test_ticket_aberto_de_outro_setor_abre_a_janela(): void
    {
        $foreign = Sector::factory()->create(['name' => 'Diretoria']);
        $boss = User::factory()->create();
        Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id, 'sector_id' => $foreign->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $boss->id]);

        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation', contactId: $this->contact->id)
            ->assertNoRedirect()
            ->assertSet('contactId', $this->contact->id)
            ->assertDispatched('modal-show', name: 'new-conversation');
    }

    /** @return array<string, array{string, string}> */
    public static function telefonesDoEvento(): array
    {
        return [
            'preenche o campo' => ['(16) 99999-9999', '(16) 99999-9999'],
            'apara as pontas e corta em 32 caracteres' => ['  '.str_repeat('ã', 40), str_repeat('ã', 32)],
        ];
    }

    #[DataProvider('telefonesDoEvento')]
    public function test_start_conversation_com_telefone_abre_a_janela_com_o_campo_preenchido(string $sent, string $expected): void
    {
        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation', phone: $sent)
            ->assertSet('phone', $expected)
            ->assertDispatched('modal-show', name: 'new-conversation');
    }

    public function test_ticket_encerrado_nao_desvia_para_o_inbox(): void
    {
        Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id, 'sector_id' => $this->sector->id, 'status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subHour()]);

        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation', contactId: $this->contact->id)
            ->assertNoRedirect()
            ->assertDispatched('modal-show', name: 'new-conversation');
    }

    /** @return iterable<string, array{bool, TicketStatus, bool, string}> se o ticket é do setor dele, o estado, se tem responsável e o aviso esperado */
    public static function ticketsQueOUsuarioNaoPodeResponder(): iterable
    {
        $tail = ' Sua mensagem não foi enviada e continua aqui.';
        $deColega = 'Conversa de Carlos. Assuma antes de responder.'.$tail;

        yield 'atendente, ticket de um colega' => [true, TicketStatus::EM_ATENDIMENTO, true, $deColega];
        yield 'atendente, ticket de outro setor (sem nome do responsável)' => [false, TicketStatus::EM_ATENDIMENTO, true, 'Já existe uma conversa aberta com esta pessoa em outro setor.'.$tail];
        yield 'ticket sem responsável do setor' => [true, TicketStatus::AGUARDANDO, false, 'Já existe uma conversa sem responsável com esta pessoa. Abra pela Fila; ao responder por lá, você assume. Sua mensagem continua aqui.'];
        yield 'ticket na Automação' => [true, TicketStatus::PENDENTE, false, 'Esta pessoa está na Automação. Abra pela Fila para transferir. Sua mensagem continua aqui.'];
    }

    #[DataProvider('ticketsQueOUsuarioNaoPodeResponder')]
    public function test_ticket_aberto_que_o_usuario_nao_pode_responder_mantem_a_janela_e_o_texto_com_o_aviso(bool $sameSector, TicketStatus $status, bool $hasAssignee, string $notice): void
    {
        $sector = $sameSector ? $this->sector : Sector::factory()->create(['name' => 'Financeiro']);
        $colleague = User::factory()->create(['name' => 'Carlos Dias']);
        $colleague->sectors()->attach($sector);
        $open = Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id, 'sector_id' => $sector->id, 'status' => $status, 'assigned_user_id' => $hasAssignee ? $colleague->id : null]);

        // O ticket abriu depois de a janela abrir (corrida): o `submit` ainda trata o caso. Escolher o contato pela busca (`pick`) não passa pelo desvio do `open`.
        $screen = Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->call('pick', $this->contact->id)
            ->set('text', 'Posso falar agora?')
            ->call('submit')
            ->assertNoRedirect()
            ->assertSet('text', 'Posso falar agora?')
            ->assertSet('failure', $notice);

        // Quem não lê o ticket nunca vê o nome de quem atende.
        if (! $sameSector) {
            $this->assertStringNotContainsString('Carlos', $screen->get('failure'));
        }
        $this->assertSame(['notice' => null, 'draft' => null], ConversationHandoff::pull($this->agent, $open));
        $this->assertSame(0, Message::query()->count());
    }

    public function test_ticket_aberto_do_proprio_atendente_leva_o_texto_ao_campo(): void
    {
        $open = Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id, 'sector_id' => $this->sector->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->agent->id]);

        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->call('pick', $this->contact->id)
            ->set('text', 'Posso falar agora?')
            ->call('submit')
            ->assertRedirect(route('inbox', ['ticket' => $open->id]));

        $this->assertSame(0, Message::query()->count());

        Livewire::actingAs($this->agent)->withQueryParams(['ticket' => $open->id])->test(Inbox::class)->assertSet('draft', 'Posso falar agora?');
    }

    public function test_setor_e_canal_do_select_viram_inteiro_ou_nulo_sem_erro(): void
    {
        $screen = Livewire::actingAs($this->agent)->test(NewConversation::class);

        // A opção vazia do select manda o texto "null".
        foreach (['7' => 7, 'null' => null, '' => null] as $sent => $expected) {
            $screen->set('sectorId', (string) $sent)->assertSetStrict('sectorId', $expected)
                ->set('channelId', (string) $sent)->assertSetStrict('channelId', $expected);
        }
    }

    public function test_escolher_no_select_tira_so_o_erro_daquele_campo(): void
    {
        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->call('submit')
            ->assertHasErrors(['sectorId', 'channelId'])
            ->set('sectorId', (string) $this->sector->id)
            ->assertHasNoErrors('sectorId')
            ->assertHasErrors('channelId')
            ->set('sectorId', 'null')
            ->call('submit')
            ->assertHasErrors(['sectorId', 'channelId'])
            ->set('channelId', (string) $this->channel->id)
            ->assertHasNoErrors('channelId')
            ->assertHasErrors('sectorId');
    }

    public function test_abrir_de_novo_limpa_o_que_sobrou_e_pre_escolhe_sem_contato(): void
    {
        $screen = Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation', contactId: $this->contact->id)
            ->set('search', 'Maria')
            ->set('name', 'Outro')
            ->set('text', 'Sobrou')
            ->set('failure', 'Falha antiga')
            ->set('channelId', null)
            ->call('submit')
            ->assertHasErrors('channelId');

        $screen->dispatch('start-conversation')
            ->assertHasNoErrors()
            ->assertSet('contactId', null)
            ->assertSet('search', '')
            ->assertSet('phone', '')
            ->assertSet('name', '')
            ->assertSet('text', '')
            ->assertSet('failure', null)
            ->assertSet('channelId', $this->channel->id)
            ->assertSet('sectorId', $this->sector->id);
    }

    public function test_cada_campo_mostra_a_sua_mensagem_no_limite_certo(): void
    {
        $limit = StartConversation::TEXT_LIMIT;
        $contacts = Contact::query()->count();
        $screen = Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->set('text', '')->set('name', str_repeat('ã', 121))->set('phone', str_repeat('9', 33))
            ->call('submit');

        $this->assertEquals([
            'channelId' => ['Escolha o canal.'],
            'sectorId' => ['Escolha o setor.'],
            'text' => ['Escreva a primeira mensagem.'],
            'name' => ['O nome passa de 120 caracteres.'],
            'phone' => ['O telefone passa de 32 caracteres.'],
        ], $screen->errors()->toArray());

        $screen->set('channelId', $this->channel->id)->set('sectorId', $this->sector->id)
            ->set('text', str_repeat('a', $limit + 1))->set('name', str_repeat('ã', 120))->set('phone', '(16) 98888-7777')
            ->call('submit');
        $this->assertSame(['text' => ['A mensagem passa de '.$limit.' caracteres.']], $screen->errors()->toArray());
        $this->assertSame($contacts, Contact::query()->count());

        $screen->set('text', str_repeat('a', $limit))->call('submit')->assertHasNoErrors()->assertSet('attempt', 3);
        $this->assertSame(1, Ticket::query()->count());
    }

    public function test_telefone_invalido_avisa_no_campo_e_nada_e_criado(): void
    {
        $screen = Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation')
            ->set('phone', '123')
            ->set('text', 'Olá!')
            ->call('submit')
            ->assertNoRedirect();

        $this->assertSame('Telefone inválido: informe o DDD e o número.', $screen->errors()->first('phone'));
    }
}
