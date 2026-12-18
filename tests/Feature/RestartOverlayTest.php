<?php

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestartOverlayTest extends TestCase
{
    use RefreshDatabase;

    public function test_telas_logadas_trazem_o_aviso_de_reinicio(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach (['inbox', 'configuracoes.sistema'] as $rota) {
            $this->get(route($rota))
                ->assertOk()
                ->assertSee('Reiniciando o sistema. A página volta sozinha.');
        }
    }

    /** O texto do aviso é anunciado por uma região de leitura que já existe na página, não pelo próprio aviso (que nasce escondido). */
    public function test_aviso_e_anunciado_por_uma_regiao_de_leitura_sempre_presente(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$this->get(route('inbox'))->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);

        $this->assertGreaterThanOrEqual(1, $xpath->query('//*[@role="status"][@aria-live="polite"][not(@hidden)][normalize-space(.)=""]')->length, 'região de leitura vazia e sem hidden, para o texto ser anunciado');
        $this->assertSame(0, $xpath->query('//*[@role="status"][contains(., "Reiniciando")]')->length);
    }
}
