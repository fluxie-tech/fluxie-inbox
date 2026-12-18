<?php

namespace Tests\Feature\Settings;

use App\Models\Setting;
use App\Settings\WahaSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

use function hash_hmac;
use function json_encode;

class SettingStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_guarda_e_le_tipos_simples(): void
    {
        Setting::put('app.retention_days', 90, 'int');
        Setting::put('app.auto_close', true, 'bool');
        Setting::put('app.hours', ['mon' => '08:00-18:00'], 'json');

        $this->assertSame(90, Setting::get('app.retention_days'));
        $this->assertTrue(Setting::get('app.auto_close'));
        $this->assertSame(['mon' => '08:00-18:00'], Setting::get('app.hours'));
    }

    /** A leitura é lembrada na requisição ou no job; gravar e apagar valem na hora. */
    public function test_gravar_e_apagar_valem_na_leitura_seguinte(): void
    {
        Setting::put('company.name', 'Antiga');
        $this->assertSame('Antiga', Setting::get('company.name'));

        Setting::put('company.name', 'Nova');
        $this->assertSame('Nova', Setting::get('company.name'));

        Setting::forget('company.name');
        $this->assertSame('padrão', Setting::get('company.name', 'padrão'));
    }

    public function test_valor_gravado_por_outro_processo_vale_no_job_seguinte(): void
    {
        Setting::put('company.name', 'Antiga');
        $this->assertSame('Antiga', Setting::get('company.name'));

        DB::table('settings')->where('key', 'company.name')->update(['value' => json_encode('Nova')]);
        $this->app->forgetScopedInstances(); // o worker da fila faz isso entre um job e outro

        $this->assertSame('Nova', Setting::get('company.name'));
    }

    public function test_segredo_nao_fica_em_texto_puro_no_banco(): void
    {
        Setting::put('waha.api_key', 'chave-super-secreta', 'secret');

        $raw = DB::table('settings')->where('key', 'waha.api_key')->value('value');

        $this->assertNotSame('chave-super-secreta', $raw);
        $this->assertSame('chave-super-secreta', Setting::get('waha.api_key'));
    }

    public function test_waha_settings_le_o_ambiente_e_deriva_o_segredo_do_webhook(): void
    {
        config(['services.waha.url' => 'http://waha:3000/', 'services.waha.key' => 'chave']);

        $this->assertSame('http://waha:3000', WahaSettings::baseUrl());
        $this->assertSame('chave', WahaSettings::apiKey());
        $this->assertSame(hash_hmac('sha256', 'waha-webhook', config('app.key')), WahaSettings::webhookSecret());
    }
}
