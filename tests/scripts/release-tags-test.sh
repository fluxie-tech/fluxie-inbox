#!/usr/bin/env bash
# Teste de .github/scripts/release-tags.sh.
cd "$(dirname "$0")/../.." || exit 1
fail=0
check() { if [ "$2" = "$3" ]; then :; else echo "FALHA: $1 (esperado '$2', veio '$3')"; fail=1; fi; }

source .github/scripts/release-tags.sh || { echo "FALHA: release-tags.sh não carrega"; exit 1; }

check "release_tags v1.2.3" "1.2.3 1.2" "$(release_tags v1.2.3)"
check "release_tags v0.0.0-teste.1 (pré-release sem apelido X.Y)" "0.0.0-teste.1" "$(release_tags v0.0.0-teste.1)"
check "release_tags v1.2.3-rc1" "1.2.3-rc1" "$(release_tags v1.2.3-rc1)"
for t in v1.2 1.2.3 v01.2.3 v1.02.3 v1.2.3- v1.2.3-a..b v1.2.3-01 v1.2.3-a_b v1.2.3+build; do
  rc=0; release_tags "$t" >/dev/null 2>&1 || rc=$?
  check "release_tags $t sai 1" 1 "$rc"
done

exit $fail
