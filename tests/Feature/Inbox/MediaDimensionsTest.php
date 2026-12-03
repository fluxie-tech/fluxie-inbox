<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WahaEvent;
use App\Services\Inbox\IngestMessage;
use App\Services\Inbox\SendTicketMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MediaDimensionsTest extends TestCase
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
    private function ingest(array $proto, bool $fromMe = false): Message
    {
        $event = WahaEvent::create([
            'waha_event_id' => 'evt_'.uniqid(),
            'channel_id' => $this->channel->id,
            'event' => 'message',
            'session' => 'main',
            'payload' => ['event' => 'message', 'session' => 'main', 'payload' => [
                'id' => ($fromMe ? 'true' : 'false').'_'.self::PEER.'_'.uniqid(),
                'from' => self::PEER,
                'to' => self::PEER,
                'fromMe' => $fromMe,
                'body' => '',
                'timestamp' => 1_793_000_000,
                'hasMedia' => true,
                'media' => ['filename' => null, 'mimetype' => 'image/jpeg'],
                '_data' => ['Message' => $proto],
            ]],
            'received_at' => now(),
        ]);

        return app(IngestMessage::class)($event) ?? $this->fail('mensagem não gravada');
    }

    /** @return iterable<string, array{string, int, int}> */
    public static function tipos(): iterable
    {
        yield 'vídeo em pé' => ['videoMessage', 720, 1280];
        yield 'foto' => ['imageMessage', 1600, 1200];
        yield 'figurinha' => ['stickerMessage', 512, 512];
    }

    #[DataProvider('tipos')]
    public function test_grava_a_medida_do_proto(string $kind, int $width, int $height): void
    {
        $message = $this->ingest([$kind => ['width' => $width, 'height' => $height]]);

        $this->assertSame([$width, $height], [$message->media_width, $message->media_height]);
    }

    public function test_enviada_pelo_celular_grava_a_medida(): void
    {
        $message = $this->ingest(['videoMessage' => ['width' => 720, 'height' => 1280]], fromMe: true);

        $this->assertSame([720, 1280], [$message->media_width, $message->media_height]);
    }

    public function test_sem_a_medida_fica_nulo(): void
    {
        $message = $this->ingest(['imageMessage' => ['mimetype' => 'image/jpeg']]);

        $this->assertNull($message->media_width);
        $this->assertNull($message->media_height);
    }

    /** @return iterable<string, array{mixed, mixed}> */
    public static function invalidas(): iterable
    {
        yield 'zero' => [0, 100];
        yield 'enorme' => [20001, 100];
        yield 'texto' => ['abc', 'x'];
        yield 'negativo' => [-5, 100];
    }

    #[DataProvider('invalidas')]
    public function test_medida_invalida_fica_nula(mixed $width, mixed $height): void
    {
        $message = $this->ingest(['imageMessage' => ['width' => $width, 'height' => $height]]);

        $this->assertNull($message->media_width);
        $this->assertNull($message->media_height);
    }

    private function send(string $name, string $bytes): Message
    {
        $path = tempnam(sys_get_temp_dir(), 'dim');
        file_put_contents($path, $bytes);
        $ticket = Ticket::factory()->for(Contact::factory()->create(['wa_id' => self::PEER]))->for($this->channel)->create(['status' => TicketStatus::EM_ATENDIMENTO]);

        try {
            return app(SendTicketMedia::class)($ticket, User::factory()->create(), new UploadedFile($path, $name, null, null, true));
        } finally {
            @unlink($path);
        }
    }

    public function test_foto_enviada_pelo_painel_grava_a_medida_do_arquivo(): void
    {
        $image = imagecreatetruecolor(600, 800);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        $message = $this->send('foto.png', $png);

        $this->assertSame([600, 800], [$message->media_width, $message->media_height]);
    }

    public function test_video_enviado_pelo_painel_fica_sem_medida(): void
    {
        $message = $this->send('video.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08free");

        $this->assertNull($message->media_width);
        $this->assertNull($message->media_height);
    }

    public function test_foto_corrompida_enviada_pelo_painel_segue_sem_medida(): void
    {
        $message = $this->send('foto.png', "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR");

        $this->assertNull($message->media_width);
        $this->assertNull($message->media_height);
    }

    /** JPEG 400x300 com um APP1/Exif mínimo (só a tag Orientation) logo depois do SOI. */
    private function jpegComOrientacao(int $orientation, string $order = 'II', bool $truncar = false): string
    {
        $image = imagecreatetruecolor(400, 300);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();

        $pack = fn (int $n): string => pack($order === 'II' ? 'v' : 'n', $n);
        $tiff = $order.($order === 'II' ? "*\x00" : "\x00*").pack($order === 'II' ? 'V' : 'N', 8)
            .$pack(1).$pack(0x0112).$pack(3).pack($order === 'II' ? 'V' : 'N', 1).$pack($orientation)."\x00\x00"
            .pack('V', 0);
        $app1 = "Exif\x00\x00".$tiff;

        if ($truncar) {
            $app1 = substr($app1, 0, 20);
        }

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
    }

    /** @return iterable<string, array{int, string, array{int, int}}> */
    public static function orientacoes(): iterable
    {
        yield 'em pé (6), little-endian' => [6, 'II', [300, 400]];
        yield 'em pé (8), big-endian' => [8, 'MM', [300, 400]];
        yield 'normal (1)' => [1, 'II', [400, 300]];
        yield 'espelhada sem giro (2)' => [2, 'MM', [400, 300]];
    }

    /** @param  array{int, int}  $esperado */
    #[DataProvider('orientacoes')]
    public function test_foto_do_painel_respeita_a_orientacao_exif(int $orientation, string $order, array $esperado): void
    {
        $message = $this->send('foto.jpg', $this->jpegComOrientacao($orientation, $order));

        $this->assertSame($esperado, [$message->media_width, $message->media_height]);
    }

    public function test_exif_truncado_deixa_a_medida_crua_sem_erro(): void
    {
        $message = $this->send('foto.jpg', $this->jpegComOrientacao(6, truncar: true));

        $this->assertSame([400, 300], [$message->media_width, $message->media_height]);
    }
}
