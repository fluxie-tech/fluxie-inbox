<?php

namespace Tests\Feature\Services;

use App\Models\Channel;
use App\Services\Waha\WahaClient;
use App\Services\Waha\WahaMedia;
use App\Services\Waha\WahaRequestException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function base64_encode;
use function chr;
use function str_contains;
use function str_repeat;

class WahaMediaTest extends TestCase
{
    use RefreshDatabase;

    private const FILE = ['mimetype' => 'x/y', 'filename' => 'a.bin', 'data' => 'QUJD'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
    }

    private function media(): WahaMedia
    {
        return new WahaMedia(new WahaClient(Channel::query()->firstWhere('waha_session', 'main') ?? Channel::factory()->create(['waha_session' => 'main'])));
    }

    /** O começo de um OGG/Opus: `OggS`, `OpusHead` no byte 28 e o número de canais no byte 37 (66 bytes, 88 caracteres de base64). */
    private static function ogg(int $channels): string
    {
        return 'OggS'.str_repeat("\0", 24).'OpusHead'."\x01".chr($channels).str_repeat("\0", 28);
    }

    /** @return array<string, mixed> */
    private function sentBody(): array
    {
        return Http::recorded()->first()[0]->data();
    }

    /** @return array<string, array{string, string, string, ?string, array<string, mixed>}> */
    public static function sends(): array
    {
        $base = ['session' => 'main', 'chatId' => '5516@c.us', 'file' => self::FILE];

        return [
            'imagem com legenda' => ['image', '/api/sendImage', 'oi', null, $base + ['caption' => 'oi']],
            'imagem sem legenda' => ['image', '/api/sendImage', '', null, $base],
            'vídeo' => ['video', '/api/sendVideo', 'v', null, $base + ['caption' => 'v', 'convert' => false]],
            'documento' => ['document', '/api/sendFile', 'd', null, $base + ['caption' => 'd']],
            'outro tipo vai como arquivo' => ['sticker', '/api/sendFile', '', null, $base],
            'resposta' => ['image', '/api/sendImage', '', 'WAID', $base + ['reply_to' => 'WAID']],
        ];
    }

    /** @param  array<string, mixed>  $expected */
    #[DataProvider('sends')]
    public function test_envia_pelo_endpoint_do_tipo_com_o_corpo_do_contrato(string $kind, string $path, string $caption, ?string $replyTo, array $expected): void
    {
        Http::fake(['*' => Http::response(['id' => 'X'])]);

        $this->media()->send($kind, '5516@c.us', 'x/y', 'a.bin', 'QUJD', $caption, $replyTo);

        Http::assertSent(fn (Request $r): bool => $r->method() === 'POST' && $r->url() === 'http://waha.test:3000'.$path && $r->hasHeader('X-Api-Key', 'test-key'));
        $this->assertSame($expected, $this->sentBody());
    }

    /** @return array<string, array{string, bool, string}> */
    public static function voices(): array
    {
        return [
            'mono vai como está' => [base64_encode(self::ogg(1)), false, 'audio/ogg; codecs=opus'],
            'mono com o resto do arquivo' => [base64_encode(self::ogg(1).str_repeat('x', 500)), false, 'audio/ogg; codecs=opus'],
            'só o começo é lido' => [base64_encode(self::ogg(1)).'!!', false, 'audio/ogg; codecs=opus'],
            'estéreo converte' => [base64_encode(self::ogg(2)), true, 'x/y'],
            'base64 inválido converte' => ['!!!!', true, 'x/y'],
            'vazio converte' => ['', true, 'x/y'],
        ];
    }

    #[DataProvider('voices')]
    public function test_voz_so_pula_a_conversao_quando_ja_e_ogg_opus_mono(string $data, bool $convert, string $mimetype): void
    {
        Http::fake(['*' => Http::response(['id' => 'X'])]);

        $this->media()->send('audio', '5516@c.us', 'x/y', 'a.ogg', $data, 'legenda ignorada', 'WAID');

        Http::assertSent(fn (Request $r): bool => $r->url() === 'http://waha.test:3000/api/sendVoice');
        $this->assertSame([
            'session' => 'main',
            'chatId' => '5516@c.us',
            'file' => ['mimetype' => $mimetype, 'filename' => 'a.ogg', 'data' => $data],
            'reply_to' => 'WAID',
            'convert' => $convert,
        ], $this->sentBody());
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function sendAnswers(): array
    {
        return [
            'objeto' => ['{"id":"X","ack":1}', ['id' => 'X', 'ack' => 1]],
            'chaves numéricas saem' => ['{"0":"a","id":"X"}', ['id' => 'X']],
            'lista' => ['["a"]', []],
            'texto' => ['"x"', []],
            'vazio' => ['', []],
        ];
    }

    /** @param  array<string, mixed>  $expected */
    #[DataProvider('sendAnswers')]
    public function test_devolve_so_o_objeto_da_resposta(string $body, array $expected): void
    {
        Http::fake(['*' => Http::response($body, 201, ['Content-Type' => 'application/json'])]);

        $this->assertSame($expected, $this->media()->send('image', '5516@c.us', 'x/y', 'a.png', 'QUJD'));
    }

    public function test_erro_do_waha_no_envio_sobe_a_excecao(): void
    {
        Http::fake(['*' => Http::response(['message' => 'boom'], 500)]);

        $this->expectException(WahaRequestException::class);

        $this->media()->send('image', '5516@c.us', 'x/y', 'a.png', 'QUJD');
    }

    /** @return array<string, array{mixed, ?array{filename: ?string, mimetype: ?string}}> */
    public static function downloads(): array
    {
        return [
            'sem media' => [['id' => 'x'], null],
            'media que não é objeto' => [['media' => 'x'], null],
            'nome e tipo' => [['media' => ['filename' => 'a.jpg', 'mimetype' => 'image/jpeg']], ['filename' => 'a.jpg', 'mimetype' => 'image/jpeg']],
            'nome vazio' => [['media' => ['filename' => '', 'mimetype' => 'image/jpeg']], ['filename' => null, 'mimetype' => 'image/jpeg']],
            'nome que não é texto' => [['media' => ['filename' => 5]], ['filename' => null, 'mimetype' => null]],
            'tipo que não é texto' => [['media' => ['filename' => 'a', 'mimetype' => 5]], ['filename' => 'a', 'mimetype' => null]],
            'nome da url do waha' => [['media' => ['url' => 'http://waha:3000/api/files/main/foto%201.jpg?x=1']], ['filename' => 'foto 1.jpg', 'mimetype' => null]],
            'url de outro lugar' => [['media' => ['url' => 'https://cdn.whatsapp.net/v/foto.jpg']], ['filename' => null, 'mimetype' => null]],
            'url sem caminho' => [['media' => ['url' => 'https://cdn.whatsapp.net']], ['filename' => null, 'mimetype' => null]],
            'url que não é texto' => [['media' => ['url' => 5]], ['filename' => null, 'mimetype' => null]],
            'sem url' => [['media' => ['mimetype' => 'audio/ogg']], ['filename' => null, 'mimetype' => 'audio/ogg']],
        ];
    }

    /** @param  ?array{filename: ?string, mimetype: ?string}  $expected */
    #[DataProvider('downloads')]
    public function test_pede_o_download_e_le_nome_e_tipo_da_resposta(array $body, ?array $expected): void
    {
        Http::fake(['*' => Http::response($body)]);

        $this->assertSame($expected, $this->media()->downloadMessageMedia('5516@c.us', 'false_5516@c.us_A'));

        Http::assertSent(fn (Request $r): bool => $r->method() === 'GET'
            && $r->url() === 'http://waha.test:3000/api/main/chats/5516%40c.us/messages/false_5516%40c.us_A?downloadMedia=true');
    }

    public function test_erro_do_waha_no_download_sobe_a_excecao(): void
    {
        Http::fake(['*' => Http::response(['message' => 'boom'], 500)]);

        $this->expectException(WahaRequestException::class);

        $this->media()->downloadMessageMedia('5516@c.us', 'A');
    }

    /** @return array<string, array{int, ?string}> */
    public static function storedStatuses(): array
    {
        return ['200' => [200, 'a'], '206' => [206, 'a'], '201' => [201, null], '404' => [404, null], '416' => [416, null], '500' => [500, null]];
    }

    #[DataProvider('storedStatuses')]
    public function test_arquivo_guardado_so_existe_com_200_ou_206(int $status, ?string $expected): void
    {
        Http::fake(['*' => Http::response('', $status)]);

        $this->assertSame($expected, $this->media()->firstStoredFile(['a']));
    }

    public function test_procura_cada_nome_na_sessao_e_na_raiz_pedindo_so_o_primeiro_byte(): void
    {
        $seen = [];
        Http::fake(function (Request $r, array $options) use (&$seen) {
            $seen[] = [$r->url(), $r->header('Range'), $r->header('Accept-Encoding'), $options['stream'] ?? null];

            return Http::response('', str_contains($r->url(), '/api/files/b%20c') && ! str_contains($r->url(), '/main/') ? 206 : 404);
        });

        $this->assertSame('b c', $this->media()->firstStoredFile(['a', 'b c']));

        $this->assertSame([
            ['http://waha.test:3000/api/files/main/a', ['bytes=0-0'], ['identity'], true],
            ['http://waha.test:3000/api/files/a', ['bytes=0-0'], ['identity'], true],
            ['http://waha.test:3000/api/files/main/b%20c', ['bytes=0-0'], ['identity'], true],
            ['http://waha.test:3000/api/files/b%20c', ['bytes=0-0'], ['identity'], true],
        ], $seen);
    }

    public function test_sem_nenhum_nome_guardado_devolve_nulo(): void
    {
        Http::fake(['*' => Http::response('', 404)]);

        $this->assertNull($this->media()->firstStoredFile([]));
        $this->assertNull($this->media()->firstStoredFile(['a']));
    }

    public function test_le_o_arquivo_em_stream_repassando_o_range_e_tentando_a_raiz_depois_da_sessao(): void
    {
        $seen = [];
        Http::fake(function (Request $r, array $options) use (&$seen) {
            $seen[] = [$r->url(), $r->header('Range'), $r->header('Accept-Encoding'), $options['stream'] ?? null];

            return str_contains($r->url(), '/main/') ? Http::response('', 404) : Http::response('corpo', 206);
        });

        $response = $this->media()->streamFile('a b.ogg', 'bytes=0-9');

        $this->assertSame(206, $response?->status());
        $this->assertSame([
            ['http://waha.test:3000/api/files/main/a%20b.ogg', ['bytes=0-9'], ['identity'], true],
            ['http://waha.test:3000/api/files/a%20b.ogg', ['bytes=0-9'], ['identity'], true],
        ], $seen);
    }

    public function test_stream_sem_range_nao_manda_o_cabecalho(): void
    {
        Http::fake(['*' => Http::response('corpo')]);

        $this->assertSame(200, $this->media()->streamFile('a.ogg')?->status());

        Http::assertSent(fn (Request $r): bool => ! $r->hasHeader('Range') && $r->hasHeader('Accept-Encoding', 'identity'));
    }

    public function test_stream_sem_arquivo_devolve_nulo_e_range_invalido_passa_adiante(): void
    {
        Http::fake(['*' => Http::sequence()->push('', 404)->push('', 404)->push('', 416)]);
        $media = $this->media();

        $this->assertNull($media->streamFile('a.ogg'));
        $this->assertSame(416, $media->streamFile('a.ogg', 'bytes=99-')?->status());
    }

    public function test_erro_do_waha_no_stream_sobe_a_excecao(): void
    {
        Http::fake(['*' => Http::response(['message' => 'boom'], 500)]);

        $this->expectException(WahaRequestException::class);

        $this->media()->streamFile('a.ogg');
    }
}
