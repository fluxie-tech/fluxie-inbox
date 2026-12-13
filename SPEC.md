# SPEC: saúde do PostgreSQL (índices, configuração e medição)

Origem: auditoria de 13/12/2026 (`docs/auditoria-postgres-2026-12/relatorio.md`, que vale sobre `achados-codigo.md`). Decisão do dono: fazer tudo o que é saudável para o app e o banco, **menos o backup externo**.

## Objetivo

Deixar o banco pronto para crescer até o porte "pequeno" (cerca de 10 atendentes e 5 mil mensagens por dia por instância) e medível em produção, sem mudar comportamento visível. Isso serve ao dono (produção e staging no `server001`) e a quem instalar o template do Coolify, cujo hardware não conhecemos.

## Escopo

### E1. Índices (uma migration, `$withinTransaction = false`, `CREATE INDEX CONCURRENTLY IF NOT EXISTS`, só adição)
- `messages_queued_channel_id_idx ON messages (channel_id, id) WHERE delivery_status = 'queued'`: atende `DrainOutbox::expire/waiting` e `SendTicketMessage::waitingAhead`.
- `tickets_protocol_trgm ON tickets USING gin (protocol gin_trgm_ops)`: atende a busca de protocolo da Palette, do `TicketTextSearch` e do Histórico.
- `messages_media_unpurged_idx ON messages (id) WHERE type = 'media' AND media_path IS NULL AND media_purged_at IS NULL`: atende a segunda passada do `app:purge-media`.
- O `down()` remove os três com `DROP INDEX CONCURRENTLY IF EXISTS`.
- **Aceite:** com volume, o `EXPLAIN` das consultas reais (SQL gerado pelo Eloquent, com valores ligados) usa o índice novo. Em teste, cada índice existe depois do `migrate`, e o predicado parcial casa com o valor que o código usa (`DeliveryStatus::QUEUED->value`, o tipo de mídia).

### E2. Configuração do Postgres no compose (`docker-compose.yml`, serviço `postgres`)
- Um bloco `command:` com parâmetros por variável e padrão conservador:
  - `shared_buffers` ${PG_SHARED_BUFFERS:-256MB}
  - `effective_cache_size` ${PG_EFFECTIVE_CACHE_SIZE:-1GB}
  - `work_mem` ${PG_WORK_MEM:-8MB}
  - `maintenance_work_mem` ${PG_MAINTENANCE_WORK_MEM:-128MB}
  - `random_page_cost` ${PG_RANDOM_PAGE_COST:-1.1}
  - `log_min_duration_statement` ${PG_SLOW_MS:-500}
  - fixos: `jit=off`, `shared_preload_libraries=pg_stat_statements`, `pg_stat_statements.track=top`, `log_lock_waits=on`, `idle_in_transaction_session_timeout=5min` e `track_io_timing=on`.
- Ficam de fora: `statement_timeout` global (mataria backup e restauração), pooler e mudança de `max_connections`.
- **Aceite:** o compose sobe com e sem as variáveis definidas, e `pg_settings` mostra os valores com `source = command line`. Isso foi conferido num container descartável, e o `docker compose config` valida o arquivo.

### E3. `pg_stat_statements` automático
- Ao subir, o app cria `CREATE EXTENSION IF NOT EXISTS pg_stat_statements` no banco **`postgres`**, nunca no banco da aplicação. O `DumpInspector` só aceita `pg_trgm` no dump, e o backup tem de continuar restaurável.
- Só tenta quando o preload está ativo (`shared_preload_libraries` contém `pg_stat_statements`). Sem preload, sem permissão (usuário que não é superusuário) ou sem o banco `postgres`, segue em silêncio, no máximo com um aviso no log, e **nunca impede o app de subir**.
- Idempotente: roda a cada boot.
- **Aceite:**
  - Testes da regra: cria quando o preload está ligado; não tenta quando está desligado; erro de permissão não derruba o boot.
  - Um backup feito depois continua passando no `DumpInspector` (o dump do banco da aplicação não contém a extensão).

### E4. Encerramento automático justo (A5)
- O lote de candidatos de `AutoCloseCandidates` (hoje `ORDER BY tickets.id LIMIT 500`) não pode deixar ticket elegível sem exame para sempre quando há mais de 500 candidatos, por exemplo os recusados pelo horário de atendimento.
- **Aceite:** com mais candidatos que o lote, todo ticket vencido acaba examinado em rodadas sucessivas, e o comportamento de encerrar, avisar e respeitar o expediente fica igual (os testes atuais continuam verdes). Há teste que falha antes da correção (TDD). A abordagem (ordenar pelo prazo mais antigo, cursor ou marca de "checado") fica com o planejador, que justifica a escolha.

### E5. Documentação
- `docs/deploy.md`:
  - as variáveis `PG_*` e como dimensioná-las pelo hardware (tabela por RAM);
  - que o compose novo chega pelo botão Atualizar (o app grava o compose da Release no Coolify e reinicia o Service, o que recria o `postgres` com os parâmetros novos, alguns segundos fora do ar); colar à mão só vale para quem não ligou o Coolify ao app;
  - que as variáveis `PG_*` ficam nas variáveis do Service no Coolify e sobrevivem às atualizações;
  - como rodar `docs/auditoria-postgres-2026-12/diagnostico*.sql`.
- Notas da Release: o reinício do `postgres` e as variáveis `PG_*` opcionais.

## Comandos

- Testes: `php artisan test` (paralelo com bancos próprios, como hoje). Análise: PHPStan, Pint, PHPMD (`CONSTRAINTS.md`).
- Compose: `docker compose -f docker-compose.yml config`.
- Plano com volume: banco de rascunho no `pg-test` local, semeado como na auditoria; apagar ao fim.

- E2 não pode disparar o aviso de "compose editado" (`Preflight::composeEdited`) em quem está com o compose da Release anterior intacto. O aviso compara com o compose da versão que roda, então só a Release nova carrega a mudança.

## Estrutura e estilo

Segue o que existe:
- migration no padrão de `2026_12_09_000001_*` (CONCURRENTLY, fora de transação);
- código de boot junto do que o entrypoint/`AUTORUN` já roda no container `app`;
- serviços em `app/Services`;
- comentários e textos em português.

Regras do `CONSTRAINTS.md` valem sem exceção.

## Testes

TDD em E3 e E4. Em E1, teste de existência e de predicado dos índices. A suíte, o PHPStan, o Pint e o PHPMD ficam verdes. `revisor-de-testes` só se algum teste existente mudar de comportamento (E4).

## Limites

- **Sempre:** só adicionar (índices, parâmetros); toda migração compatível com o código da versão anterior; nada de extensão no banco da aplicação.
- **Perguntar antes:** definir as variáveis `PG_*` com os valores do `server001` (`PG_SHARED_BUFFERS=512MB`, `PG_EFFECTIVE_CACHE_SIZE=3GB`, `PG_MAINTENANCE_WORK_MEM=256MB`, `PG_SLOW_MS=250`); release estável e produção.
- **Nunca:** `statement_timeout` global; apagar índice com base em `idx_scan = 0` de tabela pequena; ler `.env`/`.env.coolify.local`.

## Fora do escopo

Backup externo (decisão do dono). Retenção de `messages`, `ticket_events` e `failed_jobs` (decisão adiada). A3 (Histórico por atendente, `opened_at` dos Relatórios) e A6 (fan-out da Fila): medir com `pg_stat_statements` em produção antes de mexer.
