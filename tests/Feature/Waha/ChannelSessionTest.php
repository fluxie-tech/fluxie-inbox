<?php

namespace Tests\Feature\Waha;

use App\Models\Channel;
use App\Services\Waha\ChannelSession;
use App\Services\Waha\WahaRequestException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

use function str_ends_with;

class ChannelSessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
    }

    private function channelSession(): ChannelSession
    {
        return new ChannelSession(Channel::query()->firstWhere('waha_session', 'main') ?? Channel::factory()->create(['waha_session' => 'main']));
    }

    public function test_delete_session_bate_no_endpoint_da_sessao(): void
    {
        Http::fake(['*' => Http::response([], 200)]);

        $this->channelSession()->deleteSession();

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === 'http://waha.test:3000/api/sessions/main');
    }

    public function test_send_test_message_envia_e_depois_fica_offline(): void
    {
        Http::fake([
            '*/api/sendText' => Http::response(['id' => 'ABC'], 201),
            '*/presence' => Http::response([]),
        ]);

        $id = $this->channelSession()->sendTestMessage('5511999998888', 'oi');

        $this->assertSame('ABC', $id);
        Http::assertSentInOrder([
            fn (Request $r) => str_ends_with($r->url(), '/api/sendText') && $r['chatId'] === '5511999998888@c.us' && $r['text'] === 'oi',
            fn (Request $r) => str_ends_with($r->url(), '/api/main/presence') && $r['presence'] === 'offline',
        ]);
    }

    public function test_falha_na_presenca_nao_derruba_o_envio(): void
    {
        Http::fake([
            '*/api/sendText' => Http::response(['id' => 'ABC'], 201),
            '*/presence' => Http::response([], 500),
        ]);

        $this->assertSame('ABC', $this->channelSession()->sendTestMessage('5511999998888', 'oi'));
    }

    public function test_sem_id_na_resposta_a_mensagem_conta_como_enviada_sem_id(): void
    {
        Http::fake(['*/api/sendText' => Http::response([], 201), '*/presence' => Http::response([])]);

        $this->assertNull($this->channelSession()->sendTestMessage('5511999998888', 'oi'));
    }

    public function test_falha_no_envio_sobe_a_excecao(): void
    {
        Http::fake(['*/api/sendText' => Http::response([], 500)]);

        $this->expectException(WahaRequestException::class);

        $this->channelSession()->sendTestMessage('5511999998888', 'oi');
    }
}
