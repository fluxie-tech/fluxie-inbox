<?php

namespace Tests\Feature\Livewire;

use App\Actions\Backup\DispatchRestore;
use App\Jobs\RestoreDatabaseJob;
use App\Livewire\Settings\Backups;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Backup\BackupCatalog;
use App\Services\Backup\Restore\AdminDatabase;
use App\Services\Backup\Restore\BackupReview;
use App\Services\Backup\Restore\DumpInfo;
use App\Services\Backup\Restore\DumpInspector;
use App\Services\Backup\Restore\InvalidDump;
use App\Services\Backup\Restore\RestoreProgress;
use App\Services\Backup\Restore\StoredDatabase;
use App\Settings\BackupStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_keys;
use function array_map;

class BackupsRestoreTest extends TestCase
{
    use RefreshDatabase;

    private const NAME = 'dimetal-2026-11-12-0215-diario.dump';

    private MockInterface $admin;

    private MockInterface $inspector;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('backups');
        Storage::fake('local');
        Queue::fake();
        config([
            'app.display_timezone' => 'America/Sao_Paulo',
            'app.maintenance.driver' => 'cache',
            'app.maintenance.store' => 'array',
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        Storage::disk('backups')->put(self::NAME, 'conteudo');

        $this->admin = $this->mock(AdminDatabase::class);
        $this->admin->shouldReceive('canCreate')->andReturn(true)->byDefault();
        $this->admin->shouldReceive('stored')->andReturn([])->byDefault();

        $this->inspector = $this->mock(DumpInspector::class);
        $this->inspector->shouldReceive('inspect')->andReturnUsing(
            fn (string $path, string $name) => new DumpInfo($name, CarbonImmutable::parse('2026-11-12 05:15:00', 'UTC'), 'fluxie', '18.6', '18.5', 'zstd', 269, 1_500_000),
        )->byDefault();

        $this->user = User::factory()->admin()->create(['name' => 'Jessé', 'email' => 'jotasx@example.com']);
    }

    private function page(): Testable
    {
        return Livewire::actingAs($this->user)->test(Backups::class);
    }

    private function stored(string $name = 'fluxie_antes_202611131000'): StoredDatabase
    {
        return new StoredDatabase($name, CarbonImmutable::parse('2026-11-13 10:00:00', 'America/Sao_Paulo'), 2_500_000);
    }

    public function test_restaurar_abre_a_conferencia_com_os_dados_do_arquivo(): void
    {
        $this->page()->call('chooseBackup', self::NAME)
            ->assertSet('source', 'bucket:'.self::NAME)
            ->assertSee(self::NAME)
            ->assertSee('12/11/2026 02:15')
            ->assertSee('fluxie')
            ->assertSee('18.6')
            ->assertSee('zstd')
            ->assertSee('1,5 MB')
            ->assertSee('Digite RESTAURAR');
    }

    /** @return array<string, array{string, string}> */
    public static function backupsComDatasDiferentes(): array
    {
        return [
            'o mais antigo' => ['fluxie-2026-11-10-0300-diario.dump', 'Tudo o que foi feito depois de 10/11/2026 00:00 se perde. Isso não pode ser desfeito.'],
            'o mais novo' => ['fluxie-2026-11-14-0300-diario.dump', 'Tudo o que foi feito depois de 14/11/2026 00:00 se perde. Isso não pode ser desfeito.'],
        ];
    }

    #[DataProvider('backupsComDatasDiferentes')]
    public function test_a_confirmacao_diz_o_que_se_perde_com_a_data_do_backup_escolhido(string $name, string $frase): void
    {
        $dates = ['fluxie-2026-11-10-0300-diario.dump' => '2026-11-10 03:00:00', 'fluxie-2026-11-14-0300-diario.dump' => '2026-11-14 03:00:00'];
        foreach (array_keys($dates) as $file) {
            Storage::disk('backups')->put($file, 'conteudo');
        }
        $this->inspector->shouldReceive('inspect')->andReturnUsing(
            fn (string $path, string $n) => new DumpInfo($n, CarbonImmutable::parse($dates[$n], 'UTC'), 'fluxie', '18.6', '18.5', 'zstd', 269, 1_500_000),
        );

        $this->page()->call('chooseBackup', $name)->assertSee($frase);
    }

    public function test_voltar_ao_banco_guardado_tambem_diz_o_que_se_perde(): void
    {
        $this->admin->shouldReceive('stored')->andReturn([$this->stored()]);

        $this->page()->call('chooseStored', 'fluxie_antes_202611131000')
            ->assertSee('Tudo o que foi feito depois de 13/11/2026 10:00 se perde. Isso não pode ser desfeito.');
    }

    /** A conferência abre acima da lista: sem rolar até ela, quem clicou embaixo não vê que algo aconteceu. */
    public function test_a_conferencia_rola_ate_a_vista_a_cada_escolha(): void
    {
        $this->admin->shouldReceive('stored')->andReturn([$this->stored()]);
        $page = $this->page()->assertDontSeeHtml('x-data="revealOnRender"');

        // A chave muda a cada clique, mesmo na mesma linha: o painel é recriado e rola de novo. Digitar a palavra não o recria.
        $page->call('chooseBackup', self::NAME)
            ->assertSeeHtmlInOrder(['wire:key="backups-restore-1"', 'x-data="revealOnRender"', 'tabindex="-1"'])
            ->call('chooseBackup', self::NAME)
            ->assertSeeHtml('wire:key="backups-restore-2"')
            ->set('confirm', 'RESTAURAR')
            ->assertSeeHtml('wire:key="backups-restore-2"')
            ->call('chooseStored', 'fluxie_antes_202611131000')
            ->assertSeeHtml('wire:key="backups-restore-3"');
    }

    public function test_o_aviso_de_que_nao_deu_para_seguir_tambem_rola_ate_a_vista(): void
    {
        $this->page()->call('chooseStored', 'inexistente')
            ->assertSeeHtmlInOrder(['wire:key="backups-problem-1"', 'x-data="revealOnRender"'])
            ->call('chooseStored', 'inexistente')
            ->assertSeeHtml('wire:key="backups-problem-2"');
    }

    public function test_arquivo_com_prefixo_fluxie_aparece_na_lista_e_abre_a_conferencia(): void
    {
        $name = 'fluxie-2026-11-16-0300-diario.dump';
        Storage::disk('backups')->put($name, 'conteudo');

        $this->page()->assertSee($name)
            ->call('chooseBackup', $name)
            ->assertSet('source', 'bucket:'.$name)
            ->assertSee('Digite RESTAURAR');
    }

    public function test_arquivo_estranho_mostra_o_erro_e_nao_abre_a_conferencia(): void
    {
        $this->inspector->shouldReceive('inspect')->andThrow(new InvalidDump('Este arquivo não é um backup deste sistema.'));

        $this->page()->call('chooseBackup', self::NAME)
            ->assertSet('source', null)
            ->assertSee('Este arquivo não é um backup deste sistema.')
            ->assertDontSee('Digite RESTAURAR');
    }

    public function test_restauracao_recusada_durante_o_zerar(): void
    {
        app(RestoreProgress::class)->begin('Zerando o sistema', ['reset-down'], 'reset');

        $this->page()->call('chooseBackup', self::NAME)->set('confirm', 'RESTAURAR')->call('restore')
            ->assertSet('problem', 'Há um zerar do sistema em andamento.');
        Queue::assertNothingPushed();
    }

    public function test_pedido_com_a_trava_tomada_nao_despacha_e_o_pedido_solta_a_trava(): void
    {
        $page = $this->page()->call('chooseBackup', self::NAME)->set('confirm', 'RESTAURAR');
        $outroDono = Cache::lock('restore-dispatch', DispatchRestore::LOCK_SECONDS);
        $this->assertTrue($outroDono->get());

        $page->call('restore')->assertSet('problem', 'Já há uma restauração em andamento.');
        Queue::assertNothingPushed();

        $outroDono->release();
        $page->call('restore');
        Queue::assertPushed(RestoreDatabaseJob::class, 1);

        $trava = Cache::lock('restore-dispatch', 1);
        $this->assertTrue($trava->get());
        $trava->release();
    }

    public function test_segundo_pedido_seguido_nao_despacha_outro_job(): void
    {
        $page = $this->page()->call('chooseBackup', self::NAME)->set('confirm', 'RESTAURAR')->call('restore');
        $page->call('restore')->assertSet('problem', 'Já há uma restauração em andamento.');

        Queue::assertPushed(RestoreDatabaseJob::class, 1);
    }

    public function test_pedido_com_restauracao_em_andamento_nao_mexe_no_progresso(): void
    {
        $page = $this->page()->call('chooseBackup', self::NAME)->set('confirm', 'RESTAURAR');
        app(RestoreProgress::class)->begin('Outra restauração', ['swap']);
        $antes = app(RestoreProgress::class)->get();

        $page->call('restore');

        Queue::assertNothingPushed();
        $this->assertSame($antes, app(RestoreProgress::class)->get());
    }

    public function test_pedido_simultaneo_com_o_trinco_de_despacho_tomado_nao_despacha(): void
    {
        $page = $this->page()->call('chooseBackup', self::NAME)->set('confirm', 'RESTAURAR');
        $trinco = Cache::lock('restore-dispatch', 30);
        $this->assertTrue($trinco->get());

        $page->call('restore')->assertSet('problem', 'Já há uma restauração em andamento.');

        Queue::assertNothingPushed();
        $this->assertFalse(app(RestoreProgress::class)->isRunning());
    }

    public function test_backup_que_nao_esta_na_lista_e_recusado(): void
    {
        $this->page()->call('chooseBackup', '../.env')->assertSet('source', null)->assertSee('não existe mais');
    }

    public function test_sem_a_palavra_certa_nao_despacha(): void
    {
        $this->page()->call('chooseBackup', self::NAME)->set('confirm', 'restaurar')->call('restore')->assertSee('Digite RESTAURAR para confirmar');

        Queue::assertNothingPushed();
    }

    public function test_com_a_palavra_despacha_o_job_na_fila_history_e_vai_para_a_pagina_de_andamento(): void
    {
        $this->page()->call('chooseBackup', self::NAME)->set('confirm', 'RESTAURAR')->call('restore')
            ->assertRedirect(route('restauracao'));

        Queue::assertPushed(RestoreDatabaseJob::class, fn (RestoreDatabaseJob $job): bool => $job->queue === 'history'
            && $job->request->mode === 'restore'
            && $job->request->source === 'bucket:'.self::NAME
            && $job->request->actor === 'Jessé <jotasx@example.com>');
        $progress = app(RestoreProgress::class)->get();
        $this->assertSame('running', $progress['status']);
        $this->assertSame('Restaurando o banco', $progress['title']);
        $this->assertSame(['inspect', 'safety', 'restore', 'verify', 'swap', 'migrate', 'resume', 'recover'], array_map(fn (array $step): string => $step['key'], $progress['steps']));
    }

    public function test_pedido_sem_usuario_despacha_com_ator_desconhecido(): void
    {
        $recusa = app(DispatchRestore::class)('restore', 'bucket:'.self::NAME, self::NAME, 'RESTAURAR', null);

        $this->assertNull($recusa);
        Queue::assertPushed(RestoreDatabaseJob::class, fn (RestoreDatabaseJob $job): bool => $job->request->actor === 'desconhecido');
    }

    public function test_pedir_a_restauracao_grava_a_auditoria_so_quando_despacha(): void
    {
        $this->page()->call('chooseBackup', self::NAME)->set('confirm', 'errada')->call('restore');
        $this->assertSame(0, AuditLog::query()->count());

        $this->page()->call('chooseBackup', self::NAME)->set('confirm', 'RESTAURAR')->call('restore');

        $log = AuditLog::query()->sole();
        $this->assertSame('restore.requested', $log->action);
        $this->assertSame(self::NAME, $log->subject);
        $this->assertSame($this->user->id, $log->actor_user_id);
    }

    public function test_voltar_ao_banco_guardado_grava_restore_switched(): void
    {
        $this->admin->shouldReceive('stored')->andReturn([$this->stored()]);

        $this->page()->call('chooseStored', 'fluxie_antes_202611131000')->set('confirm', 'RESTAURAR')->call('switchBack');

        $log = AuditLog::query()->sole();
        $this->assertSame('restore.switched', $log->action);
        $this->assertSame('fluxie_antes_202611131000', $log->subject);
    }

    public function test_recusa_com_restauracao_em_andamento(): void
    {
        $this->page()->call('chooseBackup', self::NAME)->set('confirm', 'RESTAURAR');
        app(RestoreProgress::class)->begin('Restaurando o banco', ['inspect']);

        $this->page()->call('chooseBackup', self::NAME)->set('confirm', 'RESTAURAR')->call('restore')->assertSee('Já há uma restauração em andamento');

        Queue::assertNothingPushed();
    }

    public function test_recusa_sem_manutencao_compartilhada_e_diz_o_que_falta(): void
    {
        config(['app.maintenance.driver' => 'file']);

        $this->page()->call('chooseBackup', self::NAME)->set('confirm', 'RESTAURAR')->call('restore')->assertSee('APP_MAINTENANCE_DRIVER=cache');

        Queue::assertNothingPushed();
    }

    public function test_recusa_com_sessao_no_banco(): void
    {
        config(['session.driver' => 'database']);

        $this->page()->call('chooseBackup', self::NAME)->set('confirm', 'RESTAURAR')->call('restore')->assertSee('SESSION_DRIVER=redis');

        Queue::assertNothingPushed();
    }

    public function test_aviso_de_origem_confiavel_no_envio_de_arquivo(): void
    {
        $this->page()->assertSee('origem confiável');
    }

    public function test_envio_que_o_php_nao_consegue_ler_avisa_o_admin(): void
    {
        $this->partialMock(BackupReview::class, fn (MockInterface $mock) => $mock->shouldReceive('fromUpload')->andReturn(null));

        $this->page()->set('upload', UploadedFile::fake()->create('meu-backup.dump', 10))
            ->assertSet('problem', 'Não foi possível ler o arquivo enviado.')
            ->assertSet('source', null);
    }

    public function test_bucket_que_recusa_o_envio_mostra_o_erro_e_nao_abre_a_conferencia(): void
    {
        $partial = Mockery::mock(Storage::disk('backups'))->makePartial();
        $partial->shouldReceive('writeStream')->andReturn(false);
        Storage::set('backups', $partial);

        $this->page()->set('upload', UploadedFile::fake()->create('meu-backup.dump', 10))
            ->assertSet('problem', 'Não foi possível guardar o arquivo enviado.')
            ->assertSet('source', null);
    }

    public function test_restaurar_sem_escolher_backup_pede_para_escolher(): void
    {
        $this->page()->call('restore')
            ->assertSet('problem', 'Escolha um backup para restaurar.');

        Queue::assertNothingPushed();
    }

    public function test_envio_pode_ser_desligado_por_configuracao(): void
    {
        config(['backup.restore.allow_upload' => false]);

        $this->page()->assertDontSee('Restaurar de um arquivo do seu computador')
            ->set('upload', UploadedFile::fake()->create('meu-backup.dump', 10))
            ->assertHasNoErrors()
            ->assertSee('envio de arquivo está desligado');

        $this->assertSame([], Storage::disk('backups')->allFiles('restauracao'));
    }

    public function test_recusa_sem_permissao_de_criar_banco(): void
    {
        $this->admin->shouldReceive('canCreate')->andReturn(false);

        $this->page()->call('chooseBackup', self::NAME)->set('confirm', 'RESTAURAR')->call('restore')->assertSee('não pode criar bancos');

        Queue::assertNothingPushed();
    }

    public function test_envio_de_arquivo_vai_para_o_bucket_em_restauracao_e_nao_aparece_na_lista(): void
    {
        $page = $this->page()->set('upload', UploadedFile::fake()->create('meu-backup.dump', 10))
            ->assertSee('Digite RESTAURAR');

        $files = Storage::disk('backups')->allFiles('restauracao');
        $this->assertCount(1, $files);
        $this->assertStringStartsWith('upload:', $page->get('source'));
        $this->assertSame([self::NAME], array_map(fn ($file) => $file->name, (new BackupCatalog)->all()));
    }

    public function test_envio_recusa_arquivo_sem_extensao_dump_e_acima_de_100mb(): void
    {
        $this->page()->set('upload', UploadedFile::fake()->create('notas.txt', 10))->assertHasErrors('upload')->assertSet('source', null);
        $this->page()->set('upload', UploadedFile::fake()->create('grande.dump', 102_401))->assertHasErrors('upload')->assertSet('source', null);

        $this->assertSame([], Storage::disk('backups')->allFiles('restauracao'));
    }

    public function test_cancelar_apaga_o_arquivo_enviado(): void
    {
        $page = $this->page()->set('upload', UploadedFile::fake()->create('meu-backup.dump', 10));
        $this->assertCount(1, Storage::disk('backups')->allFiles('restauracao'));

        $page->call('cancelRestore')->assertSet('source', null)->assertDontSee('Digite RESTAURAR');

        $this->assertSame([], Storage::disk('backups')->allFiles('restauracao'));
    }

    public function test_lista_de_bancos_guardados_com_data_e_tamanho(): void
    {
        $this->admin->shouldReceive('stored')->andReturn([$this->stored()]);

        $this->page()->assertSee('fluxie_antes_202611131000')->assertSee('13/11/2026 10:00')->assertSee('2,5 MB')->assertSee('Voltar para este');
    }

    public function test_nome_de_banco_guardado_forjado_e_recusado(): void
    {
        $this->admin->shouldReceive('stored')->andReturn([$this->stored()]);

        $this->page()->call('chooseStored', 'postgres')->assertSet('target', null)->assertSee('não existe mais')
            ->set('confirm', 'RESTAURAR')->call('switchBack');

        Queue::assertNothingPushed();
    }

    public function test_voltar_para_este_despacha_o_job_switch(): void
    {
        $this->admin->shouldReceive('stored')->andReturn([$this->stored()]);

        $this->page()->call('chooseStored', 'fluxie_antes_202611131000')->assertSee('Digite RESTAURAR')
            ->set('confirm', 'RESTAURAR')->call('switchBack')->assertRedirect(route('restauracao'));

        Queue::assertPushed(RestoreDatabaseJob::class, fn (RestoreDatabaseJob $job): bool => $job->request->mode === 'switch'
            && $job->request->source === 'fluxie_antes_202611131000');
        $progress = app(RestoreProgress::class)->get();
        $this->assertSame('Voltando para o banco guardado', $progress['title']);
        $this->assertSame(['swap', 'migrate', 'resume', 'recover'], array_map(fn (array $step): string => $step['key'], $progress['steps']));
    }

    public function test_ultima_restauracao_aparece(): void
    {
        BackupStatus::recordRestore('dimetal-2026-11-12-0215-diario.dump', 'Jessé <jotasx@example.com>');

        $this->page()->assertSee('Última restauração')->assertSee('Jessé');
    }

    public function test_envio_vazio_ou_sem_extensao_dump_mostra_o_motivo(): void
    {
        $this->page()->set('upload', null)->assertHasErrors(['upload' => 'required']);

        $page = $this->page()->set('upload', UploadedFile::fake()->create('notas.txt', 10));
        $this->assertSame('O arquivo precisa ter a extensão .dump (backup do PostgreSQL).', $page->errors()->first('upload'));
    }

    public function test_envio_respeita_o_limite_configurado_no_valor_exato_e_um_a_mais(): void
    {
        config(['backup.restore.upload_max_mb' => 2]);

        $this->page()->set('upload', UploadedFile::fake()->create('no-limite.dump', 2048))
            ->assertHasNoErrors()
            ->assertSee('Digite RESTAURAR');

        $page = $this->page()->set('upload', UploadedFile::fake()->create('passou.dump', 2049))
            ->assertHasErrors(['upload' => 'max'])
            ->assertSet('source', null);
        $this->assertSame('O arquivo passa do limite de 2 MB.', $page->errors()->first('upload'));
    }

    public function test_escolher_um_banco_guardado_descarta_a_conferencia_anterior(): void
    {
        $this->admin->shouldReceive('stored')->andReturn([$this->stored()]);

        $this->page()->set('upload', UploadedFile::fake()->create('meu-backup.dump', 10))
            ->set('confirm', 'RESTAURAR')
            ->call('chooseStored', 'fluxie_antes_202611131000')
            ->assertSet('source', null)
            ->assertSet('confirm', '')
            ->assertSet('target', 'fluxie_antes_202611131000');

        $this->assertSame([], Storage::disk('backups')->allFiles('restauracao'));
    }

    public function test_escolher_um_backup_descarta_o_banco_guardado_o_envio_e_o_aviso_anteriores(): void
    {
        $this->admin->shouldReceive('stored')->andReturn([$this->stored()]);

        $this->page()->call('chooseStored', 'fluxie_antes_202611131000')
            ->set('confirm', 'RESTAURAR')
            ->call('chooseStored', 'inexistente')
            ->assertSee('não existe mais')
            ->call('chooseBackup', self::NAME)
            ->assertSet('target', null)
            ->assertSet('confirm', '')
            ->assertSet('problem', null)
            ->assertSet('source', 'bucket:'.self::NAME);

        $this->page()->set('upload', UploadedFile::fake()->create('meu-backup.dump', 10))
            ->call('chooseBackup', self::NAME);
        $this->assertSame([], Storage::disk('backups')->allFiles('restauracao'));
    }
}
