#!/usr/bin/env bash
# Imprime os arquivos que o qualidade-semanal mede, um por linha. Os caminhos vêm separados por espaço numa variável, e cada um
# pode ser arquivo ou pasta. Vazia, a variável dá a lista padrão.
#   origem: $ARQUIVOS (só app/), arquivos *.php; o padrão são os módulos protegidos do REVIEW.md e as áreas prontas da fase 4
#     (docs/specs/ramos-e-mutacao-100-app-plano.md), uma linha por onda.
#   testes: $TESTES (só tests/), arquivos *Test.php; o padrão é a suíte inteira.
# Os caminhos vêm do input do workflow_dispatch: só passam os que ficam dentro da raiz e existem no checkout.
set -euo pipefail

case "${1:-}" in
  origem)
    raiz=app nome='*.php' alvos=${ARQUIVOS:-}
    padrao='app/Services/Bot app/Services/Backup app/Policies app/Services/Inbox/SlaClock.php app/Services/Inbox/SendTicketMessage.php
      app/Services/Inbox/SendTicketMedia.php app/Services/Inbox/SendOnce.php app/Services/Inbox/ResendTicketMessage.php
      app/Services/Inbox/EditTicketMessage.php app/Services/Inbox/RevokeTicketMessage.php app/Services/Inbox/ApplyMessageChange.php
      app/Services/Inbox/ReactToMessage.php
      app/Enums app/Events app/Http app/Listeners app/Models app/Notifications app/Observers app/Providers app/Rules app/Settings
      app/Support app/Actions/Users app/Services/Alerts app/Services/Audit app/Services/Database app/Services/Security
      app/Services/Inbox/AgentRateLimits.php app/Services/Inbox/RoutingLocks.php app/Services/Inbox/ChannelNumber.php
      app/Services/Media/MediaDisk.php app/Services/Update/OpenUpdate.php app/Services/Waha/WebhookSignature.php' ;;
  testes)
    raiz=tests nome='*Test.php' alvos=${TESTES:-} padrao='tests' ;;
  *) echo "Uso: alvos.sh origem|testes" >&2; exit 2 ;;
esac

[[ -n "${alvos//[[:space:]]/}" ]] || alvos=''
set -f # o input não pode virar glob
# shellcheck disable=SC2206 # a separação por espaço e quebra de linha é o formato do input
caminhos=(${alvos:-$padrao})
set +f

for p in "${caminhos[@]}"; do
  p=${p%/}
  case "$p" in *..*) echo "Caminho com '..': $p" >&2; exit 1 ;; esac
  case "$p" in "$raiz" | "$raiz"/*) ;; *) echo "Fora de $raiz/: $p" >&2; exit 1 ;; esac
  if [ -d "$p" ]; then
    find "$p" -name "$nome" -type f
  elif [ -f "$p" ]; then
    echo "$p"
  else
    echo "Não existe: $p" >&2; exit 1
  fi
done | sort -u
