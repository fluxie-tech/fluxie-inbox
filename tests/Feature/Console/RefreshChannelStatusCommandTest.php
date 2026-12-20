<?php

namespace Tests\Feature\Console;

use App\Enums\ChannelStatus;
use App\Models\Channel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

use function array_keys;
use function is_string;

class RefreshChannelStatusCommandTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'http://waha.test:3000/api/sessions/';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
    }

    public function test_reconsulta_corrige_o_status_de_cada_canal_ativo(): void
    {
        Http::fake([self::BASE.'a' => Http::response(['status' => 'STOPPED'])]);
        $active = Channel::factory()->create(['waha_session' => 'a', 'status' => ChannelStatus::WORKING]);
        Channel::factory()->create(['waha_session' => 'b', 'status' => ChannelStatus::WORKING, 'active' => false]);

        $this->artisan('app:refresh-channel-status')->assertSuccessful();

        $this->assertSame(ChannelStatus::STOPPED, $active->fresh()->status);
        Http::assertSentCount(1);
    }

    public function test_erro_num_canal_nao_para_os_outros(): void
    {
        Log::spy();
        Http::fake([
            self::BASE.'a' => Http::response([], 500),
            self::BASE.'b' => Http::response(['status' => 'WORKING']),
        ]);
        $first = Channel::factory()->create(['waha_session' => 'a', 'status' => ChannelStatus::STOPPED]);
        $second = Channel::factory()->create(['waha_session' => 'b', 'status' => ChannelStatus::STOPPED]);

        $this->artisan('app:refresh-channel-status')->assertSuccessful();

        $this->assertSame(ChannelStatus::WORKING, $second->fresh()->status);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => array_keys($context) === ['channel_id', 'error']
            && $context['channel_id'] === $first->id && is_string($context['error']) && $context['error'] !== '');
    }

    public function test_sessao_inexistente_vira_stopped(): void
    {
        Http::fake([self::BASE.'a' => Http::response([], 404)]);
        $channel = Channel::factory()->create(['waha_session' => 'a', 'status' => ChannelStatus::WORKING]);

        $this->artisan('app:refresh-channel-status')->assertSuccessful();

        $this->assertSame(ChannelStatus::STOPPED, $channel->fresh()->status);
    }

    public function test_reconsulta_nao_mexe_em_status_event_ms(): void
    {
        Http::fake([self::BASE.'a' => Http::response(['status' => 'STOPPED'])]);
        $channel = Channel::factory()->create(['waha_session' => 'a', 'status' => ChannelStatus::WORKING, 'status_event_ms' => 1_700_000_000_000]);

        $this->artisan('app:refresh-channel-status')->assertSuccessful();

        $this->assertSame(1_700_000_000_000, $channel->fresh()->status_event_ms);
    }
}
