<?php

namespace Tests\Unit\Bot;

use App\Services\Bot\Step;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StepTest extends TestCase
{
    /** @return array<string, array{int, int}> */
    public static function waitMinutes(): array
    {
        return ['zero vira 1' => [0, 1], 'negativo vira 1' => [-5, 1], '1 fica 1' => [1, 1], '2 fica 2' => [2, 2], '30 fica 30' => [30, 30]];
    }

    #[DataProvider('waitMinutes')]
    public function test_a_espera_dura_no_minimo_um_minuto(int $asked, int $expected): void
    {
        $step = Step::wait('menu', $asked);

        $this->assertSame(Step::WAIT, $step->kind);
        $this->assertSame('menu', $step->waiting);
        $this->assertSame($expected, $step->minutes);
    }
}
