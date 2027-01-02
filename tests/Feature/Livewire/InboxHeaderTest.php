<?php

namespace Tests\Feature\Livewire;

use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Ações do cabeçalho da conversa: marcar "Não fecha sozinho", trava do ticket aberto e corridas. */
class InboxHeaderTest extends TestCase
{
    use RefreshDatabase;

    private function lockTicket(User $owner, array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => (Channel::query()->first() ?? Channel::factory()->create())->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $owner->id,
        ], $override));
    }

    public function test_responsavel_marca_e_desmarca_nao_fecha_sozinho(): void
    {
        $agent = User::factory()->create();
        $ticket = $this->lockTicket($agent);
        $component = Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id);

        $component->call('toggleAutoClosePause', true);
        $this->assertNotNull($ticket->fresh()->auto_close_paused_at);
        $this->assertSame(1, $ticket->events()->where('type', 'auto_close_paused')->count());

        $component->call('toggleAutoClosePause', false);
        $this->assertNull($ticket->fresh()->auto_close_paused_at);
    }

    /** @return array<string, array{TicketStatus, bool, string}> o estado, se tem responsável e o selo do topo */
    public static function selos(): array
    {
        return [
            'na fila do setor' => [TicketStatus::AGUARDANDO, false, 'Para assumir'],
            'em atendimento' => [TicketStatus::EM_ATENDIMENTO, true, 'Em atendimento'],
            'aberta pelo celular, sem responsável' => [TicketStatus::EM_ATENDIMENTO, false, 'Para assumir'],
            'aguardando com responsável (nenhum caminho grava hoje)' => [TicketStatus::AGUARDANDO, true, 'Em atendimento'],
            'na automação' => [TicketStatus::PENDENTE, false, 'Na automação'],
            'encerrada, com responsável' => [TicketStatus::ENCERRADO, true, 'Encerrada'],
            'encerrada, sem responsável' => [TicketStatus::ENCERRADO, false, 'Encerrada'],
        ];
    }

    /** O selo do topo concorda com o card da Fila: quem decide entre "Para assumir" e "Em atendimento" é o responsável. */
    #[DataProvider('selos')]
    public function test_selo_do_topo_segue_o_responsavel(TicketStatus $status, bool $owned, string $expected): void
    {
        $admin = User::factory()->admin()->create();
        $ticket = $this->lockTicket($admin, ['status' => $status, 'closed_at' => $status === TicketStatus::ENCERRADO ? now() : null, ...($owned ? [] : ['assigned_user_id' => null])]);

        $html = Livewire::actingAs($admin)->test(Inbox::class)->call('select', $ticket->id)->html();

        $this->assertSame(1, preg_match('/data-testid="header-status".*?<\/span>\s*([^<]+?)\s*<\/span>/s', $html, $badge));
        $this->assertSame($expected, $badge[1]);
    }

    public function test_ticket_aberto_nao_muda_por_fora(): void
    {
        $a = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'contact_id' => Contact::factory()->create()->id, 'status' => TicketStatus::AGUARDANDO]);
        $b = Ticket::factory()->create(['channel_id' => $a->channel_id, 'contact_id' => Contact::factory()->create()->id, 'status' => TicketStatus::AGUARDANDO]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::actingAs(User::factory()->admin()->create())->test(Inbox::class)->call('select', $a->id)->set('ticketId', $b->id);
    }

    public function test_quem_nao_e_o_responsavel_nao_marca_o_ticket(): void
    {
        $sector = Sector::factory()->create();
        $ticket = $this->lockTicket(User::factory()->create(), ['sector_id' => $sector->id]);
        $other = User::factory()->create();
        $other->sectors()->attach($sector);

        Livewire::actingAs($other)->test(Inbox::class)->call('select', $ticket->id)->call('toggleAutoClosePause', true)->assertForbidden();

        $this->assertNull($ticket->fresh()->auto_close_paused_at);
    }

    public function test_tela_velha_pedindo_o_estado_que_ja_vale_nao_desfaz_a_marca_e_recebe_o_aviso(): void
    {
        $agent = User::factory()->create();
        $ticket = $this->lockTicket($agent);
        $first = Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id);
        $stale = Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id);

        $first->call('toggleAutoClosePause', true);
        $stale->call('toggleAutoClosePause', true)->assertSet('notice', 'Outra pessoa já tinha mudado esta opção.');

        $this->assertNotNull($ticket->fresh()->auto_close_paused_at);
        $this->assertSame(1, $ticket->events()->where('type', 'auto_close_paused')->count());
    }

    public function test_ticket_encerrado_no_meio_mostra_o_aviso_de_encerrado_e_nao_o_403(): void
    {
        $agent = User::factory()->create();
        $ticket = $this->lockTicket($agent);
        $component = Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id);
        $ticket->forceFill(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()])->save();

        $component->call('toggleAutoClosePause', true)
            ->assertOk()
            ->assertSet('notice', 'Esta conversa já foi encerrada por outra pessoa.');

        $this->assertNull($ticket->fresh()->auto_close_paused_at);
    }

    public function test_mensagem_que_nao_muda_o_cabecalho_nao_redesenha_a_conversa(): void
    {
        $agent = User::factory()->create();
        $ticket = $this->lockTicket($agent, ['waiting_since' => now()->subMinutes(5), 'last_inbound_at' => now()->subMinutes(5)]);
        $component = Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id);

        $this->travel(1)->minutes();
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::IN]);
        $ticket->forceFill(['last_inbound_at' => now(), 'agent_seen_at' => now()])->save();

        $component->call('ticketUpdated')->assertRenderSkipped();
    }

    /** @return array<string, array{callable(Ticket): mixed, string}> */
    public static function mudancasPorFora(): array
    {
        return [
            'responsável' => [fn (Ticket $t) => $t->forceFill(['assigned_user_id' => User::factory()->create(['name' => 'Zuleica Nova'])->id])->save(), 'Zuleica Nova'],
            'setor' => [fn (Ticket $t) => $t->forceFill(['sector_id' => Sector::factory()->create(['name' => 'Setor Novo'])->id])->save(), 'Setor Novo'],
            'nome do contato' => [fn (Ticket $t) => $t->contact->forceFill(['name' => 'Nome Novo'])->save(), 'Nome Novo'],
            'canal' => [fn (Ticket $t) => $t->channel->forceFill(['name' => 'Canal Novo'])->save(), 'Canal Novo'],
            'SLA que venceu com o passar da hora, sem nada gravado' => [fn (Ticket $t) => now()->setTestNow(now()->addHour()), 'Atrasada'],
        ];
    }

    /** @param  callable(Ticket): mixed  $muda */
    #[DataProvider('mudancasPorFora')]
    public function test_o_que_a_conversa_mostra_e_muda_por_fora_redesenha(callable $muda, string $aparece): void
    {
        $supervisor = User::factory()->admin()->create();
        $ticket = $this->lockTicket(User::factory()->create(), ['waiting_since' => now()->subMinutes(5), 'sla_due_at' => now()->addMinutes(30)]);
        $component = Livewire::actingAs($supervisor)->test(Inbox::class)->call('select', $ticket->id)->assertDontSee($aparece);

        $muda($ticket);

        $component->call('ticketUpdated')->assertSee($aparece);
    }
}
