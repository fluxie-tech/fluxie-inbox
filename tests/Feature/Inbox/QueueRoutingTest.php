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
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function file_get_contents;
use function max;
use function preg_match;

/** Cada fila tem um consumidor em `docker/worker.sh`; job numa fila que ninguém lê é perda silenciosa. */
class QueueRoutingTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{Closure(): object, string}> O job nasce no teste: só assim a cobertura o liga a ele. */
    public static function rotas(): array
    {
        return [
            'webhook do WAHA' => [fn () => new HandleWahaEvent(1), 'inbound'],
            'download de midia' => [fn () => new ResolveMessageMediaJob(1), 'inbound'],
            'download de midia em recuperacao' => [fn () => new ResolveMessageMediaJob(1, 'media'), 'media'],
            'recuperacao de mensagens' => [fn () => new RecoverMessagesJob(1, CarbonImmutable::now(), CarbonImmutable::now()), 'history'],
            'confirmacao de queda' => [fn () => new ConfirmChannelDownJob(1), 'realtime'],
            'envio ao cliente' => [fn () => new SendTicketMessageJob(1), 'outbound'],
            'caixa de saida' => [fn () => new DrainOutboxJob(1), 'outbound'],
            'offline' => [fn () => new GoOfflineJob(1, 'x'), 'outbound'],
            'google' => [fn () => new SyncContactToGoogleJob(1), 'google'],
            'foto do contato' => [fn () => new SyncContactPhotoJob(1, 1), 'media'],
            // O Esperar dorme dentro do job: na fila de entrada, seguraria o recebimento de todos os canais.
            'bot' => [fn () => new AdvanceBotSessionJob(1, 1), 'bot'],
            'nome do contato' => [fn () => new FillContactNameJob(1, 1), 'inbound'],
            'presenca do cliente' => [fn () => new HandleClientPresence(1, []), 'realtime'],
            'janela de presenca' => [fn () => new SubscribeClientPresenceJob(1), 'realtime'],
        ];
    }

    #[DataProvider('rotas')]
    public function test_cada_job_vai_para_a_fila_certa(Closure $job, string $queue): void
    {
        $this->assertSame($queue, $job()->queue);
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
