#!/bin/sh
# Cria a extensão pg_stat_statements no banco postgres (app:pg-stat-statements) depois dos buckets de mídia, só no container que roda AUTORUN.
# É conveniência de diagnóstico: nunca impede o boot. Falha ou demora (15 s) só vira aviso e o script sai sempre com 0.
[ "${AUTORUN_ENABLED:-false}" = "true" ] || exit 0

timeout 15 php /var/www/html/artisan app:pg-stat-statements || echo "aviso: app:pg-stat-statements não concluiu; o boot segue sem a extensão"
exit 0
