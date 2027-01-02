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
}
