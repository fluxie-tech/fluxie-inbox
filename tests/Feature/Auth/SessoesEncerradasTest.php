<?php

namespace Tests\Feature\Auth;

use App\Livewire\Settings\Users;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Desativar ou trocar a senha tira a pessoa dos outros aparelhos: pela sessão aberta ou pelo "lembrar de mim". */
class SessoesEncerradasTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{Closure(User, User): void, Closure(self, User, string): TestResponse<Response>}> */
    public static function casos(): array
    {
        $desativa = fn (User $admin, User $alvo) => Livewire::actingAs($admin)->test(Users::class)->call('toggleActive', $alvo->id);
        $adminTrocaSenha = fn (User $admin, User $alvo) => Livewire::actingAs($admin)->test(Users::class)
            ->call('edit', $alvo->id)->set('password', 'Nova-senha-123!')->call('save')->assertHasNoErrors();
        $pessoaTrocaSenha = fn (User $admin, User $alvo) => Livewire::actingAs($alvo)->test('pages::settings.security')
            ->set('current_password', 'senha-antiga')->set('password', 'Nova-senha-123!')->set('password_confirmation', 'Nova-senha-123!')
            ->call('updatePassword')->assertHasNoErrors();

        // Outro aparelho: sessão aberta com o hash da senha de antes, ou só o cookie do "lembrar de mim".
        $sessao = fn (self $test, User $alvo, string $hashAntigo) => $test->actingAs($alvo->fresh() ?? $alvo)
            ->withSession(['password_hash_web' => $hashAntigo])->get(route('inbox'));
        $cookie = fn (self $test, User $alvo, string $hashAntigo) => $test
            ->withCookie(Auth::guard('web')->getRecallerName(), $alvo->id.'|token|'.$hashAntigo)->get(route('inbox'));

        return [
            'desativado, sessao aberta' => [$desativa, $sessao],
            'desativado, lembrar de mim' => [$desativa, $cookie],
            'admin troca a senha, sessao aberta' => [$adminTrocaSenha, $sessao],
            'a pessoa troca a senha, sessao em outro aparelho' => [$pessoaTrocaSenha, $sessao],
        ];
    }

    /**
     * @param  Closure(User, User): void  $acao
     * @param  Closure(self, User, string): TestResponse<Response>  $outroAparelho
     */
    #[DataProvider('casos')]
    public function test_o_outro_aparelho_volta_para_o_login(Closure $acao, Closure $outroAparelho): void
    {
        $admin = User::factory()->admin()->create();
        $alvo = User::factory()->create(['password' => Hash::make('senha-antiga'), 'remember_token' => 'token']);
        $hashAntigo = $alvo->password;

        $acao($admin, $alvo);
        Auth::forgetGuards();

        $outroAparelho($this, $alvo, $hashAntigo)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_sessao_de_quem_foi_desativado_perde_os_dados_e_troca_o_token(): void
    {
        $response = $this->actingAs(User::factory()->create(['active' => false]))
            ->withSession(['rascunho' => 'texto do cliente', '_token' => 'token-antigo'])
            ->get(route('inbox'))
            ->assertRedirect(route('login'))
            ->assertSessionMissing('rascunho');

        $token = $response->getCookie('XSRF-TOKEN')?->getValue();
        $this->assertNotEmpty($token);
        $this->assertNotSame('token-antigo', $token);
    }

    public function test_quem_nao_mudou_nada_continua_entrando(): void
    {
        $alvo = User::factory()->create();

        $this->actingAs($alvo)->withSession(['password_hash_web' => $alvo->password])->get(route('inbox'))->assertOk();
    }
}
