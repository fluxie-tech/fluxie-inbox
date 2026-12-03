<?php

namespace App\Services\Inbox;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

/** Anota o código de cada envio do navegador para que o mesmo envio, repetido depois de uma falha, não saia duas vezes. */
final class SendOnce
{
    private const TTL_SECONDS = 600;

    /** Verdadeiro na primeira vez do código (ou sem código válido); falso = já anotado, é repetição. */
    public function first(User $user, ?string $key): bool
    {
        return $this->valid($key) ? Cache::add($this->cacheKey($user, $key), true, self::TTL_SECONDS) : true;
    }

    /** O envio foi recusado e nada saiu: o código volta a valer para o reenvio. */
    public function release(User $user, ?string $key): void
    {
        if ($this->valid($key)) {
            Cache::forget($this->cacheKey($user, $key));
        }
    }

    /** @phpstan-assert-if-true non-empty-string $key */
    private function valid(?string $key): bool
    {
        return $key !== null && preg_match('/^[A-Za-z0-9-]{1,64}\z/', $key) === 1;
    }

    private function cacheKey(User $user, string $key): string
    {
        return "send-key:{$user->id}:{$key}";
    }
}
