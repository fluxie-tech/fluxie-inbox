<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** `CREATE INDEX CONCURRENTLY` não roda dentro de transação; sem ele a criação bloquearia a gravação no deploy. */
    public $withinTransaction = false;

    /** Medidos com 20 mil tickets, 500 mil mensagens e 30 mil contatos (etapa 4 da revisão, docs/arquivo/2026-12-revisao-codigo/relatorio-etapa-4-2026-12.md). */
    private const INDEXES = [
        // Ficha do contato e filtro por contato do Histórico: o único índice com contact_id era o parcial dos abertos.
        'tickets_contact_opened_index' => 'tickets (contact_id, opened_at desc)',
        // Contagem de uso das etiquetas: as chaves das tabelas pivô começam pelo ticket/contato.
        'ticket_tag_tag_id_index' => 'ticket_tag (tag_id)',
        'contact_tag_tag_id_index' => 'contact_tag (tag_id)',
        // Auditoria: filtra e ordena por data, sem ticket.
        'ticket_events_created_at_index' => 'ticket_events (created_at desc, id desc)',
        // Busca de contato (Contatos, Histórico, Fila, paleta): `ilike '%termo%'` em cada coluna do OR.
        'contacts_name_trgm' => 'contacts using gin (name gin_trgm_ops)',
        'contacts_nickname_trgm' => 'contacts using gin (nickname gin_trgm_ops)',
        'contacts_email_trgm' => 'contacts using gin (email gin_trgm_ops)',
        'contacts_company_trgm' => 'contacts using gin (company gin_trgm_ops)',
        'contacts_wa_id_trgm' => 'contacts using gin (wa_id gin_trgm_ops)',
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
