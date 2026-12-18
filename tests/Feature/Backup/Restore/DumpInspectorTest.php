<?php

namespace Tests\Feature\Backup\Restore;

use App\Services\Backup\Restore\DumpInfo;
use App\Services\Backup\Restore\DumpInspector;
use App\Services\Backup\Restore\InvalidDump;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimedOut;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\TestCase;

use function file_get_contents;
use function file_put_contents;
use function preg_replace;
use function strlen;
use function sys_get_temp_dir;
use function unlink;

class DumpInspectorTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = sys_get_temp_dir().'/fluxie-inspect-'.Str::random(10).'.dump';
        file_put_contents($this->path, 'conteudo-do-dump');
    }

    protected function tearDown(): void
    {
        @unlink($this->path);

        parent::tearDown();
    }

    private function fixture(): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/restore/toc-esquema-atual.txt'));
    }

    private function fakeToc(string $toc, int $exit = 0, string $stderr = ''): void
    {
        Process::fake(fn (PendingProcess $process) => Process::result($toc, $stderr, $exit));
    }

    private function inspect(): DumpInfo
    {
        return (new DumpInspector)->inspect($this->path, 'dimetal-2026-11-12-1000-manual.dump');
    }

    public function test_le_o_cabecalho_do_dump(): void
    {
        $this->fakeToc($this->fixture());

        $info = $this->inspect();

        $this->assertSame('dimetal-2026-11-12-1000-manual.dump', $info->name);
        $this->assertSame('2026-11-12 19:07:11', $info->createdAt->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('dimetal_test', $info->database);
        $this->assertSame('18.6', $info->serverVersion);
        $this->assertSame('18.6', $info->dumpVersion);
        $this->assertSame('zstd', $info->compression);
        $this->assertSame(269, $info->entries);
        $this->assertSame(strlen('conteudo-do-dump'), $info->size);
        Process::assertRan(fn (PendingProcess $process): bool => (array) $process->command === ['pg_restore', '--list', $this->path]);
    }

    public function test_o_dump_do_esquema_atual_passa_na_lista_de_permissao(): void
    {
        // Guarda: se uma migração criar função, gatilho, visão ou outra extensão, este teste (com o fixture regenerado) avisa
        // que a lista de permissão da restauração precisa ser revista de propósito.
        DumpInspector::assertSafe($this->fixture());

        $this->addToAssertionCount(1);
    }

    /** @return array<string, array{string}> */
    public static function estranhos(): array
    {
        return [
            'função' => ['9001; 1255 99999 FUNCTION public evil() fluxie'],
            'gatilho' => ['9002; 2620 99999 TRIGGER public users trg fluxie'],
            'extensão que não é pg_trgm' => ['9003; 3079 99999 EXTENSION - pgcrypto '],
            'visão' => ['9004; 1259 99999 VIEW public v fluxie'],
            'regra' => ['9005; 2618 99999 RULE public r fluxie'],
            'linguagem' => ['9006; 2612 99999 PROCEDURAL LANGUAGE - plpythonu fluxie'],
            'tabela de outro esquema' => ['9007; 1259 99999 TABLE pg_catalog x fluxie'],
            'anexo de partição' => ['9008; 1259 99999 TABLE ATTACH public x fluxie'],
            'comentário solto' => ['9009; 0 0 COMMENT public TABLE users fluxie'],
            'linha desconhecida' => ['9010; 0 0 ALGO ESTRANHO'],
        ];
    }

    /** @dataProvider estranhos */
    #[DataProvider('estranhos')]
    public function test_recusa_objetos_fora_da_lista(string $line): void
    {
        $this->fakeToc($this->fixture().$line."\n");

        try {
            $this->inspect();
            $this->fail('devia lançar InvalidDump');
        } catch (InvalidDump $e) {
            $this->assertStringContainsString('não é um backup deste sistema', $e->getMessage());
        }
    }

    public function test_pg_restore_que_falha_vira_invalid_dump_sem_a_linha_de_comando(): void
    {
        $this->fakeToc('', 1, 'pg_restore: error: input file does not appear to be a valid archive');

        try {
            $this->inspect();
            $this->fail('devia lançar InvalidDump');
        } catch (InvalidDump $e) {
            $this->assertStringContainsString('não parece um backup do PostgreSQL', $e->getMessage());
            $this->assertStringNotContainsString('pg_restore', $e->getMessage());
        }
    }

    public function test_arquivo_vazio_e_recusado(): void
    {
        file_put_contents($this->path, '');
        $this->fakeToc($this->fixture());

        $this->expectException(InvalidDump::class);
        $this->expectExceptionMessage('vazio');

        $this->inspect();
    }

    public function test_leitura_que_estoura_o_tempo_vira_invalid_dump_com_a_mensagem_dos_2_minutos(): void
    {
        $symfony = new SymfonyProcess(['pg_restore']);
        Process::fake(fn () => throw new ProcessTimedOutException(
            new SymfonyTimedOut($symfony, SymfonyTimedOut::TYPE_GENERAL),
            new ProcessResult($symfony),
        ));

        $this->expectException(InvalidDump::class);
        $this->expectExceptionMessage('A leitura do arquivo passou de 2 minutos e foi interrompida.');

        $this->inspect();
    }

    public function test_data_de_criacao_ilegivel_recusa_o_cabecalho(): void
    {
        $this->fakeToc((string) preg_replace('/^; Archive created at.*$/m', '; Archive created at lixo', $this->fixture()));

        $this->expectException(InvalidDump::class);
        $this->expectExceptionMessage('Não foi possível ler o cabeçalho do backup.');

        $this->inspect();
    }

    public function test_toc_sem_cabecalho_legivel_e_recusada(): void
    {
        $this->fakeToc("; sem cabecalho\n1; 1259 1 TABLE public a fluxie\n");

        $this->expectException(InvalidDump::class);

        $this->inspect();
    }

    public function test_cabecalho_so_com_data_e_banco_deixa_o_resto_vazio(): void
    {
        $this->fakeToc("; Archive created at 2026-11-12 19:07:11 UTC\n;     dbname: dimetal_test\n");

        $info = $this->inspect();

        $this->assertSame('dimetal_test', $info->database);
        $this->assertSame('', $info->serverVersion);
        $this->assertSame('', $info->dumpVersion);
        $this->assertSame('', $info->compression);
        $this->assertSame(0, $info->entries);
    }

    public function test_caminho_que_nao_e_arquivo_conta_como_vazio(): void
    {
        $this->fakeToc($this->fixture());

        $this->expectException(InvalidDump::class);
        $this->expectExceptionMessage('O arquivo está vazio.');

        (new DumpInspector)->inspect($this->path.'-inexistente', 'x.dump');
    }

    public function test_linha_so_com_espacos_na_lista_nao_e_objeto_estranho(): void
    {
        DumpInspector::assertSafe("   \n\t\n");

        $this->addToAssertionCount(1);
    }
}
