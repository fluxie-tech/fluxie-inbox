# Tarefas: saúde do PostgreSQL (índices, configuração e medição)

Fonte: `SPEC.md` (aprovado em 13/12/2026); decisões e riscos em `tasks/plan.md`. Skills: `incremental-implementation` + `test-driven-development`; `doubt-driven-development` no pedido ao `revisor` das tarefas marcadas [doubt]; `code-review-and-quality` antes de cada PR. Marcas: [testes] = muda comportamento, `revisor-de-testes` antes se um teste existente mudar; [doubt] = regra, dado ou concorrência.

Régua em toda tarefa de código (`CONSTRAINTS.md`, sem exceção): `vendor/bin/pint --test`, `vendor/bin/phpstan analyse`, `composer complexity` (antes do commit que mexe em `app/`), testes afetados e, no fim da PR, `php artisan test --parallel`. Testes precisam do Postgres `pg-test` em 127.0.0.1:5432. Nunca ler `.env` nem `.env.coolify.local`.

---

## PR A: índices (E1), branch `perf/indices-postgres`

## Tarefa 1 (concluída): Migration dos três índices e teste de existência e predicado

**Descrição:** uma migration nova (`database/migrations/<data do dia>_000001_add_queued_protocol_media_indexes.php`) no padrão de `2026_12_09_000001_add_lookup_indexes.php`: `$withinTransaction = false`, lista nome → definição, apaga antes o índice inválido de um `concurrently` interrompido, cria com `create index concurrently if not exists`; `down()` com `drop index concurrently if exists`. Índices: `messages_queued_channel_id_idx ON messages (channel_id, id) WHERE delivery_status = 'queued'` (`DrainOutbox::expire/waiting`, `SendTicketMessage::waitingAhead`); `tickets_protocol_trgm ON tickets USING gin (protocol gin_trgm_ops)` (Palette, `TicketTextSearch`, Histórico); `messages_media_unpurged_idx ON messages (id) WHERE type = 'media' AND media_path IS NULL AND media_purged_at IS NULL` (segunda passada do `app:purge-media`). Comentário de uma linha por índice dizendo a consulta que atende, como na migration de 09/12.

**Critérios de aceite:**
- [x] Depois do `migrate`, os três existem e são válidos (`pg_index.indisvalid`)
- [x] Um teste com data provider (três cenários) confere o `indexdef` de `pg_indexes`: no `queued`, as colunas `(channel_id, id)` e o trecho `'${DeliveryStatus::QUEUED->value}'` interpolado do enum (só o literal: o Postgres reescreve com `::text`); no de mídia, `'media'` (o código usa o literal; não criar constante), `media_path IS NULL` e `media_purged_at IS NULL`; no de protocolo, `gin` e `gin_trgm_ops`
- [x] `migrate:rollback --step=1` remove os três e o `migrate` seguinte os recria

**Verificação:**
- [x] `php artisan test --filter PostgresIndexesTest`, depois `php artisan test --parallel`
- [x] `node .github/scripts/migration-guard.mjs database/migrations/<arquivo novo>` sem erro (só adição)
- [x] Pint e PHPStan verdes (a migration está no escopo do PHPStan)

**Depende de:** nada
**Arquivos:** a migration nova, `tests/Feature/Database/PostgresIndexesTest.php` (novo)
**Testes afetados:** nenhum existente; o `compose-smoke` roda nesta PR (o caminho `database/migrations/**` dispara o workflow)
**PR:** A, junto com a 2
**Tamanho:** S

## Tarefa 2 (concluída): Conferência com volume (EXPLAIN das consultas reais)

**Descrição:** sem código de produção. Num banco de rascunho no `pg-test` (ex.: `fluxie_volume`), semeado como na auditoria (1 milhão de mensagens, 100 mil tickets, 20 mil contatos, com uma fração de `queued` e de mídia sem cópia), rodar as migrations e, para cada consulta, capturar o SQL que o Eloquent gera de fato (`DB::listen` ou `toRawSql` chamando o código real: `DrainOutbox::expire`, `DrainOutbox::__invoke` (`waiting`), `SendTicketMessage::deliver` (`waitingAhead`), a segunda passada do `app:purge-media` e a busca de protocolo da Palette). Depois rodar `EXPLAIN (ANALYZE, BUFFERS)` com os valores ligados. Ao fim, `DROP DATABASE` do rascunho.

**Critérios de aceite:**
- [x] As cinco consultas usam o índice novo (Index/Bitmap/Index Only Scan com o nome dele), com tempo e blocos lidos antes e depois
- [x] Tabela com os números colada na descrição da PR A; o banco de rascunho foi apagado

**Verificação:** `psql -X -U <usuário do pg-test> -d fluxie_volume` com os EXPLAIN; `\l` sem `fluxie_volume` ao fim
**Depende de:** 1
**Arquivos:** nenhum no repositório (script de semeadura no scratchpad, fora do git)
**Testes afetados:** nenhum
**PR:** A
**Tamanho:** S

### Checkpoint A (tarefas 1 e 2)
- [ ] Suíte, PHPStan, Pint e PHPMD verdes; `migration-guard` ok
- [ ] `revisor` (Opus) no diff; PR A; merge com o CI verde (`tests` e `compose-smoke`)
- [ ] Pré-release `rc`, staging atualizado pela tela Sistema; no staging, `select indexname from pg_indexes where indexname in (…)` traz os três

---

## PR B: encerramento automático justo (E4), branch `fix/encerramento-lote-cursor`

## Tarefa 3 (concluída): Cursor no lote do AutoCloseCandidates [testes] [doubt]

**Descrição:** TDD. Primeiro o teste vermelho: com `LIMIT + 1` chamados vencidos (inserção em massa, sem fábrica um a um, para ficar rápido) e o relógio parado (`CarbonImmutable::now()` fixo), duas chamadas seguidas de `ids()` precisam cobrir todos. Hoje a segunda devolve os mesmos 500 e o último fica de fora: o teste falha. Depois a correção em `AutoCloseCandidates::ids()`: lê o cursor (`Cache`, chave `auto-close:cursor`, sem expirar), filtra `tickets.id > cursor`, ordena por `tickets.id` e busca `LIMIT + 1`, devolvendo só `LIMIT`. Se veio o `LIMIT + 1`-ésimo, grava como cursor o último id devolvido; senão, apaga o cursor. Não usar "lote cheio" como critério: com exatamente `LIMIT` candidatos ele gravaria o cursor e a rodada seguinte viria vazia. O comentário da classe explica a volta ao início e o custo (com mais de 500 candidatos, quem ficou sem vaga de aviso ou despedida, ou com o lock do bot ocupado, espera a volta do cursor). Justificativa da escolha em `tasks/plan.md` (E4).

**Critérios de aceite:**
- [x] Teste novo com data provider em `AutoCloseCandidatesTest`. Cenário "mais candidatos que o lote": a 1ª rodada devolve `LIMIT` ids, e a 1ª e a 2ª juntas cobrem todos os `LIMIT + 1`. Cenários "menos que o lote" e "exatamente `LIMIT`": três rodadas seguidas devolvem o mesmo conjunto completo (500 → [500, 500, 500], pega a rodada vazia de um critério "lote cheio"); com `LIMIT + 1` os tamanhos são [500, 1, 500] e a 3ª volta ao início (pega a falta do `Cache::forget`). O primeiro cenário falha antes da correção (registrar a saída vermelha no relatório)
- [x] Com até `LIMIT` candidatos o resultado é idêntico ao de hoje: `tests/Feature/AutoClose/*` e `tests/Feature/Console/CloseInactiveTicketsTest.php` verdes **sem alteração**. Se algum precisar mudar, parar e chamar o `revisor-de-testes`
- [x] Perder o cursor (cache vazio) só recomeça do id 0; nenhuma coluna nova, nenhuma escrita por chamado

**Verificação:**
- [ ] `php artisan test --filter AutoCloseCandidatesTest` vermelho antes e verde depois
- [ ] `php artisan test tests/Feature/AutoClose tests/Feature/Console/CloseInactiveTicketsTest.php`, depois `php artisan test --parallel`
- [ ] Pint, PHPStan e `composer complexity` verdes

**Depende de:** nada (independente da PR A)
**Arquivos:** `app/Services/AutoClose/AutoCloseCandidates.php`, `tests/Feature/AutoClose/AutoCloseCandidatesTest.php`
**Testes afetados:** `AutoCloseCandidatesTest`, `AutoCloseClockTest` (instancia `new AutoCloseCandidates`), `AutoCloseEchoTest`, `PauseAutoCloseTest`, `CloseInactiveTicketsTest` (rodam sem mudança)
**PR:** B, sozinha
**Tamanho:** S

### Checkpoint B (tarefa 3)
- [ ] Suíte, PHPStan, Pint e PHPMD verdes
- [ ] `revisor` (Opus) com `doubt-driven-development` no pedido: a volta do cursor, cache perdido, `withoutOverlapping`, os limites `MAX_WARNINGS`/`MAX_FAREWELLS` e o lock `bot-ticket-*`
- [ ] PR B; merge com o CI verde; pré-release `rc`; staging atualizado; o encerramento automático do staging segue avisando e encerrando (log do `scheduler` sem erro)

---

## PR C: `pg_stat_statements` no boot (E3), branch `feat/pg-stat-statements`

## Tarefa 4 (concluída): Comando e serviço que criam a extensão no banco postgres [testes] [doubt]

**Descrição:** TDD. Sem conexão nova: o banco `postgres` vem de `AdminDatabase::connection()` (`app/Services/Backup/Restore/AdminDatabase.php`, a conexão `pgsql_admin` que a restauração já usa). Serviço em `app/Services/Database/` (ex.: `PgStatStatements`; se as regras de camada recusarem o uso de `AdminDatabase` dali, em `app/Services/Backup/`), com um método que recebe a conexão ao banco `postgres` como parâmetro. Ele lê `current_setting('shared_preload_libraries')`, separa por vírgula sem espaços nem aspas e, se achar `pg_stat_statements`, roda `create extension if not exists pg_stat_statements`. Qualquer `Throwable` vira uma linha `Log::warning` em português, sem relançar. Comando `app:pg-stat-statements` em `app/Console/Commands/`, que passa `AdminDatabase::connection()` ao serviço e sempre devolve `SUCCESS`. Nunca usa a conexão padrão.

**Critérios de aceite:**
- [x] Um teste com data provider, com a conexão como dublê (`Mockery` de `ConnectionInterface`), um cenário por regra: preload com `pg_stat_statements` (inclusive numa lista com outro item e aspas) → o `create extension` é emitido; preload sem ele → nada é emitido; `QueryException` `42501` no `create` → não lança e registra um aviso
- [x] Teste do comando contra o servidor real, com a `AdminDatabase` do contêiner devolvendo `connectionTo('<banco que não existe>', …)`: sai 0 e registra aviso
- [x] Nenhuma extensão nova no banco da aplicação: a conexão padrão não é usada (conferido no `revisor`; a prova de estado fica na tarefa 6)

**Verificação:**
- [ ] `php artisan test --filter PgStatStatements` vermelho antes, verde depois; `php artisan test --parallel`
- [ ] `php artisan app:pg-stat-statements` local (pg-test sem preload) sai 0, sem criar nada
- [ ] Pint, PHPStan, `composer complexity`; regras de camada (`tests/Architecture/LayerRules.php`) verdes sem afrouxar

**Depende de:** nada
**Arquivos:** `app/Services/Database/PgStatStatements.php` (novo), `app/Console/Commands/PgStatStatementsCommand.php` (novo), `tests/Feature/Console/PgStatStatementsCommandTest.php` (novo)
**Testes afetados:** nenhum existente
**PR:** C, junto com a 5
**Tamanho:** M

## Tarefa 5 (concluída): Script de entrada 70-pg-stat-statements.sh no container app

**Descrição:** `docker/entrypoint/70-pg-stat-statements.sh`: mesmo portão do 60 (`[ "${AUTORUN_ENABLED:-false}" = "true" ] || exit 0`), `timeout 15 php /var/www/html/artisan app:pg-stat-statements || echo "aviso: …"` e **sempre** `exit 0`. O 60 não serve de molde, porque sai com 1 na falha. Cabeçalho de comentário em português no estilo do 60. No `docker/Dockerfile`, um `COPY --chmod=755` para `/etc/entrypoint.d/70-pg-stat-statements.sh` ao lado do 60, e o comentário da linha atualizado.

**Critérios de aceite:**
- [x] Com `AUTORUN_ENABLED=false` (worker, scheduler, reverb, `image-check.sh`) o script sai 0 sem chamar o artisan
- [x] Falha ou demora do comando nunca derruba o `app`: o script termina em 0
- [x] O passo 8 do `compose-smoke` (RustFS fora: `app` sai com 1 pelo 60) continua igual, porque o 70 nem roda

**Verificação:**
- [x] `sh -n docker/entrypoint/70-pg-stat-statements.sh` (e `shellcheck`, se houver)
- [x] `docker build --target runtime -f docker/Dockerfile -t fluxie-smoke:local .` e `bash docker/smoke/compose-smoke.sh fluxie-smoke:local` verdes (o preload ainda está desligado: o comando só registra que não tentou)
- [ ] CI `compose-smoke` (smoke e upgrade) verde

**Depende de:** 4
**Arquivos:** `docker/entrypoint/70-pg-stat-statements.sh` (novo), `docker/Dockerfile`
**Testes afetados:** `docker/smoke/compose-smoke.sh`, `upgrade-smoke.sh`, `image-check.sh` (rodam sem mudança)
**PR:** C
**Tamanho:** S

### Checkpoint C (tarefas 4 e 5)
- [ ] Suíte, PHPStan, Pint e PHPMD verdes; CI `tests` e `compose-smoke` verdes
- [ ] `revisor` (Opus) com `doubt-driven-development`: nunca impede o boot, nunca toca o banco `fluxie`, aviso sem segredo no log
- [ ] PR C; merge; pré-release `rc`; staging atualizado e `app` healthy; no log do `app`, uma linha só do passo novo

---

## PR D: configuração do Postgres e documentação (E2 + E5), branch `feat/postgres-config`

## Tarefa 6: Bloco command: do postgres e asserções nas fumaças [doubt]

**Descrição:** no `docker-compose.yml`, serviço `postgres`, o bloco `command:` em lista exatamente como na seção 3 de `docs/auditoria-postgres-2026-12/relatorio.md` (seis parâmetros por variável com padrão e os fixos `jit=off`, `shared_preload_libraries=pg_stat_statements`, `pg_stat_statements.track=top`, `log_lock_waits=on`, `idle_in_transaction_session_timeout=5min`, `track_io_timing=on`), com um comentário curto apontando o `docs/deploy.md`. Fica de fora: `statement_timeout`, pooler e `max_connections`. No `compose-smoke.sh` entram três passos novos:
- `dc config` com `PG_SHARED_BUFFERS=512MB` (e as outras `PG_*`) exportadas mostra os valores, e sem elas mostra os padrões;
- `pg_settings` com `source = 'command line'` para os 12 parâmetros;
- a extensão existe no banco `postgres` e não existe no `fluxie` (`select count(*) from pg_extension where extname = 'pg_stat_statements'`, via `dc exec -T postgres psql -U fluxie -d …`).

No `upgrade-smoke.sh`, depois da troca: `shared_preload_libraries` com `source = command line` e a extensão no banco `postgres`.

**Critérios de aceite:**
- [x] `docker compose -f docker-compose.yml config -q` valida com e sem as `PG_*`
- [x] Fumaças verdes, com as asserções novas de E2 e de E3 (a prova de estado do aceite do `DumpInspector`: o `fluxie` não tem a extensão)
- [x] `Preflight::composeEdited` sem mudança de código. A leitura confirmou que só a Release nova carrega o bloco (ver `tasks/plan.md`, E2), e a conferência no Coolify fica para o checkpoint D

**Verificação:**
- [x] `docker compose -f docker-compose.yml config -q` e `PG_SHARED_BUFFERS=512MB docker compose -f docker-compose.yml config | grep shared_buffers=512MB`
- [x] `bash docker/smoke/compose-smoke.sh fluxie-smoke:local` e `bash docker/smoke/upgrade-smoke.sh fluxie-smoke:local` verdes
- [ ] CI `compose-smoke` verde (confirma na PR)
- [x] `php artisan test --filter "Preflight|ApplyUpdate|SystemPage"` verdes (usam a fixture; a prova de que o Coolify não reescreve `${PG_*:-…}` no `command` é a conferência no staging, Checkpoint D)

**Depende de:** 5
**Arquivos:** `docker-compose.yml`, `docker/smoke/compose-smoke.sh`, `docker/smoke/upgrade-smoke.sh`
**Testes afetados:** as duas fumaças (ganham passos); nenhum teste PHP
**PR:** D, junto com a 7
**Tamanho:** M

## Tarefa 7: docs/deploy.md e notas da Release

**Descrição:** em `docs/deploy.md`, seção nova "PostgreSQL: parâmetros e medição" (depois de "3. Atualizar" ou dentro de "5. Diagnóstico", como couber melhor), com:
- as variáveis `PG_*` e o padrão de cada uma, numa tabela por RAM da VPS (4 GB, 8 GB, 16 GB) e com o `random_page_cost` 4 para HDD;
- que o compose novo chega pelo **Atualizar** (o app grava o compose da Release no Coolify e reinicia o Service, o que recria o `postgres` com os parâmetros novos, alguns segundos fora do ar), e que colar à mão só vale para quem não ligou o Coolify ao app;
- que as `PG_*` ficam nas variáveis do Service no Coolify e sobrevivem às atualizações;
- que o `pg_stat_statements` é criado sozinho no banco `postgres` (nunca no `fluxie`, por causa do backup), e o que acontece sem preload ou sem permissão;
- como rodar `docs/auditoria-postgres-2026-12/diagnostico.sql` e `diagnostico-pg-stat-statements.sql` (comandos do relatório, seção 4, com o nome do container genérico).

Na descrição da PR D, o texto pronto das **notas da Release**: reinício do `postgres` na atualização, `PG_*` opcionais com link para a seção, índices novos (PR A) e o encerramento automático justo (PR B).

**Critérios de aceite:**
- [x] Os quatro pontos de E5 do SPEC estão no `deploy.md`, em português, sem segredo nem nome de container de produção
- [x] As notas da Release estão prontas (texto no relatório da tarefa; vão na descrição da PR D)

**Verificação:** leitura pelo `revisor`; links internos do `deploy.md` abrem (âncoras)
**Depende de:** 6
**Arquivos:** `docs/deploy.md`
**Testes afetados:** nenhum
**PR:** D
**Tamanho:** S

### Checkpoint D (tarefas 6 e 7), staging
- [ ] CI `tests`, `static` e `compose-smoke` verdes; `revisor` (Opus) com `doubt-driven-development` no compose; PR D; merge
- [ ] Pré-release `rc` com as notas da tarefa 7; staging atualizado pela tela Sistema (o `postgres` reinicia)
- [ ] No staging: `select name, setting, source from pg_settings where source = 'command line'` traz os 12 parâmetros com os padrões; `pg_stat_statements` existe no banco `postgres` e não no `fluxie`; `app` healthy
- [ ] No `app` do staging, `php artisan tinker --execute 'var_dump(app(App\Services\Update\Preflight::class)->composeEdited());'` devolve `false` (o Coolify não regravou o `command`). Se der `true`, parar e aplicar o plano B de `tasks/plan.md` (E2)
- [ ] Um backup manual do staging é aceito pelo `DumpInspector` (restauração lista o arquivo sem "não é um backup deste sistema")
- [ ] Perguntas em aberto 1 e 2 (`tasks/plan.md`) respondidas pelo dono antes da estável e da produção
