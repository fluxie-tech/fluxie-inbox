<?php

namespace Tests\Feature\Backup\Restore;

use App\Services\Backup\Restore\RestoreProgress;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_column;
use function array_diff_key;
use function round;

class RestoreProgressTest extends TestCase
{
    public function test_get_sem_estado_devolve_idle(): void
    {
        $state = (new RestoreProgress)->get();

        $this->assertSame('idle', $state['status']);
        $this->assertSame([], $state['steps']);
        $this->assertFalse((new RestoreProgress)->isRunning());
    }

    public function test_begin_guarda_o_kind_e_get_devolve(): void
    {
        $progress = new RestoreProgress;
        $progress->begin('Zerando o sistema', ['reset-down'], 'reset');

        $this->assertSame('reset', $progress->get()['kind']);
        $this->assertSame('Entrando em manutenção', $progress->get()['steps'][0]['label']);

        $progress->begin('Restaurando o banco', ['inspect']);
        $this->assertSame('restore', $progress->get()['kind']);
    }

    public function test_o_passo_do_cache_do_zerar_diz_que_limpa_as_sessoes(): void
    {
        $progress = new RestoreProgress;
        $progress->begin('Zerando o sistema', ['reset-cache'], 'reset');

        $this->assertSame('Limpando o cache e as sessões', $progress->get()['steps'][0]['label']);
    }

    public function test_estado_sem_kind_ou_idle_vale_restore(): void
    {
        $this->assertSame('restore', (new RestoreProgress)->get()['kind']);

        $legacy = ['status' => 'running', 'title' => 'T', 'steps' => [], 'message' => ''];
        Cache::put('restore:state', $legacy);
        $this->assertSame('restore', (new RestoreProgress)->get()['kind']);

        Cache::put('restore:state', [...$legacy, 'kind' => 'bobagem']);
        $this->assertSame('restore', (new RestoreProgress)->get()['kind']);
    }

    public function test_replace_regrava_o_estado(): void
    {
        $progress = new RestoreProgress;
        $progress->begin('Zerando o sistema', ['reset-down', 'reset-up'], 'reset');
        $progress->running('reset-down');
        $state = $progress->get();

        Cache::flush();
        $this->assertSame('idle', $progress->get()['status']);

        $progress->replace($state);
        $this->assertSame($state, $progress->get());
        $this->assertTrue($progress->isRunning());
    }

    public function test_replace_grava_com_ttl_de_terminado_ou_de_andamento_conforme_o_status(): void
    {
        $progress = new RestoreProgress;
        $progress->begin('Zerando o sistema', ['reset-down'], 'reset');
        $running = $progress->get();
        $progress->finish('ok');
        $done = $progress->get();

        $ttls = [];
        Cache::shouldReceive('put')->twice()->andReturnUsing(function (string $key, mixed $value, DateTimeInterface $ttl) use (&$ttls): bool {
            $ttls[] = (int) round(now()->diffInMinutes($ttl, true));

            return true;
        });

        $progress->replace($done);
        $progress->replace($running);

        $this->assertSame([24 * 60, 60], $ttls);
    }

    public function test_comeca_ordena_e_termina_os_passos(): void
    {
        $progress = new RestoreProgress;

        $progress->begin('Restaurando o banco', ['inspect', 'safety', 'swap']);
        $this->assertTrue($progress->isRunning());
        $this->assertSame(['pending', 'pending', 'pending'], array_column($progress->get()['steps'], 'state'));
        $this->assertSame(['inspect', 'safety', 'swap'], array_column($progress->get()['steps'], 'key'));
        $this->assertSame('Conferindo o arquivo', $progress->get()['steps'][0]['label']);

        $progress->running('inspect');
        $this->assertSame(['running', 'pending', 'pending'], array_column($progress->get()['steps'], 'state'));

        $progress->done('inspect');
        $progress->running('safety');
        $progress->done('safety');
        $progress->running('swap');
        $progress->done('swap');
        $progress->finish('Restauração concluída.');

        $state = $progress->get();
        $this->assertSame('done', $state['status']);
        $this->assertSame(['done', 'done', 'done'], array_column($state['steps'], 'state'));
        $this->assertSame('Restauração concluída.', $state['message']);
        $this->assertSame('Restaurando o banco', $state['title']);
        $this->assertFalse($progress->isRunning());
    }

    public function test_falha_marca_o_passo_e_guarda_a_mensagem(): void
    {
        $progress = new RestoreProgress;
        $progress->begin('Restaurando o banco', ['inspect', 'safety']);
        $progress->running('inspect');
        $progress->done('inspect');
        $progress->running('safety');

        $progress->fail('Há um backup em andamento.');

        $state = $progress->get();
        $this->assertSame('failed', $state['status']);
        $this->assertSame(['done', 'failed'], array_column($state['steps'], 'state'));
        $this->assertSame('Há um backup em andamento.', $state['message']);
        $this->assertFalse($progress->isRunning());
    }

    public function test_o_estado_em_andamento_expira_em_1_hora_e_o_final_em_1_dia(): void
    {
        // O TTL é conferido na gravação: expirar de verdade com `travel()` só funciona no cache em memória, não no Redis do CI.
        Cache::spy();
        $progress = new RestoreProgress;

        $progress->begin('Restaurando o banco', ['inspect']);
        $progress->finish('Restauração concluída.');

        Cache::shouldHaveReceived('put')->withArgs(fn (string $key, array $state, DateTimeInterface $until): bool => $key === 'restore:state'
            && $state['status'] === 'running'
            && $until >= now()->addMinutes(59) && $until <= now()->addMinutes(61))->once();
        Cache::shouldHaveReceived('put')->withArgs(fn (string $key, array $state, DateTimeInterface $until): bool => $key === 'restore:state'
            && $state['status'] === 'done'
            && $until >= now()->addHours(23) && $until <= now()->addHours(25))->once();
    }

    public function test_a_falha_guarda_o_estado_por_1_dia(): void
    {
        Cache::spy();
        $progress = new RestoreProgress;
        $progress->begin('Restaurando o banco', ['inspect']);

        $progress->fail('Deu ruim.');

        Cache::shouldHaveReceived('put')->withArgs(fn (string $key, array $state, DateTimeInterface $until): bool => $state['status'] === 'failed'
            && $until >= now()->addHours(23) && $until <= now()->addHours(25))->once();
    }

    /** @return array<string, array{string, list<string>, ?array{current: int, total: int, done: int, label: string}}> */
    public static function stages(): array
    {
        return [
            'sem passos' => ['running', [], null],
            'falhou antes de qualquer etapa' => ['failed', ['pending', 'pending'], null],
            'andamento sem nada feito nem rodando' => ['running', ['pending', 'pending'], ['current' => 1, 'total' => 2, 'done' => 0, 'label' => 'Passo 1']],
            'o passo em andamento' => ['running', ['done', 'running', 'pending'], ['current' => 2, 'total' => 3, 'done' => 1, 'label' => 'Passo 2']],
            'o passo que falhou' => ['failed', ['done', 'done', 'failed'], ['current' => 3, 'total' => 3, 'done' => 2, 'label' => 'Passo 3']],
            'a seguinte à última feita' => ['running', ['done', 'pending', 'pending'], ['current' => 2, 'total' => 3, 'done' => 1, 'label' => 'Passo 2']],
            'tudo feito mas ainda andando fica na última' => ['running', ['done', 'done'], ['current' => 2, 'total' => 2, 'done' => 2, 'label' => 'Passo 2']],
            'concluída vai para a última' => ['done', ['done', 'done', 'done'], ['current' => 3, 'total' => 3, 'done' => 3, 'label' => 'Passo 3']],
        ];
    }

    /**
     * @param  list<string>  $states
     * @param  ?array{current: int, total: int, done: int, label: string}  $expected
     */
    #[DataProvider('stages')]
    public function test_a_etapa_de_agora(string $status, array $states, ?array $expected): void
    {
        $steps = [];
        foreach ($states as $i => $state) {
            $steps[] = ['key' => 'k'.$i, 'label' => 'Passo '.($i + 1), 'state' => $state];
        }

        $this->assertSame($expected, (new RestoreProgress)->stage(['status' => $status, 'steps' => $steps]));
    }

    public function test_estado_torto_no_cache_volta_a_idle_e_passo_torto_e_descartado(): void
    {
        $whole = ['status' => 'running', 'title' => 'T', 'steps' => [], 'message' => ''];

        foreach (['lixo', array_diff_key($whole, ['message' => 1]), [...$whole, 'steps' => 'lixo']] as $broken) {
            Cache::put('restore:state', $broken);
            $this->assertSame('idle', (new RestoreProgress)->get()['status']);
        }

        $good = ['key' => 'a', 'label' => 'A', 'state' => 'done'];
        Cache::put('restore:state', [...$whole, 'steps' => [$good, 'texto', ['label' => 'B', 'state' => 'done'], ['key' => 'c', 'state' => 'done'], ['key' => 'd', 'label' => 'D'], [...$good, 'key' => 5]]]);
        $this->assertSame([$good], (new RestoreProgress)->get()['steps']);

        Cache::put('restore:state', [...$whole, 'title' => ['lixo']]);
        $this->assertSame('', (new RestoreProgress)->get()['title']);
    }

    public function test_um_estado_que_expirou_no_cache_volta_a_idle(): void
    {
        (new RestoreProgress)->begin('Restaurando o banco', ['inspect']);

        Cache::forget('restore:state');

        $this->assertFalse((new RestoreProgress)->isRunning());
        $this->assertSame('idle', (new RestoreProgress)->get()['status']);
    }
}
