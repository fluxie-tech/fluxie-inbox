<?php

namespace Tests\Feature\Webhooks;

use App\Jobs\HandleClientPresence;
use App\Jobs\HandleWahaEvent;
use App\Models\Channel;
use App\Models\WahaEvent;
use App\Settings\WahaSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

use function array_merge;
use function hash_hmac;
use function json_encode;

class WahaWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    /** @param array<string, mixed> $overrides */
    private function sendEvent(array $overrides = [], ?string $secret = 'valido'): TestResponse
    {
        $secret = $secret === 'valido' ? WahaSettings::webhookSecret() : $secret;
        $body = array_merge([
            'id' => 'evt_01',
            'event' => 'session.status',
            'session' => 'main',
            'engine' => 'GOWS',
            'payload' => ['status' => 'WORKING'],
        ], $overrides);

        $json = json_encode($body, JSON_UNESCAPED_UNICODE);
        $headers = ['CONTENT_TYPE' => 'application/json'];

        if ($secret !== null) {
            $headers['HTTP_X_WEBHOOK_HMAC'] = hash_hmac('sha512', $json, $secret);
            $headers['HTTP_X_WEBHOOK_HMAC_ALGORITHM'] = 'sha512';
        }

        return $this->call('POST', '/webhooks/waha', [], [], [], $headers, $json);
    }

    public function test_sem_hmac_nao_grava_nada(): void
    {
        $this->sendEvent(secret: null)->assertUnauthorized()->assertExactJson(['ok' => false]);

        $this->assertSame(0, WahaEvent::count());
        Queue::assertNothingPushed();
    }

    public function test_hmac_de_outro_corpo_nao_autoriza(): void
    {
        $json = '{"id":"evt_01","event":"session.status","session":"main"}';

        $this->call('POST', '/webhooks/waha', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_HMAC' => hash_hmac('sha512', 'outro-corpo', WahaSettings::webhookSecret()),
        ], $json)->assertUnauthorized();

        $this->assertSame(0, WahaEvent::count());
    }

    public function test_grava_o_evento_enfileira_e_responde_rapido(): void
    {
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        $this->sendEvent()->assertOk()->assertExactJson(['ok' => true]);

        $this->assertSame('session.status', WahaEvent::first()->event);
        $this->assertSame($channel->id, WahaEvent::first()->channel_id);
        Queue::assertPushed(HandleWahaEvent::class);
    }

    /** Com a sessão no Redis, cada POST do WAHA criava uma sessão órfã de 120 min e dois cookies. */
    public function test_webhook_nao_abre_sessao_nem_devolve_cookie(): void
    {
        Channel::factory()->create(['waha_session' => 'main']);

        $response = $this->sendEvent()->assertOk();

        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_evento_repetido_nao_duplica(): void
    {
        Channel::factory()->create(['waha_session' => 'main']);

        $this->sendEvent()->assertOk();
        $this->sendEvent()->assertOk();

        $this->assertSame(1, WahaEvent::count());
        Queue::assertPushed(HandleWahaEvent::class, 1);
    }

    public function test_evento_gravado_com_a_fila_fora_do_ar_e_processado_no_reenvio(): void
    {
        Channel::factory()->create(['waha_session' => 'main']);
        $queue = Queue::getFacadeRoot();
        Queue::shouldReceive('connection')->once()->andThrow(new RuntimeException('fila fora do ar'));

        $this->sendEvent()->assertServerError();
        Queue::swap($queue);
        $this->sendEvent()->assertOk();
        $this->sendEvent()->assertOk();

        $event = WahaEvent::query()->sole();
        Queue::assertPushed(HandleWahaEvent::class, 1);
        Queue::assertPushed(HandleWahaEvent::class, fn (HandleWahaEvent $job): bool => $job->wahaEventId === $event->id);
    }

    public function test_sessao_desconhecida_nao_quebra(): void
    {
        $this->sendEvent(['session' => 'nao-existe'])->assertOk();

        $this->assertNull(WahaEvent::first()->channel_id);
    }

    public function test_evento_sem_nome_de_texto_e_gravado_como_desconhecido(): void
    {
        $this->sendEvent(['event' => ['x']])->assertOk();

        $this->assertSame('unknown', WahaEvent::first()->event);
    }

    public function test_texto_com_acento_e_emoji_fica_intacto(): void
    {
        $this->sendEvent([
            'event' => 'message',
            'payload' => ['body' => 'Orçamento da chapa 🚀 ação'],
        ])->assertOk();

        $this->assertSame(
            'Orçamento da chapa 🚀 ação',
            WahaEvent::first()->payload['payload']['body']
        );
    }

    public function test_presence_update_nao_grava_waha_event_e_despacha_o_job(): void
    {
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        $this->sendEvent([
            'event' => 'presence.update',
            'payload' => ['id' => '5516997524950@c.us', 'presences' => [['participant' => '5516997524950@c.us', 'lastKnownPresence' => 'typing']]],
        ])->assertOk()->assertExactJson(['ok' => true]);

        $this->assertSame(0, WahaEvent::count());
        Queue::assertPushed(HandleClientPresence::class, fn (HandleClientPresence $job): bool => $job->channelId === $channel->id && $job->payload['id'] === '5516997524950@c.us');
        Queue::assertNotPushed(HandleWahaEvent::class);
    }

    public function test_evento_sem_id_responde_ok_e_nao_grava_nada(): void
    {
        $this->sendEvent(['id' => ''])->assertOk()->assertExactJson(['ok' => true]);
        $this->sendEvent(['id' => null])->assertOk()->assertExactJson(['ok' => true]);

        $this->assertSame(0, WahaEvent::count());
        Queue::assertNothingPushed();
    }

    public function test_evento_sem_sessao_grava_sem_canal_e_presenca_sem_sessao_e_ignorada(): void
    {
        Channel::factory()->create(['waha_session' => 'main']);

        $this->sendEvent(['session' => null])->assertOk();
        $this->sendEvent(['id' => 'evt_02', 'event' => 'presence.update', 'session' => null, 'payload' => ['id' => '5516997524950@c.us']])->assertOk();

        $this->assertSame(1, WahaEvent::count());
        $this->assertNull(WahaEvent::first()->channel_id);
        $this->assertNull(WahaEvent::first()->session);
        Queue::assertNotPushed(HandleClientPresence::class);
    }

    public function test_presence_update_de_sessao_desconhecida_e_ignorado(): void
    {
        $this->sendEvent(['event' => 'presence.update', 'session' => 'nao-existe', 'payload' => ['id' => '5516997524950@c.us']])->assertOk();

        $this->assertSame(0, WahaEvent::count());
        Queue::assertNothingPushed();
    }
}
