<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\TicketQueueQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** As contagens da Fila (abas Aguardando e Meus, e o botão Na automação) saem numa consulta só, respeitando o setor de quem olha. */
class TicketQueueQueryCountsTest extends TestCase
{
    use RefreshDatabase;

    private function ticket(TicketStatus $status, Sector $sector, ?User $assignee = null): void
    {
        Ticket::factory()->create([
            'channel_id' => Channel::query()->first()?->id ?? Channel::factory()->create()->id,
            'status' => $status,
            'sector_id' => $sector->id,
            'assigned_user_id' => $assignee?->id,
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
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $mine);
        $this->ticket(TicketStatus::ENCERRADO, $mine, $user);

        $this->assertSame($expected, app(TicketQueueQuery::class)->counts($user));
    }
}
