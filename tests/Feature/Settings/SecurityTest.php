<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Features;
use Laravel\Passkeys\Passkey;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_column;
use function json_encode;
use function time;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);
        Features::passkeys([
            'confirmPassword' => true,
        ]);
    }

    public function test_security_settings_page_can_be_rendered(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'));

        $response->assertOk();

        Livewire::test('pages::settings.security')
            ->assertSet('canManageTwoFactor', true)
            ->assertSet('canManagePasskeys', true)
            ->assertSet('twoFactorEnabled', false);
    }

    public function test_security_settings_page_requires_password_confirmation_when_enabled(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('security.edit'));

        $response->assertRedirect(route('password.confirm'));
    }

    public function test_security_settings_page_renders_without_two_factor_when_feature_is_disabled(): void
    {
        config(['fortify.features' => []]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertOk();

        Livewire::test('pages::settings.security')
            ->assertSet('canManageTwoFactor', false)
            ->assertSet('canManagePasskeys', false);
    }

    public function test_two_factor_authentication_disabled_when_confirmation_abandoned_between_requests(): void
    {
        $user = User::factory()->create();

        $user->forceFill([
            'two_factor_secret' => encrypt('test-secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['code1', 'code2'])),
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->actingAs($user);

        $component = Livewire::test('pages::settings.security');

        $component->assertSet('twoFactorEnabled', false);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
        ]);
    }

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('password'),
        ]);

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.security')
            ->set('current_password', 'password')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'new-password')
            ->call('updatePassword');

        $response->assertHasNoErrors();

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    public function test_senha_trocada_avisa_a_tela_para_fechar_o_formulario(): void
    {
        $this->actingAs(User::factory()->create(['password' => Hash::make('password')]));

        Livewire::test('pages::settings.security')
            ->set('current_password', 'password')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'new-password')
            ->call('updatePassword')
            ->assertDispatched('password-updated');
    }

    public function test_senha_recusada_nao_fecha_o_formulario(): void
    {
        $this->actingAs(User::factory()->create(['password' => Hash::make('password')]));

        Livewire::test('pages::settings.security')
            ->set('current_password', 'errada')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'new-password')
            ->call('updatePassword')
            ->assertNotDispatched('password-updated');
    }

    public function test_senha_atual_errada_nao_apaga_a_senha_nova_digitada(): void
    {
        $this->actingAs(User::factory()->create(['password' => Hash::make('password')]));

        Livewire::test('pages::settings.security')
            ->set('current_password', 'errada')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'new-password')
            ->call('updatePassword')
            ->assertSet('current_password', '')
            ->assertSet('password', 'new-password')
            ->assertSet('password_confirmation', 'new-password');
    }

    public function test_dona_remove_a_propria_chave_de_acesso(): void
    {
        $user = User::factory()->create();
        $passkey = $this->passkeyDe($user, 'Notebook');
        $outra = $this->passkeyDe($user, 'Celular');
        $this->actingAs($user);

        Livewire::test('pages::settings.security')
            ->call('deletePasskey', $passkey->id)
            ->assertSet('passkeys', fn (array $lista) => array_column($lista, 'name') === ['Celular']);

        $this->assertDatabaseMissing('passkeys', ['id' => $passkey->id]);
        $this->assertDatabaseHas('passkeys', ['id' => $outra->id]);
    }

    public function test_nao_remove_chave_de_acesso_de_outra_pessoa(): void
    {
        $alheia = $this->passkeyDe(User::factory()->create(), 'Da outra');
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::settings.security')
            ->call('deletePasskey', $alheia->id)
            ->assertNotFound();

        $this->assertDatabaseHas('passkeys', ['id' => $alheia->id]);
    }

    public function test_desligar_as_duas_etapas_apaga_o_segredo(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->actingAs($user);

        Livewire::test('pages::settings.security')
            ->assertSet('twoFactorEnabled', true)
            ->call('disable')
            ->assertSet('twoFactorEnabled', false);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'two_factor_secret' => null, 'two_factor_confirmed_at' => null]);
    }

    public function test_duas_etapas_confirmadas_aparecem_como_ligadas(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::settings.security')
            ->assertSet('twoFactorEnabled', false)
            ->dispatch('two-factor-enabled')
            ->assertSet('twoFactorEnabled', true);
    }

    /** @return array<string, array{0: Closure(): CarbonInterface, 1: string}> */
    public static function criacaoDaChave(): array
    {
        return [
            'agora mesmo' => [fn () => now(), 'agora'],
            'relógio do servidor atrasado em 30 s' => [fn () => now()->addSeconds(30), 'agora'],
            'há três minutos' => [fn () => now()->subMinutes(3), 'há 3 minutos'],
        ];
    }

    #[DataProvider('criacaoDaChave')]
    public function test_chave_de_acesso_mostra_quando_foi_criada(Closure $criadaEm, string $texto): void
    {
        $user = User::factory()->create();
        $passkey = $this->passkeyDe($user, 'Notebook');
        $passkey->forceFill(['created_at' => $criadaEm()])->save();
        $this->actingAs($user);

        Livewire::test('pages::settings.security')
            ->assertSet('passkeys', fn (array $lista) => $lista[0]['created_at_diff'] === $texto);
    }

    public function test_remover_chave_de_acesso_avisa_com_toast(): void
    {
        $user = User::factory()->create();
        $passkey = $this->passkeyDe($user, 'Notebook');
        $this->actingAs($user);

        Livewire::test('pages::settings.security')
            ->call('deletePasskey', $passkey->id)
            ->assertDispatched('toast-show', fn (string $event, array $params): bool => ($params['slots']['text'] ?? null) === 'Chave de acesso removida.');
    }

    private function passkeyDe(User $user, string $nome): Passkey
    {
        return $user->passkeys()->create(['name' => $nome, 'credential_id' => 'cred-'.$nome.$user->id, 'credential' => ['id' => 'x']]);
    }

    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('password'),
        ]);

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.security')
            ->set('current_password', 'wrong-password')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'new-password')
            ->call('updatePassword');

        $response->assertHasErrors(['current_password']);
    }
}
