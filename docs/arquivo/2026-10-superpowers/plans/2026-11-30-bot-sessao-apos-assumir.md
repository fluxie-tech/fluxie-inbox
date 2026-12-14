# Bot não age em ticket que já saiu do pendente

Bug em produção (ticket 31): o ticket saiu do `pendente` pelo painel (transferir ou reatribuir) e a sessão do bot
continuou `ativa`. No prazo, `app:expire-bot-sessions` chamou `handoff`, que mandou o aviso de encaminhamento e
`TransferTicket` devolveu o ticket à fila do setor padrão, sem responsável.

Causa: só `CloseTicket` e `BotEntry::humanTookOver` encerram a sessão; transferir e reatribuir um pendente não.

## Tarefa única (TDD)

- RED em `tests/Feature/Bot/ExpireSessionsTest.php`: ticket com sessão vencida que já está `em_atendimento` com
  responsável (e outro só `aguardando` num setor); depois do comando, responsável, status e setor iguais, nenhuma mensagem
  do bot, nenhum `bot_handoff`, sessão `abandonada`.
- GREEN em `LiveEffects::exclusive`: com a sessão trancada e o ticket relido, se o ticket não está mais `pendente`, a
  sessão vira `abandonada` e o trabalho não roda. Cobre todo caminho que tira o ticket do pendente e o job em andamento.
- `TransferTicket` não muda (transferência humana depende de mover ticket com responsável).
