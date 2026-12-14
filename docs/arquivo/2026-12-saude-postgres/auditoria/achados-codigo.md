# Auditoria PostgreSQL 18: achados de código (2026-12-13)

> **Substituído em parte por `relatorio.md`**, que mediu os achados com volume. Onde os dois divergem, vale o relatório: A2 não precisa de reescrita no PG 18, `fillfactor` e `DROP INDEX` ficam de fora e A3 (`opened_at`) passa a "medir".

Escopo: leitura estática de `database/migrations`, `app/`, `routes/console.php`, `config/` e `docker-compose.yml`. Nenhum `.env` foi lido.
**Não medido:** nada aqui vem de EXPLAIN, `pg_stat_*`, log de consulta lenta ou volume real. Todo achado é **impacto potencial**; a coluna "Validar" diz qual medição confirma. O próprio repositório cita medições antigas (docs/superpowers/notes/2026-10-30-sla-risco-benchmark.md, 1 milhão de tickets; comentários das migrations 2026_12_09), que não foram reexecutadas.

Contexto de infraestrutura (compose): `postgres:18-alpine` sem arquivo de configuração (default: shared_buffers 128 MB, work_mem 4 MB, max_connections 100, sem `pg_stat_statements`, sem `log_min_duration_statement`); sessão, cache e fila em Redis (`docker-compose.yml:34-36`); worker.sh sobe 7 processos `queue:work` (docker/worker.sh) mais php-fpm, scheduler e Reverb, cada um com conexão própria e sem pooler.

## 1. Resumo por severidade

| # | Sev. | Achado |
|---|---|---|
| A1 | alta | `messages.delivery_status` sem índice; 3 varreduras por minuto na tabela mais larga (drain-outbox) |
| A2 | alta | Busca do Histórico: `EXISTS` correlacionado dentro de `OR` impede o uso dos GIN trigram (inclusive o de `messages.body`) |
| A3 | média | `tickets` sem índice em `assigned_user_id`, `sector_id`, `close_reason_id`, `opened_at`, `first_human_reply_at` |
| A4 | média | `purge-media`: segunda passada percorre `messages` inteira todo dia |
| A5 | média | Auto-close: pré-filtro deixa passar tickets que o relógio recusa (expediente), 500 transações por minuto e risco de fome por `ORDER BY id LIMIT 500` |
| A6 | média | Fan-out da Fila: cada `ticket.updated` roda lista aberta + contagens para cada usuário conectado |
| A7 | média | `ticket_events`, `messages`, `failed_jobs` sem purga; `count(*)` do `paginate()` na Auditoria |
| A8 | média | Sem observabilidade do banco (pg_stat_statements, slow log), sem tuning, sem fillfactor em tabelas com UPDATE quente |
| A9 | baixa | Palette: `tickets.protocol ilike '%x%'` sem trigram |
| A10 | baixa | `ticket_sequences`: linha quente travada até o commit em toda criação de ticket |
| A11 | baixa | Índices provavelmente sem uso (escrita à toa) e GIN de `messages.body` pesado |
| A12 | baixa | FKs sem índice sem consulta quente (lista completa na seção 3) |
| A13 | baixa/info | Tipos (json vs jsonb, timestamp sem fuso, notifications.data text), `SELECT *` com colunas largas |

---

## 2. Achados detalhados

### A1 [ALTA] Fila de saída: `delivery_status` sem índice, varrida a cada minuto

- **Onde:** `routes/console.php:16` (`app:drain-outbox` everyMinute); `app/Console/Commands/DrainOutboxCommand.php:21-29`; `app/Services/Inbox/DrainOutbox.php:73-79` (`expire`), `:83-88` (`waiting`), `:63` e `:70` (`exists`); `app/Services/Inbox/OutboxRecovery.php:28,31-37` (`recoverStuck`); `app/Services/Inbox/SendTicketMessage.php:144-148` (`waitingAhead`, a cada envio); `app/Services/Inbox/PanelEcho.php:32-48` (a cada `fromMe` ingerido).
- **SQL aproximado:**
  - `select * from messages where delivery_status = 'queued' and created_at < now() - interval '24 hours' order by id limit 1000` (`eachById`, repetido por lote, sem filtro de canal quando chamado pelo comando)
  - `select * from messages where direction='out' and origin='painel' and updated_at < now()-interval '10 min' and wa_message_id is null and delivery_status is null order by id limit 1000`
  - `select * from channels where status='working' and id in (select channel_id from messages where delivery_status='queued')`
  - `select 1 from messages where channel_id=? and delivery_status='queued' and id < ? limit 1`
- **Índices que existem em `messages`:** pk; `unique(channel_id, wa_message_id)` (2026_10_28_000003); `(ticket_id, sent_at)` (idem); `messages_body_trgm` GIN (2026_10_30_000008); `messages_incoming_sent_at_index (sent_at) where direction='in'` (2026_12_01_000002); `messages_ticket_id_id_index`, `messages_media_retention_index` (2026_12_09_000001_add_inbox_contacts_retention_indexes); `messages_contact_channel_id_index` (2026_12_12_000001). **Nenhum** cobre `delivery_status`, nem `wa_message_id is null`.
- **Efeito:** com `order by id limit N` e zero linhas correspondentes (o caso normal), o planejador percorre a pk inteira e busca o heap de cada linha para filtrar; `in (select channel_id ...)` vira semi-join com varredura total. São 3 passadas na tabela que mais cresce, 1.440 vezes por dia, mais `waitingAhead` e `PanelEcho` em cada mensagem. Cresce linearmente com o histórico de mensagens (nunca purgado).
- **Severidade:** alta (cresce sem teto e roda a cada minuto). **Validar:** `EXPLAIN (ANALYZE, BUFFERS)` das três consultas com a tabela real; `pg_stat_statements` (ver A8).
- **Correção (índices parciais minúsculos, só as linhas em trânsito):**
```sql
-- fora de transação, como as migrations 2026_12_09 ($withinTransaction = false)
CREATE INDEX CONCURRENTLY IF NOT EXISTS messages_queued_channel_id_idx
  ON messages (channel_id, id) WHERE delivery_status = 'queued';
CREATE INDEX CONCURRENTLY IF NOT EXISTS messages_unsent_id_idx
  ON messages (id) WHERE wa_message_id IS NULL AND delivery_status IS NULL;
```
  O segundo também serve `PanelEcho` (`wa_message_id is null`) e `markUnknown` (OutboxRecovery.php:28). Depois, rode `EXPLAIN` com os parâmetros ligados: o predicado do índice parcial precisa casar com a constante `'queued'` (o Laravel liga o valor como parâmetro; com plano personalizado, que o PDO usa por prepare novo a cada execução, o planejador casa; confirme).

### A2 [ALTA] Busca de texto do Histórico não usa nenhum dos índices trigram

- **Onde:** `app/Services/Inbox/HistorySearch.php:33-45` + `app/Services/Inbox/TicketTextSearch.php:25-27` + `app/Models/Contact.php:116-137`.
- **SQL aproximado (termo com 3+ caracteres):**
```sql
select tickets.* from tickets
where status='encerrado' and (assigned_user_id=? or sector_id in (...))   -- atendente; supervisor sem filtro
  and closed_at >= ? and (
        exists (select * from contacts where contacts.id = tickets.contact_id
                and (name ilike '%t%' or nickname ilike '%t%' or email ilike '%t%' or company ilike '%t%' or wa_id like '%d%'))
     or tickets.protocol ilike '%t%'
     or exists (select 1 from messages where messages.ticket_id = tickets.id and messages.body ilike '%t%'))
order by closed_at desc, tickets.id desc limit 26;   -- simplePaginate
```
- **Por que não usa índice:** os três ramos do `OR` são subconsultas correlacionadas (SubPlan por linha de ticket), ou uma coluna sem trigram. O PostgreSQL não vira `EXISTS` sob `OR` em semi-join e não faz BitmapOr entre tabelas diferentes. Resultado: para cada ticket encerrado na janela (padrão 30 dias; sem janela quando `contactId` vem na URL, History/Index.php:86-92) executa a sonda em `contacts` e a varredura de todas as mensagens do ticket por `ilike` (via `messages_ticket_id_id_index` + leitura do corpo, possivelmente TOAST). O `ORDER BY closed_at desc LIMIT` anda pelo `tickets_closed_at` e, para termo raro, percorre toda a janela. Os GIN `messages_body_trgm` (2026_10_30_000008) e `contacts_*_trgm` (2026_12_09_000001_add_lookup_indexes) **só são usados quando a tabela é o alvo direto da consulta** (tela de Contatos, Palette); no Histórico o GIN de `messages.body` provavelmente nunca é lido.
- **Severidade:** alta para o Histórico com texto livre em base grande; média/baixa na Fila (TicketTextSearch.php:25-27 roda só nos abertos, conjunto pequeno).
- **Validar:** `EXPLAIN (ANALYZE, BUFFERS)` com `q=maria` e janela 30 dias vs. sem janela; `pg_stat_user_indexes.idx_scan` de `messages_body_trgm`.
- **Correção (no PHP, sem mudar índice):** trocar os `EXISTS` correlacionados por `IN` não correlacionado, que o planejador executa como hashed SubPlan uma vez (e aí usa os GIN):
```sql
... and (tickets.contact_id in (select id from contacts where name ilike $1 or nickname ilike $1 or email ilike $1 or company ilike $1)
      or tickets.id in (select ticket_id from messages where body ilike $1)
      or tickets.protocol ilike $1)
```
  Melhor ainda, `union` de ids (contatos → `tickets.contact_id` com o índice `tickets_contact_opened_index`; mensagens → `ticket_id`) e filtrar por `tickets.id in (...)`. Para `protocol`, ver A9.

### A3 [MÉDIA] `tickets`: colunas filtradas sem índice

`tickets` tem: pk; `(status, opened_at)` e unique parcial `(contact_id, channel_id) where status <> 'encerrado'` (2026_10_28_000002); `protocol` unique (2026_10_28_000007); parciais `tickets_open_id`, `tickets_open_sla_due`, `tickets_closed_at (closed_at desc, id desc) where status='encerrado'` (2026_10_30_000009); `tickets_contact_opened_index (contact_id, opened_at desc)` (2026_12_09_000001_add_lookup_indexes). Faltam:

| Coluna | Consulta (arquivo:linha) | Efeito | Correção |
|---|---|---|---|
| `assigned_user_id` | `Ticket.php:267-269` (`inHistoryOf`: `assigned_user_id = ? or sector_id in (...)`), `HistorySearch.php:54`, `AttendanceReport.php:300` (por atendente), FK `nullOnDelete` | Histórico do atendente (não supervisor) varre `tickets_closed_at` filtrando; sem BitmapOr possível porque os dois lados do OR não têm índice; apagar usuário varre `tickets` | `CREATE INDEX CONCURRENTLY tickets_assignee_closed_idx ON tickets (assigned_user_id, closed_at DESC) WHERE status = 'encerrado';` |
| `sector_id` | `Ticket.php:241-244,269`, `HistorySearch.php:53,71` (`exists ... tickets.sector_id = sectors.id` por setor apagado, a cada render do Histórico), `AttendanceReport.php:118,277`, FK `nullOnDelete` | idem; o `exists` de HistorySearch.php:71 varre a tabela para cada setor apagado | `CREATE INDEX CONCURRENTLY tickets_sector_closed_idx ON tickets (sector_id, closed_at DESC) WHERE status = 'encerrado';` e `CREATE INDEX CONCURRENTLY tickets_sector_id_idx ON tickets (sector_id);` (a segunda barata, serve o `exists` e a FK) |
| `close_reason_id` | `HistorySearch.php:56`, FK `restrictOnDelete` (2026_11_26_000001) | filtro por motivo varre a janela; excluir motivo varre `tickets` | `CREATE INDEX CONCURRENTLY tickets_close_reason_idx ON tickets (close_reason_id) WHERE close_reason_id IS NOT NULL;` |
| `opened_at` (intervalo) | `AttendanceReport.php:94,201-205` (`period()`, base de todos os cartões de Relatórios), `Team/Index.php:50` | `(status, opened_at)` começa por `status`, não serve para `opened_at between`; cada abertura da tela de Relatórios é seq scan em `tickets` | `CREATE INDEX CONCURRENTLY tickets_opened_at_idx ON tickets (opened_at);` (ou BRIN se a tabela for só de anexar: `USING brin (opened_at)`) |
| `first_human_reply_at` | `AttendanceReport.php:116` (`medianFirstResponse`, chamada em cache de 60 s: `LiveQueue.php:28`) | seq scan a cada 60 s por setor com o bot ativo | `CREATE INDEX CONCURRENTLY tickets_first_reply_idx ON tickets (first_human_reply_at) WHERE first_human_reply_at IS NOT NULL;` |

Severidade média: depende do tamanho de `tickets` (a migration 2026_10_30_000009 cita benchmark de 1 milhão). **Validar:** `EXPLAIN` do Histórico com atendente comum, da tela de Relatórios com 30/90 dias, e `pg_stat_user_tables.seq_scan` de `tickets`.

### A4 [MÉDIA] `app:purge-media`: segunda passada sem índice

- **Onde:** `app/Console/Commands/PurgeMediaCommand.php:55-60` (diário, `routes/console.php:24`).
- **SQL:** `select * from messages where type='media' and media_path is null and media_purged_at is null and created_at < now()-interval '14 days' and id > ? order by id limit 1000`.
- **Índice:** a primeira passada (linha 32) tem `messages_media_retention_index` parcial; esta não. Como `eachById` ordena por `id`, o planejador anda a pk inteira todo dia. Cada mídia sem cópia vira 1 `UPDATE` + 1 `INSERT` em `ticket_events` por linha, fora de transação em lote (linhas 39-45 e 61-67).
- **Correção:** `CREATE INDEX CONCURRENTLY messages_media_unpurged_idx ON messages (id) WHERE type = 'media' AND media_path IS NULL AND media_purged_at IS NULL;` O índice fica pequeno porque as linhas saem do predicado quando recebem `media_purged_at`. Opcional: agrupar os updates em lote (`update ... where id in`) e `insert` múltiplo de `ticket_events`.

### A5 [MÉDIA] Encerramento automático: candidatos que o relógio recusa voltam todo minuto

- **Onde:** `app/Services/AutoClose/AutoCloseCandidates.php:37-54` (pré-filtro, `LIMIT 500`, `ORDER BY tickets.id`); `app/Services/AutoClose/AutoCloseRun.php:41-52`; `AutoCloseDecision.php:30-54` (transação com `lockForUpdate` em `bot_sessions` e `tickets`).
- **Problema:** o comentário do pré-filtro admite que o horário de atendimento "só adia o vencimento"; com `businessHoursOnly`, tickets vencidos de noite continuam candidatos a cada minuto, e cada um custa lock advisory de cache + transação + 2 `SELECT ... FOR UPDATE` + consulta de última mensagem. Com mais de 500 candidatos, os 500 menores `id` ocupam o lote para sempre e o resto não é examinado (fome).
- **Índice:** a seleção em si usa `tickets_open_id` (partial) e `messages (ticket_id, sent_at)`; é barata. O custo está na transação por candidato.
- **Correção:** aplicar o horário de atendimento no pré-filtro quando possível (não consultar candidatos enquanto fechado) ou gravar `auto_close_checked_at`/`next_check_at` e excluir os recentemente recusados; ordenar o lote pelo prazo mais antigo (`order by base asc`) em vez de `id`. **Validar:** `pg_stat_statements` calls/min de `select * from tickets where id = ? for update` fora do expediente.

### A6 [MÉDIA] Amplificação por usuário nos eventos em tempo quase real

- **Onde:** `app/Livewire/Inbox/Queue.php:116-125,207-218,258-287` (`unchanged()` lê tudo antes de decidir não redesenhar); `app/Services/Inbox/TicketQueueQuery.php:90-116` (lista **sem limite**, 2 subconsultas correlacionadas por ticket: `preview` e `unread` via `TicketQueue.php:20-36`, mais `with(contact.tags, channel, tags, assignee, sector)`), `:125-135` (contagens com subconsulta `visibleTo` por ticket), `:52` (`Tag::query()->get()`); `app/Support/SidebarState.php:36-39` e `Ticket::slaBreachedFor` em `app/Livewire/Navigation/QueueItem.php:67-86` a cada `ticket.updated`; `resources/views/partials/head.blade.php:7` (contagem a cada carga de página).
- **Efeito:** cada `ticket.updated` faz cada atendente conectado rodar ~6 a 10 consultas, entre elas a lista de todos os abertos visíveis. O trabalho cresce com usuários × eventos × abertos. A decisão de não redesenhar (digest) não evita a leitura. O código já mitiga: índice parcial `tickets_open_id`, `unchanged()` evita HTML, e `InboxQueryCountTest` limita número de consultas.
- **Índices envolvidos:** `tickets_open_id`, `messages (ticket_id, sent_at)` (preview), `messages (ticket_id, id)` (unread: `id > agent_seen_message_id` mais filtro `direction='in'`, sem índice por direção; ticket com muitas mensagens do cliente sem visto lê todas), `contact_tag`/`ticket_tag` pk.
- **Correção:** (a) lista com `limit` (ex. 200) e paginação por cursor; (b) contagem de não lidas via coluna desnormalizada `unread_count` mantida em `recordInbound`/visto (`Ticket.php:298`), em vez de `count(*)` por ticket por render; (c) cache curto (1-2 s) das contagens por usuário/escopo para absorver rajadas; (d) para o `unread`, índice parcial `messages (ticket_id, id) WHERE direction = 'in'` se não houver a desnormalização. **Validar:** `pg_stat_statements` (calls e total_exec_time) com 10+ atendentes e rajada de mensagens.

### A7 [MÉDIA] Crescimento sem purga

| Tabela | Política hoje | Lacuna |
|---|---|---|
| `waha_events` (`payload json`) | `app:purge-waha-events` diário 03:50, 7 dias, lotes de 5000 por `id` (PurgeWahaEventsCommand.php:23-30; `routes/console.php:27`) | ok. Grande volume de deletes diários em tabela com TOAST: acompanhar bloat (`pgstattuple`), autovacuum por tabela. Particionar por dia seria a solução de DBA, mas o `unique(waha_event_id)` (2026_10_27_000006) usado como deduplicação (`WahaWebhookController.php:36`) é incompatível com particionamento sem incluir `received_at` na chave |
| `audit_logs` | 365 dias (PurgeAuditLogsCommand.php:11) | ok |
| `notifications` | 7 dias (`PurgeNotificationsCommand.php:19`) | sem índice em `created_at` (2026_10_30_000011 só tem o morph): seq scan diário numa tabela que a própria purga mantém pequena; baixo |
| `messages` | só mídia (90 d/14 d, `PurgeMediaCommand.php`); linhas nunca apagadas | cresce para sempre, junto com o GIN do corpo e os 7 índices; sem decisão de retenção documentada (o comentário de 2026_11_13_000005 sugere uma "retenção" de mensagens que não existe no código) |
| `ticket_events` | nenhuma; `purge-media` ainda cria 1 evento `media_purged` por mídia (PurgeMediaCommand.php:40-45,61-67) | maior tabela sem purga depois de `messages`; `Audit/Index.php:60-66` faz `paginate()` (count(*) da janela) sem índice em `(type, created_at)` nem `(actor_user_id, created_at)` (só há `ticket_events_created_at_index`, 2026_12_09_000001_add_lookup_indexes) |
| `ticket_notes`, `message_edits`, `message_reactions`, `tickets`, `contacts` | nenhuma (cascata por ticket) | cresce com o negócio; esperado |
| `failed_jobs` | **nenhuma**: `config/queue.php:136-139` usa `database-uuids`; sem `queue:prune-failed` em `routes/console.php` | cresce sem limite (cada linha guarda `payload` e `exception` inteiros) |
| `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches` | tabelas existem (0001_01_01_*) mas o compose usa Redis (`docker-compose.yml:34-36`) | tabelas mortas; ver `Settings/Users.php:173`: `DB::table('sessions')->where('user_id')->delete()` não derruba ninguém com sessão em Redis (o comentário reconhece; `LogoutInactiveUser` cobre) |
| Redis | `redis-server --requirepass` apenas (`docker-compose.yml:183`): sem `maxmemory`, sem política de despejo, sem AOF | cache, sessão **e fila** no mesmo Redis sem teto: pico de memória derruba tudo; sem AOF, reinício perde jobs enfileirados (fila `outbound` com `tries=1`). Caches têm TTL (verificado em `Cache::put/add/remember`); só `SetupState` e `ResetSystem` usam `forever` |

Correção mínima: `Schedule::command('queue:prune-failed', ['--hours=336'])->daily()`; decidir retenção de `ticket_events` (ex. apagar `media_purged`/eventos de SLA com mais de N meses, em lotes como `PurgeWahaEvents`); índice `CREATE INDEX CONCURRENTLY ticket_events_type_created_idx ON ticket_events (type, created_at DESC);` se o filtro por tipo da Auditoria for usado com frequência; para a Auditoria trocar `paginate` por `simplePaginate`.

### A8 [MÉDIA] Sem observabilidade nem tuning do banco; UPDATE quente sem fillfactor

- **Onde:** `docker-compose.yml:167-179` (sem `command`, sem `postgresql.conf`); `docker/postgres/init.sql` só cria `fluxie_test`. `grep` de `pg_stat`, `slow`, `log_min`, `statement_timeout`, `lock_timeout`, `idle_in_transaction` em `app config docker` não acha configuração (as ocorrências são `PanelPresence` e `AdminDatabase`).
- **Impacto potencial:** sem `pg_stat_statements` o DBA não mede nada acima; shared_buffers de 128 MB para uma base com GIN de corpo de mensagem; sem `statement_timeout`/`lock_timeout`/`idle_in_transaction_session_timeout` um deadlock raro (comentado em `TransferTicket.php:82`) ou transação presa segura locks.
- **UPDATE quente:** `Ticket::recordInbound/recordOutbound` (`Ticket.php:298-338`) fazem 1 UPDATE por mensagem em `tickets`; `ApplyAck.php:63-73` faz até 3 UPDATEs por mensagem de saída (`queued → sent → delivered → read`); `Channel` recebe UPDATE por `session.status` (`HandleWahaEvent.php:145-150`). Colunas atualizadas de rotina (`last_*_at`, `waiting_since`, `updated_at`, `delivery_status`) não são chave de índice, então são candidatas a HOT, que exige espaço livre na página (default fillfactor 100).
- **Correção sugerida (validar com `pg_stat_user_tables.n_tup_hot_upd / n_tup_upd` antes):**
```sql
ALTER TABLE tickets  SET (fillfactor = 85, autovacuum_vacuum_scale_factor = 0.02, autovacuum_analyze_scale_factor = 0.02);
ALTER TABLE messages SET (fillfactor = 90, autovacuum_vacuum_scale_factor = 0.05);
ALTER TABLE channels SET (fillfactor = 80);
```
  Habilitar `shared_preload_libraries='pg_stat_statements'`, `log_min_duration_statement=250ms`, `log_lock_waits=on`, `idle_in_transaction_session_timeout='60s'`, `track_io_timing=on`; dimensionar `max_connections` contra (workers + php-fpm children + scheduler + Reverb) ou colocar pgbouncer em modo transaction (cuidado com `pg_advisory_xact_lock`, que é seguro em modo transaction, e com prepared statements).

### A9 [BAIXA] Palette: busca de protocolo por substring

- **Onde:** `app/Livewire/Search/Palette.php:70`: `select * from tickets where <readableBy> and protocol ilike '%t%' order by lower(protocol) = lower(?) desc, opened_at desc limit N`. O unique de `protocol` (2026_10_28_000007) é btree padrão e não atende `%t%`. Seq scan em `tickets` por digitação (debounce de 200 ms, `palette.blade.php`). `TicketTextSearch.php:27` e `HistorySearch` têm o mesmo `protocol ilike`.
- **Correção:** `CREATE INDEX CONCURRENTLY tickets_protocol_trgm ON tickets USING gin (protocol gin_trgm_ops);`. Alternativa sem índice novo: o protocolo tem formato `AAAA-NNNNNN`; tratar o termo numérico como prefixo (`protocol like 'AAAA-%'`/igualdade) e só usar `ilike %%` como último recurso. **Validar:** `EXPLAIN`; vale só se o seq scan aparecer.

### A10 [BAIXA] `ticket_sequences` serializa a criação de tickets

- **Onde:** `app/Services/Inbox/TicketProtocol.php:9-14`, chamado em `Ticket::creating` (`Ticket.php:86-88`). `insert ... on conflict (year) do update set last = last + 1` bloqueia a **única linha do ano** até o fim da transação que cria o ticket (ingestão: `StoreInbound.php:25`; Nova conversa; importação em `history`). O protocolo é sem lacunas por projeto.
- **Impacto potencial:** transações de ingestão e de importação histórica criando tickets ao mesmo tempo se esperam nesta linha, somadas à espera pelo advisory lock `ticket:contato:canal` (`Ticket.php:79-82`). Hoje há um único worker `inbound`, o que mascara o efeito.
- **Correção:** manter (gapless é decisão de produto); reduzir o tempo preso criando o ticket o mais tarde possível na transação, ou aceitar lacunas usando uma SEQUENCE por ano (`nextval`, sem lock).

### A11 [BAIXA] Índices a validar (escrita sem leitura)

- `waha_events (event, received_at)` (2026_10_27_000006): nenhuma consulta filtra por `event` (verificado em `app/`); `waha_events_received_at_index` (2026_11_13_000003) cobre a purga e `Channels.php:79`. Tabela com muita inserção: candidato a `DROP INDEX CONCURRENTLY`.
- `messages_body_trgm` GIN (2026_10_30_000008): maior índice e maior custo de escrita (cada mensagem). Hoje só o Histórico o poderia usar e, como está escrito (A2), não usa. Confirmar com `idx_scan`; se ficar com a correção de A2, manter e ajustar `gin_pending_list_limit`/`fastupdate`.
- `users.role` (2026_10_27_000001) e `tickets (status, opened_at)` (2026_10_28_000002): baixa seletividade/superado pelos parciais; confirmar com `pg_stat_user_indexes`.
- Triplos de `contacts`: 5 GIN trigram (2026_12_09_000001_add_lookup_indexes) + `lower(name), id`: usados pela tela de Contatos/Palette; ok, custo de escrita em `contacts` baixo.

### A12 [BAIXA] Contagem repetida e consultas redundantes

- `app/Livewire/Contacts/Index.php:160-166`: `paginate()` roda `count(*)` sobre `contacts` (com `ilike`) a cada render e a cada `realtime-reconnected`; `simplePaginate` bastaria se o total não for exibido.
- `Ticket::recordInbound/recordOutbound` terminam com `$this->refresh()` (+1 SELECT por mensagem); `CloseTicket.php:51`, `TransferTicket.php:71` idem.
- `app/Livewire/Settings/Channels.php:80-83`: `WahaEvent::latest('id')->limit(10)->get()` carrega o `payload json` de 10 eventos só para exibir 3 campos. Trocar por `->get(['event','session','received_at'])`. Barato (pk), mas `payload` pode ser grande/TOAST.

---

## 3. Mapa de índices por tabela (vs. consultas quentes)

Legenda: ✓ coberto; ✗ lacuna; (p) parcial.

| Tabela | Índices existentes (migration) | Consultas quentes e cobertura |
|---|---|---|
| `tickets` | pk; `(status, opened_at)`; unique(p) `(contact_id, channel_id) where status<>'encerrado'` (2026_10_28_000002); `protocol` unique (…_000007); `tickets_open_id (id)(p)`, `tickets_open_sla_due(p)`, `tickets_closed_at (closed_at desc, id desc)(p)` (2026_10_30_000009); `tickets_contact_opened_index` (2026_12_09_…lookup) | Fila aberta ✓ (varre `tickets_open_id`, ordena em memória: `waiting_since is null, waiting_since, coalesce(last_inbound_at, opened_at)`); lookup do par contato/canal na ingestão ✓ (índice único parcial casa com `status <> 'encerrado'`); check-sla ✓ (partial, SlaClock.php:63-98); aba Encerrados ✓; Histórico base ✓; atendente/setor/motivo/opened_at/first_human_reply_at ✗ (A3) |
| `messages` | pk; unique `(channel_id, wa_message_id)`; `(ticket_id, sent_at)`; `messages_body_trgm`; `messages_incoming_sent_at_index(p)`; `messages_ticket_id_id_index`; `messages_media_retention_index(p, include media_size)`; `messages_contact_channel_id_index` | busca por `wa_message_id` (ingestão, ack, edição) ✓ unique; transcrição (`ticket_id`, cursor `(sent_at,id)`) ✓ (comparação de linha usa só o prefixo `sent_at`; um `(ticket_id, sent_at, id)` serviria exatamente, ganho pequeno); heatmap ✓ parcial `direction='in'`; `PanelEcho` ✓ por `(contact_id, channel_id, id)`; outbox/`delivery_status` ✗ (A1); purga de mídia 2ª passada ✗ (A4) |
| `contacts` | `wa_id` unique; `lid` unique; `google_resource_name` unique; 5 GIN trgm; `(lower(name), id)` | resolve contato ✓; busca ✓ (BitmapOr dos 5 GIN, ≥3 caracteres); ordem da lista ✓. Sem `unaccent`: busca sensível a acento (funcional) |
| `ticket_events` | `(ticket_id, created_at)`; `(created_at desc, id desc)` | transcrição ✓; Auditoria por data ✓; filtro por tipo/ator ✗ (A7) |
| `ticket_notes` | `(ticket_id, created_at)` | ✓ (`user_id` FK sem índice, ver FKs) |
| `message_edits` / `message_reactions` | `message_id`, `action_id` unique / `(message_id, by)` unique | ✓ (ApplyAck.php:51 usa `action_id`) |
| `waha_events` | pk; `waha_event_id` unique; `(event, received_at)`; `received_at` | dedupe ✓; purga ✓; `event` sem uso (A11); `channel_id` FK sem índice |
| `bot_sessions` | `ticket_id` unique; `bot_sessions_active_expires (expires_at) where state='ativa'` | expire-bot-sessions ✓ (`active()` = `state = 'ativa'`, ExpireBotSessionsCommand.php:22; BotSession.php:48-51); `workflow_version_id` FK sem índice |
| `audit_logs` | `created_at`; `(action, created_at)`; `(actor_user_id, created_at)` | ✓ |
| `notifications` | pk uuid; `(notifiable_type, notifiable_id)` | sino por usuário ✓; purga por `created_at` ✗ (baixo) |
| `ticket_tag` / `contact_tag` | pk composta + `tag_id` | ✓ |
| `sector_user` | unique `(sector_id, user_id)` | `user->sectors()` (`where user_id = ?`, em todo `visibleTo`/`readableBy`) começa pela coluna errada; tabela minúscula, sem efeito prático |
| `channels`, `settings`, `sectors`, `tags`, `quick_replies`, `business_hours`, `holidays`, `workflows*`, `users`, `close_reasons`, `system_updates` | pequenas, uniques/índices simples | ok |
| `failed_jobs`, `sessions`, `cache*`, `jobs` | padrão Laravel | só `failed_jobs` é usada (A7) |

### Comandos de minuto e purgas

| Comando | Frequência | Consulta principal | Índice |
|---|---|---|---|
| `close-inactive-tickets` | 1 min | `AutoCloseCandidates.php:37-54` | ✓ `tickets_open_id` + `messages (ticket_id, sent_at)` (lateral); custo real em A5 |
| `check-sla` | 1 min | `SlaClock.php:63-141` (`adopt`, `schedule`, `due`) | ✓ parciais; `sla_warn_at` sem índice próprio (varre os abertos, pequenos) |
| `expire-bot-sessions` | 1 min | `BotSession::active()->where('expires_at','<=',now())->lazyById(100)` | ✓ parcial |
| `drain-outbox` | 1 min | ver A1 | ✗ |
| `update-watch` | 1 min | `SystemUpdate::open()`, `whereNull('notified_at')`, `notifications ... data::jsonb ->> 'update_id'` (UpdateWatchCommand.php:79-86) | tabelas pequenas; o cast `::jsonb` sobre `notifications.data text` só roda com atualização pendente |
| `purge-waha-events` / `audit-logs` | diário | `where received_at/created_at < ? order by id limit N` + `delete where id in` | ✓ |
| `purge-notifications` | diário | `delete where created_at < ?` | seq scan, tabela pequena |
| `purge-media` | diário | A4 | 1ª passada ✓, 2ª ✗ |

---

## 4. FKs sem índice próprio

`foreignId`/`constrained` sem índice cujo primeiro campo seja a coluna. Em PostgreSQL o `ON DELETE` consulta a tabela filha por essa coluna: sem índice, cada delete/update de pai varre a filha.

| FK | Ação | Consulta quente? | Prioridade |
|---|---|---|---|
| `tickets.assigned_user_id` → users | nullOnDelete | sim (A3) | média |
| `tickets.sector_id` → sectors | nullOnDelete | sim (A3) | média |
| `tickets.close_reason_id` → close_reasons | restrictOnDelete | filtro do Histórico | média |
| `tickets.channel_id` → channels | cascade | não (o unique parcial só cobre abertos); excluir canal varre `tickets` | baixa |
| `messages.author_user_id` → users | nullOnDelete | só eager load por pk; excluir usuário varre `messages` (enorme) | baixa (usuários são desativados, não apagados) |
| `ticket_events.actor_user_id` → users | nullOnDelete | `TicketPanel.php:127` filtra `ticket_id` + ator (usa o índice do ticket); excluir usuário varre a tabela | baixa |
| `ticket_notes.user_id` → users | sem ação (restrict) | idem | baixa |
| `waha_events.channel_id` → channels | nullOnDelete | excluir canal varre a tabela com `payload` | baixa |
| `bot_sessions.workflow_version_id` → workflow_versions | restrictOnDelete | excluir versão varre `bot_sessions` | baixa |
| `sector_user.user_id` | cascade | `user->sectors()`; tabela minúscula | info |
| `channels.workflow_id`, `workflows.updated_by`, `workflow_versions.published_by`, `quick_replies.sector_id`, `system_updates.requested_by` | null/cascade | tabelas pequenas | info |

Com índice: `messages.ticket_id/channel_id/contact_id`, `ticket_events.ticket_id`, `ticket_notes.ticket_id`, `message_*.message_id`, `ticket_tag/contact_tag` (pk + `tag_id`), `audit_logs.actor_user_id`, `passkeys.user_id`, `sessions.user_id`, `tickets.contact_id`.
DDL conjunto para as de prioridade baixa de tabela grande: `CREATE INDEX CONCURRENTLY messages_author_idx ON messages (author_user_id) WHERE author_user_id IS NOT NULL;` (parcial, pequeno) e equivalentes em `ticket_events (actor_user_id)`, `waha_events (channel_id) WHERE channel_id IS NOT NULL`, `tickets (channel_id)`.

---

## 5. Transações, locks e deadlocks

- Varridas as 40 ocorrências de `DB::transaction`/`->transaction(` em `app/` (script de varredura por chaves, procurando `Http::`, `Waha*`, `Storage::`, `sleep`, `Google*`, `Mail`, `Notification::send`): **nenhuma transação envolve chamada HTTP, S3, sleep ou envio ao WAHA**. `AutoCloseDecision.php:43,50` cria a `Message` dentro da transação e despacha o job `afterCommit` (`AutoCloseMessages.php:43`). `GoogleAccount.php:37-64` (`connect`) só grava; o `Http::post` do `disconnect` está fora (`:74`). Eventos de broadcast implementam `ShouldDispatchAfterCommit` (`app/Events/*`); jobs usam `->afterCommit()`. Ressalva: `config/queue.php` deixa `after_commit => false`; qualquer `dispatch` novo dentro de transação sem `afterCommit()` pode rodar antes do commit.
- **Ordem de locks (documentada e consistente):** advisory `ticket:contato:canal` (`Ticket.php:79-82`) → `Sector::lockForReceiving` (`FOR SHARE`, `Sector.php:66-68`) → `bot_sessions FOR UPDATE` → `tickets FOR UPDATE`. Conferido em `ReopenTicket.php:24-31`, `TransferTicket.php:33-43,88-91`, `CloseTicket.php:24-27`, `AutoCloseDecision.php:31-33`, `HandOverTicket.php:43-48,77`. Há uma exceção reconhecida no código: `TransferTicket` bloqueia a sessão do bot antes do setor (`:35-38`) e usa `attempts: 3` contra o deadlock raro (`:82`). Risco residual baixo.
- `hashtext()` em locks advisory é 32 bits: colisões geram espera falsa, nunca erro. `ResolveContact.php:104`, `Ticket.php:81`, `SystemUpdate.php:60` (esta usa chave numérica fixa).
- **Hot row:** `ticket_sequences` (A10).
- `ApplyAck.php:38-46`: `FOR UPDATE` por `(channel_id, wa_message_id)` (unique) numa transação curta ✓; o `retryUnlessDone` com `release(5)` (HandleWahaEvent.php:88-101) gera até 6 tentativas por ack de mensagem que ainda não existe (consulta barata via unique).
- `WahaWebhookController.php:36` usa `firstOrCreate` (SELECT + INSERT): em corrida o segundo falha no unique `waha_event_id`; trocar por `insertOrIgnore`/`upsert` evita exceção e 1 round-trip. Baixo.

## 6. Tipos

- **PK:** todas `bigint identity`, exceto `notifications.id uuid` (v4 aleatório pelo Laravel; tabela é purgada em 7 dias; sem efeito) e as chaves de string (`sessions`, `cache`, `job_batches`). Nenhuma PK uuid v4 em tabela grande.
- **Timestamps:** todas `timestamp(0) without time zone`, gravadas em `APP_TIMEZONE` (default UTC, `config/app.php:68`); a exibição converte (`display_timezone`). Consistente e documentado (`Ticket.php:366`, `AttendanceReport.php:160`). O risco é a conversão manual `at time zone ? at time zone ?` (heatmap) e comparações com `now()` do servidor: dependem de `APP_TIMEZONE` não mudar. Baixo.
- **json vs jsonb:** `waha_events.payload`, `ticket_events.payload`, `audit_logs.detail`, `messages.quoted_snapshot`, `messages.media_waveform`, `contacts.urls`, `ticket_notes.mentions`, `users.alert_settings`, `passkeys.credential` são **json**; `workflows.draft`, `workflow_versions.graph`, `bot_sessions.vars` são **jsonb**. Nenhuma consulta filtra por conteúdo de json (verificado: sem `whereJson*`, sem `payload->`), então não há GIN faltando e json é adequado para `waha_events.payload` (gravar bruto). `ticket_events.payload` foi reescrita em PHP porque json não aceita `||`/`jsonb_set` (migrations 2026_11_26_000001 e 2026_12_02_000003); ao criar uma consulta por conteúdo, migrar para jsonb. `notifications.data` é `text` com cast `data::jsonb ->> ...` em `UpdateWatchCommand.php:86` e `CloseUpdate.php:31`: sem índice possível; ok porque a consulta é filtrada por `notifiable`/tipo e a tabela é purgada em 7 dias.
- **varchar/text:** `string()` = `varchar(255)` sem custo extra no Postgres; `messages.body text default ''` ✓. `status`, `direction`, `type`, `origin` são `varchar` sem `CHECK`/enum: sem efeito em desempenho, valor só de integridade.
- **Colunas largas:** `messages` carrega `body`, `quoted_snapshot json`, `media_waveform json` em todo `select *` do Eloquent (transcrição, `TranscriptQuery.php:96`, até 1000 linhas). Já há projeções estreitas nos caminhos quentes (`opening`, `cursor`, `AutoCloseCandidates`). `waha_events`: `HandleWahaEvent.php:44` precisa do payload; `Channels.php:80` não (A12).

## 7. Busca (ILIKE '%x%' com pg_trgm)

- `Contact::scopeSearch` (`Contact.php:116-137`): `name/nickname/email/company ilike '%t%'` + `wa_id like '%dígitos%'`, um GIN `gin_trgm_ops` por coluna (2026_12_09_000001_add_lookup_indexes). Usa **BitmapOr** dos 5 índices quando `contacts` é o alvo (Contatos, Palette, Nova conversa; debounce de 200 ms na Palette e 300 ms em Nova conversa e Fila; Histórico também com debounce; o da tela de Contatos não foi conferido). Condições: termo com 3+ caracteres (trigram não indexa menos); sem `lower()` (ilike já é tratado pelo operador); sem `unaccent` (busca "joao" não acha "João": é funcional, não de desempenho; para suportar, índice sobre `unaccent(lower(name))` e consulta equivalente).
- `tickets.protocol ilike`: sem trigram (A9).
- `messages.body ilike`: índice existe, **consulta não o aproveita** (A2).
- Fila (`TicketTextSearch.php:25-27`): `whereHas('contact')` correlacionado + `protocol ilike` sob `OR`: sem índice, aceitável porque filtra só os abertos.

## 8. Pontos já bons (não mexer sem medir)

- Índices CONCURRENTLY com `withinTransaction = false`, rotina para recriar índice inválido (`add_lookup_indexes`, `add_inbox_contacts_retention_indexes`); parciais bem pensados (`tickets_open_id`, `tickets_closed_at`, `bot_sessions_active_expires`, `messages_media_retention_index include`, `messages_incoming_sent_at_index`).
- Unique parcial `tickets_one_open_per_contact_channel` + advisory lock: invariante de negócio no banco.
- `SlaClock`: lote de 200 com `UPDATE ... WHERE id IN (subselect)` num comando só, filtros alinhados ao predicado dos parciais.
- Purgas em lotes (`waha_events`, `audit_logs`), `lazyById`/`eachById`, `Cache::lock` nos jobs de minuto, cache com TTL em todas as chaves de trabalho, `LazyLoadingWatch` (`preventLazyLoading` fora de produção) e `InboxQueryCountTest`.
- `HistoryResults` usa `simplePaginate`; lista da transcrição tem cursor, `PAGE`=50 e teto `MAX`=1000; `Team/Index.php` usa query crua sem hidratar modelos, com cache de 60 s para o relatório.
- Ordem de locks documentada e testada; nenhuma transação com HTTP.

## 9. Pedidos de medição para o relatório do DBA

1. `pg_stat_statements` (ativar; ver A8), top 20 por `total_exec_time` e por `calls`.
2. `EXPLAIN (ANALYZE, BUFFERS)` de: as 4 consultas de A1; Histórico com `q`; Relatórios 30 dias; Fila (`open`) com o volume real de abertos; `counts`.
3. `select relname, seq_scan, seq_tup_read, idx_scan, n_live_tup, n_dead_tup, n_tup_hot_upd, n_tup_upd from pg_stat_user_tables order by seq_tup_read desc;`
4. `select indexrelname, idx_scan, pg_size_pretty(pg_relation_size(indexrelid)) from pg_stat_user_indexes order by idx_scan;` (A11).
5. Tamanho por tabela/índice (`pg_total_relation_size`), com `messages`, `waha_events`, `ticket_events`, `failed_jobs` à frente.
6. `pg_stat_activity`: conexões por `application_name`/estado, `idle in transaction`, esperas de lock.

## 10. Consultas ao CodeGraph feitas

1. `InboxQuery TranscriptQuery AutoCloseCandidates tab counts tags counts`
2. `Ticket model scopes open visibleTo readableBy inHistoryOf scopeOpen`
3. `TicketQueueQuery open method, TicketTextSearch apply, ContactSearch`
4. `AutoCloseCandidates ids, CloseInactiveTickets command, CheckSla, ExpireBotSessions, DrainOutbox, UpdateWatch`
5. `TicketQueue withUnread withTag; Contact scopeSearch; SlaClock __invoke; ExpireBotSessions`

Complemento por shell (o CodeGraph não indexa SQL cru nem config): `database/migrations/*` (grep de índices/FKs e leitura das migrations de tickets/messages/índices), `routes/console.php`, `config/{queue,session,cache,database}.php`, `docker-compose.yml`, `docker/worker.sh`, e leituras pontuais por linha de `WahaWebhookController`, `HandleWahaEvent`, `ApplyAck`, `IngestMessage`, `StoreInbound`, `PanelEcho`, `ResolveContact`, `InboundTicket`, `DrainOutbox*`, `OutboxRecovery`, `Purge*Command`, `AttendanceReport`, `HistorySearch`, `Palette`, `SidebarState`, `Queue`/`QueueItem`, `TicketProtocol`.

## 11. Limites desta auditoria

Sem medição (sem EXPLAIN, sem estatísticas, sem volume real). Não foram lidos `.env` nem `.env.coolify.local`. Não auditados: `ImportHistory`/`RecoverMessages` em detalhe (fila `history`, executa em lote), `SyncGoogleContacts`, `BackupDatabase`/`Restore` (SQL administrativo), views Blade. Pedem passada mais funda: o caminho de importação de histórico em volume (A10 + transações longas) e o plano real da Fila com milhares de abertos (A6).
