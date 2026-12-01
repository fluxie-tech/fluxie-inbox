<?php

namespace Tests\Feature\Reports;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** O índice do mapa de calor é criado sem bloquear a gravação de mensagens no deploy. */
class IncomingSentAtIndexMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): Migration
    {
        return require base_path('database/migrations/2026_12_01_000002_add_incoming_sent_at_index_to_messages.php');
    }

    public function test_cria_o_indice_fora_de_transacao_para_nao_bloquear_mensagens(): void
    {
        $this->assertFalse($this->migration()->withinTransaction);
    }
}
