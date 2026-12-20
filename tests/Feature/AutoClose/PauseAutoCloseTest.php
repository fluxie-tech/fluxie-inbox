<?php

namespace Tests\Feature\AutoClose;

use App\Actions\Inbox\CloseTicket;
use App\Actions\Inbox\PauseAutoClose;
use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PauseAutoCloseTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
        ]);
    }

    public function test_ligar_grava_a_data_e_o_evento_com_o_ator(): void
    {
        $this->assertTrue((new PauseAutoClose)($this->ticket, $this->user, true));

        $this->assertNotNull($this->ticket->fresh()?->auto_close_paused_at);
        $this->assertNotNull($this->ticket->auto_close_paused_at, 'o ticket em mãos sai atualizado');
        $event = $this->ticket->events()->where('type', 'auto_close_paused')->sole();
        $this->assertSame($this->user->id, $event->actor_user_id);
    }

    public function test_ligar_de_novo_devolve_falso_e_nao_duplica_o_evento(): void
    {
        (new PauseAutoClose)($this->ticket, $this->user, true);

        $this->assertFalse((new PauseAutoClose)($this->ticket, $this->user, true));
        $this->assertSame(1, $this->ticket->events()->where('type', 'auto_close_paused')->count());
    }

    public function test_desligar_zera_a_data_e_grava_o_evento(): void
    {
        (new PauseAutoClose)($this->ticket, $this->user, true);

        $this->assertTrue((new PauseAutoClose)($this->ticket, $this->user, false));

        $this->assertNull($this->ticket->fresh()?->auto_close_paused_at);
        $this->assertSame(1, $this->ticket->events()->where('type', 'auto_close_resumed')->count());
        $this->assertFalse((new PauseAutoClose)($this->ticket, $this->user, false));
    }

    public function test_avisa_os_outros_paineis_so_quando_muda(): void
    {
        Event::fake([TicketUpdated::class]);

        (new PauseAutoClose)($this->ticket, $this->user, true);
        (new PauseAutoClose)($this->ticket, $this->user, true);
        (new PauseAutoClose)($this->ticket, $this->user, false);

        Event::assertDispatchedTimes(TicketUpdated::class, 2);
    }

    public function test_ticket_encerrado_devolve_falso_sem_gravar(): void
    {
        $this->ticket->forceFill(['status' => TicketStatus::ENCERRADO])->save();

        $this->assertFalse((new PauseAutoClose)($this->ticket, $this->user, true));

        $this->assertNull($this->ticket->fresh()?->auto_close_paused_at);
        $this->assertSame(0, $this->ticket->events()->where('type', 'auto_close_paused')->count());
    }

    public function test_encerrar_um_ticket_marcado_zera_a_marca(): void
    {
        (new PauseAutoClose)($this->ticket, $this->user, true);

        (new CloseTicket)($this->ticket, $this->user);

        $this->assertNull($this->ticket->fresh()?->auto_close_paused_at);
    }
}
