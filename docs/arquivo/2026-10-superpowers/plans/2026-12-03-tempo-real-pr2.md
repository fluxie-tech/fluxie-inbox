# Tempo real — PR 2 (presença e colaboração) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A equipe vê quem está em cada conversa e quem está digitando; o envio confirma quando um colega respondeu no meio; conversa sem dono se assume ao responder; online no Transferir, na Fila e na tela Equipe; @menção em nota; nota nova com destaque.

**Architecture:** Canais de presença do Reverb: `presence-ticket.{id}` (quem pode `view`) e `presence-team` (todo ativo). "Vendo" é `whisper` dentro do canal da conversa, com batimento de 15 s e validade de 45 s; "digitando" é o evento `AgentTyping` transmitido pela chamada `typing` que o navegador já faz. O estado de presença vive num store do Alpine alimentado por um módulo JS com a lógica pura testada em `node --test`. Confirmação de envio e assumir ao responder são decididos no servidor; a presença só muda o que a tela mostra.

**Tech Stack:** Laravel 13, Livewire 4.4, Flux 2 (free), Reverb + laravel-echo 2.6 + pusher-js, Alpine, node --test.

**Spec:** `docs/superpowers/specs/2026-12-03-tempo-real-e-presenca-design.md` (partes 5 a 10, "Restrições", "Fica com o builder" e "Respostas do builder check").

## Global Constraints

- Nenhum pacote novo. Flux free antes de componente nosso (conferir em `vendor/livewire/flux`).
- Websocket leva só ids e booleanos; texto de cliente, rascunho ou nota **nunca** viaja (regra de `InboxEvent`). Fila `realtime`.
- Membro de canal de presença: `id`, `name`, `initials` — nada mais.
- Anti-vazamento: ninguém recebe presença de conversa que não pode abrir (`TicketPolicy::view`). Nada de `ticket_id` em canal geral.
- `whisper`: `data` sempre objeto; identidade do remetente só do `metadata.user_id` (2º argumento do callback), nunca do `data`.
- Batimento `viewing` a cada 15 s; expira em 45 s sem renovar; "digitando" expira em 8 s; reconexão em massa reassina com atraso aleatório de 0 a 10 s.
- Presença desconhecida (websocket caído, sem `here` ainda) conta como "tem colega".
- Textos exatos: "Maria está digitando…", "Maria está gravando áudio…", "Maria também está aqui", "Maria respondeu enquanto você escrevia. Enviar mesmo assim?", "Chegou uma resposta pelo celular enquanto você escrevia. Enviar mesmo assim?", rótulo do menu "Equipe".
- Iniciais: até 3 e "+N", só colegas (o próprio usuário nunca), nome completo no `title` e para leitor de tela.
- Sem atalhos de teclado. CSP: nada de inline/eval novo.
- `DESIGN.md` atualizado no mesmo commit quando a tarefa muda o que ele descreve (cabeçalho, Fila, campo, tela Equipe, sino).
- Testes do Postgres na porta 5433 (`DB_PORT=5433`).

## Review Focus

1. Atendente de outro setor tenta autorizar `presence-ticket.{id}` de conversa que não vê → 403 (Task 1 testa).
2. Usuário com duas abas: fecha a que via a conversa e mantém a Fila aberta → some do "vendo" dos colegas em até 45 s (Task 3 testa a expiração).
3. Colega respondeu pelo celular do WhatsApp enquanto você escrevia → pergunta genérica; resposta do bot/aviso automático/sua de outra aba → envia direto (Task 5 testa).
4. Dois atendentes enviam ao mesmo tempo numa conversa sem dono → um assume e envia, o outro vê "Fulano assumiu" com o texto preservado (Task 6 testa).
5. Menção a quem não vê o ticket, a si mesmo ou id inventado vindo do navegador → ninguém é avisado (Task 9 testa).

---

### Task 1: Canais de presença no servidor

**Files:**
- Modify: `routes/channels.php`
- Create: `app/Support/PresenceMember.php`
- Test: `tests/Feature/Inbox/PresenceChannelsTest.php`

**Interfaces:**
- Produces: canal `ticket.{ticket}` (presença; o cliente usa `Echo.join('ticket.' + id)`) e canal `team` (presença). `PresenceMember::of(User $user): array{id: int, name: string, initials: string}`.

- [ ] **Step 1: Testes que falham** (autenticar com `actingAs` e `POST /broadcasting/auth` com `socket_id` e `channel_name`; o projeto usa Reverb, então a resposta tem `channel_data` JSON)
  - `test_quem_ve_o_ticket_entra_no_canal_da_conversa`: atendente do setor do ticket `AGUARDANDO` → 200; `channel_data.user_info` == `['id'=>…, 'name'=>…, 'initials'=>…]` (exatamente essas chaves).
  - `test_quem_nao_ve_o_ticket_nao_entra`: atendente de outro setor → 403.
  - `test_usuario_inativo_nao_entra_em_nenhum`: `active=false` → 403 em `presence-ticket.N` e em `presence-team`.
  - `test_todo_ativo_entra_no_canal_da_equipe`: atendente ativo → 200 em `presence-team` com o mesmo `user_info`.
  - `test_ticket_inexistente_nega`: id que não existe → 403 (nunca 500).
- [ ] **Step 2:** `DB_PORT=5433 php artisan test --filter=PresenceChannelsTest` → FAIL.
- [ ] **Step 3:** `Broadcast::channel('ticket.{id}', …)` devolve `PresenceMember::of($user)` quando `$user->active` e `$user->can('view', $ticket)`, senão `false`; `Broadcast::channel('team', …)` devolve o membro para ativo. Iniciais: `User::initials()` (já existe).
- [ ] **Step 4:** mesmo comando → PASS; `tests/Feature/Inbox/BroadcastTest.php` verde.
- [ ] **Step 5:** commit `feat: canais de presença da conversa e da equipe`.

### Task 2: Evento "digitando" do atendente

**Files:**
- Create: `app/Events/AgentTyping.php`
- Modify: `app/Livewire/Inbox/Concerns/ComposesMessages.php` (`announcePresence`)
- Test: `tests/Feature/Inbox/AgentTypingTest.php`

**Interfaces:**
- Produces: `AgentTyping(int $ticketId, int $userId, bool $on, bool $recording)`, `broadcastOn` = `[new PresenceChannel('ticket.'.$ticketId)]`, `broadcastAs` = `'agent.typing'`, `broadcastWith` = `['ticket_id','user_id','on','recording']`, fila `realtime`.

- [ ] **Step 1: Testes que falham** (`Event::fake([AgentTyping::class])`, Livewire do `Inbox` com o ticket em atendimento do usuário)
  - `test_digitar_avisa_os_colegas_da_conversa`: `call('typing', true, $id)` → dispatched com `on=true`, `recording=false`, `userId` do usuário.
  - `test_parar_tambem_avisa`: `call('typing', false, $id)` → `on=false`.
  - `test_gravar_audio_avisa_como_gravando`: `call('recording', true, $id)` → `recording=true`.
  - `test_quem_nao_pode_responder_nao_gera`: ticket de outro responsável, atendente comum → não dispatched (e sem 500).
  - `test_acima_do_limite_nao_gera`: esgotar `AgentRateLimits::allowPresence` → `on=true` não dispatched.
  - `test_payload_so_tem_ids_e_booleanos`: `broadcastWith()` tem exatamente as 4 chaves; canal `presence-ticket.{id}`.
- [ ] **Step 2:** `DB_PORT=5433 php artisan test --filter=AgentTypingTest` → FAIL.
- [ ] **Step 3:** evento no padrão de `ChannelStatusChanged` (sem `ShouldDispatchAfterCommit`: não há transação; usar `ShouldBroadcast`). Disparar em `announcePresence` logo depois de `Presence::announce`, nos mesmos caminhos que já passam pela autorização e pelo limite.
- [ ] **Step 4:** mesmo comando → PASS; `tests/Feature/Inbox/PresenceAnnounceTest.php` e `PresenceSendTest.php` verdes.
- [ ] **Step 5:** commit `feat: atendente digitando avisa os colegas da conversa`.

### Task 3: Estado de presença no navegador (lógica pura)

**Files:**
- Create: `resources/js/presence-state.js`
- Test: `tests/js/presence-state.test.mjs`

**Interfaces:**
- Produces (todas puras, `now` em ms passado como argumento):
  - `VIEWING_HEARTBEAT_MS = 15000`, `VIEWING_TTL_MS = 45000`, `TYPING_TTL_MS = 8000`, `RECONNECT_JITTER_MS = 10000`.
  - `createPresence(selfId: number)` → objeto com:
    - `members(list: {id,name,initials}[])` (o `here`), `join(member)`, `leave(userId)` (remove membro, "vendo" e "digitando" dele);
    - `viewing(userId, tabId, now)`, `left(userId, tabId)`;
    - `typing(userId, on, recording, now)`;
    - `viewers(now)` → membros com algum `tabId` renovado há menos de `VIEWING_TTL_MS`, sem o `selfId`, ordenados por nome;
    - `typist(now)` → `{name, recording}` do primeiro colega digitando há menos de `TYPING_TTL_MS`, ou `null`;
    - `known()` → `false` até `members()` ser chamado.
  - `initialsBadge(viewers, max = 3)` → `{shown: Member[], extra: number}`.
  - `typingLabel(typist)` → `"Maria está digitando…"` / `"Maria está gravando áudio…"` / `''` (primeiro nome).
  - `reconnectDelay(random = Math.random)` → inteiro em `[0, RECONNECT_JITTER_MS]`.
- [ ] **Step 1: Testes que falham** (`node --test tests/js/presence-state.test.mjs`)
  - o próprio usuário nunca aparece em `viewers` nem em `typist`;
  - `viewing` renovado a 44 s ainda conta; a 45 s não (Review Focus 2);
  - duas abas do mesmo usuário: `left` de uma mantém o usuário se a outra renovou;
  - `leave` apaga vendo e digitando na hora;
  - `typing(on)` some após 8 s sem renovar e na hora com `on=false`;
  - `initialsBadge` com 5 → 3 mostrados e `extra = 2`;
  - `typingLabel` com nome "Maria Souza" → `"Maria está digitando…"`; gravando → `"Maria está gravando áudio…"`;
  - `known()` é `false` antes de `members`.
- [ ] **Step 2:** rodar → FAIL (módulo não existe).
- [ ] **Step 3:** implementar sem DOM nem `window` (importável pelo `node --test`).
- [ ] **Step 4:** `node --test tests/js` → PASS.
- [ ] **Step 5:** commit `feat: estado de presença da conversa no navegador`.

### Task 4: Vendo e digitando na conversa aberta

**Files:**
- Create: `resources/js/ticket-presence.js` (fiação: Echo + Alpine)
- Modify: `resources/js/app.js` (import), `resources/views/livewire/inbox/inbox.blade.php` (cabeçalho e linha acima do campo), `DESIGN.md`
- Test: `tests/Feature/Inbox/PresenceMarkupTest.php`

**Interfaces:**
- Consumes: Task 1 (canal `ticket.{id}`), Task 2 (`.agent.typing`), Task 3 (todas as funções).
- Produces: `Alpine.store('ticketPresence')` com `watch(ticketId)` / `unwatch(ticketId)` (refcount: várias partes da tela podem pedir o mesmo canal), `viewing(ticketId)` (abrir) / `notViewing(ticketId)` (trocar de conversa), `viewers(ticketId)`, `typist(ticketId)`, `known(ticketId)`, `colleagueViewing(ticketId): boolean` (`!known || viewers.length > 0`). Usado pelas Tasks 6, 7 e 8.

- [ ] **Step 1: Teste que falha** (render do `Inbox` com ticket aberto): o cabeçalho tem o contêiner `data-presence-viewers="{id}"` e a área acima do campo tem `data-presence-typing="{id}"`; com o ticket encerrado nenhum dos dois aparece.
- [ ] **Step 2:** `DB_PORT=5433 php artisan test --filter=PresenceMarkupTest` → FAIL.
- [ ] **Step 3:** fiação:
  - `Echo.join('ticket.'+id)`: `here` → `members`; `joining` → `join` e, se esta aba está vendo, reanuncia `viewing`; `leaving` → `leave`; `listenForWhisper('viewing'|'left'|'request', (data, metadata) => …)` usando `metadata.user_id`; `listen('.agent.typing', …)` ignora o próprio `user_id`.
  - Quem vê: `whisper('viewing', {tab})` ao abrir e a cada `VIEWING_HEARTBEAT_MS`; `whisper('left', {tab})` ao trocar; ao entrar no canal manda `whisper('request', {})` e quem vê responde com `viewing`. `tab` = id aleatório por aba (`sessionStorage`, com `try`).
  - Relógio de 1 s só enquanto houver canal assinado, para expirar vendo/digitando.
  - Reconexão (`realtime-reconnected` / estado do pusher): reassina depois de `reconnectDelay()`.
  - Blade: iniciais com `flux:avatar` (ou o componente de iniciais que o projeto já usa na Fila), até 3 + "+N", `title` com o nome; linha "Maria está digitando…" com `aria-live="polite"`. Nota interna não gera (o `typingPresence` já para no modo nota).
- [ ] **Step 4:** teste → PASS; `node --test tests/js`; `npm run build`.
- [ ] **Step 5:** `DESIGN.md` (cabeçalho e campo) no mesmo commit `feat: quem está vendo e quem está digitando na conversa`.

### Task 5: Confirmação no envio

**Files:**
- Create: `app/Services/Inbox/ConcurrentReply.php`
- Modify: `app/Livewire/Inbox/Concerns/ComposesMessages.php` (`send`, `sendVoice`), `resources/js/composer-mode.js` e/ou `resources/js/draft-store.js` (âncora), `resources/views/livewire/inbox/inbox.blade.php` (diálogo), `DESIGN.md`
- Test: `tests/Feature/Inbox/ConcurrentReplyTest.php`, `tests/js/draft-store.test.mjs` (âncora)

**Interfaces:**
- Produces: `ConcurrentReply::question(Ticket $ticket, User $by, ?int $anchorId): ?string`. `send(?int $anchorId = null, bool $confirmed = false)` e `sendVoice(int $ticketId, ?int $anchorId = null, bool $confirmed = false)`; propriedade pública `?string $confirmSendQuestion`.
- JS: `export function anchorFor(state: {anchor: ?number, visibleMax: ?number, event: 'start'|'restore'|'switch'|'typing'}): ?number` — `start`/`restore`/`switch` → `visibleMax`; `typing` mantém a âncora existente (ou `visibleMax` se não houver); a âncora zera quando o envio sai.

- [ ] **Step 1: Testes que falham**
  - `ConcurrentReply`: âncora nula → `null`; `OUT` `origin=painel` de outro usuário com id > âncora → `"Maria respondeu enquanto você escrevia. Enviar mesmo assim?"` (primeiro nome do autor); `origin=fora_do_painel` → `"Chegou uma resposta pelo celular enquanto você escrevia. Enviar mesmo assim?"`; do próprio usuário, `origin=bot`, `auto_reply=true` ou id ≤ âncora → `null`.
  - Livewire: `send(anchorId: x)` com resposta de colega depois de x → nada criado, `confirmSendQuestion` preenchida, rascunho intacto; `send(anchorId: x, confirmed: true)` → envia; o mesmo para `sendVoice`.
  - JS `anchorFor`: as quatro regras acima.
- [ ] **Step 2:** `DB_PORT=5433 php artisan test --filter=ConcurrentReplyTest` e `node --test tests/js/draft-store.test.mjs` → FAIL.
- [ ] **Step 3:** a checagem roda antes de `SendComposedMessage`/do envio da voz e depois da autorização. A tela mostra o diálogo no padrão de `resources/js/confirm-dialog.js` / `x-confirm-dialog` com Enviar / Cancelar; Enviar chama de novo com `confirmed: true`. O maior id visível vem do Transcript (`newestId`, exposto num `data-` do transcript ou evento já existente); a âncora vai como argumento do `$wire.send` / `$wire.sendVoice`.
- [ ] **Step 4:** os dois comandos → PASS; `tests/Feature/Inbox/SendTicketMessageTest.php`, `SendMediaTest.php` e a pasta `tests/Feature/Livewire` verdes; `node --test tests/js`.
- [ ] **Step 5:** `DESIGN.md` no mesmo commit `feat: envio confirma quando um colega respondeu enquanto você escrevia`.

### Task 6: Assumir ao responder

**Files:**
- Modify: `app/Livewire/Inbox/Inbox.php` (`render`: `canClaim` já existe), `app/Livewire/Inbox/Concerns/ComposesMessages.php` (`send`, `sendVoice`), `resources/views/livewire/inbox/inbox.blade.php`, `DESIGN.md`
- Test: `tests/Feature/Inbox/ClaimOnReplyTest.php`

**Interfaces:**
- Consumes: Task 4 `colleagueViewing(ticketId)`; Task 5 (a confirmação roda depois do assumir, antes do envio).
- Produces: `send()`/`sendVoice()` aceitam ticket `AGUARDANDO` sem responsável quando `can('claim')`: chamam `ClaimTicket` e só então enviam.

- [ ] **Step 1: Testes que falham**
  - `test_responder_conversa_sem_dono_assume_e_envia`: `AGUARDANDO`, atendente do setor, `set('draft','oi')->call('send')` → ticket `EM_ATENDIMENTO` com o usuário, mensagem criada.
  - `test_outro_assumiu_antes_o_envio_nao_sai_e_o_texto_fica` (Review Focus 4): outro usuário assume entre o render e o `send` → nenhuma mensagem, `notice` = "Maria assumiu esta conversa antes de você." (primeiro nome de quem assumiu), `draft` = 'oi'.
  - `test_pendente_continua_sem_responder`: `PENDENTE` → 403/sem mensagem.
  - `test_quem_nao_pode_assumir_nao_responde`: atendente de outro setor → sem mensagem.
  - Markup: com `canClaim`, o campo de resposta e o botão Assumir estão no HTML, alternados por `x-show` a partir de `$store.ticketPresence.colleagueViewing(id)`; o texto "também está aqui" usa o primeiro nome do colega.
- [ ] **Step 2:** `DB_PORT=5433 php artisan test --filter=ClaimOnReplyTest` → FAIL.
- [ ] **Step 3:** no `send`/`sendVoice`, se `cannot('reply')` e `can('claim')` → `ClaimTicket`; falhou → aviso com quem ficou e `return` sem tocar no rascunho. O botão Assumir de hoje continua igual quando há colega (ou presença desconhecida).
- [ ] **Step 4:** mesmo comando → PASS; `tests/Feature/Inbox/ClaimAndCloseTest.php` verde.
- [ ] **Step 5:** `DESIGN.md` no mesmo commit `feat: responder conversa sem dono assume quando só você está nela`.

### Task 7: Online no Transferir e iniciais na Fila

**Files:**
- Create: `resources/js/team-presence.js`
- Modify: `resources/js/app.js`, `resources/views/layouts/app.blade.php` e `resources/views/layouts/inbox.blade.php` (entrar no `presence-team` em toda tela logada, uma vez), `resources/views/livewire/inbox/inbox.blade.php` (lista de pessoas do Transferir), `resources/views/livewire/inbox/queue-card.blade.php`, `DESIGN.md`
- Test: `tests/Feature/Inbox/QueuePresenceMarkupTest.php`, `tests/js/presence-state.test.mjs` (diff de lista)

**Interfaces:**
- Consumes: Task 1 (`team`), Task 4 (`watch`/`unwatch`, `viewers`).
- Produces: `Alpine.store('teamPresence')` com `online(userId): boolean`, `members()`. JS puro em `presence-state.js`: `diffWatched(current: number[], next: number[]) → {add: number[], remove: number[]}`.

- [ ] **Step 1: Testes que falham**
  - node: `diffWatched([1,2,3],[2,3,4])` → `{add:[4], remove:[1]}`; listas iguais → vazios.
  - Markup: cada card da Fila tem `data-presence-viewers="{ticket_id}"`; cada pessoa do Transferir tem `data-online-user="{user_id}"`; o layout logado carrega o módulo uma vez (sem script inline).
- [ ] **Step 2:** rodar os dois → FAIL.
- [ ] **Step 3:** a Fila pede `watch` para os tickets listados e `unwatch` para os que saíram (a cada morph do Livewire, `diffWatched`); o card mostra as iniciais de `viewers` (até 3 + "+N"). Transferir: ponto verde com `online(id)`; o próprio usuário não importa. Medida de custo fica para o staging (Global Constraints / spec call 3).
- [ ] **Step 4:** PASS; `node --test tests/js`; `npm run build`; `tests/Feature/Inbox` e `tests/Feature/Livewire` verdes.
- [ ] **Step 5:** `DESIGN.md` (Fila, Transferir) no mesmo commit `feat: quem está online no Transferir e em cada conversa da Fila`.

### Task 8: Tela Equipe

**Files:**
- Create: `app/Livewire/Team/Index.php`, `resources/views/livewire/team/index.blade.php`
- Modify: `routes/web.php`, o montador do menu lateral (item em `resources/views/layouts/app/sidebar.blade.php` vem de `$nav`; achar a classe que monta os itens), `DESIGN.md`
- Test: `tests/Feature/Team/TeamPageTest.php`

**Interfaces:**
- Consumes: Task 4 (`watch`, `viewers`), Task 7 (`online`).
- Produces: rota `team` (`/equipe`), componente `Team\Index` com `refresh()` em `#[On('echo-private:inbox,.ticket.updated')]` e `#[On('realtime-reconnected')]`.

- [ ] **Step 1: Testes que falham**
  - `test_atendente_nao_ve_a_tela`: 403 (gate `supervisor`); o item "Equipe" não aparece no menu dele.
  - `test_supervisor_e_admin_veem_todos_os_ativos`: uma linha por usuário ativo (inativo fora), com a contagem de `EM_ATENDIMENTO` de cada um.
  - `test_contagem_atualiza_com_ticket_updated`: assumir um ticket depois do mount + dispatch do evento → contagem nova.
  - `test_assina_so_conversas_aguardando_e_em_atendimento`: o HTML lista em `data-team-watch` os ids `AGUARDANDO`/`EM_ATENDIMENTO`, nunca `PENDENTE` nem encerrado.
  - O item de menu "Equipe" (ícone de pessoas) aparece para supervisor/admin.
- [ ] **Step 2:** `DB_PORT=5433 php artisan test --filter=TeamPageTest` → FAIL.
- [ ] **Step 3:** linha por usuário: ponto online (`teamPresence.online`), "em 2026-000010 (Jessé)" com link `/inbox?ticket=ID` a partir dos `viewers` dos canais assinados (o servidor manda id → protocolo/contato só dos tickets listados), "na Fila" quando online sem conversa, contagem do banco.
- [ ] **Step 4:** PASS; `npm run build`.
- [ ] **Step 5:** `DESIGN.md` no mesmo commit `feat: tela Equipe para supervisor e admin`.

### Task 9: @menção em nota interna

**Files:**
- Create: migração `add_mentions_to_ticket_notes` (coluna `mentions` json nulo: lista de `user_id`), `app/Notifications/NoteMention.php`
- Modify: `app/Models/TicketNote.php` (fillable + cast), `app/Livewire/Inbox/Concerns/TakesNotes.php` (`saveNote`), `app/Livewire/Alerts/Bell.php` (kind `mention`), `resources/js/alerts-rules.js` e `resources/js/alerts.js` (som e clique, como `assigned`), `resources/views/livewire/inbox/note.blade.php` (destaque `@Nome`), `resources/views/livewire/inbox/inbox.blade.php` + JS do campo (lista ao digitar `@` no modo nota), `DESIGN.md`
- Test: `tests/Feature/Inbox/NoteMentionTest.php`, `tests/js/*` se a lógica de busca do `@` sair pura

**Interfaces:**
- Produces: `saveNote(array $mentionIds = [])`; `NoteMention(TicketNote $note)` com `toArray` = `['kind' => 'mention', 'level' => 'comum', 'ticket_id' => …, 'note_id' => …]`; método `mentionable(): Collection` (id, name) dos ativos que podem `view` o ticket aberto, sem o próprio usuário.

- [ ] **Step 1: Testes que falham** (`Notification::fake()`)
  - mencionar colega que vê o ticket → `NoteMention` para ele, payload com exatamente as 4 chaves;
  - Review Focus 5: mencionar a si mesmo, quem não vê o ticket, inativo e id inexistente → nada enviado e a nota salva só com os ids válidos;
  - `mentions` gravado na nota; a nota renderiza `@Maria` com o destaque;
  - `mentionable()` não traz quem não vê o ticket nem o próprio usuário;
  - Bell: notificação `mention` aparece com o texto "Mencionou você numa nota" e link para `/inbox?ticket=ID`.
- [ ] **Step 2:** `DB_PORT=5433 php artisan test --filter=NoteMentionTest` → FAIL.
- [ ] **Step 3:** o navegador manda os ids escolhidos na lista do `@`; o servidor filtra (`can('view')`, ativo, ≠ autor) e é a única fonte. Notificação depois de salvar a nota (`afterCommit`). Menção só no modo nota.
- [ ] **Step 4:** PASS; `tests/Feature/Inbox/SaveNoteTest.php` e `tests/Feature/Alertas` verdes; `node --test tests/js`; `npm run build`.
- [ ] **Step 5:** `DESIGN.md` no mesmo commit `feat: @menção em nota interna avisa no sino`.

### Task 10: Nota nova com destaque

**Files:**
- Modify: `app/Livewire/Inbox/Transcript.php` (guardar o maior id de nota já mostrado, como `newestId`), `resources/views/livewire/inbox/note.blade.php` (ou o transcript), `DESIGN.md` se descrever o destaque da bolha
- Test: `tests/Feature/Inbox/NoteHighlightTest.php`

**Interfaces:**
- Produces: `Transcript::$newestNoteId`; a nota com id maior que o anterior, de outro autor, recebe `data-new-note` (destaque breve por CSS, sem som); no primeiro render nenhuma é marcada.

- [ ] **Step 1: Testes que falham**: Transcript montado; colega salva nota; `dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => id])` → a nota nova tem `data-new-note`; a nota do próprio usuário não; no mount nenhuma tem.
- [ ] **Step 2:** `DB_PORT=5433 php artisan test --filter=NoteHighlightTest` → FAIL.
- [ ] **Step 3:** mesmo mecanismo do `newestId`/`skipTransition`; destaque com animação curta que respeita `prefers-reduced-motion`.
- [ ] **Step 4:** PASS; `tests/Feature/Inbox` verde.
- [ ] **Step 5:** commit `feat: nota nova de colega chega com destaque`.
