<?php

namespace Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

use function dirname;
use function file_get_contents;
use function preg_match;
use function str_contains;
use function str_ends_with;
use function str_replace;

class CssSourcesTest extends TestCase
{
    /** Com as stubs do card fora do CSS, nenhuma tela nem componente do Flux pode usar o card: as classes dele não existiriam. */
    public function test_ninguem_usa_o_flux_card(): void
    {
        $root = dirname(__DIR__, 2);
        $hits = [];

        foreach (['resources/views', 'vendor/livewire/flux/stubs/resources/views/flux'] as $dir) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, FilesystemIterator::SKIP_DOTS)) as $file) {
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
