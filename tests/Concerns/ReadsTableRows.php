<?php

namespace Tests\Concerns;

use Dom\HTMLDocument;
use Livewire\Features\SupportTesting\Testable;

/** O texto de cada célula da tabela: os filtros da tela repetem os nomes, então `assertSee` passaria sem a linha existir. */
trait ReadsTableRows
{
    /** @return list<list<string>> */
    private function rows(Testable $page): array
    {
        $rows = [];

        foreach (HTMLDocument::createFromString($page->html(), LIBXML_NOERROR)->querySelectorAll('tbody tr') as $row) {
            $cells = [];

            foreach ($row->querySelectorAll('td') as $cell) {
                // O rótulo do card e a linha de Código e IP sob o Detalhe (ver `narrowLines`) repetem o que já tem célula própria.
                foreach ($cell->querySelectorAll('.table-cards-label, [data-narrow-line]') as $repeated) {
                    $repeated->remove();
                }

                $cells[] = trim((string) preg_replace('/\s+/u', ' ', $cell->textContent));
            }

            $rows[] = $cells;
        }

        return $rows;
    }

    /** @return list<string> a linha sob o Detalhe, que leva Código e IP onde as colunas deles se ocultam */
    private function narrowLines(Testable $page): array
    {
        $lines = [];

        foreach (HTMLDocument::createFromString($page->html(), LIBXML_NOERROR)->querySelectorAll('tbody tr [data-narrow-line]') as $line) {
            $lines[] = trim((string) preg_replace('/\s+/u', ' ', $line->textContent));
        }

        return $lines;
    }

    /**
     * A faixa de largura em que a linha sob o Detalhe aparece (`faixa:block`) é a mesma em que cada coluna se oculta (`faixa:hidden`), no
     * cabeçalho e na célula: com faixas diferentes, ou sem uma delas, o valor some ou aparece duas vezes.
     *
     * @param  list<string>  $columns
     */
    private function assertNarrowLineReplaces(array $columns, Testable $page): void
    {
        $table = HTMLDocument::createFromString($page->html(), LIBXML_NOERROR)->querySelector('table');
        $range = fn (string $class, string $display): string => preg_match('/(?:^|\s)(\S+):'.$display.'(?:\s|$)/', $class, $match) === 1 ? $match[1] : 'sem faixa';

        $line = (string) $table->querySelector('tbody tr [data-narrow-line]')->getAttribute('class');
        $expected = $range($line, 'block');
        $this->assertNotSame('sem faixa', $expected, 'a linha sob o Detalhe não aparece em largura nenhuma');
        $this->assertMatchesRegularExpression('/(?:^|\s)hidden(?:\s|$)/', $line, 'a linha sob o Detalhe aparece também onde há colunas');

        $headers = array_map(fn ($header): string => trim($header->textContent), iterator_to_array($table->querySelectorAll('thead th')));
        foreach ($columns as $column) {
            $position = array_search($column, $headers, true);
            $this->assertIsInt($position, "coluna {$column}");

            foreach (['cabeçalho' => 'thead th', 'célula' => 'tbody tr td'] as $part => $selector) {
                $this->assertSame($expected, $range((string) $table->querySelectorAll($selector)->item($position)->getAttribute('class'), 'hidden'), "{$column}, {$part}");
            }
        }
    }
}
