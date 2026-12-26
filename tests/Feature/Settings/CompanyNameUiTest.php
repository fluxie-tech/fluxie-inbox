<?php

namespace Tests\Feature\Settings;

use App\Settings\SettingStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyNameUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_titulo_e_meta_usam_o_nome_da_empresa(): void
    {
        SettingStore::put('company.name', 'Metalúrgica Teste');

        $this->get('/login')
            ->assertOk()
            ->assertSee('Metalúrgica Teste')
            ->assertSee('Atendimento via WhatsApp da Metalúrgica Teste', false);
    }
}
