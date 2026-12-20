<?php

namespace Tests\Unit\Update;

use App\Services\Update\Version;
use PHPUnit\Framework\TestCase;

class VersionTest extends TestCase
{
    public function test_ordem_semver(): void
    {
        foreach ([['0.1.0', '0.2.0'], ['0.2.0', '0.10.0'], ['1.0.0-teste.1', '1.0.0'], ['0.0.0-teste.1', '0.0.0-teste.2'], ['0.0.0-teste.2', '0.0.0-teste.10'], ['1.0.0-rc', '1.0.0-rc.1']] as [$menor, $maior]) {
            $this->assertTrue(Version::parse($maior)->greaterThan(Version::parse($menor)), "$maior > $menor");
            $this->assertFalse(Version::parse($menor)->greaterThan(Version::parse($maior)), "$menor !> $maior");
        }
        $this->assertFalse(Version::parse('1.0.0')->greaterThan(Version::parse('1.0.0+build')));
    }

    public function test_identificador_alfanumerico_compara_como_texto(): void
    {
        $this->assertTrue(Version::parse('1.0.0-9e1')->greaterThan(Version::parse('1.0.0-1e10')));
    }

    public function test_numero_vem_antes_de_texto_mesmo_o_mais_longo(): void
    {
        foreach ([['1.0.0-10', '1.0.0-a'], ['1.0.0-1', '1.0.0-a'], ['1.0.0-9', '1.0.0-abc']] as [$menor, $maior]) {
            $this->assertTrue(Version::parse($maior)->greaterThan(Version::parse($menor)), "$maior > $menor");
            $this->assertFalse(Version::parse($menor)->greaterThan(Version::parse($maior)), "$menor !> $maior");
        }
    }

    public function test_espacos_em_volta_sao_ignorados(): void
    {
        $this->assertSame('1.2.3', (string) Version::parse(" v1.2.3\n"));
    }

    public function test_versao_igual_nao_e_maior(): void
    {
        $this->assertFalse(Version::parse('1.2.3')->greaterThan(Version::parse('v1.2.3')));
        $this->assertFalse(Version::parse('1.0.0-rc.1')->greaterThan(Version::parse('1.0.0-rc.1')));
    }

    public function test_identificador_numerico_enorme_nao_estoura(): void
    {
        $this->assertTrue(Version::parse('1.0.0-100000000000000000000')->greaterThan(Version::parse('1.0.0-99999999999999999999')));
    }

    public function test_zero_a_esquerda_nao_e_semver(): void
    {
        foreach (['01.0.0', '1.02.0', '1.0.0-01', '1.0.0-a.01'] as $texto) {
            $this->assertNull(Version::parse($texto), $texto);
        }
        $this->assertNotNull(Version::parse('0.1.0'));
        $this->assertNotNull(Version::parse('1.0.0-0'));
        $this->assertNotNull(Version::parse('1.0.0-0a'));
    }

    public function test_desenvolvimento_nao_e_release(): void
    {
        foreach (['sha-abc', 'edge', 'dev', ''] as $texto) {
            $this->assertNull(Version::parse($texto), $texto);
        }
    }

    public function test_prefixo_v(): void
    {
        $this->assertSame('0.2.0', (string) Version::parse('v0.2.0'));
        $this->assertSame('0.0.0-teste.1', (string) Version::parse('0.0.0-teste.1'));
    }
}
