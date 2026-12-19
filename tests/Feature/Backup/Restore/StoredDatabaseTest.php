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

    public function test_linha_sem_nome_nao_e_banco_guardado(): void
    {
        $this->assertNull(StoredDatabase::fromRow(['bytes' => 1], 'f', 'antes', 'UTC'));
    }

    public function test_a_data_vem_do_nome_no_fuso_pedido(): void
    {
        $at = StoredDatabase::fromRow(['datname' => 'f_antes_202611120934'], 'f', 'antes', 'America/Sao_Paulo')?->createdAt;

        $this->assertSame('2026-11-12T09:34:00.000000-03:00', $at?->format('Y-m-d\TH:i:s.uP'));
    }

    public function test_a_hora_repetida_do_fim_do_horario_de_verao_e_a_primeira(): void
    {
        $at = StoredDatabase::fromRow(['datname' => 'f_antes_202611010130'], 'f', 'antes', 'America/New_York')?->createdAt;

        $this->assertSame('2026-11-01T01:30:00-04:00', $at?->toIso8601String());
    }
}
