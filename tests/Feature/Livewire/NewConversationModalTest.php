<?php

namespace Tests\Feature\Livewire;

use App\Actions\Inbox\StartConversation;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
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
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

use function array_key_exists;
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
            ->assertSet('sectorId', $this->sector->id);
    }

    public function test_trocar_o_contato_escolhido_volta_para_a_busca(): void
    {
        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation', contactId: $this->contact->id)
            ->assertSet('contactId', $this->contact->id)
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

    public function test_empate_de_abertura_pre_escolhe_o_canal_do_ticket_mais_novo(): void
    {
        $canalB = Channel::factory()->connected()->create(['waha_session' => 'outro']);
        $abertura = now()->startOfSecond();
        Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id, 'status' => TicketStatus::AGUARDANDO, 'opened_at' => $abertura]);
        Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $canalB->id, 'status' => TicketStatus::AGUARDANDO, 'opened_at' => $abertura]);

        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->call('pick', $this->contact->id)
            ->assertSet('channelId', $canalB->id);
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
            ->assertSee('Maria Souza');
    }

    /** Os itens são botões em `li`: um `listbox` sem `option` prometeria navegação por setas que não existe. */
    public function test_lista_de_contatos_tem_rotulo_e_nao_finge_ser_listbox(): void
    {
        $html = Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation')
            ->set('search', 'Maria')
            ->html();

        $this->assertStringContainsString('aria-label="Contatos"', $html);
        $this->assertStringNotContainsString('role="listbox"', $html);
        $this->assertStringNotContainsString('role="option"', $html);
    }

    public function test_busca_corta_em_100_caracteres(): void
    {
        $component = Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation')
            ->set('search', str_repeat('a', 5000))
            ->assertStatus(200);

        $this->assertSame(100, mb_strlen($component->get('search')));
    }

    public function test_teto_conta_caracteres_e_nao_bytes(): void
    {
        $component = Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation')
            ->set('search', str_repeat('ã', 150));

        $this->assertSame(100, mb_strlen($component->get('search')));
    }

    public function test_busca_de_exatos_100_caracteres_nao_muda(): void
    {
        $component = Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation')
            ->set('search', str_repeat('a', 100));

        $this->assertSame(str_repeat('a', 100), $component->get('search'));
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

    /** @return array<string, array{string, string}> */
    public static function camposLongos(): array
    {
        return [
            'nome acima das 120 letras da coluna' => ['name', str_repeat('ã', 121)],
            'telefone acima de 32 caracteres' => ['phone', str_repeat(' ', 20).'(16) 98888-7777'],
        ];
    }

    #[DataProvider('camposLongos')]
    public function test_campo_longo_demais_vira_erro_sem_cadastrar(string $field, string $value): void
    {
        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation')
            ->set('phone', '(16) 98888-7777')
            ->set($field, $value)
            ->set('channelId', $this->channel->id)
            ->set('sectorId', $this->sector->id)
            ->set('text', 'Olá!')
            ->call('submit')
            ->assertHasErrors($field);

        $this->assertSame(0, Ticket::query()->count());
        $this->assertFalse(Contact::query()->where('wa_id', '5516988887777@c.us')->exists());
    }

    public function test_telefone_invalido_mostra_erro_no_campo(): void
    {
        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation')
            ->set('phone', '123')
            ->set('channelId', $this->channel->id)
            ->set('sectorId', $this->sector->id)
            ->set('text', 'Olá!')
            ->call('submit')
            ->assertHasErrors('phone');
    }

    public function test_contato_com_ticket_aberto_visivel_vai_direto_ao_ticket(): void
    {
        $open = Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id, 'sector_id' => $this->sector->id, 'status' => TicketStatus::AGUARDANDO]);

        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation', contactId: $this->contact->id)
            ->assertRedirect(route('inbox', ['ticket' => $open->id]))
            ->assertSet('contactId', null)
            ->assertNotDispatched('modal-show');

        $this->assertStringContainsString('Maria Souza', (string) ConversationHandoff::pull($this->agent, $open)['notice']);
    }

    public function test_o_aviso_do_desvio_nao_promete_texto_no_campo_quando_nada_foi_digitado(): void
    {
        $open = Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id, 'sector_id' => $this->sector->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->agent->id]);

        Livewire::actingAs($this->agent)->test(NewConversation::class)->dispatch('start-conversation', contactId: $this->contact->id);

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
            'sem telefone fica vazio' => ['', ''],
            'texto acima de 32 é cortado' => [str_repeat('9', 40), str_repeat('9', 32)],
            'corta por caracteres, não por bytes' => [str_repeat('ã', 40), str_repeat('ã', 32)],
            'espaços das pontas saem antes do corte' => ['  (16) 99999-9999 ', '(16) 99999-9999'],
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

    public function test_contato_escolhido_ignora_o_telefone_do_evento(): void
    {
        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation', contactId: $this->contact->id, phone: '(16) 99999-9999')
            ->assertSet('contactId', $this->contact->id)
            ->assertSet('phone', '');
    }

    public function test_ticket_encerrado_nao_desvia_para_o_inbox(): void
    {
        Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id, 'sector_id' => $this->sector->id, 'status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subHour()]);

        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation', contactId: $this->contact->id)
            ->assertNoRedirect()
            ->assertDispatched('modal-show', name: 'new-conversation');
    }

    /** @return iterable<string, array{UserRole, bool, TicketStatus, bool, string}> o perfil, se o ticket é do setor dele, o estado, se tem responsável e o aviso esperado */
    public static function ticketsQueOUsuarioNaoPodeResponder(): iterable
    {
        $tail = ' Sua mensagem não foi enviada e continua aqui.';
        $de = 'Conversa de Carlos. Assuma antes de responder.'.$tail;

        yield 'atendente, ticket de um colega' => [UserRole::ATENDENTE, true, TicketStatus::EM_ATENDIMENTO, true, $de];
        yield 'supervisor, ticket de um colega' => [UserRole::SUPERVISOR, true, TicketStatus::EM_ATENDIMENTO, true, $de];
        yield 'admin, ticket de um colega' => [UserRole::ADMIN, true, TicketStatus::EM_ATENDIMENTO, true, $de];
        yield 'atendente, ticket de outro setor (sem nome do responsável)' => [UserRole::ATENDENTE, false, TicketStatus::EM_ATENDIMENTO, true, 'Já existe uma conversa aberta com esta pessoa em outro setor.'.$tail];
        yield 'ticket sem responsável do setor' => [UserRole::ATENDENTE, true, TicketStatus::AGUARDANDO, false, 'Já existe uma conversa sem responsável com esta pessoa. Abra pela Fila; ao responder por lá, você assume. Sua mensagem continua aqui.'];
        yield 'ticket na Automação' => [UserRole::ATENDENTE, true, TicketStatus::PENDENTE, false, 'Esta pessoa está na Automação. Abra pela Fila para transferir. Sua mensagem continua aqui.'];
    }

    #[DataProvider('ticketsQueOUsuarioNaoPodeResponder')]
    public function test_ticket_aberto_que_o_usuario_nao_pode_responder_mantem_a_janela_e_o_texto_com_o_aviso(UserRole $role, bool $sameSector, TicketStatus $status, bool $hasAssignee, string $notice): void
    {
        $user = User::factory()->create(['role' => $role]);
        $user->sectors()->attach($this->sector);
        $sector = $sameSector ? $this->sector : Sector::factory()->create(['name' => 'Financeiro']);
        $colleague = User::factory()->create(['name' => 'Carlos Dias']);
        $colleague->sectors()->attach($sector);
        $open = Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id, 'sector_id' => $sector->id, 'status' => $status, 'assigned_user_id' => $hasAssignee ? $colleague->id : null]);

        // O ticket abriu depois de a janela abrir (corrida): o `submit` ainda trata o caso. Escolher o contato pela busca (`pick`) não passa pelo desvio do `open`.
        $screen = Livewire::actingAs($user)->test(NewConversation::class)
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
        $this->assertSame(['notice' => null, 'draft' => null], ConversationHandoff::pull($user, $open));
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

    /** @return array<string, array{mixed, ?int}> */
    public static function selectValues(): array
    {
        return ['texto "null" da opção vazia' => ['null', null], 'vazio' => ['', null], 'número em texto' => ['7', 7]];
    }

    #[DataProvider('selectValues')]
    public function test_setor_e_canal_do_select_viram_inteiro_ou_nulo_sem_erro(string $sent, ?int $expected): void
    {
        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->set('sectorId', $sent)
            ->assertSet('sectorId', $expected)
            ->set('channelId', $sent)
            ->assertSet('channelId', $expected);
    }

    /** @return array<string, array{string, string, string}> campo escolhido, o outro campo e o id da opção */
    public static function camposDoSelect(): array
    {
        return ['setor' => ['sectorId', 'channelId', 'sector'], 'canal' => ['channelId', 'sectorId', 'channel']];
    }

    #[DataProvider('camposDoSelect')]
    public function test_escolher_no_select_tira_so_o_erro_daquele_campo(string $chosen, string $other, string $model): void
    {
        $id = $model === 'sector' ? $this->sector->id : $this->channel->id;

        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->call('submit')
            ->assertHasErrors([$chosen, $other])
            ->set($chosen, (string) $id)
            ->assertHasNoErrors($chosen)
            ->assertHasErrors($other)
            ->set($chosen, 'null')
            ->call('submit')
            ->assertHasErrors($chosen);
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

    /** @return array<string, array{string, bool}> o que a busca guarda e se a janela se redesenha */
    public static function buscasNaJanela(): array
    {
        return [
            'vazia' => ['', false],
            'uma letra' => ['a', false],
            'uma letra com espaço' => [' a', false],
            'uma letra com acento' => ['ç', false],
            'duas letras' => ['ab', true],
            'duas letras com espaços' => [' ab ', true],
            'duas letras com acento' => ['çã', true],
        ];
    }

    #[DataProvider('buscasNaJanela')]
    public function test_etiqueta_alterada_redesenha_so_com_busca_de_duas_letras_ou_contato(string $search, bool $redraws): void
    {
        $screen = Livewire::actingAs($this->agent)->test(NewConversation::class)->set('search', $search);

        $screen->dispatch('echo-private:inbox,.tags.changed');

        $this->assertSame($redraws, array_key_exists('html', $screen->effects));
    }

    public function test_etiqueta_alterada_redesenha_com_contato_escolhido_e_busca_curta(): void
    {
        $screen = Livewire::actingAs($this->agent)->test(NewConversation::class)->call('pick', $this->contact->id);

        $screen->dispatch('echo-private:inbox,.tags.changed');

        $this->assertArrayHasKey('html', $screen->effects);
    }

    public function test_cada_envio_conta_uma_tentativa_e_o_erro_antigo_nao_fica(): void
    {
        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation')
            ->set('phone', '123')
            ->set('text', 'Olá!')
            ->call('submit')
            ->assertSet('attempt', 1)
            ->assertHasErrors('phone')
            ->set('text', '')
            ->call('submit')
            ->assertSet('attempt', 2)
            ->assertHasErrors('text')
            ->assertHasNoErrors('phone');
    }

    /** @return array<string, array{string, mixed, string, bool}> campo, valor, mensagem e se a mensagem aparece */
    public static function camposInvalidos(): array
    {
        $limit = StartConversation::TEXT_LIMIT;

        return [
            'sem canal' => ['channelId', null, 'Escolha o canal.', true],
            'sem setor' => ['sectorId', null, 'Escolha o setor.', true],
            'sem mensagem' => ['text', '', 'Escreva a primeira mensagem.', true],
            'mensagem uma acima do teto' => ['text', str_repeat('a', $limit + 1), 'A mensagem passa de '.$limit.' caracteres.', true],
            'mensagem no teto' => ['text', str_repeat('a', $limit), 'A mensagem passa de '.$limit.' caracteres.', false],
            'nome uma letra acima' => ['name', str_repeat('a', 121), 'O nome passa de 120 caracteres.', true],
            'nome no teto' => ['name', str_repeat('a', 120), 'O nome passa de 120 caracteres.', false],
            'telefone um caractere acima' => ['phone', str_repeat('9', 33), 'O telefone passa de 32 caracteres.', true],
            'telefone no teto' => ['phone', str_repeat('9', 32), 'O telefone passa de 32 caracteres.', false],
        ];
    }

    #[TestWith(['name'])]
    #[TestWith(['phone'])]
    public function test_nome_ou_telefone_nulo_e_recusado_sem_quebrar_a_tela(string $field): void
    {
        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->set('channelId', $this->channel->id)->set('sectorId', $this->sector->id)->set('text', 'Olá!')
            ->update(calls: [['method' => 'submit', 'params' => [], 'path' => '']], updates: [$field => null])
            ->assertHasErrors([$field => 'string']);
    }

    #[DataProvider('camposInvalidos')]
    public function test_cada_campo_mostra_a_sua_mensagem_no_limite_certo(string $field, mixed $value, string $message, bool $shown): void
    {
        $screen = Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->dispatch('start-conversation')
            ->set('phone', '(16) 98888-7777')
            ->set('channelId', $this->channel->id)
            ->set('sectorId', $this->sector->id)
            ->set('text', 'Olá!')
            ->set($field, $value)
            ->call('submit');

        $first = $screen->instance()->getErrorBag()->first($field);

        $shown ? $this->assertSame($message, $first) : $this->assertNotSame($message, $first);
    }
}
