<?php

namespace Tests\Feature\Components;

use Tests\TestCase;

class FilePickerTest extends TestCase
{
    public function test_file_picker_renderiza_rotulo_em_portugues_e_repassa_atributos(): void
    {
        $html = (string) $this->blade('<x-file-picker accept=".dump" aria-label="Arquivo de backup (.dump)" label="Escolher backup" wire:model="upload" />');

        preg_match('/<input[^>]*type="file"[^>]*>/', $html, $m);
        $this->assertNotEmpty($m, 'input type=file ausente');
        $this->assertStringContainsString('accept=".dump"', $m[0]);
        $this->assertStringContainsString('aria-label="Arquivo de backup (.dump)"', $m[0]);
        $this->assertStringContainsString('wire:model="upload"', $m[0]);
        $this->assertStringContainsString('Escolher backup', $html);
    }
}
