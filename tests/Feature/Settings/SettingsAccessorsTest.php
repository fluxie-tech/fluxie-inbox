<?php

namespace Tests\Feature\Settings;

use App\Models\Setting;
use App\Settings\CallSettings;
use App\Settings\CompanySettings;
use App\Settings\SettingStore;
use App\Settings\UpdateSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** O que cada leitor devolve para o que está guardado: o valor certo, e o padrão (ou `null`) para lixo, vazio e fora da faixa. */
class SettingsAccessorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_assinatura_e_consulta_de_versao_ligadas_por_padrao_e_so_o_false_desliga(): void
    {
        $this->assertTrue(CompanySettings::signatureEnabled());
        $this->assertTrue(UpdateSettings::checkEnabled());

        SettingStore::put('company.signature_enabled', false);
        UpdateSettings::setCheckEnabled(false);
        $this->assertFalse(CompanySettings::signatureEnabled());
        $this->assertFalse(UpdateSettings::checkEnabled());

        SettingStore::put('company.signature_enabled', true);
        UpdateSettings::setCheckEnabled(true);
        $this->assertTrue(CompanySettings::signatureEnabled());
        $this->assertTrue(UpdateSettings::checkEnabled());
    }

    public function test_texto_da_resposta_automatica_e_reconhecido_mesmo_com_espacos_guardados(): void
    {
        SettingStore::put('calls.message', "  Sem ligações.  \n");

        $this->assertTrue(CallSettings::isReplyText('Sem ligações.'));
        $this->assertTrue(CallSettings::isReplyText("\tSem ligações. "));
        $this->assertFalse(CallSettings::isReplyText('Outra coisa'));
    }

    public function test_token_que_a_chave_do_app_nao_abre_mais_vale_como_nao_salvo(): void
    {
        Setting::query()->create(['key' => 'update.token', 'value' => 'cifrado-com-outra-chave', 'type' => 'secret']);

        $this->assertNull(UpdateSettings::token());
    }
}
