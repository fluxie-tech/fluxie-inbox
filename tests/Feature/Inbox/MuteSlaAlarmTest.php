<?php

namespace Tests\Feature\Inbox;

use App\Actions\Inbox\MuteSlaAlarm;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Alerts\AlertRecipients;
use App\Services\Inbox\SlaClock;
use App\Settings\AutoCloseSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class MuteSlaAlarmTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
    }

    private function breached(array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => (Channel::query()->first() ?? Channel::factory()->create())->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->owner->id,
            'waiting_since' => now()->subHour(),
            'sla_warn_at' => now()->subMinutes(30),
            'sla_due_at' => now()->subMinutes(5),
        ], $override));
    }

    private function alarms(User $user): int
    {
        return app(AlertRecipients::class)->breachedFor($user)->count();
    }

    private function screen(Ticket $ticket): Testable
    {
        return Livewire::actingAs($this->owner)->test(Inbox::class)->call('select', $ticket->id);
    }

    public function test_silenciar_tira_o_ticket_da_faixa_para_todos(): void
    {
        $ticket = $this->breached();
        $this->assertSame(1, $this->alarms($this->supervisor));
        $this->assertSame(1, $this->alarms($this->owner));

        $this->assertTrue((new MuteSlaAlarm)($ticket, $this->owner, true));

        $this->assertSame(0, $this->alarms($this->supervisor));
        $this->assertSame(0, $this->alarms($this->owner));
        $this->assertSame($this->owner->id, $ticket->events()->where('type', 'sla_alarm_muted')->sole()->actor_user_id);
    }

    public function test_nao_silencia_antes_de_estourar(): void
    {
        $ticket = $this->breached(['sla_due_at' => now()->addHour(), 'sla_warn_at' => now()->addMinutes(30)]);

        $this->assertFalse((new MuteSlaAlarm)($ticket, $this->owner, true));
        $this->assertNull($ticket->fresh()?->sla_alarm_muted_at);
    }

    public function test_resposta_e_novo_estouro_fazem_o_alarme_voltar(): void
    {
        $sp = fn (string $time): CarbonImmutable => CarbonImmutable::parse("2026-10-30 {$time}", 'America/Sao_Paulo')->utc();
        $this->travelTo($sp('10:30'));
        $ticket = $this->breached(['waiting_since' => $sp('10:00'), 'sla_warn_at' => $sp('10:07:30'), 'sla_due_at' => $sp('10:10')]);
        (new MuteSlaAlarm)($ticket, $this->owner, true);
        $ticket->refresh();
        $this->assertTrue($ticket->isSlaAlarmMuted());

        $ticket->recordOutbound($sp('10:31'));
        $this->travelTo($sp('10:35'));
        $ticket->recordInbound($sp('10:35'));
        app(SlaClock::class)();
        $ticket->refresh();

        $this->assertNotNull($ticket->sla_due_at);
        $this->assertTrue($ticket->sla_due_at->gt($ticket->sla_alarm_muted_at));
        $this->assertFalse($ticket->isSlaAlarmMuted());
        $this->assertSame(0, $this->alarms($this->owner));

        $this->travelTo($ticket->sla_due_at->addMinute());
        app(SlaClock::class)();

        $this->assertSame(1, $this->alarms($this->owner));
    }

    public function test_religar_volta_o_alarme(): void
    {
        $ticket = $this->breached();
        (new MuteSlaAlarm)($ticket, $this->owner, true);

        Livewire::actingAs($this->owner)->test(Inbox::class)->call('select', $ticket->id)->call('toggleSlaAlarm', false);

        $this->assertSame(1, $this->alarms($this->owner));
        $this->assertSame(1, $ticket->events()->where('type', 'sla_alarm_unmuted')->count());
    }

    public function test_quem_nao_pode_encerrar_nao_silencia(): void
    {
        $sector = Sector::factory()->create();
        $ticket = $this->breached(['sector_id' => $sector->id]);
        $other = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $other->sectors()->attach($sector);

        Livewire::actingAs($other)->test(Inbox::class)->call('select', $ticket->id)->call('toggleSlaAlarm', true)->assertForbidden();

        $this->assertNull($ticket->fresh()?->sla_alarm_muted_at);
    }

    public function test_encerrado_nao_silencia(): void
    {
        $ticket = $this->breached(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()]);

        $this->assertFalse((new MuteSlaAlarm)($ticket, $this->owner, true));
        $this->assertNull($ticket->fresh()?->sla_alarm_muted_at);
    }

    public function test_pedido_de_tela_velha_avisa_sem_culpar_outra_pessoa(): void
    {
        $ticket = $this->breached(['sla_due_at' => now()->addHour()]);

        Livewire::actingAs($this->owner)->test(Inbox::class)->call('select', $ticket->id)->call('toggleSlaAlarm', true)
            ->assertSet('notice', 'O alarme deste ticket já mudou: alguém respondeu ou mexeu nele agora.');
    }

    public function test_menu_com_a_rotina_ligada_tem_os_dois_itens(): void
    {
        AutoCloseSettings::save(['enabled' => true]);

        $this->screen($this->breached())->assertSee('Não fecha sozinho')->assertSee('Silenciar alarme do SLA');
    }

    public function test_menu_com_a_rotina_desligada_tem_so_o_item_do_sla(): void
    {
        AutoCloseSettings::save(['enabled' => false]);

        $this->screen($this->breached())->assertSee('Silenciar alarme do SLA')->assertDontSee('Não fecha sozinho');
    }

    public function test_card_mostra_o_icone_e_texto_acessivel(): void
    {
        $ticket = $this->breached();
        (new MuteSlaAlarm)($ticket, $this->owner, true);

        Livewire::actingAs($this->owner)->test(Inbox::class)->assertSee('Alarme do SLA silenciado');
    }
}
