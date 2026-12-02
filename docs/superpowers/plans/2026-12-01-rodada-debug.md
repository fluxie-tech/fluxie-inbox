# Rodada de debug de 01/12 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Corrigir a barra lateral que sobe com a página, o rótulo que vaza na Auditoria, abrir e lembrar os blocos do painel de detalhes e fechar os 3 menores da inbox.

**Architecture:** Correções na origem (tabelas `sr-only` dos gráficos; selo da casa com quebra opcional), um componente Alpine de lembrança no `x-disclosure` (localStorage) e ajustes de Esc/troca de painel na inbox.

**Tech Stack:** Laravel 13, Livewire 4.4, Flux 2 free, Alpine (build CSP), PHPUnit, `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-01-rodada-debug-design.md`

## Global Constraints

- Alpine no build CSP: nada de método/expressão complexa inline; comportamento em `resources/js/*.js` registrado com `Alpine.data`, como `inbox-panel.js`.
- `localStorage` sempre em try/catch (seguir o padrão de `resources/js/draft-store.js`/`audio-memory.js` e o teste `tests/js/storage-blocked.test.mjs`); sem storage a tela funciona no padrão.
- Chave de storage exata: `fluxie:details:<chave>` com valor `'1'` (aberto) ou `'0'` (fechado).
- Sem atalhos de teclado novos; botões/campos seguem `docs/ui-botoes.md`.
- Testes PHP sempre com `DB_PORT=5433` (pg-test na 5433; sem isso o teste trava).
- Commits em português com prefixo e a linha `Co-Authored-By:` do modelo que fez.

## Review Focus

1. Navegador com storage bloqueado (modo privado, cookies bloqueados): o painel abre no padrão sem erro no console (teste node na T3).
2. Rótulo de auditoria curto continua numa linha só (o selo só quebra quando não cabe) (teste de view na T2 + conferência visual).
3. Esc com o menu/popover/sino/respostas rápidas aberto fecha SÓ esse elemento; Esc com nada aberto fecha o painel (T4).
4. Troca direta Transferir → Encerrar leva o foco ao primeiro campo do Encerrar (T5, conferência visual).
5. Livewire re-render (mensagem nova chegando) não desfaz o aberto/fechado escolhido (o `wire:ignore.self` do `x-disclosure` fica) (T3).

---

### Task 1: Barra lateral — tabelas `sr-only` dos gráficos dentro de um `div`

**Files:** Modify `resources/views/components/{agent-chart,bar-chart,heatmap,trend-chart}.blade.php` (a `<table class="sr-only">` vira `<div class="sr-only"><table>…</table></div>`); Test `tests/Unit/ViewConventionsTest.php`.

- [ ] **Step 1: RED** — `ViewConventionsTest::test_sr_only_nunca_vai_direto_numa_tabela`: varre `resources/views/**/*.blade.php` e falha se achar `<table` com `sr-only` na própria tag (mensagem cita o arquivo e o motivo: tabela não respeita a altura de 1 px e estica a página, soltando a barra lateral sticky).
- [ ] **Step 2:** rodar → FAIL nos 4 componentes.
- [ ] **Step 3:** envolver as 4 tabelas; comentário de uma linha no primeiro explicando o porquê.
- [ ] **Step 4:** `DB_PORT=5433 php artisan test tests/Unit/ViewConventionsTest.php` e os testes dos relatórios (`tests/Feature/Reports`) → PASS.
- [ ] **Step 5: Commit** `fix: tabelas sr-only dos gráficos dentro de div — a página não passa do body e a barra lateral fica no lugar`

### Task 2: Auditoria — o selo da Ação quebra linha quando não cabe

**Files:** Modify `resources/views/components/status-badge.blade.php` (prop `wrap` bool, padrão false: com `wrap`, troca `whitespace-nowrap` por `whitespace-normal`, `rounded-full` por `rounded-md`, alinha o texto à esquerda e o ponto fica no topo da 1ª linha); `resources/views/livewire/audit/index.blade.php:42` e `system-log.blade.php:40` (célula da Ação com `whitespace-normal` e `<x-status-badge tone="neutral" wrap>`). Test: `tests/Feature/Components/StatusBadge*Test` (achar o existente) e o teste da página de auditoria (`tests/Feature/Audit/*`).

- [ ] **Step 1: RED** — teste do componente: sem `wrap` mantém `whitespace-nowrap rounded-full`; com `wrap` tem `whitespace-normal rounded-md` e não tem `whitespace-nowrap`. Teste da Auditoria (Tickets e Sistema): a célula da Ação renderiza o selo com `wrap` para um evento `auto_close_warned` (o rótulo longo).
- [ ] **Step 2:** rodar → FAIL. **Step 3:** implementar. **Step 4:** PASS + os outros 27 usos do selo sem mudança (`ViewConventionsTest`, testes de componentes).
- [ ] **Step 5: Commit** `fix: rótulo longo da Auditoria quebra linha dentro da coluna em vez de vazar sobre o Ticket`

### Task 3: Painel de detalhes — blocos lembram aberto/fechado; Atendimentos anteriores aberto por padrão

**Files:** Create `resources/js/details-memory.js` (registrado no `resources/js/app.js` como os outros) com funções puras exportadas `readOpen(storage, key, fallback): boolean` e `writeOpen(storage, key, open): void` (prefixo `fluxie:details:`, try/catch) e o `Alpine.data('detailsMemory', (key, fallback) => …)` que no `init` aplica `readOpen` ao `<details>` e no evento `toggle` grava com `writeOpen`; Modify `resources/views/components/disclosure.blade.php` (prop `remember` opcional; com ela, `x-data="detailsMemory('<chave>', <padrão>)"` e `x-on:toggle`; sem ela, nada muda; o `wire:ignore.self` fica); `resources/views/livewire/contacts/contact-card.blade.php` e `resources/views/components/ticket-details.blade.php` (cada bloco ganha `remember` com chave estável: `tags`, `notes`, `history`, `contact`, `ticket`, `timeline`; "Atendimentos anteriores" passa a `:open="true"`). Tests: `tests/js/details-memory.test.mjs` (novo), teste de view do contact-card (achar em `tests/Feature/Livewire`), `ViewConventionsTest` se cobrir `x-data` CSP.

- [ ] **Step 1: RED** — node: `readOpen` sem valor devolve o fallback; `'1'`/`'0'` viram true/false; storage que lança → fallback sem erro; `writeOpen` grava `'1'`/`'0'` na chave `fluxie:details:<k>` e engole erro de storage. PHP: o bloco `details-history` renderiza com `open` e com `x-data="detailsMemory('history', true)"`; os outros blocos com as chaves acima.
- [ ] **Step 2:** rodar `node --test tests/js/details-memory.test.mjs` e o teste PHP → FAIL.
- [ ] **Step 3:** implementar. **Step 4:** PASS; `npm run build` exit 0.
- [ ] **Step 5: Commit** `feat: painel de detalhes lembra cada bloco aberto/fechado no navegador; Atendimentos anteriores aberto por padrão`

### Task 4: Esc fecha só o que está aberto (menor R2)

**Files:** `resources/js/queue-search.js` (`escape`), o `alertBell` (sino, `resources/views/livewire/alerts/bell.blade.php:5` + seu JS), `resources/js/popover.js` (`escape`), o fechamento das respostas rápidas (`resources/js/composer-mode.js` `closeQuickReplies` / `inbox.blade.php:448`) e o seletor de emoji (`inbox.blade.php:442`). Regra: quem estava ABERTO e consome o Esc chama `event.preventDefault()`; os que escutam na `window` passam a escutar em captura (`.window.capture`), para rodar antes do painel; o `escape` do painel (`inbox-panel.js`) já ignora `defaultPrevented`. Quem estava fechado NÃO chama `preventDefault` (o Esc segue para o painel).

- [ ] **Step 1: RED** — node (padrão de `tests/js/inbox-panel.test.mjs`/`command-palette.test.mjs`): extrair para função pura testável a decisão "consome o Esc?" de cada um que tiver lógica (`queueSearch`, `popover`) e testar: aberto → consome; fechado → não. PHP de view: sino, respostas rápidas e emoji usam `keydown.escape.window.capture` (ou o equivalente escolhido) e o JS chama `preventDefault` só quando aberto.
- [ ] **Step 2:** FAIL. **Step 3:** implementar. **Step 4:** PASS; `node --test tests/js` exit 0.
- [ ] **Step 5: Commit** `fix: Esc fecha só o menu ou campo aberto, sem fechar junto o painel da conversa`

### Task 5: Troca direta de painel refaz o foco (menor R7b)

**Files:** `resources/views/livewire/inbox/inbox.blade.php` (forms do Transferir e do Encerrar ganham `wire:key` distintos, `panel-transfer` e `panel-close`, para o Livewire trocar o elemento e o `init()` do `inboxPanel` rodar de novo); Test `tests/Feature/Livewire/InboxHeaderTest.php`.

- [ ] **Step 1: RED** — abrir Transferir e depois `openPanel('close')`: o HTML tem o form com `wire:key="panel-close"` e não tem mais `panel-transfer`; com Transferir aberto, `wire:key="panel-transfer"`.
- [ ] **Step 2:** FAIL. **Step 3:** implementar. **Step 4:** PASS.
- [ ] **Step 5: Commit** `fix: trocar de painel direto recria o painel e o foco vai ao primeiro campo`

### Task 6: Testes que faltavam na inbox (menor R5)

**Files:** Tests em `tests/Feature/Inbox/` (ordem da fila) e `tests/Feature/Livewire/` (seções), `tests/Feature/Components/` (file-picker). Sem mudar código de produção (se um teste revelar defeito, parar e reportar).

- [ ] **Step 1** `test_fila_ordena_pela_espera_mais_antiga_com_coalesce`: três tickets em AGUARDANDO — um com `waiting_since`, um só com `last_inbound_at`, um só com `opened_at` — saem na ordem do mais antigo pelo `coalesce(waiting_since, last_inbound_at, opened_at)` (`app/Services/Inbox/TicketQueueQuery.php:78`).
- [ ] **Step 2** `test_secoes_da_fila_na_ordem_aguardando_em_atendimento_e_na_automacao`: `assertSeeInOrder` dos títulos na aba Todos, com "Na automação" recolhida (`<details>` sem `open` sem busca).
- [ ] **Step 3** `test_file_picker_renderiza_rotulo_em_portugues_e_repassa_atributos`: `x-file-picker` com `accept`, `aria-label`, `label` e `wire:model` → o input `type=file` tem os atributos e o rótulo aparece.
- [ ] **Step 4:** PASS (`DB_PORT=5433`). Comportamento JS do `inboxPanel` (foco/Esc) e do `queue-reveal` fica coberto pela conferência visual (o projeto não tem DOM nos testes node).
- [ ] **Step 5: Commit** `test: ordem da fila, ordem das seções e file-picker cobertos`

---

### Depois das tarefas (controladora)

- Tirar R2, R5 e R7b de `docs/superpowers/menores-pendentes.md` no commit da tarefa que os fecha ou num commit final de docs.
- `conferente-visual` no servidor local (720p/1080p/2K, claro/escuro): Relatórios rolado até o fim (barra no lugar, sem faixa), Auditoria Tickets/Sistema (rótulo longo em 2 linhas, sem vazar), painel de detalhes (Atendimentos anteriores aberto; fechar e recarregar mantém; outro bloco idem), Esc com sino/respostas rápidas/popover abertos e painel aberto, troca Transferir → Encerrar com foco no motivo.
- Portões 6, 7 e 8 do `CLAUDE.md`.
