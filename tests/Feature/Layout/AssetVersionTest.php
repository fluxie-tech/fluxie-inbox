<?php

namespace Tests\Feature\Layout;

use App\Models\User;
use App\Support\AssetVersion;
use Composer\InstalledVersions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

use function json_encode;
use function str_ends_with;
use function sys_get_temp_dir;
use function uniqid;

class AssetVersionTest extends TestCase
{
    use RefreshDatabase;

    private string $publicDir;

    private string $originalPublicPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalPublicPath = public_path();
        $this->publicDir = sys_get_temp_dir().'/asset-version-'.uniqid();
        File::ensureDirectoryExists($this->publicDir.'/build');
        app()->usePublicPath($this->publicDir);
    }

    protected function tearDown(): void
    {
        app()->usePublicPath($this->originalPublicPath);
        File::deleteDirectory($this->publicDir);

        parent::tearDown();
    }

    private function manifesto(string $extra = ''): void
    {
        $entry = fn (string $file) => ['file' => $file, 'isEntry' => true, 'src' => $file];
        File::put($this->publicDir.'/build/manifest.json', json_encode([
            'resources/css/app.css' => $entry('assets/app.css'),
            'resources/js/app.js' => $entry('assets/app.js'),
            'extra' => $extra,
        ]));
    }

    public function test_sem_manifesto_nao_ha_versao_nem_meta_nem_cabecalho(): void
    {
        $this->assertNull(AssetVersion::current());

        $resposta = $this->actingAs(User::factory()->create())->get(route('profile.edit', absolute: false));

        $resposta->assertHeaderMissing('X-App-Version');
        $this->assertStringNotContainsString('name="app-version"', (string) $resposta->getContent());
    }

    public function test_com_manifesto_a_pagina_e_a_resposta_levam_a_mesma_versao(): void
    {
        $this->manifesto();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{12}$/', AssetVersion::current());

        $resposta = $this->actingAs(User::factory()->create())->get(route('profile.edit', absolute: false));

        $resposta->assertHeader('X-App-Version', AssetVersion::current());
        $resposta->assertSee('<meta name="app-version" content="'.AssetVersion::current().'">', false);
    }

    public function test_versao_muda_quando_o_manifesto_muda(): void
    {
        $this->manifesto('a');
        $primeira = AssetVersion::current();

        $this->manifesto('b');

        $this->assertNotSame($primeira, AssetVersion::current());
    }

    public function test_a_versao_junta_o_manifesto_e_as_versoes_do_livewire_e_do_flux_nessa_ordem(): void
    {
        $this->manifesto();

        $this->assertSame(
            AssetVersion::fingerprint(Vite::manifestHash(), InstalledVersions::getPrettyVersion('livewire/livewire'), InstalledVersions::getPrettyVersion('livewire/flux')),
            AssetVersion::current(),
        );
        $this->assertNotSame(
            AssetVersion::fingerprint(Vite::manifestHash(), InstalledVersions::getPrettyVersion('livewire/flux'), InstalledVersions::getPrettyVersion('livewire/livewire')),
            AssetVersion::current(),
        );
    }

    public function test_a_impressao_digital_une_as_partes_com_barra_e_corta_em_doze(): void
    {
        $this->assertSame('c74a3276c7e3', AssetVersion::fingerprint('a', 'b', 'c'));
        $this->assertSame('86f7e437faa5', AssetVersion::fingerprint('a'));
    }

    public function test_rota_de_update_do_livewire_passa_pelo_grupo_web(): void
    {
        $rota = collect(Route::getRoutes()->getRoutes())
            ->first(fn ($r) => str_ends_with((string) $r->getName(), 'livewire.update'));

        $this->assertNotNull($rota);
        $this->assertContains('web', $rota->gatherMiddleware());
    }
}
