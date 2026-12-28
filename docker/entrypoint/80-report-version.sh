#!/bin/sh
# Última etapa da subida do app (depois das migrações): diz à atualização em andamento que a versão nova está de pé.
# Falhar aqui não derruba o app: a atualização apenas não o reconhece e segue o caminho de recuperação dela.
[ "${AUTORUN_ENABLED:-false}" = "true" ] || exit 0
timeout 20 php /var/www/html/artisan app:report-version app || echo "app:report-version falhou"
exit 0
