<?php

namespace Tests\Feature\Inbox;

use App\Enums\DeliveryStatus;
use App\Models\Channel;
use App\Models\Message;
use App\Models\WahaEvent;
use App\Services\Inbox\IngestMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

use function uniqid;

/** Número fora de faixa vindo do WAHA (1e30) não pode virar `(int)` com aviso: o PHP 8.5 o transforma em exceção e a mensagem se perde. */
class NumerosAbsurdosDoWahaTest extends TestCase
{
    use RefreshDatabase;

    private const PEER = '5516997524950@c.us';

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('local');
    }

    /** @param  array<string, mixed>  $payload */
    private function ingest(array $payload): Message
    {
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $event = WahaEvent::create([
            'waha_event_id' => 'evt_'.uniqid(),
            'channel_id' => $channel->id,
            'event' => 'message',
            'session' => 'main',
            'payload' => ['event' => 'message', 'session' => 'main', 'payload' => [
                'id' => 'false_'.self::PEER.'_'.uniqid(),
                'from' => self::PEER,
                'to' => self::PEER,
                'fromMe' => false,
                'body' => '',
                'timestamp' => 1_793_000_000,
                'hasMedia' => true,
                'media' => ['filename' => null, 'mimetype' => 'image/jpeg'],
                ...$payload,
            ]],
            'received_at' => now(),
        ]);

        return app(IngestMessage::class)($event) ?? $this->fail('mensagem não gravada');
    }

    public function test_medida_em_pixels_gigante_fica_nula(): void
    {
        $msg = $this->ingest(['_data' => ['Message' => ['imageMessage' => ['width' => 1e30, 'height' => 10]]]])->fresh();

        $this->assertNull($msg->media_width);
        $this->assertNull($msg->media_height);
    }

    public function test_tamanho_do_arquivo_gigante_fica_nulo(): void
    {
        $msg = $this->ingest(['_data' => ['Message' => ['imageMessage' => ['fileLength' => 1e30]]]])->fresh();

        $this->assertNull($msg->media_size);
    }

    public function test_ack_gigante_cai_no_enviada(): void
    {
        $msg = $this->ingest(['fromMe' => true, 'ack' => 1e30])->fresh();

        $this->assertSame(DeliveryStatus::SENT, $msg->delivery_status);
    }

    public function test_timestamp_gigante_usa_o_horario_de_recebimento(): void
    {
        $this->travelTo(now()->startOfSecond());
        $msg = $this->ingest(['timestamp' => 1e30])->fresh();

        $this->assertTrue($msg->sent_at->equalTo(now()));
    }
}
