<?php

namespace Tests\Feature\Backup;

use App\Services\Backup\ConnectionSettings;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ConnectionSettingsTest extends TestCase
{
    public function test_le_a_conexao_com_a_url_resolvida_e_o_que_falta_fica_vazio(): void
    {
        config(['database.connections.por_url' => ['driver' => 'pgsql', 'url' => 'pgsql://ana:segredo@pg-beta:5433/fluxie']]);

        $this->assertSame(
            ['host' => 'pg-beta', 'port' => '5433', 'database' => 'fluxie', 'username' => 'ana', 'password' => 'segredo', 'sslmode' => ''],
            ConnectionSettings::of(DB::connection('por_url')),
        );
    }
}
