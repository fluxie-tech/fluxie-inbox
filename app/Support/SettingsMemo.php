<?php

namespace App\Support;

use App\Models\Setting;
use Closure;
use Illuminate\Container\Attributes\Scoped;

use function array_key_exists;

/**
 * As configurações já lidas nesta requisição ou job: a mesma chave era consultada até 19 vezes por página. Registrada como
 * `scoped`, então o worker da fila começa cada job limpo. Fica na memória, não no Redis: um restore troca o banco por baixo.
 */
#[Scoped]
final class SettingsMemo
{
    /** @var array<string, Setting|null> */
    private array $rows = [];

    /** @param  Closure(): ?Setting  $load */
    public function remember(string $key, Closure $load): ?Setting
    {
        if (! array_key_exists($key, $this->rows)) {
            $this->rows[$key] = $load();
        }

        return $this->rows[$key];
    }

    public function forget(string ...$keys): void
    {
        foreach ($keys as $key) {
            unset($this->rows[$key]);
        }
    }
}
