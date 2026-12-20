<?php

namespace Tests\Feature\Inbox;

use App\Enums\ChannelStatus;
use App\Enums\DeliveryStatus;
use App\Enums\TicketStatus;
use App\Jobs\DrainOutboxJob;
use App\Jobs\HandleWahaEvent;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\WahaEvent;
use App\Services\Inbox\DrainOutbox;
use App\Services\Inbox\OutgoingMessages;
use App\Services\Inbox\SendFailure;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ArrangesOutbox;
use Tests\TestCase;

use function abs;
use function range;
use function str_ends_with;
use function uniqid;

class OutboxDrainTest extends TestCase
{
    use ArrangesOutbox;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->arrangeOutbox();
    }

    private function queued(string $text): Message
    {
        $message = app(OutgoingMessages::class)->create($this->ticket, $this->author, $text);
        $message->update(['delivery_status' => DeliveryStatus::QUEUED]);

        return $message;
    }

    /** @param  callable(Request, int): mixed  $sendText  recebe o pedido e o número do envio (1, 2, ...) */
    private function fakeWaha(callable $sendText): void
    {
        $count = 0;

        Http::fake(function (Request $r) use ($sendText, &$count) {
            if (! str_ends_with($r->url(), '/api/sendText')) {
                return Http::response([], 201);
            }

            return $sendText($r, ++$count);
        });
    }

    private function sendTextCount(): int
    {
        return Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/api/sendText'))->count();
    }

    public function test_estaciona_com_o_canal_working_reagenda_em_10_segundos(): void
    {
        $this->fakeWaha(fn () => Http::response(['message' => 'Session status is not as expected'], 422));
        $this->queued('primeira');

        (new DrainOutboxJob($this->channel->id))->handle(app(DrainOutbox::class));

        Queue::assertPushed(DrainOutboxJob::class, fn (DrainOutboxJob $job) => $job->channelId === $this->channel->id
            && $job->delay instanceof DateTimeInterface
            && abs(now()->diffInSeconds($job->delay, false) - DrainOutboxJob::RETRY_SECONDS) <= 1);
    }

    public function test_reagendamento_para_depois_do_limite_de_tentativas(): void
    {
        $this->fakeWaha(fn () => Http::response(['message' => 'Session status is not as expected'], 422));
        $this->queued('primeira');
        Cache::put('outbox:retries:'.$this->channel->id, DrainOutboxJob::MAX_RETRIES, now()->addMinutes(5));

        (new DrainOutboxJob($this->channel->id))->handle(app(DrainOutbox::class));

        Queue::assertNotPushed(DrainOutboxJob::class);
    }

    public function test_esvaziou_tudo_nao_reagenda(): void
    {
        $this->fakeWaha(fn (Request $r, int $n) => Http::response(['id' => "true_5516997524950@c.us_ID{$n}"], 201));
        $this->queued('primeira');

        (new DrainOutboxJob($this->channel->id))->handle(app(DrainOutbox::class));

        Queue::assertNotPushed(DrainOutboxJob::class);
    }

    public function test_canal_apagado_antes_do_job_rodar_nao_faz_nada_nem_reagenda(): void
    {
        $id = $this->channel->id;
        $this->channel->delete();

        (new DrainOutboxJob($id))->handle(app(DrainOutbox::class));

        Queue::assertNotPushed(DrainOutboxJob::class);
        $this->assertNull(Cache::get('outbox:retries:'.$id));
    }

    /** O worker solta o bloqueio de unicidade antes de rodar o job; chamando `handle` direto, soltamos à mão. */
    private function releaseUniqueLock(): void
    {
        Cache::lock('laravel_unique_job:'.DrainOutboxJob::class.$this->channel->id)->forceRelease();
    }

    public function test_envia_as_aguardando_em_ordem_e_marca_enviadas(): void
    {
        $this->fakeWaha(fn (Request $r, int $n) => Http::response(['id' => "true_5516997524950@c.us_ID{$n}"], 201));
        $first = $this->queued('primeira');
        $second = $this->queued('segunda');

        app(DrainOutbox::class)($this->channel);

        $this->assertSame(DeliveryStatus::SENT, $first->fresh()?->delivery_status);
        $this->assertSame('ID1', $first->fresh()?->wa_message_id);
        $this->assertSame(DeliveryStatus::SENT, $second->fresh()?->delivery_status);
        $this->assertSame('ID2', $second->fresh()?->wa_message_id);
    }

    public function test_para_quando_a_sessao_cai_de_novo_e_nao_tenta_as_seguintes(): void
    {
        $this->fakeWaha(fn () => Http::response(['message' => 'Session status is not as expected'], 422));
        $first = $this->queued('primeira');
        $second = $this->queued('segunda');

        app(DrainOutbox::class)($this->channel);

        $this->assertSame(DeliveryStatus::QUEUED, $first->fresh()?->delivery_status);
        $this->assertSame(DeliveryStatus::QUEUED, $second->fresh()?->delivery_status);
        $this->assertSame(1, $this->sendTextCount());
    }

    public function test_uma_recusa_com_motivo_nao_trava_as_outras_conversas(): void
    {
        $this->fakeWaha(fn (Request $r, int $n) => $n === 1
            ? Http::response(['message' => 'recipient is not on WhatsApp'], 500)
            : Http::response(['id' => 'true_5516997524950@c.us_OK'], 201));
        $first = $this->queued('primeira');
        $second = $this->queued('segunda');

        app(DrainOutbox::class)($this->channel);

        $this->assertSame(DeliveryStatus::FAILED, $first->fresh()?->delivery_status);
        $this->assertSame(SendFailure::REFUSED, $first->fresh()?->failure_code);
        $this->assertSame(DeliveryStatus::SENT, $second->fresh()?->delivery_status);
    }

    public function test_expira_a_que_esperou_mais_de_24_horas_sem_enviar(): void
    {
        Http::fake();
        $old = $this->queued('velha');
        Message::query()->whereKey($old->id)->update(['created_at' => now()->subHours(25)]);

        app(DrainOutbox::class)($this->channel);

        $fresh = $old->fresh();
        $this->assertSame(DeliveryStatus::FAILED, $fresh?->delivery_status);
        $this->assertSame(SendFailure::EXPIRED, $fresh->failure_code);
        Http::assertNothingSent();
    }

    public function test_canal_fora_de_working_nao_envia_nada_mas_ainda_expira(): void
    {
        Http::fake();
        $this->channel->update(['status' => ChannelStatus::STOPPED]);
        $waiting = $this->queued('espera');
        $old = $this->queued('velha');
        Message::query()->whereKey($old->id)->update(['created_at' => now()->subHours(25)]);

        $this->assertFalse(app(DrainOutbox::class)($this->channel));

        $this->assertSame(DeliveryStatus::QUEUED, $waiting->fresh()?->delivery_status);
        $this->assertSame(SendFailure::EXPIRED, $old->fresh()?->failure_code);
        Http::assertNothingSent();
    }

    /** Entregar cancelaria um aviso automático de chamado já encerrado: com o canal parado, ele nem é tentado e segue aguardando. */
    public function test_canal_fora_de_working_nem_tenta_entregar(): void
    {
        $this->channel->update(['status' => ChannelStatus::STOPPED]);
        $this->ticket->update(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()->addMinute()]);
        $aviso = $this->queued('aviso');
        $aviso->update(['auto_reply' => true]);

        $this->assertFalse(app(DrainOutbox::class)($this->channel));

        $this->assertSame(DeliveryStatus::QUEUED, $aviso->fresh()?->delivery_status);
    }

    public function test_esvazia_em_lotes_e_se_agenda_de_novo_quando_sobra(): void
    {
        $this->fakeWaha(fn (Request $r, int $n) => Http::response(['id' => "true_5516997524950@c.us_L{$n}"], 201));

        foreach (range(1, DrainOutbox::BATCH + 2) as $i) {
            $this->queued("m{$i}");
        }

        (new DrainOutboxJob($this->channel->id))->handle(app(DrainOutbox::class));

        $this->assertSame(DrainOutbox::BATCH, $this->sendTextCount());
        Queue::assertPushedOn('outbound', DrainOutboxJob::class);
        Queue::assertPushed(DrainOutboxJob::class, 1);
        $this->assertNull(Cache::get('outbox:retries:'.$this->channel->id), 'sobra de lote não é sessão parada: não gasta o limite de reagendamentos');
    }

    public function test_o_comando_agenda_a_rotina_so_para_canal_conectado_com_mensagem_aguardando(): void
    {
        $this->queued('espera');
        $offline = Channel::factory()->create(['waha_session' => 'off', 'status' => ChannelStatus::STOPPED]);
        $ticket = Ticket::factory()->for(Contact::factory()->create(['wa_id' => '5511900000000@c.us']))->for($offline)->create();
        app(OutgoingMessages::class)->create($ticket, $this->author, 'parada')->update(['delivery_status' => DeliveryStatus::QUEUED]);

        $this->artisan('app:drain-outbox')->assertSuccessful();

        Queue::assertPushed(DrainOutboxJob::class, 1);
        Queue::assertPushed(DrainOutboxJob::class, fn (DrainOutboxJob $job) => $job->channelId === $this->channel->id);
    }

    public function test_o_comando_recolhe_linha_presa_em_enviando_sem_dono(): void
    {
        $stuck = app(OutgoingMessages::class)->create($this->ticket, $this->author, 'presa');
        Message::query()->whereKey($stuck->id)->update(['updated_at' => now()->subMinutes(11)]);
        $recent = app(OutgoingMessages::class)->create($this->ticket, $this->author, 'recente');

        $this->artisan('app:drain-outbox')->assertSuccessful();

        $fresh = $stuck->fresh();
        $this->assertSame(DeliveryStatus::FAILED, $fresh?->delivery_status);
        $this->assertSame(SendFailure::UNKNOWN, $fresh->failure_code);
        $this->assertNull($recent->fresh()?->delivery_status);
    }

    public function test_quando_a_sessao_volta_a_working_a_fila_e_esvaziada(): void
    {
        $this->channel->update(['status' => ChannelStatus::STOPPED]);

        $this->statusEvent('WORKING');

        Queue::assertPushedOn('outbound', DrainOutboxJob::class, fn (DrainOutboxJob $job) => $job->channelId === $this->channel->id);
    }

    public function test_status_working_repetido_nao_agenda_de_novo(): void
    {
        $this->statusEvent('WORKING');

        Queue::assertNotPushed(DrainOutboxJob::class);
    }

    private function statusEvent(string $status): void
    {
        $event = WahaEvent::create([
            'waha_event_id' => 'evt_'.uniqid(),
            'channel_id' => $this->channel->id,
            'event' => 'session.status',
            'session' => 'main',
            'payload' => ['payload' => ['status' => $status]],
            'received_at' => now(),
        ]);

        (new HandleWahaEvent($event->id))->handle();
    }

    /** @return array<string, array{int, bool, DeliveryStatus, int}> segundos gastos no primeiro envio, se pede nova rodada, estado da segunda, envios feitos */
    public static function tempoGastoNoPrimeiroEnvio(): array
    {
        $limite = DrainOutbox::TIME_BUDGET_SECONDS;

        return [
            'no limite exato ainda envia o seguinte' => [$limite, false, DeliveryStatus::SENT, 2],
            'um segundo além do limite não começa outro' => [$limite + 1, true, DeliveryStatus::QUEUED, 1],
        ];
    }

    #[DataProvider('tempoGastoNoPrimeiroEnvio')]
    public function test_orcamento_de_tempo_vale_no_limite_exato_e_um_segundo_a_mais(int $segundos, bool $pedeNovaRodada, DeliveryStatus $segunda, int $envios): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-30 12:00:00'));
        $this->fakeWaha(function (Request $r, int $n) use ($segundos) {
            Carbon::setTestNow(now()->addSeconds($n === 1 ? $segundos : 0));

            return Http::response(['id' => "true_5516997524950@c.us_ID{$n}"], 201);
        });
        $first = $this->queued('primeira');
        $second = $this->queued('segunda');

        $this->assertSame($pedeNovaRodada, app(DrainOutbox::class)($this->channel));

        $this->assertSame(DeliveryStatus::SENT, $first->fresh()?->delivery_status);
        $this->assertSame($segunda, $second->fresh()?->delivery_status);
        $this->assertSame($envios, $this->sendTextCount());

        Carbon::setTestNow();
    }

    public function test_expirar_um_canal_deixa_as_vencidas_dos_outros_canais(): void
    {
        $outro = Channel::factory()->create(['waha_session' => 'outro']);
        $mine = $this->queued('velha daqui');
        $theirs = Message::factory()->for(Ticket::factory()->for($outro)->create())->create([
            'channel_id' => $outro->id,
            'delivery_status' => DeliveryStatus::QUEUED,
        ]);
        Message::query()->whereIn('id', [$mine->id, $theirs->id])->update(['created_at' => now()->subHours(DrainOutbox::EXPIRES_AFTER_HOURS + 1)]);

        app(DrainOutbox::class)->expire($this->channel);

        $this->assertSame(DeliveryStatus::FAILED, $mine->fresh()?->delivery_status);
        $this->assertSame(DeliveryStatus::QUEUED, $theirs->fresh()?->delivery_status);

        app(DrainOutbox::class)->expire();

        $this->assertSame(DeliveryStatus::FAILED, $theirs->fresh()?->delivery_status);
    }

    public function test_mensagem_de_24_horas_exatas_ainda_nao_expirou(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-30 12:00:00'));
        $limite = $this->queued('no limite');
        $passou = $this->queued('passou');
        Message::query()->whereKey($limite->id)->update(['created_at' => now()->subHours(DrainOutbox::EXPIRES_AFTER_HOURS)]);
        Message::query()->whereKey($passou->id)->update(['created_at' => now()->subHours(DrainOutbox::EXPIRES_AFTER_HOURS)->subSecond()]);

        app(DrainOutbox::class)->expire($this->channel);

        $this->assertSame(DeliveryStatus::QUEUED, $limite->fresh()?->delivery_status);
        $this->assertSame(DeliveryStatus::FAILED, $passou->fresh()?->delivery_status);

        Carbon::setTestNow();
    }

    public function test_expirar_mais_de_mil_vencidas_falha_todas_numa_passada(): void
    {
        $old = now()->subHours(DrainOutbox::EXPIRES_AFTER_HOURS + 1);
        $rows = collect(range(1, 1001))->map(fn (int $i) => [
            'ticket_id' => $this->ticket->id,
            'channel_id' => $this->channel->id,
            'contact_id' => $this->ticket->contact_id,
            'direction' => 'out',
            'type' => 'text',
            'body' => "m{$i}",
            'origin' => 'painel',
            'delivery_status' => DeliveryStatus::QUEUED->value,
            'sent_at' => $old,
            'created_at' => $old,
            'updated_at' => $old,
        ])->all();
        Message::insert($rows);

        app(DrainOutbox::class)->expire();

        $this->assertSame(0, Message::query()->where('delivery_status', DeliveryStatus::QUEUED->value)->count());
    }

    public function test_o_comando_expira_a_que_esperou_mais_de_24_horas(): void
    {
        $old = $this->queued('velha');
        Message::query()->whereKey($old->id)->update(['created_at' => now()->subHours(25)]);
        $this->channel->update(['status' => ChannelStatus::STOPPED]);

        $this->artisan('app:drain-outbox')->assertSuccessful();

        $this->assertSame(DeliveryStatus::FAILED, $old->fresh()?->delivery_status);
        $this->assertSame(SendFailure::EXPIRED, $old->fresh()->failure_code);
    }

    /** A sessão está WORKING mas o WAHA recusa: o job se reagenda no máximo `MAX_RETRIES` vezes e depois desiste. */
    public function test_reagenda_exatamente_max_retries_vezes_e_depois_desiste(): void
    {
        $this->fakeWaha(fn () => Http::response(['message' => 'Session status is not as expected'], 422));
        $this->queued('primeira');
        $job = new DrainOutboxJob($this->channel->id);

        foreach (range(1, DrainOutboxJob::MAX_RETRIES + 2) as $ignored) {
            Queue::releaseUniqueJobLocks();
            $job->handle(app(DrainOutbox::class));
        }

        Queue::assertPushed(DrainOutboxJob::class, DrainOutboxJob::MAX_RETRIES);
    }

    /** A contagem de reagendamentos vale cinco minutos: depois disso a sessão que ainda recusa ganha outra rodada inteira. */
    public function test_a_contagem_de_reagendamentos_vale_cinco_minutos(): void
    {
        config(['cache.default' => 'array']);
        $this->freezeTime();
        $this->fakeWaha(fn () => Http::response(['message' => 'Session status is not as expected'], 422));
        $this->queued('primeira');
        $key = 'outbox:retries:'.$this->channel->id;

        (new DrainOutboxJob($this->channel->id))->handle(app(DrainOutbox::class));
        $this->assertSame(1, Cache::get($key));

        $this->travel(299)->seconds();
        $this->assertSame(1, Cache::get($key));

        $this->travel(1)->seconds();
        $this->assertNull(Cache::get($key));
    }

    public function test_canal_que_nao_esta_mais_parado_zera_a_contagem_de_reagendamentos(): void
    {
        $this->fakeWaha(fn (Request $r, int $n) => Http::response(['id' => "true_5516997524950@c.us_ID{$n}"], 201));
        $key = 'outbox:retries:'.$this->channel->id;
        Cache::put($key, 3, now()->addMinutes(5));

        (new DrainOutboxJob($this->channel->id))->handle(app(DrainOutbox::class));

        $this->assertNull(Cache::get($key));
    }
}
