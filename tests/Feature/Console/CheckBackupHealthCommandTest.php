<?php

namespace Tests\Feature\Console;

use App\Models\User;
use App\Notifications\BackupStale;
use App\Services\Backup\BackupCatalog;
use App\Settings\BackupStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class CheckBackupHealthCommandTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake(config()->string('backup.disk'));
        $this->admin = User::factory()->admin()->create();
        $this->travelTo('2026-11-13 12:00:00');
    }

    public function test_avisa_quando_passa_de_26h(): void
    {
        $this->travelTo('2026-11-12 08:00:00');
        BackupStatus::recordSuccess();
        $this->travelTo('2026-11-13 12:00:00'); // 28 h depois

        $this->artisan('app:check-backup-health')->assertSuccessful();

        Notification::assertSentTo($this->admin, BackupStale::class);
        $this->assertNotNull(BackupStatus::staleAlertedAt());
    }

    /** O banco restaurado lembra o "último backup bom" de antes do próprio dump: o arquivo mais novo no bucket é o que vale. */
    public function test_depois_de_restaurar_vale_o_backup_mais_novo_do_bucket(): void
    {
        $this->travelTo('2026-11-11 02:15:00');
        BackupStatus::recordSuccess();
        Storage::disk(config()->string('backup.disk'))->put('fluxie-2026-11-13-0215-diario.dump', 'x');
        $this->travelTo('2026-11-13 12:00:00');

        $this->artisan('app:check-backup-health')->assertSuccessful();

        Notification::assertNothingSent();
    }

    /** Bucket ilegível não muda nada: vale só o registro. */
    public function test_bucket_ilegivel_deixa_valer_so_o_registro(): void
    {
        $this->mock(BackupCatalog::class, fn (MockInterface $mock) => $mock->shouldReceive('all')->andThrow(new RuntimeException('bucket fora do ar')));
        $this->travelTo('2026-11-12 08:00:00');
        BackupStatus::recordSuccess();
        $this->travelTo('2026-11-13 12:00:00'); // 28 h depois

        $this->artisan('app:check-backup-health')->assertSuccessful();

        Notification::assertSentTo($this->admin, BackupStale::class);
    }

    public function test_nao_avisa_com_backup_recente(): void
    {
        $this->travelTo('2026-11-13 02:15:00');
        BackupStatus::recordSuccess();
        $this->travelTo('2026-11-13 12:00:00');

        $this->artisan('app:check-backup-health')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_primeiro_deploy_sem_backup_da_uma_carencia_de_26h(): void
    {
        $this->artisan('app:check-backup-health')->assertSuccessful();
        Notification::assertNothingSent();

        $this->travelTo('2026-11-14 10:00:00'); // 22 h depois da primeira checagem: o diário das 02:15 ainda não rodou
        $this->artisan('app:check-backup-health')->assertSuccessful();
        Notification::assertNothingSent();

        $this->travelTo('2026-11-14 15:00:00'); // 27 h depois e nunca rodou
        $this->artisan('app:check-backup-health')->assertSuccessful();
        Notification::assertSentTo($this->admin, BackupStale::class);
    }

    public function test_nao_repete_o_aviso_em_24h(): void
    {
        $this->artisan('app:check-backup-health')->assertSuccessful(); // marca a primeira checagem
        $this->travelTo('2026-11-14 15:00:00'); // 27 h: primeiro aviso
        $this->artisan('app:check-backup-health')->assertSuccessful();
        $this->travelTo('2026-11-15 05:00:00'); // 14 h depois do aviso
        $this->artisan('app:check-backup-health')->assertSuccessful();

        Notification::assertSentToTimes($this->admin, BackupStale::class, 1);

        $this->travelTo('2026-11-15 16:00:00'); // 25 h depois do primeiro aviso
        $this->artisan('app:check-backup-health')->assertSuccessful();

        Notification::assertSentToTimes($this->admin, BackupStale::class, 2);
    }

    public function test_vale_o_mais_novo_quando_o_registro_e_o_bucket_existem(): void
    {
        $this->travelTo('2026-11-13 02:15:00');
        BackupStatus::recordSuccess(); // o registro é o mais novo
        Storage::disk(config()->string('backup.disk'))->put('fluxie-2026-11-11-0215-diario.dump', 'x'); // o bucket só tem um velho
        $this->travelTo('2026-11-13 12:00:00');

        $this->artisan('app:check-backup-health')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_sem_registro_vale_o_arquivo_do_bucket_e_avisa_quando_ele_e_velho(): void
    {
        Storage::disk(config()->string('backup.disk'))->put('fluxie-2026-11-11-0215-diario.dump', 'x');

        $this->artisan('app:check-backup-health')->expectsOutputToContain('atrasado')->assertSuccessful();

        Notification::assertSentTo($this->admin, BackupStale::class);
    }
}
