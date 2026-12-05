# Fila separada (parte 3 do navegador leve) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A Fila vira um componente Livewire próprio, filho do `Inbox`: clicar num card, enviar, assumir, abrir painel ou
receber evento de outra conversa não devolve mais o HTML dos ~150 cards.

**Architecture:** `App\Livewire\Inbox\Queue` (padrão do `Transcript`) leva o cabeçalho da fila, a lista, os cards, as contagens,
o filtro e a ordem; o `Inbox` fica com a conversa, o cabeçalho dela, os painéis, o compositor e o resumo. O card chama
`$parent.select(id)` (não redesenha a Fila); o destaque do card aberto é do navegador (store Alpine `openTicket` +
`aria-current`). Cada componente decide sozinho quando redesenha.

**Tech Stack:** Laravel 13, Livewire 4.4 (`csp_safe`), Flux 2 free, Alpine (build CSP), Tailwind 4, PostgreSQL 18.

**Spec:** `docs/superpowers/specs/2026-12-04-navegador-leve-design.md` (seção "Parte 3", "Notas para o construtor", "Como medir").

## Global Constraints

- Laravel 13, Livewire 4.4.10 com `csp_safe` (avaliador CSP do Alpine: expressões simples, lógica em `Alpine.data`), Flux 2 free.
- Sem dependência nova.
- Testes: Livewire (PHP) para servidor e markup; `node --test tests/js` para a lógica JS que sair do Blade.
- `DESIGN.md` muda no mesmo commit quando o comportamento descrito mudar.
- Fila: **todas** as abertas visíveis (nada escondido); sem atalhos de teclado novos.
- Meta da parte 3 (spec): ação do compositor com 150 cards na Fila não devolve o HTML da Fila.
- Nenhuma afirmação de teste é apagada nem afrouxada na migração; teste do `Inbox` que falava da Fila passa a falar do `Queue`.
  Única exceção, nomeada: o destaque do card aberto deixa de vir do servidor (Task 1, "Testes substituídos").
- Testes presos ao caminho de `livewire/inbox/inbox.blade.php` (`tests/Unit/ViewConventionsTest.php`,
  `tests/Unit/EscapeSoDoAbertoTest.php`, `tests/Feature/EmojiDataTest.php`) seguem o markup para o arquivo novo, com a mesma
  regra e a mesma contagem total; `tests/Unit` roda no fim de toda task.
- Testes: `DB_PORT=5433 php artisan test --parallel <pasta>`; edição em LF; sem `@SuppressWarnings` novo.

## Review Focus

1. Card clicado na Fila com a conversa aberta noutro card: o destaque muda na hora do clique (otimista, sem esperar a
   resposta) e sobrevive a um redesenho da Fila por evento ou troca de aba (Task 1, conferência no navegador).
2. Conversa encerrada pelo próprio usuário (`close()`), "Voltar" (`$set('ticketId', null)`) ou `goBack`: o destaque some, a Fila
   volta a aparecer abaixo de `lg` e o resumo do dia aparece (Tasks 1 e 2).
3. `ticket.updated` do ticket aberto (outra pessoa assumiu/transferiu): o cabeçalho e o compositor do `Inbox` se atualizam;
   de outro ticket, o `Inbox` não redesenha (Task 2).
4. Abrir por link (`/inbox?ticket=ID`) um ticket Pendente: o grupo "Na automação" vem aberto com o card visível (Task 1).
5. Assumir uma conversa: a Fila rola até o card **depois** de ele mudar de seção (Task 1, `queue-revealed`).

---

### Task 0: presença presa depois de sair da conversa (regressão da rc.2)

Visto no staging (v0.7.0-rc.2, 05/12): ao encerrar o ticket, `ReferenceError: announce is not defined` em
`resources/js/ticket-presence.js:259` (`ticketViewers.destroy`). O commit "tira código morto" do #194 tirou o parâmetro
`announce` e deixou o `if (announce)`. O `destroy` estoura antes de `notViewing` e `unwatch`: a entrada fica com
`viewingOn: true` e o heartbeat segue anunciando "vendo" a conversa que saiu da tela (Equipe e cabeçalho dos colegas errados).

**Files:** Create `tests/js/ticket-presence.test.mjs`; Modify `resources/js/ticket-presence.js:256-261`.

- [ ] **Step 1: teste que falha** `test('ticketViewers.destroy avisa que saiu e solta o canal')`: com `document`/`window.Alpine`
  falsos (padrão de `tests/js/composer-quick-replies.test.mjs`: capturar o handler de `alpine:init`, `Alpine.store(nome, obj)`
  guarda e `Alpine.store(nome)` devolve, `Alpine.data(nome, fábrica)` guarda; `sessionStorage` falso), trocar `notViewing` e
  `unwatch` do store por espiões, chamar `factories.ticketViewers(5).destroy()` e afirmar que não lança e que os dois espiões
  receberam `5`.
- [ ] **Step 2:** `node --test tests/js/ticket-presence.test.mjs` → FAIL com `ReferenceError: announce is not defined`.
- [ ] **Step 3:** `destroy()` chama `store.notViewing(ticketId)` sempre (era o padrão `announce = true` de todos os chamadores).
- [ ] **Step 4:** `node --test tests/js` → PASS; `npm run build`.
- [ ] **Step 5:** commit `fix: presença não fica presa na conversa que saiu da tela`.

### Task 1: Fila como componente próprio

**Files:**
- Create: `app/Livewire/Inbox/Queue.php`, `resources/views/livewire/inbox/queue.blade.php`, `resources/js/open-ticket.js`
  (importado em `resources/js/app.js`), `tests/Feature/Livewire/InboxQueueComponentTest.php`, `tests/js/open-ticket.test.mjs`.
- Modify: `app/Livewire/Inbox/Inbox.php`, `resources/views/livewire/inbox/inbox.blade.php` (a seção "Lista", linhas ~16-145,
  sai para `queue.blade.php`), `resources/views/livewire/inbox/queue-card.blade.php`, `app/Services/Inbox/TicketQueueQuery.php`,
  `app/Livewire/Inbox/Concerns/RefreshesOnContactUpdate.php`, `resources/js/inbox-panel.js` (rolagem do `queue-reveal`),
  `resources/js/ticket-details.js` (semente), `tests/Unit/ViewConventionsTest.php`, `tests/Unit/EscapeSoDoAbertoTest.php` e os
  testes Feature que a sonda listou.

**Interfaces:**
- Produces:
  - `App\Livewire\Inbox\Queue`: `#[Url] public string $tab = 'todos'`, `#[Url] public ?int $tagId = null`,
    `public string $search = ''` (sem `#[Url]`, como hoje), `public ?int $openTicketId = null` (sem `#[Locked]`: o navegador o
    acerta com `$set(..., false)`; nada vaza porque `showsContact` filtra por `readableBy`), `setQueueSort(string $sort): void`,
    `messageArrived(): void`, `refresh(): void`, `reveal(int $ticketId): void` (`#[On('queue-reveal')]`: redesenha e despacha o
    evento de navegador `queue-revealed` com `ticketId`). Usa `ForgetsMissingTag` e `RefreshesOnContactUpdate`; fica com
    `$animate`/`wire:transition` e `vt-queue-list`.
  - `RefreshesOnContactUpdate` lê o ticket aberto por um método `openTicketIdForContact(): ?int` que cada componente define
    (`Inbox`: `$this->ticketId`; `Queue`: `$this->openTicketId`).
  - `TicketQueueQuery::queue(User $user, string $tab, ?int $tagId, string $search, QueueSort $sort): array` com `contactTags`,
    `ticketTags`, `pending`, `waiting`, `active`, `closed`, `clientPresence` (ids da lista), `tabCounts`, `showSector`,
    `showChannel`; `TicketQueueQuery::counts(User $user): array` público; `snapshot()` some.
  - Store Alpine `openTicket` (`resources/js/open-ticket.js`): `id: number|null`, `is(id): bool`, `set(id)`.
- Consumes: nada.

Decisões (o implementador não muda):
- `Inbox` monta `<livewire:inbox.queue :open-ticket-id="$ticketId" wire:key="queue" />` sem `#[Reactive]`.
- Card: `wire:click="$parent.select({{ $item->id }})"` + `x-on:click="$store.openTicket.set({{ $item->id }})"` (otimista, antes da
  resposta). O botão do card ganha `group`, `x-bind:aria-current="$store.openTicket.is({{ $item->id }})"` e as classes
  `aria-[current=true]:bg-muted`; o horário usa `group-aria-[current=true]:text-ink-2`. Nenhum `bg-muted` decidido pelo servidor.
- Quem acerta o store a partir do servidor: um `x-effect` na raiz do `Inbox` chama um método do `Alpine.data` da raiz que faz
  `Alpine.store('openTicket').set($wire.ticketId ?? null)` (cobre Voltar, `close()`, `goBack`, link do sino e `?ticket=`).
- Quem avisa a Fila: um `x-effect` na raiz da Fila chama `$wire.$set('openTicketId', $store.openTicket.id, false)` (conferido no
  vendor, `livewire.csp.esm.js:14569`: sem requisição; segue no próximo commit da Fila).
- Celular (< `lg`): a raiz da Fila esconde com o store (`hidden lg:flex` quando `$store.openTicket.id`), por um getter do
  `Alpine.data` da Fila (o avaliador CSP não aceita objeto literal no `:class`).
- Semente da presença do cliente: a raiz da Fila tem `x-data="queuePresence"` (novo `Alpine.data`, em `ticket-details.js`, só
  com o `init` que faz o `seed`), com `data-client-presence` dos ids da lista **e** `data-presence-ttl`. A raiz do `Inbox` segue
  com `ticketDetails` e semeia só o ticket aberto (`ClientPresence::states([$ticketId])`); o `Inbox` também passa a calcular o
  `showChannel` (`Channel::showsNumberInHeader()`) que o cabeçalho usa.
- `queue-reveal`: `Inbox::claim` e `ComposesMessages` seguem despachando `queue-reveal`; a Fila ouve, redesenha e despacha
  `queue-revealed`; o `inbox-panel.js` passa a rolar no `queue-revealed` (assim rola depois de o card mudar de seção).
- Ouvintes da Fila: `echo-private:inbox,.ticket.updated`, `.channel.status`, `.message.created` (`messageArrived` anima; o resto
  `skipTransition()` como hoje), `contact-saved`, `realtime-reconnected`, `tags-changed`, `queue-density-changed`,
  `queue-reveal`, `.contact.updated` e `.tags.changed` (pelos traits).
- `Inbox` perde `$tab`, `$search`, `$tagId`, `setQueueSort`, `messageArrived`, `$animate`, `skipTransitionUnlessMessageArrived`
  e `ForgetsMissingTag`; o `render` chama `skipTransition()` sempre.
- O selo "não lidas" do card some pelo eco do `ticket.updated` (o `MarkTicketSeenByAgent` já o dispara), não mais na resposta
  do `select`. Teste que conferia isso na mesma resposta passa a despachar `echo-private:inbox,.ticket.updated` na Fila.

Testes substituídos (única exceção à regra de não afrouxar):
- `InboxQueueCardTest::test_cartao_selecionado_usa_muted` e `test_hora_do_card_selecionado_usa_ink_2...` (≈ linhas 421-431 e
  485-494) passam a afirmar no HTML da Fila: o botão tem `group`, `x-bind:aria-current="$store.openTicket.is(ID)"`,
  `aria-[current=true]:bg-muted` e o horário `group-aria-[current=true]:text-ink-2`; e que o servidor não põe `bg-muted` fixo
  em nenhum card. O comportamento no navegador fica com a conferência do Step 6.

- [ ] **Step 1: Testes que falham** em `InboxQueueComponentTest`:
  - `test_clicar_num_card_nao_redesenha_a_fila`: `Livewire::test(Inbox::class)->call('select', $id)`; o HTML devolvido não tem
    `data-testid="queue-search-field"` nem o nome do contato de outro card; `Livewire::test(Queue::class)` mostra os dois cards.
  - `test_card_chama_o_pai_e_destaca_no_navegador`: o HTML da Fila tem `wire:click="$parent.select(`,
    `x-on:click="$store.openTicket.set(` e `x-bind:aria-current="$store.openTicket.is(`.
  - `test_aba_e_etiqueta_ficam_na_url`: `Livewire::withQueryParams(['tab' => 'meus', 'tagId' => $tag->id])->test(Queue::class)`
    → `assertSet('tab', 'meus')`, `assertSet('tagId', $tag->id)`.
  - `test_pendente_aberto_por_link_abre_o_grupo_da_automacao`: `Queue` com `openTicketId` de um Pendente → o `<details>` de
    `queue-bot-section` vem com `open`.
  - `test_etiqueta_apagada_volta_o_filtro_a_todas`: `tagId` de etiqueta apagada → `tags.changed` → `assertSet('tagId', null)`.
  - `test_reveal_redesenha_e_avisa_o_navegador`: `->dispatch('queue-reveal', ticketId: $id)` → `effects['html']` presente e
    `assertDispatched('queue-revealed', ticketId: $id)`.
  - `test_raiz_da_fila_semeia_presenca_com_ttl`: a raiz tem `x-data="queuePresence"`, `data-client-presence` e
    `data-presence-ttl`.
  - Node, `tests/js/open-ticket.test.mjs`: `set(5)` → `is(5)` true e `is(6)` false; `set(null)` → `is(5)` false.
- [ ] **Step 2:** `DB_PORT=5433 php artisan test tests/Feature/Livewire/InboxQueueComponentTest.php` → FAIL (classe não
  existe); `node --test tests/js/open-ticket.test.mjs` → FAIL.
- [ ] **Step 3:** implementar com as decisões acima.
- [ ] **Step 4:** migrar os testes Feature listados para `Queue::class` (com `openTicketId` onde abriam um ticket), sem apagar
  afirmação; os dois substituídos como descrito. `ViewConventionsTest`: o card de encerrados (1 `<button` cru) e os
  `tab-count-*` passam a ser procurados em `livewire/inbox/queue.blade.php` (mesma contagem total no mapa);
  `EscapeSoDoAbertoTest`: "busca da fila" em `queue.blade.php`. Rodar `--parallel` em `tests/Unit`, `tests/Feature` →
  PASS; `node --test tests/js`; `npm run build`.
- [ ] **Step 5:** commit `perf: Fila como componente próprio, sem redesenhar a cada ação da conversa`.
- [ ] **Step 6 (controlador, servidor local):** clicar num card com outro aberto → destaque troca na hora; trocar de aba e
  receber `ticket.updated` de outro ticket → destaque continua; Voltar/encerrar → destaque some; assumir → rola até o card na
  seção nova; 1024 px (abaixo de `lg`) → a Fila some com conversa aberta e volta no Voltar.

### Task 2: quando o `Inbox` redesenha, e as afirmações negativas

**Files:**
- Modify: `app/Livewire/Inbox/Inbox.php`, testes do `Inbox` com afirmação negativa sobre a Fila.
- Test: `tests/Feature/Livewire/InboxRenderRulesTest.php`

**Interfaces:**
- Consumes: Task 1 (`Queue`, `TicketQueueQuery::counts`, `openTicketIdForContact`).
- Produces: `Inbox::ticketUpdated(array $payload = []): void`, `Inbox::contactUpdated(array $payload = []): void`.

Regras:
- `ticket.updated`: redesenha se `ticket_id` é o aberto ou se não há ticket aberto (o resumo usa as contagens); senão
  `skipRender()`. `ticket_id` inválido → `skipRender()`.
- `contact.updated`: redesenha só se `contact_id` é o contato do ticket aberto (sem ticket aberto, o nome no resumo espera a
  próxima releitura: aceito).
- `channel.status`, `realtime-reconnected`, `contact-saved`, `tags-changed`: redesenham (raros; cabeçalho e compositor).
- `message.created` não é ouvido pelo `Inbox` (o compositor e o cabeçalho mudam pelo `ticket.updated` que acompanha a mensagem).
- O resumo (`summary`) só consulta as contagens quando não há ticket aberto.

- [ ] **Step 1: Testes que falham** em `InboxRenderRulesTest`: `ticket.updated` do aberto → `effects['html']`; de outro →
  sem `html`; sem ticket aberto → com `html` e o número novo em `summary-waiting`; `contact.updated` do contato aberto → com
  `html`, de outro → sem; `ticket_id` `"abc"` → sem `html`; o efeito `listeners` do mount não tem `.message.created`.
- [ ] **Step 2:** rodar → FAIL nos "sem `html`".
- [ ] **Step 3:** implementar as regras no `Inbox`.
- [ ] **Step 4:** auditoria das negativas: `grep -rlE "assertDontSee|assertDontSeeHtml|assertArrayNotHasKey\('html'" tests |
  xargs grep -l "Inbox::class"` (37 arquivos na sonda). Cada afirmação negativa sobre conteúdo da Fila feita no `Inbox`
  passa a ser feita no `Queue` (senão fica verde sem provar nada). Listar no relatório arquivo:linha de cada uma retargetada.
- [ ] **Step 5:** `tests/Unit` e `tests/Feature` com `--parallel` → PASS; commit `perf: conversa só redesenha com evento dela`.

### Task 3: card de encerrado usa o `queue-card`

**Files:** Modify `resources/views/livewire/inbox/queue.blade.php` (o card inline da aba "Encerrados"),
`resources/views/livewire/inbox/queue-card.blade.php`, `tests/Unit/ViewConventionsTest.php` (o `<button` cru do card de
encerrados sai de `queue.blade.php`; o `font-mono` do protocolo entra em `queue-card.blade.php` na lista aprovada); Test
`tests/Feature/History/InboxClosedTabTest.php`.

Decisão: o modo encerrado (`data-card="closed"`) mostra o que o card inline mostra hoje e nada a mais: avatar sem selo de
canal, nome, horário `closed_at`, motivo no lugar da prévia, `x-status-badge` **visível** com `data-testid="card-status"`,
protocolo `font-mono` (`card-protocol`); sem chips, setor, atendente, SLA nem não lidas. `recentlyClosed` não ganha `with` novo.

- [ ] **Step 1:** teste que falha: na aba `encerrados` o card tem `data-card="closed"`, os mesmos `data-testid` de hoje
  (`closed-card-name`, `closed-card-time`, `card-status` visível, `card-protocol`) e nenhum chip de etiqueta; consultas da aba
  encerrados com 10 encerrados ≤ as de hoje (medir antes e fixar o número).
- [ ] **Step 2:** FAIL. **Step 3:** o `queue-card` ganha o modo encerrado; o inline sai. **Step 4:** PASS + `InboxClosedTabTest`
  inteiro + `tests/Unit`. **Step 5:** commit `refactor: card de encerrado pelo queue-card`.

### Task 4: cards fora da tela não custam desenho

**Files:** Modify `resources/css/app.css`, `queue-card.blade.php`; Test `tests/Feature/Livewire/InboxQueueComponentTest.php`.

- [ ] **Step 1:** teste: o card tem a classe `queue-card`; `app.css` define `.queue-card { content-visibility: auto;
  contain-intrinsic-size: auto 72px; }` e no compacto `auto 48px` (medir a altura real no navegador antes e usar o valor medido).
- [ ] **Step 2:** FAIL. **Step 3:** implementar. **Step 4:** PASS; `npm run build`; conferir no navegador que o selo de canal
  (`-end-1 -bottom-1`) não é cortado. **Step 5:** commit `perf: cards da Fila fora da tela não são desenhados`.

### Task 5: `inbox.blade.php` em partes

**Files:** Create `resources/views/livewire/inbox/partials/{header,transfer,close,composer,summary}.blade.php`; Modify
`inbox.blade.php`, `tests/Unit/ViewConventionsTest.php` (contagem de `<button` crus por arquivo novo, mesma soma; isenção de
botão sem `size` do compositor e do `summary-nearest` passa a valer para `partials/composer` e `partials/summary`;
`test_botao_de_40px_novo_na_inbox_seria_pego` aponta para os caminhos novos; `font-mono` do protocolo em `partials/summary`),
`tests/Unit/EscapeSoDoAbertoTest.php` ("respostas rápidas", "lista do barra" e "emoji" em `partials/composer`),
`tests/Feature/EmojiDataTest.php` (lê também `partials/composer`).

- [ ] **Step 1:** teste: `ViewConventionsTest` afirma que `inbox.blade.php` tem menos de 200 linhas e inclui as cinco partes.
  **Step 2:** FAIL. **Step 3:** mover os blocos com `@include` (mesmas variáveis, sem mudar markup) e atualizar os caminhos dos
  testes acima sem afrouxar a regra. **Step 4:** `tests/Unit`, `tests/Feature/Livewire`, `tests/Feature/Inbox` → PASS.
  **Step 5:** commit `refactor: tela da conversa em partes`.

### Task 6: medida e documentação

- [ ] Medir no servidor local (contador do `Livewire.hook('commit')`, mesmo método da parte 2): clicar num card, enviar uma
  mensagem, abrir Transferir. Critério: a **resposta** de cada ação (componente `inbox`) não traz o HTML da Fila, e o
  componente `inbox.queue` não aparece no POST da ação. O redesenho da Fila pelo eco (`ticket.updated`, `message.created`) é
  esperado: um por evento, registrado à parte. KB do POST de cada ação antes (main) e depois. Registrar no ledger.
- [ ] `DESIGN.md`: a Fila é componente próprio; destaque do card aberto pelo navegador (`aria-current`); quando cada lado
  redesenha; o selo "não lidas" some pelo eco. Commit `docs: Fila separada no DESIGN.md`.
