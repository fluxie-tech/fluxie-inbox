#!/usr/bin/env bash
# Lista os arquivos de teste que cabem na fatia $2 (0..$1-1) do job ramos. A suíte inteira: o que se mede é só o código
# dos módulos protegidos (<source> da cópia do phpunit.xml), e qualquer teste que passe por ele conta.
# Maior arquivo primeiro, sempre para a fatia mais leve: o tamanho é o melhor indício do tempo com --path-coverage.
set -euo pipefail
total=$1
shard=$2
find tests -name '*Test.php' | sort | xargs wc -c | grep -v ' total$' | sort -k1,1nr -k2 | awk -v n="$total" -v i="$shard" '{
    best = 0
    for (j = 1; j < n; j++) if (load[j] < load[best]) best = j
    load[best] += $1
    if (best == i) print $2
  }'
