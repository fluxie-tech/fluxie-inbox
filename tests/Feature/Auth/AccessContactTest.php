<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Settings\SettingStore;
use App\Support\AccessContact;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessContactTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $name, string $createdAt = '2026-01-01 10:00:00', bool $active = true): User
    {
        $user = User::factory()->admin()->create(['name' => $name, 'active' => $active]);
        $user->forceFill(['created_at' => $createdAt])->save();

        return $user;
    }

    private function choose(int $id): void
    {
        SettingStore::put('company.access_contact_user_id', $id);
    }

    public function test_o_escolhido_ativo_e_admin_aparece(): void
    {
        $this->admin('Antigo Admin');
        $escolhido = $this->admin('Novo Admin', '2026-06-01 10:00:00');
        $this->choose($escolhido->id);

        $this->assertSame($escolhido->id, AccessContact::user()?->id);
    }

    /** @return array<string, array{Closure(User): void}> */
    public static function escolhidoQueDeixouDeServir(): array
    {
        return [
            'virou supervisor' => [fn (User $escolhido) => $escolhido->update(['role' => UserRole::SUPERVISOR])],
            'ficou inativo' => [fn (User $escolhido) => $escolhido->update(['active' => false])],
        ];
    }

    /** @param  Closure(User): void  $desqualifica */
    #[DataProvider('escolhidoQueDeixouDeServir')]
    public function test_escolhido_que_deixou_de_servir_cai_no_admin_ativo_mais_antigo(Closure $desqualifica): void
    {
        $antigo = $this->admin('Antigo Admin');
        $escolhido = $this->admin('Novo Admin', '2026-06-01 10:00:00');
        $this->choose($escolhido->id);
        $desqualifica($escolhido);

        $this->assertSame($antigo->id, AccessContact::user()?->id);
    }

    public function test_escolhido_excluido_cai_no_admin_ativo_mais_antigo(): void
    {
        $antigo = $this->admin('Antigo Admin');
        $this->choose(999999);

        $this->assertSame($antigo->id, AccessContact::user()?->id);
    }

    public function test_empate_de_criacao_fica_com_o_menor_id(): void
    {
        $primeiro = $this->admin('Primeiro Admin');
        $this->admin('Segundo Admin');

        $this->assertSame($primeiro->id, AccessContact::user()?->id);
    }

    public function test_sem_admin_ativo_nao_ha_contato(): void
    {
        $this->admin('Admin Inativo', active: false);

        $this->assertNull(AccessContact::user());
        $this->assertNull(AccessContact::firstName());
    }

    public function test_primeiro_nome_ignora_espacos_e_nbsp_nas_pontas(): void
    {
        $this->admin("\u{00A0} Jessé Pasqualin ");

        $this->assertSame('Jessé', AccessContact::firstName());
    }

    public function test_primeiro_nome_do_escolhido(): void
    {
        $this->admin('Antigo Admin');
        $this->choose($this->admin('Marina Costa', '2026-06-01 10:00:00')->id);

        $this->assertSame('Marina', AccessContact::firstName());
    }

    public function test_nome_so_de_espacos_nao_tem_primeiro_nome(): void
    {
        $this->admin("  \u{00A0} ");

        $this->assertNull(AccessContact::firstName());
    }
}
