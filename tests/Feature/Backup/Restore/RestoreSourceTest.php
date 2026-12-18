<?php

namespace Tests\Feature\Backup\Restore;

use App\Services\Backup\Restore\InvalidDump;
use App\Services\Backup\Restore\RestoreSource;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Uid\Ulid;
use Tests\TestCase;

use function fclose;
use function file_get_contents;
use function file_put_contents;
use function fopen;
use function fwrite;
use function glob;
use function is_resource;
use function rewind;
use function stream_wrapper_register;
use function stream_wrapper_unregister;
use function sys_get_temp_dir;
use function tempnam;
use function touch;
use function trigger_error;
use function unlink;

/** Stream de teste: toda leitura dispara E_USER_WARNING, que o Laravel converte em ErrorException. */
class ReadWarningStream
{
    /** Quando ligado, a leitura lança uma exceção que o código não captura, em vez do aviso. */
    public static bool $throws = false;

    /** @var resource|null */
    public $context;

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return true;
    }

    public function stream_read(int $count): string|false
    {
        if (self::$throws) {
            throw new RuntimeException('leitura quebrada');
        }

        trigger_error('leitura interrompida', E_USER_WARNING);

        return false;
    }

    public function stream_eof(): bool
    {
        return false;
    }

    /** @return array<string, mixed> */
    public function stream_stat(): array
    {
        return [];
    }
}

class RestoreSourceTest extends TestCase
{
    private const UPLOAD = 'upload:01arz3ndektsv4rrffq69g5fav';

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = sys_get_temp_dir().'/fluxie-source-'.Str::random(10);
        config(['backup.tmp_path' => $this->tmp]);
        Storage::fake(config()->string('backup.disk'));
    }

    protected function tearDown(): void
    {
        Str::createUlidsNormally();
        File::deleteDirectory($this->tmp);

        parent::tearDown();
    }

    /** No S3 o SDK fecha o stream de origem ao terminar o envio: guardar o arquivo enviado não pode quebrar por isso. */
    public function test_guardar_o_envio_aceita_disco_que_fecha_o_stream(): void
    {
        $local = tempnam(sys_get_temp_dir(), 'dump');
        file_put_contents($local, 'PGDMP');
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('writeStream')->once()->andReturnUsing(fn (string $path, $stream): bool => fclose($stream));
        Storage::set(config()->string('backup.disk'), $disk);

        $this->assertStringStartsWith('upload:', app(RestoreSource::class)->storeUpload($local));

        unlink($local);
    }

    /** O disco do bucket real, com o que o teste precisa trocar (o arquivo enviado já está lá). */
    private function bucketWith(callable $configure): void
    {
        $disk = Storage::disk(config()->string('backup.disk'));
        $disk->put('restauracao/01arz3ndektsv4rrffq69g5fav.dump', 'PGDMP');
        $partial = Mockery::mock($disk)->makePartial();
        $configure($partial);
        Storage::set(config()->string('backup.disk'), $partial);
    }

    private function assertInvalid(callable $act, string $message): void
    {
        try {
            $act();
            $this->fail('devia lançar InvalidDump');
        } catch (InvalidDump $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }

    public function test_arquivo_que_nao_abre_para_leitura_no_bucket_diz_que_nao_leu(): void
    {
        $this->bucketWith(fn ($disk) => $disk->shouldReceive('readStream')->andReturn(null));

        $this->assertInvalid(fn () => app(RestoreSource::class)->fetch(self::UPLOAD), 'Não foi possível ler o arquivo no bucket.');
    }

    public function test_temporario_que_nao_abre_para_escrita_diz_que_nao_preparou(): void
    {
        $this->bucketWith(fn ($disk) => null);
        // O nome da cópia vem do ULID: com ele fixo, o teste põe um diretório nesse caminho e o fopen não consegue abrir.
        Str::createUlidsUsing(fn () => new Ulid('01ARZ3NDEKTSV4RRFFQ69G5FAV'));
        File::makeDirectory($this->tmp.'/restore-01arz3ndektsv4rrffq69g5fav.dump', 0755, true);

        $this->assertInvalid(fn () => app(RestoreSource::class)->fetch(self::UPLOAD), 'Não foi possível preparar o arquivo temporário.');
    }

    public function test_leitura_interrompida_apaga_o_temporario_e_diz_que_nao_leu(): void
    {
        // Stream cujo read dispara aviso do PHP (igual em Windows e Linux, ao contrário de ler um arquivo só-escrita).
        stream_wrapper_register('falha-leitura', ReadWarningStream::class);
        $write = fopen('falha-leitura://x', 'rb');
        $this->bucketWith(fn ($disk) => $disk->shouldReceive('readStream')->andReturn($write));

        $this->assertInvalid(fn () => app(RestoreSource::class)->fetch(self::UPLOAD), 'Não foi possível ler o arquivo no bucket.');
        // O código já fecha o stream que não conseguiu ler; só fecha aqui se ele ficou aberto.
        is_resource($write) && fclose($write);
        $this->assertSame([], glob($this->tmp.'/restore-*.dump'));
        stream_wrapper_unregister('falha-leitura');
    }

    public function test_copia_temporaria_abandonada_ha_mais_de_um_dia_e_apagada_no_proximo_fetch(): void
    {
        $this->bucketWith(fn ($disk) => null);
        File::ensureDirectoryExists($this->tmp);
        $velho = $this->tmp.'/restore-velho.dump';
        $novo = $this->tmp.'/restore-novo.dump';
        touch($velho, now()->subDays(2)->getTimestamp());
        touch($novo, now()->subHour()->getTimestamp());

        $fetched = app(RestoreSource::class)->fetch(self::UPLOAD);

        $this->assertFileDoesNotExist($velho);
        $this->assertFileExists($novo);
        $this->assertSame('PGDMP', file_get_contents($fetched['path']));
    }

    private const ID = '01arz3ndektsv4rrffq69g5fav';

    public function test_gravacao_recusada_fecha_o_stream_do_arquivo_enviado(): void
    {
        $local = tempnam(sys_get_temp_dir(), 'dump');
        file_put_contents($local, 'PGDMP');
        $captured = null;
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('writeStream')->once()->andReturnUsing(function (string $path, $stream) use (&$captured): bool {
            $captured = $stream;

            return false;
        });
        Storage::set(config()->string('backup.disk'), $disk);

        $this->assertInvalid(fn () => app(RestoreSource::class)->storeUpload($local), 'Não foi possível guardar o arquivo enviado.');

        $this->assertNotNull($captured);
        $this->assertFalse(is_resource($captured));
        unlink($local);
    }

    public function test_leitura_concluida_fecha_o_stream_do_bucket(): void
    {
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, 'PGDMP');
        rewind($stream);
        $this->bucketWith(fn ($disk) => $disk->shouldReceive('readStream')->andReturn($stream));

        $fetched = app(RestoreSource::class)->fetch(self::UPLOAD);

        $this->assertFalse(is_resource($stream));
        $this->assertSame('PGDMP', file_get_contents($fetched['path']));
    }

    public function test_erro_inesperado_na_leitura_fecha_o_stream_do_bucket_e_segue_adiante(): void
    {
        stream_wrapper_register('quebra-leitura', ReadWarningStream::class);
        ReadWarningStream::$throws = true;
        $stream = fopen('quebra-leitura://x', 'rb');
        $this->bucketWith(fn ($disk) => $disk->shouldReceive('readStream')->andReturn($stream));

        try {
            app(RestoreSource::class)->fetch(self::UPLOAD);
            $this->fail('devia lançar RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertSame('leitura quebrada', $e->getMessage());
        } finally {
            ReadWarningStream::$throws = false;
            stream_wrapper_unregister('quebra-leitura');
        }

        $this->assertFalse(is_resource($stream));
    }

    public function test_limpeza_de_envios_apaga_so_os_de_mais_de_um_dia(): void
    {
        $this->travelTo('2026-11-12 18:00:00');
        $limit = now()->subHours(24)->getTimestamp();
        $deleted = [];
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('files')->with('restauracao')->andReturn(['restauracao/velho.dump', 'restauracao/no-limite.dump', 'restauracao/novo.dump']);
        $disk->shouldReceive('lastModified')->andReturnUsing(fn (string $path): int => match ($path) {
            'restauracao/velho.dump' => $limit - 1,
            'restauracao/no-limite.dump' => $limit,
            default => $limit + 1,
        });
        $disk->shouldReceive('delete')->andReturnUsing(function (string $path) use (&$deleted): bool {
            $deleted[] = $path;

            return true;
        });
        Storage::set(config()->string('backup.disk'), $disk);

        $count = app(RestoreSource::class)->sweepUploads();

        $this->assertSame(1, $count);
        $this->assertSame(['restauracao/velho.dump'], $deleted);
    }

    public function test_copia_temporaria_com_exatamente_um_dia_nao_e_apagada(): void
    {
        $this->travelTo('2026-11-12 18:00:00');
        $this->bucketWith(fn ($disk) => null);
        File::ensureDirectoryExists($this->tmp);
        $limite = $this->tmp.'/restore-limite.dump';
        touch($limite, now()->subHours(24)->getTimestamp());

        app(RestoreSource::class)->fetch(self::UPLOAD);

        $this->assertFileExists($limite);
    }

    public function test_descartar_a_copia_temporaria_apaga_o_arquivo_e_deixa_o_envio_no_bucket(): void
    {
        $this->bucketWith(fn ($disk) => null);
        $path = $this->tmp.'/restore-x.dump';
        File::ensureDirectoryExists($this->tmp);
        file_put_contents($path, 'x');

        app(RestoreSource::class)->discardTemporary($path);

        $this->assertFileDoesNotExist($path);
        Storage::disk(config()->string('backup.disk'))->assertExists('restauracao/'.self::ID.'.dump');
    }

    public function test_descartar_apaga_a_copia_e_o_envio_mas_so_de_origem_bem_formada(): void
    {
        $this->bucketWith(fn ($disk) => null);
        $bucket = Storage::disk(config()->string('backup.disk'));
        $bucket->put('restauracao/ABC.dump', 'x');
        $path = $this->tmp.'/restore-x.dump';
        File::ensureDirectoryExists($this->tmp);
        file_put_contents($path, 'x');
        $sources = app(RestoreSource::class);

        $sources->discard('upload:ABC');
        $sources->discard('zzzzzzz'.self::ID);
        $bucket->assertExists('restauracao/ABC.dump');
        $bucket->assertExists('restauracao/'.self::ID.'.dump');

        $sources->discard(self::UPLOAD, $path);

        $this->assertFileDoesNotExist($path);
        $bucket->assertMissing('restauracao/'.self::ID.'.dump');
    }

    /** @return array<string, array{string}> */
    public static function origensInvalidas(): array
    {
        return [
            'origem desconhecida' => ['xyz:1'],
            'envio mal formado' => ['upload:ABC'],
            'prefixo estranho' => ['zzzzzzz01arz3ndektsv4rrffq69g5fav'],
        ];
    }

    #[DataProvider('origensInvalidas')]
    public function test_origem_mal_formada_e_recusada_como_invalida(string $source): void
    {
        $this->bucketWith(fn ($disk) => null);

        $this->assertInvalid(fn () => app(RestoreSource::class)->fetch($source), 'Origem do arquivo inválida.');
    }

    public function test_envio_que_sumiu_do_bucket_pede_para_enviar_de_novo(): void
    {
        $this->assertInvalid(fn () => app(RestoreSource::class)->fetch(self::UPLOAD), 'O arquivo enviado não está mais disponível. Envie de novo.');
    }
}
