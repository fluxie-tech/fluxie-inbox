<?php

namespace Tests\Unit;

use App\Settings\GoogleSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_lembra_a_ultima_conta(): void
    {
        $this->assertNull(GoogleSettings::lastAccountEmail());

        GoogleSettings::rememberAccount('fluxie@gmail.com');

        $this->assertSame('fluxie@gmail.com', GoogleSettings::lastAccountEmail());
    }
}
