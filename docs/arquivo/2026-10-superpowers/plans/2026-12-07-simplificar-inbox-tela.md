# Simplificar a Inbox 1d (Blade e JS da conversa e da Fila) — plano

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** corrigir os bugs aprovados da tela da Inbox e simplificar o Blade e o JS da conversa e da Fila sem mudar o resto do observável.

**Architecture:** cada achado da spec vira uma tarefa (ou um grupo no mesmo arquivo). A lógica de apresentação sobe do Blade para o PHP
que já monta a bolha (`MessageView`, `TranscriptTimeline`, `HistoryTicketView`); o JS ganha só o que o achado pede.

**Tech Stack:** Laravel 13, Livewire 4.4, Alpine (build CSP), Flux 2.13, Tailwind 4, `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-07-simplificar-inbox-tela-design.md` (IDs dos achados: JC-1, JF1, F1…).

## Global Constraints

- Mesmo HTML, eventos, payload do Livewire, HTTP e banco fora das tarefas marcadas "muda comportamento: sim".
- Nunca afrouxar phpstan, phpmd, pint, CI; nada de `@phpstan-ignore`/`@SuppressWarnings`. PHPMD: acoplamento ≤ 13, complexidade de método ≤ 10, de classe ≤ 50.
- Alpine no build CSP: toda expressão de atributo passa em `tests/Unit/AlpineCspSubsetTest.php` (uma instrução por `x-on`; método vai para o JS).
- Ao mudar método, propriedade pública ou evento: buscar `wire:click`, `wire:model`, `$wire.`, `@this`, `dispatch` em `resources/views` e `resources/js`.
- Preservar comentários de porquê; apagar só o que ficou falso.
- Textos exatos: "Você já assumiu esta conversa." e "Este ticket já foi encerrado por outra pessoa." (o `ALREADY_CLOSED` que já existe);
  `alt` "Imagem enviada", "Imagem recebida", "Figurinha enviada", "Figurinha recebida"; `aria-label="Imagem"` na prévia da foto.
- Um commit por tarefa, em português, com o prefixo dado na tarefa e o rodapé `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Correção que muda o descrito no `DESIGN.md` o atualiza no mesmo commit; item de `docs/superpowers/menores-pendentes.md` corrigido sai no mesmo commit.
- Testes PHP: `php artisan test --filter=<Classe>` com o Postgres de teste do `CLAUDE.md`; testes afetados:
  `git status --porcelain | cut -c4- | codegraph affected --stdin -d 2 --quiet | xargs -r php artisan test`. JS: `node --test tests/js/<arquivo>`.
- Nada de `travel()` em teste que dependa de TTL (a suíte do portão 7 roda com Redis).
- Ambiente: o `pg-test` e o `redis-test` foram removidos no fim da 1c; o controlador os recria e migra (comandos do `CLAUDE.md`) antes da Tarefa 2.

## Review Focus

1. Tema escuro: a barra do cartão aberto (`accent` = branco no escuro) aparece e não some contra o fundo `muted` (Tarefa 5, conferência visual).
2. "Digitando…" velho: a mensagem do cliente apaga o aviso no navegador, mas hoje **não** apaga a chave no Redis (`ClientPresence::clear` só roda no `paused` do WAHA). Com a Fila lendo o Redis em todo redesenho, o redesenho do `message.created` traria o "digitando…" de volta por até 25 s. A Tarefa 2 apaga a chave ao gravar a mensagem de entrada, com RED próprio.
3. Mensagem nova chegando embaixo durante o "Ver anteriores": a vista volta ao `scrollTop` guardado; aceitável e comentado como `shortcut:` (Tarefa 1).
4. Conversa sem mensagem no Histórico e no Inbox: o estado vazio continua centrado depois do BC3 e do BC9 (Tarefas 11 e 12, teste de render + conferência visual).
5. Prévia da foto fechada por Esc, clique fora e X: o foco volta ao botão da foto nos três caminhos (Tarefa 10, teste JS do `close`).

---

### Task 1: O "Ver anteriores" segura a vista (JC-1) — `fix:`, muda comportamento: sim

**Files:** Modify `resources/js/load-older.js`; Test `tests/js/load-older.test.mjs`; Modify `docs/superpowers/menores-pendentes.md` (item da conferência visual da 1c, `load-older.js`).

**Interfaces:** nenhuma nova; `loadOlder.run()` continua `async`.

- [ ] **Step 1: Teste RED** `test('a página antiga entra sem mover a vista quando a ancoragem religaria antes do layout')` em `load-older.test.mjs`, com navegador falso no próprio teste: `requestAnimationFrame` empilha numa fila; `frame()` roda a fila e depois `layout()`; `list` tem `style.overflowAnchor` e `scrollTop` por getter/setter que chamam `layout()` antes de ler ou gravar; `layout()`, se há mutação pendente, a limpa e, se `overflowAnchor !== 'none'`, faz `top -= 3227`; `$wire.loadOlder = async () => { pending = true; }`. Com `top = -2846`: `await component.run(); frame();` então `assert.equal(list.scrollTop, -2846)` e `assert.equal(list.style.overflowAnchor, '')`. Segundo caso: promessa rejeitada → `scrollTop` intacto e ancoragem religada. Os testes existentes do arquivo seguem.
- [ ] **Step 2:** `node --test tests/js/load-older.test.mjs` → o novo FALHA (`-6073 !== -2846`).
- [ ] **Step 3:** Em `run()`, guardar `const kept = list?.scrollTop` antes de pôr `none` e, logo depois do `await this.$wire.loadOlder()` (dentro do `try`), repor `list.scrollTop = kept` quando há `list`. Corrigir o comentário "Um quadro depois do morph" (o rAF roda antes do primeiro layout pós-morph; a reposição força esse layout ainda com `none`). Comentário `shortcut:` com o limite: rolar ou chegar mensagem durante a requisição puxa a vista de volta ao ponto guardado.
- [ ] **Step 4:** `node --test tests/js/load-older.test.mjs` → PASS.
- [ ] **Step 5:** Tirar o item do salto de `menores-pendentes.md`; commit `fix: o "Ver anteriores" segura a vista no lugar da leitura`.

Verificação no navegador logo depois desta tarefa, antes da Tarefa 2 (é o único achado Alto, e o teste falso codifica uma teoria): o controlador sobe o servidor local e mede (ticket longo do seed, vista no topo, mouse, Enter e `.click()`; a bolha de referência não se move além do separador de dia). Se a reposição não segurar, a variante é forçar o layout (`void list.scrollHeight`) depois do `await`, como nova rodada desta tarefa.

### Task 2: O cartão novo mostra "digitando…" (JF1) — `fix:`, muda comportamento: sim

**Files:** Modify `app/Services/Inbox/ClientPresence.php` (novo `forget`), o ponto onde a mensagem de entrada é gravada (o mesmo que chama `LastInboundMark::note`), `app/Services/Inbox/TicketQueueQuery.php` (`queue`, parâmetro `$withPresence` e docblock), `app/Livewire/Inbox/Queue.php:294`, `resources/js/ticket-details.js` (`queuePresence`), `resources/js/client-presence.js` (`seed`); Test `tests/Feature/Livewire/InboxQueueComponentTest.php`, `tests/js/queue-presence.test.mjs`, `tests/js/client-presence.test.mjs`; Modify `docs/superpowers/menores-pendentes.md` (item "cartão que entra na lista num redesenho").

**Interfaces:** Produces `TicketQueueQuery::queue(User $user, string $tab, ?int $tagId, string $search, QueueSort $sort): array` (sem `$withPresence`; `clientPresence` sempre lido). `ClientPresence::forget(int $ticketId): void` apaga a chave sem transmitir (o navegador já apaga pelo `message.created`). `queuePresence` ganha `destroy()`.

- [ ] **Step 1: Testes RED.**
  - PHP, antes de tudo: `test_mensagem_do_cliente_apaga_a_presenca_guardada` em `tests/Feature/Inbox/ClientPresenceTest.php`: `client-presence:{id}` = `digitando` no cache, a mensagem de entrada do ticket é gravada pelo caminho real da ingestão, e a chave some; nenhum `ClientPresenceChanged` é despachado.
  - PHP: inverter `test_redesenho_pelo_livewire_nao_le_a_presenca` para `test_redesenho_pelo_livewire_le_a_presenca`: com `client-presence:{Beto}` = `digitando` no cache, `call('refresh')` vê `Beto Novo` e `assertSeeHtml('&quot;'.$beto->id.'&quot;:&quot;digitando&quot;')` (o JSON escapado no atributo; conferir a forma exata no HTML).
  - `client-presence.test.mjs`: `test('seed não sobrescreve o estado que o store já tem')`: `set(1,'digitando'); seed({1:'gravando', 2:'digitando'}, 25)` → `label(1) === 'digitando…'`, `label(2) === 'digitando…'`. E `test('seed depois de parou só traz o que o servidor mandou')`: `set(1,'digitando'); set(1,'parou'); seed({}, 25)` → `label(1) === ''`.
  - `queue-presence.test.mjs`: `MutationObserver` falso global que guarda o callback, as opções e conta `disconnect`; mudar `$el.dataset.clientPresence` para `'{"9":"gravando"}'`, disparar o callback → `seeded` contém `[{ 9: 'gravando' }, ttl]`; `observe` chamado com `{ attributes: true, attributeFilter: ['data-client-presence'] }`; `root.destroy()` → `disconnect` uma vez.
- [ ] **Step 2:** rodar os três → FALHAM.
- [ ] **Step 3:** Servidor: `ClientPresence::forget` chamado onde a mensagem de entrada é gravada (junto do `LastInboundMark::note`, melhor esforço como ele); tirar o `withPresence` (sempre `states()`), e o argumento em `Queue::read`; apagar o import de `Livewire` se ficar sem uso. JS: `queuePresence.init` cria o observer do atributo (padrão de `tag-picker.js:34`) que chama o mesmo `seed`; `destroy()` o desliga; `seed` só chama `set` para id ausente em `states` (o `ttlMs` continua atualizado).
- [ ] **Step 4:** os três PASS; `php artisan test --filter=InboxQueue` e `QueueRenderCountTest` verdes (a contagem de consultas não muda: presença é Redis, não banco; se o teste de contagem conta Redis, ajustar só com o número novo justificado no ledger).
- [ ] **Step 5:** Tirar o item de `menores-pendentes.md`; commit `fix: o cartão que entra na Fila com o cliente digitando mostra o "digitando…"`.

### Task 3: Avisos do Assumir em aba desatualizada (C-A) — `fix:`, muda comportamento: sim

**Files:** Modify `app/Livewire/Inbox/Inbox.php` (`claim`), `app/Services/Inbox/ReplyClaim.php` (`lost`, `claim`); Test `tests/Feature/Livewire/` o arquivo que já testa o `claim` do Inbox (o mesmo do teste "Assumir negado em encerrado" da 1c, commit `d2f5c32a`); Modify `docs/superpowers/menores-pendentes.md` (item `Inbox.php:126 (claim)`), `DESIGN.md` onde descreve o aviso do Assumir.

**Interfaces:** Produces `ReplyClaim::lost(User $user, Ticket $ticket): string`; `ReplyClaim::claim` passa o `$user` adiante. O `claimedToSend` (`ComposesMessages`) só chama `claim`.

- [ ] **Step 1: Testes RED:** `test_assumir_em_ticket_ja_encerrado_mostra_o_aviso_de_encerrado` → `assertSet('notice', 'Este ticket já foi encerrado por outra pessoa.')`; `test_assumir_em_ticket_que_ja_e_seu_mostra_que_voce_ja_assumiu` (ticket em atendimento com `assigned_user_id` = o usuário, componente montado antes) → `assertSet('notice', 'Você já assumiu esta conversa.')`; o teste de "outra pessoa ficou" continua com "<primeiro nome> assumiu esta conversa antes de você.". Nenhum deles despacha `queue-reveal`.
- [ ] **Step 2:** rodar → FALHAM.
- [ ] **Step 3:** No `claim` do `Inbox`, antes da policy: `if ($this->closedNotice($ticket)) return;`. No `lost`, `assigned_user_id === $user->id` → "Você já assumiu esta conversa.".
- [ ] **Step 4:** PASS; rodar também os testes do envio que assume (`--filter=Claim` e `--filter=Compose`).
- [ ] **Step 5:** commit `fix: o Assumir em aba velha diz quando o ticket já é seu ou já foi encerrado`.

### Task 4: Canal pré-escolhido sem empate (F6) — `fix:`, muda comportamento: sim (só no empate)

**Files:** Modify `app/Services/Inbox/NewConversationChoices.php` (`defaults`); Test `tests/Feature/Livewire/NewConversationModalTest.php`; Modify `docs/superpowers/menores-pendentes.md` (item `NewConversationChoices.php:50`).

- [ ] **Step 1:** `test_empate_de_abertura_pre_escolhe_o_canal_do_ticket_mais_novo`: dois canais conectados; dois tickets abertos do mesmo contato com `opened_at` = `now()->startOfSecond()`, o de maior `id` no canal B; `->call('pick', $contact->id)->assertSet('channelId', $canalB->id)`.
- [ ] **Step 2:** rodar 3 vezes. Se ficar verde nas 3, registrar no ledger "nasceu verde por desenho: a ordem depende do plano do Postgres" e seguir.
- [ ] **Step 3:** `->latest('opened_at')->latest('id')`.
- [ ] **Step 4:** PASS. **Step 5:** commit `fix: a Nova conversa desempata pelo ticket mais novo ao pré-escolher o canal`.

### Task 5: Cartão da Fila: barra do aberto, contraste e o selo sem testid (F1, F2, F5) — `fix:`, muda comportamento: sim (visual)

**Files:** Modify `resources/css/app.css` (regras `.queue-card`), `resources/views/components/unread-badge.blade.php`, `resources/views/livewire/inbox/queue-card.blade.php` só se algum texto `ink-3` não estiver alcançável por seletor; Test `tests/Unit/ThemeTokensTest.php` (ou um teste de CSS vizinho), `tests/Feature/Livewire/InboxQueueCardTest.php`; Modify `DESIGN.md` (cartão aberto e cores do cartão), `docs/superpowers/menores-pendentes.md` (item do hover).

- [ ] **Step 1: Testes RED:** (a) o selo renderiza `data-unread-badge`; (b) leitura de `app.css`: a regra do `aria-current` tem `box-shadow: inset` com `var(--color-accent)`; a regra de hover e a do aberto levam a `--color-ink-2` os textos `ink-3` do cartão (hora, `card-meta`, "Sem mensagens ainda", "+N", `closed-card-time`, `card-protocol`); a regra de sumiço do selo usa `[data-unread-badge]` e não `data-testid`; (c) contraste: `ink-2` sobre `muted` ≥ 4,5 nos dois temas (o par já medido; manter).
- [ ] **Step 2:** rodar → FALHAM.
- [ ] **Step 3:** CSS: barra `box-shadow: inset 3px 0 0 var(--color-accent)` no aberto (largura conferida na Tarefa 15; fundo continua `muted`); o bump de texto num seletor de `:hover` (dentro do `@media (hover: hover)`) e de `[aria-current="true"]` sobre `.queue-card .text-ink-3` e `.queue-time` (vale para o cartão Encerrados, que também é `.queue-card`); selo com `data-unread-badge`, testid mantido.
- [ ] **Step 4:** PASS + `InboxQueueCardTest`, `QueueRenderCountTest`, `ViewConventionsTest`. Antes de escrever o seletor, conferir se as regras `.queue-card` estão fora de `@layer` (senão `.text-ink-3` do utilitário vence qualquer especificidade); a prova de verdade é a cor computada, que o controlador pede ao `conferente-visual` para cada texto cinza do cartão, no hover e no aberto, nos dois temas (Tarefa 15).
- [ ] **Step 5:** commit `fix: o cartão aberto ganha a barra e o texto cinza do cartão passa no contraste`.

### Task 6: A linha do título do cartão num bloco só, e a hora relativa sem estilo (F3, F4, JC-3) — `refactor:`, muda comportamento: não

**Files:** Modify `resources/views/livewire/inbox/queue-card.blade.php`, `resources/js/relative-time.js`; Test `tests/Feature/Livewire/InboxQueueCardTest.php`, `tests/js/relative-time.test.mjs`.

**Interfaces:** Produces `label(iso, now = Date.now())` e o `x-data` da hora sem o argumento de estilo (buscar todos os usos de `relativeTime`/`label` em `resources/views` e `resources/js`).

- [ ] **Step 1: Caracterização antes de mexer:** um teste que guarda o HTML da linha do título do cartão compacto e do normal (com SLA, cadeado, alarme mudo, não lidas, digitando) — os testids na ordem compacta `card-typing`, cadeado, alarme, `card-sla`, `card-time`, `card-unread` — e nasce verde (anotar no ledger). `relative-time.test.mjs`: chamadas passam a `label(iso, now)`.
- [ ] **Step 2:** o teste JS FALHA (assinatura); o PHP passa.
- [ ] **Step 3:** um bloco com o `@if ($compact)` só no que difere; apagar `$hasMeta` e o `@if` repetido; um `Intl.RelativeTimeFormat` `narrow` só, sem o mapa e sem `style`.
- [ ] **Step 4:** os dois PASS, mais `QueueRenderCountTest` e `AlpineCspSubsetTest`.
- [ ] **Step 5:** commit `refactor: a linha do título do cartão num bloco só e a hora relativa sem parâmetro de estilo`.

### Task 7: Ouvinte da Fila no módulo da Fila e o destaque da citação (JC-2, JC-4) — `fix:`, muda comportamento: sim (JC-4, visual mínimo)

**Files:** Modify `resources/js/inbox-panel.js`, `resources/js/open-ticket.js`, `resources/js/quote-jump.js`; Test `tests/js/open-ticket.test.mjs`, novo `tests/js/quote-jump.test.mjs`.

- [ ] **Step 1: RED:** `open-ticket.test.mjs`: ao importar, `window.addEventListener` recebe `queue-revealed`; o handler, num rAF, chama `scrollIntoView({ block: 'nearest' })` no elemento `[wire\\:key="ticket-7"]`. `quote-jump.test.mjs` (fake `document` com `addEventListener` e `getElementById`, `setTimeout` controlado): bolha **sem** `rounded-xl` → depois do timeout a lista de classes volta à original; bolha **com** `rounded-xl` → o timeout não a tira.
- [ ] **Step 2:** FALHAM.
- [ ] **Step 3:** Ruling a registrar: o JC-4 é corrigido sem a conferência prévia no navegador que a spec previa, porque a correção (remover só o que adicionou) não muda nada quando a bolha já tinha a classe; custo se errado: nenhum. Mover as linhas 44-48 de `inbox-panel.js` (com o comentário) para `open-ticket.js`; em `quote-jump.js`, adicionar só as classes que a bolha ainda não tem e o timeout remover exatamente essas.
- [ ] **Step 4:** PASS + `inbox-panel.test.mjs`.
- [ ] **Step 5:** commit `fix: o salto à citação devolve a bolha como estava, e o ouvinte da Fila mora no módulo da Fila`.

### Task 8: O tipo da mídia calculado uma vez (BC2) — `refactor:`, muda comportamento: não

**Files:** Modify `app/Services/Inbox/MessageView.php`, `resources/views/livewire/inbox/media.blade.php`, `resources/views/livewire/inbox/timeline.blade.php` (condição da linha da mídia); Test `tests/Feature/Inbox/MessageViewTest.php`, `tests/Feature/Livewire/InboxMediaTest.php`.

**Interfaces:** Produces `MessageView::$mediaKind` (`string`, docblock com os valores): `none`, `view_once`, `location`, `contact`, `expired`, `pending`, `webp`, `image`, `audio`, `video`, `document` — um por ramo de `media.blade.php`, na mesma ordem de decisão (`expired` = sem arquivo e `media_purged_at`; `pending` = sem arquivo; `webp` = `image/webp` com arquivo). `timeMode` e `document()` passam a decidir a partir dele.

- [ ] **Step 0: Caracterização do `timeMode`, verde antes de mexer:** hoje `visual()` e `audio()` ignoram o `type`, então `view_once`/`location`/`contact` com arquivo e mime de imagem dão `overlay`. Um teste de matriz (type × mime × com/sem arquivo × com/sem corpo) fixa o `timeMode` atual de cada combinação; ele tem de continuar verde depois da tarefa. Se alguma combinação mudar, é Ruling explícito no ledger, não silêncio.
- [ ] **Step 1:** `MessageViewTest`: um caso por valor (fábrica de mensagem para cada tipo) com `assertSame('<valor>', $view->mediaKind)`. FALHA (propriedade não existe).
- [ ] **Step 2:** rodar → FALHA.
- [ ] **Step 3:** calcular `mediaKind` no construtor; `media.blade.php` escolhe o ramo por `$v->mediaKind` (`@switch` ou `@if` sobre ele) mantendo o markup de cada ramo; `timeline.blade.php` testa `$v->mediaKind !== 'none'`; a lista `['view_once','location','contact']` some de `MessageView::document`/`menuOverMedia`/`timeline`. O `$kind` ("Foto", "Vídeo"…) do `view_once` fica.
- [ ] **Step 4:** PASS + `InboxMediaTest`, `TranscriptTimelineTest`, `ContactCardMessageTest`, `HistoryTimelineTest` sem mudança.
- [ ] **Step 5:** commit `refactor: o tipo da mídia da bolha é decidido uma vez no MessageView`.

### Task 9: Cartões de contato com uma consulta por página (BC1) — `refactor:`, muda comportamento: não

**Files:** Modify `app/Services/Inbox/TranscriptTimeline.php` (`build`), `app/Services/Inbox/MessageView.php`, `resources/views/livewire/inbox/contact.blade.php`; Test `tests/Feature/Inbox/TranscriptTimelineTest.php` (ou `ContactCardMessageTest`).

**Interfaces:** Consumes `MessageView::$mediaKind` (Tarefa 8). Produces `SpecialContent::knownWaIds(iterable<string> $bodies): array<string, true>` (uma consulta a `contacts` com os `PhoneFormat::variants` de todos os primeiros telefones; nenhuma se não há corpo), `MessageView::__construct(..., CarbonInterface $now, array $knownWaIds = [])` e `MessageView::$contacts`: `list<array{name: string, initials: string, phones: list<string>, waId: ?string, known: bool}>` (vazia fora de `contact`). `TranscriptTimeline::build` chama `SpecialContent::knownWaIds` com os corpos das mensagens `contact` (mesmo namespace: sem import novo; o `TranscriptTimeline` já está perto do teto de acoplamento 13, não importar `Contact` nem `PhoneFormat` nele).

- [ ] **Step 1:** `test_cartoes_de_contato_da_pagina_fazem_uma_consulta`: três mensagens `contact` (uma de contato cadastrado) → `DB::enableQueryLog` em volta do **render da página** (o componente da conversa, não só o `build`: hoje as consultas estão na view) conta 1 consulta a `contacts` (hoje 3); o HTML mantém "Adicionar aos contatos" só nos dois não cadastrados (o `ContactCardMessageTest` já cobre o resultado). FALHA (3 consultas, hoje na view).
- [ ] **Step 2:** FALHA. **Step 3:** implementar; a view só lê `$v->contacts`. **Step 4:** PASS + `ContactCardMessageTest`, `MessageViewTest`, PHPMD do `MessageView`.
- [ ] **Step 5:** commit `refactor: os cartões de contato da conversa fazem uma consulta por página`.

### Task 10: Mídia acessível: `alt` pela direção e prévia da foto como janela (BC5, BC6) — `fix:`, muda comportamento: sim

**Files:** Modify `resources/views/livewire/inbox/media.blade.php`, `resources/js/photo-preview.js`; Test `tests/Feature/Livewire/InboxMediaTest.php`, novo `tests/js/photo-preview.test.mjs`; Modify `DESIGN.md` se descreve a prévia.

**Interfaces:** `photoPreview` ganha `show()` e `close()` como o `pdfPreview` (refs `opener` e `closer`).

- [ ] **Step 1: RED:** `InboxMediaTest`: foto e figurinha enviadas têm `alt="Imagem enviada"`/`alt="Figurinha enviada"`, recebidas seguem "recebida"; a prévia tem `role="dialog"`, `aria-modal="true"`, `aria-label="Imagem"` e o `data-photo-preview` logo após `<div` (o regex de `InboxMediaTest.php:250`). `photo-preview.test.mjs`: `show()` abre e foca `closer` no `$nextTick`; `close()` fecha e foca `opener`; `escape` com a prévia aberta chama `close`.
- [ ] **Step 2:** FALHAM. **Step 3:** Blade: botão da foto `x-ref="opener"` e `x-on:click="show()"`, X com `x-ref="closer"`, véu e X chamam `close()`; JS espelha o `pdfPreview`. **Step 4:** PASS + `AlpineCspSubsetTest`.
- [ ] **Step 5:** commit `fix: a imagem enviada não é anunciada como recebida e a prévia da foto leva o foco como a do PDF`.

### Task 11: O Histórico monta a conversa no PHP (BC3, BC10) — `refactor:`, muda comportamento: não

**Files:** Modify `app/Services/Inbox/HistoryTicketView.php` (`for`), `resources/views/livewire/inbox/transcript.blade.php` (bloco `@php`), `resources/views/livewire/history/index.blade.php` (o `@include` passa o que o `for` devolve), `resources/views/livewire/inbox/note.blade.php`; Test `tests/Feature/History/HistoryTimelineTest.php`, `tests/Unit/Inbox` ou `tests/Feature/Inbox` do `HistoryTicketView`.

**Interfaces:** Produces em `HistoryTicketView::for` as chaves `conversation` (`list<TimelineRow>`, o `build` de hoje com `readonly: true` e o fuso de exibição) e `quoted` (`array<string, int>`, `wa_message_id => id`) — `timeline` já é o nome do `TicketTimeline` de eventos e não muda. O Blade do Histórico passa `conversation` ao `transcript.blade.php`, que deixa de chamar serviço e perde `$recentIds`.

- [ ] **Step 1: Caracterização:** `HistoryTimelineTest` (ou novo): o HTML da conversa do Histórico para um ticket com mensagens e dias diferentes (separadores, bolhas, citação ancorada) — nasce verde; teste do `for` afirmando as chaves novas → FALHA.
- [ ] **Step 2:** FALHA. **Step 3:** mover a montagem; `note.blade.php` usa `$tz`. O `@include` herda as variáveis do pai: no Histórico `$timeline` é o `TicketTimeline` de eventos e o `$tz` vinha do `@php` que sai, então o `@include` do Histórico passa `conversation`, `quoted` e `tz` explicitamente. **Step 4:** PASS + `TranscriptTimelineTest`, `HistoryTest*`, `TicketDetailsBlocksTest`.
- [ ] **Step 5:** commit `refactor: o Histórico monta a conversa no PHP e o Blade só desenha`.

### Task 12: O estado vazio centrado numa camada só (BC9) — `refactor:`, muda comportamento: não

**Files:** Modify `resources/views/livewire/inbox/messages.blade.php`, `resources/views/livewire/inbox/transcript.blade.php`, `resources/views/livewire/inbox/inbox.blade.php` (coluna de leitura), `resources/views/livewire/history/index.blade.php` (coluna de leitura); Test o teste do estado vazio da conversa (procurar `data-empty-state` em `tests/`).

Escopo: só as camadas do componente `Transcript` (o invólucro de `messages.blade.php` e a raiz de `transcript.blade.php`). A coluna de leitura de `inbox.blade.php` e a do Histórico ficam com o `:has()`: são do `Inbox`/`History\Index`, que não redesenham quando chega a primeira mensagem, e é por isso que usam `:has()`.

- [ ] **Step 1: Caracterização:** conversa vazia no Inbox e no Histórico renderiza `data-empty-state` e a classe que centra — nasce verde; um teste da transição vazio → primeira mensagem (o casco redesenha e o vazio sai, sem sobrar a classe de centro) — nasce verde; o assert de que o invólucro de `messages.blade.php` não repete o centro da raiz FALHA.
- [ ] **Step 2:** FALHA. **Step 3:** a camada que fica dentro do `Transcript` é a raiz do `transcript.blade.php` (`$isEmpty`, decidido no servidor); o invólucro perde o que repete, **só** se a conferência visual (Step 4) mostrar a tela igual. **Step 4:** PASS; o controlador despacha o `conferente-visual` para comparar o vazio no Inbox e no Histórico com a base da 1d (`7105b4f2`) em 720p, 1080p, 2K e 390x844. Se mudar, desfazer e registrar no ledger.
- [ ] **Step 5:** commit `refactor: o estado vazio da conversa se centra numa camada só`.

### Task 13: Ícones do Flux no menu da conversa (BC4) — `refactor:`, muda comportamento: não (visual igual)

**Files:** Modify `resources/views/livewire/inbox/transcript.blade.php` (os `<svg>` do menu e da barra de reação); Test `tests/Feature/Livewire/TranscriptContextMenuTest.php`.

- [ ] **Step 1:** teste: o casco não tem os `path` escritos à mão (afirmar a ausência de um trecho do `d=` de cada SVG de hoje; o Flux também desenha `<svg`) e tem `data-flux-icon` nos itens (Copiar, Responder, Nota, Detalhes, Editar, Apagar). FALHA.
- [ ] **Step 2:** FALHA. **Step 3:** `<flux:icon.<nome> variant="mini" class="…" />` com o nome conferido em `vendor/livewire/flux/stubs/resources/views/flux/icon/` e as mesmas classes de tamanho e cor. **Step 4:** PASS + `TranscriptContextMenuTest`, `AlpineCspSubsetTest`; conferência visual na Tarefa 15.
- [ ] **Step 5:** commit `refactor: o menu da conversa usa os ícones do Flux`.

### Task 14: Assumir sem piscar, regiões vivas e a lista de contatos (BC7, BC8, F7) — `fix:`, muda comportamento: sim

**Files:** Modify `resources/views/livewire/inbox/partials/header.blade.php` (Assumir na linha do `wire:click="claim"`; presentes `role="status"`), `resources/views/livewire/inbox/partials/composer.blade.php` (Assumir do convite), `resources/views/livewire/inbox/inbox.blade.php` (o "digitando…" do cliente), `resources/views/livewire/inbox/new-conversation.blade.php` (`role="listbox"`); Test os testes de componente do Inbox e do `NewConversationModalTest`.

- [ ] **Step 1: RED:** os dois Assumir têm `wire:target="claim"`; o "digitando…" do cliente e o `sr-only` dos presentes ficam dentro de um invólucro permanente com `role="status" aria-live="polite"` e o `x-show` num filho (como `composer.blade.php:20`); a lista da Nova conversa não tem `role="listbox"` e mantém `aria-label="Contatos"`.
- [ ] **Step 2:** FALHAM. **Step 3:** aplicar. **Step 4:** PASS + `AlpineCspSubsetTest`.
- [ ] **Step 5:** commit `fix: o Assumir não pisca, os avisos ao vivo são anunciados e a lista de contatos tem o papel certo`.

### Task 15: Conferência visual da 1d — controlador, sem commit de código

O controlador despacha o `conferente-visual` (sonnet, medium) no servidor local (`dimetal_local` recriado com `AmbienteDeTesteSeeder`) com: o "Ver anteriores" na conversa longa (vista no topo, mouse, Enter e `.click()`: a bolha de referência não se move além do separador); a barra do cartão aberto nos temas claro e escuro, com e sem mouse em cima, e a largura (2 ou 3 px — o que ficar mais legível sem parecer foco); o contraste do texto no hover; os ícones do menu; a prévia da foto pelo teclado; o estado vazio; nas resoluções 720p, 1080p, 2K, 390x844 e 360x800, e o console sem erro de CSP. Ajuste de largura da barra entra como commit `fix:` da Tarefa 5.
