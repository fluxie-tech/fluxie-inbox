# Auditoria PostgreSQL: diagnóstico e plano (13/12/2026)

Base: leitura do código (detalhe em `achados-codigo.md`), medição só leitura em produção e staging no `server001` e `EXPLAIN (ANALYZE, BUFFERS)` num banco local com volume sintético: 1 milhão de mensagens, 100 mil tickets e 20 mil contatos, 1,1 GB (cerca de 6 meses do porte "pequeno"). Nada foi alterado no servidor.

## 1. Diagnóstico geral

**Saudável hoje e sem observabilidade para amanhã.** Produção tem 23 MB (2,1 mil mensagens) e staging 14 MB. Cache hit de 99,99%, zero arquivos temporários, zero deadlocks, 3 a 4 conexões e 22 checkpoints por pedido contra 7,7 mil por tempo. O Postgres usa 35 MB de RAM. O host (4 vCPU, 10 GB, dividido com outros projetos) tem cerca de 6 GB disponíveis. A carga de CPU do host (load por volta de 3,7, com 5 a 16% de steal) vem do `coolify` e do `dockerd`, não do banco.

| Área | Estado |
|---|---|
| Esquema e índices | Bom: índices parciais na fila, GIN trigram na busca, unique parcial de ticket aberto, `CONCURRENTLY` nas migrations recentes. Há uma lacuna real que cresce com o volume (A1). |
| Transações e locks | Bom: as 40 transações não fazem HTTP nem sleep por dentro, e a ordem de locks é consistente. |
| Conexões | Folgadas: teto de cerca de 36 por instância (FPM `max_children=20` + 7 workers + até 6 tarefas do scheduler + Reverb + backup) contra `max_connections=100`. **Pooler não é necessário** neste porte. |
| Configuração | Padrão da imagem (`shared_buffers=128MB`, `work_mem=4MB`, `jit=on`, `random_page_cost=4`), sem `pg_stat_statements` e sem log de consulta lenta. Não dói hoje, mas não dá para medir nada em produção. |
| **Recuperação** | **Maior risco real.** O dump diário vai para o RustFS do mesmo Service, no mesmo servidor (`AWS_ENDPOINT=http://rustfs:9000`, `BACKUP_BUCKET=backups`). Perder o servidor leva junto o banco, os backups e a mídia. Você aceitou 24 h de perda **desde que haja cópia fora do servidor**, e hoje essa cópia não aparece em lugar nenhum do compose nem da config. |

## 2. Otimizações no código e nas consultas

Medido = `EXPLAIN ANALYZE` no banco sintético. Não medido = leitura de código; confirme com `pg_stat_statements` depois do item 3.

### Fazer

**R1. `messages.delivery_status` sem índice (A1). Medido, prioridade alta pelo crescimento.**
`app:drain-outbox` roda a cada minuto (`routes/console.php:16`) e faz `expire` e `waiting` (`app/Services/Inbox/DrainOutbox.php:73-88`), além de `waitingAhead` a cada envio (`app/Services/Inbox/SendTicketMessage.php:144`).
- Com 1 milhão de mensagens, cada uma faz um Parallel Seq Scan: 68 ms e cerca de 42 mil blocos (330 MB) lidos. São 2 varreduras por minuto, mais 1 por envio, que expulsam do cache as páginas úteis.
- A terceira consulta da varredura, `recoverStuck` (`OutboxRecovery.php:31-37`), saiu rápida no teste (0,2 ms). Em produção há 0 mensagens com `wa_message_id IS NULL`, então o segundo índice que o relatório de código propunha (`messages_unsent_id_idx`) fica de fora até aparecer no `pg_stat_statements`.
- Com o índice abaixo cai para 0,14 ms e 5 blocos. O índice só guarda as linhas `queued`, então fica minúsculo.

```sql
CREATE INDEX CONCURRENTLY IF NOT EXISTS messages_queued_channel_id_idx
  ON messages (channel_id, id) WHERE delivery_status = 'queued';
```

**R2. Busca de protocolo por substring (A9). Medido, prioridade baixa.**
`app/Livewire/Search/Palette.php:70` (a cada digitação), `TicketTextSearch.php:27` e o Histórico. Com 100 mil tickets o Seq Scan leva 51 ms; com o índice, 0,3 ms.

```sql
CREATE INDEX CONCURRENTLY IF NOT EXISTS tickets_protocol_trgm
  ON tickets USING gin (protocol gin_trgm_ops);
```

**R3. Segunda passada do `purge-media` (A4). Não medido.** Segue o mesmo padrão de R1: `eachById` filtra colunas sem índice em `messages`, uma vez por dia (`app/Console/Commands/PurgeMediaCommand.php:55-60`). O custo é diário, não por minuto. Entra na mesma migration se o `pg_stat_statements` mostrar que pesa:

```sql
CREATE INDEX CONCURRENTLY IF NOT EXISTS messages_media_unpurged_idx
  ON messages (id) WHERE type = 'media' AND media_path IS NULL AND media_purged_at IS NULL;
```

As três vão numa migration com `$withinTransaction = false`, como as de 2026_12_09. São só adição, então são seguras para o deploy em duas versões.

### Não fazer (o relatório de código sugeria, a medição não sustenta)

| Sugestão | Por que não |
|---|---|
| Reescrever a busca do Histórico (A2, `EXISTS` dentro de `OR`) | No PG 18 o planejador já transforma os `EXISTS` em *hashed SubPlan* e usa os GIN (`contacts_*_trgm`, `messages_body_trgm`). Termo raro: 8 a 12 ms. Termo comum ("boleto", 100 mil mensagens): 174 ms. Aceitável para uma tela de busca. |
| `DROP` dos índices com `idx_scan = 0` | Com 200 a 2.000 linhas o planejador prefere Seq Scan de qualquer jeito, e `idx_scan = 0` aqui só diz que a busca ainda não foi usada. Reavalie com a consulta 4 quando as tabelas passarem de dezenas de milhares de linhas. |
| `fillfactor` em `tickets`, `messages` e `channels` | O HOT já está em 65 a 100% (`channels` 100%, `messages` 75%), o bloat é zero e nada medido pede a mudança. |
| Pooler (PgBouncer) | Cerca de 36 conexões no pico contra 100. Vale reconsiderar só no porte "grande". |
| Pool no ORM | O PDO não tem pool. Os workers mantêm a conexão viva e o FPM abre uma por requisição dentro da rede Docker (sub-milissegundo). Não ligue `PDO::ATTR_PERSISTENT`: com FPM ele deixa estado de sessão entre requisições. |

### Fica para medir com `pg_stat_statements`

- A6: fan-out da Fila a cada `ticket.updated` (`app/Services/Inbox/TicketQueueQuery.php:90-135`), que cresce com atendentes × eventos.
- A3, `tickets.opened_at` dos Relatórios: um `count(*)` de 30 dias levou 3 ms por Index Only Scan em `(status, opened_at)` (skip scan do PG 18), mas foi numa tabela recém-vacuada, e as consultas reais de `AttendanceReport.php:94-116` leem mais colunas. Isso é indício, não prova.
- A3 restante: Histórico do atendente comum por `assigned_user_id`/`sector_id`, só quando `tickets` passar de cerca de 50 mil.
- A5: o lote do encerramento automático é ordenado por `id` com `LIMIT 500` (`app/Services/AutoClose/AutoCloseCandidates.php:37-54`). Mais de 500 candidatos recusados pelo horário prendem o resto, o que é antes um risco de correção que de desempenho. Vale um olhar do `revisor`.
- Retenção de `messages`, `ticket_events` e `failed_jobs`: decisão sua para depois. Neste porte é 1 a 2 GB por ano, sem urgência.

## 3. Ajustes de configuração do PostgreSQL

O compose é instalado por terceiros, então tudo vai por variável com padrão conservador (pensado para VPS de 4 GB+). Os valores de `server001` ficam nas variáveis do Service no Coolify.

```yaml
  postgres:
    image: postgres:18-alpine
    command:
      - postgres
      - -c
      - shared_buffers=${PG_SHARED_BUFFERS:-256MB}
      - -c
      - effective_cache_size=${PG_EFFECTIVE_CACHE_SIZE:-1GB}
      - -c
      - work_mem=${PG_WORK_MEM:-8MB}
      - -c
      - maintenance_work_mem=${PG_MAINTENANCE_WORK_MEM:-128MB}
      - -c
      - random_page_cost=${PG_RANDOM_PAGE_COST:-1.1}
      - -c
      - jit=off
      - -c
      - shared_preload_libraries=pg_stat_statements
      - -c
      - pg_stat_statements.track=top
      - -c
      - log_min_duration_statement=${PG_SLOW_MS:-500}
      - -c
      - log_lock_waits=on
      - -c
      - idle_in_transaction_session_timeout=5min
      - -c
      - track_io_timing=on
```

| Parâmetro | Padrão do compose | `server001` | Motivo |
|---|---|---|---|
| `shared_buffers` | 256MB | 512MB | Hoje 128 MB. A base do porte pequeno chega a 1 a 2 GB por ano, e o cache do SO cobre o resto. |
| `effective_cache_size` | 1GB | 3GB | Só informa o planejador, não aloca nada. O padrão atual da imagem é 4 GB, que supõe a máquina toda para o banco; os 3 GB refletem os ~6 GB livres divididos com outros projetos. |
| `work_mem` | 8MB | 8MB | 36 conexões × 8 MB é seguro, e não há arquivo temporário hoje. |
| `maintenance_work_mem` | 128MB | 256MB | GIN trigram e `CREATE INDEX CONCURRENTLY` em `messages`. |
| `random_page_cost` | 1.1 | 1.1 | VPS com SSD/NVMe. O disco aparece como QEMU virtual, então confirme o tipo com o provedor; em HDD real use 4. |
| `jit` | off | off | Consultas curtas de OLTP: o JIT só soma tempo de compilação. |
| `pg_stat_statements` | ligado | ligado | Sem ele não há como validar A3, A5 e A6 em produção. |
| `log_min_duration_statement` | 500 ms | 250 ms | Consulta lenta vai para o stderr, que aparece nos logs do Coolify. |
| `idle_in_transaction_session_timeout` | 5min | 5min | Solta locks de uma transação esquecida. Conferido: `app/Services/Backup` e `app/Services/Update` não abrem transação no PHP enquanto `pg_dump`, `pg_restore` ou `migrate` rodam (esses ficam ativos, não ociosos). |
| `max_connections` | 100 (manter) | 100 | O teto real é cerca de 36. |

O bloco acima foi subido num container `postgres:18-alpine` descartável e todos os parâmetros aparecem com `source = command line`.

**Autovacuum:** manter o padrão. Bloat é zero, `messages` e `tickets` passaram por 6 e 20 autovacuums e o analyze roda em dia. Reavalie `waha_events` (apagão diário de 7 dias) com a consulta 5 quando a tabela passar de algumas centenas de milhares de linhas.

**Não ligar `statement_timeout` global:** ele mataria o `pg_dump` do backup, o `pg_restore`/troca da restauração (600 a 840 s), `CREATE INDEX CONCURRENTLY` e os jobs `history` de 900 s. Se um dia for preciso, aplique só na conexão web, nunca no papel `fluxie`.

Dois cuidados para aplicar:

1. **Criar o `pg_stat_statements` no banco `postgres`, não no `fluxie`.** O `DumpInspector` (`app/Services/Backup/Restore/DumpInspector.php:20`) só aceita a extensão `pg_trgm` no dump: uma extensão nova dentro do `fluxie` faria a restauração recusar os backups. A view no banco `postgres` enxerga as consultas de todos os bancos (filtre por `dbid`, como na consulta 11). Só depois do reinício com o preload: `psql -U fluxie -d postgres -c "CREATE EXTENSION IF NOT EXISTS pg_stat_statements"`. Para terceiros, a extensão fica opcional: o preload já vem ligado no compose (custo desprezível), e quem quiser medir roda esse comando uma vez, documentado no `docs/deploy.md`. Um passo automático (ex.: o entrypoint do `app` criando a extensão no banco `postgres`) é possível, mas só vale se você quiser.
2. **Instalações existentes:** o botão Atualizar grava o compose da Release no Coolify (`Coolify::putCompose` em `ApplyUpdate`) e reinicia o Service, então o `postgres` sobe com os parâmetros novos, alguns segundos fora do ar. As variáveis `PG_*` ficam no Service e sobrevivem às atualizações. Colar à mão só vale para quem não ligou o Coolify ao app.

**Recuperação (item 1 do plano).** Os discos `backups` e mídia dividem `AWS_ENDPOINT` e credenciais (`config/filesystems.php:64-73`), então hoje não dá para mandar só o backup para fora. Opções, da menor para a maior:
- (a) Confirmar se o provedor da VPS faz snapshot. No host não há cron, timer, `rclone`, `restic` nem `borg` (conferido via SSH), e o compose não tem nada. Snapshot do provedor não aparece de dentro da máquina.
- (b) Variáveis próprias para o disco `backups` (`BACKUP_ENDPOINT`, `BACKUP_KEY`…), com fallback para as atuais, apontando para S3, R2 ou B2 externo. É mudança pequena no código e serve a terceiros.
- (c) Replicar o bucket `backups` com `rclone` num cron do host. Funciona só para você.

A (b) é a que resolve para o produto.

## 4. Consultas de diagnóstico

Estão em `docs/auditoria-postgres-2026-12/diagnostico.sql`. As consultas 1 a 10 rodaram sem erro no PG 18.7 do staging, e a 9 já usa `pg_stat_checkpointer`. As 11 a 13 (`pg_stat_statements`) estão em `diagnostico-pg-stat-statements.sql` e foram validadas num container PG 18 descartável. Elas só funcionam depois do item 3. Para rodar em produção:

```bash
ssh root@server001 "docker exec -i postgres-2f63r2d6tp5iaqsqddxp3yog psql -X -U fluxie -d fluxie" < docs/auditoria-postgres-2026-12/diagnostico.sql
ssh root@server001 "docker exec -i postgres-2f63r2d6tp5iaqsqddxp3yog psql -X -U fluxie -d postgres" < docs/auditoria-postgres-2026-12/diagnostico-pg-stat-statements.sql
```

O nome do container muda por instalação (`docker ps | grep postgres`). Os contadores são acumulados desde a criação (`stats_reset` nulo), então não sirvem para calcular taxa. Para medir uma janela, rode `pg_stat_statements_reset()` e compare depois.

## Ordem sugerida

1. Cópia do backup fora do servidor (opção b): é o maior risco.
2. Compose com as variáveis do item 3 e `pg_stat_statements`, numa pré-release; validar no staging.
3. Migration com R1 e R2 (mais R3 se o `pg_stat_statements` mostrar que pesa).
4. Depois de algumas semanas de produção, rodar as consultas 11 e 12 e reabrir A3, A5 e A6 com números.
