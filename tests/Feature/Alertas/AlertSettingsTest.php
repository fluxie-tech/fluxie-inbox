<?php

namespace Tests\Feature\Alertas;

use App\Models\User;
use App\Support\AlertSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AlertSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_nulo_e_lixo_caem_nos_padroes(): void
    {
        $padrao = AlertSettings::fromArray(null);

        $this->assertSame(70, $padrao->volume);
        $this->assertTrue($padrao->soundMessage && $padrao->soundQueue && $padrao->soundAssigned && $padrao->soundSla && $padrao->repeat);
        $this->assertFalse($padrao->desktopNotifications);
        $this->assertSame(100, AlertSettings::fromArray(['volume' => 500])->volume);
        $this->assertSame(0, AlertSettings::fromArray(['volume' => -3])->volume);
        $this->assertNull(AlertSettings::fromArray(['mute_critical_until' => 'xx'])->muteCriticalUntil);
        $this->assertSame(70, AlertSettings::fromArray(['volume' => 'abc'])->volume);
    }

    public function test_volume_numerico_em_texto_ou_fracionado_vira_inteiro(): void
    {
        $this->assertSame(55, AlertSettings::fromArray(['volume' => '55'])->volume);
        $this->assertSame(55, AlertSettings::fromArray(['volume' => 55.7])->volume);
        $this->assertSame(100, AlertSettings::fromArray(['volume' => '100'])->volume);
        $this->assertSame(0, AlertSettings::fromArray(['volume' => 0])->volume);
    }

    public function test_instante_vazio_ou_que_nao_e_texto_nao_silencia(): void
    {
        $this->assertNull(AlertSettings::fromArray(['mute_critical_until' => ''])->muteCriticalUntil);
        $this->assertNull(AlertSettings::fromArray(['mute_critical_until' => 123])->muteCriticalUntil);
        $this->assertNull(AlertSettings::fromArray(['mute_critical_until' => ['x']])->muteCriticalUntil);
    }

    public function test_to_array_guarda_cada_chave_com_o_valor_certo(): void
    {
        $s = AlertSettings::fromArray(['sound' => ['message' => false, 'sla' => false], 'volume' => 40, 'repeat' => false, 'desktop_notifications' => true, 'mute_critical_until' => '2026-10-30T12:15:00+00:00']);

        $this->assertSame([
            'sound' => ['message' => false, 'queue' => true, 'assigned' => true, 'sla' => false],
            'volume' => 40,
            'repeat' => false,
            'desktop_notifications' => true,
            'mute_critical_until' => '2026-10-30T12:15:00+00:00',
        ], $s->toArray());
        $this->assertNull(AlertSettings::fromArray(null)->toArray()['mute_critical_until']);
    }

    public function test_cada_som_e_desligavel_pelo_formato_do_spec(): void
    {
        $s = AlertSettings::fromArray(['sound' => ['sla' => false], 'repeat' => false]);

        $this->assertFalse($s->soundSla);
        $this->assertFalse($s->repeat);
        $this->assertTrue($s->soundMessage);
        $this->assertFalse($s->toArray()['sound']['sla']);
    }

    public function test_silencio_vale_ate_o_instante(): void
    {
        Carbon::setTestNow('2026-10-30 12:00:00');
        $s = AlertSettings::fromArray(['mute_critical_until' => '2026-10-30 12:15:00']);

        $this->assertTrue($s->criticalMuted());

        Carbon::setTestNow('2026-10-30 12:15:01');
        $this->assertFalse($s->criticalMuted());
    }

    public function test_usuario_novo_tem_padroes(): void
    {
        $this->assertSame(70, User::factory()->create()->alertSettings()->volume);
    }
}
