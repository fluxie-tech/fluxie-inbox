<?php

namespace Tests\Feature\Recovery;

use App\Enums\ChannelStatus;
use App\Jobs\RecoverMessagesJob;
use App\Models\Channel;
use App\Models\User;
use App\Notifications\MessagesRecovered;
use App\Services\Inbox\RecoverMessages;
use App\Services\Inbox\RecoveryResult;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use Tests\TestCase;

class RecoverMessagesJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        config(['cache.default' => 'array']);
        Notification::fake();
    }

    private function runJob(Channel $channel, bool $manual = false, ?CarbonImmutable $downSince = null): void
    {
        $job = new RecoverMessagesJob($channel->id, CarbonImmutable::now()->subHours(2), CarbonImmutable::now(), $manual, $downSince);

        app()->call([$job, 'handle']);
    }

    private function serviceReturns(RecoveryResult $result): void
    {
        $this->mock(RecoverMessages::class, fn (MockInterface $m) => $m->shouldReceive('__invoke')->once()->andReturn($result));
    }

    private function serviceNeverRuns(): void
    {
        $this->mock(RecoverMessages::class, fn (MockInterface $m) => $m->shouldNotReceive('__invoke'));
    }

    public function test_numero_trocado_durante_a_queda_nao_recupera(): void
    {
        $since = CarbonImmutable::now()->subHour();
        $channel = Channel::factory()->connected()->create(['phone_changed_at' => $since->addMinutes(30)]);
        $this->serviceNeverRuns();

        $this->runJob($channel, false, $since);

        Notification::assertNothingSent();
    }

    /** @return RecoverMessagesJob um job cujo `release` só anota o atraso */
    private function trackedJob(int $channelId): RecoverMessagesJob
    {
        return new class($channelId, CarbonImmutable::now()->subHours(2), CarbonImmutable::now()) extends RecoverMessagesJob
        {
            public ?int $released = null;

            public function release($delay = 0): void
            {
                $this->released = (int) $delay;
            }
        };
    }

    public function test_canal_inativo_ou_apagado_sai_sem_reenfileirar(): void
    {
        $this->serviceNeverRuns();
        $inativo = $this->trackedJob(Channel::factory()->connected()->create(['active' => false])->id);
        $apagado = $this->trackedJob(999999);

        app()->call([$inativo, 'handle']);
        app()->call([$apagado, 'handle']);

        $this->assertNull($inativo->released);
        $this->assertNull($apagado->released);
        Notification::assertNothingSent();
    }

    public function test_canal_ativo_fora_de_working_reenfileira_em_vez_de_sumir(): void
    {
        $this->serviceNeverRuns();
        $job = $this->trackedJob(Channel::factory()->create(['status' => ChannelStatus::STARTING, 'waha_session' => 'outra'])->id);

        app()->call([$job, 'handle']);

        $this->assertSame(60, $job->released);
        Notification::assertNothingSent();
    }

    public function test_erro_do_waha_nao_vira_repeticao_imediata(): void
    {
        $job = new RecoverMessagesJob(7, CarbonImmutable::now(), CarbonImmutable::now());

        $this->assertSame(60, $job->backoff);
        $this->assertSame(3, $job->maxExceptions);
    }

    public function test_pode_reenfileirar_por_ate_1_hora(): void
    {
        $until = (new RecoverMessagesJob(7, CarbonImmutable::now(), CarbonImmutable::now()))->retryUntil();

        $this->assertGreaterThan(now()->addMinutes(50)->getTimestamp(), $until->getTimestamp());
        $this->assertLessThanOrEqual(now()->addMinutes(61)->getTimestamp(), $until->getTimestamp());
    }

    public function test_avisa_quando_recuperou_algo(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->connected()->create();
        $this->serviceReturns(new RecoveryResult(3, 2));

        $this->runJob($channel);

        Notification::assertSentTo($user, MessagesRecovered::class, fn (MessagesRecovered $n): bool => $n->toArray($user) === [
            'kind' => 'recovery', 'level' => 'info', 'state' => 'recovered',
            'channel_id' => $channel->id, 'channel_name' => $channel->name, 'messages' => 3, 'conversations' => 2,
        ]);
    }

    public function test_automatica_sem_nada_novo_nao_avisa(): void
    {
        User::factory()->create();
        $this->serviceReturns(new RecoveryResult(0, 0));

        $this->runJob(Channel::factory()->connected()->create());

        Notification::assertNothingSent();
    }

    public function test_manual_sem_nada_novo_nao_avisa_no_sino_e_deixa_o_resultado_para_o_card(): void
    {
        User::factory()->create();
        $channel = Channel::factory()->connected()->create();
        $this->serviceReturns(new RecoveryResult(0, 0));

        $this->runJob($channel, true);

        Notification::assertNothingSent();
        $this->assertSame(0, Cache::get(RecoverMessagesJob::resultKey($channel->id)));
    }

    public function test_manual_com_mensagens_avisa_no_sino_e_deixa_o_resultado_para_o_card(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->connected()->create();
        $this->serviceReturns(new RecoveryResult(3, 2));

        $this->runJob($channel, true);

        Notification::assertSentTo($user, MessagesRecovered::class);
        $this->assertSame(3, Cache::get(RecoverMessagesJob::resultKey($channel->id)));
    }

    public function test_manual_que_sai_cedo_deixa_resultado_zero_para_o_card(): void
    {
        $this->serviceNeverRuns();
        $inativo = Channel::factory()->connected()->create(['active' => false]);
        $trocado = Channel::factory()->connected()->create(['waha_session' => 'outra', 'phone_changed_at' => now()->subMinutes(30)]);

        $this->runJob($inativo, true);
        $this->runJob($trocado, true, CarbonImmutable::now()->subHour());

        $this->assertSame(0, Cache::get(RecoverMessagesJob::resultKey($inativo->id)));
        $this->assertSame(0, Cache::get(RecoverMessagesJob::resultKey($trocado->id)));
    }

    public function test_e_unico_por_canal_e_vai_para_a_fila_history(): void
    {
        $job = new RecoverMessagesJob(7, CarbonImmutable::now(), CarbonImmutable::now());

        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertSame('7', $job->uniqueId());
        $this->assertSame('history', $job->queue);
    }

    /** O pedido lê o relógio duas vezes: os microssegundos a mais não fazem outra janela. */
    public function test_a_rodada_manual_e_unica_por_canal_e_tamanho_da_janela(): void
    {
        $to = CarbonImmutable::now();

        $this->assertSame('7:manual:24', (new RecoverMessagesJob(7, $to->subHours(24), $to->addMicroseconds(5), true))->uniqueId());
    }

    public function test_nao_roda_junto_de_outro_trabalho_de_historico_do_mesmo_canal(): void
    {
        $middleware = (new RecoverMessagesJob(7, CarbonImmutable::now(), CarbonImmutable::now()))->middleware();

        $this->assertCount(1, $middleware);
        $this->assertInstanceOf(WithoutOverlapping::class, $middleware[0]);
        $this->assertSame('history:7', $middleware[0]->key);
        $this->assertSame(60, $middleware[0]->releaseAfter);
        $this->assertSame(900, $middleware[0]->expiresAfter);
    }

    public function test_o_lock_de_unicidade_expira_para_nao_travar_o_canal_se_o_worker_morrer(): void
    {
        $job = new RecoverMessagesJob(7, CarbonImmutable::now(), CarbonImmutable::now());

        $this->assertGreaterThan(0, $job->uniqueFor);
        $this->assertLessThanOrEqual(1800, $job->uniqueFor);
    }

    /** O resultado da rodada manual espera o cartão do canal por 10 minutos e some. */
    public function test_resultado_da_rodada_manual_vale_dez_minutos(): void
    {
        $channel = Channel::factory()->connected()->create();
        $this->serviceReturns(new RecoveryResult(3, 2));

        $this->runJob($channel, true);

        $this->travel(599)->seconds();
        $this->assertSame(3, Cache::get(RecoverMessagesJob::resultKey($channel->id)));

        $this->travel(1)->seconds();
        $this->assertNull(Cache::get(RecoverMessagesJob::resultKey($channel->id)));
    }

    public function test_resultado_de_um_canal_nao_aparece_para_outro(): void
    {
        $a = Channel::factory()->connected()->create();
        $b = Channel::factory()->connected()->create(['waha_session' => 'outra']);
        $this->serviceReturns(new RecoveryResult(3, 2));

        $this->runJob($a, true);

        $this->assertSame(3, Cache::get(RecoverMessagesJob::resultKey($a->id)));
        $this->assertNull(Cache::get(RecoverMessagesJob::resultKey($b->id)));
    }

    /** A rodada automática não deixa resultado: só a manual tem um cartão esperando. */
    public function test_rodada_automatica_nao_deixa_resultado_para_o_cartao(): void
    {
        $channel = Channel::factory()->connected()->create();
        $this->serviceReturns(new RecoveryResult(3, 2));

        $this->runJob($channel);

        $this->assertNull(Cache::get(RecoverMessagesJob::resultKey($channel->id)));
    }

    /** Só há troca de número a considerar quando há queda E mudança de número: um dos dois faltando, a recuperação segue. */
    public function test_sem_queda_ou_sem_troca_de_numero_a_recuperacao_segue(): void
    {
        $semQueda = Channel::factory()->connected()->create(['phone_changed_at' => now()]);
        $semTroca = Channel::factory()->connected()->create(['waha_session' => 'outra', 'phone_changed_at' => null]);
        $this->mock(RecoverMessages::class, fn (MockInterface $m) => $m->shouldReceive('__invoke')->twice()->andReturn(new RecoveryResult(0, 0)));

        $this->runJob($semQueda, true, null);
        $this->runJob($semTroca, true, CarbonImmutable::now()->subHour());

        $this->assertSame(0, Cache::get(RecoverMessagesJob::resultKey($semQueda->id)));
        $this->assertSame(0, Cache::get(RecoverMessagesJob::resultKey($semTroca->id)));
    }

    public function test_troca_de_numero_na_queda_registra_o_canal_no_log(): void
    {
        Log::spy();
        $since = CarbonImmutable::now()->subHour();
        $channel = Channel::factory()->connected()->create(['phone_changed_at' => $since->addMinutes(30)]);
        $this->serviceNeverRuns();

        $this->runJob($channel, false, $since);

        Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context): bool => $context === ['canal' => $channel->id]);
    }
}
