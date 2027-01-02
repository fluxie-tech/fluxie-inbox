<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\TicketQueueQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** As contagens da Fila (abas Para assumir e Minhas, e o filtro Na automação) saem numa consulta só, respeitando o setor de quem olha. */
class TicketQueueQueryCountsTest extends TestCase
{
    use RefreshDatabase;

    private function ticket(TicketStatus $status, Sector $sector, ?User $assignee = null, bool $waiting = true): void
    {
        Ticket::factory()->create([
            'channel_id' => Channel::query()->first()?->id ?? Channel::factory()->create()->id,
            'status' => $status,
            'sector_id' => $sector->id,
            'assigned_user_id' => $assignee?->id,
            'waiting_since' => $waiting ? now()->subMinutes(5) : null,
        ]);
    }

    /** @return array<string, array{UserRole, bool, array{aguardando: int, meus: int, automacao: int}}> */
    public static function perfis(): array
    {
        return [
            'atendente do setor' => [UserRole::ATENDENTE, true, ['aguardando' => 1, 'meus' => 1, 'automacao' => 2]],
            'supervisor vê todos os setores' => [UserRole::SUPERVISOR, true, ['aguardando' => 2, 'meus' => 1, 'automacao' => 2]],
            'usuário inativo não vê a fila, mas conta os seus' => [UserRole::ATENDENTE, false, ['aguardando' => 0, 'meus' => 1, 'automacao' => 0]],
        ];
    }

    /** @param  array{aguardando: int, meus: int, automacao: int}  $expected */
    #[DataProvider('perfis')]
    public function test_contagens_por_perfil(UserRole $role, bool $active, array $expected): void
    {
        $user = User::factory()->create(['role' => $role, 'active' => $active]);
        $mine = Sector::factory()->create();
        $other = Sector::factory()->create();
        $user->sectors()->attach($mine);

        $this->ticket(TicketStatus::PENDENTE, $other);
        // Na Automação o ticket não aparece na lista de Meus: não entra no número da aba.
        $this->ticket(TicketStatus::PENDENTE, $mine, $user);
        $this->ticket(TicketStatus::AGUARDANDO, $mine);
        $this->ticket(TicketStatus::AGUARDANDO, $other);
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $other, $user);
        // Minha, mas já respondida: está na lista da aba e não no número, que conta só quem espera a resposta dele.
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $mine, $user, waiting: false);
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $mine);
        $this->ticket(TicketStatus::ENCERRADO, $mine, $user);

        $this->assertSame($expected, app(TicketQueueQuery::class)->counts($user));
    }

    public function test_o_numero_de_minhas_e_o_de_cartoes_meus_que_esperam_resposta_e_a_lista_mostra_todas(): void
    {
        $me = User::factory()->create();
        $sector = Sector::factory()->create();
        $me->sectors()->attach($sector);
        $colleague = User::factory()->create();

        $this->ticket(TicketStatus::EM_ATENDIMENTO, $sector, $me);
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $sector, $me, waiting: false);
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $sector, $colleague);

        $queue = Livewire::actingAs($me)->withQueryParams(['tab' => 'meus'])->test(Queue::class);

        $this->assertCount(2, $queue->get('drawnIds'));
        $this->assertSame(1, $queue->viewData('tabCounts')['meus']);
        $queue->assertSeeTextInOrder(['Minhas', '1', 'espera a sua resposta', 'Esperando · 5 min', 'Respondido']);
        // O resumo da Fila sem conversa aberta repete o mesmo número.
        Livewire::actingAs($me)->test(Inbox::class)->assertViewHas('summary', fn (array $summary): bool => $summary['mine'] === 1);
    }
}
