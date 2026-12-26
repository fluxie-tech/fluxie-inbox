<?php

namespace Tests\Feature\Setup;

use App\Models\Sector;
use App\Models\Tag;
use App\Models\User;
use App\Services\Setup\SetupState;
use App\Settings\SettingStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Tests\TestCase;

class SetupStateTest extends TestCase
{
    use RefreshDatabase;

    public function test_marcar_concluido_grava_no_banco_e_no_cache(): void
    {
        $this->startFreshInstall();

        SetupState::markConcluded();
        Cache::forget(SetupState::CONCLUDED);

        $this->assertTrue(SettingStore::get(SetupState::CONCLUDED));
        $this->assertTrue(SetupState::concluded());
        $this->assertTrue(Cache::get(SetupState::CONCLUDED));
    }

    public function test_passo_invalido_e_recusado(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SetupState::setStep('qualquer');
    }

    public function test_segmento_invalido_e_recusado(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SetupState::setSegment('qualquer');
    }

    public function test_has_admin_ignora_atendente_e_supervisor(): void
    {
        User::factory()->create();
        User::factory()->supervisor()->create();
        $this->assertFalse(SetupState::hasAdmin());

        User::factory()->admin()->create(['active' => false]);
        $this->assertTrue(SetupState::hasAdmin());
    }

    public function test_migracao_marca_instalacao_com_usuario_e_instala_padroes_que_faltam(): void
    {
        $this->startFreshInstall();
        User::factory()->create();

        $this->migracao()->up();

        $this->assertTrue(SetupState::concluded());
        $this->assertSame(5, Sector::query()->count());
        $this->assertSame(15, Tag::query()->count());
    }

    public function test_migracao_deixa_banco_vazio_sem_marca(): void
    {
        $this->startFreshInstall();

        $this->migracao()->up();

        $this->assertFalse(SetupState::concluded());
        $this->assertSame(0, Sector::query()->count());
    }

    private function migracao(): object
    {
        return require database_path('migrations/2026_11_17_000001_mark_existing_installs_as_set_up.php');
    }
}
