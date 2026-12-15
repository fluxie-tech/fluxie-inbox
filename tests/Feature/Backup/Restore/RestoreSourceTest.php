<?php

namespace Tests\Feature\Backup\Restore;

use App\Services\Backup\Restore\InvalidDump;
use App\Services\Backup\Restore\RestoreSource;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use Symfony\Component\Uid\Ulid;
use Tests\TestCase;

/** Stream de teste: toda leitura dispara E_USER_WARNING, que o Laravel converte em ErrorException. */
class ReadWarningStream
{
    /** @var resource|null */
    public $context;

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return true;
    }

    public function stream_read(int $count): string|false
    {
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

    public function test_bucket_que_recusa_a_gravacao_diz_que_nao_guardou_o_arquivo(): void
    {
        $local = tempnam(sys_get_temp_dir(), 'dump');
        file_put_contents($local, 'PGDMP');
        $this->bucketWith(fn ($disk) => $disk->shouldReceive('writeStream')->andReturn(false));

        $this->assertInvalid(fn () => app(RestoreSource::class)->storeUpload($local), 'Não foi possível guardar o arquivo enviado.');

        unlink($local);
    }

    public function test_arquivo_que_nao_abre_para_leitura_no_bucket_diz_que_nao_leu(): void
    {
        $this->bucketWith(fn ($disk) => $disk->shouldReceive('readStream')->andReturn(null));

        $this->assertInvalid(fn () => app(RestoreSource::class)->fetch(self::UPLOAD), 'Não foi possível ler o arquivo no bucket.');
    }

    public function test_origem_desconhecida_e_recusada(): void
    {
        $this->assertInvalid(fn () => app(RestoreSource::class)->fetch('xyz:1'), 'Origem do arquivo inválida.');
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
}
