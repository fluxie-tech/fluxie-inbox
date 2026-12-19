<?php

namespace Tests\Feature\Components;

use App\Models\User;
use App\Services\Media\AvatarImage;
use App\Settings\CompanySettings;
use App\Settings\SettingStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function imagecreatetruecolor;
use function imagepng;
use function ob_get_clean;
use function ob_start;

class AvatarComponentTest extends TestCase
{
    use RefreshDatabase;

    private function logo(): void
    {
        Storage::fake(config()->string('media.disk'));
        $image = imagecreatetruecolor(40, 40);
        ob_start();
        imagepng($image);

        CompanySettings::setLogo((new AvatarImage)->fromBinary((string) ob_get_clean(), 64));
    }

    public function test_com_src_renderiza_img_e_um_nome_acessivel_so(): void
    {
        $this->blade('<x-avatar src="/foto.webp" name="Maria Souza" />')
            ->assertSee('role="img"', false)
            ->assertSee('aria-label="Maria Souza"', false)
            ->assertSee('src="/foto.webp"', false);
    }

    public function test_sem_src_renderiza_monograma_com_iniciais_e_nome_acessivel(): void
    {
        $this->blade('<x-avatar name="Maria Souza" />')
            ->assertDontSee('<img', false)
            ->assertSee('MS')
            ->assertSee('aria-label="Maria Souza"', false);
    }

    public function test_single_usa_so_a_inicial(): void
    {
        $this->blade('<x-avatar name="Zeta Corp" single />')->assertSee('select-none">Z<', false);
    }

    /** Decorativo ou sem nome: some para o leitor de tela, sem rótulo vazio. */
    #[DataProvider('semNomeAcessivel')]
    public function test_decorativo_some_para_o_leitor_de_tela(string $blade): void
    {
        $this->blade($blade)
            ->assertSee('aria-hidden="true"', false)
            ->assertDontSee('aria-label', false);
    }

    /** @return array<string, array{string}> */
    public static function semNomeAcessivel(): array
    {
        return [
            'decorativo' => ['<x-avatar name="Zeta" decorative />'],
            'nome vazio' => ['<x-avatar name="" />'],
        ];
    }

    public function test_menu_mostra_monograma_sem_logo_e_o_logo_quando_existe(): void
    {
        SettingStore::put('company.name', 'Zeta Ltda');
        $user = User::factory()->create();

        $this->actingAs($user)->get('/inbox')->assertOk()->assertSee('select-none">Z<', false)->assertDontSee('/marca/logo', false);

        $this->logo();

        $this->actingAs($user)->get('/inbox')->assertOk()->assertSee('/marca/logo', false);
    }

    public function test_login_mostra_o_logo_da_empresa(): void
    {
        $this->logo();

        $this->get('/login')->assertOk()->assertSee('/marca/logo', false);
    }

    public function test_menu_do_usuario_usa_a_foto_dele(): void
    {
        Storage::fake(config()->string('media.disk'));
        $image = imagecreatetruecolor(40, 40);
        ob_start();
        imagepng($image);
        $user = User::factory()->create();
        $user->setAvatar((new AvatarImage)->fromBinary((string) ob_get_clean(), 64));

        $this->actingAs($user)->get('/inbox')->assertOk()->assertSee('/avatares/users/'.$user->id, false);
    }
}
