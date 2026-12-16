<?php

namespace Tests\Feature\Backup\Restore;

use App\Services\Backup\Restore\AdminDatabase;
use App\Services\Backup\Restore\Cutover;
use App\Services\Backup\Restore\Maintenance;
use App\Services\Backup\Restore\RestoreDatabase;
use App\Services\Backup\Restore\RestoreProgress;
use App\Services\Backup\Restore\RestoreRejected;
use App\Services\Backup\Restore\RestoreRequest;
use App\Services\Backup\Restore\RestoreRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

/** A troca em si, com o banco e a manutenção trocados por mocks: o que o {@see RestoreRun} guarda para o desfazer. */
class CutoverTest extends TestCase
{
    use RefreshDatabase;

    private MockInterface $admin;

    private MockInterface $maintenance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-12 18:00:00');
        config(['backup.restore.cutover_deadline' => 660]);
        $this->admin = $this->mock(AdminDatabase::class);
        $this->maintenance = $this->mock(Maintenance::class)->shouldIgnoreMissing();
        app(RestoreProgress::class)->begin('Voltando', RestoreDatabase::SWITCH_STEPS);
    }

    private function run_(): RestoreRun
    {
        $run = new RestoreRun(new RestoreRequest('switch', 'fluxie_antes_202611110900', 'Jessé'));
        $run->active = 'fluxie';
        $run->incoming = 'fluxie_antes_202611110900';
        $run->archive = 'fluxie_antes_202611121500';
        $run->staging = 'fluxie_restaurando_202611121500';

        return $run;
    }

    public function test_a_troca_termina_com_o_sistema_no_ar_e_sem_nada_a_desfazer(): void
    {
        $run = $this->run_();
        $this->admin->shouldReceive('swap')->once()->with('fluxie', 'fluxie_antes_202611110900', 'fluxie_antes_202611121500');

        app(Cutover::class)($run);

        $this->assertFalse($run->swapped, 'o sistema já grava no banco novo: uma falha depois não desfaz a troca');
        $this->assertFalse($run->inMaintenance);
    }

    public function test_a_troca_ainda_vale_no_ultimo_segundo_do_prazo_e_nao_vale_depois(): void
    {
        $run = $this->run_();
        $this->admin->shouldReceive('swap')->once();
        $this->travel(660)->seconds();

        app(Cutover::class)($run);

        $this->assertFalse($run->swapped);

        $late = $this->run_();
        $this->travel(661)->seconds();

        try {
            app(Cutover::class)($late);
            $this->fail('devia recusar a troca fora do prazo');
        } catch (RestoreRejected $e) {
            $this->assertSame('A restauração passou do tempo seguro antes da troca e foi cancelada; o banco atual continua ativo. Tente de novo ou use o roteiro manual para bancos muito grandes.', $e->getMessage());
        }
    }

    public function test_desfazer_depois_da_troca_volta_ao_banco_anterior_e_apaga_o_novo(): void
    {
        $run = $this->run_();
        $run->swapped = true;
        $this->admin->shouldReceive('swap')->once()->with('fluxie', 'fluxie_antes_202611121500', 'fluxie_antes_202611110900');
        $this->admin->shouldReceive('exists')->once()->with('fluxie_restaurando_202611121500')->andReturn(true);
        $this->admin->shouldReceive('drop')->once()->with('fluxie_restaurando_202611121500');

        $message = app(Cutover::class)->undo($run, 'As migrações falharam.');

        $this->assertSame('As migrações falharam. A troca foi desfeita e o banco anterior continua ativo.', $message);
        $this->assertFalse($run->swapped);
    }

    public function test_desfazer_antes_da_troca_so_apaga_o_banco_novo_se_ele_existe(): void
    {
        $run = $this->run_();
        $this->admin->shouldReceive('swap')->never();
        $this->admin->shouldReceive('exists')->once()->with('fluxie_restaurando_202611121500')->andReturn(false);
        $this->admin->shouldReceive('drop')->never();

        $this->assertSame('Falhou.', app(Cutover::class)->undo($run, 'Falhou.'));
    }
}
