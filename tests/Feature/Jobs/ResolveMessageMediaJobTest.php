<?php

namespace Tests\Feature\Jobs;

use App\Enums\MessageDirection;
use App\Events\MessageStatusChanged;
use App\Jobs\ResolveMessageMediaJob;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\NoSeekStream;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FileAttributes;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\FilesystemException;
use League\Flysystem\UnableToWriteFile;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

use function count;
use function fseek;
use function in_array;
use function is_resource;
use function mb_strlen;
use function parse_url;
use function preg_quote;
use function rawurldecode;
use function rawurlencode;
use function str_contains;
use function str_repeat;
use function stream_get_contents;

class ResolveMessageMediaJobTest extends TestCase
{
    use RefreshDatabase;

    private const PEER = '5516997524950@c.us';

    private const SERIALIZED = 'false_5516997524950@c.us_IMG1';

    private Message $message;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key', 'media.disk' => 'media']);
        Storage::fake('media');

        $ticket = Ticket::factory()
            ->for(Contact::factory()->create(['wa_id' => self::PEER]))
            ->for(Channel::factory()->connected()->create(['waha_session' => 'main']))
            ->create();

        $this->message = Message::factory()->for($ticket)->create([
            'wa_message_id' => 'IMG1',
            'type' => 'media',
            'body' => '',
            'direction' => MessageDirection::IN,
        ]);
    }

    /**
     * Simula o WAHA: a busca da mensagem responde `$media` e só os arquivos de `$stored` existem.
     *
     * @param  array<string, mixed>|null  $media
     * @param  list<string>  $stored  caminhos completos (`/api/files/...`) que respondem 206
     */
    private function fakeWaha(?array $media, array $stored = []): void
    {
        Http::fake(function (Request $request) use ($media, $stored) {
            $path = rawurldecode((string) parse_url($request->url(), PHP_URL_PATH));

            if (str_contains($path, '/chats/')) {
                return Http::response(['id' => 'x', 'media' => $media]);
            }

            if (! in_array($path, $stored, true)) {
                return Http::response('', 404);
            }

            // A busca do arquivo pede só o primeiro byte (206); a cópia lê o arquivo inteiro (200).
            return $request->hasHeader('Range') ? Http::response('C', 206) : Http::response('CONTEUDO', 200);
        });
    }

    public function test_busca_a_midia_pelo_id_e_grava_o_nome_que_existe_no_waha(): void
    {
        Event::fake([MessageStatusChanged::class]);
        $this->fakeWaha(['filename' => 'IMG1.jpeg', 'mimetype' => 'image/jpeg; x=y'], ['/api/files/main/IMG1.jpeg']);

        (new ResolveMessageMediaJob($this->message->id))->handle();

        $fresh = $this->message->fresh();
        $this->assertSame('IMG1.jpeg', $fresh?->media_ref);
        $this->assertSame('image/jpeg', $fresh->media_mime);
        $this->assertSame('IMG1.jpeg', $fresh->media_name);
        Http::assertSent(fn (Request $r) => $r->method() === 'GET'
            && str_contains($r->url(), '/api/main/chats/'.rawurlencode(self::PEER).'/messages/'.rawurlencode(self::SERIALIZED))
            && str_contains($r->url(), 'downloadMedia=true'));
        Event::assertDispatched(MessageStatusChanged::class);
    }

    public function test_midia_enviada_por_nos_e_buscada_com_o_id_de_saida(): void
    {
        $this->message->update(['direction' => MessageDirection::OUT]);
        $saida = 'true_'.self::PEER.'_IMG1.jpeg';
        $this->fakeWaha(['mimetype' => 'image/jpeg'], ["/api/files/main/{$saida}"]);

        (new ResolveMessageMediaJob($this->message->id))->handle();

        $this->assertSame($saida, $this->message->fresh()?->media_ref);
    }

    public function test_acha_o_arquivo_pelo_id_serializado_quando_o_filename_nao_existe(): void
    {
        $this->fakeWaha(['filename' => 'outro.jpeg', 'mimetype' => 'image/jpeg'], ['/api/files/main/'.self::SERIALIZED.'.jpeg']);

        (new ResolveMessageMediaJob($this->message->id))->handle();

        $this->assertSame(self::SERIALIZED.'.jpeg', $this->message->fresh()?->media_ref);
    }

    public function test_sem_filename_deriva_o_nome_do_id_e_da_extensao_do_mimetype(): void
    {
        $this->fakeWaha(['url' => 'https://mmg.whatsapp.net/x.enc', 'mimetype' => 'audio/ogg; codecs=opus'], ['/api/files/IMG1.ogg']);

        (new ResolveMessageMediaJob($this->message->id))->handle();

        $this->assertSame('IMG1.ogg', $this->message->fresh()?->media_ref);
    }

    public function test_usa_o_nome_da_url_do_proprio_waha(): void
    {
        $this->fakeWaha(['url' => 'http://localhost:3000/api/files/main/arquivo%40x.pdf', 'mimetype' => 'application/pdf'], ['/api/files/main/arquivo@x.pdf']);

        (new ResolveMessageMediaJob($this->message->id))->handle();

        $this->assertSame('arquivo@x.pdf', $this->message->fresh()?->media_ref);
    }

    public function test_nome_invalido_do_waha_nunca_e_gravado(): void
    {
        $this->fakeWaha(['filename' => '../x'], []);

        try {
            (new ResolveMessageMediaJob($this->message->id))->handle();
            $this->fail('Deveria pedir nova tentativa');
        } catch (RuntimeException) {
            $this->assertNull($this->message->fresh()?->media_ref);
        }
    }

    public function test_mimetype_longo_e_cortado_para_caber_na_coluna(): void
    {
        $this->fakeWaha(['filename' => 'a.jpg', 'mimetype' => 'image/'.str_repeat('x', 300)], ['/api/files/main/a.jpg']);

        (new ResolveMessageMediaJob($this->message->id))->handle();

        $this->assertSame(100, mb_strlen((string) $this->message->fresh()?->media_mime));
    }

    /**
     * @return array<string, array{array<string, mixed>, string|null, list<string>}> o que o WAHA informou, o que já estava gravado
     *                                                                               e os nomes testados, na ordem
     */
    public static function candidatos(): array
    {
        $s = self::SERIALIZED;

        return [
            'nome do WAHA com a extensão do tipo' => [['filename' => 'a.jpg', 'mimetype' => 'image/jpeg'], null, ['a.jpg', $s.'.jpg', 'IMG1.jpg', $s.'.jpeg', 'IMG1.jpeg']],
            'nome repetido entra uma vez só' => [['filename' => 'IMG1.jpeg', 'mimetype' => 'image/jpeg'], null, ['IMG1.jpeg', $s.'.jpeg', $s.'.jpg', 'IMG1.jpg']],
            'nome já gravado vem antes do informado' => [['filename' => 'novo.png', 'mimetype' => 'image/png'], 'antigo.bin', ['antigo.bin', 'novo.png', $s.'.bin', 'IMG1.bin', $s.'.png', 'IMG1.png']],
            'nome que sai do diretório nunca é testado' => [['filename' => '../x', 'mimetype' => 'image/jpeg'], null, [$s.'.jpeg', 'IMG1.jpeg', $s.'.jpg', 'IMG1.jpg']],
            'nome sem ponto não vira extensão' => [['filename' => 'semponto', 'mimetype' => 'application/x-desconhecido'], null, ['semponto']],
            'só a extensão final conta' => [['filename' => 'laudo.final.docx', 'mimetype' => null], null, ['laudo.final.docx', $s.'.docx', 'IMG1.docx']],
        ];
    }

    /**
     * @param  array<string, mixed>  $media
     * @param  list<string>  $expected
     */
    #[DataProvider('candidatos')]
    public function test_nenhum_candidato_existe_registra_o_que_foi_tentado_e_pede_nova_tentativa(array $media, ?string $given, array $expected): void
    {
        Log::spy();
        $this->message->update(['media_ref' => $given, 'media_mime' => null]);
        $this->fakeWaha($media, []);

        try {
            (new ResolveMessageMediaJob($this->message->id))->handle();
            $this->fail('Deveria pedir nova tentativa');
        } catch (RuntimeException) {
            $this->assertSame($given, $this->message->fresh()?->media_ref);
            Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $text, array $context): bool => $context === ['message' => $this->message->id, 'candidatos' => $expected, 'mime' => $media['mimetype']]);
        }
    }

    public function test_midia_sem_objeto_media_pede_nova_tentativa(): void
    {
        $this->fakeWaha(null);

        $this->expectException(RuntimeException::class);

        (new ResolveMessageMediaJob($this->message->id))->handle();
    }

    public function test_midia_ja_apontando_para_arquivo_existente_so_confirma(): void
    {
        $this->message->update(['media_ref' => 'ok.jpeg', 'media_mime' => 'image/jpeg']);
        $this->fakeWaha(['filename' => 'ok.jpeg', 'mimetype' => 'image/jpeg'], ['/api/files/main/ok.jpeg']);

        (new ResolveMessageMediaJob($this->message->id))->handle();

        $this->assertSame('ok.jpeg', $this->message->fresh()?->media_ref);
    }

    public function test_waha_fora_do_ar_pede_nova_tentativa(): void
    {
        Http::fake(['*' => Http::response('boom', 500)]);

        $this->expectException(RuntimeException::class);

        (new ResolveMessageMediaJob($this->message->id))->handle();
    }

    public function test_copia_o_arquivo_do_waha_para_o_disco_antes_de_avisar_a_tela(): void
    {
        $pathAtTheEvent = null;
        Event::listen(MessageStatusChanged::class, function (MessageStatusChanged $event) use (&$pathAtTheEvent): void {
            $pathAtTheEvent = Message::query()->find($this->message->id)?->media_path;
        });
        $this->fakeWaha(['filename' => 'IMG1.jpeg', 'mimetype' => 'image/jpeg'], ['/api/files/main/IMG1.jpeg']);

        (new ResolveMessageMediaJob($this->message->id))->handle();

        $fresh = $this->message->fresh();
        $this->assertMatchesRegularExpression('#^inbound/'.$this->message->channel_id.'/\d{4}/\d{2}/[0-9a-f-]{36}\.jpeg$#', (string) $fresh?->media_path);
        $this->assertSame('CONTEUDO', Storage::disk('media')->get((string) $fresh?->media_path));
        $this->assertSame(8, $fresh?->media_size);
        $this->assertSame($fresh?->media_path, $pathAtTheEvent, 'a tela só é avisada depois de a cópia existir');
    }

    public function test_rodar_de_novo_nao_copia_nem_chama_o_waha_outra_vez(): void
    {
        $this->fakeWaha(['filename' => 'IMG1.jpeg', 'mimetype' => 'image/jpeg'], ['/api/files/main/IMG1.jpeg']);
        (new ResolveMessageMediaJob($this->message->id))->handle();
        $path = $this->message->fresh()?->media_path;
        $requests = count(Http::recorded());

        (new ResolveMessageMediaJob($this->message->id))->handle();

        $this->assertSame($path, $this->message->fresh()?->media_path);
        $this->assertCount(1, Storage::disk('media')->allFiles());
        $this->assertCount($requests, Http::recorded());
    }

    public function test_falha_ao_ler_o_arquivo_relanca_e_deixa_a_mensagem_abrindo_pelo_waha(): void
    {
        Http::fake(function (Request $request) {
            $path = rawurldecode((string) parse_url($request->url(), PHP_URL_PATH));

            if (str_contains($path, '/chats/')) {
                return Http::response(['id' => 'x', 'media' => ['filename' => 'IMG1.jpeg', 'mimetype' => 'image/jpeg']]);
            }

            return $request->hasHeader('Range') ? Http::response('C', 206) : Http::response('erro', 500);
        });
        $retried = false;

        try {
            (new ResolveMessageMediaJob($this->message->id))->handle();
        } catch (RuntimeException) {
            $retried = true;
        }

        $this->assertTrue($retried, 'a falha de cópia precisa relançar para o job tentar de novo');
        $fresh = $this->message->fresh();
        $this->assertSame('IMG1.jpeg', $fresh?->media_ref);
        $this->assertNull($fresh?->media_path);
        $this->assertSame([], Storage::disk('media')->allFiles());
    }

    public function test_mensagem_apagada_ou_sem_midia_nao_chama_o_waha(): void
    {
        Http::fake();
        Event::fake([MessageStatusChanged::class]);
        $text = Message::factory()->for($this->message->ticket)->create(['type' => 'text', 'body' => 'oi']);

        (new ResolveMessageMediaJob($text->id))->handle();
        (new ResolveMessageMediaJob($this->message->id + 1000))->handle();

        Http::assertNothingSent();
        Event::assertNotDispatched(MessageStatusChanged::class);
    }

    public function test_waha_que_acha_o_arquivo_mas_nao_o_entrega_relanca_sem_gravar_a_copia(): void
    {
        Http::fake(function (Request $request) {
            $path = rawurldecode((string) parse_url($request->url(), PHP_URL_PATH));

            if (str_contains($path, '/chats/')) {
                return Http::response(['id' => 'x', 'media' => ['filename' => 'IMG1.jpeg', 'mimetype' => 'image/jpeg']]);
            }

            // A busca pede só o primeiro byte e acha; a leitura inteira não encontra o arquivo em nenhum dos dois caminhos.
            return $request->hasHeader('Range') ? Http::response('C', 206) : Http::response('', 404);
        });

        try {
            (new ResolveMessageMediaJob($this->message->id))->handle();
            $this->fail('devia pedir nova tentativa');
        } catch (RuntimeException $e) {
            $this->assertSame('O WAHA não entregou o arquivo da mensagem '.$this->message->id, $e->getMessage());
        }

        $this->assertNull($this->message->fresh()?->media_path);
        $this->assertSame([], Storage::disk('media')->allFiles());
    }

    public function test_disco_que_recusa_a_gravacao_relanca_com_o_motivo_do_disco(): void
    {
        $this->fakeWaha(['filename' => 'IMG1.jpeg', 'mimetype' => 'image/jpeg'], ['/api/files/main/IMG1.jpeg']);
        $adapter = Mockery::mock(FilesystemAdapter::class);
        $adapter->shouldReceive('writeStream')->once()->andThrow(UnableToWriteFile::atLocation('inbound/x.jpeg', 'bucket cheio'));
        Storage::set('media', new \Illuminate\Filesystem\FilesystemAdapter(new Filesystem($adapter), $adapter, ['throw' => false]));

        try {
            (new ResolveMessageMediaJob($this->message->id))->handle();
            $this->fail('devia pedir nova tentativa');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Não foi possível guardar a mídia da mensagem '.$this->message->id.' no disco', $e->getMessage());
            $this->assertStringContainsString('bucket cheio', $e->getMessage());
        }

        $this->assertNull($this->message->fresh()?->media_path);
    }

    public function test_grava_com_stream_rebobinavel_mesmo_quando_o_corpo_do_waha_nao_e(): void
    {
        Http::fake(function (Request $request) {
            $path = rawurldecode((string) parse_url($request->url(), PHP_URL_PATH));

            if (str_contains($path, '/chats/')) {
                return Http::response(['id' => 'x', 'media' => ['filename' => 'IMG1.jpeg', 'mimetype' => 'image/jpeg']]);
            }

            if ($request->hasHeader('Range')) {
                return Http::response('C', 206);
            }

            // O corpo em stream do WAHA não volta atrás; o SDK do S3 precisa rebobinar para assinar o envio.
            return Create::promiseFor(new Response(200, [], new NoSeekStream(Utils::streamFor('CONTEUDO'))));
        });
        $received = null;
        $adapter = Mockery::mock(FilesystemAdapter::class);
        $adapter->shouldReceive('writeStream')->once()->andReturnUsing(function (string $path, $contents) use (&$received): void {
            if (@fseek($contents, 0) !== 0) {
                throw UnableToWriteFile::atLocation($path, 'Stream is not seekable');
            }
            $received = stream_get_contents($contents);
        });
        $adapter->shouldReceive('fileSize')->andReturn(new FileAttributes('x', 8));
        Storage::set('media', new \Illuminate\Filesystem\FilesystemAdapter(new Filesystem($adapter), $adapter, ['throw' => false]));

        (new ResolveMessageMediaJob($this->message->id))->handle();

        $this->assertSame('CONTEUDO', $received);
        $this->assertNotNull($this->message->fresh()?->media_path);
    }

    public function test_tipo_com_espacos_em_volta_do_parametro_e_gravado_limpo(): void
    {
        $this->fakeWaha(['filename' => 'IMG1.jpeg', 'mimetype' => 'image/jpeg ; charset=binary'], ['/api/files/main/IMG1.jpeg']);

        (new ResolveMessageMediaJob($this->message->id))->handle();

        $this->assertSame('image/jpeg', $this->message->fresh()?->media_mime);
    }

    public function test_nome_de_exibicao_ja_gravado_nao_e_trocado_pelo_nome_do_arquivo(): void
    {
        $this->message->update(['media_name' => 'Foto da loja.jpg']);
        $this->fakeWaha(['filename' => 'IMG1.jpeg', 'mimetype' => 'image/jpeg'], ['/api/files/main/IMG1.jpeg']);

        (new ResolveMessageMediaJob($this->message->id))->handle();

        $fresh = $this->message->fresh();
        $this->assertSame('Foto da loja.jpg', $fresh?->media_name);
        $this->assertSame('IMG1.jpeg', $fresh->media_ref);
    }

    public function test_o_nome_ja_gravado_e_o_primeiro_candidato(): void
    {
        $this->message->update(['media_ref' => 'antigo.bin', 'media_path' => null]);
        $this->fakeWaha(['filename' => 'outro.jpeg', 'mimetype' => 'image/jpeg'], ['/api/files/main/antigo.bin']);

        (new ResolveMessageMediaJob($this->message->id))->handle();

        $this->assertSame('antigo.bin', $this->message->fresh()?->media_ref);
    }

    public function test_extensao_do_nome_informado_vale_quando_o_tipo_e_desconhecido(): void
    {
        $this->fakeWaha(['filename' => 'laudo.docx', 'mimetype' => 'application/x-desconhecido'], ['/api/files/main/IMG1.docx']);

        (new ResolveMessageMediaJob($this->message->id))->handle();

        $this->assertSame('IMG1.docx', $this->message->fresh()?->media_ref);
    }

    /** @return array<string, array{string, string}> */
    public static function nomesDeArquivo(): array
    {
        return [
            'maiúscula vira minúscula' => ['FOTO.JPEG', '.jpeg'],
            'só letras e números ficam' => ['foto.jp-g', '.jpg'],
            'números ficam' => ['video.mp4', '.mp4'],
            'sem extensão' => ['semextensao', ''],
        ];
    }

    #[DataProvider('nomesDeArquivo')]
    public function test_extensao_da_copia_vem_do_nome_do_arquivo_em_minusculas(string $ref, string $suffix): void
    {
        $this->fakeWaha(['filename' => $ref, 'mimetype' => 'image/jpeg'], ['/api/files/main/'.$ref]);

        (new ResolveMessageMediaJob($this->message->id))->handle();

        $this->assertMatchesRegularExpression('#^inbound/\d+/\d{4}/\d{2}/[0-9a-f-]{36}'.preg_quote($suffix, '#').'$#', (string) $this->message->fresh()?->media_path);
    }

    /** @return callable(): mixed devolve o fluxo que o disco recebeu, para conferir depois se foi fechado */
    private function discoQueGuarda(bool $falha, ?string &$lido = null): callable
    {
        $captured = null;
        $adapter = Mockery::mock(FilesystemAdapter::class);
        $adapter->shouldReceive('writeStream')->once()->andReturnUsing(function (string $path, $contents) use (&$captured, &$lido, $falha): void {
            $captured = $contents;
            $lido = stream_get_contents($contents);

            if ($falha) {
                throw UnableToWriteFile::atLocation($path, 'bucket cheio');
            }
        });
        $adapter->shouldReceive('fileSize')->andReturn(new FileAttributes('x', 8));
        Storage::set('media', new \Illuminate\Filesystem\FilesystemAdapter(new Filesystem($adapter), $adapter, ['throw' => false]));

        return function () use (&$captured) {
            return $captured;
        };
    }

    /** O disco lê a partir da posição em que o fluxo está: a cópia precisa entregá-lo no começo. */
    public function test_o_disco_recebe_o_fluxo_no_inicio_e_ele_e_fechado_depois(): void
    {
        $this->fakeWaha(['filename' => 'IMG1.jpeg', 'mimetype' => 'image/jpeg'], ['/api/files/main/IMG1.jpeg']);
        $resource = $this->discoQueGuarda(false, $lido);

        (new ResolveMessageMediaJob($this->message->id))->handle();

        $this->assertSame('CONTEUDO', $lido);
        $this->assertIsResource($resource(), 'o disco recebeu o temporário');
        $this->assertFalse(is_resource($resource()), 'o temporário é fechado ao terminar a cópia');
    }

    public function test_o_temporario_e_fechado_tambem_quando_o_disco_recusa(): void
    {
        $this->fakeWaha(['filename' => 'IMG1.jpeg', 'mimetype' => 'image/jpeg'], ['/api/files/main/IMG1.jpeg']);
        $resource = $this->discoQueGuarda(true);

        try {
            (new ResolveMessageMediaJob($this->message->id))->handle();
            $this->fail('devia pedir nova tentativa');
        } catch (RuntimeException $e) {
            $this->assertInstanceOf(FilesystemException::class, $e->getPrevious());
        }

        $this->assertFalse(is_resource($resource()), 'o temporário é fechado mesmo com o erro do disco');
    }
}
