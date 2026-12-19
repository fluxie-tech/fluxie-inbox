<?php

namespace Tests\Unit;

use App\Support\BoundedInt;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BoundedIntTest extends TestCase
{
    /** @return array<string, array{mixed, int|null}> faixa de 1 a 10 */
    public static function valores(): array
    {
        return [
            'mínimo vale' => [1, 1],
            'máximo vale' => [10, 10],
            'abaixo do mínimo' => [0, null],
            'acima do máximo' => [11, null],
            'texto numérico vira inteiro' => ['7', 7],
            'fracionado perde a parte decimal' => [5.9, 5],
            'texto fracionado perde a parte decimal' => ['5.9', 5],
            'fracionado no mínimo' => [1.0, 1],
            'texto que não é número' => ['abc', null],
            'nulo' => [null, null],
            'lista' => [[3], null],
        ];
    }

    #[DataProvider('valores')]
    public function test_from(mixed $valor, ?int $esperado): void
    {
        $this->assertSame($esperado, BoundedInt::from($valor, 1, 10));
    }
}
