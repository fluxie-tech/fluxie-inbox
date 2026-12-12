<?php

namespace Tests\Feature\Inbox;

use App\Actions\Inbox\CloseTicket;
use App\Actions\Inbox\HandOverTicket;
use App\Actions\Inbox\TransferTicket;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** O retrato do estado anterior que transferir, reatribuir e encerrar gravam no evento, base do "Desfazer". */
class TicketEventBeforeTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function acoes(): array
    {
        return [
            'transferir para a fila' => ['transferir'],
            'entregar a uma pessoa em outro setor' => ['entregar_outro_setor'],
            'entregar no mesmo setor' => ['entregar_mesmo_setor'],
            'encerrar ticket que nao fecha sozinho' => ['encerrar'],
        ];
    }

    #[DataProvider('acoes')]
    public function test_o_evento_grava_o_retrato_do_ticket_de_antes(string $acao): void
    {
        $this->travelTo(now()->startOfSecond());
        $channel = Channel::factory()->create();
        $vendas = Sector::factory()->create();
        $financeiro = Sector::factory()->create();
        $owner = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $owner->sectors()->attach([$vendas->id, $financeiro->id]);
        $other = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $other->sectors()->attach([$vendas->id, $financeiro->id]);
        $pausedAt = now()->subHour();
        $ticket = Ticket::factory()->create([
            'channel_id' => $channel->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'sector_id' => $vendas->id,
            'assigned_user_id' => $owner->id,
            'auto_close_paused_at' => $acao === 'encerrar' ? $pausedAt : null,
        ]);
        $message = Message::factory()->create(['ticket_id' => $ticket->id]);

        match ($acao) {
            'transferir' => (new TransferTicket)($ticket, $owner, $financeiro),
            'entregar_outro_setor' => (new HandOverTicket)($ticket, $owner, $financeiro, $other),
            'entregar_mesmo_setor' => (new HandOverTicket)($ticket, $owner, null, $other),
            'encerrar' => (new CloseTicket)($ticket, $owner),
        };

        $type = match ($acao) {
            'entregar_mesmo_setor' => 'reassigned',
            'encerrar' => 'closed',
            default => 'transferred',
        };
        $expected = [
            'status' => 'em_atendimento',
            'sector_id' => $vendas->id,
            'assigned_user_id' => $owner->id,
            'last_message_id' => $message->id,
            ...($acao === 'encerrar' ? [
                'closed_at' => null,
                'closed_reason' => null,
                'close_reason_id' => null,
                'close_summary' => null,
                'auto_close_paused_at' => $pausedAt->toIso8601String(),
            ] : []),
        ];

        $this->assertSame($expected, $ticket->events()->where('type', $type)->sole()->payload['before']);
    }

    /** @return array<string, array{string}> */
    public static function acoesSemAtor(): array
    {
        return ['encerrar sem ator' => ['closed'], 'transferir sem ator' => ['transferred']];
    }

    #[DataProvider('acoesSemAtor')]
    public function test_acao_sem_ator_nao_grava_retrato_porque_nunca_se_desfaz(string $type): void
    {
        $ticket = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'status' => TicketStatus::EM_ATENDIMENTO]);
        Message::factory()->create(['ticket_id' => $ticket->id]);

        $type === 'closed'
            ? (new CloseTicket)($ticket, null)
            : (new TransferTicket)($ticket, null, Sector::factory()->create());

        $this->assertArrayNotHasKey('before', $ticket->events()->where('type', $type)->sole()->payload ?? []);
    }
}
