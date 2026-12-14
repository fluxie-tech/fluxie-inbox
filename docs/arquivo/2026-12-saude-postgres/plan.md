# Plano: saúde do PostgreSQL (índices, configuração e medição)

Source spec: SPEC.md

Fonte: `SPEC.md` (aprovado pelo dono em 13/12/2026). Contexto medido: `docs/auditoria-postgres-2026-12/relatorio.md` (vale sobre `achados-codigo.md`). Tarefas 1 a 7 em `tasks/todo.md`, checkpoints A a D. Skills: `planning-and-task-breakdown`; na construção, `incremental-implementation` + `test-driven-development` (E3 e E4 em TDD); `doubt-driven-development` no pedido ao `revisor` das PRs B e C.

Consultas CodeGraph feitas no planejamento: `AutoCloseCandidates AutoCloseTickets`; `AutoCloseRun AutoCloseClock routes console auto-close schedule`; `DrainOutbox expire waiting SendTicketMessage waitingAhead PurgeMediaCommand DeliveryStatus`; `DrainOutbox expire waiting SendTicketMessage waitingAhead PurgeMediaCommand Palette TicketTextSearch protocol`; `Preflight composeEdited ApplyUpdate putCompose DumpInspector`; `Preflight composeEdited`; `InstalledVersion release current`; `PurgeOldDatabasesCommand RestoreDatabase swap connection database` (achou `AdminDatabase::connection()`, a conexão ao banco `postgres` que a restauração já usa). Leitura direta (o CodeGraph não indexa ou cortou a saída): `docker-compose.yml`, `docker/Dockerfile`, `docker/base/Dockerfile`, `docker/entrypoint/60-prepare-media.sh`, `docker/smoke/{compose-smoke,upgrade-smoke,lib}.sh`, `docker/smoke/compose.override.yml`, `.github/workflows/{tests,compose-smoke}.yml`, `phpunit.xml`, `config/database.php` (bloco `pgsql`), as migrations `2026_12_09_000001_add_lookup_indexes` e `2026_12_12_000001_add_contact_channel_index_to_messages`, `docs/deploy.md`, o fim de `AutoCloseCandidates.php`, `AutoCloseCandidatesTest.php`, `PurgeMediaCommand.php` (segunda passada) e `Preflight::normalized`. Grep para achar testes que leem `pg_indexes` (`SlaSchemaTest`, `HistorySearchTest`) e testes que citam `docker-compose.yml` (só a fixture `release-0.1.0`, nunca o arquivo da raiz).

## Visão geral

Quatro PRs, na ordem do SPEC: **A** (E1, índices) → **B** (E4, lote justo do encerramento automático) → **C** (E3, `pg_stat_statements` no boot) → **D** (E2 + E5, compose e documentação). Cada PR segue o fluxo "até o staging": `implementador` → `revisor` (Opus) → PR → merge com CI verde → pré-release `vX.Y.Z-rc.N` → staging pela tela Sistema. Nada muda na tela; nenhum teste existente muda de comportamento (por isso o `revisor-de-testes` só entra se a tarefa 3 alterar um teste antigo).

## Decisões de arquitetura

### E1. Índices: como provar o predicado parcial

- **Uma migration**, no padrão de `2026_12_09_000001_add_lookup_indexes`: `$withinTransaction = false`, lista nome → definição, apaga antes o índice inválido deixado por um `CONCURRENTLY` interrompido e cria com `create index concurrently if not exists`. O `down()` faz `drop index concurrently if exists` dos três. Os três entram sem condição (o SPEC aprovado vale sobre o "se pesar" do relatório para R3).
- **Teste determinístico por `pg_indexes`**, como o `SlaSchemaTest:37`: um teste com data provider (três cenários) confere que o índice existe, é válido (`pg_index.indisvalid`) e que o `indexdef` traz o trecho que importa.
  - `messages_queued_channel_id_idx`: colunas `(channel_id, id)` e o literal `'${DeliveryStatus::QUEUED->value}'` interpolado do enum. Asserte só o trecho `'queued'`: o Postgres reescreve o predicado com `::text`.
  - `messages_media_unpurged_idx`: o literal `'media'`, `media_path IS NULL` e `media_purged_at IS NULL`. **O código usa a string `'media'` direto** (`PurgeMediaCommand`, `SendTicketMessage::deliver`); não há enum de tipo. O teste usa o mesmo literal e não se inventa constante.
  - `tickets_protocol_trgm`: `USING gin` e `gin_trgm_ops` (não é parcial).
- **Por que não EXPLAIN com `enable_seqscan=off` no teste:** em tabela vazia e suíte paralela o planejador ainda pode preferir `messages_pkey` ou outro índice de `messages`; o teste ficaria instável. O EXPLAIN das consultas reais fica para a **conferência com volume** (tarefa 2), num banco de rascunho no `pg-test`, com o SQL que o Eloquent gera de fato (capturado com `DB::listen`/`toRawSql`) e apagado ao fim.

### E4. Lote justo: cursor por id

- **Abordagem escolhida: cursor.** O critério de desempate é a pergunta "ela passa se os 500 primeiros continuam recusados na mesma hora?":
  - ordenar pelo prazo mais antigo só troca quem fica na cabeça do lote. Um chamado recusado de forma persistente (horário de atendimento com prazo longo, ou um chamado que lança exceção a cada rodada no `AutoCloseRun`) continua prendendo o resto;
  - a marca de "checado" passa, mas pede coluna nova (migration) e um UPDATE por chamado por minuto;
  - o cursor passa, sem migration e sem escrita por chamado.
- **Regra:** `ids()` lê o último id examinado (`Cache`, chave `auto-close:cursor`, sem expirar), filtra `tickets.id > cursor`, ordena por `tickets.id` e busca `LIMIT + 1`, mas devolve só `LIMIT`. **Se veio o `LIMIT + 1`-ésimo** (ainda há mais depois), grava como cursor o último id devolvido; **senão, apaga o cursor** (a próxima rodada recomeça do início). O critério não é "lote cheio": com exatamente 500 candidatos (ou um múltiplo), "lote cheio" gravaria o cursor e a rodada seguinte viria vazia. Com até 500 candidatos, toda rodada começa do zero e devolve o mesmo que hoje: o comportamento coberto por `tests/Feature/AutoClose` e `CloseInactiveTicketsTest` não muda.
- **Onde o estado mora:** no cache da aplicação (Redis em produção, `array` nos testes, pelo `phpunit.xml`). Perder a chave só faz recomeçar do id 0, o comportamento de hoje. Não há corrida: o comando roda com `withoutOverlapping(10)` (`routes/console.php:14`).
- **Custo conhecido (entra no comentário do código):** com mais de 500 candidatos, quem ficou sem vaga de aviso (`MAX_WARNINGS`), sem despedida (`MAX_FAREWELLS`) ou com o lock do bot ocupado espera o cursor dar a volta (no máximo ⌈N/500⌉ rodadas), e não a rodada seguinte. Com até 500 nada muda.
- `AutoCloseCandidatesTest` e `AutoCloseClockTest` instanciam a classe direto (`new AutoCloseCandidates`): ler o cache por fachada dentro de `ids()` não muda o construtor.

### E3. `pg_stat_statements` no boot

- **Onde roda:** script próprio `docker/entrypoint/70-pg-stat-statements.sh`, copiado pelo `docker/Dockerfile` para `/etc/entrypoint.d/` ao lado do `60-prepare-media.sh`. A imagem base (serversideup) roda os scripts em ordem: as automações do Laravel (migrações) antes do 60, e o 70 depois dele. Mesmo portão do 60 (`AUTORUN_ENABLED=true`, só o container `app`). **O 60 não serve de molde**: ele sai com `exit 1` na falha e o container cai. O 70 chama `timeout 15 php artisan app:pg-stat-statements`, escreve um aviso se falhar e **sempre termina em `exit 0`**.
- **Comando + serviço:** `app:pg-stat-statements` (em `app/Console/Commands`) chama um serviço em `app/Services/Database`. O serviço recebe a conexão ao banco `postgres` como parâmetro (a costura dos testes). O comando a obtém de `AdminDatabase::connection()` (`app/Services/Backup/Restore/AdminDatabase.php`), a conexão `pgsql_admin` ao banco `postgres` que a restauração já usa, montada da conexão ativa. **Nada de conexão nova em `config/database.php`.** Nunca usa a conexão padrão, então nada é criado no banco da aplicação e o `DumpInspector` continua aceitando os dumps. Se as regras de camada (`tests/Architecture/LayerRules.php`) recusarem o serviço novo usando `AdminDatabase`, o serviço fica em `app/Services/Backup/` ao lado dela, sem regra afrouxada.
- **Detecção do preload:** `select current_setting('shared_preload_libraries')` na conexão `postgres`, separado por vírgula, sem espaços nem aspas, procurando `pg_stat_statements`. Ligado: `create extension if not exists pg_stat_statements`. Desligado: nada. Qualquer `Throwable` (sem conexão, banco `postgres` inexistente `3D000`, sem permissão `42501`, inclusive para ler o parâmetro, que exige superusuário ou `pg_read_all_settings`) vira **uma** linha `Log::warning` em português, e o comando devolve `SUCCESS`.
- **Como testar sem preload e sem não-superusuário no CI:** o Postgres do CI (`services` do `tests.yml`) e o `pg-test` local não têm preload (o `services` do Actions não aceita `command`) e os dois rodam como superusuário `fluxie`. Por isso:
  1. **Regra no PHPUnit, pela costura:** a conexão é um dublê (`Mockery` de `Illuminate\Database\ConnectionInterface`) que devolve o valor do preload e registra o `statement`, ou lança `QueryException` com SQLSTATE `42501`. Cenários: preload ligado → cria; desligado → não tenta; erro de permissão → não lança e registra aviso. O dublê é aceitável aqui porque o efeito (DDL num banco que o teste não pode preparar) não se observa no servidor de teste; a prova de estado real vem no item 3.
  2. **Comando, contra o servidor real:** com a `AdminDatabase` trocada no contêiner por uma que devolve `connectionTo('<banco que não existe>', …)`, o comando sai 0 com aviso (sem o banco `postgres`).
  3. **Prova real no `compose-smoke.sh`** (compose de produção, preload ligado, superusuário): a extensão existe no banco `postgres` e **não** existe no `fluxie`. Um dump só leva as extensões do próprio banco, então isso prova o aceite do `DumpInspector`. Essa asserção só fica verde com o compose de E2: entra na tarefa 6, que depende da 5.

### E2. Compose

- Bloco `command:` em lista no serviço `postgres`, exatamente o do relatório (seção 3), que já foi validado num container descartável. Nada de `statement_timeout`, pooler ou `max_connections`.
- **`Preflight::composeEdited` (confirmado na leitura):** `InstalledVersion::release()` é a versão que roda (`config('fluxie.version')`). O aviso baixa o compose da Release *dessa* versão e compara com o do Coolify, por `composeContent`: sem chaves `x-`, mapas ordenados, **listas na mesma ordem**, escalares como texto. Quem está na Release anterior com o compose intacto compara anterior com anterior e não vê o aviso. Depois de atualizar, a comparação é nova com nova.
  - **Risco residual:** o Coolify regravar os itens `${PG_*:-…}` dentro de `command:`. Hoje ele preserva `${LOG_LEVEL:-warning}` em `environment`, mas `command` é a primeira lista longa com interpolação. Conferência no staging (checkpoint D): `composeEdited()` falso pelo `tinker` depois da rc. Se der verdadeiro, o plano B é o padrão do serviço `redis`: as variáveis em `environment`, com `sh -c "exec docker-entrypoint.sh postgres -c …=\"$$PG_…\""`.
- **`docker compose config` com e sem `PG_*`:** passo novo no `compose-smoke.sh`. O passo 1 atual já valida sem as variáveis; o novo renderiza com `PG_SHARED_BUFFERS=512MB` (e as outras) e confere o valor no `config`. O `upgrade-smoke.sh` já aplica o compose do PR por cima da Release anterior com dados no `pg-data`. Ganha a conferência de que o `postgres` recriado tem `shared_preload_libraries` com `source = command line` e de que a extensão existe no banco `postgres`.
- Nenhum teste PHP lê o `docker-compose.yml` da raiz: `PreflightTest`, `ApplyUpdateTest` e `FakesUpdateWorld` usam a fixture `tests/Fixtures/update/release-0.1.0-docker-compose.yml`.

### E5. Documentação

`docs/deploy.md` ganha uma seção "PostgreSQL: parâmetros e medição" (variáveis `PG_*` com tabela por RAM, como o compose novo chega pelo **Atualizar**, onde as variáveis ficam, `pg_stat_statements` automático e como rodar `diagnostico*.sql`). As **notas da Release** saem como texto pronto na descrição da PR D, e a sessão principal cola na pré-release e na estável (`gh release create … --generate-notes` só traz títulos de PR).

## Arquivos compartilhados (o implementador roda uma tarefa por vez)

| Arquivo | Tarefas |
|---|---|
| `docker/smoke/compose-smoke.sh` | 6 (asserções de E2 e de E3) |
| `docker/smoke/upgrade-smoke.sh` | 6 |
| `docker/Dockerfile` | 5 |
| `docker-compose.yml` | 6 |
| `docs/deploy.md` | 7 (E5 cobre também o `pg_stat_statements` automático de E3) |
| `app/Services/AutoClose/AutoCloseCandidates.php`, `tests/Feature/AutoClose/AutoCloseCandidatesTest.php` | 3 |

Nenhum arquivo é tocado por duas tarefas: as tarefas podem ir em sequência sem conflito, e as PRs A e B são independentes entre si.

## Lista de tarefas

### PR A: índices (E1), branch `perf/indices-postgres`
- [ ] Tarefa 1: Migration dos três índices + teste de existência e predicado
- [ ] Tarefa 2: Conferência com volume (EXPLAIN das consultas reais)
- [ ] Checkpoint A

### PR B: encerramento automático justo (E4), branch `fix/encerramento-lote-cursor`
- [x] Tarefa 3: Cursor no lote do `AutoCloseCandidates` [testes] [doubt]
- [ ] Checkpoint B

### PR C: `pg_stat_statements` no boot (E3), branch `feat/pg-stat-statements`
- [x] Tarefa 4: Comando e serviço que criam a extensão no banco `postgres` [testes] [doubt]
- [x] Tarefa 5: Script de entrada `70-pg-stat-statements.sh` no container `app`
- [ ] Checkpoint C

### PR D: configuração do Postgres e documentação (E2 + E5), branch `feat/postgres-config`
- [ ] Tarefa 6: Bloco `command:` do `postgres` + asserções nas fumaças [doubt]
- [ ] Tarefa 7: `docs/deploy.md` e notas da Release
- [ ] Checkpoint D (staging)

## Riscos e mitigação

| Risco | Impacto | Mitigação |
|---|---|---|
| O Coolify regrava `${PG_*:-…}` em `command:` e o `composeEdited` acusa edição em todos depois da atualização | Médio | Conferência no staging (checkpoint D) antes da estável; plano B no padrão do `redis` (variáveis em `environment` + `sh -c`) |
| `CREATE INDEX CONCURRENTLY` em `messages` demora no deploy | Baixo | Os índices parciais guardam poucas linhas. O GIN de `protocol` fica em `tickets` (100 mil linhas, segundos). Mesmo padrão das migrations de 09/12 |
| Script de entrada pendurado no boot (banco lento) | Médio | `timeout 15` e `exit 0` sempre. O smoke confere o `app` healthy |
| Cursor atrasa um chamado elegível de id baixo quando há mais de 500 candidatos | Baixo | Atraso limitado a ⌈N/500⌉ rodadas. Com até 500 (inclusive exatamente 500) o comportamento é idêntico ao de hoje, porque o cursor só é gravado quando existe o 501º |
| Reinício do `postgres` na atualização (alguns segundos fora) | Baixo | Já é o que o **Atualizar** faz. Fica nas notas da Release e no `deploy.md` |
| `random_page_cost=1.1` em disco HDD de terceiros | Baixo | Variável `PG_RANDOM_PAGE_COST`. O `deploy.md` manda usar 4 em HDD |

## Perguntas em aberto

1. **Valores `PG_*` do `server001`** (SPEC, "Perguntar antes"): `PG_SHARED_BUFFERS=512MB`, `PG_EFFECTIVE_CACHE_SIZE=3GB`, `PG_MAINTENANCE_WORK_MEM=256MB`, `PG_SLOW_MS=250`. **Recomendação:** o staging fica com os padrões do compose (é o que terceiros recebem e o que a rc testa). Em produção, defina as quatro variáveis no Service do Coolify **antes** de clicar Atualizar para a estável, para o `postgres` subir uma vez só com os valores finais.
2. **Release estável e produção** (SPEC, "Perguntar antes"). **Recomendação:** uma estável só depois do checkpoint D, juntando as PRs A–D, com as notas da tarefa 7.


## Decisões do dono (13/12/2026)

- Plano aprovado em modo `/construir auto`, com autonomia "até o staging".
- Variáveis `PG_*`: o staging fica com os padrões do compose. Na produção, defini-las (`PG_SHARED_BUFFERS=512MB`, `PG_EFFECTIVE_CACHE_SIZE=3GB`, `PG_MAINTENANCE_WORK_MEM=256MB`, `PG_SLOW_MS=250`) antes de atualizar para a estável, com pedido do dono.
- A release estável sai uma vez só, depois do checkpoint D.
