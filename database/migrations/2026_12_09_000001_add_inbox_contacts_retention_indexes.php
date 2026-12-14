<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Medidos com EXPLAIN numa carga de 20 mil tickets e 500 mil mensagens (docs/arquivo/2026-12-revisao-codigo/plano-revisao-2026-12.md, pendentes menores). */
return new class extends Migration
{
    /** `CREATE INDEX CONCURRENTLY` não roda dentro de transação; sem ele a criação bloquearia a gravação no deploy. */
    public $withinTransaction = false;

    public function up(): void
    {
        // Um CONCURRENTLY que cai no meio deixa o índice inválido, e o `if not exists` o pularia no deploy seguinte: recria do zero.
        $this->down();

        // Última mensagem do ticket (abrir a conversa, marca de visto): sem ele o Postgres varre a pkey para trás (45–84 ms).
        DB::statement('create index concurrently if not exists messages_ticket_id_id_index on messages (ticket_id, id)');
        // Lista de Contatos em ordem de nome (48 ms → 0,2 ms na primeira página).
        DB::statement('create index concurrently if not exists contacts_lower_name_index on contacts (lower(name), id)');
        // Retenção e expurgo de mídia: só as linhas com mídia ainda guardada (40–95 ms → 0,1 ms).
        DB::statement('create index concurrently if not exists messages_media_retention_index on messages (created_at) include (media_size) where media_path is not null');
    }

    public function down(): void
    {
        DB::statement('drop index concurrently if exists messages_ticket_id_id_index');
        DB::statement('drop index concurrently if exists contacts_lower_name_index');
        DB::statement('drop index concurrently if exists messages_media_retention_index');
    }
};
