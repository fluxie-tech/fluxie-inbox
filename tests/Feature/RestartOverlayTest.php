<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestartOverlayTest extends TestCase
{
    use RefreshDatabase;

    public function test_telas_logadas_trazem_o_aviso_de_reinicio_escondido(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::ADMIN]));

        foreach (['inbox', 'configuracoes.sistema'] as $rota) {
            $this->get(route($rota))
                ->assertOk()
                ->assertSee('data-restart-overlay hidden', false)
                ->assertSee('Reiniciando o sistema. A página volta sozinha.')
                ->assertDontSee('data-update-lost', false);
        }
    }

    public function test_aviso_tem_regiao_de_leitura_sempre_presente_e_o_giro_respeita_movimento_reduzido(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::ADMIN]));

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$this->get(route('inbox'))->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);

        $status = '//*[@data-restart-status][@role="status"][@aria-live="polite"][contains(@class,"sr-only")][not(@hidden)]';
        $this->assertSame(1, $xpath->query($status)->length, 'região de leitura fora do aviso, sem hidden, para o texto ser anunciado');
        $this->assertSame('', trim($xpath->query($status)->item(0)?->textContent ?? 'x'));
        $this->assertSame(0, $xpath->query('//*[@data-restart-overlay]//*[@role="status"]')->length);
        $this->assertSame(0, $xpath->query('//*[@data-restart-overlay][@role="status"]')->length);
        $this->assertSame(1, $xpath->query('//*[@data-restart-overlay]//*[@data-restart-text]')->length);
        $this->assertSame(1, $xpath->query('//*[@data-restart-overlay]//*[contains(@class,"animate-spin")][contains(@class,"motion-reduce:animate-none")]')->length);
    }
}
