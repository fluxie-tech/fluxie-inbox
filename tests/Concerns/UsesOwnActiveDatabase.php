<?php

namespace Tests\Concerns;

use App\Services\Backup\Restore\AdminDatabase;
use Illuminate\Support\Facades\DB;

use function getenv;
use function is_string;

/**
 * Testes que criam, apagam e trocam bancos `<ativo>_*` sem `RefreshDatabase`: o ativo seria o mesmo banco em todas as threads do
 * Infection, que rodam a mesma classe ao mesmo tempo, e uma esbarraria nos bancos da outra (ou um mutante que apaga o ativo
 * derrubaria as outras e contaria morte falsa). Aqui o ativo vira um banco vazio só desta thread (`TEST_TOKEN`), criado se faltar.
 */
trait UsesOwnActiveDatabase
{
    protected function useOwnActiveDatabase(): void
    {
        $token = getenv('TEST_TOKEN');
        $name = config()->string('database.connections.pgsql.database').'_adm'.(is_string($token) && $token !== '' ? '_'.$token : '');
        $admin = new AdminDatabase;

        if (! $admin->exists($name)) {
            $admin->connection()->statement('CREATE DATABASE "'.$name.'" TEMPLATE template0');
        }

        $admin->forget('pgsql_admin');
        config(['database.connections.pgsql.database' => $name]);
        DB::purge('pgsql');
    }
}
