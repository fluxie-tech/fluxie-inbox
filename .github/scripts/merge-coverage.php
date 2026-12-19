<?php

// Junta os .cov das fatias do job ramos num relatório só. Falha se faltar fatia (medição parcial daria número falso) e se
// sobrar ramo descoberto: 100 % de ramos é regra do CONSTRAINTS.md.

require __DIR__.'/../../vendor/autoload.php';

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Report\Cobertura;
use SebastianBergmann\CodeCoverage\Report\Text;
use SebastianBergmann\CodeCoverage\Report\Thresholds;

[, $dir, $expected, $out] = $argv;

// Caminho a partir de app/ do projeto (a última pasta app/, não um "meu-app/" no meio do caminho do checkout).
function relativeToApp(string $path): string
{
    $at = strrpos($path, '/app/');

    return $at === false ? $path : substr($path, $at + 1);
}
$files = glob($dir.'/*.cov') ?: [];

if (count($files) !== (int) $expected) {
    fwrite(STDERR, sprintf("Esperava %d fatias e achei %d em %s.\n", $expected, count($files), $dir));
    exit(1);
}

$total = null;
foreach ($files as $file) {
    $coverage = include $file;
    assert($coverage instanceof CodeCoverage);
    $total === null ? $total = $coverage : $total->merge($coverage);
}

@mkdir($out, 0777, true);
$report = (new Text(Thresholds::default()))->process($total);
file_put_contents($out.'/ramos.txt', $report);
(new Cobertura)->process($total, $out.'/cobertura.xml');

// Lista de ramos descobertos (arquivo:linha_inicial-linha_final função), caminho a partir de app/: o relatório em texto só dá contagens.
$branches = 0;
$missing = [];
foreach ($total->getData(true)->functionCoverage() as $path => $functions) {
    foreach ($functions as $function => $data) {
        foreach ($data->branches as $branch) {
            $branches++;
            if ($branch->hit === []) {
                $missing[] = sprintf('%s:%d-%d %s', relativeToApp($path), $branch->line_start, $branch->line_end, preg_replace('#\{closure:.*?(app/[^}]*)\}#', '{closure:$1}', $function));
            }
        }
    }
}
sort($missing);
file_put_contents($out.'/ramos-descobertos.txt', implode(PHP_EOL, $missing).($missing === [] ? '' : PHP_EOL));
echo implode(PHP_EOL, array_slice(explode(PHP_EOL, $report), 0, 12)).PHP_EOL;
echo 'Fatias juntadas: '.count($files).PHP_EOL;

// Zero ramos é medição vazia (cobertura sem --path-coverage, por exemplo), não 100 %.
if ($branches === 0 || $missing !== []) {
    fwrite(STDERR, sprintf("Ramos descobertos: %d de %d.\n%s\n", count($missing), $branches, implode(PHP_EOL, $missing)));
    exit(1);
}
