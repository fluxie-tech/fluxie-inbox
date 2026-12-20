<?php

namespace Tests\Feature\Inbox;

use App\Enums\ChannelStatus;
use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Jobs\SendTicketMessageJob;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\ResendTicketMessage;
use App\Services\Inbox\SendFailure;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_merge;
use function str_starts_with;
use function strip_tags;
use function substr_count;

class OutboxResendTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->me = User::factory()->create();
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function failed(?string $code, array $attributes = []): Message
    {
        return Message::factory()->for($this->ticket)->create(array_merge([
            'direction' => MessageDirection::OUT,
            'origin' => MessageOrigin::PAINEL,
            'author_user_id' => $this->me->id,
            'wa_message_id' => null,
            'delivery_status' => DeliveryStatus::FAILED,
            'failure_code' => $code,
            'failure_reason' => 'motivo',
        ], $attributes));
    }

    private function service(): ResendTicketMessage
    {
        return app(ResendTicketMessage::class);
    }

    public function test_regra_de_reenvio_por_tipo_de_falha(): void
    {
        $this->assertSame('safe', $this->service()->kind($this->failed(SendFailure::EXPIRED), $this->me));
        $this->assertSame('confirm', $this->service()->kind($this->failed(SendFailure::UNKNOWN), $this->me));
        $this->assertSame('confirm', $this->service()->kind($this->failed(SendFailure::REFUSED), $this->me));
        $this->assertSame('none', $this->service()->kind($this->failed(SendFailure::RATE_LIMIT), $this->me));
    }

    public function test_so_reenvia_o_que_o_painel_mandou_e_nao_saiu(): void
    {
        $this->assertSame('none', $this->service()->kind($this->failed(SendFailure::EXPIRED, ['wa_message_id' => 'JA']), $this->me));
        $this->assertSame('none', $this->service()->kind($this->failed(SendFailure::EXPIRED, ['delivery_status' => DeliveryStatus::SENT]), $this->me));
        $this->assertSame('none', $this->service()->kind($this->failed(SendFailure::EXPIRED, ['origin' => MessageOrigin::FORA_DO_PAINEL]), $this->me));
        $this->assertSame('none', $this->service()->kind($this->failed(SendFailure::EXPIRED, ['type' => 'media']), $this->me));
    }

    public function test_mensagem_de_outro_atendente_so_o_supervisor_reenvia(): void
    {
        $other = $this->failed(SendFailure::EXPIRED, ['author_user_id' => User::factory()->create()->id]);

        $this->assertSame('none', $this->service()->kind($other, $this->me));
        $this->assertSame('safe', $this->service()->kind($other, User::factory()->supervisor()->create()));
    }

    public function test_toque_perdido_para_outro_nao_envia_de_novo(): void
    {
        $message = $this->failed(SendFailure::EXPIRED);
        $raced = false;
        // O outro toque ganha a corrida: mexe na linha entre a leitura e a trava.
        DB::beforeExecuting(function (string $query, array $bindings, Connection $connection) use (&$raced, $message): void {
            if (! $raced && str_starts_with($query, 'update "messages"')) {
                $raced = true;
                $connection->table('messages')->where('id', $message->id)->update(['updated_at' => now()->addSecond()]);
            }
        });

        $this->assertSame(ResendTicketMessage::PENDING, ($this->service())($message, $this->me, false));

        $this->assertTrue($raced);
        $this->assertSame(DeliveryStatus::FAILED, $message->fresh()?->delivery_status);
        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    public function test_mensagem_lida_antes_de_um_toque_que_nao_a_tirou_da_falha_ainda_reenvia(): void
    {
        $message = $this->failed(SendFailure::EXPIRED);
        // Outro processo mexeu na linha (mesmo status) depois de a tela a ler: sem reler, a trava por updated_at falharia.
        DB::table('messages')->where('id', $message->id)->update(['updated_at' => now()->addSecond()]);

        $this->assertSame(ResendTicketMessage::SENT, ($this->service())($message, $this->me, false));

        Queue::assertPushed(SendTicketMessageJob::class);
    }

    public function test_falha_que_pede_confirmacao_nao_reenvia_sem_ela(): void
    {
        $message = $this->failed(SendFailure::UNKNOWN);

        $this->assertSame('confirm', ($this->service())($message, $this->me, false));

        $this->assertSame(DeliveryStatus::FAILED, $message->fresh()?->delivery_status);
        $this->assertNothingPushedExceptBroadcasts();
    }

    public function test_reenvio_confirmado_usa_a_mesma_linha_e_vai_para_a_fila_de_saida(): void
    {
        $message = $this->failed(SendFailure::UNKNOWN);

        $this->assertSame('sent', ($this->service())($message, $this->me, true));

        $fresh = $message->fresh();
        $this->assertNull($fresh?->delivery_status);
        $this->assertNull($fresh->failure_code);
        $this->assertNull($fresh->failure_reason);
        $this->assertSame(1, Message::query()->count());
        Queue::assertPushedOn('outbound', SendTicketMessageJob::class, fn ($job) => $job->messageId === $message->id);
    }

    public function test_dois_toques_enviam_uma_vez_so(): void
    {
        $message = $this->failed(SendFailure::EXPIRED);

        $this->assertSame('sent', ($this->service())($message, $this->me, true));
        $this->assertSame(ResendTicketMessage::PENDING, ($this->service())($message, $this->me, true));

        Queue::assertPushed(SendTicketMessageJob::class, 1);
    }

    public function test_segundo_toque_na_tela_nao_mostra_aviso(): void
    {
        $message = $this->failed(SendFailure::EXPIRED);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->call('resend', $message->id, true)
            ->assertDispatched('transcript-refresh')
            ->call('resend', $message->id, true)
            ->assertDispatched('transcript-refresh')
            ->assertSet('notice', null);

        Queue::assertPushed(SendTicketMessageJob::class, 1);
    }

    public static function naoReenviaveis(): array
    {
        return ['mensagem entrante' => ['entrante'], 'origem fora do painel' => ['fora do painel'], 'mídia sem arquivo' => ['mídia sem arquivo']];
    }

    #[DataProvider('naoReenviaveis')]
    public function test_mensagem_que_nao_pode_ser_reenviada_continua_com_o_aviso(string $case): void
    {
        $message = match ($case) {
            'entrante' => Message::factory()->for($this->ticket)->create(['direction' => MessageDirection::IN, 'delivery_status' => null]),
            'fora do painel' => $this->failed(SendFailure::EXPIRED, ['origin' => MessageOrigin::FORA_DO_PAINEL]),
            'mídia sem arquivo' => $this->failed(SendFailure::EXPIRED, ['type' => 'media', 'media_path' => null]),
        };

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->call('resend', $message->id, true)
            ->assertSet('notice', 'Esta mensagem não pode ser reenviada.')
            ->assertNotDispatched('transcript-refresh');

        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    public function test_tela_mostra_tentar_de_novo_so_para_o_que_pode_ter_saido(): void
    {
        $this->failed(SendFailure::UNKNOWN, ['body' => 'incerta']);
        $this->failed(SendFailure::EXPIRED, ['body' => 'expirada']);
        $this->failed(SendFailure::RATE_LIMIT, ['body' => 'limitada']);

        $screen = Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id);

        // Dois botões "Tentar de novo": o seguro e o que pede confirmação; a falha por limite não ganha botão.
        $this->assertSame(2, substr_count(strip_tags($screen->html()), 'Tentar de novo'));
    }

    public function test_reenviar_pela_tela_enfileira_e_recusa_sem_confirmacao_quando_precisa(): void
    {
        $unknown = $this->failed(SendFailure::UNKNOWN);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->call('resend', $unknown->id)
            ->assertSee('Confirme antes de tentar de novo')
            ->assertDispatched('resend-confirmation', messageId: $unknown->id)
            ->assertNotDispatched('transcript-refresh');
        Queue::assertNotPushed(SendTicketMessageJob::class);

        // O diálogo do navegador devolve o "sim" por este evento: aí sim enfileira.
        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)->dispatch('resend-confirmed', messageId: $unknown->id)->assertDispatched('transcript-refresh');
        Queue::assertPushedOn('outbound', SendTicketMessageJob::class);
    }

    public function test_falha_segura_reenvia_sem_pedir_confirmacao(): void
    {
        $expired = $this->failed(SendFailure::EXPIRED);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->call('resend', $expired->id)
            ->assertNotDispatched('resend-confirmation')
            ->assertDispatched('transcript-refresh');
        Queue::assertPushedOn('outbound', SendTicketMessageJob::class);
    }

    public function test_aguardando_conexao_aparece_na_bolha(): void
    {
        Message::factory()->for($this->ticket)->create([
            'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'delivery_status' => DeliveryStatus::QUEUED, 'wa_message_id' => null,
        ]);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->assertSee('Aguardando conexão')
            ->assertSee('sai sozinha quando a conexão voltar');
    }

    public function test_composer_nao_repete_o_aviso_do_canal_fora(): void
    {
        $this->ticket->channel()->firstOrFail()->update(['status' => ChannelStatus::STOPPED]);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->assertDontSee('WhatsApp deste canal está desconectado');
    }
}
