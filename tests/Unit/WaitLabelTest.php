<?php

namespace Tests\Unit;

use App\Support\WaitLabel;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function file_get_contents;
use function json_decode;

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

    /** @return array<string, array{int, string}> microssegundos de espera */
    public static function fracionados(): array
    {
        return [
            '59,4 s arredonda para baixo' => [59_400_000, 'agora'],
            '59,6 s arredonda para cima' => [59_600_000, '1 min'],
            '59 min 59,6 s' => [3_599_600_000, '1 h'],
            '23 h 59 min 59,6 s' => [86_399_600_000, '1 d'],
            'último segundo antes de 2 h' => [7_199_000_000, '1 h'],
            'último segundo antes de 2 d' => [172_799_000_000, '1 d'],
            'espera no futuro' => [-30_000_000, 'agora'],
        ];
    }

    #[DataProvider('fracionados')]
    public function test_arredonda_ao_segundo_mais_proximo_e_corta_nas_fronteiras(int $microssegundos, string $texto): void
    {
        $now = CarbonImmutable::parse('2026-11-07 12:00:00');

        $this->assertSame($texto, WaitLabel::narrow($now->subMicroseconds($microssegundos), $now));
    }

    public function test_duracao_vai_da_abertura_ao_encerramento_e_fica_vazia_enquanto_aberto(): void
    {
        $opened = CarbonImmutable::parse('2026-11-07 12:00:00');

        $this->assertSame('', WaitLabel::duration($opened, null));
        $this->assertSame('< 1 min', WaitLabel::duration($opened, $opened->addSeconds(30)));
        $this->assertSame('5 h', WaitLabel::duration($opened, $opened->addHours(5)));
    }

    public function test_o_cabecalho_da_conversa_diz_a_espera_e_o_prazo_do_sla(): void
    {
        $now = CarbonImmutable::parse('2026-11-07 12:00:00');

        $this->assertSame('13 min · SLA 15 min', WaitLabel::narrow($now->subMinutes(13), $now).WaitLabel::slaSuffix(15));
        $this->assertSame('2 h', WaitLabel::narrow($now->subHours(2), $now).WaitLabel::slaSuffix(null));
    }
}
