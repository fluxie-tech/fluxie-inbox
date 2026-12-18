<?php

namespace Tests\Concerns;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

use function dirname;
use function file_get_contents;
use function ksort;
use function str_ends_with;
use function str_replace;
use function strlen;
use function substr;

/** Os testes que varrem `resources/views` leem as views pelo mesmo caminho. */
trait ReadsBladeViews
{
    /** @return array<string, string> caminho relativo a resources/views => conteúdo */
    private static function views(): array
    {
        $raiz = dirname(__DIR__, 2).'/resources/views';
        $views = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS)) as $arquivo) {
            if (str_ends_with($arquivo->getFilename(), '.blade.php')) {
                $views[str_replace('\\', '/', substr($arquivo->getPathname(), strlen($raiz) + 1))] = (string) file_get_contents($arquivo->getPathname());
            }
        }

        ksort($views);

        return $views;
    }
}
