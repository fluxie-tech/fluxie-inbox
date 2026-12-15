# Diagnóstico

Os problemas mais comuns e onde olhar. Os logs de cada serviço ficam no Coolify, na página do Service.

## Instalação

**Erro 404 ou certificado inválido.** O domínio do serviço `app` não é o real, ou falta um deploy depois de gravá-lo. Confira o domínio no `app` e faça o deploy de novo.

**O sistema não sobe depois de mudar uma variável `PG_*`.** O valor está inválido (unidade em minúsculas, vírgula no decimal). Corrija ou apague a variável, reinicie o Service e leia o motivo no log do `postgres`. Veja [Instalação](/instalar/#postgresql).

**Perdi o código de instalação.** Está no Coolify, em Service → Environment → `SERVICE_PASSWORD_SETUP`. Se preferir, crie o administrador pelo terminal (veja [Primeiros passos](/instalar/primeiros-passos#alternativa-criar-o-administrador-pelo-terminal)).

## WhatsApp

**Status estranho na tela Canais.** Olhe os logs do `waha`: ele registra o motor e a sessão.

**O QR é pedido de novo depois de atualizar.** O volume de sessão do WAHA (`waha-sessions`) foi apagado ou trocado. Leia o QR de novo e não apague o volume.

**As mensagens não chegam.** O app responde `401` quando a assinatura da chamada do WAHA não confere, e nada é gravado. Confira nos logs do `app` e do `waha`. Depois de resolver, use **Recuperar mensagens** no canal.

**As mensagens não saem ou ficam paradas.** Confira se o serviço `worker` está saudável. A fila de envio depende dele.

## Atualização e backup

**A atualização ficou como "falhou".** Siga o [rollback](/instalar/atualizar#rollback).

**O botão Atualizar não aparece.** Ele só existe em Release rodando como Service do Coolify, com o token configurado em Configuração → Sistema.

**Sistema preso em manutenção depois de uma restauração.** Rode `php artisan up` no terminal do serviço `app` e confira qual banco está ativo (veja [Backup](/instalar/backup)).

**"Backup do banco atrasado" no sino.** Passaram mais de 26 horas sem backup bom. Veja o erro na tela **Backup do banco** e olhe se o `scheduler` está saudável.

## Terminal do app

No Coolify, abra Service → `app` → Terminal para rodar comandos como `php artisan up` ou `php artisan app:create-user`.
