<?php

namespace App\Services\Team;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Último uso do app por pessoa, no cache: um valor por pessoa (não por aba nem por aparelho), então uma aba parada não derruba
 * quem usa outra. Sem registro (cache limpo num deploy, quem nunca abriu) o uso é DESCONHECIDO: `lastUse` devolve nulo e `away`
 * é falso, para não tirar conversa de quem está trabalhando; quem decide o que fazer com "desconhecido" é quem consulta.
 */
final class UserActivity
{
    public const AWAY_AFTER_MINUTES = 10;

    /** O registro vive bem mais que o tempo de ausência; passado isso, volta a ser desconhecido. */
    private const TTL_HOURS = 6;

    public function touch(User $user): void
    {
        Cache::put(self::key($user->id), now()->getTimestamp(), now()->addHours(self::TTL_HOURS));
    }

    public function lastUse(User $user): ?CarbonImmutable
    {
        return $this->lastUseMany([$user])[$user->id];
    }

    /**
     * Uma ida ao cache para todas; a chave é o id e o valor é nulo quando não há registro.
     *
     * @param  iterable<int, User>  $users
     * @return array<int, ?CarbonImmutable>
     */
    public function lastUseMany(iterable $users): array
    {
        $ids = collect($users)->map(fn (User $u): int => $u->id)->unique()->values()->all();
        $stored = Cache::many(array_map(self::key(...), $ids));

        $uses = [];
        foreach ($ids as $id) {
            $at = $stored[self::key($id)] ?? null;
            $uses[$id] = is_numeric($at) ? CarbonImmutable::createFromTimestamp((int) $at) : null;
        }

        return $uses;
    }

    /** Com registro e sem uso há `AWAY_AFTER_MINUTES` ou mais; sem registro é falso (desconhecido). */
    public function away(User $user): bool
    {
        return self::isAway($this->lastUse($user));
    }

    public static function isAway(?CarbonImmutable $lastUse): bool
    {
        return $lastUse !== null && $lastUse->lte(now()->subMinutes(self::AWAY_AFTER_MINUTES));
    }

    private static function key(int|string $id): string
    {
        return 'user-activity:'.$id;
    }
}
