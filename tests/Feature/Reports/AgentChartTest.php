<?php

namespace Tests\Feature\Reports;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function str_repeat;
use function strip_tags;
use function trim;

class AgentChartTest extends TestCase
{
    /** @param list<array{name: string, seconds: int|null}> $rows */
    private function chart(array $rows, int $sla = 600): string
    {
        return $this->blade('<x-agent-chart caption="Mediana" :rows="$rows" :sla-seconds="$sla" />', ['rows' => $rows, 'sla' => $sla])->__toString();
    }

    /** @return array<string, array{int, string}> */
    public static function situacoes(): array
    {
        return [
            'abaixo do SLA' => [252, '4 min 12 s, dentro do SLA de 10 min'],
            'igual ao SLA' => [600, '10 min 0 s, dentro do SLA de 10 min'],
            'um segundo acima' => [601, '10 min 1 s, acima do SLA de 10 min'],
            'bem acima' => [1200, '20 min 0 s, acima do SLA de 10 min'],
        ];
    }

    #[DataProvider('situacoes')]
    public function test_a_dica_compara_a_mediana_com_o_sla_em_segundos(int $seconds, string $expected): void
    {
        $this->assertStringContainsString($expected, strip_tags($this->chart([['name' => 'Ana', 'seconds' => $seconds]])));
    }

    public function test_sem_mediana_a_dica_diz_que_nao_ha_resposta_medida(): void
    {
        $text = strip_tags($this->chart([['name' => 'Ana', 'seconds' => 252], ['name' => 'Bia', 'seconds' => null]]));

        $this->assertStringContainsString('Bia: sem resposta medida', $text);
        $this->assertStringContainsString('Ana: 4 min 12 s', $text);
    }

    public function test_nome_longo_aparece_inteiro_na_dica(): void
    {
        $name = trim(str_repeat('Maria ', 10)).'Z';

        $this->assertStringContainsString($name.': 4 min 12 s', strip_tags($this->chart([['name' => $name, 'seconds' => 252]])));
    }
}
