# Saúde do PostgreSQL (13–14/12/2026)

Processo nascido da auditoria em `docs/auditoria-postgres-2026-12/`. A especificação e o plano estão nesta pasta.

## Entregue (staging em v0.12.1-rc.4)

| PR | O que fez |
|---|---|
| #240 | índices da fila de saída, da segunda passada da purga de mídia e da busca de protocolo |
| #241 | o lote do encerramento automático passa a usar um cursor, sem fome acima de 500 candidatos |
| #242 | `pg_stat_statements` criado no boot, só no banco `postgres` |
| #243 | parâmetros `PG_*` no compose, preload, log de consulta lenta sem parâmetros, `shm_size` e a documentação |

## Ficou de fora

- Backup externo: decisão do dono, e continua sendo o maior risco (relatório da auditoria, seção 1).
- Retenção de `messages`, `ticket_events` e `failed_jobs`: decisão adiada.
- A3 (Histórico por atendente, `opened_at` dos Relatórios) e A6 (fan-out da Fila): medir com `pg_stat_statements` em produção antes de mexer.
- Validar os valores de `PG_*` no `Preflight` antes de atualizar: um valor inválido impede o `postgres` de subir (documentado em `docs/deploy.md`).
- Produção: v0.12.1 publicada em 14/12 e segue com os padrões do compose. Com 23 MB de banco, as `PG_*` só valem quando ele crescer (algumas centenas de MB) ou quando o `pg_stat_statements` mostrar leitura de disco.
