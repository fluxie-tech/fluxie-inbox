<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\ReplyClaim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReplyClaimTest extends TestCase
{
    use RefreshDatabase;

    private ?Channel $channel = null;

    private function ticketOf(?User $owner): Ticket
    {
        $this->channel ??= Channel::factory()->create();

        return Ticket::factory()->for($this->channel)->create(['status' => $owner === null ? TicketStatus::AGUARDANDO : TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $owner?->id]);
    }

    public function test_aviso_de_quem_ficou_com_a_conversa_usa_o_primeiro_nome_sem_espaco_na_frente(): void
    {
        $dono = User::factory()->create(['name' => '  Carlos Souza']);
        $ticket = $this->ticketOf($dono);

        $this->assertSame('Carlos assumiu esta conversa antes de você.', app(ReplyClaim::class)->lost(User::factory()->create(), $ticket));
        $this->assertSame('Conversa de Carlos. Assuma antes de responder.', app(ReplyClaim::class)->lost(User::factory()->admin()->create(), $ticket));
    }

    public function test_aviso_da_mesma_pessoa_em_outra_aba_e_de_conversa_sem_responsavel(): void
    {
        $eu = User::factory()->create();

        $this->assertSame('Você já assumiu esta conversa.', app(ReplyClaim::class)->lost($eu, $this->ticketOf($eu)));
        $this->assertSame('Esta conversa não está mais disponível para assumir.', app(ReplyClaim::class)->lost($eu, $this->ticketOf(null)));
    }
}
