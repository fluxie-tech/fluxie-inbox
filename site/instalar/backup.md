# Backup e restauração

O banco (conversas, tickets, contatos, usuários e configuração) é copiado todo dia para o RustFS e pode ser restaurado pela tela. Os anexos ficam fora do backup do banco: já estão no RustFS.

![Tela Configuração, Backup, com a lista de backups e as ações](/imagens/backup-claro.webp)

## O que existe

- **Quando:** todo dia às 02:15, no horário de exibição.
- **O quê:** uma cópia do banco, conferida antes de ser guardada.
- **Nomes:** `fluxie-AAAA-MM-DD-HHMM-diario|semanal|manual|antes.dump`. O tipo `antes` é o backup de segurança que a restauração faz do estado atual antes de trocar o banco.
- **Retenção:** 7 diários, 2 semanais (cópia do diário de domingo), 3 manuais e 2 "antes". O excedente só sai depois que um backup novo é gravado.
- **Tela:** **Configuração → Backup** (só administrador). Lista os backups e tem **Baixar**, **Restaurar**, **Criar backup agora**, o painel **Restaurar de um arquivo do seu computador**, os bancos guardados e a última restauração.
- **Alertas no sino dos administradores:** "Backup do banco falhou", "Backup do banco atrasado" (mais de 26 horas sem backup bom) e "Banco restaurado".

::: tip Guarde uma cópia fora do servidor
Use **Baixar** de vez em quando e guarde o arquivo em outro lugar. Se o servidor se perder, os backups que estavam nele se perdem junto.
:::

## Restaurar pela tela

Este é o caminho normal. A tela recusa e diz o que falta se o ambiente não estiver pronto.

**O ambiente precisa de:**

- `APP_MAINTENANCE_DRIVER=cache` e `APP_MAINTENANCE_STORE=redis` no app, no worker e no scheduler.
- `SESSION_DRIVER=redis` e `CACHE_STORE=redis`.
- Um usuário de banco (`DB_USERNAME`) que possa criar e renomear bancos e conectar no banco `postgres`.

::: danger Só restaure arquivos de origem confiável
A restauração executa o conteúdo do arquivo com o usuário do banco. A tela confere o arquivo, mas isso não protege contra um arquivo forjado de propósito. Envie só arquivos que o próprio sistema gerou. Em produção, prefira `BACKUP_RESTORE_UPLOAD=false` (só restaura backups guardados no sistema) e um usuário de banco que não seja superusuário.
:::

**Passo a passo:**

1. Em **Configuração → Backup**, clique em **Restaurar** na linha do backup. Ou, no painel **Restaurar de um arquivo do seu computador**, escolha um `.dump` deste sistema (até cerca de 100 MB; o painel só aparece se o envio estiver liberado, veja `BACKUP_RESTORE_UPLOAD`).
2. A tela lê o arquivo e mostra a conferência: data, banco de origem, versões e tamanho. Arquivo que não for um backup deste sistema é recusado aqui.
3. Leia "O que vai acontecer", digite `RESTAURAR` e confirme. Abre a página de andamento, que mostra cada passo.
4. Com o sistema ainda no ar, o arquivo é restaurado num banco novo e verificado: tabelas esperadas, pelo menos um administrador ativo e nenhuma migração desconhecida. Backup de versão mais nova que o código é recusado.
5. A **troca** dura segundos, com o sistema em manutenção: o banco atual vira um banco guardado e o novo assume o lugar. Se a troca ou as migrações falharem, ela é desfeita sozinha e o banco anterior continua ativo.
6. No fim a página volta para a tela de Backup. Quem estava logado precisa entrar de novo se o usuário não existir no banco restaurado.
7. Depois da troca, o sistema pede ao WhatsApp as mensagens posteriores ao backup (até 72 horas, nos canais conectados). O resultado chega pelo sino.

**Desfazer.** Os bancos guardados aparecem em **Bancos guardados**. **Voltar para este** faz a troca ao contrário. Eles ficam 7 dias e depois são apagados sozinhos. Cada banco guardado ocupa o tamanho do banco: confira o disco do servidor.

::: warning Lembretes
- **LGPD:** restaurar traz de volta o que foi apagado depois do backup (contatos excluídos, anexos expirados). Reaplique as exclusões pedidas desde a data do backup.
- Tickets, notas e configurações feitos depois do backup não voltam. Só as mensagens do WhatsApp voltam, pela recuperação.
- Não dá para fazer backup durante uma restauração: ele espera.
- Se o sistema ficar preso em manutenção, rode `php artisan up` no terminal do `app` e confira qual banco está ativo.
:::

## Plano B: restaurar num PostgreSQL descartável

Serve para testar um backup sem risco, ou como último recurso. Baixe o arquivo pela tela e restaure num PostgreSQL descartável no seu computador, com Docker (PowerShell):

```powershell
docker run -d --name pg-restore-teste -e POSTGRES_PASSWORD=teste postgres:18-alpine
docker cp "$HOME\Downloads\fluxie-AAAA-MM-DD-HHMM-manual.dump" pg-restore-teste:/tmp/backup.dump
docker exec pg-restore-teste createdb -U postgres fluxie_restaurado
Measure-Command { docker exec pg-restore-teste pg_restore --no-owner -U postgres -d fluxie_restaurado /tmp/backup.dump }
```

Sem mensagem de erro é sucesso. Para conferir que os dados vieram:

```powershell
docker exec pg-restore-teste psql -U postgres -d fluxie_restaurado -c "select (select count(*) from users) as usuarios, (select count(*) from tickets) as tickets, (select count(*) from messages) as mensagens, (select count(*) from contacts) as contatos"
```

Para limpar: `docker rm -f pg-restore-teste`.

::: danger Restaurar em produção sem a tela
Só em incidente. Restaure sempre num banco **novo**, nunca por cima do que está em uso: pare o `worker` e o `scheduler`, crie o banco com `createdb`, rode `pg_restore --no-owner -d <novo> <arquivo>` (cliente 16 ou mais novo), aponte `DB_DATABASE` do app, do worker, do scheduler e do reverb para o banco novo, rode `php artisan migrate --force` e reinicie.
:::

## Desligar ou trocar

- **Parar os backups:** tire `BACKUP_BUCKET` das variáveis e reinicie. O destino vira uma pasta local do container, que some no próximo deploy.
- **Trocar o bucket:** mude `BACKUP_BUCKET`; o novo é criado no próximo deploy. Os arquivos antigos ficam no bucket velho.
