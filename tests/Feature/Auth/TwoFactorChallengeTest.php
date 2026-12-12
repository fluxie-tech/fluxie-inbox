<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorChallengeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
    }

    public function test_two_factor_challenge_redirects_to_login_when_not_authenticated(): void
    {
        $response = $this->get(route('two-factor.login'));

        $response->assertRedirect(route('login'));
    }

    /** @return array<string, array{string, string}> */
    public static function codigosInvalidos(): array
    {
        return [
            'código do app' => ['code', 'Código inválido. Confira no app autenticador.'],
            'código de recuperação' => ['recovery_code', 'Código de recuperação inválido.'],
        ];
    }

    #[DataProvider('codigosInvalidos')]
    public function test_codigo_errado_volta_ao_desafio_com_a_mensagem_em_portugues(string $campo, string $mensagem): void
    {
        $segredo = app(Google2FA::class)->generateSecretKey();
        $user = User::factory()->withTwoFactor()->create(['two_factor_secret' => encrypt($segredo)]);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->post(route('two-factor.login.store'), [$campo => '000000'])
            ->assertRedirect(route('two-factor.login'))
            ->assertSessionHasErrors([$campo => $mensagem]);

        $this->assertGuest();
    }

    public function test_codigo_certo_do_app_entra(): void
    {
        $segredo = app(Google2FA::class)->generateSecretKey();
        $user = User::factory()->withTwoFactor()->create(['two_factor_secret' => encrypt($segredo)]);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->post(route('two-factor.login.store'), ['code' => app(Google2FA::class)->getCurrentOtp($segredo)])
            ->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_two_factor_challenge_can_be_rendered(): void
    {
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->withTwoFactor()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('two-factor.login'));
    }
}
