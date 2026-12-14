<?php

namespace Tests\Feature\Database;

use App\Enums\DeliveryStatus;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Sem RefreshDatabase: `create index concurrently` não roda dentro da transação que ele abre.
 * Na suíte paralela, roda no banco base (sem trait de banco, não troca para `fluxie_test_test_N`).
 * Carrega a migration pelo arquivo e refaz `down()` e `up()`: confere o que ela cria, não o que já estava no banco.
 */
class PostgresIndexesTest extends TestCase
{
    private const NAMES = ['messages_queued_channel_id_idx', 'tickets_protocol_trgm', 'messages_media_unpurged_idx'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('migrate'));

        $this->migrar('down');
        $this->migrar('up');
    }

    /** @return array<string, array{string, list<string>}> */
    public static function indices(): array
    {
        return [
            'fila de saída por canal' => ['messages_queued_channel_id_idx', ['(channel_id, id)', "'".DeliveryStatus::QUEUED->value."'"]],
            'protocolo por trigrama' => ['tickets_protocol_trgm', ['USING gin', 'gin_trgm_ops']],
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

    private function migrar(string $metodo): void
    {
        $migration = require base_path('database/migrations/2026_12_13_000001_add_queued_protocol_media_indexes.php');

        $this->assertIsObject($migration);
        $migration->{$metodo}();
    }

    private function contarIndices(): mixed
    {
        return DB::scalar('select count(*) from pg_indexes where indexname in (?, ?, ?)', self::NAMES);
    }
}
