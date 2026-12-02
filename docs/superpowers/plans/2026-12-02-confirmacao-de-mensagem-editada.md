# Confirmação de leitura de mensagem editada — plano curto

> Branch `fix/confirmacao-de-mensagem-editada`. Correção pedida pelo dono em 02/12 (ticket 2026-000045 da produção).

**Sintoma:** a mensagem editada no painel às 9:37 ficou em "Entregue" para sempre, mesmo com o cliente lendo a conversa
depois. Os áudios mandados do celular às 13:21 viraram "Lida" normalmente.

**Causa (investigação):** a edição no WhatsApp é uma mensagem de ação com identificador próprio (doc do WAHA:
`message.edited` traz `id` = ação de edição e `editedMessageId` = a original). Depois da edição, as confirmações
(`message.ack`) de entrega e de leitura chegam com o identificador da ação. O app já grava esse identificador em
`message_edits.action_id` (`ApplyMessageChange::edited`), mas o `ApplyAck` procura só em `messages.wa_message_id`, não acha e
descarta depois das tentativas. No log do worker da produção há "Ack descartado: mensagem nunca apareceu" às 12:38 e 16:09 UTC
(9:38 e 13:09 em Brasília), logo depois da edição e quando o cliente abriu a conversa.

**Correção:** no `ApplyAck`, quando nenhuma mensagem tem o `wa_message_id` do ack, procurar `message_edits.action_id` do mesmo
canal e aplicar o ack (só avança, com a mesma trava) na mensagem editada. Se o ack chegar antes do eco da edição, o caminho de
hoje (devolve `false`, o job tenta de novo) segue valendo.

## Tarefa única

- [x] RED em `tests/Feature/Inbox/ApplyAckTest.php`:
  - `test_ack_da_acao_de_edicao_vale_para_a_mensagem_editada`: mensagem `SENT` com `MessageEdit` (`action_id` =
    `Message::waKey('true_5516997524950@c.us_EDIT1')`); ack 3 com id `true_5516997524950@c.us_EDIT1` → `ApplyAck` devolve
    `true`, a mensagem fica `READ` com `read_at`.
  - `test_ack_da_acao_de_edicao_de_outro_canal_nao_vale`: mesmo `action_id`, mas a mensagem é de outro canal → devolve `false`
    e a mensagem não muda.
  - `test_ack_da_acao_de_edicao_nao_rebaixa`: mensagem `READ`, ack 2 pela ação → segue `READ`.
- [x] GREEN: em `ApplyAck::apply`, se a busca por `wa_message_id` não achar, buscar
  `Message::query()->where('channel_id', ...)->whereIn('id', MessageEdit::query()->select('message_id')->where('action_id', $waId))->lockForUpdate()->first()`.
- [x] Testes de ack, edição e `HandleWahaEvent` verdes; Pint, PHPStan, PHPMD.
- [x] Commit `fix:`.
