<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class CssSourcesTest extends TestCase
{
    public function test_app_css_nao_repete_o_flux_e_exclui_o_card(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

        $this->assertStringNotContainsString('flux-pro', $css);
        $this->assertStringNotContainsString("@source '../../vendor/livewire/flux/stubs/**/*.blade.php';", $css);
        $this->assertStringContainsString("@source not '../../vendor/livewire/flux/stubs/resources/views/flux/card';", $css);
    }

    /** Com as stubs do card fora do CSS, nenhuma tela nem componente do Flux pode usar o card: as classes dele não existiriam. */
    public function test_ninguem_usa_o_flux_card(): void
    {
        $root = dirname(__DIR__, 2);
        $hits = [];

        foreach (['resources/views', 'vendor/livewire/flux/stubs/resources/views/flux'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/'.$dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if (! str_ends_with($path, '.blade.php') || str_contains($path, '/flux/card/')) {
                    continue;
                }
                if (preg_match('/<flux:card[\s.>\/]|data-flux-card|flux-card-/', (string) file_get_contents($path))) {
                    $hits[] = $path;
                }
            }
        }

        $this->assertSame([], $hits);
    }
}
