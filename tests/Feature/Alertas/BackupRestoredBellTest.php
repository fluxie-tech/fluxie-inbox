<?php

namespace Tests\Feature\Alertas;

use App\Models\User;
use App\Notifications\BackupRestored;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackupRestoredBellTest extends TestCase
{
    use RefreshDatabase;

    public function test_payload_so_tem_kind_state_e_level(): void
    {
        $this->assertSame(['kind' => 'backup', 'level' => 'info', 'state' => 'restored'], (new BackupRestored)->toArray(User::factory()->make()));
    }
}
