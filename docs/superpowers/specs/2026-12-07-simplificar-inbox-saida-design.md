# Simplificar a Inbox, subfatia 1b: Saída e ações (design)

Data: 07/12/2026. Branch `refactor/simplificar-inbox` (local, o mesmo da 1a; um PR só no fim da Inbox, quando o dono pedir).
Origem: prompt de revisão e simplificação (`docs/prompt-revisao0712.md`), fatia 1 (Inbox), subfatia 1b depois da 1a Entrada.

## Intenção

Revisar e simplificar o caminho painel → WAHA (envio, caixa de saída, presença, edição, notas) e as ações do ticket
(`app/Actions/Inbox`) sem mudar comportamento observável. Os bugs abaixo, aprovados pelo dono em 07/12, entram cada um como
tarefa `fix:` com RED. Correção e segurança antes de elegância.

A lentidão na troca de conversa da production continua fora desta subfatia: é da 1c (Leitura e tela).

## Escopo (54 arquivos, 3.470 linhas PHP; mais 1 arquivo JS do T9)

- `app/Services/Inbox/`: `AgentRateLimits`, `AttachmentRules`, `ClientPresence`, `ConcurrentReply`, `ConversationHandoff`,
  `ConversationNotStarted`, `ConversationPace`, `DrainOutbox`, `EditTicketMessage`, `MessageActionFailed`, `NoteMentions`,
  `OfflineSchedule`, `OutboundStatus`, `OutboxRecovery`, `OutgoingMessages`, `PanelEcho`, `Presence`, `ReactToMessage`,
  `ReplyClaim`, `ResendTicketMessage`, `RevokeTicketMessage`, `SendFailure`, `SendOnce`, `SendTicketMedia`,
  `SendTicketMessage`, `Signature`, `SlaClock`, `TicketNoteTrash`, `TicketProtocol`, `TypingDelay`.
- `app/Actions/Inbox/`: os 14 arquivos.
- Jobs `DrainOutboxJob`, `GoOfflineJob`, `HandleClientPresence`, `MarkTicketSeenJob`, `SendTicketMessageJob`,
  `SubscribeClientPresenceJob`. Support `NoteBody`, `PresenceMember`. Events `AgentTyping`, `ClientPresenceChanged`.
- Menores aprovados para cá: T2 (`tests/Feature/Inbox/AgentTypingTest.php`) e T9 (menções na nota, inclui
  `resources/js/mention-search.js`).
- Fora da lista, só caller que quebraria: `Contact` (C4), `Message::chatId` (C4),
  `ComposesMessages` (C6, limite do "parou"), `TakesNotes` (B2), `TranscriptQuery::mentionedNames` (B4).

## Retrato inicial

| Medida | Valor |
|---|---|
| Linhas PHP / JS tocável | 3.470 / `mention-search.js` |
| PHPMD (`phpmd.xml`, só os 54 arquivos) | 0 avisos |
| PHPStan (level max, só os 54 arquivos) | 0 erros |
| Testes afetados (`codegraph affected -d 2`) | 229 arquivos; 2.613 testes verdes (9.490 asserções, ~577 s, em blocos de 40) |
| Sem teste direto | `OutboxRecovery::recoverStuck`, `PanelEcho::match`, `AgentRateLimits`, `ConversationPace`, `SendComposedMessage::refusal` |

**Banco da production (EXPLAIN só leitura, OK do dono, 07/12):** `messages` tem 1.108 linhas (904 kB); `waitingAhead`, `expire`,
o `whereIn` do `app:drain-outbox` e `recoverStuck` rodam em 1,5 ms, 0,5 ms, 0,3 ms e 0,2 ms. O índice em `delivery_status` (A1)
não se justifica hoje: fica de fora e anotado.

## Achados

Levantados por quatro leitores (envio e fila; notas e edição; presença e SLA; ações do ticket) e conferidos pelo controlador.
`arquivo:linha` é do HEAD 69099d1e.

### Correções aprovadas pelo dono (07/12): uma tarefa `fix:` cada, com RED

| ID | Sev. | arquivo:linha | Problema | Efeito concreto | Proposta |
|---|---|---|---|---|---|
| D1 | Médio | `Actions/Inbox/OpenTicketForAgent.php:18` | `MarkTicketSeenJob` sai para qualquer um que abre o ticket; só `MarkTicketSeenByAgent` (linha 19) tem a guarda "é meu ou sem dono" | Supervisor que só espia o ticket de outro faz o cliente ver o tique azul | Uma regra "é meu ou sem dono" num método do `Ticket`, usada por `MarkTicketSeenByAgent`, `OpenTicketForAgent` e pela via ao vivo `Livewire/Inbox/Transcript.php:172` (`handleEvent`, que hoje despacha o job para qualquer espectador a cada mensagem `in`). A regra não depende de `visible` (`AgentSeenTest:145-155` exige o job com a aba oculta). O job só recebe o `ticketId`: a guarda fica em quem despacha. RED: `Queue::fake`, supervisor abre ticket EM_ATENDIMENTO de outro e recebe mensagem ao vivo, `assertNotPushed(MarkTicketSeenJob)` nos dois caminhos |
| D3 | Médio | `Actions/Inbox/TransferTicket.php:29,48` × `HandOverTicket.php:96-107` | Ticket PENDENTE (triagem do bot) transferido por humano sai de PENDENTE sem abandonar a `BotSession` nem gravar `bot_abandoned` | Confirmado no desenho: `LiveEffects::exclusive` abandona a sessão em silêncio só quando o bot volta a agir (`ExpireSessionsTest:65-91`); até lá ela fica `ativa`, e a transferência pelo painel não grava `bot_abandoned` | Primeiro o teste: PENDENTE + `BotSession` ativa, transferência pelo atendente, sessão deve ficar abandonada. **Se não falhar, o item sai** (ledger). Se falhar: o abandono do `HandOverTicket` vira um ponto comum. Trava na ordem do `HandOverTicket` (sessão → setor → ticket): a da sessão vem antes de `Sector::lockForReceiving` (`TransferTicket.php:25`), senão há deadlock com `exclusive()`. `LiveQueue:59` (bot, ator nulo, dentro de `exclusive()`) passa um parâmetro nomeado que desliga o abandono; não se testa `$actor !== null` (`PendingStatusTest:117` também usa ator nulo). Evento: ver "Decisões do dono" |
| D2 | Baixo | `Actions/Inbox/TransferTicket.php:54-56` | O evento `transferred` usa `sector_id` e `assigned_user_id` do modelo recebido; a linha travada só lê `id,status` | Com tela velha, a /auditoria grava dono e setor anteriores errados | Ler os dois na mesma consulta travada, como `HandOverTicket` (linhas 40/113). RED: transferir com modelo velho, payload com o dono real |
| D8 | Baixo | `Actions/Inbox/StartConversation.php:49,51-58,61-65` | `pace->reserve` consome o intervalo do canal (30 s) e a vaga horária do contato antes da transação; só o ramo "setor recusado" devolve | Na corrida (ticket criado por outro entre a leitura e a trava) ou em erro de banco, o atendente fica sem enviar e com a reserva gasta | Devolver a reserva no ramo `existing` e em exceção dentro da transação. RED: o ramo `existing` deixa a reserva intacta |
| A2 | Baixo | `Services/Inbox/DrainOutbox.php:77-88`, `OutboxRecovery.php:27-34` | `each()` pagina por offset e o corpo muda `delivery_status`, a coluna do filtro | Acima de 1.000 linhas, cada página seguinte pula até 1.000; o resto fica para o minuto seguinte | `eachById()` nos dois. RED: 1.001 linhas vencidas (`insert` em lote), uma passada falha todas (hoje sobra 1) |
| C2 | Baixo | `Services/Inbox/OfflineSchedule.php:23-24` | TTL do token fixo em 5 min, independente do atraso do job | Fila `outbound` atrasada mais de ~4 min: o `offline` não sai e o celular do atendente deixa de receber push | TTL = atraso + 600 s. RED sem `travel()` (CLAUDE.md: quebra no Redis): espiar o `Cache::put` e afirmar TTL ≥ atraso + 600 s |
| C8 | Baixo | `Jobs/GoOfflineJob.php:27` | `Channel::findOrFail` com canal apagado entre agendar e rodar | Job vai a `failed_jobs`; o resto da presença só loga | `find` e retorno quando nulo, como `HandleClientPresence`. RED: canal apagado, o job termina sem exceção |
| C6 | Baixo | `Livewire/Inbox/Concerns/ComposesMessages.php:263-269`, `AgentRateLimits.php:37` | O limite de 20/min só conta `on`; `typing(false)` e `recording(false)` repetidos chegam ao WAHA sem freio | Laço no navegador gera chamadas síncronas ao WAHA, `AgentTyping` e `GoOfflineJob` sem teto | Contar o `off` numa chave própria (`presence-off:{id}`, 60/min). Uso real: `typing-presence.js` manda `off` só depois de um `on`; `voice-recorder.js` manda 1 `off` por gravação. Um `off` descartado some pelo TTL do cliente (`presence-state.js`, `TYPING_TTL_MS`). RED: acima do teto, `off` não gera `AgentTyping` |
| B8 | Baixo | `Services/Inbox/TicketNoteTrash.php:47-49` | O Desfazer exige só `readableBy`, não `note` (ativo e ticket não encerrado), ao contrário de salvar e apagar nota | Nota recriada num ticket encerrado nos 60 s | `restore` só tem o `ticketId`: `Ticket::find` e `$by->can('note', $ticket)` (a policy já cobre `readableBy` e ativo). RED: encerrado após o `delete`, `restore` devolve falso |
| B1 (T9) | Médio | `resources/js/mention-search.js:61` (`resolveMentions`) + `composer-mode.js:437-438` | `chosen` só cresce e `resolveMentions` pega o primeiro homônimo já escolhido alguma vez | Escolher João(3), trocar por João(4): avisa o 3. `@João ... @João` com os dois escolhidos: o 4 perde o id | Para N ocorrências do mesmo nome no texto valem os N últimos escolhidos desse nome, na ordem de `chosen`. Limite que sobra (`shortcut:`): apagar o 2º `@João` depois de escolher os dois mantém o 4, porque `chosen` só zera no envio (`composer-mode.js:553`). `tests/js/mention-search.test.mjs:49` segue valendo. RED (`node --test`): `resolveMentions('oi @João', ana, [ana[2], ana[3]])` → `[4]`; `resolveMentions('@João e @João', ana, [ana[2], ana[3]])` → `[3, 4]` |

### Recomendados: mesmo comportamento

| ID | Tipo | Sev. | arquivo:linha | Problema | Proposta | Custo |
|---|---|---|---|---|---|---|
| A3 | Simplificação | Baixo | `DrainOutbox.php:82-87`, `OutboxRecovery.php:28-33`, `OutboundStatus.php:69-74,78-85,111-116`, `SendFailure.php:59` | "update FAILED + `failure_code` + `failure_reason` + `MessageStatusChanged`" escrito 5 vezes; `reason($kind, new RuntimeException)` 3 vezes só para satisfazer o tipo | `OutboundStatus::fail(Message, string $code, ?string $reason = null)` (o `fileGone` mantém o texto próprio) e `SendFailure::reason(string $kind, ?Throwable $error = null)` com `$error?->getMessage() ?? ''` no ramo padrão | S |
| A4 | Consistência | Baixo | `SendTicketMessage.php:116` | `replyTo` refaz a busca por identidade que a 1a virou scope | `Message::query()->waMessage(...)` | S |
| A5 | Consistência | Baixo | `OutboxRecovery.php:40-41` | Literais `'out'` e `'painel'` | Os enums | S |
| A6 | Simplificação | Baixo | `AgentRateLimits.php:24-26` | `for` com `hit` repete `RateLimiter::increment($key, 60, $count)` (assinatura conferida no vendor) | `increment` uma vez, protegendo `$count === 0` (hoje não grava nada) | S |
| A7 | Performance | Baixo | `SendTicketMessage.php:40-42`, `Presence.php:45` | `Presence::before` busca de novo o canal que `deliver` já carregou | `setRelation('channel', $channel)` no ticket em `SendTicketMessage::deliver` (único chamador em `app/`) e `Presence.php:45` passa a ler `$ticket->channel` (`channel()->firstOrFail()` sempre vai ao banco). `preventLazyLoading` vale fora da production: teste que chama `before` direto carrega a relação | S |
| C1 | Performance | Baixo | `SlaClock.php:119-122` | `schedule()` chama `addBusinessSeconds` 2× por ticket sem `snapshot()`: 2 consultas de faixas e feriados por chamada | `$hours = $this->hours->snapshot()` no início, como `AutoCloseRun` e `AfterHoursReply` | S |
| C4 | Simplificação | Baixo | `Presence.php:43,87,101`, `SubscribeClientPresenceJob.php:46`, `SendTicketMessage.php:76`, `Message::chatId():138` | `$contact->wa_id ?? (string) $contact->lid` repetido | `Contact::chatId(): string`, usado nesses pontos; `Message::chatId` chama o do contato. Os de fora da Inbox (`ResolveMessageMediaJob`, `Bot/Effects/LiveTyping`) ficam | S |
| C5 | Simplificação | Baixo | `HandleClientPresence.php:30` | `&&` usado como `if` | `if` | S |
| B3 | Performance | Baixo | `NoteMentions.php:36` | `valid()` carrega todos os candidatos e filtra em PHP | Consulta privada extraída de `candidates()`, com `whereKey($ids)` fora do grupo do `orWhere` do `canView` | S |
| B4 | Simplificação | Baixo | `NoteBody.php:18`, `TranscriptQuery.php:47` | Modelos `User` inteiros só para ler `name` | `pluck('name')` / `pluck('name', 'id')` | S |
| B6 (T9) | Teste | Baixo | `tests/Feature/Inbox/NoteMentionTest.php:131-148` | `<= 6` consultas só vale sem mensagens e deixa passar consulta por pessoa | Contagem igual com 6 e com 12 usuários, sem número absoluto | S |
| B7 | Simplificação | Baixo | `EditTicketMessage.php:40`, `RevokeTicketMessage.php:25`, `ReactToMessage.php:34` | `new WahaMessageActions(new WahaClient($message->channel()->firstOrFail()))` 3 vezes | Um método só (em `Message` ou `WahaMessageActions::for`) | S |
| D5 | Simplificação | Baixo | `TransferTicket.php:57`, `HandOverTicket.php:120` | Normalização da nota repetida | Uma linha `trim(...) ?: null` em cada, sem helper | S |
| D6 | Consistência | Baixo | `ClaimTicket.php:23` × `TicketPolicy.php:26-29` | A Action e a policy descrevem "assumível" de jeitos diferentes (o estado que diverge é impossível hoje) | Comentário de uma linha: a Action é o piso atômico; a regra de pessoa é da policy | S |
| D10 | Performance | Baixo | `CloseTicket.php:48,54` | `refresh()` duas vezes quando fecha | O de fora só `if (! $closed)` | S |
| D12 | Performance | Baixo | `HandOverTicket.php:26,44` | `canHandleSector` fora e dentro da transação no caso "mantém setor" | Só entra junto com D3, se D3 se confirmar | S |
| T2 | Teste | Baixo | `tests/Feature/Inbox/AgentTypingTest.php:122-131` (chave na 125) | Chave do limitador escrita à mão no teste | Esgotar o limite pela porta pública: `while (app(AgentRateLimits::class)->allowPresence($agent)) {}` | S |
| B5 (T9) | Doc | Baixo | `NoteBody.php:23-35` | Nome com `*`, `_` ou `~` nas pontas perde o destaque (`_` no meio não quebra) | `shortcut:` documentando o limite, sem mudar código | S |

Antes de A2, A3 e A5: caracterização de `OutboxRecovery::recoverStuck` (linha do painel com status nulo e `updated_at` de 11 min
vira `FAILED/unknown`; a de 9 min e a com `wa_message_id`, não). Antes de A6: `reserveSends(3)` com teto 5 deixa 2;
`reserveSends(6)` não consome nada. Antes de C1: contagem de consultas do `schedule()` com 2 tickets.

## Decisões do dono

- **D3, evento na linha do tempo (dono, 07/12: tipo e texto novos):** a saída da triagem por ação do painel grava um tipo novo,
  `bot_ended_by_team`, com o rótulo "A equipe encaminhou durante a triagem; a Automação encerrou" em `TicketEventText::TYPES`.
  Vale para `TransferTicket` e para o `HandOverTicket` (que hoje grava `bot_abandoned`, cujo texto "Equipe respondeu pelo
  celular" é falso para o painel). `bot_abandoned` fica para a resposta pelo celular. Antes de trocar o `HandOverTicket`, conferir
  que nada filtra ou conta `bot_abandoned` vindo dele (relatórios, /auditoria, testes); se algo depender, o `HandOverTicket` fica
  como está e o ledger registra.
- **B2, ordem do aviso de menção (dono, 07/12: corrigir se pequeno):** é pequeno, entra como `fix:`. Em `TakesNotes::saveNote`
  (linhas 41-43) a ordem passa a `create` → `TicketUpdated::dispatch` → `notify`: a nota aparece a todos mesmo se o aviso falhar.
  Sem transação nova. RED: `NoteMentions::notify` lançando (mock), `TicketUpdated` despachado mesmo assim.

## Fica de fora, e por quê

- **A1** índice em `delivery_status`: a production mede abaixo de 1,5 ms com 1.108 mensagens. Reabrir quando `messages` passar de
  centenas de milhares de linhas.
- **A8** `failed_jobs` com falhas esperadas do WAHA: muda logs; não foi pedido. Fica para quando o dono quiser medir.
- **A9** `SendTicketMessage::__invoke` só usado em testes: custo M em 10 arquivos de teste para 7 linhas.
- **B9** `deleteNote` sem reconferir a visibilidade do ticket: só apaga a própria nota, com estado velho no navegador.
- **C3** `newerThan` sem `try`: o único chamador já está dentro de `Presence::attempt`.
- **C7** timeout das chamadas de presença no painel e **C9** visto com canal desconectado: mudam comportamento, não foram pedidos.
- **D4** array "reinicia o SLA" repetido: há 2 cópias aqui e 2 no bot. Extrair só metade piora; entra na fatia do bot.
- **D7** `TicketAssigned` dentro da transação: muda o momento do aviso; nada roda depois do `announce`, então o risco real é baixo.
- **D9** repasses do `TicketPanel`, **D13** fundir `OpenTicketByAgent`: abordagem 2, não escolhida.
- **D11** docblocks "autorização é do chamador": sem brecha; só ruído.
- **D14** canal e setor forjados na Nova conversa: o `guard` já recusa.
- `PanelEcho` e o A12 da 1a: reavaliados, seguem só como risco anotado (o cruzamento eco × `sent/failed` é idempotente).

## Abordagens

1. **Simplificar dentro dos arquivos atuais (escolhida pelo dono, 07/12):** os recomendados acima mais as correções aprovadas.
   Extrai só o que repete 3+ vezes (`OutboundStatus::fail`, `Contact::chatId`, as ações do WAHA na mensagem). Nenhum nome público
   muda. Ganho: uma regra de "marcar falha" em vez de cinco; 1 consulta a menos por envio (A7); até ~800 a menos por rodada do SLA
   com fila (C1); um limite para `off`; o visto, a trilha e o bot certos nas ações do ticket.
2. **Extrair e fundir:** a 1 mais D9 e D13 (componente chama as ações direto; `StartConversation` absorve `OpenTicketByAgent`).
   Mais diff e mais testes mexidos para um ganho de leitura.
3. **Não mexer:** só T2, T9 e os bugs. PHPMD e PHPStan já dão zero.

## Restrições

- `CLAUDE.md` é lei: portões, hooks, CodeGraph, agentes com `model` e `effort`.
- Nada de afrouxar PHPStan, PHPMD, Pint ou CI, nem `@phpstan-ignore` ou `@SuppressWarnings` novos.
- Eventos `InboxEvent` só com ids e tipo; `ShouldDispatchAfterCommit`; fila `realtime`; comentários de porquê em português.
  `shortcut:` existentes (`SendOnce.php:25`, `ComposesMessages.php:328`) ficam.
- Nenhum nome público muda (rota, evento, canal, método usado por Blade ou JS, config, tabela). `resolveMentions` mantém a
  assinatura.
- Um commit por tarefa: `refactor:`, `test:` (caracterização, nasce verde por desenho, registrada no ledger) ou `fix:`.
- Sem migration nesta subfatia.

## Para o builder

- Ordem sugerida: caracterizações (recoverStuck, AgentRateLimits, SlaClock); envio (A2–A7, C4); presença (C2, C5, C6, C8, T2);
  SLA (C1); notas (B1, B3–B8); notas também B2; ações do ticket (D1, D2 antes de D3+D12, D5, D6, D8, D10).
- D3 começa pelo teste; se ele passar no código atual, registrar no ledger e pular a correção (e o D12).
- C6: ler `resources/js` (composer, gravação de voz) para contar os `off` por gesto antes de fixar o teto; o teto tem de ser
  folgado o bastante para nunca cortar um `off` que siga um `on` aceito.
- D1: a regra "é meu ou sem dono" mora num lugar só; `AgentSeenTest::test_supervisor_que_so_espia_nao_dispara_visto` continua
  valendo. `MarkTicketSeenTest:82,103` abrem como ADMIN ticket da fábrica: conferir que a fábrica deixa o dono nulo.
  `Transcript.php` está fora da lista de escopo; entra só por este item (registrar no ledger).
- D8: RED da corrida com `$this->mock(WhatsAppNumber::class)` criando o ticket dentro de `assertExists`, entre o `openTicket`
  da linha 42 e a transação da 54. Devolver no ramo `existing` e num `catch` por fora do `DB::transaction` que deixa passar
  `ConversationNotStarted` (o ramo "setor recusado" já devolve; não devolver duas vezes).
- B1: os testes JS ficam em `tests/js/` (`node --test tests/js`).
