<?php

namespace Tests\Feature\Sla;

use App\Enums\QueueSort;
use App\Enums\TicketStatus;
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
        $this->agent = User::factory()->create();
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
        yield 'dentro do prazo' => ['2026-10-30 10:05', [], 'Esperando · 5 min', ['Atrasada', 'Vence logo', 'Respondido']];
        yield 'perto de estourar' => ['2026-10-30 10:09', [], 'Vence logo · 9 min', ['Atrasada', 'Respondido']];
        yield 'estourado' => ['2026-10-30 10:42', [], 'Atrasada · 42 min', ['Vence logo', 'Respondido']];
        yield 'respondido' => ['2026-10-30 11:00', ['waiting_since' => null, 'sla_warn_at' => null, 'sla_due_at' => null], 'Respondido', ['Esperando', 'Atrasada', 'Vence logo']];
    }

    /**
     * O card diz o estado e o tempo em texto (nunca só cor); o prazo fica na conversa e no painel, não na lista. A ordem é "Mais recente"
     * para o divisor "Já respondidas" (que também diz "respondidas") não aparecer.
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

    /** Na Automação ninguém espera a equipe: o card diz o estado e que não há o que fazer, sem tempo nem "Respondido". */
    public function test_card_na_automacao_diz_o_estado_e_que_nao_ha_acao(): void
    {
        $this->travelTo($this->sp('2026-10-30 10:20'));
        $this->waiting('Com Mensagem', ['status' => TicketStatus::PENDENTE, 'assigned_user_id' => null, 'sector_id' => Sector::factory()->create(['name' => 'Cobrança'])->id, 'waiting_since' => null, 'sla_warn_at' => null, 'sla_due_at' => null, 'last_inbound_at' => $this->sp('2026-10-30 10:00')]);

        Livewire::actingAs($this->agent)->withQueryParams(['bot' => '1'])->test(Queue::class)
            ->assertSeeTextInOrder(['Com Mensagem', 'Na automação', 'Sem ação sua agora'])
            ->assertSee('aria-label="Com Mensagem, na automação, sem ação sua agora"', false)
            ->assertDontSeeText('Respondido')
            ->assertDontSeeText('Cobrança')
            ->assertDontSeeText('20 min');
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

        $this->inbox()->call('select', $ticket->id)->assertSee('Atrasada: venceu hoje às 10h10');
    }

    public function test_atendente_nao_ve_selo_de_ticket_que_nao_pode_ver(): void
    {
        $this->travelTo($this->sp('2026-10-30 10:30'));
        $other = User::factory()->create();
        $this->waiting('Do Colega', ['assigned_user_id' => $other->id, 'sector_id' => Sector::factory()->create()->id]);

        $this->queue()->assertDontSee('Atrasada')->assertDontSee('Do Colega');
    }
}
