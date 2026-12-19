<?php

namespace App\Services\Database;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

use function array_map;
use function explode;
use function in_array;
use function is_string;
use function trim;

/**
 * Cria a extensão `pg_stat_statements` no banco `postgres` (nunca no da aplicação, para os dumps continuarem aceitos),
 * mas só se o servidor a carrega no `shared_preload_libraries`. Nunca lança: o boot do container não pode cair por isto.
 */
class PgStatStatements
{
    private const EXTENSION = 'pg_stat_statements';

    /**
     * @param  ConnectionInterface  $postgres  a conexão ao banco `postgres`
     * @return string o que aconteceu, numa frase curta
     */
    public function enable(ConnectionInterface $postgres): string
    {
        try {
            $preload = $postgres->scalar("select current_setting('shared_preload_libraries')");
            $libraries = array_map(fn (string $item): string => trim($item, " \t\n\r\"'"), explode(',', is_string($preload) ? $preload : ''));

            if (in_array(self::EXTENSION, $libraries, true)) {
                $postgres->statement('create extension if not exists '.self::EXTENSION);

                return 'ativa';
            }

            return 'preload desligado, nada a fazer';
        } catch (Throwable $e) {
            Log::warning('Não foi possível ativar o pg_stat_statements no banco postgres', ['erro' => $e->getMessage()]);

            return 'não ativada (veja o aviso acima)';
        }
    }
}
