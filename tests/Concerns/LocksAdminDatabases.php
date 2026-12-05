<?php

namespace Tests\Concerns;

/**
 * Testes que criam e apagam bancos `<ativo>_*`: sem `RefreshDatabase`, o banco ativo é o mesmo em todos os processos da suíte
 * paralela, e um teste apagaria ou contaria os bancos do outro. A trava de sessão do Postgres faz um esperar o outro. O teste
 * precisa da propriedade `$admin`.
 */
trait LocksAdminDatabases
{
    private const ADMIN_DATABASES_LOCK = 'tests:admin-databases';

    /** Apelido próprio: o `AdminDatabase` do comando faz `DB::purge('pgsql_admin')`, o que fecharia a sessão e soltaria a trava. */
    protected function lockAdminDatabases(): void
    {
        $this->admin->connectionTo('postgres', 'pgsql_tests_lock')->select('select pg_advisory_lock(hashtext(?))', [self::ADMIN_DATABASES_LOCK]);
    }

    /**
     * Sobra `<ativo>_antes_*` de uma execução interrompida entraria nas contagens; chamar depois do lock. Os `_restaurando_*` ficam: o
     * `SideDatabaseTest` cria os dele sem a trava, e apagá-los derrubaria o banco de outro processo da suíte paralela.
     */
    protected function dropAdminDatabaseLeftovers(): void
    {
        foreach ($this->admin->stored() as $left) {
            $this->admin->drop($left->name);
        }
    }

    protected function unlockAdminDatabases(): void
    {
        $this->admin->connectionTo('postgres', 'pgsql_tests_lock')->select('select pg_advisory_unlock(hashtext(?))', [self::ADMIN_DATABASES_LOCK]);
    }
}
