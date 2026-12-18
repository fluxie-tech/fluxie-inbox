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
use App\Services\Inbox\ProtoMedia;
use App\Services\Inbox\SendTicketMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function chr;
use function file_put_contents;
use function imagecreatetruecolor;
use function imagejpeg;
use function imagepng;
use function ob_get_clean;
use function ob_start;
use function pack;
use function str_repeat;
use function strlen;
use function substr;
use function sys_get_temp_dir;
use function tempnam;
use function uniqid;
use function unlink;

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

    private static function box(string $type, string $payload): string
    {
        return pack('N', 8 + strlen($payload)).$type.$payload;
    }

    /** Cabeçalho de faixa (`tkhd`) com a medida em ponto fixo 16.16 e a matriz de exibição (girada 90 graus ou não). */
    private static function tkhd(int $width, int $height, bool $turned = false, int $version = 0): string
    {
        $matrix = $turned
            ? pack('N9', 0, 0x00010000, 0, 0xFFFF0000, 0, 0, 0, 0, 0x40000000)
            : pack('N9', 0x00010000, 0, 0, 0, 0x00010000, 0, 0, 0, 0x40000000);

        return self::box('tkhd', chr($version)."\x00\x00\x07".str_repeat("\x00", $version === 1 ? 32 : 20).str_repeat("\x00", 16)
            .$matrix.pack('N', $width << 16).pack('N', $height << 16));
    }

    /** MP4 mínimo: faixa de áudio (sem medida) antes da de vídeo, com o `moov` antes ou depois dos dados. */
    private static function mp4(string $videoTkhd, bool $moovAtEnd = false, bool $wideBox = false): string
    {
        $ftyp = self::box('ftyp', "mp42\x00\x00\x00\x00mp42isom");
        $mdat = self::box('mdat', str_repeat("\x00", 64));
        // Tamanho 1 no cabeçalho: o tamanho real (16 de cabeçalho + 8 de dados) vem em 64 bits depois do tipo.
        $wide = $wideBox ? pack('N', 1).'free'.pack('J', 24).str_repeat("\x00", 8) : '';
        $moov = self::box('moov', self::box('mvhd', str_repeat("\x00", 100)).self::box('trak', self::tkhd(0, 0)).self::box('trak', $videoTkhd));

        return $moovAtEnd ? $ftyp.$mdat.$moov : $ftyp.$wide.$moov.$mdat;
    }

    /** @return iterable<string, array{string, array{?int, ?int}}> */
    public static function videos(): iterable
    {
        yield 'vertical' => [self::mp4(self::tkhd(576, 1024)), [576, 1024]];
        yield 'gravado deitado com rotação de 90 graus' => [self::mp4(self::tkhd(1024, 576, turned: true)), [576, 1024]];
        yield 'moov depois dos dados' => [self::mp4(self::tkhd(1280, 720), moovAtEnd: true), [1280, 720]];
        yield 'tkhd versão 1' => [self::mp4(self::tkhd(720, 1280, version: 1)), [720, 1280]];
        yield 'sem moov' => ["\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08free", [null, null]];
        yield 'caixa de 64 bits antes do moov' => [self::mp4(self::tkhd(576, 1024), wideBox: true), [576, 1024]];
        // O moov válido vem depois da caixa torta: quem desiste na caixa torta não o enxerga.
        yield 'caixa menor que o próprio cabeçalho' => [substr(self::mp4(self::tkhd(576, 1024)), 0, 24).pack('N', 4).'free'.substr(self::mp4(self::tkhd(576, 1024)), 24), [null, null]];
        yield 'tkhd cortado' => [self::mp4(self::box('tkhd', "\x00\x00\x00\x07".str_repeat("\x00", 30))), [null, null]];
        yield 'moov truncado' => [substr(self::mp4(self::tkhd(576, 1024)), 0, 60), [null, null]];
    }

    /**
     * O WAHA (GOWS) não manda largura e altura no vídeo que sai, nem no eco: sem ler o arquivo, a bolha do painel ficava no formato padrão.
     *
     * @param  array{?int, ?int}  $expected
     */
    #[DataProvider('videos')]
    public function test_video_enviado_pelo_painel_grava_a_medida_do_arquivo(string $bytes, array $expected): void
    {
        $message = $this->send('video.mp4', $bytes);

        $this->assertSame($expected, [$message->media_width, $message->media_height]);
    }

    public function test_foto_corrompida_enviada_pelo_painel_segue_sem_medida(): void
    {
        $message = $this->send('foto.png', "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR");

        $this->assertNull($message->media_width);
        $this->assertNull($message->media_height);
    }

    /** JPEG 400x300 com um APP1/Exif mínimo (só a tag Orientation) logo depois do SOI. */
    private function jpegComOrientacao(int $orientation, string $order = 'II', int $truncarEm = 0, int $ifdAt = 8): string
    {
        $image = imagecreatetruecolor(400, 300);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();

        $pack = fn (int $n): string => pack($order === 'II' ? 'v' : 'n', $n);
        $tiff = $order.($order === 'II' ? "*\x00" : "\x00*").pack($order === 'II' ? 'V' : 'N', $ifdAt).str_repeat("\x00", $ifdAt - 8)
            .$pack(1).$pack(0x0112).$pack(3).pack($order === 'II' ? 'V' : 'N', 1).$pack($orientation)."\x00\x00"
            .pack('V', 0);
        $app1 = "Exif\x00\x00".$tiff;

        if ($truncarEm > 0) {
            $app1 = substr($app1, 0, $truncarEm);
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
        yield 'valor fora de 1 a 8 (9)' => [9, 'II', [400, 300]];
        yield 'cabeçalho TIFF sem ordem válida' => [6, 'XX', [400, 300]];
    }

    /** @param  array{int, int}  $esperado */
    #[DataProvider('orientacoes')]
    public function test_foto_do_painel_respeita_a_orientacao_exif(int $orientation, string $order, array $esperado): void
    {
        $message = $this->send('foto.jpg', $this->jpegComOrientacao($orientation, $order));

        $this->assertSame($esperado, [$message->media_width, $message->media_height]);
    }

    /** @return iterable<string, array{int}> */
    public static function cortes(): iterable
    {
        yield 'no meio da tag' => [20];
        yield 'antes da contagem de entradas do IFD' => [14];
    }

    #[DataProvider('cortes')]
    public function test_exif_truncado_deixa_a_medida_crua_sem_erro(int $truncarEm): void
    {
        $message = $this->send('foto.jpg', $this->jpegComOrientacao(6, truncarEm: $truncarEm));

        $this->assertSame([400, 300], [$message->media_width, $message->media_height]);
    }

    public function test_jpeg_que_o_php_nao_consegue_ler_fica_sem_medida_e_sem_erro(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'dim');
        file_put_contents($path, "\xFF\xD8"); // só o início: o getimagesize avisa que falhou ao ler (vira exceção no Laravel)

        try {
            $this->assertSame([null, null], ProtoMedia::imageFile($path));
        } finally {
            @unlink($path);
        }
    }

    public function test_foto_sem_exif_fica_com_a_medida_crua(): void
    {
        $image = imagecreatetruecolor(400, 300);
        ob_start();
        imagejpeg($image);

        $message = $this->send('foto.jpg', (string) ob_get_clean());

        $this->assertSame([400, 300], [$message->media_width, $message->media_height]);
    }

    public function test_ifd0_fora_do_offset_8_e_lido_pelo_cabecalho(): void
    {
        $message = $this->send('foto.jpg', $this->jpegComOrientacao(6, ifdAt: 10));

        $this->assertSame([300, 400], [$message->media_width, $message->media_height]);
    }

    public function test_app1_que_declara_mais_bytes_que_o_arquivo_tem_segue_sem_medida_e_sem_erro(): void
    {
        $jpeg = $this->jpegComOrientacao(6);
        // Tamanho do APP1 adulterado para passar do fim do arquivo.
        $jpeg = substr($jpeg, 0, 4).pack('n', 60000).substr($jpeg, 6);

        $message = $this->send('foto.jpg', $jpeg);

        // Sem EXIF legível nem o getimagesize mede o arquivo: sem medida e sem erro, o envio segue.
        $this->assertSame([null, null], [$message->media_width, $message->media_height]);
    }
}
