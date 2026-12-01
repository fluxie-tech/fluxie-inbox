<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** `CREATE INDEX CONCURRENTLY` não roda dentro de transação; sem ele a criação bloquearia a gravação de mensagens no deploy. */
    public $withinTransaction = false;

    // Mapa de calor dos relatórios: mensagens recebidas num intervalo de `sent_at`.
    public function up(): void
    {
        DB::statement("create index concurrently if not exists messages_incoming_sent_at_index on messages (sent_at) where direction = 'in'");
    }

    public function down(): void
    {
        DB::statement('drop index concurrently if exists messages_incoming_sent_at_index');
    }
};
