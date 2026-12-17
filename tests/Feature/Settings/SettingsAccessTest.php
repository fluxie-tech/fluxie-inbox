<?php

namespace Tests\Feature\Settings;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Quem entra em cada tela de /configuracoes: a regra mora em routes/web.php (middleware can:admin e can:supervisor). */
class SettingsAccessTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, UserRole|null, int}> */
    public static function acessos(): array
    {
        return [
            'horario / supervisor' => ['/configuracoes/horario', UserRole::SUPERVISOR, 403],
            'horario / atendente' => ['/configuracoes/horario', UserRole::ATENDENTE, 403],
            'canais / supervisor' => ['/configuracoes/canais', UserRole::SUPERVISOR, 403],
            'canais / atendente' => ['/configuracoes/canais', UserRole::ATENDENTE, 403],
            'empresa / supervisor' => ['/configuracoes/empresa', UserRole::SUPERVISOR, 403],
            'empresa / atendente' => ['/configuracoes/empresa', UserRole::ATENDENTE, 403],
            'empresa / admin' => ['/configuracoes/empresa', UserRole::ADMIN, 200],
            'retencao / supervisor' => ['/configuracoes/retencao', UserRole::SUPERVISOR, 403],
            'retencao / admin' => ['/configuracoes/retencao', UserRole::ADMIN, 200],
            'backups / visitante' => ['/configuracoes/backups', null, 302],
            'backups / supervisor' => ['/configuracoes/backups', UserRole::SUPERVISOR, 403],
            'backups / atendente' => ['/configuracoes/backups', UserRole::ATENDENTE, 403],
            'backups / admin' => ['/configuracoes/backups', UserRole::ADMIN, 200],
            'setores / supervisor' => ['/configuracoes/setores', UserRole::SUPERVISOR, 403],
            'setores / atendente' => ['/configuracoes/setores', UserRole::ATENDENTE, 403],
            'respostas-rapidas / atendente' => ['/configuracoes/respostas-rapidas', UserRole::ATENDENTE, 403],
            'respostas-rapidas / supervisor' => ['/configuracoes/respostas-rapidas', UserRole::SUPERVISOR, 200],
            'etiquetas / atendente' => ['/configuracoes/etiquetas', UserRole::ATENDENTE, 403],
            'etiquetas / supervisor' => ['/configuracoes/etiquetas', UserRole::SUPERVISOR, 200],
            'usuarios / atendente' => ['/configuracoes/usuarios', UserRole::ATENDENTE, 403],
            'usuarios / supervisor' => ['/configuracoes/usuarios', UserRole::SUPERVISOR, 200],
            'usuarios / admin' => ['/configuracoes/usuarios', UserRole::ADMIN, 200],
        ];
    }

    #[DataProvider('acessos')]
    public function test_cada_papel_entra_ou_e_barrado(string $path, ?UserRole $role, int $status): void
    {
        if ($role !== null) {
            $this->actingAs(User::factory()->create(['role' => $role]));
        }

        $response = $this->get($path)->assertStatus($status);

        if ($role === null) {
            $response->assertRedirect('/login');
        }
    }
}
