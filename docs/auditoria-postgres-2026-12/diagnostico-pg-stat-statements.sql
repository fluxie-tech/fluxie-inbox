-- 11. Top 15 por tempo total (exige pg_stat_statements; rode no banco postgres)
SELECT round(total_exec_time::numeric,0) AS total_ms, calls, round(mean_exec_time::numeric,2) AS media_ms,
       round((100*total_exec_time/sum(total_exec_time) OVER ())::numeric,1) AS pct, rows,
       shared_blks_hit+shared_blks_read AS blocos, left(regexp_replace(query,'\s+',' ','g'),140) AS consulta
FROM pg_stat_statements WHERE dbid = (SELECT oid FROM pg_database WHERE datname='fluxie')
ORDER BY total_exec_time DESC LIMIT 15;

-- 12. Top 10 por leitura de blocos por chamada (varredura escondida)
SELECT calls, round(((shared_blks_hit+shared_blks_read)::numeric/nullif(calls,0)),0) AS blocos_por_chamada,
       round(mean_exec_time::numeric,2) AS media_ms, left(regexp_replace(query,'\s+',' ','g'),140) AS consulta
FROM pg_stat_statements WHERE dbid = (SELECT oid FROM pg_database WHERE datname='fluxie') AND calls > 50
ORDER BY blocos_por_chamada DESC LIMIT 10;

-- 13. Zerar para medir uma janela nova (depois de um deploy)
-- SELECT pg_stat_statements_reset();
