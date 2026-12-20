<?php

namespace Tests\Feature\Inbox;

use App\Enums\DeliveryStatus;
use App\Events\MessageStatusChanged;
use App\Jobs\HandleWahaEvent;
use App\Models\Channel;
use App\Models\Message;
use App\Models\MessageEdit;
use App\Models\Ticket;
use App\Models\WahaEvent;
use App\Services\Inbox\ApplyAck;
use App\Support\WaMessageId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_filter;
use function str_contains;
use function strtolower;
use function uniqid;

class ApplyAckTest extends TestCase
{
    use RefreshDatabase;

    private const WA_ID = 'true_5516997524950@c.us_ABC';

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
    }

    private function message(?DeliveryStatus $status = DeliveryStatus::SENT): Message
    {
        $ticket = Ticket::factory()->for($this->channel)->create();

        return Message::factory()->for($ticket)->create([
            'wa_message_id' => WaMessageId::key(self::WA_ID),
            'delivery_status' => $status,
        ]);
    }

    private function ack(int $code, string $id = self::WA_ID): WahaEvent
    {
        return WahaEvent::create([
            'waha_event_id' => 'evt_'.uniqid(),
            'channel_id' => $this->channel->id,
            'event' => 'message.ack',
            'session' => 'main',
            'payload' => ['payload' => ['id' => $id, 'ack' => $code]],
            'received_at' => now(),
        ]);
    }

    public function test_ack_2_marca_entregue_com_horario(): void
    {
        $message = $this->message();

        $this->assertTrue(app(ApplyAck::class)($this->ack(2)));

        $this->assertSame(DeliveryStatus::DELIVERED, $message->fresh()?->delivery_status);
        $this->assertNotNull($message->fresh()?->delivered_at);
        $this->assertNull($message->fresh()?->read_at);
    }

    /** @return array<string, array{int}> */
    public static function codigosDeLeitura(): array
    {
        return ['lido' => [3], 'reproduzido' => [4]];
    }

    #[DataProvider('codigosDeLeitura')]
    public function test_ack_3_e_4_marcam_lido(int $code): void
    {
        $message = $this->message();

        app(ApplyAck::class)($this->ack($code));

        $this->assertSame(DeliveryStatus::READ, $message->fresh()?->delivery_status);
        $this->assertNotNull($message->fresh()?->read_at);
    }

    public function test_ack_com_prefixo_de_chat_diferente_casa_pelo_id_da_mensagem(): void
    {
        $message = $this->message();
        $message->update(['wa_message_id' => '3EB0AABBCCDDEEFF0011']);

        $this->assertTrue(app(ApplyAck::class)($this->ack(3, 'true_16449842241553@lid_3EB0AABBCCDDEEFF0011')));

        $this->assertSame(DeliveryStatus::READ, $message->fresh()?->delivery_status);
    }

    public function test_ack_atrasado_nunca_rebaixa_o_estado(): void
    {
        $message = $this->message(DeliveryStatus::READ);

        app(ApplyAck::class)($this->ack(1));
        app(ApplyAck::class)($this->ack(2));

        $this->assertSame(DeliveryStatus::READ, $message->fresh()?->delivery_status);
    }

    /** @return array<string, array{int}> */
    public static function codigosIgnorados(): array
    {
        return ['pendente' => [0], 'desconhecido' => [99]];
    }

    #[DataProvider('codigosIgnorados')]
    public function test_ack_pendente_ou_desconhecido_e_ignorado(int $code): void
    {
        $message = $this->message();

        $this->assertTrue(app(ApplyAck::class)($this->ack($code)));

        $this->assertSame(DeliveryStatus::SENT, $message->fresh()?->delivery_status);
    }

    public function test_ack_le_a_mensagem_com_trava_de_linha_para_nao_rebaixar_em_paralelo(): void
    {
        $this->message();
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        app(ApplyAck::class)($this->ack(2));

        $this->assertNotEmpty(array_filter($queries, fn (string $sql) => str_contains(strtolower($sql), 'for update')));
    }

    public function test_ack_negativo_marca_falha_apenas_se_nada_melhor(): void
    {
        $sent = $this->message();
        app(ApplyAck::class)($this->ack(-1));
        $this->assertSame(DeliveryStatus::FAILED, $sent->fresh()?->delivery_status);

        $sent->update(['delivery_status' => DeliveryStatus::READ]);
        app(ApplyAck::class)($this->ack(-1));
        $this->assertSame(DeliveryStatus::READ, $sent->fresh()?->delivery_status);
    }

    public function test_ack_da_acao_de_edicao_vale_para_a_mensagem_editada(): void
    {
        $message = $this->message();
        MessageEdit::query()->create([
            'message_id' => $message->id,
            'previous_body' => 'texto antigo',
            'edited_at' => now(),
            'action_id' => WaMessageId::key('true_5516997524950@c.us_EDIT1'),
        ]);

        $this->assertTrue(app(ApplyAck::class)($this->ack(3, 'true_5516997524950@c.us_EDIT1')));

        $this->assertSame(DeliveryStatus::READ, $message->fresh()?->delivery_status);
        $this->assertNotNull($message->fresh()?->read_at);
    }

    public function test_ack_da_acao_de_edicao_de_outro_canal_nao_vale(): void
    {
        $outro = Channel::factory()->connected()->create(['waha_session' => 'outro']);
        $message = Message::factory()->for(Ticket::factory()->for($outro)->create())->create([
            'wa_message_id' => WaMessageId::key(self::WA_ID),
            'delivery_status' => DeliveryStatus::SENT,
        ]);
        MessageEdit::query()->create([
            'message_id' => $message->id,
            'previous_body' => 'texto antigo',
            'edited_at' => now(),
            'action_id' => WaMessageId::key('true_5516997524950@c.us_EDIT1'),
        ]);

        $this->assertFalse(app(ApplyAck::class)($this->ack(3, 'true_5516997524950@c.us_EDIT1')));

        $this->assertSame(DeliveryStatus::SENT, $message->fresh()?->delivery_status);
    }

    public function test_ack_da_acao_de_edicao_nao_rebaixa(): void
    {
        $message = $this->message(DeliveryStatus::READ);
        MessageEdit::query()->create([
            'message_id' => $message->id,
            'previous_body' => 'texto antigo',
            'edited_at' => now(),
            'action_id' => WaMessageId::key('true_5516997524950@c.us_EDIT1'),
        ]);

        $this->assertTrue(app(ApplyAck::class)($this->ack(2, 'true_5516997524950@c.us_EDIT1')));

        $this->assertSame(DeliveryStatus::READ, $message->fresh()?->delivery_status);
    }

    public function test_ack_sem_canal_ou_sem_id_e_ignorado(): void
    {
        $message = $this->message();

        $semCanal = $this->ack(2);
        $semCanal->update(['channel_id' => null]);
        $this->assertTrue(app(ApplyAck::class)($semCanal->fresh() ?? $semCanal));

        $semId = $this->ack(2);
        $semId->update(['payload' => ['payload' => ['ack' => 2]]]);
        $this->assertTrue(app(ApplyAck::class)($semId));

        $this->assertSame(DeliveryStatus::SENT, $message->fresh()?->delivery_status);
    }

    public function test_ack_sem_corpo_valido_e_ignorado(): void
    {
        $message = $this->message();

        foreach ([[], ['payload' => 'texto']] as $payload) {
            $event = $this->ack(2);
            $event->update(['payload' => $payload]);

            $this->assertTrue(app(ApplyAck::class)($event));
        }

        $this->assertSame(DeliveryStatus::SENT, $message->fresh()?->delivery_status);
    }

    public function test_ack_preserva_horarios_ja_gravados(): void
    {
        $message = $this->message(DeliveryStatus::DELIVERED);
        $message->update(['delivered_at' => '2026-01-01 10:00:00', 'read_at' => '2026-01-01 11:00:00']);

        app(ApplyAck::class)($this->ack(3));

        $this->assertSame('2026-01-01 10:00:00', $message->fresh()?->delivered_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-01-01 11:00:00', $message->fresh()?->read_at?->format('Y-m-d H:i:s'));
    }

    /** @return array<string, array{?DeliveryStatus, int, DeliveryStatus, bool}> estado atual, ack, estado final, se avisou a tela */
    public static function progressoDoEstado(): array
    {
        return [
            'sem estado recebe enviado' => [null, 1, DeliveryStatus::SENT, true],
            'sem estado recebe falha' => [null, -1, DeliveryStatus::FAILED, true],
            'na fila recebe enviado' => [DeliveryStatus::QUEUED, 1, DeliveryStatus::SENT, true],
            'enviado recebe falha' => [DeliveryStatus::SENT, -1, DeliveryStatus::FAILED, true],
            'entregue não vira falha' => [DeliveryStatus::DELIVERED, -1, DeliveryStatus::DELIVERED, false],
            'entregue repetido não avisa de novo' => [DeliveryStatus::DELIVERED, 2, DeliveryStatus::DELIVERED, false],
            'lido repetido não avisa de novo' => [DeliveryStatus::READ, 3, DeliveryStatus::READ, false],
        ];
    }

    #[DataProvider('progressoDoEstado')]
    public function test_ack_so_avanca_o_estado(?DeliveryStatus $atual, int $code, DeliveryStatus $final, bool $avisou): void
    {
        Event::fake([MessageStatusChanged::class]);
        $message = $this->message($atual);

        app(ApplyAck::class)($this->ack($code));

        $this->assertSame($final, $message->fresh()?->delivery_status);
        $avisou ? Event::assertDispatched(MessageStatusChanged::class) : Event::assertNotDispatched(MessageStatusChanged::class);
    }

    public function test_ack_de_mensagem_inexistente_devolve_false(): void
    {
        $this->assertFalse(app(ApplyAck::class)($this->ack(2, 'true_x@c.us_NOPE')));
    }

    public function test_job_reenfileira_quando_a_mensagem_ainda_nao_existe_e_descarta_na_sexta_tentativa(): void
    {
        $event = $this->ack(2, 'true_x@c.us_NOPE');

        $job = new class($event->id) extends HandleWahaEvent
        {
            public int $released = -1;

            public int $attempt = 1;

            public function attempts(): int
            {
                return $this->attempt;
            }

            public function release($delay = 0): void
            {
                $this->released = (int) $delay;
            }
        };

        $job->handle();
        $this->assertSame(5, $job->released);

        $job->released = -1;
        $job->attempt = 6;
        $job->handle();
        $this->assertSame(-1, $job->released);
    }
}
