<?php

namespace Tests\Feature\Backup\Restore;

use App\Services\Backup\Restore\StoredDatabase;
use Tests\TestCase;

class StoredDatabaseTest extends TestCase
{
    public function test_o_ponto_do_nome_ativo_nao_vale_como_qualquer_caractere(): void
    {
        $this->assertNull(StoredDatabase::fromRow(['datname' => 'aXb_antes_202611110900', 'bytes' => 1], 'a.b', 'antes', 'UTC'));
        $this->assertSame('a.b_antes_202611110900', StoredDatabase::fromRow(['datname' => 'a.b_antes_202611110900', 'bytes' => 1], 'a.b', 'antes', 'UTC')?->name);
    }

    public function test_bytes_numericos_viram_inteiro_e_o_resto_vira_zero(): void
    {
        $row = fn (mixed $bytes): array => ['datname' => 'f_antes_202611110900', 'bytes' => $bytes];

        $this->assertSame(1234, StoredDatabase::fromRow($row('1234'), 'f', 'antes', 'UTC')?->bytes);
        $this->assertSame(0, StoredDatabase::fromRow($row('x'), 'f', 'antes', 'UTC')?->bytes);
        $this->assertSame(0, StoredDatabase::fromRow(['datname' => 'f_antes_202611110900'], 'f', 'antes', 'UTC')?->bytes);
    }
}
