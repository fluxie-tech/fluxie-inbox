# Evolução da interface, fatia 2: layout e painel de detalhes

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A fila acompanha a tela, a conversa vira coluna de leitura, o painel de detalhes mostra primeiro o que o atendente usa e
Configuração/Relatórios usam duas colunas em 2K.

**Architecture:** Só Blade, classes do Tailwind e um componente Blade novo (`x-conversation-header-line`) compartilhado pelo Inbox
e pelo Histórico. Nenhuma regra de negócio muda.

**Tech Stack:** Laravel 13, Livewire 4.4, Flux 2 grátis, Tailwind 4 (container queries `@container`), PHPUnit 12.

**Spec:** `docs/superpowers/specs/2026-11-30-ui-evolucao-design.md` (seção "Fatia 2"). Ler a spec inteira antes da primeira tarefa.

## Global Constraints

- Branch `feat/ui-evolucao`; commits em português com prefixo e a linha `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Nenhum menor fica para trás (pedido do dono): todo achado de revisão, inclusive Minor, é corrigido na própria tarefa, com RED antes.
- Tailwind 4: `space-y-*` é margem **de baixo** em cada filho; espaço que dependa do item usa margem de cima, nunca margem negativa.
- Nada abaixo de 12 px; alvo de clique ≥ 24 px; resoluções-alvo 1280×720, 1920×1080 e 2560×1440, claro e escuro.
- Postgres de teste na porta 5433: testes com `DB_PORT=5433` (o `<env>` do `phpunit.xml` não sobrescreve variável já definida).
- Blade lido pelas ferramentas vem condensado: recuperar o original com `caveman_retrieve` e o handle `ccr_...` antes de editar.
- Testes que fixam larguras ou ordem antiga (ex.: `InboxHeaderTest`, `HistoryPageTest`, `QueueSummaryTest`,
  `ContactCardCompactTest`, `TicketDetailsBlocksTest`) são ajustados à regra nova, nunca apagados.

## Review Focus

1. Histórico (somente leitura): o painel mostra Etiquetas sem edição, não mostra o aviso de SLA, e o bloco Ticket mantém
   "Encerrado em", "Motivo" e "Resumo do atendimento" quando existem (Tarefa 3).
2. Ticket sem setor ou sem responsável: o cabeçalho do Histórico mostra "Fila geral" e "Não atribuído", como o do Inbox (Tarefa 4).
3. Abaixo de `2xl` (1280 e 1920 com coluna estreita) nada muda de lugar nas páginas de duas colunas: as classes novas só valem com
   o prefixo `2xl:` (Tarefa 5).
4. Contato sem conversa anterior e sem observação: o painel reordenado não deixa bloco vazio sem título nem espaço sobrando
   (Tarefa 3).
5. Painel recolhido (`details = false`) em 2K: a conversa ocupa o espaço e a coluna de leitura continua centralizada (Tarefa 2).

---

### Task 1: Larguras da grade do Inbox e do Histórico

**Files:**
- Modify: `resources/views/livewire/inbox/inbox.blade.php:7`
- Modify: `resources/views/livewire/history/index.blade.php:6`
- Modify: `DESIGN.md` (seção Layout)
- Test: os testes que fixam a grade (achar com `codegraph_explore` por `340px`, `380px`, `360px`, `details-w`)

Valores (da spec): fila `clamp(320px,22vw,420px)` a partir de `lg`, no Inbox e no Histórico; painel de detalhes `320px` em `2xl`
(hoje 280). O recolher (`--details-w: 0px`) continua.

- [ ] **Step 1: Testes que falham:** a grade do Inbox e a do Histórico contêm `lg:grid-cols-[clamp(320px,22vw,420px)_minmax(0,1fr)]`
  e, com ticket aberto, `2xl:grid-cols-[clamp(320px,22vw,420px)_minmax(0,1fr)_var(--details-w,320px)]`; não contêm `340px`, `380px`
  nem `360px`.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** e atualizar o `DESIGN.md` (Layout: fila de 320 a 420 px, painel de 320 px).
- [ ] **Step 4: Rodar e ver passar**, mais os afetados.
- [ ] **Step 5: Commit** — `feat: fila acompanha a largura da tela e painel de detalhes com 320 px`

---

### Task 2: Coluna de leitura de 860 px

**Files:**
- Modify: `resources/views/livewire/inbox/inbox.blade.php:381-386` (área rolável da conversa) e o `footer` do composer (`~389`)
- Modify: `resources/views/livewire/history/index.blade.php` (área rolável da conversa)
- Modify: `DESIGN.md` (Layout)
- Test: `tests/Feature/Livewire/InboxTranscriptTest.php` ou o teste do layout do Inbox; `tests/Feature/History/HistoryPageTest.php`

Desenho (da spec): o conteúdo da conversa (transcrição e composer) fica numa coluna de no máximo 860 px centralizada na área da
conversa; o cabeçalho e as faixas continuam na largura toda. A rolagem continua na área inteira (a barra de rolagem fica na borda da
coluna da conversa, não na coluna de 860 px): o `max-w-[860px] mx-auto w-full` vai num invólucro **dentro** da área rolável e
dentro do `footer`, não na área rolável em si.

- [ ] **Step 1: Testes que falham:** no Inbox, o invólucro da transcrição (`data-testid="reading-column"`) e o do composer
  (`data-testid="composer-column"`) têm `mx-auto w-full max-w-[860px]`; o `header` da conversa não tem `max-w-[860px]`. No
  Histórico, o invólucro da transcrição tem as mesmas classes.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.** Conferir que o "digitando…" (primeiro filho do `flex-col-reverse`) fica dentro da coluna de leitura.
- [ ] **Step 4: Rodar e ver passar**, mais os afetados.
- [ ] **Step 5: Commit** — `feat: conversa em coluna de leitura de 860 px`

---

### Task 3: Painel de detalhes na ordem de uso

**Files:**
- Modify: `resources/views/components/ticket-details.blade.php`
- Modify: `resources/views/livewire/contacts/contact-card.blade.php:4-69` (modo compacto)
- Modify: `DESIGN.md` (Components)
- Test: `tests/Feature/Livewire/ContactCardCompactTest.php`, `tests/Feature/Livewire/TicketDetailsBlocksTest.php` (achar com
  `codegraph_explore`), `tests/Feature/History/HistoryPageTest.php`

Desenho (da spec): ordem **Etiquetas, Observações, Atendimentos anteriores, Contato, Ticket**. O cartão compacto do contato
(`contact-card`, que no painel usa `contents`) passa a desenhar Etiquetas, Observações, Atendimentos anteriores e só então Contato;
o `x-disclosure` "Ticket" sai do topo do `ticket-details` e vai para depois do cartão. Estados abertos/fechados de hoje ficam
(Observações e Atendimentos fechados, com a contagem no título). O bloco Ticket vira:

- uma linha `data-testid="details-ticket-line"`: protocolo em `font-mono` e `aberto dd/mm HH:mm` (fuso de exibição, `tabular-nums`);
- "Encerrado em", "Motivo" e "Resumo do atendimento" continuam, só quando existem (Histórico);
- o aviso de SLA (`details-sla`) continua, nas mesmas condições;
- **Canal, Setor e Responsável saem** do painel (ficam no cabeçalho; o Histórico ganha esse cabeçalho na Tarefa 4).

- [ ] **Step 1: Testes que falham:**
  - no Inbox, a ordem dos blocos no HTML é `details-tags`, `details-notes`, `details-history`, `details-contact`, `details-ticket`
    (`assertSeeInOrder` nos `testid`);
  - `details-ticket-line` contém o protocolo e `aberto 30/11 15:00` para um ticket aberto em `2026-11-30 18:00 UTC`;
  - o painel não contém os rótulos `Canal`, `Setor` nem `Responsável`;
  - no Histórico (encerrado com motivo e resumo): `Encerrado em`, `Motivo` e `Resumo do atendimento` aparecem e `details-sla` não.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** e atualizar o `DESIGN.md` (painel de detalhes).
- [ ] **Step 4: Rodar e ver passar**, mais os afetados (`ContactCard*`, `TicketDetails*`, `History*`, `Inbox*`).
- [ ] **Step 5: Commit** — `feat: painel de detalhes com etiquetas e observações primeiro e o ticket numa linha`

---

### Task 4: Cabeçalho do Histórico igual ao do Inbox

**Files:**
- Create: `resources/views/components/conversation-header-line.blade.php`
- Modify: `resources/views/livewire/inbox/inbox.blade.php` (trocar o trecho dos selos e da `header-line` pelo componente)
- Modify: `resources/views/livewire/history/index.blade.php:117-125`
- Test: `tests/Feature/Livewire/InboxHeaderLineTest.php`, `tests/Feature/Livewire/InboxHeaderTest.php`,
  `tests/Feature/History/HistoryPageTest.php`

**Interfaces:**
- Produces: `<x-conversation-header-line :ticket="$ticket" :show-channel="$showChannel" />` que desenha os selos de setor e
  responsável (`header-sector`, `header-assignee`, com `title` e prefixo `sr-only`, `max-w-full truncate`) e a linha
  `data-testid="header-line"` (protocolo mono, telefone `tabular-nums`, canal `@max-xl:sr-only`, `title` com a linha completa),
  exatamente como o Inbox faz hoje depois da fatia 1. O rótulo de SLA do Inbox fica fora do componente.

Desenho: o Histórico passa a ter nome em `text-base font-semibold`, os mesmos selos e a mesma linha (com `$showChannel` calculado como
no Inbox, achar a regra com `codegraph_explore showChannel`). Os chips do contato (`history-panel-chip`) continuam.

- [ ] **Step 1: Testes que falham:** no Histórico, `header-sector` e `header-assignee` existem com os valores do ticket (e
  `Fila geral`/`Não atribuído` sem setor/responsável), `header-line` com o protocolo, e o nome com `text-base`. Os testes do Inbox
  continuam passando sem mudança (o componente reproduz o markup atual).
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** o componente com o markup atual do Inbox, usar nos dois.
- [ ] **Step 4: Rodar e ver passar**, mais os afetados.
- [ ] **Step 5: Commit** — `feat: cabeçalho do Histórico com setor, responsável e a mesma linha do Inbox`

---

### Task 5: Configuração e Relatórios em duas colunas em 2K

**Files:**
- Modify: `resources/views/components/settings-page.blade.php` (valor novo `width="split"`)
- Modify: `resources/views/livewire/settings/system.blade.php`, `backups.blade.php`, `channels.blade.php`,
  `business-hours-page.blade.php`, `resources/views/pages/settings/⚡alerts.blade.php`, `⚡security.blade.php`
- Modify: `resources/views/livewire/reports/index.blade.php`
- Modify: `DESIGN.md` (Layout)
- Test: `tests/Unit/ViewConventionsTest.php` ou os testes de cada página (achar com `codegraph_explore`)

Desenho (da spec, lista decidida aqui): só a partir de `2xl`. `x-settings-page` com `width="split"` usa `max-w-4xl 2xl:max-w-7xl` na
`section`. As páginas da lista acima recebem `width="split"` e põem os painéis numa grade `grid gap-6 2xl:grid-cols-2 2xl:items-start`;
painel que precisa de largura (tabela, lista longa, formulário com muitos campos lado a lado) leva `2xl:col-span-2`. Onde a página
usa `space-y-*` entre painéis, trocar pela grade (não somar os dois). Nos Relatórios: os cartões de resumo e a lista de espera
seguem na largura toda; "Volume por setor" e "Desempenho por atendente" ficam lado a lado em `2xl`. As demais páginas de
Configuração (um painel ou formulário único) não mudam.

- [ ] **Step 1: Testes que falham:** cada página da lista renderiza a grade com `2xl:grid-cols-2` e nenhuma classe nova sem o
  prefixo `2xl:` (abaixo de 2K o desenho é o de hoje); `x-settings-page` com `width="split"` tem `2xl:max-w-7xl`; nos Relatórios
  os dois painéis estão dentro de um contêiner `2xl:grid-cols-2`.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.** Registrar no relatório, página por página, quais painéis ficaram com `2xl:col-span-2` e por quê.
- [ ] **Step 4: Rodar e ver passar**, mais os afetados.
- [ ] **Step 5: Commit** — `feat: Configuração e Relatórios em duas colunas em 2K`

---

## Fim da fatia

A controladora roda Pint, Larastan, PHPMD, `node --test tests/js`, `npm run build` e a suíte com `--parallel`, e pede ao
`conferente-visual` o Inbox (painel aberto e recolhido), o Histórico, Relatórios e as seis páginas de Configuração em 1280×720,
1920×1080 e 2560×1440, claro e escuro.
