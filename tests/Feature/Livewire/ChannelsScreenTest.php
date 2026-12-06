<?php

namespace Tests\Feature\Livewire;

use App\Enums\ChannelStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Settings\ChannelCard;
use App\Livewire\Settings\Channels;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChannelsScreenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::ADMIN]);
    }

    /** @return array<string, array{UserRole}> */
    public static function papeisSemAcesso(): array
    {
        return [
            'supervisor' => [UserRole::SUPERVISOR],
            'atendente' => [UserRole::ATENDENTE],
        ];
    }

    #[DataProvider('papeisSemAcesso')]
    public function test_supervisor_e_atendente_nao_entram(UserRole $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)->get('/configuracoes/canais')->assertForbidden();
    }

    public function test_admin_ve_o_canal_e_o_status(): void
    {
        Channel::factory()->create([
            'name' => 'WhatsApp principal',
            'status' => ChannelStatus::WORKING,
        ]);

        $this->actingAs($this->admin())->get('/configuracoes/canais')
            ->assertOk()
            ->assertSee('WhatsApp principal')
            ->assertSee('Conectado');
    }

    public function test_horarios_sao_exibidos_no_fuso_de_sao_paulo(): void
    {
        $channel = Channel::factory()->create(['waha_session' => 'main']);
        $channel->forceFill(['last_event_at' => '2026-10-28 12:00:00'])->save();

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->assertSee('28/10/2026 09:00:00');
    }

    public function test_lista_um_cartao_por_canal(): void
    {
        Channel::factory()->create(['name' => 'Numero 1', 'waha_session' => 'um']);
        Channel::factory()->create(['name' => 'Numero 2', 'waha_session' => 'dois']);

        Livewire::actingAs($this->admin())->test(Channels::class)
            ->assertSeeLivewire(ChannelCard::class)
            ->assertSee('Numero 1')
            ->assertSee('Numero 2');
    }

    public function test_adiciona_segundo_canal_pelo_nome_da_sessao(): void
    {
        Channel::factory()->create(['waha_session' => 'um']);

        Livewire::actingAs($this->admin())->test(Channels::class)
            ->set('sessionName', 'dois')
            ->call('addChannel')
            ->assertHasNoErrors()
            ->assertSet('sessionName', '');

        $this->assertSame(2, Channel::query()->count());
        $this->assertSame('dois', Channel::query()->where('waha_session', 'dois')->sole()->name);
    }

    public function test_sessao_duplicada_e_rejeitada(): void
    {
        Channel::factory()->create(['waha_session' => 'um']);

        Livewire::actingAs($this->admin())->test(Channels::class)
            ->set('sessionName', 'um')
            ->call('addChannel')
            ->assertHasErrors('sessionName');

        $this->assertSame(1, Channel::query()->count());
    }

    public function test_nome_de_sessao_invalido_e_rejeitado(): void
    {
        Livewire::actingAs($this->admin())->test(Channels::class)
            ->set('sessionName', 'com espaco/e barra')
            ->call('addChannel')
            ->assertHasErrors('sessionName');

        $this->assertSame(0, Channel::query()->count());
    }

    public function test_conectar_chama_o_waha_e_marca_iniciando(): void
    {
        Http::fake(['*/api/sessions*' => Http::response(['status' => 'STARTING'], 200), '*/api/apps*' => Http::response([], 200)]);
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])->call('connect');

        $this->assertSame(ChannelStatus::STARTING, $channel->fresh()->status);
    }

    public function test_conectar_um_canal_nao_afeta_o_outro(): void
    {
        Http::fake(['*/api/sessions*' => Http::response(['status' => 'STARTING'], 200), '*/api/apps*' => Http::response([], 200)]);
        $first = Channel::factory()->create(['waha_session' => 'um']);
        $second = Channel::factory()->create(['waha_session' => 'dois']);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $first])->call('connect');

        $this->assertSame(ChannelStatus::STARTING, $first->fresh()->status);
        $this->assertSame(ChannelStatus::STOPPED, $second->fresh()->status);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/sessions/um') || ($request['name'] ?? null) === 'um');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/sessions/dois') || ($request['name'] ?? null) === 'dois');
    }

    public function test_waha_fora_do_ar_mostra_erro_e_nao_quebra(): void
    {
        Http::fake(['*/api/sessions*' => Http::response(['message' => 'fora do ar'], 500)]);
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->call('connect')
            ->assertSet('errorMessage', 'O WAHA respondeu com erro. Tente de novo em instantes.');
    }

    public function test_waha_fora_do_ar_no_poll_reporta_uma_vez_so(): void
    {
        Exceptions::fake();
        Http::fake(['*/api/sessions*' => Http::response(['message' => 'fora do ar'], 500)]);
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        $card = Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel]);

        foreach (range(1, 3) as $ignored) {
            $card->call('refreshStatus')
                ->assertSet('errorMessage', 'O WAHA respondeu com erro. Tente de novo em instantes.');
        }

        Exceptions::assertReportedCount(1);
    }

    public function test_erro_desconhecido_nao_mostra_o_texto_tecnico(): void
    {
        Http::fake(fn () => throw new \InvalidArgumentException('URI must include a scheme and host'));

        $this->connectComFalha()
            ->assertSet('errorMessage', 'Não foi possível falar com o WAHA. Tente de novo; se continuar, avise o administrador.');
    }

    public function test_waha_sem_resposta_tem_frase_propria(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7: Connection refused'));

        $this->connectComFalha()
            ->assertSet('errorMessage', 'O WAHA não respondeu. Confira se ele está no ar e tente de novo.');
    }

    public function test_waha_recusa_a_chave(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Unauthorized'], 401)]);

        $this->connectComFalha()
            ->assertSet('errorMessage', 'O WAHA recusou a chave de acesso (WAHA_API_KEY).');
    }

    private function connectComFalha(): Testable
    {
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        return Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])->call('connect');
    }

    public function test_qr_aparece_quando_a_sessao_pede_leitura(): void
    {
        Http::fake([
            '*/api/sessions/main' => Http::response(['status' => 'SCAN_QR_CODE'], 200),
            '*/auth/qr*' => Http::response('PNGDATA', 200, ['Content-Type' => 'image/png']),
        ]);
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::SCAN_QR_CODE]);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->call('refreshStatus')
            ->assertSet('qr', fn ($qr) => str_starts_with($qr, 'data:image/png;base64,'));
    }

    public function test_codigo_de_pareamento_aparece_sem_esconder_o_qr(): void
    {
        Http::fake([
            '*/auth/request-code' => Http::response(['code' => 'ABCD-ABCD'], 200),
            '*/auth/qr*' => Http::response('PNGDATA', 200, ['Content-Type' => 'image/png']),
        ]);
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::SCAN_QR_CODE]);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->set('pairingPhone', '+55 (16) 99812-4477')
            ->call('requestPairingCode')
            ->assertSet('pairingCode', 'ABCD-ABCD')
            ->assertSet('qr', fn ($qr) => str_starts_with($qr, 'data:image/png;base64,'));

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/auth/request-code')
            && $request['phoneNumber'] === '5516998124477');
    }

    public function test_importacao_de_historico_vem_desligada_e_e_gravada_na_conexao(): void
    {
        Http::fake(['*/api/sessions*' => Http::response(['status' => 'STARTING'], 200), '*/api/apps*' => Http::response([], 200)]);
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->assertSet('backfill', false)
            ->assertSet('backfillDays', 5)
            ->set('backfill', true)
            ->call('connect');

        $this->assertSame(5, $channel->fresh()->backfill_days);
    }

    public function test_campo_de_dias_e_a_palavra_dias_quebram_de_linha_juntos(): void
    {
        $html = Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => Channel::factory()->create(['waha_session' => 'main'])])->html();

        $this->assertSame(1, preg_match('/data-testid="backfill-days"[^>]*>(.*?)<\/span>\s*<\/div>/s', $html, $m), 'grupo ausente');
        $this->assertStringContainsString('Quantos dias importar', $m[1]);
        $this->assertStringContainsString('>dias<', $m[0]);
    }

    public function test_importacao_de_historico_aceita_no_maximo_30_dias(): void
    {
        Http::fake(['*/api/sessions*' => Http::response(['status' => 'STARTING'], 200), '*/api/apps*' => Http::response([], 200)]);
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        $card = Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->set('backfill', true)
            ->set('backfillDays', 31)
            ->call('connect')
            ->assertHasErrors(['backfillDays'])
            ->assertSee('No máximo 30 dias');

        $this->assertSame(0, $channel->fresh()->backfill_days);
        $card->set('backfillDays', 30)->call('connect')->assertHasNoErrors();
        $this->assertSame(30, $channel->fresh()->backfill_days);
    }

    public function test_envia_texto_de_teste_normalizando_o_telefone(): void
    {
        Http::fake([
            '*/api/sendText' => Http::response(['id' => 'ABC123'], 201),
            '*/presence' => Http::response([], 200),
        ]);
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::WORKING]);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->set('testPhone', '+55 (16) 99812-4477')
            ->set('testText', 'Teste do painel')
            ->call('sendTest')
            ->assertSet('sentMessage', 'Enviado: ABC123');

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/sendText')
            && $request['chatId'] === '5516998124477@c.us'
            && $request['text'] === 'Teste do painel');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/presence')
            && $request['presence'] === 'offline');
    }

    public function test_telefone_invalido_nao_chama_o_waha(): void
    {
        Http::fake();
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->set('testPhone', '123')
            ->set('testText', 'oi')
            ->call('sendTest')
            ->assertHasErrors('testPhone');

        Http::assertNothingSent();
    }

    public function test_admin_renomeia_o_canal_existente(): void
    {
        $channel = Channel::factory()->create(['name' => 'Antigo', 'waha_session' => 'main']);

        Livewire::actingAs($this->admin())
            ->test(ChannelCard::class, ['channel' => $channel])
            ->set('channelName', 'Comercial')
            ->call('rename');

        $this->assertSame('Comercial', $channel->fresh()->name);
    }

    private function ticketOn(Channel $channel, TicketStatus $status = TicketStatus::AGUARDANDO): Ticket
    {
        return Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => Contact::factory()->create()->id, 'status' => $status]);
    }

    public function test_desativar_apaga_a_sessao_no_waha(): void
    {
        Http::fake(['*/api/sessions/main' => Http::response([], 200)]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->call('ask', 'deactivate')->assertSet('confirming', 'deactivate')
            ->call('deactivate')->assertSet('confirming', null);

        $this->assertFalse($channel->fresh()->active);
        $this->assertSame(ChannelStatus::STOPPED, $channel->fresh()->status);
        Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/api/sessions/main'));
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/logout') || str_ends_with($request->url(), '/stop'));
    }

    public function test_canal_desativado_em_aguardando_qr_nao_busca_qr_nem_alerta(): void
    {
        Notification::fake();
        Http::fake(fn ($request) => str_contains($request->url(), '/auth/qr') ? Http::response(['value' => 'abc'], 200) : Http::response(['status' => 'SCAN_QR_CODE'], 200));
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main', 'active' => false]);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->call('refreshStatus')->assertSet('qrValue', null)->assertSet('qr', null);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/auth/qr'));
        Notification::assertNothingSent();
    }

    public function test_confirmacao_mostra_a_contagem_de_tickets_abertos(): void
    {
        $channel = Channel::factory()->connected()->create();
        $this->ticketOn($channel);
        $this->ticketOn($channel, TicketStatus::EM_ATENDIMENTO);
        $this->ticketOn($channel, TicketStatus::ENCERRADO);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->call('ask', 'deactivate')->assertSee('2 tickets abertos');
    }

    public function test_reativar_marca_ativo_e_inicia_a_sessao(): void
    {
        Http::fake(fn ($request) => match (true) {
            str_contains($request->url(), '/api/apps') => Http::response([], $request->method() === 'GET' ? 200 : 201),
            $request->method() === 'GET' => Http::response(['message' => 'not found'], 404),
            default => Http::response(['status' => 'STARTING'], 201),
        });
        $channel = Channel::factory()->create(['waha_session' => 'main', 'active' => false]);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])->call('reactivate');

        $this->assertTrue($channel->fresh()->active);
        $this->assertSame(ChannelStatus::STARTING, $channel->fresh()->status);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/api/sessions') && ($request['name'] ?? null) === 'main');
    }

    public function test_reativar_com_waha_fora_mantem_ativo_e_mostra_o_erro(): void
    {
        Http::fake(['*' => Http::response(['message' => 'fora do ar'], 500)]);
        $channel = Channel::factory()->create(['waha_session' => 'main', 'active' => false]);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->call('reactivate')->assertSet('errorMessage', fn ($message) => str_contains((string) $message, 'WAHA'));

        $this->assertTrue($channel->fresh()->active);
    }

    public function test_excluir_sessao_remove_no_waha_e_mantem_canal_e_tickets(): void
    {
        Http::fake(['*/api/sessions/main' => Http::response([], 200)]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $ticket = $this->ticketOn($channel);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->call('ask', 'delete-session')->call('deleteSession')
            ->assertSet('sessionMissing', true)->assertSet('errorMessage', null);

        Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/api/sessions/main'));
        $this->assertSame(ChannelStatus::STOPPED, $channel->fresh()->status);
        $this->assertSame($channel->id, $ticket->fresh()->channel_id);
    }

    public function test_excluir_sessao_com_404_nao_e_erro(): void
    {
        Http::fake(['*/api/sessions/main' => Http::response(['message' => 'not found'], 404)]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->call('deleteSession')->assertSet('errorMessage', null);

        $this->assertSame(ChannelStatus::STOPPED, $channel->fresh()->status);
    }

    public function test_refresh_com_sessao_inexistente_mostra_sessao_removida_sem_erro(): void
    {
        Http::fake(['*/api/sessions/main' => Http::response(['message' => 'not found'], 404)]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->call('refreshStatus')->assertSet('sessionMissing', true)->assertSet('errorMessage', null);

        $this->assertSame(ChannelStatus::STOPPED, $channel->fresh()->status);
    }

    public function test_readicionar_a_mesma_sessao_reaproveita_o_canal_e_os_tickets(): void
    {
        Http::fake(fn ($request) => match (true) {
            str_contains($request->url(), '/api/apps') => Http::response([], $request->method() === 'GET' ? 200 : 201),
            $request->method() === 'GET' => Http::response(['message' => 'not found'], 404),
            default => Http::response(['status' => 'STARTING'], 201),
        });
        $channel = Channel::factory()->create(['waha_session' => 'main']);
        $ticket = $this->ticketOn($channel);

        Livewire::actingAs($this->admin())->test(Channels::class)
            ->set('sessionName', 'main')->call('addChannel')->assertHasErrors(['sessionName' => 'unique']);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])->call('connect');

        Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/api/sessions') && ($request['name'] ?? null) === 'main');
        $this->assertSame(1, Channel::query()->count());
        $this->assertSame($channel->id, $ticket->fresh()->channel_id);
    }

    public function test_apagar_canal_remove_a_sessao_no_waha_antes_e_falha_do_waha_mantem_o_canal(): void
    {
        Http::fake(['*/api/sessions/vazio' => Http::sequence()->push([], 200)->push(['message' => 'boom'], 500)]);
        $first = Channel::factory()->connected()->create(['waha_session' => 'vazio']);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $first])
            ->call('deleteChannel')->assertDispatched('channel-deleted');

        Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/api/sessions/vazio'));
        $this->assertNull(Channel::query()->find($first->id));

        $second = Channel::factory()->connected()->create(['waha_session' => 'vazio']);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $second])
            ->call('deleteChannel')->assertNotDispatched('channel-deleted')
            ->assertSet('errorMessage', fn ($message) => str_contains((string) $message, 'WAHA'));

        $this->assertNotNull(Channel::query()->find($second->id), 'se o WAHA falhar, o canal fica');
    }

    public function test_apagar_canal_so_vazio(): void
    {
        Http::fake(['*/api/sessions/*' => Http::response([], 200)]);
        $empty = Channel::factory()->create(['waha_session' => 'vazio']);
        $used = Channel::factory()->create(['waha_session' => 'usado']);
        $this->ticketOn($used, TicketStatus::ENCERRADO);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $empty])
            ->call('deleteChannel')->assertDispatched('channel-deleted');
        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $used])
            ->call('deleteChannel')->assertNotDispatched('channel-deleted')
            ->assertSet('errorMessage', fn ($message) => str_contains($message, 'histórico'));

        $this->assertNull(Channel::query()->find($empty->id));
        $this->assertNotNull(Channel::query()->find($used->id));
    }

    private function fakeQr(string $status, int $rawStatus = 200): void
    {
        Http::fake(fn ($request) => match (true) {
            str_contains($request->url(), '/auth/qr') && ($request['format'] ?? null) === 'raw' => Http::response($rawStatus === 200 ? ['value' => 'abc,def'] : [], $rawStatus),
            str_contains($request->url(), '/auth/qr') => Http::response('PNGDATA', 200, ['Content-Type' => 'image/png']),
            default => Http::response(['status' => $status], 200),
        });
    }

    public function test_refresh_status_guarda_o_texto_cru_do_qr(): void
    {
        $this->fakeQr('SCAN_QR_CODE');
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::SCAN_QR_CODE]);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->call('refreshStatus')->assertSet('qrValue', 'abc,def')->assertSet('qr', null);
    }

    public function test_qr_raw_falho_usa_o_png_do_waha(): void
    {
        $this->fakeQr('SCAN_QR_CODE', 422);
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::SCAN_QR_CODE]);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->call('refreshStatus')->assertSet('qrValue', null)
            ->assertSet('qr', fn ($qr) => str_starts_with((string) $qr, 'data:image/png'));
    }

    public function test_falha_no_desenho_do_navegador_cai_no_png(): void
    {
        $this->fakeQr('SCAN_QR_CODE');
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::SCAN_QR_CODE]);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->call('refreshStatus')->call('qrFallback')
            ->assertSet('qrValue', null)->assertSet('qr', fn ($qr) => str_starts_with((string) $qr, 'data:image/png'))
            ->call('refreshStatus')->assertSet('qrValue', null);
    }

    public function test_qr_some_quando_conecta(): void
    {
        $this->fakeQr('WORKING');
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::SCAN_QR_CODE]);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->set('qr', 'data:image/png;base64,AAA')->set('qrValue', 'abc')
            ->call('refreshStatus')->assertSet('qr', null)->assertSet('qrValue', null);
    }

    public function test_poll_grava_o_numero_e_o_cartao_mostra_a_troca(): void
    {
        Http::fake(['*/api/sessions/main' => Http::sequence()
            ->push(['status' => 'WORKING', 'me' => ['id' => '5516999990001@c.us']], 200)
            ->push(['status' => 'WORKING', 'me' => ['id' => '5516988887777@c.us']], 200)]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main', 'phone' => null]);

        $card = Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->call('refreshStatus')->assertSee('(16) 99999-0001')->assertDontSee('número ainda não lido');

        $card->call('refreshStatus')->assertSee('Número alterado')->assertSee('(16) 98888-7777');

        $this->assertSame('5516999990001', $channel->fresh()->previous_phone);
    }

    public function test_tela_mostra_o_aviso_de_failover_e_o_webhook(): void
    {
        Channel::factory()->create();

        $this->actingAs($this->admin())->get('/configuracoes/canais')->assertOk()
            ->assertSee('Sem failover entre números')
            ->assertSee('Webhook de entrada')
            ->assertSee(url('/webhooks/waha'))
            ->assertSee('o mesmo nome de sessão');
    }

    public function test_cartao_conectado_com_historico_mostra_as_acoes_certas(): void
    {
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $this->ticketOn($channel, TicketStatus::ENCERRADO);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->assertSee(['Engine', 'Sessão', 'Último evento', 'Reconectar', 'Desconectar', 'Desativar', 'Excluir sessão'])
            ->assertDontSee('Apagar canal')
            ->assertDontSee('Reativar');
    }

    public function test_cartao_de_canal_vazio_oferece_apagar_canal(): void
    {
        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => Channel::factory()->create()])
            ->assertSee('Apagar canal')->assertSee('Conectar');
    }

    public function test_cartao_aguardando_qr_oferece_gerar_novo_qr(): void
    {
        $channel = Channel::factory()->create(['status' => ChannelStatus::SCAN_QR_CODE]);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])->assertSee('Gerar novo QR');
    }

    public function test_cartao_desativado_mostra_reativar_e_esconde_conectar(): void
    {
        $channel = Channel::factory()->create(['active' => false]);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->assertSee('Desativado')->assertSee('Reativar')->assertSee('Excluir sessão')
            ->assertDontSee('Desconectar')->assertDontSee('Desativar');
    }

    public function test_cartao_mostra_sessao_removida_e_a_confirmacao(): void
    {
        Http::fake(['*/api/sessions/main' => Http::response(['message' => 'not found'], 404)]);
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->call('refreshStatus')->assertSee('Sessão removida')
            ->call('ask', 'delete-session')->assertSee('Confirmar')->assertSee('Cancelar');
    }

    public function test_ask_recusa_acao_desconhecida(): void
    {
        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => Channel::factory()->create()])
            ->call('ask', 'drop')->assertSet('confirming', null);
    }

    public function test_mais_opcoes_preserva_o_estado_aberto_entre_os_polls(): void
    {
        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => Channel::factory()->create()])
            ->assertSeeHtml('<details wire:ignore.self');
    }

    private function xpath(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($dom);
    }

    private function panel(string $title): string
    {
        return '//*[@data-panel][./*[@data-panel-header]//h2[normalize-space()="'.$title.'"]]';
    }

    public function test_canais_no_painel_do_desenho(): void
    {
        Channel::factory()->connected()->create(['name' => 'Comercial', 'waha_session' => 'comercial', 'phone' => '5516999990001']);
        Channel::factory()->create(['name' => 'Financeiro', 'waha_session' => 'financeiro']);

        $xpath = $this->xpath($this->actingAs($this->admin())->get('/configuracoes/canais')->getContent());

        $this->assertSame(1, $xpath->query('//*[@role="note"][not(ancestor::*[@data-panel])][.//p[normalize-space()="Sem failover entre números"]]')->length);

        $comercial = $this->panel('Comercial');
        $this->assertSame(1, $xpath->query($comercial.'/*[@data-panel-header]//*[@data-panel-subtitle][normalize-space()="'.Channel::query()->where('name', 'Comercial')->sole()->phoneLabel().'"]')->length);
        $this->assertSame(1, $xpath->query($comercial.'/*[@data-panel-header]//*[@data-panel-actions]//*[@data-status-tone="ok"][contains(., "Conectado")]')->length);
        $this->assertSame(1, $xpath->query($this->panel('Financeiro').'/*[@data-panel-header]//*[@data-panel-subtitle][normalize-space()="número ainda não lido"]')->length);

        $this->assertSame(1, $xpath->query($this->panel('Adicionar número').'//input[@*[name()="wire:model"]="sessionName"]')->length);
        $this->assertSame(1, $xpath->query($this->panel('Webhook de entrada').'//*[@data-status-tone]')->length);
        $this->assertSame(1, $xpath->query($this->panel('Últimos eventos'))->length);
    }

    public function test_cartao_conectado_nao_consulta_o_waha_a_cada_5s(): void
    {
        $channel = Channel::factory()->connected()->create(['name' => 'Comercial']);

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->assertDontSeeHtml('wire:poll.5s');
    }

    public function test_cartao_volta_a_consultar_quando_o_canal_cai(): void
    {
        $channel = Channel::factory()->connected()->create(['name' => 'Comercial']);
        $card = Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])->assertDontSeeHtml('wire:poll.5s');

        // Direto no banco, sem o observer (alertas e jobs não importam aqui): o cartão relê o canal no próximo request.
        Channel::query()->whereKey($channel->id)->update(['status' => ChannelStatus::STOPPED->value]);

        $card->dispatch('echo-private:inbox,.channel.status', ['channel_id' => $channel->id, 'status' => 'STOPPED'])
            ->assertSeeHtml('wire:poll.5s="refreshStatus"');
    }

    public function test_cartao_relê_o_canal_quando_o_tempo_real_reconecta(): void
    {
        $channel = Channel::factory()->connected()->create(['name' => 'Comercial']);
        $card = Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])->assertDontSeeHtml('wire:poll.5s');

        // A queda do websocket perdeu o evento `channel.status`: o banco já mudou e só o reconectar avisa a tela.
        Channel::query()->whereKey($channel->id)->update(['status' => ChannelStatus::STOPPED->value]);

        $card->dispatch('alerts-refresh')
            ->assertSeeHtml('wire:poll.5s="refreshStatus"');
    }

    public function test_recuperacao_pedida_no_canal_conectado_segue_com_o_poll_do_resultado(): void
    {
        Queue::fake();
        $channel = Channel::factory()->connected()->create();

        Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
            ->call('recover')
            ->assertSeeHtml('wire:poll.3s="checkRecoverResult"')
            ->assertDontSeeHtml('wire:poll.5s');
    }

    public function test_cartao_do_canal_mantem_os_estados(): void
    {
        $qr = Channel::factory()->create(['name' => 'Financeiro', 'status' => ChannelStatus::SCAN_QR_CODE]);
        $html = Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $qr])->set('qrValue', 'abc')->html();
        $xpath = $this->xpath($html);

        $root = '//*[@data-panel][./*[@data-panel-header]//h2[normalize-space()="Financeiro"]]';
        $this->assertSame(1, $xpath->query($root)->length, 'o painel é a raiz');
        $this->assertSame(1, $xpath->query($root.'/*[@data-channel-poll][@*[name()="wire:poll.5s"]="refreshStatus"]')->length, 'QR em leitura consulta a cada 5 s');
        $this->assertSame(0, $xpath->query('//*[@data-panel][@*[name()="wire:poll.5s"]]')->length);
        $this->assertSame(1, $xpath->query($root.'//*[@x-ref="canvas"][@*[name()="wire:ignore"]]')->length);
        $this->assertSame(1, $xpath->query($root.'//*[contains(., "O QR é renovado automaticamente.")][not(*)]')->length);
        $this->assertSame(1, $xpath->query($root.'//button[@*[name()="wire:click"]="connect"][contains(., "Gerar novo QR")]')->length);
        $this->assertSame(1, $xpath->query($root.'//details[@*[name()="wire:ignore.self"]]//p[normalize-space()="Conectar com código de pareamento"]')->length);

        $off = Channel::factory()->create(['name' => 'Parado', 'waha_session' => 'parado', 'active' => false]);
        $xpath = $this->xpath(Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $off])->call('ask', 'deactivate')->html());

        $root = $this->panel('Parado');
        $this->assertSame(1, $xpath->query($root.'/*[@data-panel-header]//*[@data-status-tone="neutral"][contains(., "Desativado")]')->length);
        $this->assertSame(1, $xpath->query($root.'//button[@*[name()="wire:click"]="reactivate"]')->length);
        $this->assertSame(1, $xpath->query($root.'//*[@role="alert"]//button[@*[name()="wire:click"]="deactivate"][contains(., "Confirmar Desativar")]')->length);
    }

    public function test_acoes_do_canal_ficam_no_menu_e_so_reconectar_e_importar_a_vista(): void
    {
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $this->ticketOn($channel, TicketStatus::ENCERRADO);
        $xpath = $this->xpath(Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])->html());
        $act = fn (string $call) => '//*[@*[name()="wire:click"]="'.$call.'"]';

        $this->assertSame(1, $xpath->query('//button[@aria-label="Mais ações do canal"]')->length);
        foreach (['connect', 'importNow'] as $call) {
            $this->assertSame(1, $xpath->query($act($call).'[not(ancestor::*[@data-flux-menu])]')->length, $call);
        }
        foreach (["ask('disconnect')", "ask('deactivate')", "ask('delete-session')", 'recover'] as $call) {
            $this->assertSame(1, $xpath->query($act($call))->length, $call);
            $this->assertSame(1, $xpath->query('//*[@data-flux-menu]'.$act($call))->length, $call.' dentro do menu');
        }
        foreach (['disconnect', 'deactivate', 'delete-session'] as $call) {
            $this->assertSame(1, $xpath->query('//*[@data-flux-menu]'.$act("ask('$call')").'[@data-testid="acao-destrutiva"]')->length, $call.' em danger');
        }
        $this->assertSame(0, $xpath->query('//*[@data-flux-menu]'.$act('recover').'[@data-testid="acao-destrutiva"]')->length);
        $this->assertSame(1, $xpath->query('//p[contains(., "Para buscar, use Recuperar mensagens no menu Mais ações")]')->length);
    }

    public function test_acoes_destrutivas_do_menu_ficam_vermelhas_em_repouso(): void
    {
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $this->ticketOn($channel, TicketStatus::ENCERRADO);
        $xpath = $this->xpath(Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])->html());

        $itens = $xpath->query('//*[@data-flux-menu]//*[@data-testid="acao-destrutiva"]');
        $this->assertSame(3, $itens->length);
        foreach ($itens as $item) {
            $this->assertMatchesRegularExpression('/(?<![\w-])text-danger!?(?![\w-])/', $item->getAttribute('class'), $item->textContent);
        }
        $this->assertDoesNotMatchRegularExpression('/text-danger/', (string) $xpath->query('//*[@data-flux-menu]//*[@*[name()="wire:click"]="recover"]')->item(0)?->getAttribute('class'));
    }

    public function test_cancelar_a_confirmacao_devolve_o_foco_ao_menu_mais_acoes(): void
    {
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $xpath = $this->xpath(Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])->call('ask', 'disconnect')->html());

        $this->assertSame(1, $xpath->query('//*[@x-data="channelActions"]//button[@aria-label="Mais ações do canal"][@data-channel-more]')->length);
        $this->assertSame(1, $xpath->query('//*[@x-data="channelActions"]//*[@role="alert"]//button[@*[name()="wire:click"]="cancel"][@*[name()="x-on:click"]="focusMore"]')->length);
    }

    public function test_desconectar_pede_confirmacao_e_so_desconecta_ao_confirmar(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $card = Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel]);

        $card->assertDontSee('O WhatsApp para de receber e enviar mensagens até você conectar de novo.')
            ->call('ask', 'disconnect')
            ->assertSet('confirming', 'disconnect')
            ->assertSee('O WhatsApp para de receber e enviar mensagens até você conectar de novo.');
        Http::assertNothingSent();

        $card->call('disconnect')->assertSet('confirming', null);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'main'));
    }
}
