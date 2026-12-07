<?php

namespace Tests\Feature\Inbox;

use App\Enums\ChannelStatus;
use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Jobs\SendTicketMessageJob;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\ResendTicketMessage;
use App\Services\Inbox\SendFailure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class OutboxResendTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->me = User::factory()->create(['role' => UserRole::ATENDENTE]);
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
        $this->assertSame('safe', $this->service()->kind($other, User::factory()->create(['role' => UserRole::SUPERVISOR])));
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
            ->call('resend', $message->id, true)
            ->assertSet('notice', null);

        Queue::assertPushed(SendTicketMessageJob::class, 1);
    }

    public function test_mensagem_entrante_continua_com_o_aviso(): void
    {
        $message = Message::factory()->for($this->ticket)->create(['direction' => MessageDirection::IN, 'delivery_status' => null]);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->call('resend', $message->id, true)
            ->assertSet('notice', 'Esta mensagem não pode ser reenviada.');

        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    public function test_mensagem_de_origem_que_nao_e_do_painel_continua_com_o_aviso(): void
    {
        $message = $this->failed(SendFailure::EXPIRED, ['origin' => MessageOrigin::BOT, 'delivery_status' => DeliveryStatus::SENT]);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->call('resend', $message->id, true)
            ->assertSet('notice', 'Esta mensagem não pode ser reenviada.');

        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    public function test_mensagem_fora_da_regra_continua_com_o_aviso(): void
    {
        $message = $this->failed(SendFailure::EXPIRED, ['type' => 'media', 'media_path' => null]);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->call('resend', $message->id, true)
            ->assertSet('notice', 'Esta mensagem não pode ser reenviada.');

        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    public function test_tela_mostra_reenviar_com_confirmacao_so_para_o_que_pode_ter_saido(): void
    {
        $this->failed(SendFailure::UNKNOWN, ['body' => 'incerta']);
        $this->failed(SendFailure::EXPIRED, ['body' => 'expirada']);
        $this->failed(SendFailure::RATE_LIMIT, ['body' => 'limitada']);

        $screen = Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id);

        $html = $screen->html();
        // Dois botões "Reenviar" (botão próprio): o seguro e o que pede confirmação.
        $this->assertSame(2, substr_count($html, 'wire:click="$parent.$parent.resend('));
        $this->assertSame(1, substr_count($html, 'data-confirm="Esta mensagem pode já ter sido enviada'));

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(0, $xpath->query('//*[@data-bubble]//*[@data-flux-button]')->length, 'a bolha não usa flux:button');
        $this->assertSame(2, $xpath->query('//*[@data-bubble]//button[@type="button"][contains(concat(" ", @class, " "), " bubble-action ")][normalize-space()="Reenviar"]')->length);
    }

    public function test_reenviar_pela_tela_enfileira_e_recusa_sem_confirmacao_quando_precisa(): void
    {
        $unknown = $this->failed(SendFailure::UNKNOWN);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->call('resend', $unknown->id)
            ->assertSee('Confirme antes de reenviar');
        Queue::assertNotPushed(SendTicketMessageJob::class);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)->call('resend', $unknown->id, true);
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

    public function test_sem_faixa_quando_o_canal_esta_conectado(): void
    {
        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->assertDontSee('WhatsApp deste canal está desconectado');
    }
}
