<?php

namespace Tests\Feature\AutoClose;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Services\AutoClose\AutoCloseCandidates;
use App\Settings\AutoCloseSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** O pré-filtro em SQL sozinho (o relógio e o comando só o veem depois dele). */
class AutoCloseCandidatesTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->connected()->create();
    }

    /** @param  array<string, mixed>  $attributes */
    private function overdue(array $attributes = []): Ticket
    {
        $ticket = Ticket::factory()->create($attributes + [
            'channel_id' => $this->channel->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
        ]);
        Message::factory()->create([
            'ticket_id' => $ticket->id,
            'direction' => MessageDirection::OUT,
            'origin' => MessageOrigin::PAINEL,
            'sent_at' => now()->subDays(3),
        ]);

        return $ticket;
    }

    /** @return array<int, int> */
    private function ids(): array
    {
        return (new AutoCloseCandidates)->ids(CarbonImmutable::now(), AutoCloseSettings::snapshot());
    }

    public function test_vencido_entra_e_o_marcado_nao_fecha_sozinho_fica_de_fora(): void
    {
        $free = $this->overdue();
        $this->overdue(['auto_close_paused_at' => now()->subDay()]);

        $this->assertSame([$free->id], $this->ids());
    }
}
