<?php

namespace Tests\Feature\Services;

use App\Models\Channel;
use App\Services\Waha\ChannelLink;
use App\Services\Waha\WahaPhoneNumbers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

use function str_contains;
use function str_ends_with;

class WahaPhoneNumbersTest extends TestCase
{
    use RefreshDatabase;

    private const CONFIG = ['strict' => true, 'lookup' => true, 'cache' => ['memoryTtl' => '24h', 'persistent' => true, 'persistentTtl' => '31d']];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'k']);
    }

    /** @return array<string, mixed> */
    private function app(string $session, bool $enabled = true, ?array $config = null): array
    {
        return ['id' => 'brphone_'.$session, 'session' => $session, 'app' => 'brazilian-phone-numbers', 'config' => $config ?? self::CONFIG, 'enabled' => $enabled];
    }

    private function channel(string $session = 'main'): Channel
    {
        return Channel::factory()->connected()->create(['waha_session' => $session]);
    }

    public function test_cria_o_app_quando_nao_existe(): void
    {
        Http::fake(['*/api/apps*' => Http::sequence()->push([], 200)->push([], 201)]);

        $this->assertTrue((new WahaPhoneNumbers)->apply($this->channel()));

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'http://waha.test:3000/api/apps'
            && $r['app'] === 'brazilian-phone-numbers' && $r['id'] === 'brphone_main' && $r['session'] === 'main'
            && $r['enabled'] === true && $r['config'] === self::CONFIG);
    }

    public function test_nao_grava_quando_ja_esta_igual(): void
    {
        Http::fake(['*/api/apps*' => Http::response([$this->app('main')], 200)]);

        $this->assertFalse((new WahaPhoneNumbers)->apply($this->channel()));

        Http::assertSentCount(1);
    }

    public function test_atualiza_com_put_quando_difere_ou_esta_desativado(): void
    {
        $channel = $this->channel();
        Http::fake(['*/api/apps*' => Http::sequence()
            ->push([$this->app('main', true, ['strict' => false])], 200)->push([], 200)
            ->push([$this->app('main', false)], 200)->push([], 200)]);

        $this->assertTrue((new WahaPhoneNumbers)->apply($channel));
        $this->assertTrue((new WahaPhoneNumbers)->apply($channel));

        Http::assertSentCount(4);
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === 'http://waha.test:3000/api/apps/brphone_main'
            && $r['enabled'] === true && $r['config'] === self::CONFIG);
    }

    public function test_sem_enabled_e_com_chave_extra_na_config_nao_grava(): void
    {
        $app = $this->app('main', true, self::CONFIG + ['extra' => 'x']);
        unset($app['enabled']);
        Http::fake(['*/api/apps*' => Http::response([$app], 200)]);

        $this->assertFalse((new WahaPhoneNumbers)->apply($this->channel()));

        Http::assertSentCount(1);
    }

    public function test_app_do_tipo_com_outro_id_recebe_o_put_nesse_id(): void
    {
        $app = ['id' => 'meu_app', 'session' => 'main', 'app' => 'brazilian-phone-numbers', 'config' => ['strict' => false], 'enabled' => true];
        Http::fake(['*/api/apps*' => Http::sequence()->push([$app], 200)->push([], 200)]);

        $this->assertTrue((new WahaPhoneNumbers)->apply($this->channel()));

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === 'http://waha.test:3000/api/apps/meu_app' && $r['id'] === 'meu_app');
        Http::assertNotSent(fn (Request $r) => $r->method() === 'POST');
    }

    public function test_nao_toca_no_app_de_chamadas(): void
    {
        $calls = ['id' => 'app_main', 'session' => 'main', 'app' => 'calls', 'config' => [], 'enabled' => true];
        Http::fake(['*/api/apps*' => Http::sequence()->push([$calls], 200)->push([], 201)]);

        $this->assertTrue((new WahaPhoneNumbers)->apply($this->channel()));

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'app_main') || $r->method() === 'DELETE');
    }

    public function test_apply_quietly_vira_log_e_nao_lanca(): void
    {
        Log::shouldReceive('warning')->once();
        Http::fake(['*' => Http::response('erro', 500)]);

        (new WahaPhoneNumbers)->applyQuietly($this->channel());

        $this->addToAssertionCount(1);
    }

    public function test_apply_all_so_canais_ativos_e_conectados_e_conta_falha(): void
    {
        $this->channel('um');
        $this->channel('dois');
        $this->channel('ruim');
        Channel::factory()->create(['waha_session' => 'parado']);
        Channel::factory()->connected()->create(['waha_session' => 'inativo', 'active' => false]);
        Log::shouldReceive('warning')->once();
        Http::fake([
            '*/api/apps?session=um' => Http::response([], 200),
            '*/api/apps?session=dois' => Http::response([$this->app('dois')], 200),
            '*/api/apps?session=ruim' => Http::response('erro', 500),
            '*/api/apps' => Http::response([], 201),
        ]);

        $this->assertSame(['applied' => 1, 'unchanged' => 1, 'failed' => 1], (new WahaPhoneNumbers)->applyAll());

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'parado') || str_contains($r->url(), 'inativo'));
    }

    public function test_start_do_canal_aplica_o_app_e_falha_dele_nao_derruba_o_start(): void
    {
        Log::shouldReceive('warning')->atLeast()->once();
        Http::fake(fn (Request $r) => str_contains($r->url(), '/api/apps') ? Http::response('erro', 500) : Http::response([]));
        $channel = $this->channel();

        app(ChannelLink::class)->start($channel);

        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && str_contains($r->url(), '/api/apps'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/start'));
    }

    public function test_listagem_sem_corpo_cria_o_app(): void
    {
        Http::fake(['*/api/apps*' => Http::sequence()->push('', 200)->push([], 201)]);

        $this->assertTrue((new WahaPhoneNumbers)->apply($this->channel()));

        Http::assertSent(fn (Request $r) => $r->method() === 'POST');
    }

    public function test_config_que_nao_e_um_objeto_vira_put(): void
    {
        $app = $this->app('main');
        $app['config'] = 'texto';
        Http::fake(['*/api/apps*' => Http::sequence()->push([$app], 200)->push([], 200)]);

        $this->assertTrue((new WahaPhoneNumbers)->apply($this->channel()));

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r['config'] === self::CONFIG);
    }

    public function test_falha_no_apply_quietly_loga_o_canal_e_o_erro(): void
    {
        $channel = $this->channel();
        Http::fake(['*' => Http::response('erro', 500)]);
        Log::spy();

        (new WahaPhoneNumbers)->applyQuietly($channel);
        (new WahaPhoneNumbers)->applyAll();

        Log::shouldHaveReceived('warning')->twice()->withArgs(fn (string $message, array $context): bool => $context === ['channel' => $channel->id, 'error' => 'WAHA respondeu 500: erro']);
    }
}
