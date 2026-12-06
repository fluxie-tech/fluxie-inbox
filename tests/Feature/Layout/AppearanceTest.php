<?php

namespace Tests\Feature\Layout;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppearanceTest extends TestCase
{
    use RefreshDatabase;

    private function page(): string
    {
        return (string) $this->actingAs(User::factory()->create(['role' => UserRole::ATENDENTE]))->get(route('inbox'))->assertOk()->getContent();
    }

    public function test_o_head_aplica_o_tema_antes_do_primeiro_paint(): void
    {
        $html = $this->page();
        $apply = strpos($html, 'window.Flux.applyAppearance');
        $assets = strpos($html, '<link rel="stylesheet"');

        $this->assertNotFalse($apply);
        $this->assertNotFalse($assets);
        $this->assertLessThan($assets, $apply);
    }

    public function test_o_seletor_de_tema_esta_no_menu_do_usuario(): void
    {
        $html = $this->page();

        $this->assertSame(1, substr_count($html, 'data-test="appearance-switcher"'));
        foreach (['light' => 'Claro', 'dark' => 'Escuro', 'system' => 'Sistema'] as $value => $label) {
            $this->assertStringContainsString('value="'.$value.'"', $html);
            $this->assertStringContainsString($label, $html);
        }
    }

    public function test_aparencia_no_painel_do_desenho(): void
    {
        $this->actingAs(User::factory()->create());
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$this->get(route('appearance.edit'))->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);

        $panel = '//*[@data-panel][./*[@data-panel-header]//h2[normalize-space()="Tema"]]';
        $this->assertSame(1, (new \DOMXPath($dom))->query($panel.'//*[@data-flux-radio-group-segmented]')->length);
    }
}
