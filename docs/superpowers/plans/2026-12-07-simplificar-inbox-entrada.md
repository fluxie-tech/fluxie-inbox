# Simplificar a Inbox, 1a Entrada: plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** aplicar E1–E14 da spec, mesmo comportamento observável, com algumas consultas a menos no caminho WAHA → banco.

**Architecture:** só mudanças dentro dos arquivos atuais, mais um scope novo em `Message`. Cada tarefa fecha com os testes
afetados verdes. Ganho de consulta tem teste que conta consultas (RED de verdade). Refatoração pura sem teste direto ganha antes uma
caracterização (`test:`), que nasce verde por desenho; isso vai anotado no ledger.

**Tech Stack:** PHP 8.5, Laravel 13, PostgreSQL 18, PHPUnit (testes em `tests/Feature`), PHPStan max, PHPMD, Pint.

**Spec:** `docs/superpowers/specs/2026-12-07-simplificar-inbox-entrada-design.md` (aprovada em 07/12, abordagem 1).

## Global Constraints

- Mesmo comportamento: HTML, eventos broadcast (tipo, canal, payload só com ids), banco, retorno dos métodos públicos.
- Nada de afrouxar `phpstan.neon`, `phpmd.xml`, Pint ou CI; nenhum `@phpstan-ignore` nem `@SuppressWarnings` novo.
- Nenhum nome público muda. `AfterHoursReply::render(?string $template, CarbonInterface $at): string` fica igual (a tela usa).
- `InboxEvent`: só ids e tipo, `ShouldDispatchAfterCommit`, fila `realtime`. Comentários de porquê ficam; os que ficarem falsos são
  corrigidos.
- Um commit por tarefa (caracterização em commit `test:` à parte), em português, terminando com
  `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Testes afetados de cada tarefa:
  `git diff --name-only main...HEAD; git status --porcelain | cut -c4- | codegraph affected --stdin -d 2 --quiet | xargs -r php artisan test`
  (Postgres de teste `pg-test` na 5432, como no `CLAUDE.md`). Contar consultas com `DB::listen` dentro do teste (não `DB::enableQueryLog` global).

## Review Focus

Já cobertos por testes existentes, e que nenhuma tarefa pode quebrar:
1. Eco de ligação (`CallReplyEcho`) pelo webhook e pela recuperação continua sem gravar mensagem (`CallReplyEchoTest`).
2. Edição repetida (mesmo `action_id`) ou com o mesmo texto não grava segunda `MessageEdit` nem despacha evento (`MessageChangesTest`,
   `EditRevokeMessageTest`).
3. Lid que já é de um registro só de lid é fundido; lid de outro dono com telefone é mantido por ele (`ResolveContactTest`).
4. Mensagem fora do horário com o aviso desligado, de ticket `PENDENTE` ou já avisada no mesmo fechamento não gera aviso
   (`AfterHoursReplyTest`).
5. Sem faixas cadastradas o atendimento conta como aberto; feriado fecha o dia (`BusinessHoursTest`, `BusinessSecondsTest`).

---

### Task 1: HandleWahaEvent e a guarda do eco de ligação (E1, E2, E3)

**Files:**
- Modify: `app/Jobs/HandleWahaEvent.php:26-31,45-71,74-86,89-102,119-161`
- Modify: `app/Services/Inbox/IngestMessage.php:33-40`, `app/Services/Inbox/RecoverMessages.php:72`
- Test: `tests/Feature/Inbox/CallReplyEchoTest.php`

**Interfaces:**
- Produces: `IngestMessage::__invoke(WahaEvent $event): ?Message` devolve `null` para o eco de ligação (`CallReplyEcho::matches`).

- [ ] **Step 1: Teste que falha.** Em `CallReplyEchoTest`, `test_ingest_message_ignora_o_eco_da_ligacao_sem_o_job`: com o mesmo
  evento de eco que os testes do arquivo já montam, `app(IngestMessage::class)($event)` devolve `null` e `Message::count()` é 0.
- [ ] **Step 2:** rodar `php artisan test --filter=test_ingest_message_ignora_o_eco_da_ligacao_sem_o_job`; esperado: FAIL (hoje grava).
- [ ] **Step 3:** E3: a guarda vai para o início do `IngestMessage::__invoke` e sai de `HandleWahaEvent.php:64` e de
  `RecoverMessages.php:72`. E1: `retryUnlessDone` compara com `$this->tries`; a constante `ACK_MAX_ATTEMPTS` sai. E2:
  `channelFor(WahaEvent $event): ?Channel` devolve o canal achado pela sessão, `handle` fica com `$channel = $event->channel ?? $this->channelFor($event)`,
  e `applyStatus(WahaEvent $event, Channel $channel): void` recebe o canal (o ramo `channel === null` sai). O `refresh()` do canal
  em `applyStatus` fica.
- [ ] **Step 4:** testes afetados verdes, incluindo `HandleWahaEventTest`, `ApplyAckTest` (tentativas do job), `CallReplyEchoTest`,
  `RecoverMessagesTest`, `WahaWebhookTest`; `vendor/bin/phpstan analyse --no-progress` sem erro.
- [ ] **Step 5:** commit `refactor: HandleWahaEvent sem constante repetida nem ramo morto; guarda do eco de ligação no IngestMessage`.

### Task 2: Ingestão (E4, E5, E6, E14)

**Files:**
- Modify: `app/Models/Message.php` (scope novo), `app/Services/Inbox/AnnounceInbound.php:41-45`, `IngestMessage.php:35-40,108-111`,
  `IncomingMessage.php:51-59`, `StoreInbound.php:28`, `RecoverMessages.php:55-62`, `ApplyAck.php:41-45`,
  `ApplyMessageChange.php:180-183`, `LastInboundMark.php:62`
- Test: `tests/Feature/Inbox/IngestMessageTest.php`

**Interfaces:**
- Produces: `Message::scopeWaMessage(Builder $query, int $channelId, string $waKey): void` (uso: `Message::query()->waMessage($channelId, $key)`),
  com `@param Builder<Message> $query`; `$waKey` já normalizado por `Message::waKey`. Usado na Task 3.

- [ ] **Step 1: Teste que falha.** `test_mensagem_ao_vivo_nao_rele_o_ticket_para_o_evento`: ingerir ao vivo uma mensagem de texto
  **enviada pelo celular** (`fromMe` verdadeiro, sem linha pendente do painel), pelo caminho que o arquivo já usa. Com ela não há
  bot nem aviso fora do horário depois do commit, então qualquer leitura do ticket depois da linha gravada é a do evento. Com
  `DB::listen`, juntar os SQL executados **depois** do `insert into "messages"`; nenhum deles é `select` em `"tickets"` com
  `"tickets"."id" = ?`.
- [ ] **Step 2:** rodar o teste; esperado: FAIL (o construtor do `MessageCreated` carrega `$message->ticket`).
- [ ] **Step 3:** E4: `$message->setRelation('ticket', $ticket)` dentro do `if ($mode === IngestMode::LIVE)`, antes do
  `MessageCreated::dispatch`. E6: o scope em `Message` e os 5 usos (no `ApplyAck` só a 1ª consulta; a do `MessageEdit` fica);
  em `RecoverMessages::ingest` o `waKey` vai numa variável. E5: retornos antecipados em `IngestMessage::__invoke` (canal nulo, depois
  `fromEvent` nulo) e em `IncomingMessage::fromEvent` (cada nulo retorna na hora). E14: `MessageDirection::IN->value` no lugar de `'in'`.
- [ ] **Step 4:** testes afetados verdes; PHPStan sem erro.
- [ ] **Step 5:** commit `refactor: ingestão sem releitura do ticket e com um scope para o id do WhatsApp`.

### Task 3: Mídia e edição (E7, E8)

**Files:**
- Modify: `app/Services/Inbox/ProtoMedia.php:38-49`, `app/Services/Inbox/ApplyMessageChange.php:68-110`
- Test: Create `tests/Unit/ProtoMediaTest.php` (ou `tests/Feature/Inbox/` se precisar do app); Modify `tests/Feature/Inbox/MessageChangesTest.php`

**Interfaces:**
- Consumes: `Message::query()->waMessage(int $channelId, string $waKey)` (Task 2).

- [ ] **Step 1: Caracterização (nasce verde, anotar no ledger).** `ProtoMediaTest`: `dimensions(['imageMessage' => ['width' => 640, 'height' => 480]])`
  é `[640, 480]`; `dimensions(['VideoMessage' => ['Width' => 320, 'Height' => 240]])` é `[320, 240]`; `dimensions(['stickerMessage' => ['width' => 0, 'height' => 512]])`
  é `[null, 512]`; `dimensions('x')` e `dimensions([])` são `[null, null]`. Rodar, ver verde, commit `test: caracteriza ProtoMedia::dimensions`.
- [ ] **Step 2: Teste que falha.** Em `MessageChangesTest`, `test_edicao_le_a_mensagem_uma_vez`: editar uma mensagem existente
  (evento `message.edited` como os do arquivo); com `DB::listen`, há exatamente 1 `select` em `"messages"`; a edição é gravada e o
  `MessageStatusChanged` sai uma vez (`Event::fake([MessageStatusChanged::class])`).
- [ ] **Step 3:** rodar; esperado: FAIL (hoje 3 leituras).
- [ ] **Step 4:** E7: `dimensions` usa `self::key($message, $kind)` e `self::key($node, 'width'|'height')`. E8: a linha é lida uma vez,
  com `lockForUpdate`, dentro da transação, pelo scope da Task 2; a transação devolve `null` (não achou: `edited` devolve `false`, o
  job tenta de novo), `false` (achou, nada mudou) ou a `Message` alterada; um `$now = now()` para `MessageEdit.edited_at` e
  `Message.edited_at`; `MessageStatusChanged::dispatch($changed)` fora do closure, sem `refresh()`. O `find()` privado continua para
  `reaction` e `revoked`.
- [ ] **Step 5:** testes afetados verdes (`MessageChangesTest`, `EditRevokeMessageTest`, `ApplyAckTest`, `HdMediaTest`, `ResolveMessageMediaJobTest`).
- [ ] **Step 6:** commit `refactor: edição recebida lê a mensagem uma vez; ProtoMedia::dimensions usa key()`.

### Task 4: Contato novo com lid (E9)

**Files:**
- Modify: `app/Services/Inbox/ResolveContact.php:29-36,60-74`
- Test: `tests/Feature/Inbox/ResolveContactTest.php`

- [ ] **Step 1: Teste que falha.** `test_contato_novo_de_lid_consulta_o_lid_uma_vez`: `app(ResolveContact::class)('123456789@lid')`
  sem `SenderAlt` e sem contato prévio; com `DB::listen`, exatamente 1 `select` em `"contacts"` com `"lid" = ?`; o contato criado tem
  `lid = '123456789@lid'` e `wa_id` nulo.
- [ ] **Step 2:** rodar; esperado: FAIL (hoje 2).
- [ ] **Step 3:** contato novo (`! $contact->exists`) recebe `$contact->lid = $lid` direto: `findExisting` já provou que o lid não tem
  dono, e a trava consultiva cobre a corrida. `claimLid` fica só para contato existente; dentro dele sai o `$contact->exists &&`.
- [ ] **Step 4:** testes afetados verdes (`ResolveContactTest`, `MergeLidContactMarkTest`, `BotLockOrderTest`, `FillContactNameTest`, `ImportLidTest`).
- [ ] **Step 5:** commit `refactor: contato novo de lid não consulta o lid duas vezes`.

### Task 5: Horário de atendimento (E10, E11)

**Files:**
- Modify: `app/Services/Inbox/AfterHoursReply.php:41-133`, `app/Services/Inbox/BusinessHours.php:46-210,266-269`
- Test: `tests/Feature/Inbox/AfterHoursReplyTest.php`

- [ ] **Step 1: Caracterização (nasce verde, anotar no ledger).** `test_aviso_desligado_nao_consulta_o_horario`: com
  `after_hours_enabled` falso e fora do horário, `app(AfterHoursReply::class)($incoming)` devolve `null` e não há nenhum SQL em
  `"business_hours"` nem em `"holidays"`.
- [ ] **Step 2: Teste que falha.** `test_aviso_le_faixas_e_feriados_uma_vez`: fora do horário, ticket aberto fora da automação,
  sem aviso anterior (o cenário de "avisa" que o arquivo já usa); o aviso é criado e, com `DB::listen`, há exatamente 1 SQL em
  `"business_hours"` e 1 em `"holidays"`.
- [ ] **Step 3:** rodar; esperado: FAIL (hoje 3 e 2). Se o `OutgoingMessages::create` do aviso ler horário por conta própria, a
  meta vira "só as leituras do `AfterHoursReply` somem": medir hoje, anotar os números no ledger e exigir hoje menos elas.
- [ ] **Step 4:** E10: `applies(Message $incoming, ?CarbonInterface $freshAt): ?BusinessHours` faz os guardas baratos (direção,
  origem, chave ligada, frescor) e só então `$hours = $this->hours->snapshot()`, devolvendo-o se `! $hours->isOpen(...)`, senão
  `null`. `eligible`, `sameClosure` e o texto recebem esse `BusinessHours`. `render()` público fica igual e chama um privado
  `fill(?string $template, CarbonInterface $at, BusinessHours $hours): string` com `$this->hours`. E11: em `BusinessHours`, um privado
  `windowsOn(CarbonImmutable $day, array $windows, array $holidaySet): array` (`[]` em feriado, senão `$windows[$day->dayOfWeek] ?? []`)
  usado pelos 4 métodos; `holidays()` devolve o conjunto `Y-m-d => true` (montado com `pluck('date')->map(toDateString)`), e o
  `snapshot()` guarda esse conjunto. Os `shortcut:` e comentários de porquê ficam.
- [ ] **Step 5:** testes afetados verdes (`AfterHoursReplyTest`, `BusinessHoursTest`, `BusinessSecondsTest`, `ImportHolidaysTest`,
  `HeatmapTest`, `BusinessHoursPageTest`, testes de AutoClose e SLA que o `affected` trouxer); PHPStan sem erro.
- [ ] **Step 6:** commit `refactor: aviso fora do horário lê o horário uma vez; regra do dia numa fonte só`.

### Task 6: Histórico importado (E12, E13)

**Files:**
- Modify: `app/Services/Inbox/ImportHistory.php:72,76,126-128`, `app/Services/Inbox/ImportedTicket.php:37-55`
- Test: `tests/Feature/Recovery/ImportedTicketTest.php`

- [ ] **Step 1: Caracterização (nasce verde, anotar no ledger).** `test_importar_sem_fusao_mantem_a_marca_do_visto`: importar uma
  mensagem que cria o ticket importado, gravar `LastInboundMark::note($ticket->id, 999)`, importar outra mensagem do mesmo contato
  dentro de 6 h (mesmo ticket, sem fusão); a marca continua no cache (`Cache::get("presence-last-in:{$ticket->id}") === 999`).
- [ ] **Step 2:** E13: `$ticket = $near->first()`, laço sobre `$near->skip(1)`, um `LastInboundMark::forget($ticket->id)` depois do
  laço só quando `$near->count() > 1`. E12: `if` explícito no lugar de `$open && ...` e de `str_ends_with(...) && (...)(...)`;
  `unset($items)` depois do `foreach` por referência.
- [ ] **Step 3:** testes afetados verdes (`ImportedTicketTest`, incluindo `test_fundir_tickets_apaga_a_marca_do_visto_do_que_fica`,
  `ImportHistoryTest`, `ImportHistoryJobTest`, `ImportIgnoredTest`, `ImportLidTest`).
- [ ] **Step 4:** commit `refactor: importação com if explícito e um forget só na fusão`.
