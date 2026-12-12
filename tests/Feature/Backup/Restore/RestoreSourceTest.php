<?php

namespace Tests\Feature\Backup\Restore;

use App\Services\Backup\Restore\RestoreSource;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class RestoreSourceTest extends TestCase
{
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
}
