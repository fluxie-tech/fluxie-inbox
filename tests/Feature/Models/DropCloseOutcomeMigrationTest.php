<?php

namespace Tests\Feature\Models;

use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Ticket;
use App\Models\TicketEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DropCloseOutcomeMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_02_000003_drop_close_outcome_from_tickets.php';

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);
    }

    private function encerrado(string $outcome): Ticket
    {
        $ticket = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'status' => TicketStatus::ENCERRADO, 'closed_at' => now()]);
        DB::table('tickets')->where('id', $ticket->id)->update(['close_outcome' => $outcome, 'close_reason_id' => null]);

        return $ticket;
    }

    public function test_copia_o_motivo_antigo_antes_de_apagar(): void
    {
        $ticket = $this->encerrado('resolvido');

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $this->assertSame(CloseReason::query()->where('name', 'Resolvido')->value('id'), $ticket->fresh()?->close_reason_id);
        $this->assertFalse(Schema::hasColumn('tickets', 'close_outcome'));
    }

    public function test_evento_closed_com_outcome_ganha_o_close_reason_id(): void
    {
        $evento = TicketEvent::query()->create([
            'ticket_id' => $this->encerrado('resolvido')->id,
            'type' => 'closed',
            'payload' => ['reason' => 'manual', 'outcome' => 'resolvido'],
        ]);

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $this->assertSame(CloseReason::query()->where('name', 'Resolvido')->value('id'), $evento->fresh()?->payload['close_reason_id']);
        $this->assertSame('resolvido', $evento->fresh()?->payload['outcome']);
    }

    public function test_motivo_antigo_renomeado_fica_sem_motivo(): void
    {
        CloseReason::query()->where('name', 'Resolvido')->update(['name' => 'Feito']);
        $ticket = $this->encerrado('resolvido');

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $this->assertNull($ticket->fresh()?->close_reason_id);
    }

    public function test_ticket_e_evento_com_motivo_ja_gravado_ficam_intactos(): void
    {
        $outro = CloseReason::factory()->create(['name' => 'Outro']);
        $ticket = $this->encerrado('resolvido');
        DB::table('tickets')->where('id', $ticket->id)->update(['close_reason_id' => $outro->id]);
        $evento = TicketEvent::query()->create([
            'ticket_id' => $ticket->id,
            'type' => 'closed',
            'payload' => ['reason' => 'manual', 'outcome' => 'resolvido', 'close_reason_id' => $outro->id],
        ]);

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $this->assertSame($outro->id, $ticket->fresh()?->close_reason_id);
        $this->assertSame($outro->id, $evento->fresh()?->payload['close_reason_id']);
    }

    public function test_rollback_recria_a_coluna_vazia(): void
    {
        $coluna = collect(Schema::getColumns('tickets'))->firstWhere('name', 'close_outcome');

        $this->assertNotNull($coluna);
        $this->assertTrue($coluna['nullable']);
        $this->assertSame(0, DB::table('tickets')->whereNotNull('close_outcome')->count());
    }
}
