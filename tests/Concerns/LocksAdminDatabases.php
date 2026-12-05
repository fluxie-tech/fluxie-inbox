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

    protected function lockAdminDatabases(): void
    {
        $this->admin->connection()->select('select pg_advisory_lock(hashtext(?))', [self::ADMIN_DATABASES_LOCK]);
    }

    protected function unlockAdminDatabases(): void
    {
        $this->admin->connection()->select('select pg_advisory_unlock(hashtext(?))', [self::ADMIN_DATABASES_LOCK]);
    }
}
