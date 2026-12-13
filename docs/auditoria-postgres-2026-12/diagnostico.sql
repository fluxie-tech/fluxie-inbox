-- 1. Cache hit ratio (esperado > 99%)
SELECT datname, round(100.0*blks_hit/nullif(blks_hit+blks_read,0),2) AS hit_pct, temp_files, pg_size_pretty(temp_bytes) AS temp, deadlocks, numbackends
FROM pg_stat_database WHERE datname = current_database();

-- 2. Tamanho por tabela (heap, índices, TOAST)
SELECT relname, n_live_tup, n_dead_tup,
       pg_size_pretty(pg_table_size(relid)) AS tabela, pg_size_pretty(pg_indexes_size(relid)) AS indices,
       pg_size_pretty(pg_total_relation_size(relid)) AS total
FROM pg_stat_user_tables ORDER BY pg_total_relation_size(relid) DESC LIMIT 15;

-- 3. Tabelas com muita varredura sequencial E muitas linhas lidas (candidatas a índice quando a tabela passar de ~10 mil linhas)
SELECT relname, n_live_tup, seq_scan, seq_tup_read, idx_scan,
       round(seq_tup_read::numeric/nullif(seq_scan,0)) AS linhas_por_seq
FROM pg_stat_user_tables WHERE seq_scan > 0 AND n_live_tup > 10000
ORDER BY seq_tup_read DESC LIMIT 15;

-- 4. Índices nunca usados (só decida com a tabela grande e as estatísticas acumuladas há semanas; nunca apague unique/pk)
SELECT s.relname AS tabela, s.indexrelname AS indice, s.idx_scan, pg_size_pretty(pg_relation_size(s.indexrelid)) AS tamanho
FROM pg_stat_user_indexes s JOIN pg_index i ON i.indexrelid = s.indexrelid
WHERE s.idx_scan = 0 AND NOT i.indisunique AND NOT i.indisprimary
ORDER BY pg_relation_size(s.indexrelid) DESC;

-- 5. Bloat aproximado e saúde do autovacuum
SELECT relname, n_live_tup, n_dead_tup, round(100.0*n_dead_tup/nullif(n_live_tup+n_dead_tup,0),1) AS dead_pct,
       last_autovacuum::timestamp(0), last_autoanalyze::timestamp(0), autovacuum_count
FROM pg_stat_user_tables ORDER BY n_dead_tup DESC LIMIT 15;

-- 6. Atualizações HOT (sem tocar índice); baixo em tabela de UPDATE quente indica coluna indexada sendo atualizada
SELECT relname, n_tup_upd, n_tup_hot_upd, round(100.0*n_tup_hot_upd/nullif(n_tup_upd,0),1) AS hot_pct
FROM pg_stat_user_tables WHERE n_tup_upd > 100 ORDER BY n_tup_upd DESC;

-- 7. Conexões por estado e transações abertas há muito tempo
SELECT state, wait_event_type, count(*), max(now()-state_change)::interval(0) AS mais_longa,
       max(now()-xact_start)::interval(0) AS transacao_mais_velha
FROM pg_stat_activity WHERE datname = current_database() GROUP BY 1,2 ORDER BY 3 DESC;

-- 8. Quem está esperando lock e quem segura
SELECT a.pid, now()-a.query_start AS ha, a.wait_event_type, a.wait_event, pg_blocking_pids(a.pid) AS bloqueado_por, left(a.query,120) AS consulta
FROM pg_stat_activity a WHERE cardinality(pg_blocking_pids(a.pid)) > 0;

-- 9. Checkpoints (PG 17+: pg_stat_checkpointer). num_requested alto = max_wal_size pequeno
SELECT num_timed, num_requested, buffers_written, stats_reset FROM pg_stat_checkpointer;

-- 10. Configuração efetiva
SELECT name, setting, unit, source FROM pg_settings
WHERE name IN ('shared_buffers','effective_cache_size','work_mem','maintenance_work_mem','max_connections','random_page_cost',
               'shared_preload_libraries','log_min_duration_statement','idle_in_transaction_session_timeout','track_io_timing','jit')
ORDER BY name;
