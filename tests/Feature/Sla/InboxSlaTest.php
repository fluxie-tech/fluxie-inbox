<?php

namespace Tests\Feature\Sla;

use App\Enums\QueueSort;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InboxSlaTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->create();
        $this->agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
    }

    /** Um horário de São Paulo (sexta 30/10/2026) como o instante em UTC. */
    private function sp(string $dateTime): CarbonImmutable
    {
        return CarbonImmutable::parse($dateTime, 'America/Sao_Paulo')->utc();
    }

    private function waiting(string $name, array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create(['name' => $name])->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->agent->id,
            'waiting_since' => $this->sp('2026-10-30 10:00'),
            'sla_warn_at' => $this->sp('2026-10-30 10:07:30'),
            'sla_due_at' => $this->sp('2026-10-30 10:10'),
        ], $override));
    }

    private function inbox(): Testable
    {
        return Livewire::actingAs($this->agent)->test(Inbox::class);
    }

    private function queue(): Testable
    {
        return Livewire::actingAs($this->agent)->test(Queue::class);
    }

    public function test_estado_do_sla_pelo_relogio(): void
    {
        $ticket = $this->waiting('Maria');

        $this->assertNull($ticket->slaState($this->sp('2026-10-30 10:07:29')));
        $this->assertSame('perto', $ticket->slaState($this->sp('2026-10-30 10:07:30')));
        $this->assertSame('perto', $ticket->slaState($this->sp('2026-10-30 10:09:59')));
        $this->assertSame('estourou', $ticket->slaState($this->sp('2026-10-30 10:10:00')));
    }

    public function test_sem_espera_ou_encerrado_nao_tem_estado(): void
    {
        $this->travelTo($this->sp('2026-10-30 10:30'));

        $this->assertNull($this->waiting('A', ['waiting_since' => null])->slaState());
        $this->assertNull($this->waiting('B', ['status' => TicketStatus::ENCERRADO, 'closed_at' => $this->sp('2026-10-30 10:20')])->slaState());
    }

    /** @return iterable<string, array{string, array<string, mixed>, string, list<string>}> o instante, o que muda no ticket, o texto do card e o que não pode aparecer */
    public static function temposDoCard(): iterable
    {
        yield 'dentro do prazo' => ['2026-10-30 10:05', [], '5 min de espera', ['SLA estourado', 'Perto de estourar', 'respondido']];
        yield 'perto de estourar' => ['2026-10-30 10:09', [], 'Perto de estourar · 9 min de espera', ['SLA estourado', 'respondido']];
        yield 'estourado' => ['2026-10-30 10:42', [], 'SLA estourado · 42 min de espera', ['Perto de estourar', 'respondido']];
        yield 'respondido' => ['2026-10-30 11:00', ['waiting_since' => null, 'sla_warn_at' => null, 'sla_due_at' => null], 'respondido', ['de espera', 'SLA estourado', 'Perto de estourar']];
    }

    /**
     * O card diz o estado e o tempo em texto (nunca só cor); o prazo fica na conversa e no painel, não na lista. A ordem é "Mais recente"
     * para o divisor "Já respondidos" (que também diz "respondidos") não aparecer.
     *
     * @param  array<string, mixed>  $override
     * @param  list<string>  $absent
     */
    #[DataProvider('temposDoCard')]
    public function test_card_mostra_o_tempo_de_espera_nos_quatro_estados(string $now, array $override, string $expected, array $absent): void
    {
        $this->agent->update(['queue_sort' => QueueSort::RECENTE]);
        $this->travelTo($this->sp($now));
        $this->waiting('Cliente', ['sla_warn_at' => $this->sp('2026-10-30 10:08'), ...$override]);

        $screen = $this->queue()->assertSeeText($expected)->assertDontSeeText('Responder até');

        foreach ($absent as $text) {
            $screen->assertDontSeeText($text);
        }
    }

    /** Na Automação ninguém espera resposta da equipe: o card não diz "respondido" nem usa cor de SLA, só quanto faz que o cliente escreveu (ou nada, sem mensagem). */
    public function test_card_na_automacao_mostra_o_tempo_desde_a_ultima_mensagem_do_cliente_sem_dizer_respondido(): void
    {
        $this->travelTo($this->sp('2026-10-30 10:20'));
        $this->waiting('Com Mensagem', ['status' => TicketStatus::PENDENTE, 'assigned_user_id' => null, 'waiting_since' => null, 'sla_warn_at' => null, 'sla_due_at' => null, 'last_inbound_at' => $this->sp('2026-10-30 10:00')]);
        $this->waiting('Sem Mensagem', ['status' => TicketStatus::PENDENTE, 'assigned_user_id' => null, 'waiting_since' => null, 'sla_warn_at' => null, 'sla_due_at' => null, 'last_inbound_at' => null]);

        $this->queue()->set('bot', true)
            ->assertSeeText('Última mensagem do cliente há 20 min')
            ->assertDontSeeText('respondido')
            ->assertDontSeeText('de espera');
    }

    public function test_horario_limite_na_conversa_com_o_dia(): void
    {
        $this->travelTo($this->sp('2026-10-30 10:00'));
        $today = $this->waiting('Hoje');
        $tomorrow = $this->waiting('Amanha', ['sla_warn_at' => $this->sp('2026-10-31 08:07:30'), 'sla_due_at' => $this->sp('2026-10-31 08:10')]);

        $this->inbox()->call('select', $today->id)->assertSee('Responder até hoje às 10h10');
        $this->inbox()->call('select', $tomorrow->id)->assertSee('Responder até amanhã às 8h10');
    }

    public function test_estourado_mostra_quando_venceu(): void
    {
        $this->travelTo($this->sp('2026-10-30 10:30'));
        $ticket = $this->waiting('Atrasado');

        $this->inbox()->call('select', $ticket->id)->assertSee('SLA estourado')->assertSee('venceu hoje às 10h10');
    }

    public function test_atendente_nao_ve_selo_de_ticket_que_nao_pode_ver(): void
    {
        $this->travelTo($this->sp('2026-10-30 10:30'));
        $other = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->waiting('Do Colega', ['assigned_user_id' => $other->id, 'sector_id' => Sector::factory()->create()->id]);

        $this->queue()->assertDontSee('SLA estourado')->assertDontSee('Do Colega');
    }
}
