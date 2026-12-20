<?php

namespace Tests\Feature\Inbox;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\ConcurrentReply;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConcurrentReplyTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    private int $anchor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create(['name' => 'Eu Mesmo']);
        $this->ticket = Ticket::factory()->create();
        $this->anchor = $this->message(['direction' => MessageDirection::IN])->id;
    }

    /** @param  array<string, mixed>  $attributes */
    private function message(array $attributes): Message
    {
        return Message::factory()->create(['ticket_id' => $this->ticket->id, ...$attributes]);
    }

    private function question(?int $anchor): ?string
    {
        return app(ConcurrentReply::class)->question($this->ticket, $this->me, $anchor);
    }

    public function test_sem_ancora_nao_pergunta(): void
    {
        $this->message(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => User::factory()->create()->id]);

        $this->assertNull($this->question(null));
    }

    public function test_colega_do_painel_depois_da_ancora_pergunta_com_o_primeiro_nome(): void
    {
        $colega = User::factory()->create(['name' => 'Maria da Silva']);
        $this->message(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $colega->id]);

        $this->assertSame('Maria respondeu enquanto você escrevia. Enviar mesmo assim?', $this->question($this->anchor));
    }

    public function test_nome_com_espaco_na_frente_ainda_usa_o_primeiro_nome(): void
    {
        $colega = User::factory()->create(['name' => '  Maria da Silva']);
        $this->message(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $colega->id]);

        $this->assertSame('Maria respondeu enquanto você escrevia. Enviar mesmo assim?', $this->question($this->anchor));
    }

    public function test_resposta_do_painel_de_autor_apagado_tambem_pergunta(): void
    {
        $this->message(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => null]);

        $this->assertSame('Outra pessoa respondeu enquanto você escrevia. Enviar mesmo assim?', $this->question($this->anchor));
    }

    public function test_resposta_pelo_celular_pergunta_com_texto_generico(): void
    {
        $this->message(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::FORA_DO_PAINEL]);

        $this->assertSame('Chegou uma resposta pelo celular enquanto você escrevia. Enviar mesmo assim?', $this->question($this->anchor));
    }

    public function test_nao_conta_o_proprio_usuario_nem_outra_aba_dele(): void
    {
        $this->message(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $this->me->id]);

        $this->assertNull($this->question($this->anchor));
    }

    public function test_nao_conta_bot_resposta_automatica_nem_mensagem_do_encerramento_automatico(): void
    {
        $this->message(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::BOT, 'auto_reply' => true]);
        $this->message(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => User::factory()->create()->id, 'auto_reply' => true]);

        $this->assertNull($this->question($this->anchor));
    }

    public function test_nao_conta_mensagem_do_cliente_nem_a_que_ja_estava_na_tela(): void
    {
        $colega = User::factory()->create();
        $visible = $this->message(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $colega->id]);
        $this->message(['direction' => MessageDirection::IN]);

        $this->assertNull($this->question($visible->id + 1));
    }

    public function test_nao_conta_resposta_de_outro_ticket(): void
    {
        $other = Ticket::factory()->create(['channel_id' => $this->ticket->channel_id, 'contact_id' => $this->ticket->contact_id, 'status' => TicketStatus::ENCERRADO]);
        Message::factory()->create(['ticket_id' => $other->id, 'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::FORA_DO_PAINEL]);

        $this->assertNull($this->question($this->anchor));
    }
}
