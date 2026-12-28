# syntax=docker/dockerfile:1.7

# Base: nginx + php-fpm no mesmo container, unprivileged por padrão, com as extensões já compiladas
# (docker/base/Dockerfile, publicada pelo workflow base-image).
# O Vite precisa de vendor/livewire/flux/dist/flux.css, então o Composer roda antes dos assets.
FROM ghcr.io/fluxie-tech/fluxie-php-base:8.5 AS base

# Produção por padrão: sem isso a imagem avisa a cada boot que o OPcache está off.
# Código é imutável (vem da imagem), então o OPcache nunca precisa revalidar timestamps.
# SHOW_WELCOME_MESSAGE=false desliga o banner ASCII e os avisos de tuning no log do container.
ENV PHP_OPCACHE_ENABLE=1 \
    PHP_OPCACHE_VALIDATE_TIMESTAMPS=0 \
    PHP_MEMORY_LIMIT=256M \
    SHOW_WELCOME_MESSAGE=false

USER root

WORKDIR /var/www/html

COPY composer.json composer.lock ./

RUN composer install \
        --no-dev \
        --no-interaction \
        --no-scripts \
        --prefer-dist \
        --optimize-autoloader

COPY --chown=www-data:www-data . .

RUN php artisan package:discover --ansi \
    && php artisan vendor:publish --tag=laravel-assets --ansi --force

USER www-data


# Assets: Node 26 gera public/build (Vite + Tailwind + fontes do Bunny).
FROM node:26-alpine AS assets

ENV NPM_CONFIG_UPDATE_NOTIFIER=false

WORKDIR /build

COPY package.json package-lock.json ./

RUN npm ci --no-audit --no-fund

COPY . .

COPY --from=base /var/www/html/vendor ./vendor

RUN npm run build


FROM base AS runtime

ARG VERSION=dev
LABEL org.opencontainers.image.version="${VERSION}"
ENV FLUXIE_BUILD=${VERSION}

USER root

COPY --from=assets --chown=www-data:www-data /build/public/build ./public/build

# Scripts e proxy usados pelo compose: worker.sh (fila), proxy do Reverb em /app e buckets (60) e extensão pg_stat_statements (70) na entrada, depois das automações.
COPY --chmod=755 docker/worker.sh /usr/local/bin/worker.sh
COPY docker/nginx/reverb-proxy.conf /etc/nginx/server-opts.d/reverb-proxy.conf
COPY --chmod=755 docker/entrypoint/60-prepare-media.sh /etc/entrypoint.d/60-prepare-media.sh
COPY --chmod=755 docker/entrypoint/70-pg-stat-statements.sh /etc/entrypoint.d/70-pg-stat-statements.sh
COPY --chmod=755 docker/entrypoint/80-report-version.sh /etc/entrypoint.d/80-report-version.sh

RUN chown -R www-data:www-data storage bootstrap/cache

# Cabeçalhos de segurança também nos arquivos estáticos (ver o comentário do arquivo). O sed insere o include antes do
# `add_header Cache-Control` de cada location de assets e fontes; o build falha se não inserir exatamente duas vezes,
# para uma atualização da imagem base nunca remover a proteção em silêncio.
COPY docker/nginx/static-security-headers.conf /etc/nginx/static-security-headers.conf

RUN sed -i '/add_header Cache-Control "public, max-age=31536000, immutable";/i\    include /etc/nginx/static-security-headers.conf;' /etc/nginx/server-opts.d/performance.conf \
    && test "$(grep -c 'include /etc/nginx/static-security-headers.conf' /etc/nginx/server-opts.d/performance.conf)" = 2

# Cliente PostgreSQL 18 (pg_dump/pg_restore) em todos os estágios: o backup roda no worker e no scheduler e a restauração pela tela
# lê o arquivo no app. O cliente do Debian é antigo para o servidor 18 (o pg_dump recusa servidor de versão maior), então vem do repositório
# oficial PGDG. Sobe junto com o servidor: se o Postgres virar 19, trocar para postgresql-client-19.
# A chave vai para um arquivo (e não direto no `gpg` por um pipe) com `--retry`: o `curl` já caiu no meio do download (HTTP/2 stream
# não fechada) e o `gpg` recebeu um arquivo vazio, o que derrubou o build do Reverb em 13/11/2026. Num pipe o retry não desfaz o que
# o `curl` já escreveu; no arquivo ele recomeça do zero.
RUN apt-get update -qq \
    && apt-get install -y -qq --no-install-recommends ca-certificates curl gnupg \
    && curl -fsSL --retry 5 --retry-all-errors --retry-delay 2 -o /tmp/pgdg.asc https://www.postgresql.org/media/keys/ACCC4CF8.asc \
    && gpg --dearmor -o /usr/share/keyrings/pgdg.gpg /tmp/pgdg.asc \
    && rm /tmp/pgdg.asc \
    && echo "deb [signed-by=/usr/share/keyrings/pgdg.gpg] https://apt.postgresql.org/pub/repos/apt $(. /etc/os-release && echo "$VERSION_CODENAME")-pgdg main" > /etc/apt/sources.list.d/pgdg.list \
    && apt-get update -qq \
    && apt-get install -y -qq --no-install-recommends postgresql-client-18 \
    && rm -rf /var/lib/apt/lists/*

USER www-data

EXPOSE 8080
