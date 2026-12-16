<?php

// Junta os .cov das fatias do job ramos num relatório só. Falha se faltar fatia: medição parcial daria número falso.

require __DIR__.'/../../vendor/autoload.php';

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Report\Cobertura;
use SebastianBergmann\CodeCoverage\Report\Text;
use SebastianBergmann\CodeCoverage\Report\Thresholds;

[, $dir, $expected, $out] = $argv;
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
file_put_contents($out.'/ramos.txt', (new Text(Thresholds::default()))->process($total));
(new Cobertura)->process($total, $out.'/cobertura.xml');
echo 'Fatias juntadas: '.count($files).PHP_EOL;
