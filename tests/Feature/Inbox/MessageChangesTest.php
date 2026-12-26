<?php

namespace Tests\Feature\Inbox;

use App\Enums\MessageDirection;
use App\Events\MessageStatusChanged;
use App\Jobs\HandleWahaEvent;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Message;
use App\Models\MessageEdit;
use App\Models\MessageReaction;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Models\WahaEvent;
use App\Services\Inbox\ApplyMessageChange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

use function uniqid;

/** Reação, edição e apagamento de uma mensagem que já existe: formatos conferidos nos DTOs do WAHA. */
class MessageChangesTest extends TestCase
{
    use RefreshDatabase;

    private const PEER = '5516997524950@c.us';

    private Channel $channel;

    private Ticket $ticket;

    private Message $target;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $this->ticket = Ticket::factory()->create(['channel_id' => $this->channel->id]);
        $this->target = Message::factory()->for($this->ticket)->create(['wa_message_id' => 'TARGET1', 'body' => 'Texto original']);
    }

    /** @param  array<string, mixed>  $payload */
    private function event(string $name, array $payload): WahaEvent
    {
        return WahaEvent::create([
            'waha_event_id' => 'evt_'.uniqid(),
            'channel_id' => $this->channel->id,
            'event' => $name,
            'session' => 'main',
            'payload' => ['event' => $name, 'session' => 'main', 'payload' => $payload],
            'received_at' => now(),
        ]);
    }

    private function reaction(string $text, bool $fromMe = false, string $messageId = 'true_'.self::PEER.'_TARGET1'): WahaEvent
    {
        return $this->event('message.reaction', [
            'id' => 'false_'.self::PEER.'_RX'.uniqid(), 'from' => self::PEER, 'fromMe' => $fromMe, 'timestamp' => now()->timestamp,
            'reaction' => ['text' => $text, 'messageId' => $messageId],
        ]);
    }

    public function test_reacao_cria_e_troca_a_do_mesmo_autor(): void
    {
        $apply = app(ApplyMessageChange::class);

        $this->assertTrue($apply->reaction($this->reaction('👍')));
        $this->assertTrue($apply->reaction($this->reaction('❤️')));

        $reaction = MessageReaction::query()->sole();
        $this->assertSame('❤️', $reaction->emoji);
        $this->assertSame('contact', $reaction->by);

        $apply->reaction($this->reaction('👍', true));
        $this->assertSame(['contact', 'me'], MessageReaction::query()->orderBy('by')->pluck('by')->all());
    }

    public function test_reacao_nao_mexe_na_conversa(): void
    {
        $before = [$this->ticket->fresh()?->getAttributes(), Message::query()->count(), TicketEvent::query()->count()];
        $this->travel(1)->hour();

        app(ApplyMessageChange::class)->reaction($this->reaction('👍'));

        $this->assertSame($before, [$this->ticket->fresh()?->getAttributes(), Message::query()->count(), TicketEvent::query()->count()]);
    }

    public function test_reacao_posta_e_retirada_avisam_a_tela_da_mensagem(): void
    {
        Event::fake([MessageStatusChanged::class]);
        $apply = app(ApplyMessageChange::class);

        $apply->reaction($this->reaction('👍'));
        Event::assertDispatchedTimes(MessageStatusChanged::class, 1);

        $this->assertTrue($apply->reaction($this->reaction('')));
        $this->assertSame(0, MessageReaction::query()->count());
        Event::assertDispatchedTimes(MessageStatusChanged::class, 2);
        Event::assertDispatched(MessageStatusChanged::class, fn (MessageStatusChanged $e): bool => $e->messageId === $this->target->id);
    }

    public function test_instante_da_reacao_vem_do_timestamp_so_quando_e_numero_positivo(): void
    {
        $apply = app(ApplyMessageChange::class);
        $at = function (mixed $timestamp) use ($apply): int {
            $payload = ['id' => 'false_'.self::PEER.'_RX'.uniqid(), 'from' => self::PEER, 'fromMe' => false, 'timestamp' => $timestamp, 'reaction' => ['text' => '👍', 'messageId' => 'true_'.self::PEER.'_TARGET1']];
            $apply->reaction($this->event('message.reaction', $payload));

            return MessageReaction::query()->sole()->reacted_at->getTimestamp();
        };

        $this->assertSame(1700000000, $at(1700000000));
        foreach ([0, 'abc'] as $invalid) {
            $this->assertEqualsWithDelta(now()->getTimestamp(), $at($invalid), 5, "timestamp {$invalid}");
        }
    }

    private function edit(string $body, string $suffix = 'ED'): WahaEvent
    {
        return $this->event('message.edited', ['id' => 'false_'.self::PEER.'_'.$suffix.uniqid(), 'from' => self::PEER, 'fromMe' => false, 'body' => $body, 'editedMessageId' => 'TARGET1', 'timestamp' => now()->timestamp]);
    }

    public function test_evento_de_edicao_antigo_repetido_nao_reverte_o_texto(): void
    {
        Event::fake([MessageStatusChanged::class]);
        $apply = app(ApplyMessageChange::class);
        $segunda = $this->edit('Segunda versao');
        $terceira = $this->edit('Terceira versao');
        $apply->edited($segunda);
        $apply->edited($terceira);

        $apply->edited($segunda);

        $this->assertSame('Terceira versao', $this->target->fresh()->body);
        $this->assertNotNull($this->target->fresh()->edited_at);
        Event::assertDispatchedTimes(MessageStatusChanged::class, 2);
        $this->assertSame(['Texto original', 'Segunda versao'], $this->target->fresh()->edits->pluck('previous_body')->all());
    }

    public function test_apagada_avisa_a_tela_e_guarda_o_primeiro_instante(): void
    {
        Event::fake([MessageStatusChanged::class]);
        $apply = app(ApplyMessageChange::class);
        $this->freezeSecond();

        $apply->revoked($this->event('message.revoked', ['revokedMessageId' => 'TARGET1']));
        $first = $this->target->fresh()->revoked_at;
        $this->travel(1)->hour();
        $apply->revoked($this->event('message.revoked', ['revokedMessageId' => 'TARGET1']));

        $this->assertSame('Texto original', $this->target->fresh()->body);
        $this->assertTrue($first->equalTo($this->target->fresh()->revoked_at));
        Event::assertDispatchedTimes(MessageStatusChanged::class, 2);
        Event::assertDispatched(MessageStatusChanged::class, fn (MessageStatusChanged $e): bool => $e->messageId === $this->target->id);
    }

    public function test_destino_ausente_pede_nova_tentativa(): void
    {
        $apply = app(ApplyMessageChange::class);

        $this->assertFalse($apply->reaction($this->reaction('👍', false, 'false_'.self::PEER.'_NOPE')));
        $this->assertFalse($apply->edited($this->event('message.edited', ['editedMessageId' => 'NOPE', 'body' => 'x'])));
        $this->assertFalse($apply->revoked($this->event('message.revoked', ['revokedMessageId' => 'NOPE'])));
        $this->assertSame(0, MessageReaction::query()->count());
    }

    public function test_payload_sem_o_que_precisamos_e_dado_como_resolvido_e_nao_muda_nada(): void
    {
        $apply = app(ApplyMessageChange::class);

        $this->assertTrue($apply->reaction($this->event('message.reaction', ['from' => self::PEER, 'reaction' => ['messageId' => 'true_'.self::PEER.'_TARGET1']])));
        $this->assertTrue($apply->edited($this->event('message.edited', ['editedMessageId' => 'TARGET1'])));
        $this->assertTrue($apply->revoked($this->event('message.revoked', ['from' => self::PEER])));
        $empty = $this->event('message.revoked', []);
        $empty->update(['payload' => ['event' => 'message.revoked']]);
        $this->assertTrue($apply->revoked($empty));

        $this->target->refresh();
        $this->assertSame(0, MessageReaction::query()->count());
        $this->assertSame('Texto original', $this->target->body);
        $this->assertNull($this->target->edited_at);
        $this->assertNull($this->target->revoked_at);
    }

    public function test_edicao_de_evento_sem_canal_pede_nova_tentativa_e_nao_edita(): void
    {
        $event = $this->event('message.edited', ['editedMessageId' => 'TARGET1', 'body' => 'Novo']);
        $event->update(['channel_id' => null]);

        $this->assertFalse(app(ApplyMessageChange::class)->edited($event));

        $this->assertSame('Texto original', $this->target->fresh()?->body);
        $this->assertSame(0, MessageEdit::query()->count());

        $revoked = $this->event('message.revoked', ['revokedMessageId' => 'TARGET1']);
        $revoked->update(['channel_id' => null]);

        $this->assertFalse(app(ApplyMessageChange::class)->revoked($revoked));
        $this->assertNull($this->target->fresh()?->revoked_at);
    }

    public function test_evento_de_grupo_nao_pede_nova_tentativa(): void
    {
        $group = '120363000000@g.us';
        $events = [
            $this->event('message.reaction', ['from' => $group, 'fromMe' => false, 'reaction' => ['text' => '👍', 'messageId' => 'false_'.$group.'_NOPE']]),
            $this->event('message.edited', ['from' => $group, 'editedMessageId' => 'NOPE', 'body' => 'x']),
            $this->event('message.revoked', ['after' => ['from' => $group], 'revokedMessageId' => 'NOPE']),
        ];

        foreach ($events as $event) {
            $job = new class($event->id) extends HandleWahaEvent
            {
                public int $released = -1;

                public function attempts(): int
                {
                    return 1;
                }

                public function release($delay = 0): void
                {
                    $this->released = (int) $delay;
                }
            };

            $job->handle();

            $this->assertSame(-1, $job->released, $event->event.' de grupo não deve voltar para a fila');
        }
    }

    public function test_job_roteia_os_tres_eventos(): void
    {
        (new HandleWahaEvent($this->reaction('👍')->id))->handle();
        (new HandleWahaEvent($this->event('message.edited', ['editedMessageId' => 'TARGET1', 'body' => 'Novo'])->id))->handle();
        (new HandleWahaEvent($this->event('message.revoked', ['revokedMessageId' => 'TARGET1'])->id))->handle();

        $this->target->refresh();
        $this->assertSame(1, MessageReaction::query()->count());
        $this->assertSame('Novo', $this->target->body);
        $this->assertNotNull($this->target->revoked_at);
    }

    public function test_mensagem_enviada_apagada_mostra_que_foi_no_celular(): void
    {
        $this->target->update(['revoked_at' => now(), 'direction' => MessageDirection::OUT]);

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(Transcript::class, ['ticketId' => $this->ticket->id])
            ->assertSee('Mensagem apagada no celular')
            ->assertDontSee('apagada pelo cliente')
            ->assertSee('Texto original');
    }

    public function test_tela_mostra_apagada_com_o_texto_editada_e_a_reacao(): void
    {
        app(ApplyMessageChange::class)->edited($this->edit('Texto corrigido'));
        $this->target->refresh()->update(['revoked_at' => now()]);
        MessageReaction::create(['message_id' => $this->target->id, 'by' => 'contact', 'emoji' => '👍', 'reacted_at' => now()]);

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(Transcript::class, ['ticketId' => $this->ticket->id])
            ->assertSee('Texto corrigido')
            ->assertSee('Texto original')
            ->assertSee('editada')
            ->assertSee('👍');
    }
}
