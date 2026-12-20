<?php

namespace Tests\Feature\Jobs;

use App\Jobs\AdvanceBotSessionJob;
use App\Services\Bot\BotEntry;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Support\Facades\Cache;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/** Uma execução do bot por ticket por vez: quem chega com o lock ocupado espera 3 s e tenta de novo. */
class AdvanceBotSessionJobTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'array']);
        $this->freezeTime();
    }

    private function queueJob(?int $releaseSeconds): QueueJob
    {
        $queueJob = Mockery::mock(QueueJob::class);

        if ($releaseSeconds === null) {
            $queueJob->shouldNotReceive('release');
        } else {
            $queueJob->shouldReceive('release')->once()->with($releaseSeconds);
        }

        return $queueJob;
    }

    public function test_lock_ocupado_devolve_o_job_a_fila_por_3_segundos_sem_avancar_o_bot(): void
    {
        $this->mock(BotEntry::class)->shouldNotReceive('advance');
        $held = Cache::lock('bot-ticket-7', 120);
        $this->assertTrue($held->get());
        $job = new AdvanceBotSessionJob(7, 11);
        $job->setJob($this->queueJob(3));

        app()->call([$job, 'handle']);
    }

    public function test_o_lock_e_por_ticket(): void
    {
        $this->mock(BotEntry::class)->shouldReceive('advance')->once()->with(8, 12);
        Cache::lock('bot-ticket-7', 120)->get();
        $job = new AdvanceBotSessionJob(8, 12);
        $job->setJob($this->queueJob(null));

        app()->call([$job, 'handle']);
    }

    /** O lock de um job morto dura 120 s; durante a execução ele segura o ticket e depois é solto. */
    public function test_lock_vale_120_segundos_durante_a_execucao_e_e_solto_no_fim(): void
    {
        $this->mock(BotEntry::class)->shouldReceive('advance')->once()->andReturnUsing(function (): void {
            $this->assertFalse(Cache::lock('bot-ticket-7', 1)->get(), 'o ticket está travado enquanto o bot roda');

            $this->travel(119)->seconds();
            $this->assertFalse(Cache::lock('bot-ticket-7', 1)->get(), 'com 119 s o lock do job ainda vale');

            $this->travel(1)->seconds();
            $other = Cache::lock('bot-ticket-7', 1);
            $this->assertTrue($other->get(), 'com 120 s o lock do job morto já expirou');
            $other->release();
        });
        $job = new AdvanceBotSessionJob(7, 11);
        $job->setJob($this->queueJob(null));

        app()->call([$job, 'handle']);

        $this->assertTrue(Cache::lock('bot-ticket-7', 1)->get(), 'o lock é solto ao terminar');
    }

    public function test_lock_solto_avanca_o_bot_com_o_ticket_e_a_mensagem(): void
    {
        $this->mock(BotEntry::class)->shouldReceive('advance')->once()->with(7, 11);
        $job = new AdvanceBotSessionJob(7, 11);
        $job->setJob($this->queueJob(null));

        app()->call([$job, 'handle']);
    }

    /** O lock é solto mesmo quando o bot falha, para a nova tentativa não esperar 120 s. */
    public function test_lock_e_solto_quando_o_bot_falha(): void
    {
        $this->mock(BotEntry::class)->shouldReceive('advance')->once()->andThrow(new RuntimeException('falhou'));
        $job = new AdvanceBotSessionJob(7, 11);
        $job->setJob($this->queueJob(null));

        try {
            app()->call([$job, 'handle']);
            $this->fail('o erro do bot precisa subir');
        } catch (RuntimeException) {
            $this->assertTrue(Cache::lock('bot-ticket-7', 1)->get());
        }
    }
}
