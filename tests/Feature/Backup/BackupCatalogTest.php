<?php

namespace Tests\Feature\Backup;

use App\Services\Backup\BackupCatalog;
use App\Services\Backup\BackupKind;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

use function array_map;
use function range;

class BackupCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('backups');
        config(['app.display_timezone' => 'America/Sao_Paulo']);
    }

    private function catalog(): BackupCatalog
    {
        return new BackupCatalog;
    }

    /** Grava um arquivo no bucket com o nome do catálogo, `$daysAgo` dias antes de um dia fixo. */
    private function stored(BackupKind $kind, int $daysAgo, string $content = 'x'): string
    {
        $name = $this->catalog()->name($kind, CarbonImmutable::parse('2026-11-13 05:15:00', 'UTC')->subDays($daysAgo));
        Storage::disk('backups')->put($name, $content);

        return $name;
    }

    public function test_nome_usa_o_fuso_de_exibicao(): void
    {
        $at = CarbonImmutable::parse('2026-11-13 05:15:00', 'UTC');

        $this->assertSame('fluxie-2026-11-13-0215-diario.dump', $this->catalog()->name(BackupKind::Diario, $at));
        $this->assertSame('fluxie-2026-11-13-0215-semanal.dump', $this->catalog()->name(BackupKind::Semanal, $at));
        $this->assertSame('fluxie-2026-11-13-0215-manual.dump', $this->catalog()->name(BackupKind::Manual, $at));
    }

    public function test_lista_do_mais_novo_ao_mais_velho_e_ignora_arquivo_estranho(): void
    {
        $old = $this->stored(BackupKind::Diario, 2, 'aaa');
        $new = $this->stored(BackupKind::Manual, 0, 'bbbbb');
        Storage::disk('backups')->put('lixo.txt', 'x');
        Storage::disk('backups')->put('dimetal-x.dump', 'x');

        $all = $this->catalog()->all();

        $this->assertSame([$new, $old], array_map(fn ($file) => $file->name, $all));
        $this->assertSame(BackupKind::Manual, $all[0]->kind);
        $this->assertSame(5, $all[0]->size);
        $this->assertSame('2026-11-13 02:15', $all[0]->createdAt->format('Y-m-d H:i'));
    }

    public function test_rotulo_de_cada_tipo(): void
    {
        $this->assertSame(
            ['Diário', 'Semanal', 'Manual', 'Antes de restaurar'],
            array_map(fn (BackupKind $kind): string => $kind->label(), [BackupKind::Diario, BackupKind::Semanal, BackupKind::Manual, BackupKind::Antes]),
        );
    }

    public function test_find_so_acha_nome_da_lista(): void
    {
        $name = $this->stored(BackupKind::Diario, 0);

        $this->assertSame($name, $this->catalog()->find($name)?->name);
        $this->assertNull($this->catalog()->find('../.env'));
        $this->assertNull($this->catalog()->find('dimetal-2026-01-01-0000-diario.dump'));
    }

    public function test_prune_mantem_7_diarios_2_semanais_3_manuais(): void
    {
        foreach (range(0, 8) as $i) {
            $this->stored(BackupKind::Diario, $i);
        }
        foreach (range(0, 3) as $i) {
            $this->stored(BackupKind::Semanal, $i * 7);
        }
        foreach (range(0, 4) as $i) {
            $this->stored(BackupKind::Manual, $i);
        }
        foreach (range(0, 3) as $i) {
            $this->stored(BackupKind::Antes, $i);
        }

        $this->assertSame(2 + 2 + 2 + 2, $this->catalog()->prune());

        $left = collect($this->catalog()->all());
        $this->assertCount(7, $left->where('kind', BackupKind::Diario));
        $this->assertCount(2, $left->where('kind', BackupKind::Semanal));
        $this->assertCount(3, $left->where('kind', BackupKind::Manual));
        $this->assertCount(2, $left->where('kind', BackupKind::Antes));
        $this->assertNotNull($this->catalog()->find($this->catalog()->name(BackupKind::Diario, CarbonImmutable::parse('2026-11-13 05:15:00', 'UTC'))));
        $this->assertNull($this->catalog()->find($this->catalog()->name(BackupKind::Diario, CarbonImmutable::parse('2026-11-13 05:15:00', 'UTC')->subDays(8))));
    }

    public function test_lista_backups_antigos_dimetal_junto_com_os_novos_por_data(): void
    {
        Storage::disk('backups')->put('dimetal-2026-11-10-0300-diario.dump', 'x');
        Storage::disk('backups')->put('fluxie-2026-11-16-0300-diario.dump', 'x');

        $this->assertSame(
            ['fluxie-2026-11-16-0300-diario.dump', 'dimetal-2026-11-10-0300-diario.dump'],
            array_map(fn ($file) => $file->name, $this->catalog()->all()),
        );
    }

    public function test_nome_leva_a_versao_da_release_sem_o_v(): void
    {
        config(['fluxie.version' => 'v0.3.0']);
        $at = CarbonImmutable::parse('2026-11-13 05:15:00', 'UTC');

        $this->assertSame('fluxie-2026-11-13-0215-diario-v0.3.0.dump', $this->catalog()->name(BackupKind::Diario, $at));
        $this->assertSame('fluxie-2026-11-13-0215-semanal-v0.3.0.dump', $this->catalog()->name(BackupKind::Semanal, $at));

        config(['fluxie.version' => '0.0.0-teste.1']);
        $this->assertSame('fluxie-2026-11-13-0215-antes-v0.0.0-teste.1.dump', $this->catalog()->name(BackupKind::Antes, $at));
    }

    public function test_lista_le_a_versao_do_nome_e_nome_antigo_fica_sem_versao(): void
    {
        Storage::disk('backups')->put('fluxie-2026-11-16-0300-diario-v0.3.0.dump', 'x');
        Storage::disk('backups')->put('fluxie-2026-11-15-0300-antes-v0.0.0-teste.1.dump', 'x');
        Storage::disk('backups')->put('dimetal-2026-11-14-0300-diario.dump', 'x');

        $all = $this->catalog()->all();

        $this->assertSame(['0.3.0', '0.0.0-teste.1', null], array_map(fn ($file) => $file->version, $all));
        $this->assertSame(BackupKind::Antes, $all[1]->kind);
        $this->assertSame('fluxie-2026-11-16-0300-diario-v0.3.0.dump', $this->catalog()->find('fluxie-2026-11-16-0300-diario-v0.3.0.dump')?->name);
    }

    public function test_versao_fora_do_semver_fica_fora_da_lista(): void
    {
        foreach (['fluxiex-2026-11-16-0300-diario.dump', 'dimetal-2026-11-10-0300-outro.dump', 'fluxie-2026-11-16-0300-diario.dump.tmp', 'fluxie-2026-11-16-0300-diario-v.dump', 'fluxie-2026-11-16-0300-diario-vabc.dump', 'fluxie-2026-11-16-0300-diario-v1.2.dump', 'fluxie-2026-11-16-0300-diario-v1.2.3-.dump', 'fluxie-2026-11-16-0300-diario-v1.2.3_x.dump'] as $name) {
            Storage::disk('backups')->put($name, 'x');
        }

        $this->assertSame([], $this->catalog()->all());
    }

    public function test_prune_conta_nomes_com_e_sem_versao_no_mesmo_tipo(): void
    {
        config(['backup.keep.diario' => 2]);
        Storage::disk('backups')->put('dimetal-2026-11-10-0300-diario.dump', 'x');
        Storage::disk('backups')->put('fluxie-2026-11-14-0300-diario.dump', 'x');
        Storage::disk('backups')->put('fluxie-2026-11-16-0300-diario-v0.3.0.dump', 'x');

        $this->assertSame(1, $this->catalog()->prune());
        Storage::disk('backups')->assertMissing('dimetal-2026-11-10-0300-diario.dump');
        Storage::disk('backups')->assertExists('fluxie-2026-11-14-0300-diario.dump');
        Storage::disk('backups')->assertExists('fluxie-2026-11-16-0300-diario-v0.3.0.dump');
    }

    public function test_nome_de_qualquer_versao_de_release_volta_pela_lista(): void
    {
        $at = CarbonImmutable::parse('2026-11-13 05:15:00', 'UTC');

        foreach (['1.0.0-rc-1', '0.0.0-teste.1', '2.10.3', '1.0.0--x.y-z'] as $i => $version) {
            config(['fluxie.version' => 'v'.$version]);
            $kind = [BackupKind::Diario, BackupKind::Antes, BackupKind::Semanal, BackupKind::Manual][$i];
            $name = $this->catalog()->name($kind, $at->addMinutes($i));
            Storage::disk('backups')->put($name, 'x');

            $file = $this->catalog()->find($name);
            $this->assertNotNull($file, $name);
            $this->assertSame([$kind, $version, $at->addMinutes($i)->format('Y-m-d H:i')], [$file->kind, $file->version, $file->createdAt->utc()->format('Y-m-d H:i')]);
            $this->assertSame($version, BackupCatalog::versionIn($name));
        }
    }
}
