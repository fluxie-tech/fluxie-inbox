<?php

namespace Tests\Feature\Components;

use DOMDocument;
use DOMElement;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LinkCardTest extends TestCase
{
    /** @return array<string, array{string, string, ?string}> */
    public static function destinos(): array
    {
        return [
            'com href é link' => ['<x-link-card href="/x" title="2026-000142">texto</x-link-card>', 'a', '/x'],
            'com wire:click é botão' => ['<x-link-card wire:click="foo" title="2026-000142">texto</x-link-card>', 'button', null],
            'sem destino é estático' => ['<x-link-card title="2026-000142">texto</x-link-card>', 'div', null],
        ];
    }

    #[DataProvider('destinos')]
    public function test_o_cartao_vira_link_botao_ou_bloco_conforme_o_destino(string $blade, string $tag, ?string $href): void
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$this->blade($blade)->__toString(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $root = (new DOMXPath($dom))->query('//body/*')->item(0);

        $this->assertInstanceOf(DOMElement::class, $root);
        $this->assertSame($tag, $root->tagName);
        $this->assertSame($href ?? '', $root->getAttribute('href'));
        $this->assertStringContainsString('2026-000142', $root->textContent);
        $this->assertStringContainsString('texto', $root->textContent);
    }
}
