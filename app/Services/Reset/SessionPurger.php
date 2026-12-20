<?php

namespace App\Services\Reset;

use Illuminate\Cache\RedisStore;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Redis\Connections\PredisConnection;
use Illuminate\Session\CacheBasedSessionHandler;

use function assert;
use function is_array;
use function is_scalar;
use function is_string;
use function phpversion;
use function preg_match;
use function preg_quote;
use function str_starts_with;
use function strlen;
use function substr;
use function version_compare;

/**
 * Apaga as sessões de login: o `Cache::flush()` não as alcança (ficam no Redis DB 0, o cache em outro), e depois do
 * `migrate:fresh` os IDs de usuário recomeçam, então uma sessão velha entraria como a conta nova de mesmo ID.
 */
class SessionPurger
{
    /** O SCAN varre tudo em páginas de cerca de mil chaves. */
    private const SCAN = ['match' => '*', 'count' => 1000];

    /** A resposta do SCAN quando não há primeira página (`false`): cursor de fim e nenhuma chave. */
    private const NO_PAGE = ['0', []];

    /** @return int quantas sessões foram apagadas */
    public function purge(): int
    {
        $handler = app('session.store')->getHandler();
        $store = $handler instanceof CacheBasedSessionHandler ? $handler->getCache()->getStore() : null;

        // shortcut: só o store Redis é varrido (o de produção); `file` não é limpo, nem vale para vários containers. Revisar se o driver mudar.
        if (! $store instanceof RedisStore) {
            return 0;
        }

        $redis = $store->connection();
        $version = phpversion('redis');

        // O Laravel só entrega Redis por phpredis ou Predis (e os de cluster herdam deles).
        assert($redis instanceof PhpRedisConnection || $redis instanceof PredisConnection);

        return $this->purgeRedis($redis, $store->getPrefix(), "{$version}");
    }

    /**
     * SCAN (nunca KEYS) e só as chaves `<prefixo do store><ID de 40 caracteres>`: locks e filas dividem o mesmo DB e ficam.
     * O phpredis devolve as chaves com o prefixo do cliente e o `del` o põe de novo, então ele sai antes.
     */
    public function purgeRedis(PhpRedisConnection|PredisConnection $redis, string $prefix, string $phpredisVersion = ''): int
    {
        $clientPrefix = config()->string('database.redis.options.prefix', '');
        $pattern = '/^'.preg_quote($prefix, '/').'[A-Za-z0-9]{40}$/';
        $count = 0;
        $cursor = $this->initialCursor($redis, $phpredisVersion);

        do {
            // `false` é a primeira página vazia: nada a varrer.
            $page = $redis->scan($cursor, self::SCAN);
            [$cursor, $keys] = is_array($page) ? $page : self::NO_PAGE;

            foreach (is_array($keys) ? $keys : [] as $key) {
                $session = $this->sessionKey($key, $clientPrefix, $pattern);

                if ($session !== null) {
                    $redis->del($session);
                    $count++;
                }
            }
        } while (is_scalar($cursor) && (string) $cursor !== '0');

        return $count;
    }

    /** No phpredis 6.1 ou mais novo, o cursor 0 já quer dizer "varredura terminada": o primeiro SCAN vai com `null` (regra do `RedisStore` do Laravel). */
    public function initialCursor(PhpRedisConnection|PredisConnection $redis, string $phpredisVersion): ?string
    {
        return $redis instanceof PhpRedisConnection && version_compare($phpredisVersion, '6.1.0', '>=') ? null : '0';
    }

    /** A chave sem o prefixo do cliente se for de sessão, ou `null` (lock, fila, outro). */
    private function sessionKey(mixed $key, string $clientPrefix, string $pattern): ?string
    {
        $plain = is_string($key) ? $key : '';
        $plain = $clientPrefix !== '' && str_starts_with($plain, $clientPrefix) ? substr($plain, strlen($clientPrefix)) : $plain;

        return preg_match($pattern, $plain) === 1 ? $plain : null;
    }
}
