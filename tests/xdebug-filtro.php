<?php

// Bootstrap do job ramos (qualidade-semanal.yml). O Xdebug decide se mede uma função na primeira vez que ela roda e não revê a
// decisão; o PHPUnit só liga o filtro de cobertura depois de montar a suíte. Código que um data provider roda antes disso (o Arr::
// do Laravel no PasswordDefaultsTest) fica medido para sempre e cada setUp seguinte fica mais lento: fatias de 80 min em 16/12.
// Ligar aqui o mesmo filtro do <source> evita isso; a cobertura medida não muda.

use PHPUnit\TextUI\Configuration\FilterDirectory;
use PHPUnit\TextUI\Configuration\Registry;

require __DIR__.'/../vendor/autoload.php';

$source = Registry::get()->source();

xdebug_set_filter(XDEBUG_FILTER_CODE_COVERAGE, XDEBUG_PATH_INCLUDE, [
    ...array_map(fn (FilterDirectory $dir): string => $dir->path(), $source->includeDirectories()->asArray()),
    ...array_map(fn ($file): string => $file->path(), $source->includeFiles()->asArray()),
]);

// Carrega as classes medidas sempre na mesma ordem. O PHP troca a constante de outra classe pelo valor quando essa classe já está
// carregada, e os opcodes mudam de número; com a ordem de cada fatia, o merge somava dois formatos da mesma função e dava como
// descobertos ramos que rodaram (29 dos 55 da rodada 50379904062).
foreach ($source->includeFiles()->asArray() as $file) {
    require_once $file->path();
}
