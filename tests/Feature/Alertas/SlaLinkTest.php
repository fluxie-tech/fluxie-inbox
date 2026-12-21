<?php

namespace Tests\Feature\Alertas;

use App\Enums\TicketStatus;
use App\Livewire\Alerts\Bell;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function str_contains;

/** O alerta de SLA do sino leva à conversa estourada há mais tempo; o aviso de WhatsApp fora diz a quem não é admin o que fazer. */
class SlaLinkTest extends TestCase
{
    use RefreshDatabase;

    private function overdue(int $minutesLate): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => (Channel::query()->first() ?? Channel::factory()->create())->id, 'status' => TicketStatus::AGUARDANDO,
            'waiting_since' => now()->subHours(3), 'sla_due_at' => now()->subMinutes($minutesLate),
        ]);
    }

    public function test_atrasada_abre_a_conversa_estourada_ha_mais_tempo(): void
    {
        $this->overdue(10);
        $oldest = $this->overdue(90);

        Livewire::withQueryParams(['atrasada' => 1])->actingAs(User::factory()->admin()->create())->test(Inbox::class)
            ->assertSet('ticketId', $oldest->id);
    }

    public function test_atrasada_sem_conversa_estourada_nao_abre_nada(): void
    {
        Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'status' => TicketStatus::AGUARDANDO, 'waiting_since' => now(), 'sla_due_at' => now()->addHour()]);

        Livewire::withQueryParams(['atrasada' => 1])->actingAs(User::factory()->admin()->create())->test(Inbox::class)
            ->assertSet('ticketId', null);
    }

    public function test_alerta_de_sla_do_sino_leva_a_mais_atrasada(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(Bell::class)
            ->assertSeeHtml('href="'.route('inbox', ['atrasada' => 1]).'"')
            ->assertSee('Abrir a mais atrasada');
    }

    /** @return array<string, array{bool, bool}> */
    public static function papeis(): array
    {
        return ['admin: tem "Ver canais", sem o pedido' => [true, false], 'atendente: sem "Ver canais", com o pedido' => [false, true]];
    }

    #[DataProvider('papeis')]
    public function test_aviso_de_whatsapp_fora_orienta_quem_nao_e_admin(bool $admin, bool $asks): void
    {
        $this->actingAs($admin ? User::factory()->admin()->create() : User::factory()->create());
        $html = Blade::render('<x-alert-toast />');

        $this->assertSame($asks, str_contains($html, 'Avise o administrador'));
        $this->assertSame($admin, str_contains($html, 'Ver canais'));
    }
}
