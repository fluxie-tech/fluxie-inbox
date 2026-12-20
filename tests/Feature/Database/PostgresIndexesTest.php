<?php

namespace Tests\Feature\Database;

use App\Enums\DeliveryStatus;
use App\Support\AccentFold;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_column;
use function array_keys;
use function array_values;
use function implode;

/**
 * Sem RefreshDatabase: `create index concurrently` não roda dentro da transação que ele abre.
 * Na suíte paralela, roda no banco base (sem trait de banco, não troca para `fluxie_test_test_N`).
 * Carrega a migration pelo arquivo e refaz `down()` e `up()`: confere o que ela cria, não o que já estava no banco.
 */
class PostgresIndexesTest extends TestCase
{
    private const NAMES = ['messages_queued_channel_id_idx', 'tickets_protocol_trgm', 'messages_media_unpurged_idx'];

    private const FOLD_MIGRATION = '2026_12_20_000001_add_accent_folded_search_indexes';

    /** Busca sem acento: cada índice novo e o que ele substitui. */
    private const FOLDED = [
        'contacts_name_fold_trgm' => 'contacts_name_trgm',
        'contacts_nickname_fold_trgm' => 'contacts_nickname_trgm',
        'contacts_company_fold_trgm' => 'contacts_company_trgm',
        'messages_body_fold_trgm' => 'messages_body_trgm',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('migrate'));

        $this->migrar('down');
        $this->migrar('up');
        $this->migrar('down', self::FOLD_MIGRATION);
        $this->migrar('up', self::FOLD_MIGRATION);
    }

    /** @return array<string, array{string, list<string>}> */
    public static function indices(): array
    {
        return [
            'fila de saída por canal' => ['messages_queued_channel_id_idx', ['(channel_id, id)', "'".DeliveryStatus::QUEUED->value."'"]],
            'protocolo por trigrama' => ['tickets_protocol_trgm', ['USING gin', 'gin_trgm_ops']],
            'nome sem acento' => ['contacts_name_fold_trgm', ['USING gin', 'translate(lower(', 'gin_trgm_ops']],
            'mensagem sem acento' => ['messages_body_fold_trgm', ['USING gin', 'translate(lower(', 'gin_trgm_ops']],
            'mídia ainda sem expurgo' => ['messages_media_unpurged_idx', ["'media'", 'media_path IS NULL', 'media_purged_at IS NULL']],
        ];
    }

    /** @param list<string> $trechos */
    #[DataProvider('indices')]
    public function test_o_indice_existe_e_e_valido_com_o_predicado_do_codigo(string $nome, array $trechos): void
    {
        $valido = DB::scalar('select i.indisvalid from pg_index i join pg_class c on c.oid = i.indexrelid where c.relname = ?', [$nome]);
        $definicao = DB::scalar('select indexdef from pg_indexes where indexname = ?', [$nome]);

        $this->assertTrue($valido, $nome);
        $this->assertIsString($definicao, $nome);

        foreach ($trechos as $trecho) {
            $this->assertStringContainsString($trecho, $definicao);
        }
    }

    public function test_o_rollback_remove_os_tres_e_o_migrate_recria(): void
    {
        $this->migrar('down');
        $this->assertEquals(0, $this->contarIndices());

        $this->migrar('up');
        $this->assertEquals(3, $this->contarIndices());
    }

    public function test_os_indices_sem_acento_substituem_os_antigos_e_o_rollback_os_devolve(): void
    {
        $this->assertEqualsCanonicalizing(array_keys(self::FOLDED), $this->existentes());

        $this->migrar('down', self::FOLD_MIGRATION);
        $this->assertEqualsCanonicalizing(array_values(self::FOLDED), $this->existentes());

        $this->migrar('up', self::FOLD_MIGRATION);
        $this->assertEqualsCanonicalizing(array_keys(self::FOLDED), $this->existentes());
    }

    /** @return array<string, array{string, string, string}> */
    public static function buscas(): array
    {
        return [
            'nome' => ['contacts', 'name', 'contacts_name_fold_trgm'],
            'apelido' => ['contacts', 'nickname', 'contacts_nickname_fold_trgm'],
            'empresa' => ['contacts', 'company', 'contacts_company_fold_trgm'],
            'mensagem' => ['messages', 'body', 'messages_body_fold_trgm'],
        ];
    }

    /** O índice só serve se a expressão dele for igual à da consulta. */
    #[DataProvider('buscas')]
    public function test_a_busca_sem_acento_usa_o_indice(string $tabela, string $coluna, string $indice): void
    {
        $plano = DB::transaction(function () use ($tabela, $coluna): string {
            DB::statement('set local enable_seqscan = off');

            return implode("\n", array_column(DB::select("explain select 1 from {$tabela} where ".AccentFold::sql($coluna).' like '.AccentFold::sql('?'), ['%orçamento%']), 'QUERY PLAN'));
        });

        $this->assertStringContainsString($indice, $plano);
    }

    private function migrar(string $metodo, string $arquivo = '2026_12_13_000001_add_queued_protocol_media_indexes'): void
    {
        $migration = require base_path("database/migrations/{$arquivo}.php");

        $this->assertIsObject($migration);
        $migration->{$metodo}();
    }

    /** @return list<mixed> */
    private function existentes(): array
    {
        return array_column(DB::select('select indexname from pg_indexes where indexname = any(?)', ['{'.implode(',', [...array_keys(self::FOLDED), ...array_values(self::FOLDED)]).'}']), 'indexname');
    }

    private function contarIndices(): mixed
    {
        return DB::scalar('select count(*) from pg_indexes where indexname in (?, ?, ?)', self::NAMES);
    }
}
