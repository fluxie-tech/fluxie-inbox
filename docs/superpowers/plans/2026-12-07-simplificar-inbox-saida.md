# Simplificar a Inbox, 1b Saída e ações: plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** aplicar os recomendados da spec (mesmo comportamento) e as dez correções aprovadas pelo dono, cada uma com RED.

**Architecture:** mudanças dentro dos arquivos atuais. Os métodos novos são poucos: `OutboundStatus::fail`, `Contact::chatId`,
`Ticket::isMineOrUnassigned`, `AgentRateLimits::allowPresenceOff`, `BotSession::abandonByTeam` e `WahaMessageActions::for`.
Correção tem teste que falha antes. Refatoração sem teste direto ganha antes uma caracterização (`test:`), que nasce verde por
desenho e vai anotada no ledger.

**Tech Stack:** PHP 8.5, Laravel 13, Livewire 4.4, PostgreSQL 18, PHPUnit (`tests/Feature`, `tests/Unit`), `node --test` (`tests/js`), PHPStan max, PHPMD, Pint.

**Spec:** `docs/superpowers/specs/2026-12-07-simplificar-inbox-saida-design.md` (aprovada em 07/12, abordagem 1, com as decisões do dono).

## Global Constraints

- Fora das correções aprovadas, o comportamento não muda: HTML, eventos broadcast (tipo, canal, payload só com ids), banco,
  retorno dos métodos públicos.
- Nada de afrouxar `phpstan.neon`, `phpmd.xml`, Pint ou CI; nenhum `@phpstan-ignore` nem `@SuppressWarnings` novo.
- Nenhum nome público muda (rota, evento, canal, método chamado por Blade ou JS, config, tabela). `resolveMentions(text, people, chosen)`
  mantém a assinatura.
- `InboxEvent`: só ids e tipo, `ShouldDispatchAfterCommit`, fila `realtime`. Comentários de porquê ficam; os que ficarem falsos
  são corrigidos. Os `shortcut:` de `SendOnce.php:25` e `ComposesMessages.php:328` ficam.
- Commits em português, um por item: um `fix:` por correção (com o RED no mesmo commit), `refactor:` (pode agrupar itens da mesma
  tarefa), `test:` para caracterização. Uma tarefa pode ter mais de um commit. Terminam com a linha `Co-Authored-By` do modelo que escreveu.
- Testes afetados de cada tarefa:
  `git status --porcelain | cut -c4- | codegraph affected --stdin -d 2 --quiet | grep 'Test\.php$' | xargs -r php artisan test`
  (Postgres `pg-test` na 5432, como no `CLAUDE.md`). Contar consultas com `DB::listen` dentro do teste. Expiração de cache:
  nunca `travel()` (quebra na suíte com Redis).
- Sem migration.

## Review Focus

1. Nota de transferência só com espaços continua sem `note` no payload; a nota `"0"` continua gravada (D5: não usar `?:`).
2. Ticket sem responsável aberto por supervisor ou admin continua mandando o visto ("sem dono" vale para todos) — Task 10.
3. O bot (`LiveQueue`) transferindo ticket pendente não grava `bot_ended_by_team` e segue sem deadlock — Task 11.
4. Falha sem texto de exceção depois do A3 grava o mesmo `failure_reason` de hoje (o `reason` dos tipos fixos) — Task 2.
5. `reserveSends($user, 0)` devolve verdadeiro sem gravar a chave do limitador — Task 4.

---

### Task 1: Caracterização da recuperação e dos limites de envio

**Files:**
- Create: `tests/Feature/Inbox/OutboxRecoveryTest.php`, `tests/Feature/Inbox/AgentRateLimitsTest.php`

- [ ] **Step 1:** `OutboxRecoveryTest`, com `app(OutboxRecovery::class)->recoverStuck()`:
  - `test_envio_parado_ha_onze_minutos_vira_falha_sem_resposta`: mensagem `out`/`painel`, `wa_message_id` e `delivery_status` nulos,
    `updated_at` de 11 min atrás → `delivery_status` FAILED, `failure_code` `SendFailure::UNKNOWN`, `failure_reason` igual a
    `SendFailure::reason(SendFailure::UNKNOWN, new RuntimeException)`, `MessageStatusChanged` despachado.
  - `test_envio_de_nove_minutos_ou_com_id_fica_como_esta`: 9 min → intacta; 11 min com `wa_message_id` → intacta.
- [ ] **Step 2:** `AgentRateLimitsTest`, com `config(['security.send_message_per_minute' => 5])`:
  - `test_reservar_tres_deixa_dois`: `reserveSends($u, 3)` verdadeiro; `canSend($u, 2)` verdadeiro; `canSend($u, 3)` falso.
  - `test_reserva_que_nao_cabe_nao_gasta_nada`: `reserveSends($u, 6)` falso; `canSend($u, 5)` verdadeiro.
- [ ] **Step 3:** rodar os dois arquivos: verdes (por desenho). Commit `test: caracteriza a recuperação de envios presos e os limites de envio`.

### Task 2: Fila de saída (A2, A3, A5)

**Files:**
- Modify: `app/Services/Inbox/DrainOutbox.php:31,75-89`, `app/Services/Inbox/OutboxRecovery.php:25-43`,
  `app/Services/Inbox/OutboundStatus.php:66-119`, `app/Services/Inbox/SendFailure.php:59-68`
- Test: `tests/Feature/Inbox/OutboxDrainTest.php`, `tests/Feature/Inbox/OutboxRecoveryTest.php`

**Interfaces:**
- Produces: `OutboundStatus::fail(Message $message, string $code, ?string $reason = null): void` (grava FAILED, `failure_code`,
  `failure_reason` = `$reason ?? SendFailure::reason($code)` e despacha `MessageStatusChanged`);
  `SendFailure::reason(string $kind, ?Throwable $error = null): string` (ramo padrão `Str::limit($error?->getMessage() ?? '', 250)`).

- [ ] **Step 1 (A2, RED):** `OutboxDrainTest::test_expirar_mais_de_mil_vencidas_falha_todas_numa_passada`: 1.001 mensagens `queued`
  com `created_at` de 25 h atrás, criadas por `Message::insert` em lote; `app(DrainOutbox::class)->expire()`; nenhuma fica `queued`.
  `OutboxRecoveryTest::test_recolher_mais_de_mil_presas_falha_todas_numa_passada`: o mesmo com 1.001 presas e `recoverStuck()`.
- [ ] **Step 2:** rodar: FAIL (sobra 1 em cada).
- [ ] **Step 3:** `each()` → `eachById()` em `DrainOutbox::expire` e `OutboxRecovery::markUnknown`. Testes verdes. Commit `fix: a fila de saída não pula linhas acima de mil por passada`.
- [ ] **Step 4 (A3, A5):** criar `fail` e o `reason` com erro opcional (Interfaces). `cancel`, `fileGone` (com o texto próprio),
  o ramo final de `failed`, `DrainOutbox::expire` e `OutboxRecovery::markUnknown` chamam `fail`; `DrainOutbox` e `OutboxRecovery`
  recebem `OutboundStatus` pelo construtor. Os `new RuntimeException` e os imports que sobrarem saem. `recoverStuck` usa
  `MessageDirection::OUT->value` e `MessageOrigin::PAINEL->value`.
- [ ] **Step 5:** testes afetados verdes (inclui `SendFailureTest`, `OutboxDeliveryTest`, `OutboxDrainTest`, `OutboxRecoveryTest`).
  Commit `refactor: uma transição de falha para a mensagem que sai`.

### Task 3: Envio (A4, A7, C4)

**Files:**
- Modify: `app/Services/Inbox/SendTicketMessage.php:38-85,110-117`, `app/Services/Inbox/Presence.php:41-45,82-107`,
  `app/Jobs/SubscribeClientPresenceJob.php:46`, `app/Models/Contact.php`, `app/Models/Message.php` (`chatId`, ~138)
- Test: `tests/Feature/Inbox/PresenceSendTest.php`

**Interfaces:**
- Produces: `Contact::chatId(): string` (`$this->wa_id ?? (string) $this->lid`).

- [ ] **Step 1 (A7, RED):** `PresenceSendTest::test_envio_le_o_canal_uma_vez`: com o mesmo cenário de envio dos testes do arquivo,
  `DB::listen` conta as consultas `from "channels"` durante `app(SendTicketMessage::class)->deliver($message)`; esperado 1.
- [ ] **Step 2:** rodar: FAIL (2).
- [ ] **Step 3:** `deliver` faz `$ticket->setRelation('channel', $channel)`; `Presence::before` lê a relação quando carregada
  (`$ticket->relationLoaded('channel') ? $ticket->channel : $ticket->channel()->firstOrFail()`), porque `preventLazyLoading` vale
  fora da production. A4: `replyTo` usa `Message::query()->waMessage($message->channel_id, $message->quoted_wa_message_id)->first()?->fullWaId()`.
  C4: `Contact::chatId()` em `Presence.php:43,87,101`, `SubscribeClientPresenceJob.php:46`, `SendTicketMessage.php:76`, e
  `Message::chatId()` passa a usar o do contato. `ResolveMessageMediaJob` e `Bot/Effects/LiveTyping` ficam como estão.
- [ ] **Step 4:** testes afetados verdes. Commit `refactor: envio lê o canal uma vez e o id de chat vem do contato`.

### Task 4: Limites de presença (A6, T2, C6)

**Files:**
- Modify: `app/Services/Inbox/AgentRateLimits.php`, `app/Livewire/Inbox/Concerns/ComposesMessages.php:263-265`
- Test: `tests/Feature/Inbox/AgentTypingTest.php:122-131`, `tests/Feature/Inbox/AgentRateLimitsTest.php`

**Interfaces:**
- Produces: `AgentRateLimits::allowPresenceOff(User $user): bool` (chave `presence-off:{id}`, constante privada
  `PRESENCE_OFF_PER_MINUTE = 60`, janela 60 s).

- [ ] **Step 1 (A6, T2):** `reserveSends` troca o `for` por `if ($count > 0) { RateLimiter::increment($key, 60, $count); }`.
  `AgentRateLimitsTest::test_reservar_zero_nao_grava_a_chave` (`reserveSends($u, 0)` verdadeiro e `RateLimiter::attempts('send-message:'.$u->id)` 0).
  T2: `test_acima_do_limite_nao_gera` esgota o limite com `while (app(AgentRateLimits::class)->allowPresence($this->agent)) {}`, sem
  a chave escrita à mão; o `use RateLimiter` sai se não for mais usado. Testes da Task 1 e de `AgentTypingTest` verdes. Commit
  `refactor: reserva de envios num incremento só e teste de presença sem a chave`.
- [ ] **Step 2 (C6, RED):** `AgentTypingTest::test_parou_de_digitar_acima_do_limite_nao_gera`: esgota com
  `while (app(AgentRateLimits::class)->allowPresenceOff($this->agent)) {}`; `call('typing', false, $ticketId)` → `Event::assertNotDispatched(AgentTyping::class)`.
  Rodar: FAIL (o método não existe / o evento sai).
- [ ] **Step 3:** criar `allowPresenceOff`; em `announcePresence`, `$on ? allowPresence : allowPresenceOff`, retornando em silêncio
  quando falso. Testes afetados verdes (inclui `InboxTypingTest`, `AgentTypingTest`). Commit `fix: o aviso de parou de digitar tem limite próprio`.

### Task 5: Offline da sessão (C2, C8, C5)

**Files:**
- Modify: `app/Services/Inbox/OfflineSchedule.php:19-25`, `app/Jobs/GoOfflineJob.php:25-28`, `app/Jobs/HandleClientPresence.php:29-30`
- Test: `tests/Feature/Inbox/PresenceSendTest.php` (ou o arquivo que já testa `OfflineSchedule`)

- [ ] **Step 1 (C2, C8, RED):**
  - `test_token_do_offline_dura_mais_que_o_atraso`: `freezeTime`, `Cache::spy()`, `app(OfflineSchedule::class)->schedule($channel, 400)`;
    `Cache::shouldHaveReceived('put')` com TTL que vence em pelo menos `400 + 600` s.
  - `test_offline_de_canal_apagado_termina_sem_erro`: `(new GoOfflineJob(999999, 'x'))->handle(app(Presence::class))` não lança.
- [ ] **Step 2:** rodar: FAIL nos dois.
- [ ] **Step 3:** constante `TOKEN_GRACE_SECONDS = 600`; TTL `now()->addSeconds($delay + self::TOKEN_GRACE_SECONDS)` com
  `$delay = $delaySeconds ?? self::OFFLINE_AFTER_SECONDS`, o mesmo usado no `delay` do job. `GoOfflineJob` usa `Channel::query()->find`
  e retorna quando nulo. Testes verdes. Dois commits: `fix: o token do offline dura mais que o atraso do job` e
  `fix: o offline de canal apagado termina sem erro`. No teste do TTL, `Queue::fake()` antes do `Cache::spy()`, para o
  `GoOfflineJob::dispatch` não tocar no cache espiado.
- [ ] **Step 4 (C5):** `HandleClientPresence` com `if` no lugar do `&&`. Commit `refactor: presença do cliente com if explícito`.

### Task 6: SLA (C1)

**Files:**
- Modify: `app/Services/Inbox/SlaClock.php:99-126`
- Test: o teste de `SlaClock` existente em `tests/Feature/Sla/`

- [ ] **Step 1 (RED):** `test_agendar_o_sla_le_faixas_e_feriados_uma_vez_por_rodada`: 2 tickets com `waiting_since` e `sla_due_at`
  nulos, uma faixa de horário cadastrada; pela entrada pública que roda `schedule()`, `DB::listen` conta consultas a
  `business_hours` e a `holidays`; esperado 1 de cada.
- [ ] **Step 2:** rodar: FAIL (4 de cada).
- [ ] **Step 3:** `$hours = $this->hours->snapshot();` no início de `schedule()` e `$hours->addBusinessSeconds(...)` nas duas chamadas.
  O `shortcut:` do docblock fica. Testes afetados verdes. Commit `refactor: o SLA lê o horário uma vez por rodada`.

### Task 7: Menção a homônimo no JS (B1)

**Files:**
- Modify: `resources/js/mention-search.js:48-70` (`resolveMentions`)
- Test: `tests/js/mention-search.test.mjs`

- [ ] **Step 1 (RED):** com o `ana` do arquivo (João ids 3 e 4 em `ana[2]` e `ana[3]`):
  `assert.deepEqual(resolveMentions('oi @João', ana, [ana[2], ana[3]]), [4])` e
  `assert.deepEqual(resolveMentions('@João e @João', ana, [ana[2], ana[3]]), [3, 4])`.
- [ ] **Step 2:** `node --test tests/js/mention-search.test.mjs`: FAIL nos dois.
- [ ] **Step 3:** regra: para N ocorrências do mesmo nome no texto valem os N últimos escolhidos desse nome, na ordem de `chosen`;
  a k-ésima ocorrência pega o k-ésimo desses. Sem escolhido, vale a regra atual (pessoa única com o nome). Atualizar o docblock e
  pôr `shortcut: apagar o 2º @Nome depois de escolher os dois mantém o último escolhido, porque chosen só zera no envio (composer-mode.js:553); subir se aparecer troca de homônimo no meio da nota`.
- [ ] **Step 4:** `node --test tests/js` verde (o caso `tests/js/mention-search.test.mjs:49` segue). Commit `fix: menção a homônimo avisa quem foi escolhido`.

### Task 8: Notas (B2, B8)

**Files:**
- Modify: `app/Livewire/Inbox/Concerns/TakesNotes.php:41-43`, `app/Services/Inbox/TicketNoteTrash.php:39-51`
- Test: `tests/Feature/Inbox/NoteMentionTest.php`

- [ ] **Step 1 (B2, RED):** `test_nota_aparece_a_todos_mesmo_se_o_aviso_falhar`: `Event::fake([TicketUpdated::class])`, uma menção
  válida, `Notification::shouldReceive('send')->andThrow(new RuntimeException('falhou'))`; `saveNote` não lança, a nota existe,
  `Event::assertDispatched(TicketUpdated::class)` e o `draft` fica vazio (o atendente não reenvia e não duplica). Rodar: FAIL.
- [ ] **Step 2:** ordem `create` → `TicketUpdated::dispatch($ticket)` → aviso em melhor esforço:
  `try { $mentions->notify($note); } catch (Throwable $e) { report($e); }` (mesmo espírito do `Presence::attempt`). Sem transação
  nova. Verde. Commit `fix: a nota aparece a todos mesmo se o aviso de menção falhar`.
- [ ] **Step 3 (B8, RED):** `test_desfazer_nao_recria_nota_em_ticket_encerrado`: apagar a nota, encerrar o ticket, `restore` devolve
  falso e a nota não volta. Rodar: FAIL.
- [ ] **Step 4:** `restore` busca o ticket (`Ticket::query()->find($ticketId)`) e exige `$ticket !== null && $by->can('note', $ticket)`
  no lugar do `readableBy(...)->exists()`; o comentário da linha 46 cita também o encerramento. Testes de nota verdes. Commit
  `fix: o desfazer da nota respeita o ticket encerrado`.

### Task 9: Notas e ações da mensagem, simplificação (B3, B4, B5, B6, B7)

**Files:**
- Modify: `app/Services/Inbox/NoteMentions.php:21-37`, `app/Support/NoteBody.php:18-35`, `app/Services/Inbox/TranscriptQuery.php:47`,
  `app/Services/Inbox/EditTicketMessage.php:40`, `RevokeTicketMessage.php:25`, `ReactToMessage.php:34`, `app/Services/Waha/WahaMessageActions.php`
- Test: `tests/Feature/Inbox/NoteMentionTest.php:131-148`

**Interfaces:**
- Produces: `WahaMessageActions::for(Message $message): self` (cliente do canal da mensagem).

- [ ] **Step 1 (B6):** `test_mentionable_do_inbox_devolve_id_e_nome_sem_consulta_por_pessoa` passa a contar as consultas de
  `mentionable` com 6 e depois com 12 usuários mencionáveis e afirma contagens iguais, sem número absoluto. Verde no código atual.
- [ ] **Step 2:** B3: consulta privada `mentionableQuery(Ticket, User): Builder` extraída de `candidates()`; `valid()` aplica
  `whereKey($ids)` nela (fora do grupo do `orWhere` do `canView`) e devolve `modelKeys()`. B4: `pluck('name')` em `NoteBody::namesOf`
  e `pluck('name', 'id')` em `TranscriptQuery::mentionedNames`, com o mesmo formato de retorno de hoje. B5: `shortcut:` em `NoteBody`
  (nome com `*`, `_` ou `~` nas pontas perde o destaque porque o `WhatsAppText` roda antes; subir com marcador opaco se alguém
  reclamar). B7: `WahaMessageActions::for` nos três.
- [ ] **Step 3:** testes afetados verdes (inclui `NoteMentionTest`, `EditRevokeMessageTest`, os de reação e de transcrição). Commit
  `refactor: menções numa consulta só e ações do WAHA na mensagem por um construtor`.

### Task 10: Visto só de quem atende (D1)

**Files:**
- Modify: `app/Models/Ticket.php`, `app/Actions/Inbox/MarkTicketSeenByAgent.php:19`, `app/Actions/Inbox/OpenTicketForAgent.php:15-21`,
  `app/Livewire/Inbox/Transcript.php:171-177` (fora da lista de escopo: entra só por este item, registrar no ledger)
- Test: `tests/Feature/Inbox/AgentSeenTest.php`

**Interfaces:**
- Produces: `Ticket::isMineOrUnassigned(User $user): bool` (`assigned_user_id` nulo ou igual ao do usuário).

- [ ] **Step 1 (RED):** `Queue::fake()`; ticket EM_ATENDIMENTO de outro atendente:
  - `test_supervisor_que_espia_nao_manda_visto_ao_cliente`: o supervisor abre o ticket na Inbox → `Queue::assertNotPushed(MarkTicketSeenJob::class)`.
  - `test_supervisor_com_a_conversa_aberta_nao_manda_visto_da_mensagem_nova`: o Transcript do supervisor recebe `messageCreated`
    com `direction` `in` → `assertNotPushed`.
- [ ] **Step 2:** rodar: FAIL nos dois.
- [ ] **Step 3:** `isMineOrUnassigned` no `Ticket`; `MarkTicketSeenByAgent` usa; `OpenTicketForAgent` só despacha o job quando vale;
  `Transcript::handleEvent` só despacha quando vale, independente de `visible` (`AgentSeenTest:145-155` exige o job com a aba oculta).
  Limite aceito (ruling do controlador): quem espia e depois assume ou toma não manda o visto na hora; ele sai na resposta
  (`Presence::before`) ou na próxima mensagem do cliente. O `ticketUpdated` do Transcript não ganha despacho (sairia um job a cada
  atualização do ticket).
  Conferir que `MarkTicketSeenTest:82,103` (admin, ticket da fábrica) segue verde: a fábrica deixa o dono nulo.
  Review Focus 2: `test_supervisor_que_abre_ticket_sem_dono_manda_visto` (ticket AGUARDANDO sem dono → `assertPushed`).
- [ ] **Step 4:** testes afetados verdes. Commit `fix: quem só espia o ticket não manda visto ao cliente`.

### Task 11: Transferência (D2, D3, D12)

**Files:**
- Modify: `app/Actions/Inbox/TransferTicket.php:21-64`, `app/Actions/Inbox/HandOverTicket.php:22-28,100-108`, `app/Models/BotSession.php`,
  `app/Services/Bot/Effects/LiveQueue.php:59`, `app/Support/TicketEventText.php:12-41`
- Test: `tests/Feature/Inbox/RoutingActionsTest.php` (ou o teste de `TransferTicket`), `tests/Feature/Inbox/HandOverTicketTest.php:131`,
  `tests/Feature/Timeline/TicketTimelineTest.php:178`

**Interfaces:**
- Produces: `TransferTicket::__invoke(Ticket $ticket, ?User $actor, Sector $to, ?string $note = null, bool $announce = true, bool $endBot = true): bool`;
  `BotSession::abandonByTeam(int $ticketId): void` (sessões ativas do ticket viram `ABANDONED` com `waiting` e `expires_at` nulos,
  e grava um `TicketEvent` `bot_ended_by_team`).

- [ ] **Step 1 (D2, RED):** `test_transferir_com_modelo_velho_grava_o_dono_e_o_setor_reais`, no molde de
  `HandOverTicketTest::test_modelo_velho_usa_o_responsavel_real_do_banco_no_evento`: modelo carregado, dono e setor trocados no banco,
  transferência com o modelo velho → payload do `transferred` com `from_user` e `from_sector` do banco. Rodar: FAIL.
- [ ] **Step 2:** a leitura travada passa a `first(['id', 'status', 'sector_id', 'assigned_user_id'])` e o payload usa essa linha.
  Verde. Commit `fix: a trilha da transferência usa o dono e o setor reais`.
- [ ] **Step 3 (D3, RED):** `test_transferir_ticket_da_triagem_encerra_o_bot_com_evento_proprio`: ticket PENDENTE com `BotSession`
  ativa, transferência por um atendente → sessão `ABANDONED` e 1 evento `bot_ended_by_team`.
  `test_bot_transferindo_nao_grava_evento_da_equipe`: `endBot: false` → nenhum `bot_ended_by_team`. Rodar: o primeiro FAIL.
- [ ] **Step 4:** `abandonByTeam` no `BotSession`. `TransferTicket` trava a sessão (`BotSession::query()->where('ticket_id', ...)->lockForUpdate()->first()`)
  **antes** de `Sector::lockForReceiving` e chama `abandonByTeam` quando moveu, o ticket era PENDENTE e `$endBot`.
  `LiveQueue:59` passa `endBot: false`. `HandOverTicket::abandonBot` chama `abandonByTeam` (o tipo passa de `bot_abandoned` a
  `bot_ended_by_team`; `BotEntry` segue gravando `bot_abandoned` para a resposta pelo celular). Em `TicketEventText::TYPES`:
  `'bot_ended_by_team' => 'A equipe encaminhou durante a triagem; a Automação encerrou'`. Atualizar `HandOverTicketTest:131` e a lista
  de `TicketTimelineTest:178`. D12: em `HandOverTicket`, a checagem de fora fica `! $person->active || ($newSectorId !== null && ! $person->canHandleSector($newSectorId))`;
  a de dentro (setor da linha travada) continua.
- [ ] **Step 5:** testes afetados verdes (inclui `ExpireSessionsTest`, `PendingStatusTest`, `HandOverTicketTest`, `TicketTimelineTest`,
  `BotLockOrderTest`). Testes que documentam o desenho antigo: `ExpireSessionsTest:65-91` (sessão ativa depois do `TransferTicket`)
  passa `endBot: false` para seguir exercitando a guarda da expiração; `PendingStatusTest::test_transfer_aceita_ator_nulo` segue como
  está (afirma só o `transferred`). Commit `fix: transferir ticket da triagem encerra o bot com evento próprio`.

### Task 12: Ritmo da Nova conversa (D8)

**Files:**
- Modify: `app/Actions/Inbox/StartConversation.php:48-68`
- Test: `tests/Feature/Inbox/StartConversationTest.php`

- [ ] **Step 1 (RED):** `test_corrida_que_acha_ticket_aberto_devolve_o_ritmo`: `$this->mock(WhatsAppNumber::class)` cujo `assertExists`
  cria o ticket aberto do contato no canal (corrida entre a leitura da linha 42 e a trava). A chamada devolve `created` falso e, logo
  depois, uma Nova conversa com outro contato no mesmo canal não é recusada pelo intervalo do canal. Rodar: FAIL.
- [ ] **Step 2:** o ramo `existing` dentro da transação chama `$this->pace->release($contact, $channel)` antes de retornar; um `catch`
  por fora do `DB::transaction` devolve o ritmo e relança qualquer `Throwable` que não seja `ConversationNotStarted` (o ramo "setor
  recusado" já devolve; não devolver duas vezes).
- [ ] **Step 3:** testes afetados verdes. Commit `fix: a Nova conversa devolve o ritmo quando nada foi enviado`.

### Task 13: Ações do ticket, simplificação (D5, D6, D10)

**Files:**
- Modify: `app/Actions/Inbox/TransferTicket.php` (nota), `app/Actions/Inbox/HandOverTicket.php:120`, `app/Actions/Inbox/ClaimTicket.php:23`,
  `app/Actions/Inbox/CloseTicket.php:48-56`

- [ ] **Step 1:** D5: em `TransferTicket` e `HandOverTicket`, a nota normalizada uma vez numa variável local
  (`$note !== null && trim($note) !== '' ? trim($note) : null`, sem `?:`, para `"0"` seguir gravado). D6: comentário de uma linha
  em `ClaimTicket`: a Action é o piso atômico (não assume encerrado nem pendente); quem pode assumir é a `TicketPolicy`. D10: em
  `CloseTicket`, o `refresh()` de fora só quando `! $closed`. Review Focus 1: `test_nota_zero_segue_gravada_na_transferencia` (nota `"0"`
  → `payload.note` `"0"`), ao lado do teste da nota só com espaços.
- [ ] **Step 2:** testes afetados verdes. Commit `refactor: ações do ticket sem leitura e normalização repetidas`.
