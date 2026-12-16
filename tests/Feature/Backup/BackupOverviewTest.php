<?php

namespace Tests\Feature\Backup;

use App\Services\Backup\BackupOverview;
use App\Settings\BackupStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class BackupOverviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('backups');
        config(['app.display_timezone' => 'America/Sao_Paulo']);
    }

    public function test_bucket_ilegivel_avisa_na_tela_e_deixa_a_causa_no_log(): void
    {
        $partial = Mockery::mock(Storage::disk('backups'))->makePartial();
        $partial->shouldReceive('getDriver')->andThrow(new RuntimeException('chave errada'));
        Storage::set('backups', $partial);
        Exceptions::fake();

        $view = app(BackupOverview::class)->forView();

        $this->assertTrue($view['unreadable']);
        $this->assertSame([], $view['files']);
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'chave errada');
    }

    public function test_ultima_restauracao_aparece_no_fuso_de_exibicao(): void
    {
        $this->travelTo('2026-11-12 13:00:00'); // UTC
        BackupStatus::recordRestore('fluxie-2026-11-12-0215-diario.dump', 'Jessé <jotasx@example.com>');

        $last = app(BackupOverview::class)->forView()['lastRestore'];

        $this->assertSame('2026-11-12 10:00', $last['at']->format('Y-m-d H:i'));
        $this->assertSame('fluxie-2026-11-12-0215-diario.dump', $last['file']);
        $this->assertSame('Jessé <jotasx@example.com>', $last['actor']);
    }
}
