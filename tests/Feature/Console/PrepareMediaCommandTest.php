<?php

namespace Tests\Feature\Console;

use Aws\Command;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use GuzzleHttp\Psr7\Response;
use Illuminate\Filesystem\AwsS3V3Adapter as LaravelS3Adapter;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use League\Flysystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PrepareMediaCommandTest extends TestCase
{
    /** Um disco S3 cujo cliente responde o que a fila do `MockHandler` mandar. */
    private function s3Disk(MockHandler $mock): void
    {
        $client = new S3Client(['region' => 'us-east-1', 'version' => 'latest', 'credentials' => ['key' => 'k', 'secret' => 's'], 'handler' => $mock]);
        $adapter = new AwsS3V3Adapter($client, 'fluxie-beta-media');
        Storage::set('rustfs', new LaravelS3Adapter(new Filesystem($adapter), $adapter, ['bucket' => 'fluxie-beta-media'], $client));
        config(['media.disk' => 'rustfs']);
    }

    public function test_cria_o_bucket_quando_ele_nao_existe(): void
    {
        $mock = new MockHandler([
            new S3Exception('Not Found', new Command('HeadBucket'), ['response' => new Response(404), 'code' => 'NotFound']),
            new Result([]),
        ]);
        $this->s3Disk($mock);

        $this->artisan('app:prepare-media')->expectsOutputToContain('fluxie-beta-media')->assertSuccessful();

        $this->assertCount(0, $mock, 'as duas chamadas (existe? e criar) foram feitas');
        $this->assertSame('CreateBucket', $mock->getLastCommand()?->getName());
    }

    public function test_nao_mexe_no_bucket_que_ja_existe(): void
    {
        $mock = new MockHandler([new Result([])]);
        $this->s3Disk($mock);

        $this->artisan('app:prepare-media')->expectsOutputToContain('fluxie-beta-media')->assertSuccessful();

        $this->assertSame('HeadBucket', $mock->getLastCommand()?->getName());
    }

    /** Disco de mídia local e o disco de backup em S3, cujo cliente responde o que a fila do `MockHandler` mandar. */
    private function s3BackupDisk(MockHandler $mock): void
    {
        $client = new S3Client(['region' => 'us-east-1', 'version' => 'latest', 'credentials' => ['key' => 'k', 'secret' => 's'], 'handler' => $mock]);
        $adapter = new AwsS3V3Adapter($client, 'fluxie-beta-backups');
        Storage::set('rustfs-backups', new LaravelS3Adapter(new Filesystem($adapter), $adapter, ['bucket' => 'fluxie-beta-backups'], $client));
        config(['backup.disk' => 'rustfs-backups']);
        Storage::fake('media');
        config(['media.disk' => 'media']);
    }

    public function test_cria_tambem_o_bucket_de_backup_quando_falta(): void
    {
        $mock = new MockHandler([
            new S3Exception('Not Found', new Command('HeadBucket'), ['response' => new Response(404), 'code' => 'NotFound']),
            new Result([]),
        ]);
        $this->s3BackupDisk($mock);

        $this->artisan('app:prepare-media')->expectsOutputToContain('fluxie-beta-backups')->assertSuccessful();

        $this->assertCount(0, $mock);
        $this->assertSame('CreateBucket', $mock->getLastCommand()?->getName());
    }

    public function test_bucket_de_backup_que_ja_existe_nao_e_recriado(): void
    {
        $mock = new MockHandler([new Result([])]);
        $this->s3BackupDisk($mock);

        $this->artisan('app:prepare-media')->expectsOutputToContain('fluxie-beta-backups')->assertSuccessful();

        $this->assertSame('HeadBucket', $mock->getLastCommand()?->getName());
    }

    public function test_sem_bucket_de_backup_configurado_o_disco_e_local_e_nada_a_preparar(): void
    {
        Storage::fake('media');
        Storage::fake('backups');
        config(['media.disk' => 'media', 'backup.disk' => 'backups']);

        $this->artisan('app:prepare-media')->expectsOutputToContain('Disco de backup local: nada a preparar')->assertSuccessful();
    }

    /** @return iterable<string, array{string, string}> */
    public static function discosSemBucket(): iterable
    {
        yield 'mídia' => ['media', 'AWS_BUCKET'];
        yield 'backup' => ['backup', 'BACKUP_BUCKET'];
    }

    #[DataProvider('discosSemBucket')]
    public function test_disco_s3_sem_bucket_configurado_falha_dizendo_qual_variavel_falta(string $which, string $variable): void
    {
        $client = new S3Client(['region' => 'us-east-1', 'version' => 'latest', 'credentials' => ['key' => 'k', 'secret' => 's'], 'handler' => new MockHandler]);
        $adapter = new AwsS3V3Adapter($client, 'x');
        Storage::set('s3-sem-bucket', new LaravelS3Adapter(new Filesystem($adapter), $adapter, ['bucket' => ''], $client));
        Storage::fake('local-ok');
        config($which === 'media'
            ? ['media.disk' => 's3-sem-bucket', 'backup.disk' => 'local-ok']
            : ['media.disk' => 'local-ok', 'backup.disk' => 's3-sem-bucket']);

        $this->artisan('app:prepare-media')->expectsOutputToContain("({$variable})")->assertFailed();
    }

    public function test_disco_local_nao_tem_nada_a_preparar(): void
    {
        Storage::fake('media');
        config(['media.disk' => 'media']);

        $this->artisan('app:prepare-media')->expectsOutputToContain('nada a preparar')->assertSuccessful();
    }
}
