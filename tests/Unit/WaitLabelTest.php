<?php

namespace Tests\Unit;

use App\Support\WaitLabel;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WaitLabelTest extends TestCase
{
    /** @return iterable<string, array{int, string}> a tabela é a mesma que `tests/js/relative-time.test.mjs` lê: servidor e navegador escrevem o mesmo texto */
    public static function casos(): iterable
    {
        foreach (json_decode((string) file_get_contents(__DIR__.'/../Fixtures/wait-label.json'), true, flags: JSON_THROW_ON_ERROR) as $case) {
            yield "{$case['seconds']} s" => [$case['seconds'], $case['text']];
        }
    }

    /** O texto do servidor é o mesmo que o navegador escreve depois (`relativeTime(iso)`), para o card não piscar ao carregar. */
    #[DataProvider('casos')]
    public function test_o_texto_do_servidor_e_o_do_navegador(int $seconds, string $text): void
    {
        $now = CarbonImmutable::parse('2026-11-07 12:00:00');

        $this->assertSame($text, WaitLabel::narrow($now->subSeconds($seconds), $now));
    }
}
