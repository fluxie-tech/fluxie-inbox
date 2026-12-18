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
}
