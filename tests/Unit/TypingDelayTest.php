<?php

namespace Tests\Unit;

use App\Services\Inbox\TypingDelay;
use PHPUnit\Framework\TestCase;

use function array_map;
use function array_sum;
use function max;
use function min;
use function range;
use function str_repeat;

class TypingDelayTest extends TestCase
{
    public function test_o_atraso_fica_entre_1_e_6_segundos(): void
    {
        foreach ([str_repeat('a', 0), 'oi', str_repeat('a', 4096)] as $text) {
            for ($i = 0; $i < 50; $i++) {
                $ms = TypingDelay::milliseconds($text);

                $this->assertGreaterThanOrEqual(1000, $ms);
                $this->assertLessThanOrEqual(6000, $ms);
            }
        }
    }

    public function test_o_teto_informado_nunca_e_passado(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $this->assertLessThanOrEqual(3000, TypingDelay::milliseconds(str_repeat('a', 4096), 3000));
            $this->assertGreaterThanOrEqual(1000, TypingDelay::milliseconds('oi', 3000));
        }
    }

    /** @return list<int> */
    private function amostras(string $text): array
    {
        return array_map(fn () => TypingDelay::milliseconds($text), range(1, 300));
    }

    /** 100 caracteres: base de 1000 + 100 x 35 = 4500 ms, com variação de 800 ms para cada lado. */
    public function test_a_conta_e_proporcional_ao_texto_com_variacao_de_800_ms_para_os_dois_lados(): void
    {
        $amostras = $this->amostras(str_repeat('a', 100));

        $this->assertGreaterThanOrEqual(3700, min($amostras));
        $this->assertLessThanOrEqual(5300, max($amostras));
        $this->assertLessThan(4100, min($amostras), 'a variação chega abaixo da base');
        $this->assertGreaterThan(4900, max($amostras), 'a variação chega acima da base');
    }

    /** Acentos contam como um caractere cada: 20 letras com til dão base 1700 (variação 900 a 2500), não 40 bytes. */
    public function test_conta_caracteres_e_nao_bytes(): void
    {
        $this->assertLessThanOrEqual(2500, max($this->amostras(str_repeat('ã', 20))));
    }

    public function test_texto_maior_nao_atrasa_menos_na_media(): void
    {
        $average = fn (string $text): float => array_sum(array_map(fn () => TypingDelay::milliseconds($text), range(1, 200))) / 200;

        $this->assertGreaterThan($average('oi'), $average(str_repeat('a', 120)));
    }
}
