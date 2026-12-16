#!/usr/bin/env bash
# Lista os arquivos de teste dos módulos protegidos que cabem na fatia $2 (0..$1-1) do job ramos.
# Maior arquivo primeiro, sempre para a fatia mais leve: o tamanho é o melhor indício do tempo com --path-coverage.
set -euo pipefail
total=$1
shard=$2
{
  find tests/Feature/Bot tests/Unit/Bot tests/Feature/Backup tests/Unit/Backup tests/Feature/Sla tests/Unit/Sla \
    tests/Feature/Restore tests/Unit/Restore tests/Feature/Security tests/Unit/Security -name '*Test.php' 2>/dev/null || true
  find tests/Feature/Inbox -name '*Test.php' | grep -E '^tests/Feature/Inbox/.*(Message|Send|Edit|Revoke|React|Outbox|Resend|Sla|Policy)' || true
} | sort -u | xargs wc -c | grep -v ' total$' | sort -k1,1nr -k2 | awk -v n="$total" -v i="$shard" '{
    best = 0
    for (j = 1; j < n; j++) if (load[j] < load[best]) best = j
    load[best] += $1
    if (best == i) print $2
  }'
