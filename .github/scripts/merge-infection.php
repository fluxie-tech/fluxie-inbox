<?php

// Junta os infection.json das fatias do job mutacao. Cada arquivo de origem cai numa fatia só, então os contadores somam;
// os índices saem da própria Calculator do Infection. Falha se faltar fatia (medição parcial daria número falso) e se sobrar
// mutante vivo: 100 % de mutação é regra do CONSTRAINTS.md.

require __DIR__.'/../../vendor/autoload.php';

use Infection\Metrics\Calculator;

[, $dir, $expected, $out] = $argv;

// Caminho a partir de app/ do projeto (a última pasta app/, não um "meu-app/" no meio do caminho do checkout).
function relativeToApp(string $path): string
{
    $at = strrpos($path, '/app/');

    return $at === false ? $path : substr($path, $at + 1);
}
// Com uma fatia só, o download-artifact extrai direto em $dir, sem a subpasta com o nome dela.
$files = glob($dir.'/{*/,}infection.json', GLOB_BRACE) ?: [];

if (count($files) !== (int) $expected) {
    fwrite(STDERR, sprintf("Esperava %d fatias e achei %d em %s.\n", $expected, count($files), $dir));
    exit(1);
}

$merged = [];
foreach ($files as $file) {
    foreach (json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) as $key => $value) {
        if ($key === 'stats') {
            foreach ($value as $stat => $count) {
                $merged['stats'][$stat] = ($merged['stats'][$stat] ?? 0) + $count;
            }
        } else {
            $merged[$key] = array_merge($merged[$key] ?? [], $value);
        }
    }
}

$s = $merged['stats'];
$calculator = new Calculator(
    2,
    $s['killedCount'] + $s['killedByStaticAnalysisCount'],
    $s['errorCount'] + $s['syntaxErrorCount'],
    $s['timeOutCount'],
    $s['notCoveredCount'],
    $s['totalMutantsCount'] - $s['skippedCount'] - $s['ignoredCount'],
);
$merged['stats']['msi'] = $calculator->getMutationScoreIndicator();
$merged['stats']['mutationCodeCoverage'] = $calculator->getCoverageRate();
$merged['stats']['coveredCodeMsi'] = $calculator->getCoveredCodeMutationScoreIndicator();

@mkdir($out, 0777, true);
file_put_contents($out.'/infection.json', json_encode($merged, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
file_put_contents($out.'/summary.json', json_encode(['stats' => $merged['stats']], JSON_THROW_ON_ERROR));

// Lista do que falta (arquivo:linha mutador), caminho a partir de app/: o que escapou, o que nenhum teste cobre e o que foi pulado.
$missing = [];
foreach (['escaped' => 'escapou', 'uncovered' => 'sem cobertura'] as $key => $label) {
    foreach ($merged[$key] ?? [] as $mutant) {
        $m = $mutant['mutator'];
        $missing[] = sprintf('%s:%d %s (%s)', relativeToApp($m['originalFilePath']), $m['originalStartLine'], $m['mutatorName'], $label);
    }
}
// O infection.json só traz a contagem dos pulados; a lista está no relatório de texto da fatia.
foreach ($files as $file) {
    $log = (string) file_get_contents(dirname($file).'/infection.log');
    $skipped = preg_match('/^Skipped mutants:\R(.*?)(?=^[A-Z][\w ]* mutants:\R|\z)/ms', $log, $section) === 1 ? $section[1] : '';
    preg_match_all('/^\d+\) (\S+):(\d+) +\[M\] (\w+)/m', $skipped, $found, PREG_SET_ORDER);
    foreach ($found as [, $path, $line, $mutator]) {
        $missing[] = sprintf('%s:%d %s (pulado)', relativeToApp($path), $line, $mutator);
    }
}
sort($missing);
file_put_contents($out.'/mutantes-vivos.txt', implode(PHP_EOL, $missing).($missing === [] ? '' : PHP_EOL));
echo json_encode($merged['stats'], JSON_PRETTY_PRINT).PHP_EOL;

// Pulado e ignorado ficam fora do MSI, então contam aqui. Zero mutantes é medição vazia, não 100 %.
$alive = $s['escapedCount'] + $s['notCoveredCount'] + $s['skippedCount'] + $s['ignoredCount'];
if ($s['totalMutantsCount'] === 0 || $alive > 0) {
    fwrite(STDERR, sprintf("Mutantes vivos, pulados ou ignorados: %d de %d.\n%s\n", $alive, $s['totalMutantsCount'], implode(PHP_EOL, $missing)));
    exit(1);
}
