<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** `CREATE INDEX CONCURRENTLY` não roda dentro de transação; sem ele a criação bloquearia a gravação no deploy. */
    public $withinTransaction = false;

    /** A busca passou a ignorar acento: a expressão é a de `App\Support\AccentFold::sql()`, e o índice só serve se for igual. */
    private const INDEXES = [
        'contacts_name_fold_trgm' => "contacts using gin (translate(lower(name), 'áàâãäéèêëíìîïóòôõöúùûüçñ', 'aaaaaeeeeiiiiooooouuuucn') gin_trgm_ops)",
        'contacts_nickname_fold_trgm' => "contacts using gin (translate(lower(nickname), 'áàâãäéèêëíìîïóòôõöúùûüçñ', 'aaaaaeeeeiiiiooooouuuucn') gin_trgm_ops)",
        'contacts_company_fold_trgm' => "contacts using gin (translate(lower(company), 'áàâãäéèêëíìîïóòôõöúùûüçñ', 'aaaaaeeeeiiiiooooouuuucn') gin_trgm_ops)",
        'messages_body_fold_trgm' => "messages using gin (translate(lower(body), 'áàâãäéèêëíìîïóòôõöúùûüçñ', 'aaaaaeeeeiiiiooooouuuucn') gin_trgm_ops)",
    ];

    /** Os do `ilike`, que nenhuma consulta usa mais. Numa volta de versão a busca antiga só fica mais lenta; não quebra. */
    private const REPLACED = [
        'contacts_name_trgm' => 'contacts using gin (name gin_trgm_ops)',
        'contacts_nickname_trgm' => 'contacts using gin (nickname gin_trgm_ops)',
        'contacts_company_trgm' => 'contacts using gin (company gin_trgm_ops)',
        'messages_body_trgm' => 'messages using gin (body gin_trgm_ops)',
    ];

    public function up(): void
    {
        $this->swap(self::INDEXES, self::REPLACED);
    }

    public function down(): void
    {
        $this->swap(self::REPLACED, self::INDEXES);
    }

    /**
     * Cria uns antes de apagar os outros: a busca nunca fica sem índice.
     *
     * @param  array<string, string>  $create
     * @param  array<string, string>  $drop
     */
    private function swap(array $create, array $drop): void
    {
        foreach ($create as $name => $definition) {
            // Um `concurrently` interrompido (deploy morto no meio) deixa o índice inválido, e o `if not exists` nunca o refaria.
            $invalid = DB::scalar('select 1 from pg_index i join pg_class c on c.oid = i.indexrelid where c.relname = ? and not i.indisvalid', [$name]);

            if ($invalid !== null) {
                DB::statement("drop index concurrently if exists {$name}");
            }

            DB::statement("create index concurrently if not exists {$name} on {$definition}");
        }

        foreach (array_keys($drop) as $name) {
            DB::statement("drop index concurrently if exists {$name}");
        }
    }
};
