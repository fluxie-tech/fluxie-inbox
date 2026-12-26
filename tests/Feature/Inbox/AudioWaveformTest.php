<?php

namespace Tests\Feature\Inbox;

use App\Models\Channel;
use App\Models\Message;
use App\Models\WahaEvent;
use App\Services\Inbox\IngestMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_map;
use function base64_encode;
use function implode;
use function range;
use function uniqid;

class AudioWaveformTest extends TestCase
{
    use RefreshDatabase;

    private const PEER = '5516997524950@c.us';

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('local');
        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
    }

    /** @param  array<string, mixed>  $proto */
    private function ingest(array $proto): Message
    {
        $event = WahaEvent::create([
            'waha_event_id' => 'evt_'.uniqid(),
            'channel_id' => $this->channel->id,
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
                'media' => ['filename' => null, 'mimetype' => 'audio/ogg; codecs=opus'],
                '_data' => ['Message' => $proto],
            ]],
            'received_at' => now(),
        ]);

        return app(IngestMessage::class)($event) ?? $this->fail('mensagem não gravada');
    }

    /** @param  list<int>  $bytes */
    private static function onda(array $bytes): string
    {
        return base64_encode(implode('', array_map('chr', $bytes)));
    }

    public function test_audio_recebido_grava_a_onda_e_a_duracao_do_proto(): void
    {
        $bytes = range(0, 63);
        $msg = $this->ingest(['audioMessage' => ['waveform' => self::onda($bytes), 'seconds' => 36]]);

        $this->assertSame($bytes, $msg->fresh()->media_waveform);
        $this->assertSame(36, $msg->fresh()->media_seconds);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function duracoesInvalidas(): iterable
    {
        yield 'ausente' => [[]];
        yield 'zero' => [['seconds' => 0]];
        yield 'negativa' => [['seconds' => -3]];
        yield 'fração abaixo de 1' => [['seconds' => 0.5]];
        yield 'acima do teto de 24 h' => [['seconds' => 4_000_000_000]];
        yield 'um segundo acima do teto' => [['seconds' => 86401]];
        yield 'float gigante' => [['seconds' => 1e30]];
        yield 'texto que vira infinito' => [['seconds' => '1e400']];
    }

    /** @param  array<string, mixed>  $extra */
    #[DataProvider('duracoesInvalidas')]
    public function test_duracao_invalida_vira_nula_e_a_mensagem_e_gravada(array $extra): void
    {
        $msg = $this->ingest(['audioMessage' => $extra]);

        $this->assertNotNull($msg->fresh());
        $this->assertNull($msg->fresh()->media_seconds);
    }

    public function test_foto_nao_ganha_onda(): void
    {
        $msg = $this->ingest(['imageMessage' => ['width' => 10, 'height' => 10]]);

        $this->assertNull($msg->fresh()->media_waveform);
        $this->assertNull($msg->fresh()->media_seconds);
    }
}
