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
- Testes: `DB_PORT=5433 php artisan test --parallel <pasta>`; edição em LF; sem `@SuppressWarnings` novo.

## Review Focus

1. Card clicado na Fila com a conversa aberta noutro card: o destaque muda na hora, sem a lista vir do servidor (Task 1).
2. Conversa encerrada pelo próprio usuário (`close()`) ou "Voltar" no celular (`$set('ticketId', null)`): o destaque some e o
   resumo do dia aparece (Task 1 e Task 2).
3. `ticket.updated` do ticket aberto (outra pessoa assumiu/transferiu): o cabeçalho e o compositor do `Inbox` se atualizam;
   de outro ticket, o `Inbox` não redesenha (Task 2).
4. Abrir por link (`/inbox?ticket=ID`) um ticket Pendente: o grupo "Na automação" vem aberto com o card visível (Task 1).
5. Aba, etiqueta e busca continuam na URL e sobrevivem a recarregar; etiqueta apagada em Configurações volta o filtro a
   "Todas" (Task 1).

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
  (importado em `resources/js/app.js`), `tests/Feature/Livewire/InboxQueueComponentTest.php`, `tests/js/open-ticket.test.js`
  se sair lógica pura.
- Modify: `app/Livewire/Inbox/Inbox.php`, `resources/views/livewire/inbox/inbox.blade.php:16-145` (a seção "Lista" sai para
  `queue.blade.php`), `resources/views/livewire/inbox/queue-card.blade.php`, `app/Services/Inbox/TicketQueueQuery.php`,
  `resources/js/ticket-details.js` (semente da presença do cliente), os testes que a sonda listou (abaixo).

**Interfaces:**
- Produces:
  - `App\Livewire\Inbox\Queue` com `#[Url] public string $tab = 'todos'`, `#[Url] public ?int $tagId = null`,
    `public string $search = ''`, `public ?int $openTicketId = null` (só leitura do servidor: semente do grupo "Na automação" e
    do `showsContact`; o navegador o atualiza sem requisição), `public function setQueueSort(string $sort): void`,
    `public function messageArrived(): void`, `public function refresh(): void`; usa `ForgetsMissingTag` e
    `RefreshesOnContactUpdate` (que passa a ler `$this->openTicketId`).
  - `TicketQueueQuery::queue(User $user, string $tab, ?int $tagId, string $search, QueueSort $sort, ?int $openTicketId): array`
    com as chaves da Fila (`contactTags`, `ticketTags`, `pending`, `waiting`, `active`, `closed`, `clientPresence` da lista,
    `tabCounts`, `showSector`, `showChannel`); `TicketQueueQuery::counts(User $user): array` vira público;
    `snapshot()` some (não sobra chamador).
  - Store Alpine `openTicket` com `id: number|null` e `is(id): bool`; o `Inbox` o mantém igual ao `$wire.ticketId`.
- Consumes: nada.

Decisões (o implementador não muda):
- O `Inbox` monta `<livewire:inbox.queue :open-ticket-id="$ticketId" wire:key="queue" />` sem `#[Reactive]`.
- Card: `wire:click="$parent.select({{ $item->id }})"`; o destaque sai do servidor: `aria-current` ligado por Alpine
  (`x-bind:aria-current="$store.openTicket.is({{ $item->id }})"`) e as classes viram variantes `aria-[current=true]:bg-muted`
  (e `group-aria-[current=true]:text-ink-2` no horário). Card de encerrado igual.
- O navegador avisa a Fila do ticket aberto sem requisição: `$wire.$set('openTicketId', id, false)` (conferir na doc/vendor do
  Livewire 4.4 que o terceiro argumento adia sem requisição; se não adiar, usar `$wire.openTicketId = id` sem `$commit`).
- Presença do cliente: a raiz da Fila semeia os ids da lista (`data-client-presence` + `x-data` próprio); a raiz do `Inbox` só o
  ticket aberto.
- Ouvintes da Fila: `echo-private:inbox,.ticket.updated`, `.channel.status`, `.message.created` (`messageArrived` anima;
  o resto chama `skipTransition()` como hoje), `contact-saved`, `realtime-reconnected`, `tags-changed`, `queue-density-changed`,
  `.contact.updated` (pelo trait), `.tags.changed` (pelo trait).
- `Inbox` perde `$tab`, `$search`, `$tagId`, `setQueueSort`, `messageArrived`, `skipTransitionUnlessMessageArrived`,
  `ForgetsMissingTag` e `RefreshesOnContactUpdate` (o `contact.updated` do `Inbox` vem na Task 2).
- Testes do `Inbox` que a sonda achou dependendo da Fila (106 em 27 arquivos; os maiores: `InboxQueueCardTest` 42,
  `QueueSearchTest` 11, `QueueOrderTest` 6, `InboxViewSwitchTest` 5, `InboxClosedTabTest` 4) passam a testar `Queue::class`
  (com `openTicketId` onde o teste abria um ticket). Rodar `tests/Feature` inteiro para achar o resto.

- [ ] **Step 1: Testes que falham** em `InboxQueueComponentTest`:
  - `test_clicar_num_card_nao_redesenha_a_fila`: `Livewire::test(Inbox::class)->call('select', $id)`; o HTML devolvido não tem
    `data-testid="queue-search-field"` nem o nome do contato de outro card; a Fila (`Livewire::test(Queue::class)`) mostra os
    dois cards.
  - `test_card_chama_o_pai_e_marca_aria_current_no_navegador`: o HTML da Fila tem `wire:click="$parent.select(` e
    `x-bind:aria-current="$store.openTicket.is(`, e não tem `bg-muted` fixo de servidor.
  - `test_aba_e_etiqueta_ficam_na_url`: `Livewire::withQueryParams(['tab' => 'meus', 'tagId' => $tag->id])->test(Queue::class)`
    → `assertSet('tab', 'meus')`, `assertSet('tagId', $tag->id)`.
  - `test_pendente_aberto_por_link_abre_o_grupo_da_automacao`: `Queue` com `openTicketId` de um Pendente → o `<details>` de
    `queue-bot-section` vem com `open`.
  - `test_etiqueta_apagada_volta_o_filtro_a_todas`: `tagId` de etiqueta apagada → `tags.changed` → `assertSet('tagId', null)`.
- [ ] **Step 2:** rodar `DB_PORT=5433 php artisan test tests/Feature/Livewire/InboxQueueComponentTest.php` → FAIL (classe não existe).
- [ ] **Step 3:** implementar `Queue`, `queue.blade.php`, `TicketQueueQuery::queue`/`counts`, o store `openTicket` e o `Inbox`
  enxuto, com as decisões acima.
- [ ] **Step 4:** `InboxQueueComponentTest` → PASS; migrar os testes listados para `Queue::class` sem apagar afirmação; rodar
  `--parallel` em `tests/Feature/Livewire`, `tests/Feature/Inbox`, `tests/Feature/History`, `tests/Feature/Contacts`,
  `tests/Feature` (resto) → PASS; `node --test tests/js`; `npm run build`.
- [ ] **Step 5:** commit `perf: Fila como componente próprio, sem redesenhar a cada ação da conversa`.

### Task 2: quando o `Inbox` redesenha, e as afirmações negativas

**Files:**
- Modify: `app/Livewire/Inbox/Inbox.php`, testes do `Inbox` com afirmação negativa sobre a Fila.
- Test: `tests/Feature/Livewire/InboxRenderRulesTest.php`

**Interfaces:**
- Consumes: Task 1 (`Queue`, `TicketQueueQuery::counts`).
- Produces: `Inbox::ticketUpdated(array $payload = []): void`, `Inbox::contactUpdated(array $payload = []): void`.

Regras:
- `ticket.updated`: redesenha se `ticket_id` é o aberto ou se não há ticket aberto (o resumo usa as contagens); senão
  `skipRender()`. `ticket_id` inválido → `skipRender()`.
- `contact.updated`: redesenha só se `contact_id` é o contato do ticket aberto.
- `channel.status`, `realtime-reconnected`, `contact-saved`, `tags-changed`: redesenham (raros; cabeçalho e compositor).
- O resumo (`summary`) só consulta as contagens quando não há ticket aberto.

- [ ] **Step 1: Testes que falham** em `InboxRenderRulesTest`: `ticket.updated` do aberto → `effects['html']`; de outro →
  sem `html`; sem ticket aberto → com `html` e o número novo em `summary-waiting`; `contact.updated` do contato aberto → com
  `html`, de outro → sem; `ticket_id` `"abc"` → sem `html`.
- [ ] **Step 2:** rodar → FAIL nos "sem `html`".
- [ ] **Step 3:** implementar as regras no `Inbox`.
- [ ] **Step 4:** auditoria das negativas: `grep -rlE "assertDontSee|assertDontSeeHtml|assertArrayNotHasKey\('html'" tests |
  xargs grep -l "Inbox::class"` (37 arquivos na sonda). Cada afirmação negativa sobre conteúdo da Fila feita no `Inbox`
  passa a ser feita no `Queue` (senão fica verde sem provar nada). Listar no relatório arquivo:linha de cada uma retargetada.
- [ ] **Step 5:** rodar as pastas da Task 1 → PASS; commit `perf: conversa só redesenha com evento dela`.

### Task 3: card de encerrado usa o `queue-card`

**Files:** Modify `resources/views/livewire/inbox/queue.blade.php` (o card inline da aba "Encerrados"),
`resources/views/livewire/inbox/queue-card.blade.php`; Test `tests/Feature/History/InboxClosedTabTest.php`.

- [ ] **Step 1:** teste que falha: na aba `encerrados` o card tem os mesmos `data-testid` de hoje (`closed-card-name`,
  `closed-card-time`, `card-status`, `card-protocol`) e vem do `queue-card` (marca `data-card="closed"`).
- [ ] **Step 2:** FAIL. **Step 3:** o `queue-card` ganha o modo encerrado (horário `closed_at`, motivo no lugar da prévia, sem
  SLA nem não lidas); o inline sai. **Step 4:** PASS + `InboxClosedTabTest` inteiro. **Step 5:** commit
  `refactor: card de encerrado pelo queue-card`.

### Task 4: cards fora da tela não custam desenho

**Files:** Modify `resources/css/app.css`, `queue-card.blade.php`; Test `tests/Feature/Livewire/InboxQueueComponentTest.php`.

- [ ] **Step 1:** teste: o card tem a classe `queue-card`; `app.css` define `.queue-card { content-visibility: auto;
  contain-intrinsic-size: auto 72px; }` e no compacto `auto 48px` (medir a altura real no navegador antes e usar o valor medido).
- [ ] **Step 2:** FAIL. **Step 3:** implementar. **Step 4:** PASS; `npm run build`. **Step 5:** commit
  `perf: cards da Fila fora da tela não são desenhados`.

### Task 5: `inbox.blade.php` em partes

**Files:** Create `resources/views/livewire/inbox/partials/{header,transfer,close,composer,summary}.blade.php`; Modify
`inbox.blade.php`.

- [ ] **Step 1:** teste: `ViewConventionsTest` (ou novo) afirma que `inbox.blade.php` tem menos de 200 linhas e inclui as cinco
  partes. **Step 2:** FAIL. **Step 3:** mover os blocos com `@include` (mesmas variáveis, sem mudar markup). **Step 4:** toda a
  pasta `tests/Feature/Livewire` e `tests/Feature/Inbox` → PASS. **Step 5:** commit `refactor: tela da conversa em partes`.

### Task 6: medida e documentação

- [ ] Medir no servidor local (mesmo método da Task 0 da parte 2: contador do `Livewire.hook('commit')`): clicar num card,
  enviar uma mensagem, abrir Transferir e `ticket.updated` de outra conversa → nenhum `effects.html` em `inbox.queue`; KB do
  POST de cada ação antes e depois. Registrar no ledger.
- [ ] `DESIGN.md`: a Fila é componente próprio; destaque do card aberto pelo navegador (`aria-current`); quando cada lado
  redesenha. Commit `docs: Fila separada no DESIGN.md`.
