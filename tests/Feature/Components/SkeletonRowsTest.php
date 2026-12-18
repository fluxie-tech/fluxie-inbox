<?php

namespace Tests\Feature\Components;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SkeletonRowsTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function formatos(): array
    {
        return ['lista' => ['list'], 'tabela' => ['table'], 'cartões' => ['cards'], 'números' => ['stats']];
    }

    #[DataProvider('formatos')]
    public function test_skeleton_de_qualquer_formato_fica_escondido_do_leitor_de_tela(string $shape): void
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$this->blade('<x-skeleton-rows shape="'.$shape.'" />'), LIBXML_NOERROR | LIBXML_NOWARNING);

        $root = (new DOMXPath($dom))->query('//*[@data-skeleton]')->item(0);

        $this->assertNotNull($root);
        $this->assertSame('true', $root->getAttribute('aria-hidden'));
    }
}
