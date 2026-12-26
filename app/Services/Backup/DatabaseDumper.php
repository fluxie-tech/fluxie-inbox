<?php

namespace App\Services\Backup;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

use function filemtime;
use function filesize;
use function glob;
use function is_file;
use function sprintf;
use function str_replace;
use function trim;

/**
 * Gera o dump do banco em um arquivo temporário (`pg_dump -Fc`, cliente 18) e o confere com `pg_restore --list`.
 * A senha vai só no ambiente do processo (`PGPASSWORD`), nunca na linha de comando nem em mensagem de erro.
 */
class DatabaseDumper
{
    /** O dump roda na fila `history` (worker com timeout de 900 s) ou no scheduler: 10 min + 2 min da conferência cabem nos 900 s. */
    private const DUMP_TIMEOUT_MINUTES = 10;

    private const LIST_TIMEOUT_MINUTES = 2;

    /** Dump temporário com mais que isto sobrou de um processo morto no meio (deploy, kill): é apagado na próxima rodada. */
    private const ORPHAN_AGE_HOURS = 24;

    private const ERROR_LIMIT = 500;

    /**
     * @return string o caminho do arquivo temporário (quem chama o apaga)
     *
     * @throws DumpFailed
     */
    public function dump(): string
    {
        $config = ConnectionSettings::of(DB::connection());
        $password = $config['password'];
        $env = ['PGPASSWORD' => $password, 'PGSSLMODE' => $config['sslmode'] ?: 'prefer'];

        $directory = config()->string('backup.tmp_path');
        File::ensureDirectoryExists($directory);
        self::sweepOrphans($directory, 'backup');
        $path = $directory.'/backup-'.Str::lower(Str::ulid()).'.dump';

        try {
            $result = $this->run([
                'pg_dump', '-Fc', '--compress='.config()->string('backup.compress'),
                '-h', $config['host'], '-p', $config['port'],
                '-U', $config['username'], '-d', $config['database'],
                '-f', $path,
            ], self::DUMP_TIMEOUT_MINUTES, 'pg_dump', $env);
            $this->assertDumped($result, $path, $password);
            $this->assertReadable($path, $password);
        } catch (DumpFailed $e) {
            File::delete($path);

            throw $e;
        }

        return $path;
    }

    /**
     * @param  list<string>  $command
     * @param  array<string, string>  $env
     *
     * @throws DumpFailed no timeout, com mensagem própria (o arquivo parcial é apagado por quem chama)
     */
    private function run(array $command, int $minutes, string $what, array $env = []): ProcessResult
    {
        try {
            return Process::env($env)->timeout($minutes * 60)->run($command);
        } catch (ProcessTimedOutException) {
            throw new DumpFailed(sprintf('%s passou de %d minutos e foi interrompido.', $what, $minutes));
        }
    }

    /** `$prefix` é o começo do nome dos arquivos: `backup` ou `restore` (`RestoreSource`). */
    public static function sweepOrphans(string $directory, string $prefix): void
    {
        $limit = now()->subHours(self::ORPHAN_AGE_HOURS)->getTimestamp();

        foreach (glob($directory.'/'.$prefix.'-*.dump') ?: [] as $orphan) {
            if ((filemtime($orphan) ?: $limit) < $limit) {
                File::delete($orphan);
            }
        }
    }

    private function assertDumped(ProcessResult $result, string $path, string $password): void
    {
        if ($result->failed()) {
            throw new DumpFailed($this->message('pg_dump falhou', $result, $password));
        }

        if (! is_file($path) || filesize($path) === 0) {
            throw new DumpFailed('pg_dump terminou sem gerar o arquivo.');
        }
    }

    private function assertReadable(string $path, string $password): void
    {
        $result = $this->run(['pg_restore', '--list', $path], self::LIST_TIMEOUT_MINUTES, 'A conferência do pg_restore');

        if ($result->failed()) {
            throw new DumpFailed($this->message('O dump gerado não passou na conferência do pg_restore', $result, $password));
        }
    }

    private function message(string $what, ProcessResult $result, string $password): string
    {
        $error = str_replace($password, '***', trim($result->errorOutput())); // senha vazia não troca nada

        return sprintf('%s (código %d)%s', $what, $result->exitCode(), $error === '' ? '.' : ': '.Str::limit($error, self::ERROR_LIMIT));
    }
}
