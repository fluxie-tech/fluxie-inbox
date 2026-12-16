<?php

namespace Tests;

use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\Inbox\TranscriptTimeline;
use App\Services\Setup\SetupState;
use Carbon\CarbonInterface;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        // Em paralelo, cada processo do paratest usa o próprio banco do Redis: o flushdb abaixo não apaga o dos outros.
        $token = getenv('TEST_TOKEN');

        if ($token !== false && $token !== '') {
            foreach (['REDIS_DB', 'REDIS_CACHE_DB'] as $key) {
                putenv("{$key}={$token}");
                $_ENV[$key] = $_SERVER[$key] = $token;
            }
        }

        parent::setUp();

        // Um teste que caiu em manutenção antes do `up` deixa o storage/framework/down real: as rodadas seguintes receberiam 503.
        // Só no início: no fim, um teste pode ter trocado o MaintenanceMode por um mock que recusa a chamada.
        app()->maintenanceMode()->deactivate();

        // O zerar apaga o disco `local` e a pasta tmp dos dumps: nenhum teste pode chegar ao `storage/app` do desenvolvedor.
        Storage::fake('local');
        $tmp = sys_get_temp_dir().'/fluxie-test-'.Str::uuid();
        config(['backup.tmp_path' => $tmp]);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($tmp));

        // No CI o cache é o Redis e sobrevive entre os testes: o bloqueio de um job único (`ShouldBeUnique*`) deixado por
        // um teste, que usa `Queue::fake()` e nunca processa o job, impediria o dispatch do mesmo id em outro teste.
        // Os bloqueios ficam na conexão de locks, que o `Cache::flush()` não alcança.
        Cache::flush();

        if (config('cache.default') === 'redis') {
            Redis::connection(config()->string('cache.stores.redis.lock_connection'))->flushdb();
        }

        // Instalação "já configurada": só os testes do assistente partem do banco novo (`startFreshInstall`).
        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            Setting::put(SetupState::CONCLUDED, true, 'bool');
        }
    }

    /** Banco novo: sem a marca de instalação concluída (o `concluded()` guarda `true` no cache para sempre). */
    protected function startFreshInstall(): void
    {
        Setting::forget(SetupState::CONCLUDED);
        Cache::forget(SetupState::CONCLUDED);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /** Com `Queue::fake()`: só o broadcast pode estar na fila; qualquer outro job derruba o teste, com a classe na mensagem. */
    protected function assertNothingPushedExceptBroadcasts(): void
    {
        $classes = array_values(array_filter(
            array_keys(Queue::pushedJobs()),
            fn (string $class) => $class !== BroadcastEvent::class,
        ));

        $this->assertSame([], $classes, 'Jobs na fila além do broadcast: '.implode(', ', $classes));
    }

    /**
     * Um evento de sistema do ticket no horário dado (o `created_at` não é preenchível pelo `create()`).
     *
     * @param  array<string, mixed>  $payload
     */
    protected function ticketEvent(Ticket $ticket, string $type, CarbonInterface $at, ?User $actor = null, array $payload = []): TicketEvent
    {
        return TicketEvent::query()->forceCreate(['ticket_id' => $ticket->id, 'type' => $type, 'actor_user_id' => $actor?->id, 'payload' => $payload, 'created_at' => $at]);
    }

    /** A conversa do Histórico como o `HistoryTicketView` a entrega ao Blade: já montada, com o fuso e as âncoras. */
    protected function renderTranscript(Collection $messages, int $ticketId, ?Collection $events = null): string
    {
        $tz = config()->string('app.display_timezone');
        $conversation = app(TranscriptTimeline::class)->build($messages, new Collection, $tz, now(), auth()->user(), true, events: $events);

        return view('livewire.inbox.transcript', ['conversation' => $conversation, 'quoted' => $messages->pluck('id', 'wa_message_id')->all(), 'tz' => $tz, 'readonly' => true, 'ticketId' => $ticketId])->render();
    }
}
