#!/usr/bin/env bash
# Fumaça do docker-compose.yml: sobe app, worker, scheduler e reverb e confere o que o Coolify vai depender.
# Uso: compose-smoke.sh <imagem-local>. Derruba tudo no fim (down -v), mesmo em falha.
set -euo pipefail
IMG="${1:?uso: compose-smoke.sh <imagem-local>}"
SMOKE_PROJECT=fluxie-smoke
# O override só encurta a espera do passo 8; o resto é o docker-compose.yml como o Coolify o usa.
SMOKE_FILES=(-f docker-compose.yml -f docker/smoke/compose.override.yml)
source "$(dirname "$0")/lib.sh"
export FLUXIE_VERSION=smoke
docker tag "$IMG" ghcr.io/fluxie-tech/fluxie-inbox:smoke

echo "1. compose config válido, com e sem as PG_*"
dc config -q
[ "$(dc config | grep -c -e '- shared_buffers=256MB' -e '- log_min_duration_statement=500')" = 2 ] || fail "padrões das PG_* ausentes no config"
cfg=$(PG_SHARED_BUFFERS=512MB PG_EFFECTIVE_CACHE_SIZE=2GB PG_WORK_MEM=16MB PG_MAINTENANCE_WORK_MEM=256MB PG_RANDOM_PAGE_COST=4 PG_SLOW_MS=250 dc config)
for v in shared_buffers=512MB effective_cache_size=2GB work_mem=16MB maintenance_work_mem=256MB random_page_cost=4 log_min_duration_statement=250; do
  grep -q -e "- $v\$" <<<"$cfg" || fail "PG_* não chegou ao command do postgres ($v)"
done

echo "2. app, worker, scheduler, reverb e waha saudáveis (até 180 s)"
dc up -d --pull missing app worker scheduler reverb waha
for s in app worker scheduler reverb waha; do
  wait_for "$s" healthy 180 || { dc logs "$s" | tail -30; fail "$s não ficou healthy"; }
done

echo "2b. postgres: os 13 parâmetros vêm da linha de comando; pg_stat_statements só no banco postgres (o fluxie fica limpo para o DumpInspector)"
psqlq() { dc exec -T postgres psql -U fluxie -d "$1" -Atc "$2"; }
n=$(psqlq fluxie "select count(*) from pg_settings where source = 'command line' and name in ('shared_buffers','effective_cache_size','work_mem','maintenance_work_mem','random_page_cost','jit','shared_preload_libraries','pg_stat_statements.track','log_min_duration_statement','log_parameter_max_length','log_lock_waits','idle_in_transaction_session_timeout','track_io_timing')")
[ "$n" = 13 ] || fail "esperava 13 parâmetros em command line, achei $n"
[ "$(psqlq fluxie "select current_setting('shared_buffers')")" = 256MB ] || fail "shared_buffers não é o padrão 256MB"
[ "$(psqlq postgres "select count(*) from pg_extension where extname = 'pg_stat_statements'")" = 1 ] || fail "pg_stat_statements ausente no banco postgres"
[ "$(psqlq fluxie "select count(*) from pg_extension where extname = 'pg_stat_statements'")" = 0 ] || fail "pg_stat_statements não pode existir no banco fluxie"

echo "2c. um backup feito com os parâmetros novos passa no DumpInspector"
dc exec -T postgres pg_dump -U fluxie -Fc fluxie | dc exec -T app sh -c 'cat >/tmp/smoke.dump'
out=$(dc exec -T app php artisan tinker --execute 'echo (new App\Services\Backup\Restore\DumpInspector)->inspect("/tmp/smoke.dump", "smoke.dump")->database;') || fail "DumpInspector recusou o backup"
[ "$out" = fluxie ] || fail "DumpInspector devolveu '$out'"

echo "3. /up 200; instalação nova: /login redireciona (302) e /instalar abre (200)"
for pc in /up:200 /login:302 /instalar:200; do
  code=$(dc exec -T app curl -s -o /dev/null -w '%{http_code}' "http://localhost:8080${pc%:*}")
  [ "$code" = "${pc#*:}" ] || fail "${pc%:*} devolveu $code (esperado ${pc#*:})"
done

echo "4. websocket do Reverb em /app devolve 101"
key=$(grep '^SERVICE_HEX_32_REVERBKEY=' "$ENVF" | cut -d= -f2)
wskey=$(openssl rand -base64 16)
# curl devolve 28 (timeout) depois do 101, porque a conexão fica aberta
for _ in 1 2 3; do # o Reverb pode estar healthy e ainda recusar a primeira conexão
  code=$(dc exec -T app curl -s -o /dev/null -w '%{http_code}' --max-time 5     -H 'Connection: Upgrade' -H 'Upgrade: websocket' -H 'Sec-WebSocket-Version: 13'     -H "Sec-WebSocket-Key: $wskey" "http://localhost:8080/app/$key?protocol=7" || true)
  [ "$code" = 101 ] && break
  sleep 2
done
[ "$code" = 101 ] || fail "websocket devolveu $code"

echo "4b. a chave do WAHA é a mesma nos dois lados e o WAHA alcança o webhook do app"
# a chave vem do ambiente do próprio container do app, o que prova que o app a recebeu
code=$(dc exec -T app sh -c 'curl -s -o /dev/null -w "%{http_code}" -H "X-Api-Key: $WAHA_API_KEY" http://waha:3000/api/sessions')
[ "$code" = 200 ] || fail "waha com a chave certa devolveu $code"
code=$(dc exec -T app sh -c 'curl -s -o /dev/null -w "%{http_code}" -H "X-Api-Key: errada-$WAHA_API_KEY" http://waha:3000/api/sessions')
[ "$code" = 401 ] || fail "waha com chave errada devolveu $code"
code=$(dc exec -T waha curl -s -o /dev/null -w '%{http_code}' http://app:8080/up)
[ "$code" = 200 ] || fail "waha não alcançou app:8080/up ($code)"

echo "5. buckets criados pela entrada do app"
out=$(dc exec -T app php artisan app:prepare-media)
echo "$out"
[ "$(echo "$out" | grep -c 'já existe')" = 2 ] || fail "os dois buckets deviam existir"

echo "6. sem migração pendente e sem migrar fora do app"
ms=$(dc exec -T worker php artisan migrate:status) || fail "migrate:status falhou"
! grep -q Pending <<<"$ms" || fail "migração pendente"
for s in worker scheduler reverb; do
  # nunca `dc logs | grep -q` com pipefail: o grep fecha o pipe, o logs leva SIGPIPE e o resultado se inverte
  slogs=$(dc logs "$s" 2>&1)
  ! grep -q 'Running migrations' <<<"$slogs" || fail "$s rodou migração"
done

echo "7. imagens de terceiros com versão fixa"
cfg=$(dc config)
for i in devlikeapro/waha rustfs/rustfs postgres redis; do
  grep -Eq "image: $i:" <<<"$cfg" || fail "imagem $i ausente"
done
! grep -E 'image: .*:latest' <<<"$cfg" || fail "tag latest"

echo "8. RustFS fora: o app não sobe sem buckets e volta quando o RustFS volta"
dc stop rustfs
since=$(date -u +%Y-%m-%dT%H:%M:%SZ)
dc restart app
wait_for app healthy 15 && fail "app ficou healthy sem o RustFS"
# PREPARE_MEDIA_ATTEMPTS tentativas (override) de no máximo 5 s mais 3 s de pausa; depois o script de entrada sai com 1
for _ in $(seq 1 70); do
  [ "$(docker inspect -f '{{.State.Status}}' "$(dc ps -aq app)")" = exited ] && break
  sleep 3
done
# só os logs depois do restart: a subida normal já imprimiu "prepare-media"
logs8=$(dc logs --since "$since" app 2>&1)
grep -q 'app:prepare-media falhou' <<<"$logs8" || {
  echo "estado: $(docker inspect -f '{{.State.Status}} exit={{.State.ExitCode}}' "$(dc ps -aq app)")"
  tail -60 <<<"$logs8"
  fail "falha do script de entrada não registrada"
}
[ "$(docker inspect -f '{{.State.ExitCode}}' "$(dc ps -aq app)")" = 1 ] || fail "app devia ter saído com código 1"
dc start rustfs
# com só 3 tentativas (override) o app não pode correr contra a subida do RustFS
wait_for rustfs healthy 60 || { dc logs rustfs | tail -30; fail "rustfs não voltou a healthy"; }
dc restart app
wait_for app healthy 180 || { dc logs app | tail -30; fail "app não voltou a healthy"; }

echo OK
