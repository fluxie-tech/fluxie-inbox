# Instalação no Coolify

O Fluxie Inbox roda como um único Service de Docker Compose no Coolify: app, worker, scheduler, Reverb (tempo real), WAHA
(WhatsApp), PostgreSQL, Redis e RustFS (mídia e backups). Segredos e senhas internas o Coolify gera sozinho.

## 1. Requisitos

- Coolify v4 em um servidor com Docker.
- Um domínio (ou subdomínio) apontando para o servidor, para o HTTPS.

## 2. Instalar

1. No Coolify, crie um projeto e, dentro dele, um recurso do tipo **Service** → **Docker Compose Empty**.
2. Abra a página de **Releases** do repositório (`https://github.com/fluxie-tech/fluxie-inbox/releases`), baixe o
   `docker-compose.yml` anexado à Release mais recente e cole o conteúdo no editor do Service. Use sempre o arquivo da
   Release: ele já traz a versão da imagem daquela Release; o arquivo da `main` aponta para uma versão de desenvolvimento.
3. No serviço `app`, informe o domínio (`https://seu.dominio`). Só o `app` recebe domínio: o tempo real (websocket) sai pelo
   mesmo domínio, em `/app`, pelo nginx do app, sem rota própria no Coolify.
4. Faça o deploy e espere todos os serviços ficarem saudáveis. O `app` roda as migrações ao subir.
5. Abra `https://seu.dominio`. A tela pede o código de instalação: está no Coolify → Service → Environment →
   `SERVICE_PASSWORD_SETUP`. Digite o código, crie o administrador (senha de no mínimo 12 caracteres) e siga os primeiros passos:
   empresa, segmento (Distribuidora ou Em branco) e o primeiro canal, lendo o QR no WhatsApp (ou pulando para depois).
6. Confirme que o canal fica **Conectado** e envie uma mensagem de teste.

Alternativa de emergência, se a tela de instalação não servir: no terminal do serviço `app` (Coolify → Service → `app` →
Terminal), `php artisan app:create-user voce@exemplo.com "Seu Nome" --role=admin`. O comando pergunta a senha; rodar de novo
com o mesmo e-mail atualiza o usuário.

O fuso de exibição vem de `APP_DISPLAY_TIMEZONE` (padrão `America/Sao_Paulo`). Deixe **Connect to Predefined Network**
desligado: cada recurso fica com a rede própria.

Em instalação existente, não troque `APP_NAME`: ele é a base dos prefixos de cache, Redis e do cookie de sessão, e trocar
desloga todos e deixa o cache órfão. Se precisar trocar, fixe antes `CACHE_PREFIX`, `REDIS_PREFIX` e `SESSION_COOKIE` com os
valores atuais.

Os dados ficam em volumes nomeados (banco, Redis, mídia, sessão do WhatsApp). O volume de sessão do WAHA é o que faz o QR
sobreviver a atualizações: não o apague.

### Depois de instalar (opcional): Google Contatos

A credencial é do próprio cliente: crie um cliente OAuth no console do Google e preencha `GOOGLE_CLIENT_ID` e
`GOOGLE_CLIENT_SECRET` nas variáveis do Service, com a URL de retorno `https://seu.dominio/configuracoes/google/callback`.
Uma versão futura vai levar essa configuração para a tela do painel.

## 3. Atualizar

### Pelo app

Vale para instalação de Release rodando como Service do Coolify (o Coolify injeta `COOLIFY_RESOURCE_UUID` no container).
Versão de desenvolvimento (`sha-…`) não mostra o
botão.

**Token do Coolify.** Uma vez só:

1. Confira que o acesso à API está ligado nas configurações do Coolify e que você é admin ou dono do time.
2. Coolify → **Keys & Tokens** → **API Tokens** → **Create New Token**, com as permissões:

   | Permissão | Para quê |
   |---|---|
   | `read` | ler o Service |
   | `read:sensitive` | ler o compose e as variáveis |
   | `write` | gravar o compose e `FLUXIE_VERSION` |
   | `deploy` | reiniciar o Service |

   Nunca `root` nem `delete`.
3. Copie o token: ele aparece uma vez só.
4. No painel, **Configuração → Sistema → Conexão com o Coolify**: informe a URL do painel do Coolify, cole o token, salve e
   use **Testar conexão**. O teste lê o compose, lê e grava as variáveis (regrava o mesmo valor) e confere a permissão
   `deploy` sem reiniciar nada; cada falha aparece em português.

O token não volta à tela (aparece "token salvo em DD/MM"); **Trocar** grava outro e **Remover** apaga. Ele vale para todos os
recursos daquele time do Coolify: se o Coolify tem outros projetos, crie um time só para o Fluxie.

**Aviso de versão nova.** Uma consulta diária às 07:40 (liga e desliga na mesma tela; **Consultar agora** força) mostra a
versão disponível e **Ver novidades**, e avisa os admins no sino uma vez por versão. Pré-releases só aparecem com
`FLUXIE_UPDATE_PRERELEASE=true` nas variáveis do Service (só para staging e testes).

**Atualizar.** **Atualizar para X.Y.Z** pede a palavra `ATUALIZAR` e mostra os passos (conferindo, backup, aplicando,
reiniciando) e o resultado:

1. Confere o token e as permissões, a imagem da versão nova e o compose da Release.
2. Faz um backup com a versão no nome (`…-v<versão>.dump`).
3. Grava o compose da Release e `FLUXIE_VERSION` no Service e conta 30 segundos na tela de todo mundo.
4. Compara o compose novo com o que estava instalado:
   - **Só a imagem do app mudou** (o caso comum): troca `app`, `reverb`, `scheduler` e `worker`, um de cada vez. Banco, Redis,
     RustFS e WhatsApp seguem no ar. O `app` vai primeiro, porque roda as migrações, e os outros só depois que ele sobe.
   - **Mudou qualquer outra coisa** (Postgres, Redis, RustFS, WAHA, volumes ou um serviço a mais), ou a troca parcial falhou:
     reinício completo com pull, 1 a 2 minutos fora.
5. Só dá por concluída quando o `scheduler` e o `worker` também estão na versão nova.
6. Se o reinício falhar, ou a versão nova não subir em 10 minutos com a anterior ainda rodando, o app devolve sozinho o compose
   e a versão anteriores.
7. Se depois de 10 minutos só parte do sistema trocou de versão, o app pede sozinho um reinício completo, uma vez. Se aos 20
   minutos ainda não terminou, a atualização fica como "falhou" e nada é devolvido: use **Pull Latest Images & Restart** no
   Coolify, ou siga o [Rollback](#rollback).
8. Se a versão que sobe não é a de destino nem a de origem, fecha como "falhou" em 60 minutos: siga o [Rollback](#rollback).

**O que as pessoas veem.** Do clique em Atualizar até o reinício, uma faixa em todas as telas diz que há uma atualização em
andamento e que dá para continuar; nos últimos 30 segundos ela faz a contagem. A tela "Reiniciando o sistema" só cobre a página
quando o app cai de fato, e a página recarrega sozinha quando ele volta. O código que conduz a atualização é o da versão
**instalada**: uma mudança nele só aparece na atualização seguinte à que a instala.

Os admins recebem um alerta no sino no fim, em qualquer resultado.

### À mão

1. Faça um backup antes: no painel, **Configuração → Backup → Criar backup agora** (ver
   [`backup-e-restauracao.md`](backup-e-restauracao.md)).
2. Leia as notas da nova Release.
3. Cole no editor do Service o `docker-compose.yml` da Release nova e, nas variáveis do Service, troque `FLUXIE_VERSION` para
   a versão nova (por exemplo `0.2.0`), os dois juntos. Depois que o botão ou o workflow gravou `FLUXIE_VERSION`, colar só o
   compose não troca a imagem: a variável vence o padrão do arquivo.
4. Use **Pull Latest Images & Restart**. O `app` roda as migrações ao subir.

**Regra das migrações.** Entre o app novo subir e o worker, o scheduler e o Reverb trocarem, há código das duas versões
rodando contra o mesmo banco. Toda migração precisa funcionar com o código da versão anterior: adicionar coluna nullable ou
tabela nova é seguro; remover ou renomear coluna, mudar tipo ou reescrever dados que o código velho ainda grava vai em dois
lançamentos (primeiro o código novo que não usa mais o campo, depois a migração que o remove).

**Atualizando uma instalação existente.** Pelo botão **Atualizar**, o compose da Release inteiro (variáveis novas do `waha` e
parâmetros do `postgres`, ver [PostgreSQL](#postgresql-parâmetros-e-medição)) é gravado no Service e o reinício aplica tudo.
Só quem **não ligou o Coolify ao app** precisa colar o compose da Release à mão (passo 3 acima); o Coolify não aplica sozinho
ao compose já instalado as variáveis novas, como `WHATSAPP_FILES_LIFETIME` (`1209600`), `WAHA_SESSION_CONFIG_IGNORE_STATUS`,
`_GROUPS`, `_CHANNELS`, `_BROADCAST` (`true`), `WAHA_APPS_ENABLED` (`True`) e `WAHA_APPS_ON` (`calls,brazilian-phone-numbers`).

**App de números brasileiros do WAHA.** A versão liga o app `brazilian-phone-numbers` em cada canal no próximo início do canal ou
no comando diário (`php artisan app:apply-call-policy`). Rode o comando depois de atualizar para aplicar na hora; cada canal
reinicia a sessão por alguns segundos, uma vez. O compose da Release já traz `WAHA_APPS_ON` com o app.

### PostgreSQL: parâmetros e medição

O `postgres` do compose sobe com parâmetros ajustados por variáveis `PG_*`, todas opcionais. Sem nenhuma, valem os padrões
abaixo (pensados para VPS de 4 GB ou mais). Troque só se a máquina for diferente.

| Variável | Padrão | Para quê |
|---|---|---|
| `PG_SHARED_BUFFERS` | `256MB` | Cache do próprio Postgres |
| `PG_EFFECTIVE_CACHE_SIZE` | `1GB` | Dica ao planejador do tamanho do cache (não aloca nada) |
| `PG_WORK_MEM` | `8MB` | Memória por ordenação ou junção, por conexão |
| `PG_MAINTENANCE_WORK_MEM` | `128MB` | Criação de índice e vacuum |
| `PG_RANDOM_PAGE_COST` | `1.1` | Custo de leitura aleatória: `1.1` para SSD ou NVMe, `4` para HDD |
| `PG_SLOW_MS` | `500` | Consulta mais lenta que isso (ms) vai para o log do `postgres` |

Valores por RAM **livre para o Postgres** (o que sobra na máquina depois do app, do worker, do WAHA, do Redis e de outros
projetos; `free -h`, coluna `available`). A regra é `shared_buffers` perto de 1/4 dessa RAM e `effective_cache_size`
perto de 3/4:

| RAM livre para o Postgres | `PG_SHARED_BUFFERS` | `PG_EFFECTIVE_CACHE_SIZE` | `PG_WORK_MEM` | `PG_MAINTENANCE_WORK_MEM` |
|---|---|---|---|---|
| 1 GB (padrão) | `256MB` | `1GB` | `8MB` | `128MB` |
| 2 GB | `512MB` | `1536MB` | `8MB` | `256MB` |
| 4 GB | `1GB` | `3GB` | `16MB` | `256MB` |
| 8 GB ou mais | `2GB` | `6GB` | `16MB` | `512MB` |

`PG_RANDOM_PAGE_COST` não depende de RAM: deixe `1.1` em SSD e use `4` se o disco for HDD (confirme o tipo com o provedor).
Cada conexão pode usar vários `work_mem` ao mesmo tempo (um por ordenação ou junção), e o sistema chega a cerca de 36 conexões:
`PG_WORK_MEM` alto demais multiplica e pode faltar memória. O `postgres` do compose tem `shm_size: 256mb` (o padrão do Docker é 64 MB),
suficiente para o `work_mem` de 16MB da tabela.

**Como escrever os valores.** Memória com unidade em maiúsculas e sem espaço: `kB`, `MB`, `GB` (`512MB`, não `512mb` nem `512 M`).
Decimal com ponto (`1.1`, não `1,1`). `PG_SLOW_MS` é um número inteiro, em milissegundos. **Valor inválido impede o `postgres`
de subir** (e, sem ele, o app, o worker e o scheduler também não sobem; o app não consegue devolver o compose sozinho). Para
recuperar: corrija ou apague a variável `PG_*` no Coolify, reinicie o Service e leia o motivo no log do `postgres`. Variável
vazia vale como apagada (usa o padrão).

Ficam fixos no compose: `jit=off`, `pg_stat_statements` no preload, `pg_stat_statements.track=top`, `log_lock_waits`, `log_parameter_max_length=0` (o log
de consulta lenta não grava os valores, que podem ser telefone ou texto de cliente), `track_io_timing` e
`idle_in_transaction_session_timeout=5min`. Não há `statement_timeout` global, porque ele mataria o backup e a restauração.

**Como chega a uma instalação existente.** O compose novo vem pelo botão **Atualizar** (ver [Pelo app](#pelo-app)): o app
grava o compose da Release no Coolify e reinicia o Service, o que recria o `postgres` com os parâmetros novos. Durante o reinício
do Service (1 a 2 minutos), o `postgres` também é recriado. Colar o compose à mão só vale para quem não ligou o Coolify ao app.

**Onde ficam as `PG_*`.** Nas variáveis do Service no Coolify. Elas sobrevivem às atualizações, porque o app grava só o
compose e `FLUXIE_VERSION`. Depois de mudar uma, reinicie o Service (o `postgres` recria).

**`pg_stat_statements`.** O app cria a extensão sozinho no boot, só no banco `postgres` e nunca no `fluxie`: uma extensão
nova dentro do `fluxie` faria a restauração recusar os backups. A view enxerga as consultas de todos os bancos (filtre por
`dbid`, como as consultas já fazem). Se o servidor não carregou o preload (compose antigo) ou o papel não tem permissão, o
app só registra um aviso no log e sobe normalmente; a medição fica indisponível até o compose novo chegar.

**Medir.** As consultas estão em `docs/auditoria-postgres-2026-12/` do repositório; o servidor do Coolify não tem o repositório,
então copie os dois `.sql` para lá (ou cole o conteúdo) antes de rodar. O nome do container muda por instalação
(`docker ps | grep postgres`; no Coolify, também aparece no terminal do Service):

```bash
docker exec -i <container-do-postgres> psql -X -U fluxie -d fluxie < diagnostico.sql
docker exec -i <container-do-postgres> psql -X -U fluxie -d postgres < diagnostico-pg-stat-statements.sql
```

O primeiro arquivo roda no banco `fluxie`; o segundo (`pg_stat_statements`) no banco `postgres`. Os contadores são
acumulados desde a criação: para medir uma janela, rode `SELECT pg_stat_statements_reset();` no banco `postgres` e compare
depois. Consulta lenta, espera por lock e conexão parada em transação aparecem nos logs do `postgres` no Coolify.

### Rollback

Quando a versão nova não sobe ou a atualização ficou como "falhou":

1. No Coolify, volte o compose da versão anterior (o `docker-compose.yml` da Release dela) e `FLUXIE_VERSION` para a versão
   anterior, e reinicie.
2. No painel, **Configuração → Backup**, restaure o backup feito logo antes de atualizar: pelo botão, é o que traz a
   versão anterior no nome.

Backup de versão mais velha restaura em versão mais nova (a restauração roda as migrações). Backup de versão mais nova em
versão mais velha é recusado ("Atualize o sistema para essa versão antes de restaurar").

## 4. Para nós

### Ambientes

- **staging** (`staging.inbox.fluxie.com.br`): **Service** com o compose colado de uma pré-release e
  `FLUXIE_UPDATE_PRERELEASE=true`. Atualiza pelo botão **Atualizar** (Configuração → Sistema) a cada pré-release. Merge verde
  na `main` só publica as tags `edge` e `sha-<sha>`; nenhum ambiente muda sozinho.
- **production** (`inbox.fluxie.com.br`): **Service** com o compose colado da Release (como no passo 2 acima). Ao publicar uma
  Release `vX.Y.Z`, o workflow cria as tags `X.Y.Z` e `X.Y` e anexa à Release o compose com a versão no padrão. A production
  se atualiza pelo botão **Atualizar**.

### Soltar uma versão

1. Confira que o `release-image` publicou a imagem `sha-<sha>` do commit a lançar (sem ela a Release falha).
2. Primeiro no staging: crie uma pré-release no commit e espere o `release-image` promover a imagem e anexar o compose:

   ```
   gh release create vX.Y.Z-rc.N --target <sha> --prerelease --generate-notes
   ```

   Depois clique em **Atualizar** em Configuração → Sistema do staging e confira.
3. Aprovado no staging, crie a Release estável no mesmo commit:

   ```
   gh release create vX.Y.Z --target <sha> --generate-notes
   ```

4. Acompanhe o workflow `release-image` no Actions: ele promove a imagem e anexa o compose. Depois clique em **Atualizar** na production.

Releases só no formato `vX.Y.Z[-pré-release]`; outra tag falha na validação. Pré-release publica só a tag completa (sem `X.Y`).

O CI roda a fumaça de atualização (`docker/smoke/upgrade-smoke.sh`): sobe o compose da Release anterior, cria dados e troca
para o compose e a imagem candidatos. Para ela seguir verde:

- Toda mudança no `docker-compose.yml` precisa funcionar aplicada por cima de uma instalação existente: variável nova com
  padrão ou gerada pelo Coolify (`SERVICE_*`), nada que dependa de recolar o arquivo.
- Toda mudança de dados vai em migração, nunca em comando avulso, para que restaurar um backup antigo também atualize os
  dados.

### Zerar sistema (só staging ou instalação de teste)

Em **Configurações → Sistema**, a seção **Zerar sistema** volta a instalação ao zero: apaga o banco, os bancos guardados pelas
restaurações, as mídias, **todos** os backups, os arquivos locais, as filas, o cache, as sessões de login e as sessões do
WhatsApp dos canais (cada canal sai com logout). Não tem volta. Antes, baixe um backup para fora do servidor, porque ele também é apagado.

A ação vem desligada. A variável `FLUXIE_ALLOW_RESET` sai com `false` no compose. Com `true` (Coolify → Service →
Environment, e depois reiniciar), a seção aparece só para admin. Ligue só em staging ou em instalação de teste.

Ao terminar, a instalação volta ao `/instalar`, que pede o código de `SERVICE_PASSWORD_SETUP`, como numa instalação nova.

Se um passo falhar, o sistema fica em manutenção e a página de andamento (`/restauracao`) mostra o comando para continuar.
Rode-o no terminal do serviço `app` (Coolify → Service → `app` → Terminal):

```
php artisan app:reset-system --continue
```

O comando também exige `FLUXIE_ALLOW_RESET=true`: com a variável desligada, ele recusa. Ele só continua com o sistema em
manutenção e por até 24 h depois do começo.

Último recurso: se o worker morreu e a página parou de andar, ou se o WAHA está fora do ar de vez e o zerar não passa, rode
`php artisan up` no terminal do `app`. O sistema volta ao ar com os dados que ainda não foram apagados (o que já se foi não
volta).

### Migrations: expandir antes de contrair

Durante um rollback a versão anterior do código roda sobre o banco já migrado. Por isso a migration só expande (cria
tabela ou coluna, nulo-permitido ou com padrão): apagar coluna ou tabela, renomear e mudar o tipo quebram a versão
anterior. Contrair fica para um PR seguinte, depois que a versão nova rodou em todos os recursos.

O CI reprova migration nova com `dropColumn(s)`, `renameColumn`, `->change()`, `dropConstrainedForeignId(For)`,
`dropTimestamps(Tz)`, `dropSoftDeletes(Tz)`, `dropMorphs`, `dropNullableMorphs`, `dropRememberToken`, `->drop(`/`->dropIfExists(`/
`->rename(` (inclusive via `Schema::connection(...)`) ou `Schema::drop`/`dropIfExists`/`rename` no `up()`. `dropForeign` e `dropIndex`
passam. SQL cru em string (`DB::statement('ALTER TABLE … DROP …')`) não é analisado: a revisão cobre. Quando a contração é de propósito, marque a linha (ou a anterior) com o motivo:

```php
// contract: coluna sem uso desde a v1.4, nenhuma versão suportada a lê
$table->dropColumn('legacy_flag');
```


### Não escalar o worker

O `worker` roda vários processos de fila no mesmo container (um por tipo de trabalho). Não use réplicas dele: com mais de um
processo nas filas de envio, do Google e do bot, a ordem das mensagens se perde.

## 5. Diagnóstico

- **Status estranho na tela Canais** → logs do `waha`; ele loga o engine e a sessão.
- **Webhook não chega** → o app responde `401` quando o HMAC não confere e nada é gravado.
- **QR pedido de novo depois de atualizar** → o volume `waha-sessions` foi apagado ou trocado.
- **Fila parada** → confira se o serviço `worker` está saudável.
- **Zerar falhou e o sistema ficou em manutenção** → rode `php artisan app:reset-system --continue` no terminal do `app`
  (com `FLUXIE_ALLOW_RESET=true`); o passo a passo está em "Zerar sistema", na seção 4.
- **404 ou certificado inválido** → o domínio do serviço `app` não é o real, ou falta um deploy depois de gravá-lo.
