#!/usr/bin/env bash
# release_tags vX.Y.Z -> "X.Y.Z X.Y"; vX.Y.Z-pre -> "X.Y.Z-pre" (o apelido X.Y é só de versão estável). Mesma regra do
# App\Services\Update\Version, sem o +build (tag de imagem não aceita `+`). Qualquer outro formato sai com 1.
release_tags() {
  local n='(0|[1-9][0-9]*)' id='(0|[1-9][0-9]*|[0-9]*[A-Za-z-][0-9A-Za-z-]*)'
  [[ "$1" =~ ^v$n\.$n\.$n(-$id(\.$id)*)?$ ]] || { echo "tag fora do padrão vX.Y.Z[-pré-release]: $1" >&2; return 1; }
  local core="${BASH_REMATCH[1]}.${BASH_REMATCH[2]}.${BASH_REMATCH[3]}"
  if [ -n "${BASH_REMATCH[4]}" ]; then echo "$core${BASH_REMATCH[4]}"; else echo "$core ${BASH_REMATCH[1]}.${BASH_REMATCH[2]}"; fi
}