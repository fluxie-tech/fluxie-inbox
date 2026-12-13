<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** `CREATE INDEX CONCURRENTLY` não roda dentro de transação; sem ele a criação bloquearia a gravação no deploy. */
    public $withinTransaction = false;

    /** Auditoria do PostgreSQL de 13/12 (SPEC.md, E1). */
    private const INDEXES = [
        // `DrainOutbox::expire/waiting` e `SendTicketMessage::waitingAhead`: mensagens em fila de um canal, em ordem.
        // `delivery_status` passa a ser coluna indexada: as atualizações de ack deixam de ser HOT; custo aceito no porte pequeno.
        'messages_queued_channel_id_idx' => "messages (channel_id, id) where delivery_status = 'queued'",
        // Busca de protocolo da paleta: `ilike '%termo%'` em `AND`. No `TicketTextSearch` e no Histórico o protocolo está num `OR` com `EXISTS`, e o índice não entra.
        'tickets_protocol_trgm' => 'tickets using gin (protocol gin_trgm_ops)',
        // Segunda passada do `app:purge-media`: mídia sem cópia local que ainda não foi marcada como expurgada.
        'messages_media_unpurged_idx' => "messages (id) where type = 'media' and media_path is null and media_purged_at is null",
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $definition) {
            // Um `concurrently` interrompido (deploy morto no meio) deixa o índice inválido, e o `if not exists` nunca o refaria.
            $invalid = DB::scalar('select 1 from pg_index i join pg_class c on c.oid = i.indexrelid where c.relname = ? and not i.indisvalid', [$name]);

            if ($invalid !== null) {
                DB::statement("drop index concurrently if exists {$name}");
            }

            DB::statement("create index concurrently if not exists {$name} on {$definition}");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDEXES) as $name) {
            DB::statement("drop index concurrently if exists {$name}");
        }
    }
};
