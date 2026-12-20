<?php

namespace Tests\Unit;

use App\Services\Inbox\ProtoAudio;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function array_fill;
use function array_map;
use function base64_encode;
use function chr;
use function implode;
use function range;

class ProtoAudioTest extends TestCase
{
    /** 64 valores crescentes de 0 a 63: onda válida e sem repetição. */
    private static function onda(): array
    {
        return range(0, 63);
    }

    /** @param  list<int>  $values */
    private static function encode(array $values): string
    {
        return base64_encode(implode('', array_map(fn (int $value): string => chr($value), $values)));
    }

    /** @return iterable<string, array{mixed, ?list<int>, ?int}> */
    public static function mensagens(): iterable
    {
        $onda = self::onda();
        $valida = self::encode($onda);
        $com100 = self::encode([100, ...array_fill(0, 63, 0)]);

        yield 'onda e duração' => [['audioMessage' => ['waveform' => $valida, 'seconds' => 12]], $onda, 12];
        yield 'PascalCase' => [['AudioMessage' => ['Waveform' => $valida, 'Seconds' => 7]], $onda, 7];
        yield 'duração como texto, só a parte inteira' => [['audioMessage' => ['waveform' => $valida, 'seconds' => '9.9']], $onda, 9];
        yield 'maior valor da onda é 100' => [['audioMessage' => ['waveform' => $com100, 'seconds' => 3]], [100, ...array_fill(0, 63, 0)], 3];
        yield 'valor da onda acima de 100' => [['audioMessage' => ['waveform' => self::encode([101, ...array_fill(0, 63, 0)]), 'seconds' => 3]], null, 3];
        yield 'onda toda igual' => [['audioMessage' => ['waveform' => self::encode(array_fill(0, 64, 5)), 'seconds' => 3]], null, 3];
        yield 'onda zerada' => [['audioMessage' => ['waveform' => self::encode(array_fill(0, 64, 0)), 'seconds' => 3]], null, 3];
        yield 'dois valores diferentes bastam' => [['audioMessage' => ['waveform' => self::encode([1, ...array_fill(0, 63, 0)]), 'seconds' => 3]], [1, ...array_fill(0, 63, 0)], 3];
        yield 'onda com 63 valores' => [['audioMessage' => ['waveform' => self::encode(range(0, 62)), 'seconds' => 3]], null, 3];
        yield 'onda com 65 valores' => [['audioMessage' => ['waveform' => self::encode(range(0, 64)), 'seconds' => 3]], null, 3];
        yield 'onda vazia' => [['audioMessage' => ['waveform' => '', 'seconds' => 3]], null, 3];
        yield 'base64 inválido' => [['audioMessage' => ['waveform' => $valida.'!', 'seconds' => 3]], null, 3];
        yield 'onda que não é texto' => [['audioMessage' => ['waveform' => 123, 'seconds' => 3]], null, 3];
        yield 'sem onda' => [['audioMessage' => ['seconds' => 3]], null, 3];
        yield 'duração 1' => [['audioMessage' => ['seconds' => 1]], null, 1];
        yield 'duração 0' => [['audioMessage' => ['seconds' => 0]], null, null];
        yield 'duração 86400' => [['audioMessage' => ['seconds' => 86400]], null, 86400];
        yield 'duração 86401' => [['audioMessage' => ['seconds' => 86401]], null, null];
        yield 'duração que não é número' => [['audioMessage' => ['seconds' => 'abc']], null, null];
        yield 'sem áudio' => [['imageMessage' => ['seconds' => 5]], null, null];
        yield 'mensagem que não é lista' => ['x', null, null];
    }

    /**
     * @param  ?list<int>  $wave
     */
    #[DataProvider('mensagens')]
    public function test_le_a_onda_e_a_duracao_do_proto(mixed $message, ?array $wave, ?int $seconds): void
    {
        $this->assertSame([$wave, $seconds], ProtoAudio::read($message));
    }
}
