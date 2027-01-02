<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A Fila sem ticket aberto: resumo do dia no lugar do "Selecione um ticket." e sem a faixa vazia de detalhes. */
class QueueSummaryTest extends TestCase
{
    use RefreshDatabase;

    /** @param  array<string, mixed>  $override */
    private function ticket(string $protocol, array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => Channel::query()->firstOrCreate(['waha_session' => 'main'], ['name' => 'WhatsApp'])->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::AGUARDANDO,
            'protocol' => $protocol,
            'waiting_since' => now()->subMinutes(20),
            'sla_due_at' => now()->addMinutes(30),
        ], $override));
    }

    private function page(?User $as = null): Testable
    {
        return Livewire::actingAs($as ?? User::factory()->admin()->create())->test(Inbox::class);
    }

    public function test_resumo_mostra_aguardando_meus_e_o_ticket_com_o_sla_mais_perto(): void
    {
        $admin = User::factory()->admin()->create();
        $near = $this->ticket('2026-000001', ['sla_due_at' => now()->subMinutes(10)]);
        $this->ticket('2026-000002', ['sla_due_at' => now()->addMinutes(40)]);
        $this->ticket('2026-000003', ['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $admin->id, 'sla_due_at' => null]);

        $this->page($admin)->assertViewHas('summary', fn (array $summary): bool => $summary['waiting'] === 2
            && $summary['mine'] === 1
            && $summary['nearest']?->is($near));
    }

    public function test_ticket_de_setor_que_o_usuario_nao_ve_nao_vaza_no_resumo(): void
    {
        $vendas = Sector::factory()->create();
        $financeiro = Sector::factory()->create();
        $attendant = User::factory()->create();
        $attendant->sectors()->attach($vendas);

        $visible = $this->ticket('2026-000001', ['sector_id' => $vendas->id, 'sla_due_at' => now()->addMinutes(40)]);
        $this->ticket('2026-000099', ['sector_id' => $financeiro->id, 'sla_due_at' => now()->addMinutes(1)]);

        $this->page($attendant)
            ->assertDontSee('2026-000099')
            ->assertViewHas('summary', fn (array $summary): bool => $summary['waiting'] === 1 && $summary['nearest']?->is($visible) === true);
    }

    /** @return array<string, array{list<string>, string, ?string}> as conversas da que vence antes para a que vence depois, quem olha e a que aparece */
    public static function proximas(): array
    {
        return [
            'a de colega vence antes: vem a minha' => [['de colega', 'minha', 'sem responsável'], 'atendente', 'minha'],
            'a de colega vence antes: vem a sem responsável' => [['de colega', 'sem responsável', 'minha'], 'atendente', 'sem responsável'],
            'só há de colega: nenhuma' => [['de colega'], 'atendente', null],
            'em atendimento sem responsável nem setor, que o atendente não abre: nenhuma' => [['aberta pelo celular'], 'atendente', null],
            'supervisor: a de qualquer um' => [['de colega', 'minha', 'sem responsável'], 'supervisor', 'de colega'],
            'admin: a de qualquer um' => [['de colega', 'minha', 'sem responsável'], 'admin', 'de colega'],
        ];
    }

    /** @param  list<string>  $cases */
    #[DataProvider('proximas')]
    public function test_proximo_a_atender_e_o_que_cabe_a_pessoa_responder(array $cases, string $viewer, ?string $expected): void
    {
        $sector = Sector::factory()->create();
        $me = User::factory()->create();
        $me->sectors()->attach($sector);
        $tickets = [];

        // Uma já venceu e as outras ainda não: a que está no prazo também vale.
        foreach ($cases as $i => $case) {
            $tickets[$case] = $this->ticket('2026-00000'.$i, ['sector_id' => $sector->id, 'sla_due_at' => now()->addMinutes($i * 10 - 5), ...match ($case) {
                'de colega' => ['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => User::factory()->create()->id],
                'minha' => ['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $me->id],
                'sem responsável' => [],
                'aberta pelo celular' => ['status' => TicketStatus::EM_ATENDIMENTO, 'sector_id' => null],
            }]);
        }

        $nearest = $this->page($viewer === 'atendente' ? $me : User::factory()->{$viewer}()->create())->viewData('summary')['nearest'];

        $this->assertSame($expected === null ? null : $tickets[$expected]->id, $nearest?->id);
    }

    public function test_sem_ticket_com_sla_mostra_so_a_orientacao(): void
    {
        $this->ticket('2026-000001', ['sla_due_at' => null, 'waiting_since' => null]);

        $this->page()->assertViewHas('summary', fn (array $summary): bool => $summary['nearest'] === null)->assertSee('Escolha uma conversa à esquerda.');
    }
}
