<?php

declare(strict_types=1);

namespace App\Services\Backup;

use Illuminate\Database\Connection;

use function is_scalar;

/** As credenciais de uma conexão para os processos `pg_*`, já com `DB_URL` resolvido (ler `config()` direto perderia o host de quem usa URL). */
final class ConnectionSettings
{
    /** @return array{host: string, port: string, database: string, username: string, password: string, sslmode: string} */
    public static function of(Connection $connection): array
    {
        $value = function (string $key) use ($connection): string {
            $raw = $connection->getConfig($key);

            return is_scalar($raw) ? (string) $raw : '';
        };

        return [
            'host' => $value('host'), 'port' => $value('port'), 'database' => $value('database'),
            'username' => $value('username'), 'password' => $value('password'), 'sslmode' => $value('sslmode'),
        ];
    }
}
