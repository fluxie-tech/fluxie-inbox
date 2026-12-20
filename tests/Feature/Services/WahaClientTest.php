<?php

namespace Tests\Feature\Services;

use App\Models\Channel;
use App\Services\Waha\WahaClient;
use App\Services\Waha\WahaQr;
use App\Services\Waha\WahaRequestException;
use App\Settings\WahaSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_diff;
use function array_slice;
use function base64_encode;
use function str_contains;
use function str_ends_with;
use function str_repeat;

class WahaClientTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
    }

    public function test_envia_texto_com_a_sessao_e_a_api_key(): void
    {
        Http::fake(['*/api/sendText' => Http::response(['id' => 'false_5516@c.us_ABC'], 201)]);
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        $response = (new WahaClient($channel))->sendText('5516998124477@c.us', 'Olá, ação e coração 🚀');

        $this->assertSame('false_5516@c.us_ABC', $response['id']);

        Http::assertSent(fn ($request) => $request->url() === 'http://waha.test:3000/api/sendText'
            && $request['session'] === 'main'
            && $request['chatId'] === '5516998124477@c.us'
            && $request['text'] === 'Olá, ação e coração 🚀'
            && $request->hasHeader('X-Api-Key', 'test-key'));
    }

    public function test_erro_do_waha_vira_excecao_legivel(): void
    {
        Http::fake(['*/api/sendText' => Http::response(['message' => 'Session not found'], 500)]);
        $channel = Channel::factory()->create();

        $this->expectException(WahaRequestException::class);

        (new WahaClient($channel))->sendText('5516998124477@c.us', 'oi');
    }

    public function test_sessao_existente_reaplica_config_e_inicia(): void
    {
        Http::fake([
            '*/api/sessions/main' => Http::response([], 200),
            '*/api/sessions/main/start' => Http::response(['status' => 'STARTING'], 200),
        ]);
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        (new WahaClient($channel))->start();

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'http://waha.test:3000/api/sessions/main/start');
    }

    public function test_qr_volta_como_data_uri_de_imagem(): void
    {
        Http::fake(['*/auth/qr*' => Http::response('PNGDATA', 200, ['Content-Type' => 'image/png'])]);
        $channel = Channel::factory()->create();

        $this->assertSame('data:image/png;base64,'.base64_encode('PNGDATA'), (new WahaQr(new WahaClient($channel)))->dataUri());
        Http::assertSent(fn ($request) => $request->hasHeader('Accept', 'image/png') && $request['format'] === 'image');
    }

    public function test_pede_codigo_de_pareamento_so_com_digitos(): void
    {
        Http::fake(['*/auth/request-code' => Http::response(['code' => 'ABCD-ABCD'], 200)]);
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        $code = (new WahaClient($channel))->requestPairingCode('+55 (16) 99812-4477');

        $this->assertSame('ABCD-ABCD', $code);
        Http::assertSent(fn ($request) => $request['phoneNumber'] === '5516998124477'
            && $request->url() === 'http://waha.test:3000/api/main/auth/request-code');
    }

    public function test_presenca_offline_e_enviada_no_corpo(): void
    {
        Http::fake(['*/presence' => Http::response([], 200)]);
        $channel = Channel::factory()->create();

        (new WahaClient($channel))->setPresence('offline');

        Http::assertSent(fn ($request) => $request['presence'] === 'offline'
            && $request->url() === 'http://waha.test:3000/api/main/presence');
    }

    public function test_iniciar_registra_webhook_com_hmac_derivado_da_app_key(): void
    {
        Http::fake([
            '*/api/sessions/main' => Http::response(['message' => 'Session not found'], 404),
            '*/api/sessions' => Http::response(['status' => 'STARTING'], 201),
        ]);
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        (new WahaClient($channel))->start();

        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['config']['webhooks'][0]['hmac']['key'] === WahaSettings::webhookSecret()
            && str_ends_with($request['config']['webhooks'][0]['url'], '/webhooks/waha'));
    }

    public function test_iniciar_assina_reacao_edicao_e_apagamento(): void
    {
        Http::fake([
            '*/api/sessions/main' => Http::response(['message' => 'Session not found'], 404),
            '*/api/sessions' => Http::response(['status' => 'STARTING'], 201),
        ]);

        (new WahaClient(Channel::factory()->create(['waha_session' => 'main'])))->start();

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && array_diff(['message.reaction', 'message.edited', 'message.revoked'], $request['config']['webhooks'][0]['events']) === []);
    }

    public function test_delete_session_chama_delete_na_sessao_e_aceita_404(): void
    {
        Http::fake(['*/api/sessions/main' => Http::sequence()->push([], 200)->push(['message' => 'not found'], 404)->push(['message' => 'boom'], 500)]);
        $client = new WahaClient(Channel::factory()->create(['waha_session' => 'main']));

        $client->deleteSession();
        $client->deleteSession();

        Http::assertSent(fn ($request) => $request->method() === 'DELETE' && $request->url() === 'http://waha.test:3000/api/sessions/main');

        $this->expectException(WahaRequestException::class);
        $client->deleteSession();
    }

    public function test_qr_for_channel_usa_a_sessao_do_canal(): void
    {
        Http::fake(['*' => Http::response(['value' => 'qr-texto'])]);
        $channel = Channel::factory()->create(['waha_session' => 'sessao-y']);

        $this->assertSame('qr-texto', WahaQr::forChannel($channel)->raw());

        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/sessao-y/auth/qr'));
    }

    public function test_qr_raw_devolve_o_valor_e_nulo_quando_falha(): void
    {
        Http::fake(['*/api/main/auth/qr*' => Http::sequence()->push(['value' => 'abc,def'], 200)->push(['value' => 'abc'], 422)->push(['outro' => 'x'], 200)->push(['value' => ''], 200)->push(['value' => 123], 200)]);
        $qr = new WahaQr(new WahaClient(Channel::factory()->create(['waha_session' => 'main'])));

        $this->assertSame('abc,def', $qr->raw());
        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/main/auth/qr') && $request['format'] === 'raw');
        $this->assertNull($qr->raw());
        $this->assertNull($qr->raw());
        $this->assertNull($qr->raw());
        $this->assertNull($qr->raw());
    }

    public function test_qr_em_imagem_so_vale_com_content_type_de_imagem(): void
    {
        Http::fake(['*/auth/qr*' => Http::sequence()
            ->push('<html>erro</html>', 200, ['Content-Type' => 'text/plain'])
            ->push('PNGDATA', 500, ['Content-Type' => 'image/png'])]);
        $qr = new WahaQr(new WahaClient(Channel::factory()->create(['waha_session' => 'main'])));

        $this->assertNull($qr->dataUri());
        $this->assertNull($qr->dataUri());
    }

    public function test_reiniciar_sessao_posta_no_restart_e_falha_com_a_mensagem_do_waha(): void
    {
        Http::fake(['*/api/sessions/main/restart' => Http::sequence()->push([], 201)->push(['message' => 'engine fora'], 500)]);
        $client = new WahaClient(Channel::factory()->create(['waha_session' => 'main']));

        $client->restart();

        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request->url() === 'http://waha.test:3000/api/sessions/main/restart');

        try {
            $client->restart();
            $this->fail('restart deveria lançar com o WAHA em 500');
        } catch (WahaRequestException $exception) {
            $this->assertSame(500, $exception->statusCode);
            $this->assertSame('WAHA respondeu 500: engine fora', $exception->getMessage());
        }
    }

    public function test_logout_posta_no_logout_da_sessao_e_aceita_404(): void
    {
        Http::fake(['*/api/sessions/main/logout' => Http::sequence()->push([], 201)->push(['message' => 'not found'], 404)->push(['message' => 'boom'], 500)]);
        $client = new WahaClient(Channel::factory()->create(['waha_session' => 'main']));

        $client->logout();
        $client->logout();

        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request->url() === 'http://waha.test:3000/api/sessions/main/logout');

        $this->expectException(WahaRequestException::class);
        $client->logout();
    }

    public function test_codigo_de_pareamento_com_sessao_parada_pede_para_iniciar(): void
    {
        Http::fake(['*/auth/request-code' => Http::response(['message' => 'Unprocessable'], 422)]);
        $client = new WahaClient(Channel::factory()->create(['waha_session' => 'main']));

        try {
            $client->requestPairingCode('5516998124477');
            $this->fail('deveria lançar com a sessão parada');
        } catch (WahaRequestException $exception) {
            $this->assertSame(422, $exception->statusCode);
            $this->assertSame('Inicie a sessão antes de pedir o código', $exception->getMessage());
        }
    }

    public function test_resposta_sem_codigo_de_pareamento_vira_erro(): void
    {
        Http::fake(['*/auth/request-code' => Http::sequence()->push(['outro' => 'x'], 200)->push(['code' => ''], 200)]);
        $client = new WahaClient(Channel::factory()->create(['waha_session' => 'main']));

        foreach ([1, 2] as $ignored) {
            try {
                $client->requestPairingCode('5516998124477');
                $this->fail('deveria lançar sem código');
            } catch (WahaRequestException $exception) {
                $this->assertSame('O WAHA não devolveu um código de pareamento', $exception->getMessage());
            }
        }
    }

    private function client(): WahaClient
    {
        return new WahaClient(Channel::factory()->create(['waha_session' => 'main']));
    }

    /** @return list<array<string, mixed>> */
    private function bodies(): array
    {
        return Http::recorded()->map(fn (array $pair): array => $pair[0]->data())->values()->all();
    }

    public function test_iniciar_sessao_nova_envia_nome_start_e_a_config_do_webhook(): void
    {
        Http::fake([
            '*/api/sessions/main' => Http::response([], 404),
            '*/api/sessions' => Http::response([], 201),
        ]);

        $this->client()->start();

        $this->assertSame([[
            'name' => 'main',
            'start' => true,
            'config' => ['webhooks' => [[
                'url' => WahaSettings::webhookUrl(),
                'events' => ['session.status', 'message', 'message.any', 'message.waiting', 'message.ack', 'message.reaction', 'message.edited', 'message.revoked', 'presence.update'],
                'hmac' => ['key' => WahaSettings::webhookSecret()],
                'retries' => ['policy' => 'exponential', 'delaySeconds' => 3, 'attempts' => 8],
            ]]],
        ]], array_slice($this->bodies(), 1));
    }

    public function test_iniciar_sessao_existente_consulta_regrava_a_config_e_inicia_nessa_ordem(): void
    {
        Http::fake([
            '*/api/sessions/main' => Http::response([], 200),
            '*/api/sessions/main/start' => Http::response([], 201),
        ]);

        $this->client()->start();

        Http::assertSentInOrder([
            fn ($request) => $request->method() === 'GET' && $request->url() === 'http://waha.test:3000/api/sessions/main',
            fn ($request) => $request->method() === 'PUT' && $request->url() === 'http://waha.test:3000/api/sessions/main'
                && $request['name'] === 'main'
                && $request['config']['webhooks'][0]['url'] === WahaSettings::webhookUrl(),
            fn ($request) => $request->method() === 'POST' && $request->url() === 'http://waha.test:3000/api/sessions/main/start',
        ]);
    }

    public function test_iniciar_com_erro_na_consulta_da_sessao_falha_sem_gravar_nada(): void
    {
        Http::fake(['*/api/sessions/main' => Http::response(['message' => 'boom'], 500)]);

        try {
            $this->client()->start();
            $this->fail('start deveria lançar quando a consulta da sessão falha');
        } catch (WahaRequestException $exception) {
            $this->assertSame(500, $exception->statusCode);
        }

        Http::assertSentCount(1);
    }

    public function test_marcar_como_lida_envia_os_ids_e_omite_a_lista_vazia(): void
    {
        Http::fake(['*/api/sendSeen' => Http::response([])]);
        $client = $this->client();

        $client->sendSeen('5516@c.us', ['A', 'B']);
        $client->sendSeen('5516@c.us');

        $this->assertSame([
            ['session' => 'main', 'chatId' => '5516@c.us', 'messageIds' => ['A', 'B']],
            ['session' => 'main', 'chatId' => '5516@c.us'],
        ], $this->bodies());
    }

    public function test_digitando_e_parou_de_digitar_batem_nos_endpoints_com_sessao_e_chat(): void
    {
        Http::fake(['*' => Http::response([])]);
        $client = $this->client();

        $client->startTyping('5516@c.us');
        $client->stopTyping('5516@c.us');

        Http::assertSentInOrder([
            fn ($request) => $request->url() === 'http://waha.test:3000/api/startTyping' && $request->data() === ['session' => 'main', 'chatId' => '5516@c.us'],
            fn ($request) => $request->url() === 'http://waha.test:3000/api/stopTyping' && $request->data() === ['session' => 'main', 'chatId' => '5516@c.us'],
        ]);
    }

    public function test_presenca_da_sessao_omite_o_chat_e_a_da_conversa_o_inclui(): void
    {
        Http::fake(['*/presence' => Http::response([])]);
        $client = $this->client();

        $client->setPresence('offline');
        $client->setPresence('typing', '5516@c.us');

        $this->assertSame([['presence' => 'offline'], ['chatId' => '5516@c.us', 'presence' => 'typing']], $this->bodies());
    }

    public function test_erro_do_waha_corta_o_corpo_em_200_caracteres_multibyte(): void
    {
        Http::fake(['*/api/sendText' => Http::response(str_repeat('ã', 300), 502)]);

        try {
            $this->client()->sendText('5516@c.us', 'oi');
            $this->fail('deveria lançar');
        } catch (WahaRequestException $exception) {
            $this->assertSame('WAHA respondeu 502: '.str_repeat('ã', 200), $exception->getMessage());
        }
    }

    public function test_erro_do_waha_prefere_message_a_exception_message(): void
    {
        Http::fake(['*/api/sendText' => Http::sequence()
            ->push(['message' => 'A', 'exception' => ['message' => 'B']], 500)
            ->push(['exception' => ['message' => 'B']], 500)]);
        $client = $this->client();
        $messages = [];

        foreach ([1, 2] as $ignored) {
            try {
                $client->sendText('5516@c.us', 'oi');
            } catch (WahaRequestException $exception) {
                $messages[] = $exception->getMessage();
            }
        }

        $this->assertSame(['WAHA respondeu 500: A', 'WAHA respondeu 500: B'], $messages);
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function sessionBodies(): array
    {
        return [
            'objeto' => ['{"status":"WORKING","me":{"id":"1@c.us"}}', ['status' => 'WORKING', 'me' => ['id' => '1@c.us']]],
            'chaves numéricas saem' => ['{"0":"x","status":"WORKING"}', ['status' => 'WORKING']],
            'lista' => ['["x","y"]', []],
            'texto' => ['"texto"', []],
            'vazio' => ['', []],
        ];
    }

    /** @param  array<string, mixed>  $expected */
    #[DataProvider('sessionBodies')]
    public function test_sessao_so_devolve_objeto_com_chaves_de_texto(string $body, array $expected): void
    {
        Http::fake(['*/api/sessions/main' => Http::response($body, 200, ['Content-Type' => 'application/json'])]);

        $this->assertSame($expected, $this->client()->session());
    }
}
