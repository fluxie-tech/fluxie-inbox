<?php

namespace Tests\Feature\Backup\Restore;

use App\Services\Backup\Restore\AdminDatabase;
use App\Services\Backup\Restore\BackupReview;
use App\Services\Backup\Restore\InvalidDump;
use App\Services\Backup\Restore\StoredDatabase;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

use function file_get_contents;
use function glob;
use function sys_get_temp_dir;

class BackupReviewTest extends TestCase
{
    private const ID = '01arz3ndektsv4rrffq69g5fav';

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = sys_get_temp_dir().'/fluxie-review-'.Str::random(10);
        config(['backup.tmp_path' => $this->tmp, 'app.display_timezone' => 'America/Sao_Paulo']);
        Storage::fake(config()->string('backup.disk'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);

        parent::tearDown();
    }

    private function upload(): string
    {
        Storage::disk(config()->string('backup.disk'))->put('restauracao/'.self::ID.'.dump', 'PGDMP');

        return 'upload:'.self::ID;
    }

    private function fakeToc(string $toc, int $exit = 0): void
    {
        Process::fake(fn (PendingProcess $process) => Process::result($toc, '', $exit));
    }

    public function test_banco_de_administracao_inacessivel_deixa_a_lista_de_guardados_vazia(): void
    {
        $this->mock(AdminDatabase::class, fn (MockInterface $mock) => $mock->shouldReceive('stored')->andThrow(new RuntimeException('sem conexão')));

        $review = app(BackupReview::class);

        $this->assertSame([], $review->stored());
        $this->assertNull($review->reviewStored('qualquer'));
    }

    public function test_envio_que_sumiu_do_servidor_antes_da_leitura_nao_vira_origem(): void
    {
        File::ensureDirectoryExists($this->tmp);
        File::put($this->tmp.'/enviado.dump', 'PGDMP');
        $upload = new UploadedFile($this->tmp.'/enviado.dump', 'backup.dump', test: true);
        File::delete($this->tmp.'/enviado.dump');

        $this->assertNull(app(BackupReview::class)->fromUpload($upload));
        $this->assertSame([], Storage::disk(config()->string('backup.disk'))->allFiles());
    }

    public function test_resume_o_arquivo_enviado_e_apaga_so_a_copia_temporaria(): void
    {
        $this->fakeToc((string) file_get_contents(base_path('tests/Fixtures/restore/toc-esquema-atual.txt')));

        $summary = app(BackupReview::class)->review($this->upload());

        $this->assertSame([
            'name' => 'arquivo enviado',
            'created' => '12/11/2026 16:07',
            'database' => 'dimetal_test',
            'server' => '18.6',
            'dump' => '18.6',
            'compression' => 'zstd',
            'size' => '0,0 MB',
            'entries' => '269',
        ], $summary);
        $this->assertSame([], glob($this->tmp.'/restore-*.dump'));
        Storage::disk(config()->string('backup.disk'))->assertExists('restauracao/'.self::ID.'.dump');
    }

    public function test_arquivo_invalido_e_descartado_do_bucket_e_do_disco_e_a_excecao_segue(): void
    {
        $this->fakeToc('', 1);

        try {
            app(BackupReview::class)->review($this->upload());
            $this->fail('devia lançar InvalidDump');
        } catch (InvalidDump $e) {
            $this->assertStringContainsString('não parece um backup do PostgreSQL', $e->getMessage());
        }

        Storage::disk(config()->string('backup.disk'))->assertMissing('restauracao/'.self::ID.'.dump');
        $this->assertSame([], glob($this->tmp.'/restore-*.dump'));
    }

    public function test_banco_guardado_mostra_nome_data_e_tamanho_em_megabytes(): void
    {
        $this->mock(AdminDatabase::class, fn (MockInterface $mock) => $mock->shouldReceive('stored')->andReturn([
            new StoredDatabase('fluxie_antes_202611110900', CarbonImmutable::parse('2026-11-11 09:00:00'), 1_049_999),
            new StoredDatabase('fluxie_antes_202611120900', CarbonImmutable::parse('2026-11-12 09:00:00'), 1_050_000),
        ]));

        $review = app(BackupReview::class);

        $this->assertSame(['name' => 'fluxie_antes_202611110900', 'created' => '11/11/2026 09:00', 'size' => '1,0 MB'], $review->reviewStored('fluxie_antes_202611110900'));
        $this->assertSame('1,1 MB', $review->reviewStored('fluxie_antes_202611120900')['size'] ?? null);
    }
}
