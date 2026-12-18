<?php

namespace Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

use function dirname;
use function file_get_contents;
use function str_contains;

/** A conversa em páginas redesenha por evento nomeado; propriedade reativa ou modelável reintroduziria o redesenho em cascata. */
class NoReactivePropsTest extends TestCase
{
    public function test_nenhuma_propriedade_reativa_ou_modelavel(): void
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app/Livewire', FilesystemIterator::SKIP_DOTS));
        $achados = [];

        foreach ($files as $file) {
            $codigo = (string) file_get_contents($file->getPathname());

            foreach (['Attributes\Reactive', 'Attributes\Modelable', '#[Reactive', '#[Modelable'] as $marca) {
                if (str_contains($codigo, $marca)) {
                    $achados[] = $file->getFilename().': '.$marca;
                }
            }
        }

        $this->assertSame([], $achados);
    }
}
