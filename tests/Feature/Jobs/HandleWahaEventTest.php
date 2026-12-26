<?php

namespace Tests\Feature\Jobs;

use App\Enums\ChannelStatus;
use App\Jobs\HandleWahaEvent;
use App\Models\Channel;
use App\Models\Message;
use App\Models\WahaEvent;
use App\Services\Inbox\ApplyAck;
use App\Services\Inbox\ApplyMessageChange;
use App\Services\Waha\WahaRequestException;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function str_ends_with;

class HandleWahaEventTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_da_sessao_atualiza_o_canal(): void
    {
        $channel = Channel::factory()->create([
            'waha_session' => 'main',
            'status' => ChannelStatus::STARTING,
        ]);
        $event = WahaEvent::create([
            'waha_event_id' => 'evt_01',
            'channel_id' => $channel->id,
            'event' => 'session.status',
            'session' => 'main',
            'payload' => ['payload' => ['status' => 'WORKING']],
            'received_at' => now(),
        ]);

        (new HandleWahaEvent($event->id))->handle();

        $this->assertSame(ChannelStatus::WORKING, $channel->fresh()->status);
        $this->assertNotNull($channel->fresh()->last_event_at);
    }

    private function statusAt(Channel $channel, string $status, ?int $ms, string $id, int $receivedMs = 1_796_412_561_000): void
    {
        $payload = ['payload' => ['status' => $status]];

        if ($ms !== null) {
            $payload['timestamp'] = $ms;
        }

        $event = WahaEvent::create([
            'waha_event_id' => $id,
            'channel_id' => $channel->id,
            'event' => 'session.status',
            'session' => $channel->waha_session,
            'payload' => $payload,
            'received_at' => Carbon::createFromTimestampMs($receivedMs),
        ]);

        (new HandleWahaEvent($event->id))->handle();
    }

    public function test_status_atrasado_em_menos_de_um_segundo_nao_sobrescreve(): void
    {
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::STARTING]);

        $this->statusAt($channel, 'WORKING', 1_796_412_560_900, 'evt_a');
        $this->statusAt($channel, 'STARTING', 1_796_412_560_100, 'evt_b');

        $this->assertSame(ChannelStatus::WORKING, $channel->fresh()->status);

        // Gerado no mesmo milissegundo do último aplicado: não é passado, aplica.
        $this->statusAt($channel, 'STOPPED', 1_796_412_560_900, 'evt_c');

        $this->assertSame(ChannelStatus::STOPPED, $channel->fresh()->status);
    }

    public function test_status_sem_timestamp_aplica_mesmo_com_marca_guardada(): void
    {
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::WORKING]);
        $channel->forceFill(['status_event_ms' => 1_796_412_560_709])->save();

        $this->statusAt($channel, 'STARTING', null, 'evt_a');

        $this->assertSame(ChannelStatus::STARTING, $channel->fresh()->status);
    }

    public function test_canal_inativo_com_working_atrasado_nao_chama_o_waha(): void
    {
        Http::fake();
        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::STOPPED, 'active' => false]);
        $channel->forceFill(['status_event_ms' => 1_796_412_560_709])->save();

        $this->statusAt($channel, 'WORKING', 1_796_412_559_617, 'evt_a');

        Http::assertNothingSent();
        $this->assertSame(ChannelStatus::STOPPED, $channel->fresh()->status);
        $this->assertNull($channel->fresh()->last_event_at);
    }

    public function test_timestamp_em_segundos_aplica_e_nao_vira_marca(): void
    {
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::WORKING]);
        $channel->forceFill(['status_event_ms' => 1_796_412_560_709])->save();

        $this->statusAt($channel, 'STARTING', 1_796_412_570, 'evt_a');

        $this->assertSame(ChannelStatus::STARTING, $channel->fresh()->status);
        $this->assertSame(1_796_412_560_709, $channel->fresh()->status_event_ms);
    }

    public function test_timestamp_no_futuro_aplica_sem_gravar_e_nao_deixa_o_canal_surdo(): void
    {
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::STOPPED]);
        $channel->forceFill(['status_event_ms' => 1_796_412_560_709])->save();

        $this->statusAt($channel, 'STARTING', 1_796_412_561_000 + 3_600_000, 'evt_a');

        $this->assertSame(ChannelStatus::STARTING, $channel->fresh()->status);
        $this->assertSame(1_796_412_560_709, $channel->fresh()->status_event_ms);

        $this->statusAt($channel, 'WORKING', 1_796_412_560_800, 'evt_b');

        $this->assertSame(ChannelStatus::WORKING, $channel->fresh()->status);
    }

    /** @return array{Channel, WahaEvent} */
    private function inactiveChannelEvent(string $status): array
    {
        $channel = Channel::factory()->create(['waha_session' => 'main'.$status, 'status' => ChannelStatus::STOPPED, 'active' => false]);
        $event = WahaEvent::create([
            'waha_event_id' => 'evt_'.$status,
            'channel_id' => $channel->id,
            'event' => 'session.status',
            'session' => 'main'.$status,
            'payload' => ['payload' => ['status' => $status]],
            'received_at' => now(),
        ]);

        return [$channel, $event];
    }

    public function test_canal_desativado_que_volta_no_waha_e_apagado_de_novo(): void
    {
        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        Http::fake(['*' => Http::response([], 200)]);

        foreach (['SCAN_QR_CODE', 'WORKING'] as $status) {
            [$channel, $event] = $this->inactiveChannelEvent($status);

            (new HandleWahaEvent($event->id))->handle();

            $this->assertSame(ChannelStatus::STOPPED, $channel->fresh()->status);
        }

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/api/sessions/mainWORKING'));
    }

    public function test_canal_reativado_entre_a_leitura_e_a_decisao_nao_e_apagado(): void
    {
        Http::fake();
        [$channel, $event] = $this->inactiveChannelEvent('WORKING');

        // Simula o "Reativar" do dono logo depois que o job carregou o canal (ainda inativo na memória).
        Channel::retrieved(function (Channel $carregado) use ($channel) {
            Channel::query()->whereKey($channel->id)->update(['active' => true]);
        });

        (new HandleWahaEvent($event->id))->handle();

        Http::assertNothingSent();
        $this->assertSame(ChannelStatus::WORKING, $channel->fresh()->status);
    }

    public function test_falha_do_waha_ao_apagar_a_sessao_relanca_para_a_fila_tentar_de_novo(): void
    {
        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        Http::fake(['*' => Http::response([], 500)]);
        [, $event] = $this->inactiveChannelEvent('SCAN_QR_CODE');

        $this->expectException(WahaRequestException::class);

        (new HandleWahaEvent($event->id))->handle();
    }

    public function test_canal_desativado_que_recebe_stopped_nao_chama_o_waha(): void
    {
        Http::fake();
        [$channel, $event] = $this->inactiveChannelEvent('STOPPED');

        (new HandleWahaEvent($event->id))->handle();

        $this->assertSame(ChannelStatus::STOPPED, $channel->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_status_com_me_grava_o_numero_do_canal(): void
    {
        $channel = Channel::factory()->create(['waha_session' => 'main', 'status' => ChannelStatus::STARTING, 'phone' => null]);
        $event = WahaEvent::create([
            'waha_event_id' => 'evt_me',
            'channel_id' => $channel->id,
            'event' => 'session.status',
            'session' => 'main',
            'payload' => ['me' => ['id' => '5516999990001@c.us', 'pushName' => 'Fluxie'], 'payload' => ['status' => 'WORKING']],
            'received_at' => now(),
        ]);

        (new HandleWahaEvent($event->id))->handle();

        $this->assertSame('5516999990001', $channel->fresh()->phone);
    }

    public function test_evento_message_waiting_de_visualizacao_unica_entra_pelo_job(): void
    {
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $event = WahaEvent::create([
            'waha_event_id' => 'evt_wait',
            'channel_id' => $channel->id,
            'event' => 'message.waiting',
            'session' => 'main',
            'payload' => ['payload' => ['id' => 'false_5516997524950@c.us_W', 'from' => '5516997524950@c.us', 'fromMe' => false, 'timestamp' => 1_793_000_000, '_data' => ['Info' => ['PushName' => 'Maria'], 'IsViewOnce' => true]]],
            'received_at' => now(),
        ]);

        (new HandleWahaEvent($event->id))->handle();

        $this->assertSame('view_once', Message::query()->sole()->type);
    }

    public function test_evento_de_mensagem_vira_mensagem_no_inbox(): void
    {
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $event = WahaEvent::create([
            'waha_event_id' => 'evt_msg',
            'channel_id' => $channel->id,
            'event' => 'message',
            'session' => 'main',
            'payload' => ['payload' => [
                'id' => 'false_5516997524950@c.us_ABC',
                'from' => '5516997524950@c.us',
                'fromMe' => false,
                'body' => 'Oi',
                'timestamp' => 1_793_000_000,
            ]],
            'received_at' => now(),
        ]);

        (new HandleWahaEvent($event->id))->handle();

        $this->assertSame('Oi', Message::query()->sole()->body);
        $this->assertSame(ChannelStatus::WORKING, $channel->fresh()->status);
    }

    public function test_evento_sem_canal_acha_o_canal_pela_sessao(): void
    {
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $event = WahaEvent::create([
            'waha_event_id' => 'evt_sem_canal',
            'channel_id' => null,
            'event' => 'message',
            'session' => 'main',
            'payload' => ['payload' => ['id' => 'false_5516997524950@c.us_SC', 'from' => '5516997524950@c.us', 'fromMe' => false, 'body' => 'Oi', 'timestamp' => 1_793_000_000]],
            'received_at' => now(),
        ]);

        (new HandleWahaEvent($event->id))->handle();

        $this->assertSame($channel->id, $event->fresh()->channel_id);
        $this->assertSame(1, Message::query()->count());
    }

    public function test_sessao_desconhecida_avisa_no_log_uma_vez_por_hora_e_nao_a_cada_evento(): void
    {
        Log::spy();
        Cache::forget('waha:sessao-sem-canal:nao-existe');
        Cache::forget('waha:sessao-sem-canal:outra');
        $ids = [];

        foreach (['evt_orfao_1' => 'nao-existe', 'evt_orfao_2' => 'nao-existe', 'evt_orfao_3' => 'outra'] as $waId => $session) {
            $ids[] = WahaEvent::create([
                'waha_event_id' => $waId,
                'channel_id' => null,
                'event' => 'message.any',
                'session' => $session,
                'payload' => [],
                'received_at' => now(),
            ])->id;
        }

        foreach ($ids as $id) {
            (new HandleWahaEvent($id))->handle();
        }

        Log::shouldHaveReceived('warning')->twice();
        $this->assertSame(0, Message::query()->count());
    }

    public function test_status_desconhecido_e_evento_sem_canal_sao_ignorados(): void
    {
        $channel = Channel::factory()->create([
            'waha_session' => 'main',
            'status' => ChannelStatus::WORKING,
        ]);
        $unknown = WahaEvent::create([
            'waha_event_id' => 'evt_02',
            'channel_id' => $channel->id,
            'event' => 'session.status',
            'session' => 'main',
            'payload' => ['payload' => ['status' => 'ALGO_NOVO']],
            'received_at' => now(),
        ]);
        $orphan = WahaEvent::create([
            'waha_event_id' => 'evt_03',
            'channel_id' => null,
            'event' => 'session.status',
            'session' => 'sumiu',
            'payload' => [],
            'received_at' => now(),
        ]);

        $newEvent = WahaEvent::create([
            'waha_event_id' => 'evt_04',
            'channel_id' => $channel->id,
            'event' => 'evento.que.o.waha.inventou',
            'session' => 'main',
            'payload' => ['payload' => ['status' => 'STOPPED']],
            'received_at' => now(),
        ]);

        (new HandleWahaEvent($unknown->id))->handle();
        (new HandleWahaEvent($orphan->id))->handle();
        (new HandleWahaEvent($newEvent->id))->handle();

        $this->assertSame(ChannelStatus::WORKING, $channel->fresh()->status);
    }

    /** O evento foi purgado entre o webhook e o job: nada a fazer, sem erro e sem aviso de canal. */
    public function test_evento_que_nao_existe_mais_nao_faz_nada(): void
    {
        Log::spy();

        (new HandleWahaEvent(999_999))->handle();

        Log::shouldNotHaveReceived('warning');
        $this->assertSame(0, Message::query()->count());
    }

    /** @return array<string, array{string}> */
    public static function eventosQuePodemChegarAntesDaMensagem(): array
    {
        return ['ack' => ['message.ack'], 'reação' => ['message.reaction'], 'edição' => ['message.edited'], 'apagamento' => ['message.revoked']];
    }

    private function eventoSemMensagem(string $tipo): WahaEvent
    {
        Channel::factory()->connected()->create(['waha_session' => 'main']);

        return WahaEvent::create([
            'waha_event_id' => 'evt_tardio',
            'channel_id' => null,
            'event' => $tipo,
            'session' => 'main',
            'payload' => ['payload' => ['id' => 'true_5516997524950@c.us_NAOEXISTE', 'ack' => 3]],
            'received_at' => now(),
        ]);
    }

    private function simulaTentativa(HandleWahaEvent $job, int $attempt, ?int $releaseSeconds): void
    {
        $queueJob = Mockery::mock(QueueJob::class);
        $queueJob->shouldReceive('attempts')->andReturn($attempt);

        if ($releaseSeconds === null) {
            $queueJob->shouldNotReceive('release');
        } else {
            $queueJob->shouldReceive('release')->once()->with($releaseSeconds);
        }

        $job->setJob($queueJob);
        $job->handle();
    }

    #[DataProvider('eventosQuePodemChegarAntesDaMensagem')]
    public function test_evento_antes_da_mensagem_volta_para_a_fila_em_5_segundos(string $tipo): void
    {
        Log::spy();
        $event = $this->eventoSemMensagem($tipo);
        $this->mock(ApplyAck::class)->shouldReceive('__invoke')->andReturn(false);
        $this->mock(ApplyMessageChange::class, function ($mock): void {
            $mock->shouldReceive('reaction', 'edited', 'revoked')->andReturn(false);
        });

        $this->simulaTentativa(new HandleWahaEvent($event->id), 5, 5);

        Log::shouldNotHaveReceived('warning');
    }

    public function test_evento_antes_da_mensagem_na_ultima_tentativa_e_descartado_com_o_id_no_log(): void
    {
        Log::spy();
        $event = $this->eventoSemMensagem('message.ack');
        $this->mock(ApplyAck::class)->shouldReceive('__invoke')->andReturn(false);

        $this->simulaTentativa(new HandleWahaEvent($event->id), 6, null);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === ['event' => 'evt_tardio']);
    }

    public function test_evento_ja_aplicado_nao_volta_para_a_fila_nem_avisa(): void
    {
        Log::spy();
        $event = $this->eventoSemMensagem('message.ack');
        $this->mock(ApplyAck::class)->shouldReceive('__invoke')->andReturn(true);

        $this->simulaTentativa(new HandleWahaEvent($event->id), 1, null);

        Log::shouldNotHaveReceived('warning');
    }
}
