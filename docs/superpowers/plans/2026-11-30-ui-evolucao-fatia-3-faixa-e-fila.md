# Evolução da interface, fatia 3: faixa única e fila

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Os avisos do topo viram uma linha só, por prioridade; o "som desligado" vai para o sino; a fila ganha a densidade
Compacto/Confortável gravada na conta e o movimento curto do card que recebe mensagem e da bolha nova.

**Architecture:** A view do `Alerts\Banner` passa a desenhar a linha inteira (estados do servidor por `@if`, estados do navegador
em nós `wire:ignore` controlados pelo `alerts.js`). O `alert-dismiss.js` continua com as assinaturas por tipo; o "✕" da linha grava
a dispensa de cada estado visível. Densidade em coluna nova `users.queue_density` com um componente Livewire no menu do usuário.
Movimento por `wire:transition` (View Transitions), só nas requisições em que chegou mensagem.

**Tech Stack:** Laravel 13, Livewire 4.4 (`wire:transition`, `skipTransition()`), Flux 2 grátis, Tailwind 4, Alpine (build CSP),
PHPUnit 12, `node --test`.

**Spec:** `docs/superpowers/specs/2026-11-30-ui-evolucao-design.md` (seção "Fatia 3"). Ler a spec inteira antes da primeira tarefa.

## Global Constraints

- Branch `feat/ui-evolucao`; commits em português com prefixo e a linha `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Nenhum menor fica para trás (pedido do dono): todo achado de revisão, inclusive Minor, é corrigido na própria tarefa, com RED antes.
- Correção ou teste que muda o que o `DESIGN.md` descreve atualiza o `DESIGN.md` no mesmo commit.
- Tailwind 4: `space-y-*` é margem **de baixo** em cada filho; espaço que dependa do item usa margem de cima, nunca margem negativa.
- Nada abaixo de 12 px; alvo de clique ≥ 24 px; resoluções-alvo 1280×720, 1920×1080 e 2560×1440, claro e escuro.
- Postgres de teste na porta 5433: testes com `DB_PORT=5433` (o `<env>` do `phpunit.xml` não sobrescreve variável já definida).
- Blade lido pelas ferramentas vem condensado: recuperar o original com `caveman_retrieve` e o handle `ccr_...` antes de editar.
- Alpine roda no build CSP: lógica em `Alpine.data`/`Alpine.store` dentro de `resources/js`, nunca expressão complexa em atributo
  (`tests/Unit/AlpineCspSubsetTest.php`).
- Testes das faixas (`BannerTest`, `DismissibleBannersTest`, `AlertBannersCompactTest`, `WhatsappWarningTest`, `SidebarTest`,
  `BellTest`) e do card (`InboxQueueCardTest`) são ajustados à regra nova, nunca apagados.

Decisões do dono em 30/11, antes do plano: texto da faixa em **12 px** (não 13); o som crítico e o balão da queda de conexão
começam **só no vermelho** (30 s), não na queda; o ícone de som no sino segue a **regra atual** (`audioStripHidden`, sem piscar a cada
refresh); o Compacto vale para **todos os cards da coluna da fila, inclusive a aba Encerrados** (o Histórico não muda).

## Review Focus

1. Estado dispensado continua no DOM com o mesmo `data-alert`: o som repetido (`alerts.js`, `STATES`) não para porque a pessoa clicou
   no "✕" (Tarefa 3).
2. Um re-render do `Banner` (evento `ticket.updated`) com a conexão caída não apaga o "Sem conexão": os nós do navegador ficam fora do
   morph (`wire:ignore`) (Tarefa 3).
3. Muitos canais caídos com nomes longos em 1280×720: só a lista de canais encolhe (reticências, nome inteiro no `title`); "SLA
   estourado: N", "Abrir", o "…" e o "✕" ficam à vista (Tarefa 3).
4. Compacto com não lidas acima de 99 e cliente digitando: o selo continua visível na linha do nome e "digitando…" ocupa o lugar
   da hora, sem empurrar o selo para fora (Tarefa 5).
5. Trocar de aba, buscar ou abrir um ticket não anima a fila; só a chegada de mensagem anima (Tarefa 6).

---

### Task 1: Regras puras da faixa

**Files:**
- Modify: `resources/js/alerts-rules.js`
- Test: `tests/js/alerts-rules.test.mjs`

**Interfaces:**
- Produces: `RECONNECT_GRACE_MS = 30_000`; `connectionPhase(offline: boolean, droppedAt: number|null, now: number): 'ok'|'reconnecting'|'down'`;
  `DISMISSALS.recovered = { ms: 10000, store: 'session' }`; `DISMISSALS.audio` removido (o som sai da faixa).

- [ ] **Step 1: Testes que falham:** `connectionPhase(false, 123, n)` → `'ok'`; `(true, t, t)` → `'reconnecting'`;
  `(true, t, t + 29_999)` → `'reconnecting'`; `(true, t, t + 30_000)` → `'down'`; `(true, null, n)` → `'down'` (sem marca de
  queda, trata como grave); relógio para trás `(true, t, t - 5_000)` → `'reconnecting'`. `isDismissed` com `kind = 'recovered'`
  vale por 10 s com a mesma assinatura e não vale com outra; `DISMISSALS.audio` é `undefined`. Os testes atuais do `audio` saem
  e os de `audioStripHidden` ficam.
- [ ] **Step 2: Rodar e ver falhar:** `node --test tests/js/alerts-rules.test.mjs`.
- [ ] **Step 3: Implementar** em `alerts-rules.js`.
- [ ] **Step 4: Rodar e ver passar:** `node --test tests/js`.
- [ ] **Step 5: Commit** — `feat: regras da fase da conexão e da dispensa do aviso de volta`

---

### Task 2: "Som desligado" no sino

**Files:**
- Modify: `resources/views/livewire/alerts/bell.blade.php`, `resources/views/components/alerts-local.blade.php` (tira o bloco
  `#alerts-audio`), `resources/js/alerts.js` (`render()`)
- Modify: `DESIGN.md` (onde descreve as faixas e o sino)
- Test: `tests/Feature/Alertas/BellTest.php`, `tests/Feature/Alertas/DismissibleBannersTest.php`

**Interfaces:**
- Consumes: `audioStripHidden` (Tarefa 1, sem mudança).
- Produces: no sino, `[data-audio-row]` (rodapé do popover: ícone `speaker-x-mark`, "Som desligado neste navegador" e o botão
  `id="alerts-audio-enable"` "Ativar som") e `[data-audio-icon]` (ícone `speaker-x-mark` micro, 12 px, no canto do botão do sino,
  `aria-hidden`, com o texto "som desligado" somado ao `aria-label` do botão por `sr-only`), os dois com `wire:ignore` e `hidden`
  no HTML do servidor.

O sino aparece uma vez por página (`sidebar.blade.php:15`). O `alerts.js` hoje esconde `#alerts-audio`; passa a esconder/mostrar os
dois nós acima com a mesma regra (`audioStripHidden(settings, audio, remembered(), critical)`). O clique em `#alerts-audio-enable`
continua liberando o som (`unlock()` + tom de teste). O rodapé "Os alertas ficam guardados por 7 dias" continua, abaixo da linha do som.

- [ ] **Step 1: Testes que falham:** o sino renderiza `data-audio-row` e `data-audio-icon` com `hidden` e `wire:ignore`, o texto
  "Som desligado neste navegador" e o botão `alerts-audio-enable`; a página (`alerts-local`) não tem mais `id="alerts-audio"`
  nem `data-dismiss="audio"`.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** a view, o `render()` do `alerts.js` e o `DESIGN.md`.
- [ ] **Step 4: Rodar e ver passar**, mais `node --test tests/js` e os afetados
  (`git status --porcelain | cut -c4- | codegraph affected --stdin -d 2 --quiet | xargs -r php artisan test`).
- [ ] **Step 5: Commit** — `feat: aviso de som desligado vai para o sino`

---

### Task 3: Faixa única

**Files:**
- Modify: `resources/views/livewire/alerts/banner.blade.php` (a linha inteira), `app/Livewire/Alerts/Banner.php` (dados novos, se
  precisar), `resources/js/alerts.js` (fase da conexão, `STATES`), `resources/js/alert-dismiss.js` (✕ da linha),
  `resources/js/alert-ui.js` (se o `recoveryBanner` mudar), `resources/css/app.css` (linha vazia não ocupa espaço)
- Modify: `resources/views/layouts/inbox.blade.php`, `resources/views/layouts/app.blade.php` (sai `<x-alerts-local>`)
- Delete: `resources/views/components/alerts-local.blade.php`
- Modify: `DESIGN.md`
- Test: `BannerTest`, `DismissibleBannersTest`, `AlertBannersCompactTest`, `WhatsappWarningTest`, `SidebarTest`

**Interfaces:**
- Consumes: `connectionPhase`, `RECONNECT_GRACE_MS`, `DISMISSALS.recovered` (Tarefa 1).

Estrutura (uma raiz Livewire, nesta ordem no DOM, que é a ordem da spec quando só um estado de conexão aparece por vez):

```
div[data-alert-line]  (linha: surface, borda de baixo line, text-xs, ~30 px, $inset mantém as margens de hoje)
  div[role=alert][aria-live=assertive]
    item WhatsApp      data-alert="connection-down" data-dismiss="whatsapp" data-signature=<downSignature>  (vermelho)
    item Sem conexão   id="alerts-offline" wire:ignore hidden data-dismiss="offline"                        (vermelho)
  div[role=status][aria-live=polite]
    item Reconectando  id="alerts-reconnecting" wire:ignore hidden data-dismiss="offline"                    (âmbar)
    item SLA           data-alert="sla-breached" data-dismiss="sla" data-signature=<breached>               (vermelho)
    item Voltou        data-alert="connection-up" data-dismiss="recovered" data-signature=<canal> x-data="recoveryBanner" (verde)
  botão ✕ [data-dismiss-all] "Dispensar avisos"
```

- Cada item: ponto de 8 px na cor do estado (`bg-danger`, `bg-warn`, `bg-ok`) e o texto em `<strong>` (o `apply()` anuncia o
  `strong` quando a faixa volta). Textos exatos: "WhatsApp desconectado: <canais>" (só a lista encolhe, com o nome inteiro no
  `title`), "Reconectando ao servidor…", "Sem conexão com o servidor", "SLA estourado: N" + link "Abrir" (`route('inbox')`,
  `wire:navigate`), "WhatsApp voltou: <canal>". O texto `ink`; só o ponto leva a cor.
- O WhatsApp leva um `flux:dropdown` "…" (`aria-label="Ações do aviso de WhatsApp"`) com "Silenciar som 15 min" (`mute(15)`),
  "Silenciar 1 h" (`mute(60)`) e, só para admin, "Ver canais".
- Linha vazia: regra de CSS em `app.css` que esconde `[data-alert-line]` quando nenhum `[data-dismiss]` está visível
  (`:not(:has([data-dismiss]:not([hidden]):not([data-dismissed])))`). Os itens nunca saem do DOM por dispensa.
- ✕ da linha: no `alert-dismiss.js`, o clique em `[data-dismiss-all]` grava `dismissEntry(kind, now, signature)` para cada
  `[data-dismiss]` visível dentro da linha e chama `apply()`. O `[data-dismiss-button]` por item deixa de existir.
- `alerts.js`: guarda `droppedAt` (o `Date.now()` da queda, que hoje vira o `dropToken`) e, em `render()`, mostra `#alerts-reconnecting`
  na fase `reconnecting` e `#alerts-offline` na fase `down`, as duas com `data-signature = dropToken`; um `setTimeout` de
  `RECONNECT_GRACE_MS` chama `sync()` na virada. No `STATES`, a conexão fica ativa com o item do WhatsApp na página **ou** a fase
  `down` (decisão do dono: som e balão só no vermelho).

- [ ] **Step 1: Testes que falham** (PHP, adaptando os atuais): com canal caído, a linha tem `data-alert="connection-down"` dentro da
  região `role="alert"`, o texto "WhatsApp desconectado: Comercial", o "…" com os dois silenciar e "Ver canais" só para admin; com
  SLA, "SLA estourado: 2" e o link "Abrir" na região `role="status"`; com `recovered`, "WhatsApp voltou: Comercial" com
  `data-dismiss="recovered"`; as duas regiões existem sem nenhum estado; `#alerts-offline` e `#alerts-reconnecting` têm `wire:ignore`
  e `hidden`; a página não tem `data-dismiss-button` e tem um só `data-dismiss-all`; nenhum `text-[13px]` na linha; o layout não
  inclui mais `alerts-local`. O teste do `mute` continua.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** view, JS, CSS, layouts e `DESIGN.md` (seção das faixas: linha única, prioridade, cores só no ponto).
- [ ] **Step 4: Rodar e ver passar**, mais `node --test tests/js`, `npm run build` e os afetados.
- [ ] **Step 5: Commit** — `feat: avisos do topo numa linha só, por prioridade`

---

### Task 4: Densidade gravada na conta

**Files:**
- Create: `database/migrations/2026_11_30_000001_add_queue_density_to_users.php`, `app/Enums/QueueDensity.php`,
  `app/Livewire/Account/QueueDensity.php`, `resources/views/livewire/account/queue-density.blade.php`
- Modify: `app/Models/User.php` (cast e `@property`), `resources/views/components/desktop-user-menu.blade.php` e
  `resources/views/layouts/app/sidebar.blade.php:94` (o grupo entra logo abaixo do `<x-appearance-switcher />`, nos dois menus)
- Test: `tests/Feature/Livewire/QueueDensityTest.php`

**Interfaces:**
- Produces: enum `App\Enums\QueueDensity: string { COMPACTO = 'compacto'; CONFORTAVEL = 'confortavel' }`; coluna
  `users.queue_density` string, não nula, padrão `'confortavel'`; cast `'queue_density' => QueueDensity::class`; componente
  `account.queue-density` com `public string $density` e o evento `queue-density-changed` despachado ao gravar.

O componente renderiza `flux:menu.radio.group` com o título "Fila" (`flux:menu.heading` ou equivalente do Flux instalado) e os itens
"Compacto" e "Confortável", ligado por `wire:model.live="density"`. Conferir em `vendor/livewire/flux` que o grupo aceita
`wire:model`; se não aceitar, usar `wire:click` em cada item com `:checked`. Valor fora do enum não grava e volta ao salvo.

- [ ] **Step 1: Testes que falham:** usuário novo tem `QueueDensity::CONFORTAVEL`; escolher `compacto` grava na conta e despacha
  `queue-density-changed`; valor `'xx'` não grava e `density` volta a `confortavel`; o menu da página mostra "Fila", "Compacto" e
  "Confortável" abaixo de "Sistema".
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** e migrar os dois bancos do contêiner `pg-test`:
  `DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 DB_USERNAME=fluxie DB_PASSWORD=secret DB_URL= DB_DATABASE=fluxie_test php artisan migrate --force`
  e o mesmo com `DB_DATABASE=dimetal_local`.
- [ ] **Step 4: Rodar e ver passar**, mais os afetados.
- [ ] **Step 5: Commit** — `feat: densidade da fila gravada na conta do usuário`

---

### Task 5: Card compacto

**Files:**
- Modify: `app/Livewire/Inbox/Inbox.php` (ouve `queue-density-changed`; manda `$compact` para a view),
  `resources/views/livewire/inbox/inbox.blade.php` (card da fila aberta, linhas ~108–186, e card de Encerrados, ~73–90)
- Modify: `DESIGN.md` (card da fila)
- Test: `tests/Feature/Livewire/InboxQueueCardTest.php`

**Interfaces:**
- Consumes: `QueueDensity`, `users.queue_density`, evento `queue-density-changed` (Tarefa 4).

No Compacto, nos dois cards: avatar de 28 px (`size-7`, conferir se o `x-avatar` aceita a classe), respiro vertical `py-2` (hoje
`py-3`); no card aberto, sem a linha `card-preview`, com o `card-unread` na linha do nome logo depois de `card-time`, e o
"digitando…" do `$store.clientPresence` no lugar de `card-time` enquanto durar (o selo continua). O Confortável fica byte a byte
como hoje (os testes atuais passam sem mudança).

- [ ] **Step 1: Testes que falham:** com usuário compacto, o card não tem `data-testid="card-preview"`, tem `card-unread` dentro
  da linha do nome, avatar `size-7`, `py-2`, e o card de Encerrados tem avatar `size-7`; o selo mostra "99+" com 120 não lidas;
  o card confortável não muda; ao receber `queue-density-changed` o Inbox re-renderiza no modo novo.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar**, mais os afetados.
- [ ] **Step 5: Commit** — `feat: card compacto na fila`

---

### Task 6: Movimento da fila e da bolha nova

**Files:**
- Modify: `app/Livewire/Inbox/Inbox.php`, `app/Livewire/Inbox/Transcript.php`, `resources/views/livewire/inbox/inbox.blade.php`
  (card aberto), `resources/views/livewire/inbox/transcript.blade.php:88` (linha da mensagem), `resources/css/app.css`
- Modify: `DESIGN.md` (Movimento)
- Test: `tests/Feature/Livewire/InboxMotionTest.php`

Fatos do Livewire 4.4 instalado (lidos em `vendor/livewire/livewire/dist/livewire.esm.js` e `src/Features/SupportTransitions`):
qualquer morph de um componente cujo DOM contém `[wire:transition]` vira View Transition, a não ser que o PHP chame
`$this->skipTransition()` nessa requisição; só um elemento sem nome por página, então todo elemento leva nome; o Livewire já desliga
as animações com `prefers-reduced-motion` e pula a transição com diálogo modal ou popover aberto. A `Transcript` fica dentro do DOM
do `Inbox`, então os nomes das bolhas também contam nos morphs do `Inbox`.

Regra: anima só quando chegou mensagem. `Inbox`: o `message.created` sai do método `refresh()` empilhado para um método próprio
`messageArrived()` que marca uma propriedade privada `$animate = true`; o `render()` chama `skipTransition()` quando `$animate` é falso.
`Transcript`: propriedade `#[Locked] public ?int $newestId`; no `render()`, anima só se a mensagem mais nova tem id maior que o
guardado (e o guardado não é nulo); senão `skipTransition()`; depois guarda o novo. Nomes: `wire:transition="card-{{ $item->id }}"`
no card aberto e `wire:transition="message-{{ $message->id }}"` só nas 20 últimas linhas da conversa. CSS: grupo dos cards com
200 ms e `var(--ease-out)`; bolha nova (`::view-transition-new(...)` sem par antigo) sobe 8 px com opacidade de 0 a 1 em 200 ms.

Correções aprovadas no ir/não ir (30/11, decisão do dono "View Transitions corrigidas"; a 1ª rodada sem elas reprovou):
`:root { view-transition-name: none; }` e `::view-transition { pointer-events: none; }` (a página fora da fila e da conversa
continua clicável); o contêiner rolável da fila (`inbox.blade.php`, o `div` `relative min-h-0 flex-1 overflow-y-auto`) com
`view-transition-name: queue-list; view-transition-group: contain;` e o da conversa (o `div` `flex-col-reverse overflow-y-auto`) com
`view-transition-name: talk-list; view-transition-group: contain;`; `::view-transition-group-children(queue-list)` e
`(talk-list)` com `overflow: clip` (grupos aninhados: os cards e as bolhas ficam cortados pelo próprio contêiner). Navegador sem
`view-transition-group` (`@supports not (view-transition-group: contain)`): `animation: none` em `::view-transition-group(*)`,
`-old(*)` e `-new(*)`, para não voltar o vazamento. A fila não recebe clique durante os 200 ms em que anima (aceito pelo dono).
Os nomes dos contêineres vão em classes do `app.css` (não em `style` inline, por causa da CSP).

- [x] **Step 0: Ir/não ir** (feito pela controladora; reprovado na 1ª rodada, aprovado na 2ª com as correções acima): num servidor local (porta 8123, banco `dimetal_local`), aplicar só os
  atributos e o CSS acima, com a duração esticada para 2 s, e pedir ao `conferente-visual` (sonnet, medium) em 1920×1080: fila
  e conversa roladas até a metade, chega mensagem num card parcialmente coberto pelo cabeçalho da fila e numa conversa aberta.
  Passa se nenhum card ou bolha desenha por cima do cabeçalho da fila, do cabeçalho da conversa ou do composer, e se um clique na
  fila durante a animação abre o ticket. Reprovado: parar e levar ao dono (troca de Abordagem da spec), sem trocar de técnica na
  tarefa. Desfazer o experimento com `git checkout` antes do Step 1.
- [ ] **Step 1: Testes que falham:** a requisição do `messageArrived` não tem o efeito `transition.skip`; `select()`, troca de aba e
  busca têm `skip`; o card aberto tem `wire:transition="card-{id}"`; a `Transcript` com 25 mensagens põe `wire:transition` só nas
  20 últimas; a `Transcript` sem mensagem nova tem `skip` e com mensagem nova não; nomes únicos na página; os dois contêineres
  roláveis têm as classes de nome e o `app.css` tem as regras de `view-transition-group: contain`, `overflow: clip`, raiz sem nome
  e o `@supports not`.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** PHP, Blade, CSS e `DESIGN.md`.
- [ ] **Step 4: Rodar e ver passar**, mais os afetados e `npm run build`.
- [ ] **Step 5: Commit** — `feat: card que recebe mensagem e bolha nova entram com movimento curto`

---

## Fim da fatia

Portão 7 completo pela controladora (Pint, Larastan, PHPMD, `node --test tests/js`, `npm run build`, suíte com Redis) e conferência
do `conferente-visual` em 1280×720, 1920×1080 e 2560×1440, claro e escuro: linha com um, dois e três estados (canal caído por
`tinker` no `dimetal_local`, cenário `TicketsComSla` para o SLA, Reverb parado para a conexão), "✕" e volta com assinatura nova,
sino com som bloqueado, menu do usuário com "Fila", fila compacta e confortável, movimento com e sem `prefers-reduced-motion`,
console sem erro de CSP.
