#!/usr/bin/env bash
# Lê caminhos de arquivo na entrada e imprime os da fatia $2 (0..$1-1). Usado pelos jobs ramos e mutacao do qualidade-semanal.
# Maior arquivo primeiro, sempre para a fatia mais leve: o tamanho é o melhor indício do tempo (de teste ou de mutantes).
set -euo pipefail
total=$1
shard=$2
sort -u | xargs wc -c | grep -v ' total$' | sort -k1,1nr -k2 | awk -v n="$total" -v i="$shard" '{
    best = 0
    for (j = 1; j < n; j++) if (load[j] < load[best]) best = j
    load[best] += $1
    if (best == i) print $2
  }'
