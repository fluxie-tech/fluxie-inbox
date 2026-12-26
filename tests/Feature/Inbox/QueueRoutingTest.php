<?php

namespace Tests\Feature\Inbox;

use App\Events\MessageCreated;
use App\Jobs\AdvanceBotSessionJob;
use App\Jobs\ConfirmChannelDownJob;
use App\Jobs\DrainOutboxJob;
use App\Jobs\FillContactNameJob;
use App\Jobs\GoOfflineJob;
use App\Jobs\HandleClientPresence;
use App\Jobs\HandleWahaEvent;
use App\Jobs\ImportHistoryJob;
use App\Jobs\RecoverMessagesJob;
use App\Jobs\ResolveMessageMediaJob;
use App\Jobs\SendTicketMessageJob;
use App\Jobs\SubscribeClientPresenceJob;
use App\Jobs\SyncContactPhotoJob;
use App\Jobs\SyncContactToGoogleJob;
use App\Models\Message;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

use function file_get_contents;
use function max;
use function preg_match;

/** Cada fila tem um consumidor em `docker/worker.sh`; job numa fila que ninguém lê é perda silenciosa. */
class QueueRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_cada_job_vai_para_a_fila_certa(): void
    {
        $now = CarbonImmutable::now();

        $this->assertSame([
            HandleWahaEvent::class => 'inbound',
            ResolveMessageMediaJob::class => 'inbound',
            RecoverMessagesJob::class => 'history',
            ConfirmChannelDownJob::class => 'realtime',
            SendTicketMessageJob::class => 'outbound',
            DrainOutboxJob::class => 'outbound',
            GoOfflineJob::class => 'outbound',
            SyncContactToGoogleJob::class => 'google',
            SyncContactPhotoJob::class => 'media',
            // O Esperar dorme dentro do job: na fila de entrada, seguraria o recebimento de todos os canais.
            AdvanceBotSessionJob::class => 'bot',
            FillContactNameJob::class => 'inbound',
            HandleClientPresence::class => 'realtime',
            SubscribeClientPresenceJob::class => 'realtime',
        ], collect([
            new HandleWahaEvent(1),
            new ResolveMessageMediaJob(1),
            new RecoverMessagesJob(1, $now, $now),
            new ConfirmChannelDownJob(1),
            new SendTicketMessageJob(1),
            new DrainOutboxJob(1),
            new GoOfflineJob(1, 'x'),
            new SyncContactToGoogleJob(1),
            new SyncContactPhotoJob(1, 1),
            new AdvanceBotSessionJob(1, 1),
            new FillContactNameJob(1, 1),
            new HandleClientPresence(1, []),
            new SubscribeClientPresenceJob(1),
        ])->mapWithKeys(fn (object $job): array => [$job::class => $job->queue])->all());
        $this->assertSame('media', (new ResolveMessageMediaJob(1, 'media'))->queue);
    }

    public function test_eventos_de_tempo_real_vao_para_a_fila_realtime(): void
    {
        $message = Message::factory()->create();

        $this->assertSame('realtime', (new MessageCreated($message))->broadcastQueue());
    }

    public function test_o_worker_da_fila_history_espera_mais_que_o_job_mais_longo(): void
    {
        $now = CarbonImmutable::now();
        $longest = max((new RecoverMessagesJob(1, $now, $now))->timeout, (new ImportHistoryJob(1))->timeout);
        $script = (string) file_get_contents(base_path('docker/worker.sh'));

        $this->assertMatchesRegularExpression('/TIMEOUT=(\d+) start redis_history --queue=history/', $script);
        preg_match('/TIMEOUT=(\d+) start redis_history/', $script, $workerTimeout);
        $retryAfter = (int) config('queue.connections.redis_history.retry_after');

        $this->assertSame('history', config('queue.connections.redis_history.queue'));
        $this->assertGreaterThan((int) $workerTimeout[1], $retryAfter, 'retry_after deve passar do timeout do worker, senão o job é reentregue enquanto roda');
        $this->assertGreaterThan($longest, (int) $workerTimeout[1]);
    }

    public function test_o_worker_consome_todas_as_filas_usadas(): void
    {
        $script = (string) file_get_contents(base_path('docker/worker.sh'));

        foreach (['inbound', 'outbound', 'realtime', 'google', 'default', 'history', 'media', 'bot'] as $queue) {
            $this->assertMatchesRegularExpression('/--queue=[a-z,]*\b'.$queue.'\b/', $script, "worker.sh não consome a fila {$queue}");
        }
    }
}
