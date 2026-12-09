<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Livewire\Settings\Users;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Desativar ou trocar a senha derruba as outras sessões e o "lembrar de mim" da pessoa. */
class SessoesEncerradasTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{Closure(User, User): void}> */
    public static function acoes(): array
    {
        return [
            'admin desativa' => [fn (User $admin, User $alvo) => Livewire::actingAs($admin)->test(Users::class)->call('toggleActive', $alvo->id)],
            'admin troca a senha' => [fn (User $admin, User $alvo) => Livewire::actingAs($admin)->test(Users::class)
                ->call('edit', $alvo->id)->set('password', 'Nova-senha-123!')->call('save')->assertHasNoErrors()],
            'a pessoa troca a propria senha' => [fn (User $admin, User $alvo) => Livewire::actingAs($alvo)->test('pages::settings.security')
                ->set('current_password', 'senha-antiga')->set('password', 'Nova-senha-123!')->set('password_confirmation', 'Nova-senha-123!')
                ->call('updatePassword')->assertHasNoErrors()],
        ];
    }

    /** @param  Closure(User, User): void  $acao */
    #[DataProvider('acoes')]
    public function test_derruba_as_outras_sessoes_e_o_lembrar_de_mim(Closure $acao): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $alvo = User::factory()->create(['role' => UserRole::ATENDENTE, 'password' => Hash::make('senha-antiga'), 'remember_token' => 'token-antigo']);
        $cookie = $alvo->id.'|token-antigo|'.$alvo->password;
        DB::table('sessions')->insert(['id' => 'outro-aparelho', 'user_id' => $alvo->id, 'payload' => 'x', 'last_activity' => time()]);

        $acao($admin, $alvo);
        Auth::forgetGuards();

        $this->assertFalse(DB::table('sessions')->where('id', 'outro-aparelho')->exists());
        $this->withCookie(Auth::guard('web')->getRecallerName(), $cookie)->get(route('inbox'))->assertRedirect(route('login'));
    }
}
