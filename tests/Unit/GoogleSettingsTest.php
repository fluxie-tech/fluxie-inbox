<?php

namespace Tests\Unit;

use App\Settings\GoogleSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_cadastro_automatico_nasce_desligado_e_liga_e_desliga(): void
    {
        $this->assertFalse(GoogleSettings::autoCreate());

        GoogleSettings::setAutoCreate(true);
        $this->assertTrue(GoogleSettings::autoCreate());

        GoogleSettings::setAutoCreate(false);
        $this->assertFalse(GoogleSettings::autoCreate());
    }

    public function test_lembra_a_ultima_conta(): void
    {
        $this->assertNull(GoogleSettings::lastAccountEmail());

        GoogleSettings::rememberAccount('fluxie@gmail.com');

        $this->assertSame('fluxie@gmail.com', GoogleSettings::lastAccountEmail());
    }
}
