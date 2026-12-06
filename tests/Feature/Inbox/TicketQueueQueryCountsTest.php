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
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** As três contagens das abas da Fila saem numa consulta só, com os mesmos números das três consultas de antes. */
class TicketQueueQueryCountsTest extends TestCase
{
    use RefreshDatabase;

    private function ticket(TicketStatus $status, ?Sector $sector = null, ?User $assignee = null): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => Channel::query()->first()?->id ?? Channel::factory()->create()->id,
            'status' => $status,
            'sector_id' => $sector?->id,
            'assigned_user_id' => $assignee?->id,
        ]);
    }

    /** @return array{pendentes: int, aguardando: int, meus: int} */
    private function antes(User $user): array
    {
        return [
            'pendentes' => Ticket::query()->open()->visibleTo($user)->where('status', TicketStatus::PENDENTE->value)->count(),
            'aguardando' => Ticket::query()->open()->visibleTo($user)->where('status', TicketStatus::AGUARDANDO->value)->count(),
            'meus' => Ticket::query()->open()->where('assigned_user_id', $user->id)->count(),
        ];
    }

    private function cenario(User $user, Sector $mine): void
    {
        $other = Sector::factory()->create();
        $this->ticket(TicketStatus::PENDENTE, $other);
        $this->ticket(TicketStatus::AGUARDANDO, $mine);
        $this->ticket(TicketStatus::AGUARDANDO, $other);
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $other, $user);
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $mine);
        $this->ticket(TicketStatus::ENCERRADO, $mine, $user);
    }

    public function test_contagens_saem_numa_consulta_com_os_mesmos_numeros(): void
    {
        foreach ([UserRole::ATENDENTE, UserRole::SUPERVISOR] as $role) {
            Ticket::query()->delete();
            $user = User::factory()->create(['role' => $role]);
            $mine = Sector::factory()->create();
            $user->sectors()->attach($mine);
            $this->cenario($user, $mine);

            DB::flushQueryLog();
            DB::enableQueryLog();
            $counts = app(TicketQueueQuery::class)->counts($user);
            $queries = DB::getQueryLog();
            DB::disableQueryLog();

            $this->assertCount(1, $queries, $role->value);
            $this->assertSame($this->antes($user), $counts, $role->value);
            $this->assertSame(1, $counts['meus']);
        }
    }

    public function test_usuario_inativo_nao_ve_a_fila_mas_conta_os_seus(): void
    {
        $user = User::factory()->create(['role' => UserRole::ATENDENTE, 'active' => false]);
        $this->cenario($user, Sector::factory()->create());

        $counts = app(TicketQueueQuery::class)->counts($user);

        $this->assertSame(['pendentes' => 0, 'aguardando' => 0, 'meus' => 1], $counts);
        $this->assertSame($this->antes($user), $counts);
    }
}
