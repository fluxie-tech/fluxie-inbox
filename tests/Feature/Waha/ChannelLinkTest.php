<?php

namespace Tests\Feature\Waha;

use App\Enums\ChannelStatus;
use App\Models\Channel;
use App\Services\Waha\ChannelLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

use function str_ends_with;

class ChannelLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
    }

    /** @param  bool  $webhookArrives  o `session.status` WORKING chega (e grava no banco) durante o `/start` */
    private function startOf(bool $webhookArrives, bool $sameSecond = false): Channel
    {
        $at = $sameSecond ? now()->startOfSecond() : now()->subMinute();
        $channel = Channel::factory()->create(['status' => ChannelStatus::STOPPED, 'last_event_at' => $at]);

        Http::fake(function (Request $request) use ($webhookArrives, $sameSecond, $at) {
            if ($webhookArrives && str_ends_with($request->url(), '/start')) {
                Channel::query()->update(['status' => ChannelStatus::WORKING, 'last_event_at' => $sameSecond ? $at : now()->addSecond()]);
            }

            return Http::response([]);
        });

        app(ChannelLink::class)->start($channel);

        return $channel->fresh();
    }

    public function test_start_nao_sobrescreve_status_que_chegou_durante_o_inicio(): void
    {
        $this->assertSame(ChannelStatus::WORKING, $this->startOf(true)->status);
    }

    public function test_start_nao_sobrescreve_webhook_no_mesmo_segundo_do_evento_anterior(): void
    {
        $this->assertSame(ChannelStatus::WORKING, $this->startOf(true, true)->status);
    }

    public function test_start_grava_iniciando_sem_aviso_no_meio(): void
    {
        $this->assertSame(ChannelStatus::STARTING, $this->startOf(false)->status);
    }

    public function test_start_aplica_o_app_de_ligacoes_e_o_de_numeros_brasileiros(): void
    {
        Http::fake(['*' => Http::response([])]);

        app(ChannelLink::class)->start(Channel::factory()->create(['waha_session' => 'main']));

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'http://waha.test:3000/api/apps' && $r['app'] === 'calls');
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'http://waha.test:3000/api/apps' && $r['app'] === 'brazilian-phone-numbers');
    }

    public function test_stop_grava_o_canal_como_parado(): void
    {
        Http::fake(['*' => Http::response([])]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);

        app(ChannelLink::class)->stop($channel);

        $this->assertSame(ChannelStatus::STOPPED, $channel->fresh()?->status);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'http://waha.test:3000/api/sessions/main/stop');
    }

    public function test_refresh_sem_status_reconhecido_nao_mexe_no_status_do_canal(): void
    {
        Http::fake(['*' => Http::response(['status' => 'OUTRO'])]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);

        $result = app(ChannelLink::class)->refresh($channel);

        $this->assertSame(['missing' => false, 'status' => null], $result);
        $this->assertSame(ChannelStatus::WORKING, $channel->fresh()?->status);
    }

    public function test_refresh_sem_o_campo_status_devolve_nulo(): void
    {
        Http::fake(['*' => Http::response([])]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);

        $this->assertSame(['missing' => false, 'status' => null], app(ChannelLink::class)->refresh($channel));
        $this->assertSame(ChannelStatus::WORKING, $channel->fresh()?->status);
    }

    public function test_refresh_grava_o_status_e_o_telefone_do_waha(): void
    {
        Http::fake(['*' => Http::response(['status' => 'SCAN_QR_CODE', 'me' => ['id' => '5516999990001@c.us']])]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main', 'phone' => null]);

        $this->assertSame(['missing' => false, 'status' => ChannelStatus::SCAN_QR_CODE], app(ChannelLink::class)->refresh($channel));
        $this->assertSame(ChannelStatus::SCAN_QR_CODE, $channel->fresh()?->status);
        $this->assertSame('5516999990001', $channel->fresh()?->phone);
    }
}
