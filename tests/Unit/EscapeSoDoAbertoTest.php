<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function dirname;
use function file_get_contents;

/** Esc fecha só o que estava aberto: quem escuta na `window` roda na captura e passa o evento a `consumeEscape` (resources/js/escape-consumer.js). */
class EscapeSoDoAbertoTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    public static function ligacoes(): array
    {
        return [
            'sino' => ['resources/views/livewire/alerts/bell.blade.php', '@keydown.escape.window.capture="escape"'],
            'popover' => ['resources/views/components/popover.blade.php', 'x-on:keydown.escape.window.capture="escape"'],
            'respostas rápidas' => ['resources/views/livewire/inbox/partials/composer.blade.php', 'x-on:keydown.escape.window.capture="closeQuickReplies($event)"'],
            'lista do barra' => ['resources/views/livewire/inbox/partials/composer.blade.php', 'x-on:keydown.escape.window.capture="closeQuickList($event)"'],
            'emoji' => ['resources/views/livewire/inbox/partials/composer.blade.php', 'x-on:keydown.escape.window.capture="close(true, $event)"'],
            'prévia da foto' => ['resources/views/livewire/inbox/media.blade.php', 'x-data="photoPreview" x-on:keydown.escape.window.capture="escape"'],
            'prévia do PDF' => ['resources/views/livewire/inbox/media.blade.php', 'x-data="pdfPreview" x-on:keydown.escape.window.capture="escape"'],
            'busca da fila' => ['resources/views/livewire/inbox/queue.blade.php', 'x-on:keydown.escape="escape"'],
        ];
    }

    #[DataProvider('ligacoes')]
    public function test_a_view_liga_o_esc_do_jeito_certo(string $arquivo, string $trecho): void
    {
        $this->assertStringContainsString($trecho, file_get_contents(dirname(__DIR__, 2).'/'.$arquivo));
    }

    #[DataProvider('scripts')]
    public function test_o_js_so_consome_o_esc_pela_funcao_comum(string $arquivo): void
    {
        $this->assertStringContainsString('consumeEscape(', file_get_contents(dirname(__DIR__, 2).'/resources/js/'.$arquivo));
    }

    /** @return array<string, array{0: string}> */
    public static function scripts(): array
    {
        return [['search-escape.js'], ['popover.js'], ['alert-ui.js'], ['photo-preview.js'], ['composer-mode.js'], ['emoji-picker.js']];
    }
}
