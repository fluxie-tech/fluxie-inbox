<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** `CREATE INDEX CONCURRENTLY` não roda dentro de transação; sem ele a criação bloquearia a gravação de mensagens no deploy. */
    public $withinTransaction = false;

    // "Última mensagem do contato no canal" (retrato do Desfazer e a conferência dele): `max(id)` e `id > ?` sem varrer a tabela.
    public function up(): void
    {
        DB::statement('create index concurrently if not exists messages_contact_channel_id_index on messages (contact_id, channel_id, id)');
    }

    public function down(): void
    {
        DB::statement('drop index concurrently if exists messages_contact_channel_id_index');
    }
};
