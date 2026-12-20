<?php

namespace Tests\Feature\Livewire;

use App\Enums\ChannelStatus;
use App\Enums\TicketStatus;
use App\Livewire\Settings\ChannelCard;
use App\Livewire\Settings\Channels;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Waha\WahaRequestException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_unique;
use function array_values;
use function range;
use function str_contains;
use function str_ends_with;
use function str_repeat;
use function str_starts_with;

class ChannelsScreenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
    }

    public function test_horarios_sao_exibidos_no_fuso_de_sao_paulo(): void
    {
        $channel = Channel::factory()->create(['waha_session' => 'main']);
        $channel->forceFill(['last_event_at' => '2026-10-28 12:00:00'])->save();

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
            ->assertSee('28/10/2026 09:00:00');
    }

    public function test_lista_um_cartao_por_canal(): void
    {
        Channel::factory()->create(['name' => 'Numero 1', 'waha_session' => 'um']);
        Channel::factory()->create(['name' => 'Numero 2', 'waha_session' => 'dois']);

        Livewire::actingAs(User::factory()->admin()->create())->test(Channels::class)
            ->assertSee('Numero 1')
            ->assertSee('Numero 2');
    }

    public function test_canal_apagado_em_outro_cartao_sai_da_lista(): void
    {
        $fica = Channel::factory()->create(['waha_session' => 'fica']);
        $sai = Channel::factory()->create(['waha_session' => 'sai']);
        $tela = Livewire::actingAs(User::factory()->admin()->create())->test(Channels::class);
        $this->assertCount(2, $tela->viewData('channels'));

        $sai->delete();
        $tela->dispatch('channel-deleted');

        $this->assertSame([$fica->id], $tela->viewData('channels')->modelKeys());
    }

    public function test_adiciona_segundo_canal_pelo_nome_da_sessao(): void
    {
        Channel::factory()->create(['waha_session' => 'um']);

        Livewire::actingAs(User::factory()->admin()->create())->test(Channels::class)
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

        Livewire::actingAs(User::factory()->admin()->create())->test(Channels::class)
            ->set('sessionName', 'um')
            ->call('addChannel')
            ->assertHasErrors('sessionName');

        $this->assertSame(1, Channel::query()->count());
    }

    public function test_nome_de_sessao_invalido_e_rejeitado(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(Channels::class)
            ->set('sessionName', 'com espaco/e barra')
            ->call('addChannel')
            ->assertHasErrors('sessionName');

        $this->assertSame(0, Channel::query()->count());
    }

    public function test_conectar_um_canal_nao_afeta_o_outro(): void
    {
        Http::fake(['*/api/sessions*' => Http::response(['status' => 'STARTING'], 200), '*/api/apps*' => Http::response([], 200)]);
        $first = Channel::factory()->create(['waha_session' => 'um']);
        $second = Channel::factory()->create(['waha_session' => 'dois']);

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $first])->call('connect');

        $this->assertSame(ChannelStatus::STARTING, $first->fresh()->status);
        $this->assertSame(ChannelStatus::STOPPED, $second->fresh()->status);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/sessions/um') || ($request['name'] ?? null) === 'um');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/sessions/dois') || ($request['name'] ?? null) === 'dois');
    }

    public function test_waha_fora_do_ar_mostra_erro_e_nao_quebra(): void
    {
        Http::fake(['*/api/sessions*' => Http::response(['message' => 'fora do ar'], 500)]);
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
            ->call('connect')
            ->assertSet('errorMessage', 'O WAHA respondeu com erro. Tente de novo em instantes.');
    }

    public function test_waha_fora_do_ar_no_poll_reporta_uma_vez_so(): void
    {
        Exceptions::fake();
        Http::fake(['*/api/sessions*' => Http::response(['message' => 'fora do ar'], 500)]);
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        $card = Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel]);

        foreach (range(1, 3) as $ignored) {
            $card->call('refreshStatus')
                ->assertSet('errorMessage', 'O WAHA respondeu com erro. Tente de novo em instantes.');
        }

        Exceptions::assertReportedCount(1);
    }

    /** O poll repete a cada 5 s e prende um worker do FPM enquanto espera: status e QR não esperam o WAHA mais de 5 s. */
    public function test_poll_nao_espera_o_waha_mais_de_5_segundos(): void
    {
        $timeouts = [];
        Http::fake(function ($request, array $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'] ?? null;

            return str_contains($request->url(), '/auth/qr') ? Http::response(['value' => 'qr-cru'], 200) : Http::response(['status' => 'SCAN_QR_CODE'], 200);
        });
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])->call('refreshStatus')->assertSet('qrValue', 'qr-cru');

        $this->assertNotEmpty($timeouts);
        $this->assertSame([5], array_values(array_unique($timeouts)));
    }

    public function test_erro_desconhecido_nao_mostra_o_texto_tecnico(): void
    {
        Http::fake(fn () => throw new InvalidArgumentException('URI must include a scheme and host'));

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

    /** @return array<string, array{string}> */
    public static function acoesQueFalamComOWaha(): array
    {
        return [
            'desconectar' => ['disconnect'],
            'desativar' => ['deactivate'],
            'excluir sessao' => ['deleteSession'],
            'codigo de pareamento' => ['requestPairingCode'],
            'mensagem de teste' => ['sendTest'],
        ];
    }

    #[DataProvider('acoesQueFalamComOWaha')]
    public function test_waha_em_500_mostra_o_erro_na_acao_do_cartao_e_nao_marca_sucesso(string $acao): void
    {
        Http::fake(['*' => Http::response(['message' => 'fora do ar'], 500)]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
            ->set('pairingPhone', '5511999998888')->set('testPhone', '5511999998888')
            ->call($acao)
            ->assertSet('errorMessage', 'O WAHA respondeu com erro. Tente de novo em instantes.')
            ->assertSet('sessionMissing', false)->assertSet('pairingCode', null)->assertSet('sentMessage', null);
    }

    public function test_cancelar_fecha_a_confirmacao_sem_chamar_o_waha(): void
    {
        Http::fake();
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
            ->call('ask', 'deactivate')->assertSet('confirming', 'deactivate')
            ->call('cancel')->assertSet('confirming', null);

        Http::assertNothingSent();
        $this->assertTrue($channel->fresh()?->active);
    }

    public function test_qr_que_nao_chega_limpa_o_qr_antigo_e_mostra_o_erro(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7: Connection refused'));
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::SCAN_QR_CODE]);

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
            ->set('qr', 'data:image/png;base64,AAA')->set('qrValue', 'abc,def')
            ->call('qrFallback')
            ->assertSet('qr', null)->assertSet('qrValue', null)
            ->assertSet('errorMessage', 'O WAHA não respondeu. Confira se ele está no ar e tente de novo.');
    }

    private function connectComFalha(): Testable
    {
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        return Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])->call('connect');
    }

    public function test_codigo_de_pareamento_aparece_sem_esconder_o_qr(): void
    {
        Http::fake([
            '*/auth/request-code' => Http::response(['code' => 'ABCD-ABCD'], 200),
            '*/auth/qr*' => Http::response('PNGDATA', 200, ['Content-Type' => 'image/png']),
        ]);
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::SCAN_QR_CODE]);

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
            ->set('pairingPhone', '+55 (16) 99812-4477')
            ->call('requestPairingCode')
            ->assertSet('pairingCode', 'ABCD-ABCD')
            ->assertSet('qr', fn ($qr) => str_starts_with($qr, 'data:image/png;base64,'));

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/auth/request-code')
            && $request['phoneNumber'] === '5516998124477');
    }

    public function test_importacao_de_historico_aceita_no_maximo_30_dias(): void
    {
        Http::fake(['*/api/sessions*' => Http::response(['status' => 'STARTING'], 200), '*/api/apps*' => Http::response([], 200)]);
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        $card = Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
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

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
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

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
            ->set('testPhone', '123')
            ->set('testText', 'oi')
            ->call('sendTest')
            ->assertHasErrors('testPhone');

        Http::assertNothingSent();
    }

    public function test_admin_renomeia_o_canal_existente(): void
    {
        $channel = Channel::factory()->create(['name' => 'Antigo', 'waha_session' => 'main']);

        Livewire::actingAs(User::factory()->admin()->create())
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

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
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

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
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

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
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

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])->call('reactivate');

        $this->assertTrue($channel->fresh()->active);
        $this->assertSame(ChannelStatus::STARTING, $channel->fresh()->status);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/api/sessions') && ($request['name'] ?? null) === 'main');
    }

    public function test_reativar_com_waha_fora_mantem_ativo_e_mostra_o_erro(): void
    {
        Http::fake(['*' => Http::response(['message' => 'fora do ar'], 500)]);
        $channel = Channel::factory()->create(['waha_session' => 'main', 'active' => false]);

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
            ->call('reactivate')->assertSet('errorMessage', fn ($message) => str_contains((string) $message, 'WAHA'));

        $this->assertTrue($channel->fresh()->active);
    }

    public function test_excluir_sessao_remove_no_waha_e_mantem_canal_e_tickets(): void
    {
        Http::fake(['*/api/sessions/main' => Http::response([], 200)]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $ticket = $this->ticketOn($channel);

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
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

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
            ->call('deleteSession')->assertSet('errorMessage', null);

        $this->assertSame(ChannelStatus::STOPPED, $channel->fresh()->status);
    }

    public function test_refresh_com_sessao_inexistente_mostra_sessao_removida_sem_erro(): void
    {
        Http::fake(['*/api/sessions/main' => Http::response(['message' => 'not found'], 404)]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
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

        Livewire::actingAs(User::factory()->admin()->create())->test(Channels::class)
            ->set('sessionName', 'main')->call('addChannel')->assertHasErrors(['sessionName' => 'unique']);

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])->call('connect');

        Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/api/sessions') && ($request['name'] ?? null) === 'main');
        $this->assertSame(1, Channel::query()->count());
        $this->assertSame($channel->id, $ticket->fresh()->channel_id);
    }

    public function test_apagar_canal_remove_a_sessao_no_waha_antes_e_falha_do_waha_mantem_o_canal(): void
    {
        Http::fake(['*/api/sessions/vazio' => Http::sequence()->push([], 200)->push(['message' => 'boom'], 500)]);
        $first = Channel::factory()->connected()->create(['waha_session' => 'vazio']);

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $first])
            ->call('deleteChannel')->assertDispatched('channel-deleted');

        Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/api/sessions/vazio'));
        $this->assertNull(Channel::query()->find($first->id));

        $second = Channel::factory()->connected()->create(['waha_session' => 'vazio']);

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $second])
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

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $empty])
            ->call('deleteChannel')->assertDispatched('channel-deleted');
        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $used])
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

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
            ->call('refreshStatus')->assertSet('qrValue', 'abc,def')->assertSet('qr', null);
    }

    public function test_qr_raw_falho_usa_o_png_do_waha(): void
    {
        $this->fakeQr('SCAN_QR_CODE', 422);
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::SCAN_QR_CODE]);

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
            ->call('refreshStatus')->assertSet('qrValue', null)
            ->assertSet('qr', fn ($qr) => str_starts_with((string) $qr, 'data:image/png'));
    }

    public function test_falha_no_desenho_do_navegador_cai_no_png(): void
    {
        $this->fakeQr('SCAN_QR_CODE');
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::SCAN_QR_CODE]);

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
            ->call('refreshStatus')->call('qrFallback')
            ->assertSet('qrValue', null)->assertSet('qr', fn ($qr) => str_starts_with((string) $qr, 'data:image/png'))
            ->call('refreshStatus')->assertSet('qrValue', null);
    }

    public function test_qr_some_quando_conecta(): void
    {
        $this->fakeQr('WORKING');
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::SCAN_QR_CODE]);

        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
            ->set('qr', 'data:image/png;base64,AAA')->set('qrValue', 'abc')
            ->call('refreshStatus')->assertSet('qr', null)->assertSet('qrValue', null);
    }

    public function test_poll_grava_o_numero_e_o_cartao_mostra_a_troca(): void
    {
        Http::fake(['*/api/sessions/main' => Http::sequence()
            ->push(['status' => 'WORKING', 'me' => ['id' => '5516999990001@c.us']], 200)
            ->push(['status' => 'WORKING', 'me' => ['id' => '5516988887777@c.us']], 200)]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main', 'phone' => null]);

        $card = Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel])
            ->call('refreshStatus')->assertSee('(16) 99999-0001')->assertDontSee('número ainda não lido');

        $card->call('refreshStatus')->assertSee('Número alterado')->assertSee('(16) 98888-7777');

        $this->assertSame('5516999990001', $channel->fresh()->previous_phone);
    }

    public function test_tela_mostra_o_aviso_de_failover_e_o_webhook(): void
    {
        Channel::factory()->create();

        $this->actingAs(User::factory()->admin()->create())->get('/configuracoes/canais')->assertOk()
            ->assertSee(url('/webhooks/waha'));
    }

    public function test_ask_recusa_acao_desconhecida(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => Channel::factory()->create()])
            ->call('ask', 'drop')->assertSet('confirming', null);
    }

    public function test_desconectar_pede_confirmacao_e_so_desconecta_ao_confirmar(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $card = Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel]);

        $card->assertDontSee('O WhatsApp para de receber e enviar mensagens até você conectar de novo.')
            ->call('ask', 'disconnect')
            ->assertSet('confirming', 'disconnect')
            ->assertSee('O WhatsApp para de receber e enviar mensagens até você conectar de novo.');
        Http::assertNothingSent();

        $card->call('disconnect')->assertSet('confirming', null);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'main'));
    }

    private function cardOf(Channel $channel): Testable
    {
        return Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel]);
    }

    private function fakeSessionOk(): void
    {
        Http::fake(['*/api/sessions*' => Http::response(['status' => 'STARTING'], 200), '*/api/apps*' => Http::response([], 200)]);
    }

    public function test_conectar_limpa_os_avisos_anteriores_tambem_no_canal_desativado(): void
    {
        $this->fakeSessionOk();

        foreach ([true, false] as $active) {
            $channel = Channel::factory()->create(['waha_session' => $active ? 'ativo' : 'inativo', 'active' => $active]);

            $this->cardOf($channel)->set('errorMessage', 'erro antigo')->set('sentMessage', 'enviado antigo')->call('connect')
                ->assertSet('errorMessage', null)->assertSet('sentMessage', null);
        }
    }

    public function test_dias_da_importacao_da_conexao_vao_de_1_a_30_e_so_contam_com_a_caixa_marcada(): void
    {
        $this->fakeSessionOk();
        $channel = Channel::factory()->create(['waha_session' => 'main']);
        $card = $this->cardOf($channel)->set('backfill', true);

        foreach ([0, 31] as $dias) {
            $card->set('backfillDays', $dias)->call('connect')->assertHasErrors('backfillDays');
        }

        foreach ([1, 30] as $dias) {
            $card->set('backfillDays', $dias)->call('connect')->assertHasNoErrors();
            $this->assertSame($dias, $channel->fresh()?->backfill_days);
        }

        // Como no navegador: o campo vazio e o clique chegam na mesma requisição.
        $card->update(calls: [['method' => 'connect', 'params' => [], 'path' => '']], updates: ['backfillDays' => ''])->assertHasErrors(['backfillDays' => 'required']);

        // Com a caixa desmarcada o número é ignorado, mesmo fora da faixa.
        $card->set('backfill', false)->set('backfillDays', 99)->call('connect')->assertHasNoErrors();
        $this->assertSame(0, $channel->fresh()?->backfill_days);
    }

    public function test_renomear_apara_as_pontas_e_recusa_vazio_e_mais_de_60_caracteres(): void
    {
        $channel = Channel::factory()->create(['name' => 'Antigo', 'waha_session' => 'main']);
        $card = $this->cardOf($channel);

        foreach (['', str_repeat('a', 61)] as $nome) {
            $card->set('channelName', $nome)->call('rename')->assertHasErrors('channelName');
            $this->assertSame('Antigo', $channel->fresh()?->name);
        }

        $card->set('channelName', '  Comercial  ')->call('rename')->assertHasNoErrors();
        $this->assertSame('Comercial', $channel->fresh()?->name);

        $card->set('channelName', str_repeat('b', 60))->call('rename')->assertHasNoErrors();
        $this->assertSame(str_repeat('b', 60), $channel->fresh()?->name);
    }

    public function test_reativar_e_excluir_sessao_limpam_o_que_a_tela_mostrava(): void
    {
        $this->fakeSessionOk();
        $channel = Channel::factory()->create(['waha_session' => 'main', 'active' => false]);

        $this->cardOf($channel)->set('errorMessage', 'erro antigo')->call('reactivate')->assertSet('errorMessage', null);

        $this->cardOf($channel)
            ->set('errorMessage', 'erro antigo')->set('qr', 'png')->set('qrValue', 'cru')->set('pairingCode', 'ABCD-ABCD')->set('confirming', 'delete-session')
            ->call('deleteSession')
            ->assertSet('errorMessage', null)->assertSet('qr', null)->assertSet('qrValue', null)->assertSet('pairingCode', null)->assertSet('confirming', null)
            ->assertSet('sessionMissing', true);
    }

    public function test_estado_desconhecido_do_waha_nao_quebra_nem_mexe_no_qr(): void
    {
        Http::fake(['*/api/sessions*' => Http::response(['status' => 'ALGO_NOVO'], 200)]);
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::SCAN_QR_CODE]);

        $this->cardOf($channel)->set('qr', 'png')->set('qrValue', 'cru')
            ->call('refreshStatus')
            ->assertSet('errorMessage', null)->assertSet('qr', 'png')->assertSet('qrValue', 'cru')->assertSet('sessionMissing', false);
    }

    public function test_codigo_de_pareamento_limpa_o_anterior_e_telefone_invalido_nao_chama_o_waha(): void
    {
        Http::fake();
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::SCAN_QR_CODE]);

        $this->cardOf($channel)->set('errorMessage', 'erro antigo')->set('pairingCode', 'ABCD-ABCD')->set('pairingPhone', '123')
            ->call('requestPairingCode')
            ->assertSet('errorMessage', null)->assertSet('pairingCode', null)->assertHasErrors('pairingPhone');

        Http::assertNothingSent();

        $inactive = Channel::factory()->create(['waha_session' => 'off', 'active' => false]);
        $this->cardOf($inactive)->set('errorMessage', 'erro antigo')->set('pairingCode', 'ABCD-ABCD')->call('requestPairingCode')
            ->assertSet('errorMessage', null)->assertSet('pairingCode', null);
        Http::assertNothingSent();
    }

    /** @return array<string, array{string, string, string, array<int, string>|string}> */
    public static function entradasDoTesteInvalidas(): array
    {
        return [
            'telefone vazio' => ['', 'oi', 'testPhone', ['required']],
            'texto vazio' => ['5511999998888', '', 'testText', ['required']],
            'texto com 4097' => ['5511999998888', str_repeat('a', 4097), 'testText', ['max']],
            'telefone com 11 digitos' => ['55119999988', 'oi', 'testPhone', 'Informe o telefone com DDI e DDD, só números.'],
            'telefone com 14 digitos' => ['55119999988889', 'oi', 'testPhone', 'Informe o telefone com DDI e DDD, só números.'],
        ];
    }

    #[DataProvider('entradasDoTesteInvalidas')]
    public function test_texto_de_teste_invalido_mostra_o_erro_no_campo_e_nao_chama_o_waha(string $telefone, string $texto, string $campo, array|string $regra): void
    {
        Http::fake();

        $this->cardOf(Channel::factory()->connected()->create(['waha_session' => 'main']))
            ->set('errorMessage', 'erro antigo')->set('sentMessage', 'enviado antigo')
            ->set('testPhone', $telefone)->set('testText', $texto)
            ->call('sendTest')
            ->assertHasErrors([$campo => $regra])->assertSet('errorMessage', null)->assertSet('sentMessage', null);

        Http::assertNothingSent();
    }

    public function test_texto_de_teste_aceita_telefone_de_12_e_13_digitos_e_texto_de_4096(): void
    {
        Http::fake(['*/api/sendText' => Http::response(['id' => 'ABC'], 201), '*/presence' => Http::response([], 200)]);
        $card = $this->cardOf(Channel::factory()->connected()->create(['waha_session' => 'main']));

        foreach (['551199999888', '5511999998888'] as $telefone) {
            $card->set('testPhone', $telefone)->set('testText', str_repeat('a', 4096))->call('sendTest')
                ->assertHasNoErrors()->assertSet('sentMessage', 'Enviado: ABC');
        }
    }

    public function test_falha_no_envio_de_teste_nao_marca_como_enviado(): void
    {
        Http::fake(['*' => Http::response([], 500)]);

        $this->cardOf(Channel::factory()->connected()->create(['waha_session' => 'main']))
            ->set('testPhone', '5511999998888')->call('sendTest')
            ->assertSet('sentMessage', null)
            ->assertSet('errorMessage', 'O WAHA respondeu com erro. Tente de novo em instantes.');
    }

    public function test_a_contagem_de_tickets_abertos_so_vale_na_confirmacao_de_ações_que_derrubam_o_canal(): void
    {
        $channel = Channel::factory()->create(['waha_session' => 'main']);
        $this->ticketOn($channel);
        $this->ticketOn($channel, TicketStatus::ENCERRADO);
        $card = $this->cardOf($channel);

        $this->assertSame(0, $card->viewData('openTickets'));
        $this->assertSame(1, $card->call('ask', 'deactivate')->viewData('openTickets'));
        $this->assertSame(0, $card->call('ask', 'delete-channel')->viewData('openTickets'));
        $this->assertSame(0, $card->call('cancel')->viewData('openTickets'));
    }

    /** @return array<string, array{int, string}> */
    public static function statusDoWaha(): array
    {
        $chave = 'O WAHA recusou a chave de acesso (WAHA_API_KEY).';
        $erro = 'O WAHA respondeu com erro. Tente de novo em instantes.';
        $outro = 'Não foi possível falar com o WAHA. Tente de novo; se continuar, avise o administrador.';

        return [
            '400' => [400, $outro],
            '401' => [401, $chave],
            '402' => [402, $outro],
            '403' => [403, $chave],
            '404' => [404, $outro],
            '499' => [499, $outro],
            '500' => [500, $erro],
            '503' => [503, $erro],
        ];
    }

    #[DataProvider('statusDoWaha')]
    public function test_cada_status_do_waha_tem_a_frase_certa(int $status, string $frase): void
    {
        Http::fake(['*' => Http::response([], $status)]);

        $this->cardOf(Channel::factory()->connected()->create(['waha_session' => 'main']))
            ->set('testPhone', '5511999998888')->call('sendTest')
            ->assertSet('errorMessage', $frase);
    }

    public function test_o_relatorio_do_erro_e_limitado_por_canal_e_tipo_de_erro_por_5_minutos(): void
    {
        config(['cache.default' => 'array']);
        RateLimiter::swap(new \Illuminate\Cache\RateLimiter(Cache::store('array')));
        $this->freezeTime();
        Http::fake(['*/api/sessions*' => Http::response([], 500)]);
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        $this->cardOf($channel)->call('refreshStatus');

        $chave = 'channel-card-report:'.$channel->id.':'.WahaRequestException::class;
        $this->assertSame(300, RateLimiter::availableIn($chave));
        $this->assertTrue(RateLimiter::tooManyAttempts($chave, 1));
        $this->assertFalse(RateLimiter::tooManyAttempts('channel-card-report:'.$channel->id.':'.ConnectionException::class, 1));
    }
}
