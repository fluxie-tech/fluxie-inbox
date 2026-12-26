<?php

namespace Tests\Feature\Recovery;

use App\Enums\ChannelStatus;
use App\Jobs\ImportHistoryJob;
use App\Models\Channel;
use App\Models\User;
use App\Notifications\MessagesRecovered;
use App\Services\Inbox\ImportHistory;
use App\Services\Inbox\RecoveryResult;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\CallQueuedHandler;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Mockery;
use RuntimeException;
use Tests\TestCase;

use function serialize;

class ImportHistoryJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        config(['cache.default' => 'array']);
    }

    public function test_primeira_vez_em_working_com_backfill_dispara_uma_vez(): void
    {
        Queue::fake();
        $channel = Channel::factory()->create(['status' => ChannelStatus::STARTING, 'backfill_days' => 5]);

        $channel->update(['status' => ChannelStatus::SCAN_QR_CODE]);
        $this->assertNull($channel->fresh()->backfill_last_run_at);

        $channel->update(['status' => ChannelStatus::WORKING]);
        $channel->update(['status' => ChannelStatus::STARTING]);
        $channel->update(['status' => ChannelStatus::WORKING]);

        Queue::assertPushed(ImportHistoryJob::class, 1);
        Queue::assertPushed(ImportHistoryJob::class, fn (ImportHistoryJob $job): bool => $job->channelId === $channel->id && $job->delay === 60);
        $this->assertNotNull($channel->fresh()->backfill_last_run_at);
    }

    public function test_reserva_perdida_para_outro_processo_nao_dispara_de_novo(): void
    {
        Queue::fake();
        $channel = Channel::factory()->create(['status' => ChannelStatus::STARTING, 'backfill_days' => 5]);
        Channel::query()->whereKey($channel->id)->update(['backfill_last_run_at' => now()]);

        $channel->update(['status' => ChannelStatus::WORKING]);

        Queue::assertNotPushed(ImportHistoryJob::class);
    }

    public function test_canal_inativo_nao_dispara(): void
    {
        Queue::fake();
        $inativo = Channel::factory()->create(['status' => ChannelStatus::STARTING, 'backfill_days' => 5, 'active' => false]);
        $semImportacao = Channel::factory()->create(['status' => ChannelStatus::STARTING, 'backfill_days' => 0, 'waha_session' => 'outra']);

        $inativo->update(['status' => ChannelStatus::WORKING]);
        $semImportacao->update(['status' => ChannelStatus::WORKING]);

        Queue::assertNotPushed(ImportHistoryJob::class);
        $this->assertNull($inativo->fresh()->backfill_last_run_at);
    }

    public function test_job_que_falha_libera_nova_tentativa(): void
    {
        $channel = Channel::factory()->connected()->create(['backfill_last_run_at' => now()]);

        (new ImportHistoryJob($channel->id))->failed(new RuntimeException('x'));

        $this->assertNull($channel->fresh()->backfill_last_run_at);
    }

    public function test_importacao_interrompida_pela_desativacao_roda_de_novo_na_reconexao(): void
    {
        Queue::fake();
        $this->mock(ImportHistory::class, fn ($m) => $m->shouldNotReceive('__invoke'));
        $channel = Channel::factory()->create(['status' => ChannelStatus::STARTING, 'backfill_days' => 5]);
        $channel->update(['status' => ChannelStatus::WORKING]);

        $channel->update(['active' => false, 'status' => ChannelStatus::STOPPED]);
        $this->runLikeWorker(Queue::pushed(ImportHistoryJob::class)->sole());
        $channel->refresh()->update(['active' => true, 'status' => ChannelStatus::STARTING]);
        $channel->update(['status' => ChannelStatus::WORKING]);

        Queue::assertPushed(ImportHistoryJob::class, 2);
        $this->assertNotNull($channel->fresh()->backfill_last_run_at);
    }

    /** Pelo mesmo caminho do worker, que é quem solta a trava do job único quando ele termina. */
    private function runLikeWorker(ImportHistoryJob $job): void
    {
        app(CallQueuedHandler::class)->call(new SyncJob(app(), '{}', 'sync', 'history'), ['command' => serialize($job)]);
    }

    public function test_canal_inativo_ou_apagado_nao_importa_nem_reenfileira(): void
    {
        Notification::fake();
        $this->mock(ImportHistory::class, fn ($m) => $m->shouldNotReceive('__invoke'));
        $inativo = $this->trackedJob(Channel::factory()->connected()->create(['active' => false])->id);
        $apagado = $this->trackedJob(999999);

        app()->call([$inativo, 'handle']);
        app()->call([$apagado, 'handle']);

        $this->assertNull($inativo->released);
        $this->assertNull($apagado->released);
        Notification::assertNothingSent();
    }

    public function test_canal_ativo_fora_de_working_reenfileira_em_vez_de_perder_a_importacao(): void
    {
        Notification::fake();
        $this->mock(ImportHistory::class, fn ($m) => $m->shouldNotReceive('__invoke'));
        $job = $this->trackedJob(Channel::factory()->create(['status' => ChannelStatus::STARTING, 'waha_session' => 'outra'])->id);

        app()->call([$job, 'handle']);

        $this->assertSame(60, $job->released);
        Notification::assertNothingSent();
    }

    /** @return ImportHistoryJob um job cujo `release` só anota o atraso */
    private function trackedJob(int $channelId): ImportHistoryJob
    {
        return new class($channelId) extends ImportHistoryJob
        {
            public ?int $released = null;

            public function release($delay = 0): void
            {
                $this->released = (int) $delay;
            }
        };
    }

    private function serviceReturns(RecoveryResult $result, int $open, bool $complete, bool $truncated = false): void
    {
        $service = Mockery::mock(ImportHistory::class);
        $service->shouldReceive('__invoke')->once()->andReturn($result);
        $service->open = $open;
        $service->complete = $complete;
        $service->truncated = $truncated;
        $this->instance(ImportHistory::class, $service);
    }

    public function test_ultima_rodada_avisa_com_os_totais_acumulados(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $channel = Channel::factory()->connected()->create();
        $outro = Channel::factory()->connected()->create(['waha_session' => 'outra']);
        // Outro canal importando ao mesmo tempo não entra nos totais deste.
        $this->serviceReturns(new RecoveryResult(7, 2), 1, false);
        app()->call([$this->trackedJob($outro->id), 'handle']);

        $this->serviceReturns(new RecoveryResult(3, 1), 0, false);
        $first = $this->trackedJob($channel->id);
        app()->call([$first, 'handle']);

        $this->assertSame(30, $first->released);
        Notification::assertNothingSent();

        $this->serviceReturns(new RecoveryResult(2, 1), 1, true);
        $last = $this->trackedJob($channel->id);
        app()->call([$last, 'handle']);

        $this->assertNull($last->released);
        foreach (['messages', 'conversations', 'open'] as $name) {
            $this->assertFalse(Cache::has("import-totals:{$channel->id}:{$name}"), "o contador {$name} não pode sobrar depois do aviso final");
        }
        Notification::assertSentTo($user, MessagesRecovered::class, fn (MessagesRecovered $n): bool => $n->toArray($user) === [
            'kind' => 'recovery', 'state' => 'imported',
            'channel_id' => $channel->id, 'channel_name' => $channel->name, 'messages' => 5, 'conversations' => 2, 'open' => 1,
        ]);
    }

    public function test_repassa_o_limite_ao_aviso(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $channel = Channel::factory()->connected()->create();
        $this->serviceReturns(new RecoveryResult(50000, 900, ['grupo' => 2]), 3, true, true);

        app()->call([$this->trackedJob($channel->id), 'handle']);

        Notification::assertSentTo($user, MessagesRecovered::class, fn (MessagesRecovered $n): bool => ($n->toArray($user)['limit'] ?? 0) === ImportHistory::MAX_MESSAGES
            && $n->toArray($user)['ignored'] === ['grupo' => 2]);
    }

    public function test_e_unico_por_canal_e_vai_para_a_fila_history(): void
    {
        $job = new ImportHistoryJob(7);

        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertSame('7', $job->uniqueId());
        $this->assertSame('history', $job->queue);
        // Uma por canal de cada vez, e as travas expiram sozinhas se o worker morrer.
        $overlap = $job->middleware()[0];
        $this->assertInstanceOf(WithoutOverlapping::class, $overlap);
        $this->assertSame('history:7', $overlap->key);
        $this->assertNotNull($overlap->releaseAfter);
        $this->assertGreaterThan(0, $overlap->expiresAfter);
        $this->assertGreaterThan(0, $job->uniqueFor);
    }

    public function test_pode_continuar_por_horas_sem_estourar_as_tentativas(): void
    {
        $until = (new ImportHistoryJob(7))->retryUntil();

        $this->assertSame(now()->addHours(3)->getTimestamp(), $until->getTimestamp());
    }
}
