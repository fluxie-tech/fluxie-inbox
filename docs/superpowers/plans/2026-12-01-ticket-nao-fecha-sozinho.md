# Ticket que não fecha sozinho — plano

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Quem opera marca um ticket aberto para não fechar sozinho (cadeado discreto), e a rotina do encerramento automático o
ignora; de quebra, o avatar do card da fila fica centralizado na altura do card.

**Architecture:** Coluna `tickets.auto_close_paused_at` (nula = desligado). Uma ação liga/desliga com a linha travada e grava o
evento do ticket. A rotina exclui o ticket no pré-filtro SQL e de novo no relógio (decisão com a linha travada). A tela lê a coluna.

**Tech Stack:** Laravel 13, Livewire 4.4, Flux 2 grátis, PostgreSQL 18, PHPUnit 12.

**Spec:** `docs/superpowers/specs/2026-12-01-ticket-nao-fecha-sozinho-design.md`

## Global Constraints

- Branch `feat/ticket-nao-fecha-sozinho`; commits em português com prefixo e `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Texto único da marca: **"Não fecha sozinho"** (item do menu, `title` e rótulo acessível do cadeado). Sem outro texto visível.
- Ícone `lock-closed` do Flux, cor do texto secundário (`text-ink-2`/`text-ink-3`, o que o card já usa para a hora), nunca
  `danger`/`warn`.
- Quem pode ligar/desligar: `TicketPolicy::close` (mesma do botão Encerrar).
- Até o encerramento manual; resposta do cliente não desliga; o encerramento (qualquer motivo) zera a coluna.
- Coluna nullable sem default (nada de NOT NULL sem default); migração `2026_12_01_000003_add_auto_close_paused_at_to_tickets`.
- Alvo ≥ 24 px, nada abaixo de 12 px, Alpine em build CSP, `DESIGN.md` no mesmo commit se mudar o que ele descreve.
- Postgres de teste na porta 5433 (`DB_PORT=5433`), uma rodada de testes por vez; Blade condensado: `caveman_retrieve` antes de editar.

## Review Focus

1. Ligar a chave entre a seleção de candidatos e a decisão da rodada: o ticket não recebe aviso nem é encerrado (T1, relógio).
2. Ticket já avisado (`auto_close_warned_at` posto) e depois marcado: não encerra no prazo Y (T1).
3. Despedida ligada e fora do horário: ticket marcado nunca entra na espera da despedida (T1).
4. Atendente que não é o responsável (e não é supervisor/admin) chamando a ação pelo navegador: recusado, nada gravado (T2).
5. Encerramento automático desligado na Configuração: item some do menu, mas o cadeado de um ticket já marcado continua (T2).

---

### Task 1: A regra (coluna, ação, eventos, rotina)

**Files:**
- Create: `database/migrations/2026_12_01_000003_add_auto_close_paused_at_to_tickets.php`,
  `app/Actions/Inbox/PauseAutoClose.php`
- Modify: `app/Models/Ticket.php` (cast `auto_close_paused_at` datetime), `app/Support/TicketEventText.php` (TYPES),
  `app/Services/AutoClose/AutoCloseCandidates.php`, `app/Services/AutoClose/AutoCloseClock.php` (`waitingOn`),
  `app/Actions/Inbox/CloseTicket.php` (zera a coluna junto do encerramento)
- Test: `tests/Feature/AutoClose/PauseAutoCloseTest.php` (novo), `tests/Feature/Console/CloseInactiveTicketsTest.php`,
  `tests/Feature/AutoClose/AutoCloseClockTest.php`

**Interfaces:**
- Produces: `PauseAutoClose::__invoke(Ticket $ticket, User $by, bool $paused): bool` — trava a linha; só grava se o ticket não
  está encerrado e o estado muda; põe `auto_close_paused_at = now()` (ou `null`) e cria o evento `auto_close_paused` (ou
  `auto_close_resumed`) com `actor_user_id`; devolve se mudou. Não autoriza (quem chama autoriza).
- Produces: `Ticket::$auto_close_paused_at` (`?CarbonImmutable`). Rótulos em `TicketEventText::TYPES`:
  `'auto_close_paused' => 'Marcado para não fechar sozinho'`, `'auto_close_resumed' => 'Voltou a fechar sozinho'`.

- [ ] **Step 1: Testes que falham.**
  - `PauseAutoCloseTest`: ligar grava a data e um evento `auto_close_paused` com o ator; ligar de novo devolve `false` e não
    duplica o evento; desligar zera e grava `auto_close_resumed`; ticket encerrado devolve `false` sem gravar; `CloseTicket`
    num ticket marcado deixa `auto_close_paused_at` nulo.
  - `CloseInactiveTicketsTest` (rodando o comando): ticket marcado e parado além de X com aviso ligado → nenhum aviso, nenhum
    evento `auto_close_warned`; com aviso desligado → continua aberto; ticket já avisado e depois marcado, passado Y → continua
    aberto e sem despedida; desmarcar e rodar de novo → volta ao fluxo normal (avisa ou encerra).
  - `AutoCloseClockTest`: `step()` de ticket marcado é `AutoCloseStep::NONE` mesmo vencido (o relógio recusa sozinho, sem o
    pré-filtro).
- [ ] **Step 2: Rodar e ver falhar.**
  `DB_PORT=5433 php artisan test tests/Feature/AutoClose tests/Feature/Console/CloseInactiveTicketsTest.php`
- [ ] **Step 3: Implementar.** Pré-filtro: `whereNull('tickets.auto_close_paused_at')`. Relógio: `waitingOn` devolve `null` com a
  coluna preenchida. `CloseTicket`: `auto_close_paused_at = null` no mesmo update do encerramento.
- [ ] **Step 4: Rodar e ver passar**, mais `tests/Feature/Inbox` (encerramento) e `tests/Feature/Timeline`.
- [ ] **Step 5: Commit** — `feat: ticket pode ficar fora do encerramento automático`

---

### Task 2: Menu ⋯ e cadeado

**Files:**
- Modify: `app/Livewire/Inbox/Inbox.php` (ação `toggleAutoClosePause()` e o que a view precisa),
  `resources/views/livewire/inbox/inbox.blade.php` (menu ⋯ ~275–289, card da fila perto da hora ~138–160, cabeçalho ~222–240)
- Test: `tests/Feature/Livewire/InboxHeaderTest.php`, `tests/Feature/Livewire/InboxQueueCardTest.php`

**Interfaces:**
- Consumes: `PauseAutoClose` (T1), `TicketPolicy::close`, `AutoCloseSettings::enabled()`.
- Produces: `Inbox::toggleAutoClosePause(): void` — `selected()`, `authorize('close', $ticket)`, chama `PauseAutoClose` com o
  inverso do estado atual.

O menu ⋯ hoje só aparece com `$canTransfer || $canReassign` e some na coluna larga sem Reatribuir: passa a aparecer também quando
o item novo está disponível (`$canClose && AutoCloseSettings::enabled()`), sem mudar a regra dos outros itens. O item é
`flux:menu.item` "Não fecha sozinho" com `icon="lock-closed"` e a marca de ligado (`flux:menu.checkbox` se a versão instalada
tiver, conferir em `vendor/livewire/flux`; senão `icon-trailing="check"` quando ligado) e `wire:click="toggleAutoClosePause"`.
Cadeado: `<flux:icon.lock-closed variant="micro">` (ou `mini` se `micro` ficar abaixo de 12 px), com `title` e `aria-label`
"Não fecha sozinho", `data-testid="keep-open-lock"`, no card ao lado da hora (Confortável e Compacto) e no cabeçalho ao lado do selo
de status. Só aparece com `auto_close_paused_at` preenchido.

- [ ] **Step 1: Testes que falham:** responsável vê o item e, ao clicar, o ticket fica marcado e o cadeado aparece no cabeçalho
  e no card; clicar de novo desmarca; atendente que não é o responsável chamando `toggleAutoClosePause` → 403 e nada gravado;
  com `AutoCloseSettings::save(['enabled' => false])` o item some e o cadeado de ticket já marcado continua; no Compacto o cadeado
  aparece no card; nenhum texto "Não fecha sozinho" visível fora do menu (só em `title`/`aria-label`).
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar**, mais `tests/Feature/Livewire` e `npm run build`.
- [ ] **Step 5: Commit** — `feat: cadeado e item "Não fecha sozinho" na conversa e na fila`

---

### Task 3: Avatar centralizado no card da fila

**Files:**
- Modify: `resources/views/livewire/inbox/inbox.blade.php` (cards da fila ~74–80 e de Encerrados/abertos ~114–135),
  `resources/views/components/avatar.blade.php` só se precisar
- Test: `tests/Feature/Livewire/InboxQueueCardTest.php`

Decisão do dono: a foto fica no meio da altura do card (não presa no topo), nos cards da fila e de Encerrados, nos dois modos; os
selos (canal embaixo, SLA em cima) mantêm a proporção do Confortável. O texto do card continua alinhado como está.

- [ ] **Step 1: Teste que falha:** o bloco do avatar do card tem a classe de centralização vertical (`self-center`) nos dois modos.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** e ajustar os selos do Compacto para a mesma proporção (offset e anel proporcionais ao avatar de 28 px).
- [ ] **Step 4: Rodar e ver passar**, mais `npm run build`.
- [ ] **Step 5: Commit** — `fix: avatar no meio do card da fila`

---

### Task 4: Tela de reinício em todas as telas

Spec própria: `docs/superpowers/specs/2026-12-01-tela-de-reinicio-design.md` (aprovada pelo dono: caminho A).

**Files:**
- Modify: `resources/js/system-update.js` (vira o tratamento global; ou renomear para `resources/js/restart-guard.js` e ajustar
  o import em `resources/js/app.js`), `resources/views/livewire/settings/system.blade.php` (sai a faixa `data-update-lost`),
  o layout logado (`resources/views/layouts/app.blade.php` e `layouts/inbox.blade.php`, ou um componente incluído nos dois)
- Test: `tests/js/system-update.test.mjs` (ou o nome novo), teste de feature do layout (o aviso existe escondido nas telas logadas)

**Interfaces:**
- Produces: `isComingUp(status: number, contentType: string|null): boolean` — `true` para 0, 502, 503, 504, e para 404 só quando
  `contentType` não começa com `text/html` nem `application/json` (o 404 do proxy é `text/plain`).

Comportamento: `Livewire.interceptRequest(({ onError, onFailure }) => …)`: em `onError` com `isComingUp(response.status,
response.headers.get('content-type'))` → `preventDefault()` e mostra o aviso; `onFailure` (rede) → mostra o aviso. Com o aviso à
vista, `fetch('/up', { cache: 'no-store' })` a cada 3 s; com `ok` → `location.reload()` uma vez (guarda contra loop). Aviso: camada
fixa na tela inteira, fundo escurecido/borrado, cartão central com spinner e o texto exato "Reiniciando o sistema. A página volta
sozinha.", `role="status"` e `aria-live="polite"`, `hidden` até ser preciso. Conferir na doc do Livewire 4.4.8
(`vendor/livewire/livewire`) se `onFailure` existe na versão instalada; senão, o caminho atual (`hook('request')` com `fail`,
que entrega falha de rede como 503).

- [ ] **Step 1: Testes que falham:** node: `isComingUp(0, null)`, `(502, 'text/html')`, `(503, null)`, `(504, null)` → true;
  `(404, 'text/plain; charset=utf-8')` → true; `(404, 'text/html; charset=UTF-8')` → false; `(404, 'application/json')` → false;
  `(500, 'text/html')` → false; `(419, 'text/html')` → false. Feature: a Fila e a tela Sistema logadas têm o aviso escondido
  (`data-restart-overlay` com `hidden`) e o texto exato; a tela Sistema não tem mais `data-update-lost`.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar**, e investigar e corrigir a área branca que apareceu na tela Sistema no reinício de 01/12
  (registrar a causa no relatório).
- [ ] **Step 4: Rodar e ver passar**, mais `node --test tests/js` e `npm run build`.
- [ ] **Step 5: Commit** — `feat: tela de reinício em todas as telas e volta sozinha`

---

## Fim

Conferência extra da T4: no staging, Atualizar com a Fila aberta em outra aba → o aviso aparece no lugar do modal e a página
recarrega sozinha quando o sistema sobe.

Portão 7 completo; conferência do `conferente-visual` no servidor local (dimetal_local) em 1280×720, 1920×1080 e 2560×1440, claro e
escuro: menu ⋯ com o item, cadeado no card (Confortável e Compacto) e no cabeçalho, avatar centralizado com antes/depois para o
dono; console sem erro. Revisão final do branch pelo `revisor-final`.
