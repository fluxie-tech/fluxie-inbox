<?php

namespace Tests\Feature\Restore;

use App\Services\Backup\Restore\RestoreProgress;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RestoreStatusTest extends TestCase
{
    private function running(): RestoreProgress
    {
        $progress = new RestoreProgress;
        $progress->begin('Restaurando o banco', ['inspect', 'safety', 'swap']);
        $progress->running('inspect');
        $progress->done('inspect');
        $progress->running('safety');

        return $progress;
    }

    public function test_estado_devolve_os_passos_e_nenhum_dado_sensivel(): void
    {
        $this->running();

        $response = $this->getJson('/restauracao/estado')->assertOk();

        $response->assertJson([
            'status' => 'running',
            'title' => 'Restaurando o banco',
            'steps' => [
                ['key' => 'inspect', 'label' => 'Conferindo o arquivo', 'state' => 'done'],
                ['key' => 'safety', 'label' => 'Backup de segurança', 'state' => 'running'],
                ['key' => 'swap', 'label' => 'Trocando o banco', 'state' => 'pending'],
            ],
        ]);
        $this->assertSame(['kind', 'message', 'status', 'steps', 'title'], collect($response->json())->keys()->sort()->values()->all());
    }

    public function test_estado_idle_sem_restauracao(): void
    {
        $this->getJson('/restauracao/estado')->assertOk()->assertJson(['status' => 'idle', 'steps' => []]);
    }

    public function test_json_nao_e_cacheado(): void
    {
        $this->getJson('/restauracao/estado')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_pagina_de_andamento_abre_sem_login_e_mostra_os_passos(): void
    {
        $this->running();

        $this->get('/restauracao')
            ->assertOk()
            ->assertSee('Restaurando o banco')
            ->assertSee('Etapa · 2 de 3')
            ->assertSee('Backup de segurança')
            // Contrato com o JS: sem a URL do estado, a página para de atualizar.
            ->assertSee('<meta name="restore-state-url" content="'.route('restauracao.estado').'">', false);
    }

    public function test_pagina_de_andamento_com_falha_mostra_a_mensagem_e_o_caminho_de_volta(): void
    {
        $this->running()->fail('O arquivo está vazio.');

        $this->get('/restauracao')
            ->assertOk()
            ->assertSee('O arquivo está vazio.')
            ->assertSee(route('configuracoes.backups'), false);
    }

    /**
     * @param  'restore'|'reset'  $kind
     * @param  list<string>  $keys
     * @param  'running'|'failed'|'done'  $status
     */
    #[DataProvider('etapas')]
    public function test_pagina_mostra_a_etapa_n_de_m_do_andamento(string $kind, array $keys, array $done, ?string $running, string $status, string $esperado, string $porExtenso): void
    {
        $progress = new RestoreProgress;
        $progress->begin('Andamento', $keys, $kind);

        foreach ($done as $key) {
            $progress->done($key);
        }

        if ($running !== null) {
            $progress->running($running);
        }

        match ($status) {
            'failed' => $progress->fail('Parou.'),
            'done' => $progress->finish('Pronto.'),
            default => null,
        };

        $this->get('/restauracao')->assertOk()->assertSee($esperado)->assertSee($porExtenso);
    }

    /** @return array<string, array{string, list<string>, list<string>, ?string, string, string, string}> */
    public static function etapas(): array
    {
        $restaurar = ['inspect', 'safety', 'swap'];
        $zerar = ['reset-down', 'reset-waha', 'reset-queues', 'reset-media'];

        return [
            'restaurar, na primeira' => ['restore', $restaurar, [], 'inspect', 'running', 'Etapa · 1 de 3', 'Conferindo o arquivo'],
            'restaurar, na segunda' => ['restore', $restaurar, ['inspect'], 'safety', 'running', 'Etapa · 2 de 3', 'Backup de segurança'],
            'restaurar, entre duas etapas' => ['restore', $restaurar, ['inspect', 'safety'], null, 'running', 'Etapa · 3 de 3', 'Trocando o banco'],
            'restaurar, falha na segunda' => ['restore', $restaurar, ['inspect'], 'safety', 'failed', 'Etapa · 2 de 3', 'Backup de segurança'],
            'zerar, na terceira' => ['reset', $zerar, ['reset-down', 'reset-waha'], 'reset-queues', 'running', 'Etapa · 3 de 4', 'Esvaziando as filas'],
        ];
    }

    /**
     * @param  'running'|'failed'|'done'  $status
     * @param  list<string>  $done
     */
    #[DataProvider('semEtapa')]
    public function test_pagina_nao_fala_de_etapa_quando_concluiu_ou_falhou_antes_de_comecar(string $status, array $done, string $naoDeve): void
    {
        $progress = new RestoreProgress;
        $progress->begin('Restaurando backup', ['inspect', 'safety'], 'restore');

        foreach ($done as $key) {
            $progress->done($key);
        }

        $status === 'done' ? $progress->finish('Pronto.') : $progress->fail('Parou.');

        $response = $this->get('/restauracao')->assertOk()->assertDontSee('Etapa ·')->assertDontSee($naoDeve);

        if ($status === 'done') {
            $response->assertDontSee('Restaurando backup');
        }
    }

    /** @return array<string, array{string, list<string>, string}> */
    public static function semEtapa(): array
    {
        return [
            'concluída' => ['done', ['inspect', 'safety'], 'Backup de segurança'],
            'falha antes da primeira etapa' => ['failed', [], 'Conferindo o arquivo'],
        ];
    }

    public function test_pagina_em_andamento_pede_para_nao_fechar_e_a_concluida_nao(): void
    {
        $this->running();
        $this->get('/restauracao')->assertSee('Não feche esta página');

        (new RestoreProgress)->finish('Pronto.');
        $this->get('/restauracao')->assertDontSee('Não feche esta página');
    }

    public function test_pagina_do_zerar_com_falha_mostra_a_mensagem_do_andamento_e_volta_para_o_instalar(): void
    {
        $progress = new RestoreProgress;
        $progress->begin('Zerando o sistema', ['reset-down', 'reset-waha'], 'reset');
        $progress->fail('Falhou ao apagar as mídias. Para continuar: php artisan app:reset-system --continue');

        $this->get('/restauracao')
            ->assertOk()
            ->assertSee('Zerando o sistema')
            ->assertSee('Falhou ao apagar as mídias. Para continuar: php artisan app:reset-system --continue')
            ->assertSee('content="'.route('instalar').'"', false)
            ->assertDontSee(route('configuracoes.backups'), false);
    }

    public function test_pagina_do_zerar_concluido_redireciona_para_o_instalar(): void
    {
        $progress = new RestoreProgress;
        $progress->begin('Zerando o sistema', ['reset-down'], 'reset');
        $progress->finish('Sistema zerado.');

        $this->get('/restauracao')
            ->assertOk()
            ->assertSee('<meta name="restore-done-url" content="'.route('instalar').'">', false)
            ->assertSee('Sistema zerado.');
    }

    public function test_pagina_da_restauracao_segue_para_o_backup(): void
    {
        $this->running()->fail('O arquivo está vazio.');

        $this->get('/restauracao')
            ->assertSee('<meta name="restore-done-url" content="'.route('configuracoes.backups').'">', false)
            ->assertSee('Voltar para o Backup do banco');
    }

    public function test_pagina_sem_restauracao_manda_de_volta_para_o_backup(): void
    {
        $this->get('/restauracao')->assertOk()->assertSee('Nenhuma restauração em andamento')->assertSee(route('configuracoes.backups'), false);
    }

    public function test_503_de_manutencao_fala_da_restauracao_e_recarrega(): void
    {
        config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
        $this->running();
        $this->artisan('down')->assertSuccessful();

        $this->get('/login')
            ->assertStatus(503)
            ->assertSee('Restauração do banco em andamento')
            ->assertSee('<meta http-equiv="refresh" content="10">', false);
    }

    public function test_503_de_manutencao_comum_nao_fala_de_restauracao(): void
    {
        config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
        $this->artisan('down')->assertSuccessful();

        $this->get('/login')->assertStatus(503)->assertSee('em manutenção')->assertDontSee('Restauração do banco');
    }

    public function test_as_paginas_de_andamento_nao_consultam_o_banco(): void
    {
        // O banco troca durante a restauração: estas duas rotas não podem depender dele.
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $this->get('/restauracao')->assertOk();
        $this->getJson('/restauracao/estado')->assertOk();

        $this->assertSame(0, $queries);
    }
}
