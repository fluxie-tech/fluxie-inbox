# Evolução da interface, fatia 5: relatórios

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Relatórios sem contradição (uma definição de "vencido agora"), SLA cumprido e 1ª resposta medidos em horário de expediente
desde a entrada na fila, meta configurável, comparação com o período anterior e quatro gráficos (mapa de calor, tendência diária,
por atendente, volume por setor contido).

**Architecture:** O relógio de expediente ganha a conta inversa (`BusinessHours::businessSecondsBetween`). O início da espera que a
primeira resposta humana atendeu passa a ser gravado no mesmo UPDATE que marca a primeira resposta (`tickets.first_wait_started_at`).
O `AttendanceReport` lê uma vez por período as respostas medidas e deriva cartões, tendência e por atendente dessa mesma lista. Os
gráficos são componentes Blade próprios (HTML + SVG só para geometria), no padrão do `x-bar-chart`.

**Tech Stack:** Laravel 13, Livewire 4.4, Flux 2 grátis, Tailwind 4, PostgreSQL 18, PHPUnit 12.

**Spec:** `docs/superpowers/specs/2026-11-30-ui-evolucao-design.md` (seção "Fatia 5: relatórios"). Referência visual aprovada:
artefato `https://claude.ai/artifact/2EWoFnnEmTJiqC4uFBgBhL` (seção "Relatórios"). Levantamento do código atual:
`.superpowers/sdd/fatia5-levantamento.md` (git-ignorado; as linhas citadas abaixo bastam).

## Global Constraints

- Branch `feat/ui-evolucao`; commits em português com prefixo e a linha `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Nenhum menor fica para trás: todo achado de revisão, inclusive Minor, é corrigido na própria tarefa, com RED antes.
- `DESIGN.md` no mesmo commit quando a mudança altera o que ele descreve; linhas de até ~130 caracteres.
- Nada abaixo de 12 px (inclusive texto de gráfico em 720p e 2K); alvo ≥ 24 px; tokens de `resources/css/app.css` com par
  claro/escuro; par novo de texto e fundo medido no `tests/Unit/ThemeTokensTest.php`.
- Todo gráfico tem tabela equivalente `sr-only`; estado (abaixo da meta, acima da meta) nunca só por cor: vai na tabela e num texto.
- Fuso: o banco guarda `timestamp` sem fuso em `app.timezone` (UTC); dia e hora de exibição em `config('app.display_timezone')`
  (Brasília). Agrupar por dia/hora no PHP depois de converter, ou no SQL com `col at time zone 'UTC' at time zone '<display>'` (as duas
  conversões; uma só desloca para o lado errado).
- Histórico importado (`closed_reason = importado`) fica fora de todo número e gráfico, como hoje.
- Postgres de teste na porta 5433 (`DB_PORT=5433`); uma rodada de testes por vez; nunca `travel()` com cache Redis.
- Blade lido pelas ferramentas vem condensado: recuperar o original com `caveman_retrieve` e o handle `ccr_...` antes de editar.
- Testes existentes (`AttendanceReportTest`, `ReportsMarkupTest`, `ReportsSlaTest`, `BusinessHoursPageTest`, `BannerTest`,
  `SidebarTest`, `SettingsAuditTest`) ajustados, nunca apagados.

Decisões da controladora (sem o dono, para conferir — vão ao corpo do PR):
- Ticket sem espera antes da primeira resposta humana (conversa iniciada pela equipe; resposta pelo celular durante a triagem da
  Automação) fica fora do SLA cumprido e da mediana: não há espera para medir.
- Tickets já respondidos antes desta fatia recebem `first_wait_started_at` por backfill heurístico (Tarefa 2); o que não der para
  inferir fica fora dos números.
- Mapa de calor: 7h–20h em 14 colunas e uma 15ª coluna "fora" com a soma das outras horas.
- Variação: Abertos e 1ª resposta em % relativa; SLA cumprido em pontos percentuais ("+3 pontos").

## Review Focus

1. Sem horário cadastrado (nenhuma faixa = 24 h): a conta de expediente vira a diferença simples, e nada divide por zero (T1, T4).
2. Primeira resposta fora do expediente para uma espera que começou fora do expediente: 0 s de expediente, conta como cumprido (T4).
3. Resposta pelo celular com o ticket em triagem da Automação: não mede o tempo do bot (T2).
4. Período anterior sem ticket ou com valor nulo: sem variação, só o valor atual (T6).
5. Mensagem às 02:30 UTC de segunda cai em domingo 23h (coluna "fora") no mapa de calor (T7).

---

### Task 1: Segundos de expediente entre dois instantes

**Files:**
- Modify: `app/Services/Inbox/BusinessHours.php`
- Test: `tests/Feature/Sla/BusinessSecondsTest.php`

**Interfaces:**
- Produces: `BusinessHours::businessSecondsBetween(CarbonInterface $from, CarbonInterface $to): int` — segundos de expediente
  (faixas da semana, feriados que fecham) entre os dois instantes; `$to <= $from` → 0; sem faixa cadastrada → `$to - $from` em
  segundos. O laço vai até `$to` (sem o limite de 60 dias do `addBusinessSeconds`). Usa `windows()`/`holidays()` (vale com
  `snapshot()`).

- [ ] **Step 1: Testes que falham:** faixas seg–sex 08–12 e 13–18: de seg 11:00 a seg 14:00 → 7200; de sex 17:00 a seg 09:00 →
  7200; de sáb 10:00 a sáb 11:00 → 0; com feriado fechado na segunda, de sex 17:00 a ter 09:00 → 7200; `$to < $from` → 0; sem faixa
  → diferença simples; propriedade: para vários `from` e `s`, `businessSecondsBetween(from, addBusinessSeconds(from, s)) === s`; um
  intervalo de 70 dias soma os 70 dias. Instantes no fuso do banco, faixas no fuso de exibição (como o `addBusinessSeconds`).
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar**, mais `tests/Feature/Sla`.
- [ ] **Step 5: Commit** — `feat: segundos de expediente entre dois instantes`

---

### Task 2: Início da espera que a primeira resposta atendeu

**Files:**
- Create: `database/migrations/2026_12_01_000001_add_first_wait_started_at_to_tickets.php`
- Modify: `app/Models/Ticket.php` (`recordOutbound`, cast e `@property`), `app/Services/Bot/BotEntry.php` (`humanTookOver`)
- Test: `tests/Feature/Sla/FirstWaitTest.php`

**Interfaces:**
- Produces: coluna `tickets.first_wait_started_at` (`timestamp` nulo). Gravada no mesmo `UPDATE` do `recordOutbound` que marca
  `first_human_reply_at`: só quando a primeira resposta humana responde a uma espera aberta (a mesma condição `$answers` que já zera
  a espera), com o `waiting_since` daquele momento (no Postgres o `SET` lê os valores antigos da linha). Nunca mais muda.
- `humanTookOver` passa a zerar `waiting_since` e as marcas de SLA junto com a troca de status: quem respondeu pelo celular durante a
  triagem não deixa a espera da Automação contar.
- Backfill na migration (só tickets com `first_human_reply_at` e sem `closed_reason = importado`): com sessão da Automação
  (`bot_sessions`), o `created_at` do primeiro evento `transferred` até a primeira resposta; sem sessão, `opened_at`; resultado
  depois da primeira resposta → nulo. `down()` remove a coluna.

- [ ] **Step 1: Testes que falham:** ticket que entra na fila às 10:00 (inbound) e recebe a 1ª resposta às 10:20 → `10:00`; ticket
  que passou pela triagem (inbound durante `pendente` às 09:00, transferido às 10:00, resposta às 10:20) → `10:00`; resposta pelo
  celular durante a triagem (o fluxo do `InboundTicket::for` com `fromMe`) → nulo; conversa iniciada pela equipe (saída antes de
  qualquer entrada) → nulo; uma segunda resposta mais tarde não muda o valor; os testes de `WaitingSinceTest` e `PendingStatusTest`
  continuam passando; o backfill (teste da migration com dados montados antes) segue as três regras acima.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** e migrar os bancos `fluxie_test` e `dimetal_local` no `pg-test` (porta 5433).
- [ ] **Step 4: Rodar e ver passar**, mais `tests/Feature/Sla`, `tests/Feature/Bot` e os afetados.
- [ ] **Step 5: Commit** — `feat: guarda o início da espera que a primeira resposta humana atendeu`

---

### Task 3: Uma definição de "vencido agora"

**Files:**
- Modify: `app/Models/Ticket.php` (escopos), `app/Services/Reports/AttendanceReport.php` (`overdue`, `waiting`),
  `app/Services/Alerts/AlertRecipients.php` (`breachedFor`), `app/Support/SidebarState.php` (`breached`),
  `resources/views/livewire/reports/index.blade.php` (cartão e lista), `resources/views/components/stat.blade.php` (tom novo)
- Test: `tests/Feature/Sla/ReportsSlaTest.php`, `tests/Feature/Reports/ReportsMarkupTest.php`, `tests/Feature/Alertas/BannerTest.php`

**Interfaces:**
- Produces: `Ticket::scopeSlaOverdue(Builder $q, CarbonInterface $now)` — `open()`, status `aguardando`/`em_atendimento`,
  `waiting_since` não nulo, `sla_due_at <= $now`; `Ticket::scopeSlaNear(Builder $q, CarbonInterface $now)` — o mesmo sem estourar,
  com `sla_warn_at <= $now`. Usados por: cartão (`overdue` = contagem de `slaOverdue`), lista (`slaOverdue` primeiro, depois
  `slaNear`, até 50, com `waiting_more` = quantos passaram de 50), `AlertRecipients::breachedFor` (mantém o filtro do usuário) e
  `SidebarState` (`breached`).
- `x-stat` aceita `tone = 'muted'` (número em `ink-3`).

Antes do código: `superpowers:systematic-debugging` sobre o caso visto (cartão 1, lista vazia). Hipótese da controladora, a confirmar
com teste: ticket com `sla_due_at` passado e `sla_warn_at` nulo (o cenário `TicketsComSla` do seed grava só o `sla_due_at`) entra no
cartão e não entra na lista, que exige `sla_warn_at <= now`. Registrar a causa no relatório.

Tela: cartão "Sem resposta além do SLA" com o número; plural "1 ticket vencido agora" / "N tickets vencidos agora" na nota; com o
verificador parado (`schedulerStale`), número em `ink-3` (`tone='muted'`) e nota "desatualizado: verificador parado". Lista: vencidos
primeiro, selos atuais, linha final "e mais N" quando passar de 50; vazia: "Ninguém perto nem além do SLA agora."

- [ ] **Step 1: Testes que falham:** o caso da hipótese (due passado, warn nulo) aparece no cartão e na lista; a lista põe os vencidos
  antes dos perto; 53 vencidos → 50 linhas e "e mais 3"; plural com 1 e com 2; vazio com o texto novo; `schedulerStale` → `ink-3` e
  "desatualizado: verificador parado"; `breachedFor` e o selo da barra lateral contam o mesmo ticket da hipótese; testes atuais de
  Banner/Sidebar passam.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar**, mais os afetados.
- [ ] **Step 5: Commit** — `fix: cartão, lista, faixa e barra lateral usam a mesma definição de vencido`

---

### Task 4: SLA cumprido e 1ª resposta no expediente

**Files:**
- Modify: `app/Services/Reports/AttendanceReport.php`, `resources/views/livewire/reports/index.blade.php` (rótulos)
- Test: `tests/Feature/Reports/AttendanceReportTest.php`

**Interfaces:**
- Consumes: `businessSecondsBetween` (T1), `first_wait_started_at` (T2).
- Produces: `AttendanceReport::responses(CarbonInterface $from, CarbonInterface $to): list<array{opened_at: CarbonImmutable,
  agent_id: int|null, seconds: int}>` — uma linha por ticket aberto no período, não importado, com `first_human_reply_at` e
  `first_wait_started_at`; `seconds` = expediente entre os dois (um `BusinessHours::snapshot()` por chamada). Uma consulta só.
  Daí saem, no `for()`: `sla_percent` (fração com `seconds <= sla*60`, 1 casa), `median_seconds` (mediana no PHP; nula sem linhas),
  `by_agent[].median_seconds` (mesma regra por `agent_id`) e o `responses` exposto para as Tarefas 6, 8 e 9.

Rótulos: "1ª resposta mediana (horário de expediente)" e "SLA cumprido (horário de expediente)".

- [ ] **Step 1: Testes que falham:** espera que começa sex 17:30 e resposta seg 08:20 (faixa 08–18) → 50 min de expediente,
  cumprido com SLA de 60; espera 21:00, resposta 22:00 → 0 s, cumprido; ticket sem `first_wait_started_at` fora; tempo em `pendente`
  fora (usa T2); mediana de 3 tickets; por atendente; período sem respostas → `sla_percent` e `median_seconds` nulos; importado fora;
  os testes atuais ajustados à regra nova (registrar no relatório qual número mudou e por quê).
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar**, mais PHPMD (complexidade) e Larastan.
- [ ] **Step 5: Commit** — `feat: SLA cumprido e primeira resposta contados no horário de expediente`

---

### Task 5: Meta de SLA cumprido

**Files:**
- Modify: `app/Settings/CompanySettings.php` (`slaTargetPercent()`, chave `company.sla_target_percent`, padrão 90),
  `app/Livewire/Settings/BusinessHoursPage.php` (`saveSla`), `resources/views/livewire/settings/business-hours-page.blade.php`
  (painel "Prazo de primeira resposta (SLA)", ~linhas 48–64), `app/Enums/AuditAction.php` (caso `SlaUpdated`, grupo
  Configurações), `app/Livewire/Reports/Index.php` (passa a meta à view)
- Test: `tests/Feature/Livewire/BusinessHoursPageTest.php`, `tests/Feature/Audit/SettingsAuditTest.php`

**Interfaces:**
- Produces: `CompanySettings::slaTargetPercent(): int` (1–100, padrão 90); `BusinessHoursPage::$slaTargetPercent`; a view dos
  relatórios recebe `target`.

Campo "Meta de SLA cumprido (%)" ao lado de "Minutos", salvo pelo mesmo "Salvar prazo"; validação inteiro 1–100 com mensagem "A meta
vai de 1 a 100%."; `saveSla` registra `Auditor::record(AuditAction::SlaUpdated, user, null, ['minutos' => …, 'meta' => …])`.

- [ ] **Step 1: Testes que falham:** padrão 90; salvar 85 grava e a tela reabre com 85; 0 e 101 recusados; supervisor não salva
  (como o SLA); a auditoria registra minutos e meta; o rótulo da ação aparece na tela de auditoria no grupo Configurações.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar.**
- [ ] **Step 5: Commit** — `feat: meta de SLA cumprido configurável e auditada`

---

### Task 6: Comparação com o período anterior

**Files:**
- Modify: `app/Livewire/Reports/Index.php`, `app/Services/Reports/AttendanceReport.php` (se precisar), view dos relatórios
- Test: `tests/Feature/Reports/AttendanceReportTest.php`

**Interfaces:**
- Consumes: `responses()` e `for()` (T4).
- Produces: na view, `previous` = `{opened, median_seconds, sla_percent}` do período anterior; nota dos três cartões.

Períodos: 7 e 30 → anterior de mesmo tamanho logo antes (`[from - (to - from), from)`); Hoje → ontem de 00:00 até a mesma hora de
agora, no fuso de exibição. Nota: Abertos e mediana em % relativa ("+12% vs 7 dias anteriores", "−5% vs ontem até agora"); SLA em
pontos ("+3 pontos vs 30 dias anteriores"). Anterior nulo ou zero (divisão) → sem nota.

- [ ] **Step 1: Testes que falham** com `travelTo` (sem Redis): os três textos nos três períodos; anterior sem tickets → sem nota;
  mediana anterior nula → sem nota.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar.**
- [ ] **Step 5: Commit** — `feat: cartões dos relatórios comparam com o período anterior`

---

### Task 7: Mapa de calor hora × dia

**Files:**
- Create: `resources/views/components/heatmap.blade.php`
- Modify: `app/Services/Reports/AttendanceReport.php` (`heatmap()`), view dos relatórios
- Test: `tests/Feature/Reports/HeatmapTest.php`

**Interfaces:**
- Produces: `AttendanceReport::heatmap(CarbonInterface $from, CarbonInterface $to): array{rows: list<array{day: string, cells:
  list<array{hour: string, count: int, business: bool}>}>, max: int}` — mensagens `direction = in` no período, de tickets não
  importados, agrupadas por dia da semana (seg → dom) e hora no fuso de exibição; colunas 7h…20h e "fora"; `business` = a hora cai
  numa faixa cadastrada daquele dia da semana.
- `x-heatmap` (props `rows`, `max`, `caption`): grade com a intensidade em tons de `ink` (`color-mix` inline), traço `ok` na base das
  células de horário comercial, `title` "seg 10h: 12 mensagens", tabela `sr-only`, rolagem horizontal própria em telas estreitas.

- [ ] **Step 1: Testes que falham:** mensagem às 02:30 UTC de segunda → domingo, coluna "fora"; 13:00 UTC de terça → terça 10h;
  mensagem de ticket importado e mensagem `out` fora; `business` verdadeiro nas horas da faixa; tabela `sr-only` com 7 linhas.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar.**
- [ ] **Step 5: Commit** — `feat: mapa de calor das mensagens por hora e dia nos relatórios`

---

### Task 8: Tendência diária do SLA com a meta

**Files:**
- Create: `resources/views/components/trend-chart.blade.php`
- Modify: view dos relatórios
- Test: `tests/Feature/Reports/TrendChartTest.php`

**Interfaces:**
- Consumes: `responses()` (T4), `target` (T5).
- Produces: `x-trend-chart` (props `points: list<array{day: string, label: string, percent: float|null}>`, `target: int`, `caption`):
  linha do % cumprido por dia (dia de `opened_at` no fuso de exibição), faixa da meta, ponto vermelho e rótulo textual nos dias abaixo
  da meta. SVG só para a geometria (`preserveAspectRatio="none"`, `vector-effect="non-scaling-stroke"`); eixos, rótulos e pontos em
  HTML posicionado em %, para o texto ficar em 12 px em qualquer largura. Dia sem resposta medida: sem ponto.

Só em 7 e 30 dias; em Hoje o painel diz "Escolha 7 ou 30 dias para ver a tendência."

- [ ] **Step 1: Testes que falham:** 7 dias → 8 pontos (inclui hoje), dia abaixo da meta marcado na tabela `sr-only` ("abaixo da
  meta"); dia sem resposta sem ponto; em Hoje o texto; nenhum `<text>` dentro do SVG.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar.**
- [ ] **Step 5: Commit** — `feat: tendência diária do SLA cumprido com a meta`

---

### Task 9: Por atendente contra a meta e volume por setor contido

**Files:**
- Create: `resources/views/components/agent-chart.blade.php`
- Modify: view dos relatórios (painel "Desempenho por atendente" e "Volume por setor")
- Test: `tests/Feature/Reports/AgentChartTest.php`, `tests/Feature/Reports/ReportsMarkupTest.php`

**Interfaces:**
- Consumes: `by_agent[].median_seconds` (T4), o SLA em minutos.
- Produces: `x-agent-chart` (props `rows: list<array{name: string, seconds: int|null}>`, `slaSeconds: int`, `caption`): ponto por
  atendente numa escala de minutos, marca vertical `ok` no SLA, linha entre o ponto e a marca, ponto e valor em `danger` acima do SLA
  com o texto "acima do SLA" na tabela `sr-only`; atendente sem mediana: "—", sem ponto. A tabela atual de desempenho continua.
- Volume por setor: o `x-bar-chart` com `max-w-[560px]`.

- [ ] **Step 1: Testes que falham:** três atendentes (abaixo, igual e acima do SLA) com as marcas certas; sem mediana → "—";
  `max-w-[560px]` no volume por setor; testes de markup atuais passam.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** e atualizar o `DESIGN.md` (gráficos dos relatórios).
- [ ] **Step 4: Rodar e ver passar.**
- [ ] **Step 5: Commit** — `feat: primeira resposta por atendente contra o SLA e volume por setor contido`

---

### Task 10: Cenário de relatórios para a conferência

**Files:**
- Create: `database/seeders/Cenarios/RelatoriosDoMes.php` (chamado pelo agregador)
- Test: o teste do `AmbienteDeTesteSeeder`

30 dias de tickets com primeira resposta medida (três atendentes, dois setores, alguns abaixo da meta em dias diferentes), mensagens
recebidas espalhadas por hora e dia (inclusive fora do horário), um ticket vencido com `sla_warn_at` e `sla_due_at` e um perto.
Idempotente como os outros cenários.

- [ ] **Step 1: Teste que falha:** depois do seed há respostas medidas em pelo menos 20 dias distintos, três atendentes e mensagens
  em pelo menos 5 dias da semana.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar.**
- [ ] **Step 5: Commit** — `test: cenário de relatórios do mês para a conferência visual`

---

## Fim da fatia

Portão 7 completo como último passo (depois de qualquer correção visual) e conferência do `conferente-visual` em 1280×720,
1920×1080 e 2560×1440, claro e escuro: cartões e notas, lista com "e mais", estado desatualizado, os quatro gráficos (texto ≥ 12 px,
sem rolagem horizontal da página), períodos Hoje/7/30, a meta na tela de Horário e SLA, console sem erro.
