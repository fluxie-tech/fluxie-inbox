# Navegador leve, parte 2: tempo real — plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** um evento de tempo real só redesenha o que mudou na tela de quem está vendo, e o navegador deixa de acordar à toa (relógios, observadores do documento, um canal de presença por card).

**Architecture:** no servidor, cada componente Livewire compara o evento com o que mostra e dá `skipRender()` quando nada muda (o padrão do `TicketTags::refresh` da parte 1). No navegador, a lógica que decide sai para módulos puros testados com `node --test` (`presence-state.js`, `alerts-rules.js`, `relative-time.js`), e os gatilhos passam a ser explícitos (gancho `commit` do Livewire, canal `team`) em vez de varredura e intervalos.

**Tech Stack:** Laravel 13, Livewire 4.4.10 (`csp_safe`), Flux 2 free, Reverb/Echo (pusher-js), Alpine; testes PHPUnit (Livewire::test) e `node --test tests/js`.

**Spec:** `docs/superpowers/specs/2026-12-04-navegador-leve-design.md` (seção "Parte 2: tempo real" e "Notas para o construtor").

**Branch:** `perf/tempo-real-leve`, criado de `fix/status-canal-fora-de-ordem` (o dono pediu, em 05/12, que a correção do status do canal vá no mesmo PR).

## Global Constraints

- Livewire 4.4.10 com `csp_safe`: expressões Alpine simples no Blade, lógica em `Alpine.data`/módulos.
- Sem dependência nova.
- Prova de "não redesenhou" no teste Livewire: `$this->assertArrayNotHasKey('html', $screen->effects)` depois do `dispatch` (padrão de `tests/Feature/Livewire/TicketTagsTest.php:52-58`); "redesenhou": `assertArrayHasKey('html', ...)`.
- Payload de `ticket.updated`: `ticket_id`, `message_id`, `type` (`InboxEvent::broadcastWith`); de `contact.updated`: `contact_id`. Ids podem chegar como texto: validar com `filter_var(..., FILTER_VALIDATE_INT)`, como `TicketTags::refresh`.
- Evento sem o id (a reconexão, `realtime-reconnected`) sempre relê.
- Teste com tempo: nada de `travel()` para expirar cache (falha no Redis); `Cache::forget`. No JS, injetar `now`/timers.
- Cada commit que corrige um item de `docs/superpowers/menores-pendentes.md` tira o item de lá no mesmo commit; o `DESIGN.md` muda no mesmo commit quando o comportamento descrito mudar.
- Testes locais: `DB_PORT=5433` (o `pg-test` desta máquina está na 5433).
- `git add` só dos arquivos da tarefa (nunca `-A`/`.`) e conferir `git show --stat HEAD` depois do commit; `git ls-files -d` vazio antes de cada despacho e depois de cada commit (05/12 sumiram arquivos do disco sem comando git).
- Prova de quais eventos o componente ouve: o efeito `listeners` do mount (`$screen->effects['listeners']`), que junta `getListeners()` e os `#[On]`. Nunca `instance()->getListeners()`: o Livewire guarda os `#[On]` à parte (`SupportEvents::getComponentListeners`).

## Decisões tomadas neste plano (o dono revisa)

1. **Histórico:** "só redesenha se o ticket está na página ou aberto" quebraria o caso já testado do ticket recém-encerrado que precisa aparecer. Critério: o ticket pertence ao resultado filtrado do `HistorySearch` (só encerrados) ou é o ticket aberto. Ticket aberto na Fila nunca redesenha o Histórico.
2. **Contatos:** contato que sai do filtro por causa da mudança (renomeado para fora da busca) fica na lista até a próxima interação ou reconexão. Aceito; redesenhar também nesse caso pediria guardar os ids mostrados.
3. **Ficha compacta:** continua com a consulta `whereKey()->exists()` para saber se o ticket é do contato; não entra `contact_id` no payload de `ticket.updated`.
4. **Etiqueta renomeada ou apagada (menor da Task 7b):** evento novo `tags.changed` no canal `inbox`, ouvido pela Fila, `TicketTags`, `ContactCard`, Histórico e Contatos (é raro; relê sem filtro). "Ticket encerrado não redesenha" já funciona pelo `CloseTicket` + filtro por `ticket_id`: entra só um teste que confirma.
5. **Equipe:** freio de 1,5 s no navegador (debounce de verdade: o último evento da rajada vale). O componente deixa de ouvir `ticket.updated` no servidor e o `teamBoard` ouve o canal `inbox` pelo Echo e chama `$wire.$refresh()`. A Equipe ganha um relógio de 5 s só na própria página, para o "em [protocolo]" vencer.
6. **Voltar à aba:** relê só depois de 60 s fora ou com o websocket em qualquer estado diferente de `connected`.
7. **Presença no canal `team`:** quem vê uma conversa anuncia o id do ticket no canal `team`, que todo usuário ativo assina. Um atendente pode receber o id (só o número) de um ticket que não vê; protocolo e contato continuam vindo do servidor, só para a Equipe.

## Review Focus

1. Faixa crítica de canal caído: com o `ticket.updated` barateado, a faixa ainda aparece quando o canal cai (chega por `channel.status`/notificação) — Task 1 tem teste que `channel.status` e `alerts-refresh` redesenham com o número igual.
2. Faixa dispensada que volta sozinha no prazo e continua dispensada depois de um redesenho por Reverb, sem observador nem intervalo — Task 8 testa `nextDismissExpiry`; o resto vai para a conferência visual (Task 9).
3. Conversa aberta na Equipe aparece em até 1 s para quem abre a Equipe depois que o colega já está vendo (pedido `request` no canal `team`) — Task 6, teste do estado puro com `request` respondido.
4. Contato criado em outra aba aparece em Contatos e na Fila sem recarregar — Task 3 mantém os testes de "aparece" verdes ao lado dos de "não redesenha".
5. Etiqueta apagada some do card aberto sem erro (o `TicketTags` com a etiqueta já inexistente) — Task 4 testa apagar, não só renomear.

---

### Task 0: linha de base (controladora, antes da Task 1)

- [ ] No código de hoje (HEAD do plano), medir no local com a pilha completa (Reverb, worker, scheduler) e CPU 6x, no cenário de 150 conversas (roteiro do Apêndice A de `docs/superpowers/plans/2026-12-04-navegador-leve.md`): respostas com `html` num `ticket.updated` de outra conversa (faixa, selo, ficha, Histórico), canais de websocket abertos na Fila, timers ativos e mutações observadas. Gravar no ledger; a Task 9 repete as mesmas medidas.

### Task 1: faixa do topo e selo da Fila recalculam o número e não redesenham sem mudança

**Files:**
- Modify: `app/Livewire/Alerts/Banner.php` (getListeners `:24-32`, render `:59-73`)
- Modify: `app/Livewire/Navigation/QueueItem.php` (listeners `:19-27`, render `:29-38`)
- Test: `tests/Feature/Alertas/BannerTest.php`, `tests/Feature/Navigation/QueueItemTest.php`

**Interfaces:**
- Produces: `Banner::onTicketUpdated(): void`, `#[Locked] public int $breached`; `QueueItem::onTicketUpdated(): void`, `#[Locked] public array $counts` (`array{waiting:int, breached:int}`).

- [ ] **Step 1 (RED):** testes novos:
  - `BannerTest::test_ticket_updated_que_nao_muda_o_numero_nao_redesenha`: 1 ticket estourado visível; `Livewire::test(Banner::class)->assertSee('SLA estourado: 1')`; `dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999])` → sem `html`.
  - `BannerTest::test_ticket_updated_que_muda_o_numero_redesenha`: estoura um segundo ticket depois do mount → evento → `html` presente e `assertSee('SLA estourado: 2')`.
  - `BannerTest::test_alerts_refresh_e_channel_status_redesenham_com_o_numero_igual`: `dispatch('alerts-refresh')` e `dispatch('echo-private:inbox,.channel.status', ['channel_id' => $canal->id, 'status' => 'WORKING'])` → `html` presente.
  - `BannerTest::test_canal_que_cai_aparece_pelo_channel_status_com_o_numero_igual`: canal ativo com `down_since` e `down_alerted_at` preenchidos e status `STARTING` depois do mount; `dispatch('echo-private:inbox,.channel.status', ['channel_id' => $canal->id, 'status' => 'STARTING'])` → `html` presente e a faixa `data-alert=\"connection-down\"` aparece (o `ChannelAlerts::confirmDown` despacha `ChannelStatusChanged` ao fim da tolerância, então a faixa não depende do `ticket.updated`).
  - `BannerTest::test_refresh_completo_regrava_o_numero_guardado`: estoura depois do mount, `call('$refresh')` mostra 1; um `ticket.updated` seguinte sem mudança → sem `html`.
  - `QueueItemTest::test_ticket_updated_que_nao_muda_as_contagens_nao_redesenha`, `::test_ticket_updated_que_muda_as_contagens_redesenha` (`assertSeeHtml('data-test="sla-badge"')`), `::test_realtime_reconnected_e_alerts_refresh_redesenham_mesmo_sem_mudar`, `::test_ticket_updated_que_nao_muda_preserva_o_item_ativo` (com `['current' => true]`, depois de uma mudança o HTML ainda traz `data-current="`).
- [ ] **Step 2:** rodar e ver falhar (hoje todo evento traz `html`).
- [ ] **Step 3:** `Banner`: a chave `echo-private:inbox,.ticket.updated` passa a `'onTicketUpdated'` (as outras seguem `$refresh`/`onChannelStatus`); `onTicketUpdated` conta (`AlertRecipients::breachedFor($user)->count()`, num privado `breachedCount(): int`) e dá `skipRender()` se igual a `$this->breached`, senão grava; o `render()` regrava `$this->breached` e o passa à view. `QueueItem`: o mesmo com `SidebarState::counts($user)` num privado `currentCounts(): array` e `$counts` comparado com `===`. Se o `dispatch` do teste não alcançar um ouvinte que só existe em `getListeners()`, mover só essa chave para `#[On('echo-private:inbox,.ticket.updated')]` no método.
- [ ] **Step 4 (GREEN):** os novos e os arquivos inteiros passam, mais `tests/Feature/Alertas/DismissibleBannersTest.php`.
- [ ] **Step 5:** commit `perf: faixa e selo da Fila só redesenham quando o número muda`.

### Task 2: ficha completa e Histórico ignoram `ticket.updated` que não é deles

**Files:**
- Modify: `app/Livewire/Contacts/ContactCard.php` (`refresh` `:219-236`)
- Modify: `app/Livewire/History/Index.php` (`refresh` `:117-121`, `render` `:123-153`)
- Test: `tests/Feature/Livewire/ContactCardCompactTest.php`, `tests/Feature/History/HistoryLiveTest.php`

**Interfaces:**
- Produces: `ContactCard::getListeners(): array` (só o compacto ouve `ticket.updated`); `History\Index::refresh(array $payload = []): void`; `History\Index::results(): Builder` privado (a query do `HistorySearch` com os filtros da tela, sem `with`/paginação), usado pelo `render()` e pela Task 3.

- [ ] **Step 1 (RED):**
  - `ContactCardCompactTest::test_ficha_completa_nao_ouve_ticket_updated_mas_o_compacto_ouve`: `assertNotContains('echo-private:inbox,.ticket.updated', $full->effects['listeners'] ?? [])` e `assertContains('echo-private:inbox,.ticket.updated', $compact->effects['listeners'])`, lidos logo depois do mount; as duas fichas seguem com `echo-private:inbox,.contact.updated` e `realtime-reconnected`.
  - `HistoryLiveTest::test_ticket_aberto_nao_redesenha_o_historico` (ticket AGUARDANDO → sem `html`), `::test_ticket_encerrado_fora_do_filtro_nao_redesenha` (`set('q', 'Maria')`, encerrado de "Joao" → sem `html`; de "Maria" → aparece), `::test_ticket_aberto_na_conversa_mostrada_redesenha` (`call('select', $id)` e evento com esse id → `html`), `::test_ticket_id_invalido_nao_redesenha` (`'abc'` → sem `html`, sem exceção).
- [ ] **Step 2:** ver falhar.
- [ ] **Step 3:** `ContactCard`: tirar o `#[On('echo-private:inbox,.ticket.updated')]` de `refresh()` (fica o de `realtime-reconnected`) e `getListeners()` devolve `['echo-private:inbox,.ticket.updated' => 'refresh']` só quando `$this->compact`. `History\Index`: `refresh` recebe o payload, relê sem `ticket_id`, e dá `skipRender()` se o id é inválido ou se não é o `ticketId` aberto e não está em `results()->whereKey($id)`. O `#[On('echo-private:inbox,.contact.updated')]` continua em `refresh` nesta tarefa (sem `ticket_id`, relê como hoje); a Task 3 o move.
- [ ] **Step 4 (GREEN):** os novos e os arquivos `ContactCardCompactTest`, `ContactCardTest`, `HistoryLiveTest` inteiros.
- [ ] **Step 5:** commit `perf: ficha completa e Histórico ignoram evento de outro ticket`.

### Task 3: `contact.updated` só redesenha Fila, Histórico e Contatos com o contato na tela

**Files:**
- Modify: `app/Livewire/Inbox/Inbox.php` (`refresh` `:294-305`)
- Modify: `app/Livewire/History/Index.php`
- Modify: `app/Livewire/Contacts/Index.php` (`refresh` `:108-112`, `render` `:114-129`)
- Modify: `docs/superpowers/menores-pendentes.md` (tira o item "Fila, Histórico e Contatos re-renderizam em todo `contact.updated`")
- Test: `tests/Feature/Livewire/ContactLiveTest.php`, `tests/Feature/History/HistoryLiveTest.php`, `tests/Feature/Contacts/ContactsLiveTest.php`

**Interfaces:**
- Consumes: `History\Index::results()` (Task 2).
- Produces: `contactUpdated(array $payload = []): void` com `#[On('echo-private:inbox,.contact.updated')]` nos três componentes; `Contacts\Index::contacts(): Builder` privado (a query da lista sem paginação).

- [ ] **Step 1 (RED):** `ContactLiveTest::test_fila_ignora_contact_updated_de_contato_sem_ticket_visivel`, `::test_fila_ignora_contact_updated_de_ticket_de_setor_que_o_usuario_nao_ve`; `HistoryLiveTest::test_contact_updated_de_contato_sem_ticket_encerrado_nao_redesenha` (e o do contato com encerrado redesenha); `ContactsLiveTest::test_contact_updated_de_contato_fora_da_busca_nao_redesenha` (`set('search', 'Zeca')`, contato "Ana" → sem `html`; "Zeca Novo" → aparece), `::test_contact_updated_do_contato_da_gaveta_redesenha_mesmo_fora_do_filtro`.
- [ ] **Step 2:** ver falhar.
- [ ] **Step 3:** em cada tela, o `contact.updated` sai do `refresh()` e vai para `contactUpdated`, que dá `skipRender()` com id inválido ou contato fora da tela: Fila = `Ticket::query()->visibleTo($this->user())->where('contact_id', $id)->exists()`; Histórico = `results()->where('contact_id', $id)->exists()`; Contatos = `$id === $this->selectedId || contacts()->whereKey($id)->exists()`. `contact-saved` e os demais eventos do `refresh` da Fila não mudam.
- [ ] **Step 4 (GREEN):** os novos e `ContactLiveTest`, `HistoryLiveTest`, `ContactsLiveTest`, `ContactUpdatedTest` inteiros (os de "aparece" continuam verdes).
- [ ] **Step 5:** commit `perf: contact.updated só redesenha a tela que mostra o contato`.

### Task 4: etiqueta renomeada ou apagada atualiza as telas abertas (menor 7b)

**Files:**
- Create: `app/Events/TagsChanged.php` (molde: `app/Events/ContactUpdated.php`; `broadcastAs` `tags.changed`, canal `PrivateChannel('inbox')`, fila `realtime`, `ShouldDispatchAfterCommit`, `broadcastWith` `[]`)
- Modify: `app/Livewire/Settings/Tags.php` (`save` `:53-80`, `delete` `:85-90`)
- Modify: `app/Livewire/Inbox/TicketTags.php`, `app/Livewire/Contacts/ContactCard.php`, `app/Livewire/Inbox/Inbox.php`, `app/Livewire/History/Index.php`, `app/Livewire/Contacts/Index.php` (ouvintes)
- Modify: `docs/superpowers/menores-pendentes.md` (tira o item "Task 7b")
- Test: `tests/Feature/Livewire/TagsTest.php`, `tests/Feature/Livewire/TicketTagsTest.php`, `tests/Feature/Livewire/ContactCardTagsTest.php`, `tests/Feature/Livewire/ContactLiveTest.php`

**Interfaces:**
- Produces: evento Echo `echo-private:inbox,.tags.changed` sem payload; `ContactCard::tagsChanged(): void`.

- [ ] **Step 1 (RED):** `TagsTest::test_renomear_etiqueta_avisa_as_telas` e `::test_criar_etiqueta_nao_avisa_e_apagar_avisa` (`Event::fake([TagsChanged::class])`); `TicketTagsTest::test_etiqueta_renomeada_por_fora_aparece_com_o_evento`, `::test_etiqueta_apagada_por_fora_some_com_o_evento`, `::test_ticket_encerrado_por_fora_tira_a_edicao` (confirmação: este deve passar já no RED); `ContactCardTagsTest::test_etiqueta_do_contato_renomeada_aparece_com_o_evento` (compacto e completo; com `toggleEdit()` ativo → sem `html`); `ContactLiveTest::test_fila_rele_a_etiqueta_renomeada_pelo_websocket`.
- [ ] **Step 2:** ver falhar (os de evento; o do encerrado passa).
- [ ] **Step 3:** `Tags::save` despacha `TagsChanged` quando a etiqueta já existia e `name` ou `color` mudou; `delete` despacha quando o `delete()` apagou alguma linha. Ouvintes: `#[On('echo-private:inbox,.tags.changed')]` empilhado no `refresh` de `TicketTags`, `Inbox`, `History\Index` e `Contacts\Index` (relê sem filtro); no `ContactCard`, método próprio `tagsChanged()` que só dá `skipRender()` em edição.
- [ ] **Step 4 (GREEN):** os novos e os arquivos inteiros.
- [ ] **Step 5:** commit `feat: etiqueta renomeada ou apagada atualiza as telas abertas`.

### Task 5: presença sem relógio inútil (T4) e cards sem canal de presença (T7)

**Files:**
- Modify: `resources/js/presence-state.js` (`createPresence`, `:47-69`)
- Modify: `resources/js/ticket-presence.js` (`tick` `:166-175`, entry `:42`)
- Modify: `resources/views/livewire/inbox/queue-card.blade.php` (apaga `:10-19`)
- Modify: `DESIGN.md` (`:515-517`, o card não assina mais o canal da conversa)
- Modify: `docs/superpowers/menores-pendentes.md` (tira T4 e T7)
- Test: `tests/js/presence-state.test.mjs`, `tests/Feature/Inbox/QueuePresenceMarkupTest.php`

**Interfaces:**
- Produces: `presence.signature(now: number): string` (muda só quando `viewers(now)` ou `typist(now)` mudam).

- [ ] **Step 1 (RED):** node: `signature igual enquanto nada muda e diferente quando o "vendo" vence` (igual em 1000 e 2000; diferente entre `VIEWING_TTL_MS - 1000` e `VIEWING_TTL_MS`), `signature muda quando o "digitando" vence e de digitando para gravando`. PHP: `QueuePresenceMarkupTest::test_card_da_fila_nao_assina_canal_de_presenca` (sem `select`: nenhum `data-presence-viewers=`; com `select`: exatamente 1, o do cabeçalho), substituindo os dois testes que exigiam o marcador no card.
- [ ] **Step 2:** ver falhar.
- [ ] **Step 3:** `signature(now)` = ids de `viewers(now)` + nome e `recording` de `typist(now)`, em texto. No `tick()`, cada entry guarda `sig` e o `version++` só acontece se alguma assinatura mudou (os `bump()` dos eventos ficam como estão). Apagar o bloco do `ticketViewers` do `queue-card`.
- [ ] **Step 4 (GREEN):** `node --test tests/js` e `QueuePresenceMarkupTest`, `PresenceMarkupTest`, `ClaimOnReplyTest`.
- [ ] **Step 5:** commit `perf: presença só redesenha com mudança e cards sem canal de presença`.

### Task 6: tela Equipe lê quem vê pelo canal `team` (T8)

**Files:**
- Modify: `resources/js/presence-state.js` (novo `createTeamViewing`)
- Modify: `resources/js/ticket-presence.js` (`announce` `:128-140`, `notViewing` `:155-164`, `state_change` `:55`)
- Modify: `resources/js/team-presence.js` (store `:9-19`, join `:22-30`, `teamMember.where` `:57-78`; novo `Alpine.data('teamBoard')`)
- Modify: `resources/views/livewire/team/index.blade.php` (`:1-7`: sai o span com `ticketViewers` por conversa; a `<section data-team-board>` ganha `x-data="teamBoard"` e `data-team-tickets` com `@json` de `{id: {protocol, contact}}` das conversas AGUARDANDO/EM_ATENDIMENTO)
- Modify: `app/Livewire/Team/Index.php` (`refresh` `:23-26`: sai o `#[On]` do `ticket.updated`, fica o de `realtime-reconnected`)
- Modify: `DESIGN.md` (`:326-328`), `docs/superpowers/menores-pendentes.md` (tira T8)
- Test: `tests/js/presence-state.test.mjs`, `tests/Feature/Team/TeamPageTest.php`

**Interfaces:**
- Produces: `createTeamViewing(ttl = VIEWING_TTL_MS)` com `viewing(userId, ticketId, tab, now)`, `left(userId, ticketId, tab)`, `leave(userId)`, `clear()`, `where(userId, now) -> number | null` (ticket do aviso mais novo dentro do TTL); whispers no canal `team`: `viewing {ticket, tab}`, `left {ticket, tab}`, `request {}`; a identidade sai sempre do membro do canal, nunca do `data`.

- [ ] **Step 1 (RED):** node: `createTeamViewing: where devolve o ticket do aviso mais novo e some no TTL`, `left da única aba apaga, duas abas mantém, leave apaga tudo, id em texto casa com número`. PHP: `TeamPageTest::test_equipe_nao_assina_canal_por_conversa` (`assertDontSeeHtml('ticketViewers(')` e `data-team-tickets` só com as 2 conversas abertas, sem a pendente nem a encerrada), no lugar de `test_assina_so_conversas_aguardando_e_em_atendimento`; `::test_equipe_nao_ouve_ticket_updated_no_servidor` (`assertNotContains('echo-private:inbox,.ticket.updated', $page->effects['listeners'] ?? [])` e `assertContains('realtime-reconnected', ...)`, lidos depois do mount); `test_contagem_atualiza_com_ticket_updated` passa a usar `call('$refresh')`.
- [ ] **Step 2:** ver falhar.
- [ ] **Step 3:** `announce()`/`notViewing()` também cochicham `viewing`/`left` no canal `team` (try/catch, como o `whisper` atual); em queda do socket o store da Equipe faz `clear()`. `team-presence.js` ouve `viewing`, `left` e `request` (este responde com o reanúncio da conversa aberta) e, no `leaving`, `leave(id)`. O `teamBoard` lê `data-team-tickets` no `init` e de novo depois de cada redesenho do próprio componente: `Livewire.hook('commit', ({ component, succeed }) => { if (component.id === this.$wire.$id) succeed(() => this.$nextTick(() => this.readTickets())); })`, registrado no `init` e com o retorno do `hook` chamado no `destroy`; pede `request` uma vez ao entrar, tem um relógio de 5 s que só incrementa a versão quando algum `where` mudou, e ouve `window.Echo.private('inbox').listen('.ticket.updated', ...)` com freio de 1500 ms chamando `this.$wire.$refresh()` (desligar no `destroy` com `stopListening` do mesmo callback). `teamMember.where` lê do store, sem `querySelectorAll`.
- [ ] **Step 4 (GREEN):** `node --test tests/js`, `TeamPageTest`, `PresenceChannelsTest`.
- [ ] **Step 5:** commit `perf: Equipe lê quem vê pelo canal team, sem um canal por conversa`.

### Task 7: um relógio só para os horários relativos

**Files:**
- Modify: `resources/js/relative-time.js` (`:31-44`)
- Test: `tests/js/relative-time.test.mjs`

**Interfaces:**
- Produces: `export function createClock(ms = 30000, timers = {setInterval, clearInterval})` com `add(fn) -> off()`, `tick()`, `size()`.

- [ ] **Step 1 (RED):** node: `o relógio compartilhado usa um intervalo só para todos` (3 `add` → 1 `setInterval`; `tick()` chama os 3), `o último a sair para o intervalo e o próximo cria outro`, `sair duas vezes não para o intervalo dos outros`.
- [ ] **Step 2:** ver falhar.
- [ ] **Step 3:** `createClock` acima do `alpine:init`, sem tocar `document`/`window` fora do guard; `relativeTime` usa `clock.add` no `init` e o `off` no `destroy`; um `visibilitychange` no módulo chama `clock.tick()` ao voltar à aba. Blade não muda.
- [ ] **Step 4 (GREEN):** `node --test tests/js`, `InboxQueueCardTest`, `RealtimeRefreshTest`.
- [ ] **Step 5:** commit `perf: um relógio compartilhado para os horários relativos`.

### Task 8: alertas sem observar o documento e sem reler tudo ao voltar à aba

**Files:**
- Modify: `resources/js/alerts-rules.js` (novos `nextDismissExpiry`, `RETURN_REFRESH_MS`, `shouldRefreshOnReturn`)
- Modify: `resources/js/alert-dismiss.js` (`:67-96`: sai o `MutationObserver` e o `setInterval`)
- Modify: `resources/js/alerts.js` (`:226-232` observer; `:294-299` volta à aba; fim do `render()` `:193`)
- Modify: `docs/superpowers/menores-pendentes.md` (tira os dois itens da segunda leva: observers e volta à aba)
- Test: `tests/js/alerts-rules.test.mjs`, `tests/Feature/Alertas/BannerTest.php`

**Interfaces:**
- Produces: `nextDismissExpiry(entries, now) -> number | null` (ms até o menor `until` futuro, ignorando vencidos, permanentes, inválidos e `until` além de 2× a regra, como `isDismissed`); `RETURN_REFRESH_MS = 60_000`; `shouldRefreshOnReturn(hiddenAt, now, socketState) -> boolean` (verdadeiro com `hiddenAt` nulo, relógio para trás, 60 s ou mais fora, ou socket definido e diferente de `connected`).

- [ ] **Step 1 (RED):** node: `nextDismissExpiry devolve o menor prazo futuro e ignora vencidos e permanentes` (`[{until: now+5000},{until: now+1000},{until: now-1},{until: null}]` → 1000; nenhum futuro → `null`), `nextDismissExpiry respeita o teto de 2x a regra`; `voltar à aba em menos de 60 s com o socket conectado não relê` (`shouldRefreshOnReturn(1000, 60_999, 'connected') === false`), `depois de 60 s fora relê` (`(1000, 61_000, 'connected') === true`), `socket fora do ar relê` (`unavailable`, `disconnected`, `failed`, `connecting`, `initialized` → true; `undefined` com pouco tempo → false), `sem saber quando saiu ou com relógio para trás relê` (`(null, 5000, 'connected')` e `(9000, 5000, 'connected')` → true). PHP: `BannerTest::test_faixa_mantem_os_atributos_que_o_js_le` (`data-alert="sla-breached"`, `data-dismiss="sla"`, `data-signature="1"`).
- [ ] **Step 2:** ver falhar.
- [ ] **Step 3:** `alert-dismiss.js`: `apply` agendado por `requestAnimationFrame` no gancho `Livewire.hook('commit', ({ succeed, fail }) => { succeed(schedule); fail(schedule); })` (registrado com `window.Livewire ? hook() : addEventListener('livewire:init', hook)`), em `livewire:navigated`, em `visibilitychange` visível, em `storage` e no evento `alerts:rendered`; ao fim de `apply`, um único `setTimeout` para o `nextDismissExpiry`. `alerts.js`: o observer vira o mesmo gancho `commit` → `sync`; o fim do `render()` despacha `alerts:rendered`; a volta à aba guarda `hiddenAt` e só despacha `alerts-refresh`/`realtime-reconnected` com `shouldRefreshOnReturn(hiddenAt, Date.now(), window.Echo?.connector?.pusher?.connection?.state)`.
- [ ] **Step 4 (GREEN):** `node --test tests/js`, `tests/Feature/Alertas`, `npm run build`.
- [ ] **Step 5:** commit `perf: alertas sem observar o documento e sem reler tudo ao voltar à aba`.

### Task 9: medir, conferir na tela e fechar a parte 2 (controladora)

- [ ] Repetir as medidas da Task 0 com a pilha completa (Reverb, worker, scheduler) e CPU 6x, no cenário de 150 conversas (roteiro do Apêndice A de `docs/superpowers/plans/2026-12-04-navegador-leve.md`): respostas sem `html` num `ticket.updated` de outra conversa (faixa, selo, ficha, Histórico), canais de websocket abertos na Fila (meta: o da empresa, o `team` e o da conversa aberta), timers ativos e mutações observadas.
- [ ] `conferente-visual` em 720p, 1080p e 2K: faixa de SLA e de canal caído aparecendo e dispensada voltando no prazo; "quem está vendo" e "digitando" no cabeçalho; Equipe mostrando "em [protocolo]" com duas sessões; horário relativo avançando; etiqueta renomeada em outra aba; console e CSP limpos.
- [ ] Registrar as medidas no ledger; portão 6 (revisor-final) e portão 7.
- [ ] Depois do merge e da rc no staging (pelo botão): correção do WAHA que vai neste PR. Atualizar e conferir que o canal volta a "Conectado" sem abrir Canais (log do WAHA mostra a ordem das entregas).

### Task 10 (pedido do dono, 05/12; executar antes da Task 0): resposta do cliente ao menu do bot fica sem visto

Causa (systematic-debugging): `Presence::before` (`app/Services/Inbox/Presence.php:53`) só chama `markSeen` do bot uma vez por
rodada de `BOT_ROUND_SECONDS` (30 s, chave `presence-seen:{ticket}`, do #67). O cliente que responde o menu em menos de 30 s cai
na mesma rodada e a resposta do bot sai sem visto. Desde o `e3b635b3` o `markSeen` só manda os ids novos (chave `seenKey`), então a
trava da rodada é redundante: sem mensagem nova do cliente, nenhuma requisição sai.

**Files:**
- Modify: `app/Services/Inbox/Presence.php` (`before` `:45-60`; constante `BOT_ROUND_SECONDS` `:26-27` some)
- Test: `tests/Feature/Inbox/PresenceSendTest.php`

- [ ] **Step 1 (RED):** `PresenceSendTest::test_resposta_do_cliente_ao_menu_ganha_visto_na_mesma_rodada_do_bot`: com `IN1`, `botSays('Escolha uma opção')`; cria `Message` do cliente `IN2` no ticket; `botSays('Certo')` → dois `sendSeen`, o segundo com `messageIds` exatamente `['false_'.self::PEER.'_IN2']`. `test_bot_em_lote_manda_visto_so_na_primeira` continua verde (sem mensagem nova, sem requisição).
- [ ] **Step 2:** ver falhar (só um `sendSeen`).
- [ ] **Step 3:** `before` chama `markSeen` sempre (com `BOT_SEEN_TIMEOUT_SECONDS` para o bot, como hoje); sai a chave `presence-seen:` e a constante.
- [ ] **Step 4 (GREEN):** `PresenceSendTest`, `MarkTicketSeenTest`, `SendMediaTest` e `tests/Feature/Bot` inteiros.
- [ ] **Step 5:** commit `fix: resposta do cliente ao menu do bot recebe o visto`.
- [ ] Staging, depois da rc: responder o menu da automação em menos de 30 s e ver os dois tiques azuis.

### Task 1b (achado na revisão, 05/12; executar antes da Task 3): `skipRender` de um evento não apaga o redesenho de outro na mesma requisição

Causa: o Livewire 4 junta vários eventos do mesmo componente num commit (várias `calls`). O `#[Renderless]` só pula quando todas as
chamadas pedem (`HandleComponents::shouldSkipRenderAfterCalls`, `vendor/livewire/livewire/src/Mechanisms/HandleComponents/HandleComponents.php:615`),
mas um `skipRender()` chamado dentro do método grava `skipRender` no `store` do componente para a requisição inteira. Com dois
`ticket.updated` agrupados, o que não é do componente apaga o redesenho do que é (TicketTags, ContactCard, Histórico, faixa, selo
e os `contactUpdated` da Task 3).

**Files:**
- Create: `app/Livewire/Hooks/RenderIfAnyCallRenders.php` (um `Livewire\ComponentHook`)
- Modify: `app/Providers/AppServiceProvider.php` (`Livewire::componentHook(RenderIfAnyCallRenders::class)` no `boot`)
- Modify: `app/Livewire/Alerts/Banner.php`, `app/Livewire/Navigation/QueueItem.php` (sai a guarda `! $this->counted &&` do `skipRender`; o `counted` fica só para o `render()` não contar de novo)
- Test: `tests/Feature/Livewire/RenderIfAnyCallRendersTest.php` (novo)

**Interfaces:**
- Produces: regra global "a requisição redesenha se qualquer chamada não pediu `skipRender()`", a mesma do `#[Renderless]`.

- [ ] **Step 1 (RED):** com `Livewire::test(...)->update(calls: [...])` (o `Testable` aceita várias calls num commit), dois `__dispatch` na mesma requisição:
  - `test_evento_de_outro_ticket_antes_do_proprio_ainda_redesenha` (TicketTags: `ticket.updated` de outro ticket e depois do próprio → `html` presente; na ordem inversa também);
  - `test_dois_eventos_que_nao_sao_do_componente_continuam_sem_redesenhar` (dois de outro ticket → sem `html`);
  - `test_faixa_com_evento_sem_mudanca_antes_da_mudanca_redesenha` (Banner: primeiro sem mudança, depois o que muda o número → `html` e o número novo).
- [ ] **Step 2:** ver falhar.
- [ ] **Step 3:** o gancho, no `call`: antes do método guarda e tira o `skipRender` do `store` (`\Livewire\store($this->component)`, chaves `skipRender` e `unset`, `vendor/livewire/livewire/src/Mechanisms/DataStore.php`); depois do método, se o método não pediu `skipRender`, marca a requisição como "redesenha" (chave própria no `store`); ao fim de cada chamada, se a requisição já foi marcada, `skipRender` fica desligado, senão volta o pedido anterior ou o novo. Comentário de uma linha com o porquê.
- [ ] **Step 4 (GREEN):** os novos, `tests/Feature/Alertas`, `tests/Feature/Navigation`, `tests/Feature/Livewire`, `tests/Feature/History`, `tests/Feature/Inbox`.
- [ ] **Step 5:** commit `fix: evento ignorado não apaga o redesenho de outro na mesma requisição`.

### Task 11 (menores decididos pelo dono em 05/12; depois da Task 3): visto do bot sem consulta, Histórico sem silêncio do PHPMD, guarda do gancho

Decisões do dono (AskUserQuestion, 05/12): marca no cache para o visto do bot; consulta filtrada do Histórico no `HistorySearch`;
teste-guarda para `#[Json]`/island. A lista de ouvintes uma vez por requisição é correção direta.

**Files:**
- Modify: `app/Services/Inbox/Presence.php` (`markSeen`), e o ponto que grava a mensagem de entrada (`app/Services/Inbox/InboundRow.php` ou `StoreInbound.php`)
- Modify: `app/Services/Inbox/HistorySearch.php`, `app/Livewire/History/Index.php`
- Modify: `app/Livewire/Hooks/RenderIfAnyCallRenders.php`
- Test: `tests/Feature/Inbox/PresenceSendTest.php`, `tests/Feature/History/HistorySearchTest.php`, `tests/Feature/History/*` do `refresh`/`contactUpdated`, `tests/Feature/Livewire/RenderIfAnyCallRendersTest.php`

- [ ] **Step 1 (visto do bot, RED):**
  - Toda mensagem de entrada do cliente com `wa_message_id`, em qualquer caminho (webhook, recuperação, importação), grava no cache `presence-last-in:{ticket_id}` o id da mensagem. A validade é a mesma do `presence-seen-upto` (1 dia).
  - O `markSeen` só consulta o banco quando essa marca falta ou é maior que o `presence-seen-upto`. Marca ausente (cache limpo ou expirado) consulta como hoje.
  - Testes (contar consultas com `DB::listen` ou `DB::enableQueryLog`):
    - `test_bot_sem_mensagem_nova_do_cliente_nao_consulta_mensagens`: depois de um visto, a segunda mensagem do bot não faz `select` em `messages` e não chama `sendSeen`;
    - `test_mensagem_nova_do_cliente_entre_duas_do_bot_recebe_visto`: o caso do menu continua com visto;
    - `test_sem_marca_no_cache_consulta_como_antes`.
- [ ] **Step 2 (Histórico sem `@SuppressWarnings`, RED onde couber):**
  - A montagem da consulta filtrada sai do `History\Index` para o `HistorySearch`, que passa a responder também se um ticket está no resultado e se um contato tem ticket no resultado.
  - O `Index` deixa de importar `Illuminate\Database\Eloquent\Builder`, e o `@SuppressWarnings("PHPMD.CouplingBetweenObjects")` sai. O `vendor/bin/phpmd analyze app/Livewire/History/Index.php --format text --ruleset phpmd.xml` passa sem ele.
  - Formato livre, mas os chamadores atuais de `HistorySearch::query(...)` e o `HistorySearchTest` continuam valendo. Testes no `HistorySearchTest` para os dois métodos novos. Os testes do `refresh`/`contactUpdated` do Histórico seguem verdes.
- [ ] **Step 3 (ouvintes uma vez por requisição):**
  - No gancho, `SupportEvents::getListenerEventNames($component)` é guardado no `store` do componente na primeira chamada `__dispatch` e reaproveitado nas seguintes.
  - Teste: um componente de teste com `getListeners()` que conta as chamadas recebe três `__dispatch` num commit (`update(calls: [...])`). O gancho chama a lista uma vez só: o contador do teste desconta as chamadas que o próprio Livewire faz, ou se mede a diferença com e sem o gancho.
- [ ] **Step 4 (guarda do gancho):**
  - `test_app_nao_usa_json_nem_island_sem_ajustar_o_gancho` varre `app/` atrás de `Livewire\Attributes\Json` e `resources/views` atrás de `@island`. A mensagem de falha aponta `app/Livewire/Hooks/RenderIfAnyCallRenders.php` e o porquê: os `on('call')` desses recursos rodam antes do gancho.
- [ ] **Step 5 (GREEN):**
  - Os testes novos, `tests/Feature/Inbox`, `tests/Feature/History`, `tests/Feature/Livewire`.
  - Pint, PHPStan, e PHPMD nos arquivos de `app/` tocados.
- [ ] **Step 6:** um commit por step (`perf: visto do bot só consulta quando o cliente mandou mensagem nova`, `refactor: consulta filtrada do Histórico no HistorySearch`, `perf: gancho de redesenho lê os ouvintes uma vez por requisição`, `test: guarda do gancho para Json e island`).

### Task 12 (decisão do dono, 05/12): o bot e a fusão de contatos respeitam o limite de 20 etiquetas do contato

Pergunta ao dono: hoje só a tela respeita `ContactTags::MAX_TAGS` (20). Resposta: "Os dois respeitam": o bot e a fusão param em 20,
e na fusão as que sobram são descartadas (as mais antigas ficam).

**Files:**
- Modify: `app/Services/Bot/Effects/LiveTags.php` (`tag`, escopo contato)
- Modify: `app/Services/Inbox/MergeLidContact.php` (`__invoke`, a linha do `syncWithoutDetaching`)
- Modify: `app/Actions/Contacts/ContactTags.php`, se a regra do limite for reaproveitada dali
- Test: `tests/Feature/Bot/LiveEffectsTest.php`, o teste da fusão (`MergeLidContact`, em `tests/Feature/Inbox`)

- [ ] **Step 1 (RED):**
  - `test_bot_nao_aplica_a_vigesima_primeira_etiqueta_do_contato`: contato com 20 etiquetas; o bloco Etiquetar com uma etiqueta de contato nova não a aplica, e o fluxo segue sem exceção.
  - `test_fusao_para_em_vinte_etiquetas`: contato do telefone com 15 etiquetas e o do lid com 10 diferentes. O resultado tem 20: as 15 do telefone e as 5 de menor id do lid. Os pivôs não têm data, por isso "mais antigas" é a de menor id.
  - O caso do ticket (escopo conversa) do bot não muda.
- [ ] **Step 2:** ver falhar.
- [ ] **Step 3:**
  - O bot aplica a etiqueta de contato pelo `ContactTags::add`, que tem trava, releitura, limite e aviso às telas. O resultado `LIMIT` vira um aviso no log (`Log::info`, com o ticket e a etiqueta). Etiqueta de conversa continua no `syncWithoutDetaching` do ticket.
  - Na fusão, entram as do lid que faltam, por id crescente, até completar 20. O comentário diz que o excedente é descartado por decisão do dono.
- [ ] **Step 4 (GREEN):** os novos; `--parallel` em `tests/Feature/Bot` e `tests/Feature/Inbox`.
- [ ] **Step 5:** commit `fix: bot e fusão de contatos respeitam o limite de 20 etiquetas`.
