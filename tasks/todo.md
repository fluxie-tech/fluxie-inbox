# Tarefas: Redesenho · Fase 1 (Fundação)

Skills: `incremental-implementation` + `frontend-ui-engineering` + `test-driven-development`; conferir com `browser-testing-with-devtools` e `accessibility-engineering`; `code-review-and-quality` antes da PR.

## Tarefa 1: Tokens, fontes e etiquetas

**Descrição:** (Onest com os pesos 400, 500, 600 e 700) substituir `@theme`, `.dark`, as 12 etiquetas e `--flow-cat-*` pelos blocos de `redesenho-tokens.css`; apagar o bloco de variantes da Inter (cv05/cv08); trocar a fonte; acrescentar `OLIVA` e os 11 `swatch()` novos ao `TagColor`.

**Critérios de aceite:**
- [x] O `ThemeTokensTest` tem os 5 tokens novos e os 6 pares novos, e passa de 4,5:1 nos dois temas (a simulação de 10/12 já passa, exceto o valor exato de `bubble-out` e o contorno de etiqueta: ver a decisão em `plan.md`)
- [x] O seletor de cor em Configuração › Etiquetas mostra 12 tons, com o Oliva antes da Ardósia
- [x] A interface usa Onest; o protocolo e a versão usam JetBrains Mono

**Verificação:**
- [x] `php artisan test --filter "ThemeTokens|TagColor"`, depois a suíte inteira
- [x] `npm run build` sem erro, com os `.woff2` da Onest em `public/build`
- [x] DevTools: Fila, conversa e Configuração, no claro e no escuro

**Depende de:** nada
**Arquivos:** `resources/css/app.css`, `vite.config.js` (ou `package.json`), `app/Enums/TagColor.php`, `tests/Unit/ThemeTokensTest.php`, `tests/Unit/TagColorTest.php`
**Tamanho:** M

## Tarefa 2: Trazer a especificação para o repositório

**Descrição:** o `entrega-redesenho.zip` e a pasta `design-system-novo/` somem do projeto; guarde o zip fora daqui antes. Mover `design-system-novo/docs/redesenho/` para `docs/redesenho/` (sem o README da raiz do pacote, que é cópia); apagar o `redesenho-tokens.css` depois da tarefa 1; corrigir o caminho na seção Skills do `CLAUDE.md`. O `DESIGN.md` novo e o `PRODUCT.md` ficam para o fim do redesenho, quando o código já os descrever.

**Critérios de aceite:**
- [x] `docs/redesenho/01…05` no repositório; `design-system-novo/` sai do git status

**Verificação:** `git status` limpo, sem o pacote solto
**Depende de:** 1
**Arquivos:** `docs/redesenho/*`, `CLAUDE.md`
**Tamanho:** XS

## Tarefa 3: Ícone e `<head>`

**Descrição:** copiar os 7 arquivos de `public/`; no `partials/head`, em `errors/layout` no `welcome` e em `restore/progress`: links do manifest (a CSP já cobre: `default-src 'self'`), dois `theme-color` (claro/escuro) e o título no formato "Tela · Empresa".

**Critérios de aceite:**
- [x] A aba mostra o ícone novo; o Lighthouse reconhece o manifest
- [x] O título segue "Tela · Empresa" (o contador "(N)" depende da pergunta em aberto)

**Verificação:** suíte inteira (nenhum teste confere `<title>` hoje, a não ser os de gráfico, que usam `<title>` do SVG); DevTools › Application › Manifest
**Depende de:** nada
**Arquivos:** `public/*`, `resources/views/partials/head.blade.php`, `resources/views/errors/layout.blade.php`, `resources/views/welcome.blade.php`, `resources/views/restore/progress.blade.php`
**Tamanho:** S

### Checkpoint A (tarefas 1 a 3)
Relatório: conferente-visual, 10/12 (sem regressão grave; achados distribuídos nas tarefas 4–5 e no plano).
- [x] Suíte, PHPStan e Pint verdes; `npm run build` ok
- [x] Olhar o app no claro e no escuro com o dono (liberado em 10/12)

## Tarefa 4: Botões e campos

**Descrição:** (o `filled` do Flux é `bg-zinc-800/5`, sem borda, e o botão `base` usa `rounded-lg`, que vira 14 px: os dois precisam de CSS por cima) aplicar `02-componentes.md` nos botões (32 px, `radius-md`; secundário com `surface`, `line-strong` e `shadow-1`; hover só com `@media (hover: hover)`; ativo `translateY(1px)`) e nos campos (borda `line-strong`, `shadow-1`, foco com anel de 2 px em `accent-content`).

**Achados do checkpoint A que entram aqui:** (1) texto do menu lateral usa o cinza do Flux (zinc-500, 4,49:1 sobre o `canvas` novo) — trocar por token `ink-2`/`ink-3`; (2) anel de foco inconsistente (links do menu e abas de Configuração em `ink-2` no escuro; "Pular para o conteúdo" em `accent`) — um anel só, `accent-content`; (3) interruptor (32×20) e checkbox do editor (13×13) abaixo de 24 px.

**Critérios de aceite:**
- [x] Texto do menu lateral ≥ 4,5:1 nos dois temas (token, não cinza do Flux)
- [x] O foco é visível em botão, campo e select nos dois temas, com o mesmo anel em todo lugar
- [x] `ViewConventionsTest` continua verde (as regras de tamanho do `docs/ui-botoes.md` não mudam)

**Verificação:** suíte inteira; DevTools (Tab em Configuração › Empresa e no Login)
**Depende de:** 1
**Arquivos:** `resources/css/app.css` e, se precisar, `docs/ui-botoes.md`
**Tamanho:** S

## Tarefa 5: Segmentado, menu e popover

**Descrição:** trilho `muted` com o item ligado em `surface` + `shadow-1`; menu e dropdown com `radius-lg`, `shadow-2` e itens de 32 px; o popover próprio com o mesmo visual do menu.

**Achado do checkpoint A:** no escuro, o contador do item ativo do segmentado da Fila dá 4,15:1 (`ink-2` sobre o cinza do Flux) — o ativo vai para `surface`/`muted` de token.

**Critérios de aceite:**
- [x] Contador e rótulo do segmentado ativo ≥ 4,5:1 nos dois temas
- [x] Os 3 segmentados (Fila, Relatórios, Aparência) e os menus seguem o visual novo
- [x] O popover ainda fecha com Esc e com clique fora, e devolve o foco ao gatilho

**Verificação:** suíte inteira + `tests/js` do popover; DevTools
**Depende de:** 1
**Arquivos:** `resources/css/app.css`, `resources/views/components/popover.blade.php`
**Tamanho:** S

## Tarefa 6: Diálogo, toast e faixa de aviso (só o visual do que já existe)

**Descrição:** fica fora daqui, e vai para a fase Inbox como decisão do dono, o que muda comportamento: as variantes novas `bot`/`ok`/`info`, as faixas que o pacote não desenha (`BannerTest`, `DismissibleBannersTest`), a faixa compacta virando callout (`AlertBannersCompactTest`) e a confirmação por palavra de Backup e Sistema. O toast do Flux aceita `position`; a duração de 6 s é conferida no código. Entra: o diálogo de confirmação com 440 px, `radius-xl`, `shadow-3` e a caixa `danger-soft` com "Isso não pode ser desfeito." quando há perda; o toast com fundo `ink`, embaixo no centro, por 6 s; a faixa de aviso nas variantes `danger`/`warn`/`bot`/`ok`/`info`.

**Critérios de aceite:**
- [x] O toast usa `role="status"` (o de erro, `role="alert"`)
- [x] A faixa de WhatsApp desconectado e a de reconectando seguem o visual novo, com ícone e texto (não só cor)

**Verificação:** suíte inteira + `tests/js` do `confirm-dialog`; DevTools
**Depende de:** 1
**Arquivos:** `resources/views/components/confirm-dialog.blade.php`, `resources/views/livewire/alerts/banner.blade.php`, `resources/views/layouts/app/sidebar.blade.php` (toast), `resources/css/app.css`
**Tamanho:** M

### Checkpoint B (fim da fase)
- [ ] Suíte, PHPStan, Pint e build verdes
- [ ] `accessibility-engineering`: Tab percorre Fila, conversa e Configuração sem perder o foco; `prefers-reduced-motion` desliga as animações
- [ ] Revisão independente (Opus) do diff, depois a PR da fase 1 quando o dono pedir

## Correções do checkpoint B

- [x] Contorno da etiqueta de conversa sem opacidade; anel de foco e ícones do toast legíveis; toast-role.js removido; menu do canal herda o destrutivo; raios do redesenho; checkbox de 24 px só no editor; migração de paleta congelada; shadow-2 no popover de respostas rápidas; segmentado de Período em sm; nome do rodapé em ink-2; erro de campo em 12 px; anel de foco sem transição; start_url no manifest; toast em 6 s. Relatório: correcoes-b-relatorio.md.

# Tarefas: Redesenho · Fase 2 (Inbox desktop)

**Skills e ordem.**
- Skills: `incremental-implementation`, `frontend-ui-engineering` e `test-driven-development`. Conferir com `browser-testing-with-devtools` e `accessibility-engineering`.
- O `implementador` faz uma tarefa por vez, em sequência: elas dividem `queue.blade.php`, `Inbox.php` e `app.css`.

**Marcas.**
- **[testes]:** a tarefa muda comportamento, então o `revisor-de-testes` entra antes.
- **[doubt]:** usar `doubt-driven-development`.

**Testes citados.** As listas de testes que mudam vêm de grep e ainda não foram rodadas.

## Tarefa 7: SLA âmbar a 80 %  [testes] [doubt]
**Descrição:** `SlaClock::WARN_RATIO` passa de 0.75 para 0.8, como constante pública. A cor, o `slaState()` e o `SlaWarning` acompanham pelo `sla_warn_at`.
**Critérios:**
- [x] Numa espera nova de 10 min, o âmbar começa aos 8 min.
- [x] O `SlaWarning` dispara nesse instante.
- [x] Não sobra 75 % em `app`, `resources` nem `tests`.
**Verificação:** `php artisan test --filter "SlaClock|Sla|Alertas"`
**Arquivos:** `app/Services/Inbox/SlaClock.php`, `tests/Feature/Sla/SlaClockTest.php`
**Testes que mudam:** `SlaClockTest`; conferir `NotificationsTest`, `DisparosTest` e `InboxSlaTest`.
**Tamanho:** S

## Tarefa 8: Rótulo "Na automação"  [testes]
**Descrição:** `TicketStatus::label()` troca "Pendente" por "Na automação". O enum e o valor não mudam, e o "Pendente" de `ContactSyncStatus` fica.
**Critérios:**
- [x] Nenhuma tela mostra "Pendente" para o status do ticket.
**Verificação:** suíte inteira
**Arquivos:** `app/Enums/TicketStatus.php`, `tests/Feature/Bot/PendingStatusTest.php`
**Testes que mudam:** conferir `InboxPendingTest`, `InboxQueueCardTest`, `StatusBadgeScreensTest`, `PanelAbilitiesAndCardTicketTest` e as telas de Histórico e Relatórios.
**Tamanho:** XS

## Tarefa 9: Lista plana, divisor e grupo "Na automação"  [testes] [doubt]
**Descrição:** `queue()` devolve `list` e `pending`. Sai a aba `pendentes`, e `?tab=pendentes` passa a abrir `todos`. Entra `QueueOverview::dividerBefore()`. A view desenha o grupo no topo, a lista plana e o divisor. O `QueueDigest` e o `Queue::drawn()` passam a ler `list` + `pending` + `waiting_since`.
**Critérios:**
- [x] Em "Mais urgente": primeiro quem espera (o mais antigo antes), depois o divisor, depois os respondidos.
- [x] Em "Mais recente": sem divisor.
- [x] O grupo fica no topo de Todos e Aguardando, recolhido, e abre sozinho com busca ou com um ticket aberto dentro dele.
- [x] O digest muda quando o divisor ou a posição de um ticket muda.
**Verificação:** `php artisan test --filter "Queue|Inbox"`; DevTools
**Arquivos:** `TicketQueueQuery.php`, `QueueOverview.php`, `QueueDigest.php`, `Queue.php`, `queue.blade.php`
**Testes que mudam:** `InboxSectionOrderTest`, `InboxViewSwitchTest`, `QueueBotSectionTest`, `TicketQueueQueryCountsTest`, `QueueOrderTest`, `InboxQueueComponentTest`, `InboxPendingTest`, `QueueDigestTest`, `QueueRenderCountTest`, `InboxQueryCountTest`
**Depende de:** 8
**Tamanho:** M

### Checkpoint C (7 a 9)
- [ ] Suíte, PHPStan e Pint verdes.
- [ ] Doubt-driven sobre as tarefas 7 e 9.
- [ ] O dono olha a Fila: ordem, divisor e grupo.

## Tarefa 10: Urgência (dados e ação)  [testes]
**Descrição:** criar o escopo `Ticket::scopeAwaiting` e o `TicketQueueQuery::urgency($user)` (waiting, overdue e oldestSince numa consulta só). A urgência entra no digest como instante ISO. Criar `Queue::showOverdue()`, que vai para `todos` em `urgente`, limpa busca e etiqueta e dispara o evento que foca o primeiro card.
**Critérios:**
- [x] Só conta tickets abertos e visíveis.
- [x] O número não muda com aba, busca ou etiqueta.
- [x] "Fora do SLA" não conta o alarme silenciado, igual ao sino, ao menu (`Ticket::slaBreachedFor`) e ao selo da barra inferior (decisão do dono, 11/12, que revoga a diferença intencional); o card segue com o tempo em vermelho.
- [x] "Fora do SLA" do resumo usa `AlertRecipients::breachedFor` (a mesma contagem do menu e do sino, por usuário: atendente não conta conversa estourada de colega). Teste por papel em `TicketQueueUrgencyTest`. Conferido no Chrome (admin e atendente).
- [x] Erros de formulário (11/12): um erro só por campo (o do `flux:input`), linha alinhada pelo topo com o botão em `mt-6.5`, erro de Feriados some ao mudar o campo, `@error('template')` na Automação, erro das ações da Automação como toast. Telas: Feriados, Horário e SLA, Usuários, Canais, cartão do canal, Contatos, Respostas rápidas, Etiquetas, Setores, Motivos, Primeiros passos.
- [x] O passar do tempo não muda o digest.
**Verificação:** testes novos de `urgency()` e `showOverdue()`; `--filter "Queue|Sla"`
**Arquivos:** `Ticket.php`, `TicketQueueQuery.php`, `QueueDigest.php`, `Queue.php`
**Depende de:** 9
**Tamanho:** S

## Tarefa 11: Urgência (bloco visual `.urg`)
**Descrição:** cartão `surface` com três colunas. "Fora do SLA" é um botão em `danger`, com `exclamation-triangle`; com zero, mostra "0" em `ok` com check. A espera mais antiga usa `relativeTime`. O bloco tem `role="status"`, sem anunciar a cada segundo, e some quando ninguém espera.
**Critérios:**
- [x] O botão leva ao primeiro card, com foco nele.
- [x] O leitor de tela não anuncia os minutos subindo.
**Verificação:** suíte; DevTools; `accessibility-engineering`
**Arquivos:** `queue.blade.php`, `app.css`, um JS de foco (com teste em `tests/js` se der)
**Depende de:** 10
**Tamanho:** S

## Tarefa 12: Cabeçalho da Fila (densidade, ordem, "Nova conversa")  [testes]
**Descrição:**
- Densidade como segmentado de ícones no cabeçalho, reaproveitando `Account\QueueDensity`; sai do menu do usuário.
- "Nova conversa" vira botão primário de ícone `pencil-square`.
- A ordem vira segmentado "Mais urgente / Mais recente" (`fire`/`clock`), sempre visível. Em Encerrados ele fica desabilitado, com o motivo escrito. O `QueueSort::other()` perde o uso.
**Critérios:**
- [x] Densidade e ordem continuam salvas por pessoa.
- [x] O menu do usuário perde o grupo "Fila".
**Verificação:** `--filter "QueueDensity|QueueOrder|Sidebar|QueueRender"`; DevTools
**Arquivos:** `queue.blade.php`, `account/queue-density.blade.php`, `desktop-user-menu.blade.php`, `QueueSort.php`
**Testes que mudam:** `QueueDensityTest`, `SidebarTest`, `QueueOrderTest`, `QueueRenderCountTest`, `ViewConventionsTest`
**Depende de:** 11
**Tamanho:** M

### Checkpoint D (10 a 12)
- [ ] Suíte, PHPStan, Pint e build verdes.
- [ ] Estourar um SLA com a Fila aberta e ver o resumo mudar sem recarregar.

## Tarefa 13: Busca fixa, filtro por etiqueta em popover e abas  [testes]
**Descrição:**
- A busca fica sempre visível, com o botão `funnel` de 32 px ao lado.
- O `tag-picker` vai para dentro de um `x-popover`.
- Com etiqueta ativa: o botão fica destacado e aparece o chip "× Etiqueta".
- As abas ficam Todos, Aguardando, Meus e Encerrados, sem o menu "Mais".
**Critérios:**
- [x] O filtro continua valendo para os dois escopos.
- [x] Esc e clique fora fecham o popover e devolvem o foco ao botão.
- [x] Sem etiquetas cadastradas, o botão não aparece.
- [x] Escolher uma etiqueta (ou "Todas as etiquetas") fecha o popover e devolve o foco ao botão.
**Verificação:** `--filter "QueueFilter|QueueSearch|ViewSwitch|TagPicker"` + `tests/js/tag-filter`; DevTools
**Arquivos:** `queue.blade.php`, `queue-search.js`, `tag-picker.blade.php`, `popover.blade.php`
**Testes que mudam:** `InboxQueueFilterTest`, `QueueSearchTest`, `InboxViewSwitchTest`, `TagPickerTest`, `ViewConventionsTest`, `tag-filter.test.mjs`
**Depende de:** 12
**Tamanho:** M

## Tarefa 13b: Cabeçalho da Fila compacto (pedido do dono, 10/12, com prints marcados)  [testes]
**Descrição:** o cabeçalho passa de 5 linhas para 3, sem espaço vazio.
- **L1:** "Fila", seguido da urgência em uma linha de texto: "⚠ N fora do SLA · N esperando · espera mais antiga". O "fora do SLA" continua sendo um botão que leva ao primeiro card, e com zero aparece "0" em `ok`. À direita ficam o botão de densidade e o "Nova conversa" (`pencil-square`).
- **L2:** a busca, o botão de etiqueta (`funnel`) e o botão de ordem (`fire`/`clock`). A ordem vira um botão de ícone que alterna entre os dois modos, com rótulo acessível ("Ordem: mais urgente") e tooltip. Em Encerrados ele fica desabilitado, e o motivo fica no tooltip ("Encerrados ficam pela data de encerramento").
- **L3:** as abas.
- **Densidade:** vira um botão de ícone único que alterna, com o tooltip "Ver compacto" ou "Ver confortável".
- **Sai:** o cartão `.urg` alto e os dois segmentados (ordem e densidade).
- **Não muda:** o comportamento, o `role="status"` com anúncio só do "fora do SLA", as preferências salvas por pessoa e o `showOverdue()`.
**Critérios:**
- [x] O primeiro card começa logo depois de 3 linhas de cabeçalho, em 1280 px.
- [x] A ordem e a densidade continuam salvas e funcionam pelo teclado.
- [x] O motivo de Encerrados aparece para quem usa leitor de tela.
**Verificação:** `--filter "QueueOrder|QueueDensity|TicketQueueUrgency|ViewConventions"` e `tests/js/queue-focus`; DevTools em 1280 e 1920 px.
**Arquivos:** `queue.blade.php`, `account/queue-density.blade.php`, `app.css`, testes de ordem e densidade.
**Depende de:** 13
**Tamanho:** S

## Tarefa 14: Card, linhas 1 e 2 (tempo de SLA e "Você:")  [testes]
**Descrição:**
- Entra o prefixo "Você: " no `PREVIEW_SQL`.
- O tempo aparece em 4 estados, cada um com número e ícone: ok, âmbar, estourado e "respondido".
- Texto para leitor de tela: "N min de espera".
- A prévia fica em `ink` quando há não lidas e em `ink-2` quando não há.
- "Digitando…" em itálico, com reduced-motion respeitado.
**Critérios:**
- [x] Os 4 estados aparecem com número ou texto e ícone, nunca só cor.
- [x] "Você:" aparece e a Fila redesenha quando ele muda.
**Verificação:** `--filter "QueueCard|InboxSla|WaitLabel|RealtimeRefresh"` + `tests/js/relative-time`
**Arquivos:** `queue-card.blade.php`, `TicketQueueQuery.php`, `app.css` (e `WaitLabel.php` com `relative-time.js`, se o texto mudar)
**Depende de:** 7, 9
**Tamanho:** M

## Tarefa 15: Card, linha 3, modo compacto e visual do grupo  [testes]
**Descrição:**
- **Linha 3:** estado visível, setor (`radius-xs`), até 6 etiquetas e depois "+N", e o responsável ("Você" quando for a pessoa). O cadeado e o alarme silenciado também ficam aqui.
- **Compacto:** uma linha só, de 44 px. O selo de não lidas fica sempre.
- **Grupo "Na automação":** `bot-soft`, borda tracejada `bot`, ícone `cpu-chip`, contagem e chevron, com `aria-expanded`.
**Critérios:**
- [x] O compacto tem 44 px e não mostra a linha 3.
- [x] O grupo abre e fecha por teclado e continua aberto depois de um redesenho. (substituído na 15b: o grupo virou botão-filtro)
**Verificação:** `--filter "QueueCard|QueueDensity|QueueBotSection|InboxClosedTab"`; DevTools
**Arquivos:** `queue-card.blade.php`, `queue.blade.php`, `disclosure.blade.php`, `app.css`
**Depende de:** 14
**Tamanho:** M

## Tarefa 15b: "Na automação" vira botão-filtro (pedido do dono, 10/12: o grupo ocupa metade da tela em 720p)  [testes]
**Descrição:**
- O grupo dentro da lista sai.
- Na linha 2 do cabeçalho entra o botão `cpu-chip` com a contagem: `[🔍][⏷ etiqueta][🤖 3][🔥 ordem]` (ordem por último, a pedido do dono), de 32 px, com `aria-pressed`, o nome acessível "Mostrar só os N na Automação" e tooltip.
- Ligado, ele troca a lista para mostrar só os tickets na Automação. Busca e etiqueta continuam valendo, o botão fica destacado e a ordem fica desabilitada como em Encerrados.
- Some quando a contagem é 0. Se estava ligado e a contagem foi a 0, volta para a lista normal.
- O estado fica na URL (`#[Url]`, por exemplo `?bot=1`), como o `tagId`.
- Sai o `QueueOverview::botGroupOpen` e os testes dele. O `pending` da consulta vira a lista quando o filtro está ligado.
- Vale nas abas Todos e Aguardando. Nas outras o botão não aparece.
**Critérios:**
- [x] Desligado: a lista não mostra tickets na Automação.
- [x] Ligado: mostra só eles.
- [x] O botão some com 0.
- [x] Teclado e leitor de tela: o estado ligado e desligado é anunciado.
- [x] Em 1280×720, o primeiro card aparece sem rolar.
**Verificação:** `--filter "Queue|Inbox|PendingStatus"`; DevTools em 1280×720.
**Arquivos:** `queue.blade.php`, `Queue.php`, `TicketQueueQuery.php`, `QueueOverview.php`, testes da Fila
**Depende de:** 15
**Tamanho:** M

### Checkpoint E (13 a 15): Fila completa
- [x] Suíte, PHPStan, Pint e build verdes (correções do revisor e do conferente aplicadas; suíte 4263 passaram, 10 skipped).
- [ ] `conferente-visual` na Fila: 1280 e 1920 px, claro e escuro, confortável e compacto.
- [ ] `revisor` (Opus) no diff da Fila.

## Tarefa 16: Pegar a conversa: regra  [testes] [doubt]
**Descrição:**
- `TicketPolicy::reply`: para escrever ao cliente, a pessoa precisa ser a dona do ticket ou o ticket estar sem dono. Ninguém mais responde em ticket de outro sem assumir, nem supervisor nem admin.
- Nota privada continua liberada para quem pode ler.
- O "Tomar" passa a se chamar "Assumir de <nome>". A ação continua sendo `TakeoverTicket`: grava `taken_over`, falha se o dono mudou e é permitida a quem pode tomar hoje (`TicketPolicy` linhas 70 a 77).
- Sem dono: enviar continua assumindo (`ReplyClaim`), e com um colega na conversa continua sendo preciso assumir antes.
**Critérios:**
- [x] Supervisor em ticket de outro: a mensagem é recusada, mas a nota é aceita.
- [x] Depois de "Assumir de Paula", ele escreve.
- [x] O caminho "atendente com aba antiga em ticket de outro" ("X assumiu antes de você") ganha teste.
**Verificação:** `--filter "TicketPolicy|ClaimOnReply|ClaimConcurrency|RoutingPolicy|InboxTest|ClaimAndClose"`
**Arquivos:** `TicketPolicy.php`, `ReplyClaim.php` (se precisar), `ComposesMessages.php`, testes de política
**Testes que mudam:** `TicketPolicyTest`, `InboxTest` (supervisor responde direto), `RoutingPolicyTest`, `ClaimOnReplyTest`
**Tamanho:** M

## Tarefa 17: Pegar a conversa: barra do compositor e cabeçalho  [testes]
**Descrição:**
- A barra do compositor é o único lugar para pegar a conversa:
  - "Sem responsável · [Assumir]", quando há colega na conversa;
  - "Conversa de Paula · [Assumir de Paula]" (com confirmação), para quem pode tomar;
  - "Conversa de Paula", só leitura, para quem não pode;
  - na Automação, a faixa de hoje.
- **Cabeçalho:**
  - avatar de 40, nome 16/600 e selo;
  - abaixo: protocolo (mono), telefone, setor, responsável e "Espera N min · SLA N min";
  - botões: Transferir e Encerrar (Encerrar é o primário quando a pessoa é a dona); detalhes com `view-columns` e `aria-pressed`;
  - menu "Mais ações": "Não fecha sozinho" e "Silenciar alarme";
  - avatares de quem está vendo.
- **Faixas:** Automação (texto de hoje) e Encerrado (`ok`: "Encerrado · motivo. Se o cliente escrever de novo, abre um ticket novo.").
**Critérios:**
- [x] Não há Assumir nem Tomar no cabeçalho.
- [x] Um primário só.
- [x] O SLA é anunciado só quando muda.
**Verificação:** `--filter "InboxHeader|TicketDetailsBlocks|InboxPending|InboxRouting|RoutingPolicy|MuteSlaAlarm|ClaimOnReply"`; DevTools nos 4 estados
**Arquivos:** `partials/header.blade.php`, `partials/composer.blade.php`, `inbox.blade.php`, `conversation-header-line.blade.php`
**Depende de:** 8, 16
**Tamanho:** M

## Tarefa 18: Modal Transferir (480 px)  [testes] [doubt]
**Descrição:**
- O painel inline vira `flux:modal`.
- Setor em cartões de rádio (N setores). "Para quem": "Qualquer pessoa do setor" ou as pessoas.
- Nota opcional, até 500 caracteres.
- As regras e os nomes de campo não mudam.
- Toast "Transferido para Setor · Pessoa", de 6 s.
- Fechar chama `closePanel()`, e o "Esc não descarta texto digitado" continua.
**Critérios:**
- [x] As corridas continuam dando o aviso.
- [x] O foco entra no primeiro campo e volta ao gatilho.
- [x] O toast só aparece se a transferência foi feita.
**Verificação:** `--filter "InboxRouting|InboxPanelSelects|HandOverTicket|TransferDeadlock"` + `tests/js/inbox-panel*`
**Arquivos:** `partials/transfer.blade.php`, `Inbox.php`, `inbox.blade.php`, `inbox-panel.js`
**Depende de:** 17
**Tamanho:** M

## Tarefa 19: Modal Encerrar (440 px)  [testes] [doubt]
**Descrição:**
- Título "Encerrar a conversa com Nome?".
- Motivo em lista de rádio.
- "Resumo do atendimento", com a descrição dizendo quando é obrigatório.
- Nota em `muted` sobre o ticket novo.
- Botão desabilitado sem motivo, sem vermelho.
- As regras não mudam e o toast fica.
**Critérios:**
- [x] O servidor continua recusando sem motivo e sem resumo obrigatório.
**Verificação:** `--filter "CloseWithSummary|ClaimAndClose|InboxPanelSelects"`
**Arquivos:** `partials/close.blade.php`, `Inbox.php`, `inbox.blade.php`
**Depende de:** 18
**Tamanho:** S

### Checkpoint F (16 a 19)
- [x] Suíte verde (4260 passaram, 10 pulados) depois das correções do revisor Opus e do conferente visual.
- [ ] Doubt-driven sobre as tarefas 16, 18 e 19.
- [ ] `conferente-visual`: cabeçalho, barra do compositor nos 4 estados e os modais.

## Tarefa 20: Eventos de sistema (dados)  [testes] [doubt]
**Descrição:**
- `TranscriptQuery::range()` traz os `TicketEvent`.
- `TimelineRow` ganha o tipo `event`, e `TranscriptTimeline` intercala os eventos por horário.
- A frase vem de `TicketTimeline::sentence()`.
- A assinatura da página (`TranscriptSync`) passa a contar os eventos.
**Critérios:**
- [x] Um evento novo aparece sem recarregar.
- [x] A paginação não muda.
- [x] O orçamento de consultas: o casco se mantém (8); a página do transcript com eventos faz +3 consultas (eventos, pessoas, setores; motivos só com encerramento): 9 contra 6 antes da Tarefa 20, medido em InboxQueryCountTest.
**Verificação:** `--filter "Transcript|InboxQueryCount|MessageView"`
**Arquivos:** `TranscriptQuery.php`, `TranscriptTimeline.php`, `TimelineRow.php`, `TranscriptSync.php`, `TranscriptPage.php`
**Tamanho:** M

## Tarefa 21: Eventos de sistema (linha)
**Descrição:** linha central de 12 px em `ink-3`, com ícone micro e hora, e `wire:key` estável.
**Verificação:** `--filter "Transcript"`; DevTools
**Arquivos:** `timeline.blade.php`, `app.css`
**Depende de:** 20
**Tamanho:** S

## Tarefa 22: Textos da conversa  [testes]
**Descrição:**
- "Nota interna" → "Nota privada", na conversa e no compositor.
- "Enviada pelo celular" → "Pelo celular da empresa".
- "Reenviar" → "Tentar de novo".
- A confirmação "pode já ter sido enviada" fica.
- Decisões (10/12): "Nota privada" vale também nos rótulos de evento e no cartão da Automação; o diálogo de reenvio passa a "Tentar de novo" (o "Reenviar" do resync do Google não muda); a frase de `taken_over` vira "X assumiu a conversa de Y".
**Critérios:**
- [x] Nenhum "Nota interna", "Enviada pelo celular" ou "Reenviar" (da bolha) na conversa, no Histórico e nos eventos.
- [x] A confirmação "pode já ter sido enviada" continua só na falha incerta.
**Verificação:** `--filter "Notes|Bubble|OutboxResend|Transcript|History"`
**Arquivos:** `note.blade.php`, `timeline.blade.php`, `composer.blade.php`
**Depende de:** 21
**Tamanho:** S

## Tarefa 23: Bolha da Automação e "Antes:" recolhido  [testes]
**Descrição:**
- Bolha da Automação em `bot-soft`, com borda `bot` a 25 % e `cpu-chip` + "Automação".
- "editada ·" vira um botão que mostra o "Antes:", com `aria-expanded`.
- O menu da bolha fica completo (já estava: o menu atual é preservado, sem mudança).
- "editada ·" é `flux:button size="xs"`; o texto anterior continua no HTML, recolhido (`x-show` no estado do `conversationContextMenu`).
**Critérios:**
- [x] Bolha da Automação em `bot-soft`, borda `bot` a 25 %, `cpu-chip` + "Automação", nos dois temas.
- [x] "editada ·" abre e fecha o "Antes:" por Enter e Espaço, com `aria-expanded`.
- [x] O texto anterior continua no HTML.
**Verificação:** `--filter "Bubble|MessageChanges|EditRevoke|ApplyAck|TranscriptContextMenu"`; DevTools
**Arquivos:** `timeline.blade.php`, `message-time.blade.php`, `app.css`
**Depende de:** 22
**Tamanho:** M

### Checkpoint G (20 a 23)
- [ ] Suíte verde.
- [ ] Doubt-driven sobre a tarefa 20.
- [ ] `conferente-visual`: conversa com eventos, nota, Automação, edição e falha de envio.

## Tarefa 24: Compositor  [testes]
**Descrição:**
- Segmentado "Mensagem / Nota privada".
- Dica "Enter envia · Shift+Enter quebra a linha"; em nota, "Só a equipe vê", em `warn`.
- Em nota, a caixa inteira fica `warn-soft`, com o botão "Salvar nota".
- Entra o botão "Mencionar" (`at-symbol`), só em nota: insere "@" e abre a lista de colegas, que já existe (decisão do dono).
**Critérios:**
- [x] Segmentado "Mensagem / Nota privada" (`role="tablist"`, ids `mode-*` mantidos); dica "Enter envia · Shift+Enter quebra a linha" e, em nota, "Só a equipe vê · @ avisa um colega" em `warn`.
- [x] "Mencionar" é `flux:button size="sm"` com `aria-label` e tooltip; só em nota; insere "@" no cursor (com espaço antes se colado numa palavra) e abre a lista; com a lista aberta, fecha.
**Verificação:** `--filter "InboxComposerMode|InboxQuickReplies|InboxComposerLayout|ClaimOnReply"` + `tests/js/composer-*`
**Arquivos:** `composer.blade.php`, `composer-mode.js`, `app.css`
**Depende de:** 23
**Tamanho:** M

## Tarefa 25: Painel de detalhes  [testes]
**Descrição:**
- Ordem dos blocos: Contato (avatar de 72, "cliente desde", Editar e Histórico), Etiquetas da conversa, Ticket (protocolo, setor, responsável, canal e aberto em), Etiquetas do contato, Atendimentos anteriores (com "quem atendeu").
- Os blocos extras ficam, e o painel continua lembrado no navegador.
**Critérios:**
- [x] Ordem no DOM e na tela: Contato, Etiquetas da conversa, Ticket (com a Linha do tempo no Histórico), Etiquetas do contato, Observações, Atendimentos anteriores; rodapé só com Conversar.
- [x] Contato com avatar de 72, nome, "Cliente desde mar/2024" (fuso de exibição), telefone, Editar contato e Histórico (sempre visível).
- [x] Ticket com protocolo, setor, responsável, canal e aberto em, também no Histórico.
- [x] "Atendido por" nos atendimentos anteriores, só para quem lê aquele ticket.
**Verificação:** `--filter "TicketDetailsBlocks|ContactCard|TicketTags"`; DevTools
**Arquivos:** `ticket-details.blade.php`, `contact-card-compact.blade.php`, `ticket-tags.blade.php`, `ContactCard.php`
**Depende de:** 24
**Tamanho:** M

### Checkpoint H (fim da Fase 2)
- [x] Suíte, PHPStan, Pint e build verdes (depois das correções do checkpoint H: 4271 testes, 543 de JS).
- [x] `accessibility-engineering` e `conferente-visual` no Inbox inteiro (achados corrigidos nas correções do H).
- [x] `revisor` (Opus) no diff da Fase 2 (Important e nits corrigidos nas correções do H).
- [ ] Atualizar o `05-inventario.md`.
- [ ] Abrir a PR das Fases 1 e 2 quando o dono pedir.

# Tarefas: Redesenho · Fase 3 (Celular: Inbox e shell)

**Skills e ordem.**
- Skills: `incremental-implementation`, `frontend-ui-engineering` e `test-driven-development`. Conferir com `browser-testing-with-devtools` e `accessibility-engineering`.
- O `implementador` faz uma tarefa por vez, em sequência, porque elas dividem `app.css`, `sidebar.blade.php` e os partials do Inbox.
- As decisões em aberto (`plan.md` › Fase 3) dizem quais tarefas mudam. O orquestrador pergunta ao dono antes da primeira tarefa que cada uma muda; a tarefa não começa sem a resposta.

**Marcas.**
- **[testes]:** a tarefa muda comportamento ou mexe em testes que já existem, então o `revisor-de-testes` entra antes.
- **[doubt]:** usar `doubt-driven-development`.

**Medição.**
- 390 × 844 e 768 × 1024, nos temas claro e escuro, com emulação de toque (DevTools › dispositivo móvel). Sem toque, o `hover: none` não vale e os alvos medem 32 px.
- Testes não conferem CSS nem marcação (CLAUDE.md). Tarefa só visual se verifica no checkpoint.

**Testes citados.** As listas de testes e os filtros vêm de grep e ainda não foram rodados.

## Tarefa 26: Alvos de 44 px no toque
**Descrição:**
- Em `@media (hover: none)`, `flux:button` (`sm` e de ícone) passa a ter 44 × 44, e `flux:input size="sm"` passa a 44 px de altura.
- Botão `xs` e alvos pequenos de linha densa ganham a área de 44 px por `::before` transparente, sem mudar o que se vê: "Dispensar avisos", "Abrir" e "Ações do aviso" da faixa, "×" do chip de etiqueta, "fora do SLA" do resumo, sino (hoje 40 px) e "Voltar à conversa".
- As abas Mensagem/Nota privada do compositor (botões crus de 26 px) acompanham o segmentado do Flux: trilho de 44 e itens de 40.
- Medir de novo, com toque, "Ações da mensagem" da bolha (o checkpoint H mediu 32 × 24 e 24 × 24) e os itens de menu (40 px no H; o `flux:menu` já tem 44 no toque, então pode ser outro menu, como o do sino). Corrigir o que der menos de 44.
- O blade não troca `size`. A regra entra em `docs/ui-botoes.md` ("no toque, o CSS leva a 44 px"), para a Fase 4 seguir.
**Critérios:**
- [x] A 390 e a 768 com toque, nenhum alvo do Inbox nem do shell tem menos de 44 × 44 (pelo retângulo ou pelo `::before`, conferido com `elementFromPoint` nas bordas). Exceções: itens do segmentado (40 no trilho de 44, decisão do plano) e o `2026-…` do cabeçalho (dica, não ação).
- [x] A linha da faixa de aviso, as bolhas e os chips mantêm a altura visual.
- [x] No desktop (com mouse), nada muda: os botões continuam com 32 px.
**Verificação:** suíte inteira (`ViewConventionsTest` e `AlertBannersCompactTest` verdes, sem mudança); DevTools a 390, a 768 e a 1280.
**Arquivos:** `resources/css/app.css`, `docs/ui-botoes.md`
**Tamanho:** S

## Tarefa 27: Folha nos modais (Transferir, Encerrar e Nova conversa)
**Descrição:**
- Entra a classe `.sheet` no `app.css`. Abaixo de `lg`, o `<dialog>` vai para baixo:
  - largura total (ou até 640 px a partir de 640 px: decisão 9);
  - topo `radius-xl` e alça de 40 × 4 (`::before`);
  - até 88 % da altura, com rolagem por dentro;
  - véu `black/40` no `::backdrop`;
  - botão Fechar (o X do Flux, com 44 px no toque).
- A classe entra em `transfer`, `close` e `new-conversation`.
- Nova conversa passa a 440 px no desktop (especificação). Abaixo de `sm`, as duplas de campos (telefone/nome, canal/setor) viram uma coluna.
- Sem JS novo. O arrasto vem na tarefa 29.
**Critérios:**
- [x] A 390, Transferir, Encerrar e Nova conversa abrem embaixo, sem rolagem horizontal (`scrollWidth = clientWidth`), com os botões de ação visíveis ao rolar até o fim.
- [x] Esc, toque no véu e o X fecham; com texto digitado no Transferir ou no Encerrar, Esc e véu não fecham e mostram o aviso (regra de hoje).
- [x] A 1280, os três continuam modais centrais (480, 440 e 440 px).
**Verificação:** `--filter "NewConversationModal|InboxPanelSelects|InboxRouting|CloseWithSummary"` + `tests/js/inbox-modal`; DevTools a 390, 768 e 1280.
**Arquivos:** `app.css`, `partials/transfer.blade.php`, `partials/close.blade.php`, `livewire/inbox/new-conversation.blade.php`
**Depende de:** 26
**Tamanho:** S

## Tarefa 28: Detalhes como folha abaixo de `lg`  [testes]
**Descrição:**
- O `<aside id="ticket-details">` com `sheet` ligado hoje é `fixed inset-0` (tela cheia).
- Abaixo de `lg`, ele passa a usar o visual da `.sheet` por `data-sheet`: embaixo, até 88 %, alça e véu próprio (um elemento irmão que fecha a folha ao toque).
- Fica como hoje:
  - o `x-trap` e o Esc (`closeSheet`);
  - o botão "Voltar à conversa", que passa a se chamar "Fechar";
  - a convivência com um `<dialog>` por cima (`modal`).
- Entre `lg` e `xl` (1024 a 1279 px), continua a tela cheia de hoje.
- O Histórico usa o mesmo componente e herda a folha.
**Critérios:**
- [x] A 390, "Detalhes" abre a folha. Esc, o toque no véu e o "Fechar" fecham a folha e devolvem o foco ao botão que a abriu.
- [x] O foco fica preso na folha, e uma confirmação ou o Ctrl+K aberto por cima recebe o Tab (regra de hoje).
- [x] O Histórico a 390 abre e fecha os detalhes do mesmo jeito; a 1280, nada muda nas duas telas.
**Feito (11/12):** véu `div` irmão (`lg:hidden`), classe `sheet` no `<aside>` (altura `fit-content`), "Fechar" com ícone x-mark; sem teste novo (véu é `sheet = false` no HTML). Capturas `28-*.png`. Nova conversa ganhou `.inbox-modal`.
**Verificação:** `tests/js/ticket-details-trap`, `tests/js/storage-blocked`, `--filter "TicketDetailsBlocks|InboxHeader|HistoryPage"`; DevTools a 390, 1100 e 1280 (Inbox e Histórico).
**Arquivos:** `components/ticket-details.blade.php`, `resources/js/ticket-details.js`, `app.css`
**Testes que mudam:** conferir `InboxHeaderTest` e `TicketDetailsBlocksTest` (o texto "Voltar à conversa"); `ticket-details-trap.test.mjs` se o véu entrar no estado.
**Depende de:** 27
**Tamanho:** S

### Checkpoint I (26 a 28): padrões de celular
- [ ] Suíte, PHPStan, Pint e build verdes.
- [ ] `conferente-visual` a 390 e 768, nos temas claro e escuro, com toque: alvos, as três folhas e os detalhes (Inbox e Histórico).
- [ ] O dono olha a folha (largura a 768: decisão 9).

## Tarefa 29: Arrastar a folha para fechar
**Descrição:**
- Novo `resources/js/sheet-drag.js`, com um ouvinte delegado no documento: `pointerdown` na faixa da alça de `.sheet` ou `[data-sheet]`.
- A folha acompanha o dedo, só para baixo.
- Ao soltar, ela fecha se passou de um limite (por exemplo, 25 % da altura ou um gesto rápido); se não passou, volta ao lugar.
- **Fechar:**
  - no `<dialog>`, dispara o mesmo `cancel` do Esc (a guarda de texto do `inboxModal` vale) e fecha só se ninguém o impediu;
  - no `<aside>`, dispara um evento que o `ticketDetails` escuta.
- Com `prefers-reduced-motion`, não há animação de volta.
- A regra de decisão (distância, velocidade, altura → fecha ou volta) fica numa função pura, testada em `tests/js`.
**Critérios:**
- [x] Arrastar além do limite fecha as três folhas e a dos detalhes.
- [x] Com texto digitado no Transferir ou no Encerrar, a folha volta e mostra o aviso.
- [x] Rolar o conteúdo da folha não a arrasta: só a faixa da alça arrasta.
**Verificação:** `tests/js/sheet-drag` (novo) e `tests/js/inbox-modal`; DevTools a 390 com toque.
**Arquivos:** `resources/js/sheet-drag.js`, `resources/js/app.js`, `tests/js/sheet-drag.test.mjs`, `resources/js/ticket-details.js`
**Depende de:** 28
**Tamanho:** S

## Tarefa 30: Voltar do sistema (decisão 6)  [testes] [doubt]
**Descrição:**
- **Antes de escrever código:**
  - conferir no Chrome do Android (ou com o DevTools emulando) se o voltar já fecha o `<dialog>` modal (close watcher);
  - conferir como o `wire:navigate` trata o `popstate`.
- **Com a opção A**, só abaixo de `lg`:
  - abrir a conversa empurra uma entrada no histórico (`?ticket=ID`, que o `Inbox::mount` já lê);
  - abrir a folha dos detalhes empurra outra;
  - o voltar desfaz na ordem inversa: fecha a folha, fecha a conversa (`deselect`) e por fim sai.
- O botão Voltar da tela e o "Fechar" da folha consomem a própria entrada, para o histórico não acumular.
**Critérios:**
- [x] Na conversa com a folha aberta, o voltar fecha a folha; o segundo volta à Fila; o terceiro sai do Inbox.
- [x] Trocar de conversa pela Fila não empilha uma entrada por ticket.
- [x] Recarregar com `?ticket=ID` abre o ticket só se a pessoa pode vê-lo (regra de hoje), e o `wire:navigate` para outra tela e de volta não entra em laço.
**Verificação:** `--filter "InboxTest|InboxHeader"` + `tests/js/open-ticket` + `tests/js` da regra de histórico (nova); DevTools a 390, com navegação real.
**Arquivos:** um JS novo de histórico (ex.: `resources/js/inbox-history.js`) e `resources/js/app.js`, `resources/js/ticket-details.js`, `livewire/inbox/inbox.blade.php`, um teste em `tests/js`
**Testes que mudam:** conferir `open-ticket.test.mjs` e `navigate-focus.test.mjs`.
**Depende de:** 29
**Tamanho:** M

### Correções dos checkpoints I e J (11/12)
- [x] Nova conversa fecha (X, Cancelar, Esc, véu, arrasto; vazia e com texto; 390 e 1280) sem 500: `inboxModal` só chama `closePanel` no form marcado `data-releases-panel` (Transferir e Encerrar). Teste JS visto falhar antes.
- [x] Alvos de 44 px no toque: cartões de rádio dos modais, contatos da Nova conversa, reações e itens do menu "Ações da mensagem".
- [x] Nova conversa abre com o foco na busca; ao fechar o foco volta ao botão "Nova conversa".
- [x] Voltar do sistema até a Fila devolve o foco ao card da conversa que estava aberta. Corrida achada e coberta por teste: folha aberta antes da primeira leitura do histórico gravava uma só entrada (nível 2) e o primeiro voltar caía na Fila.
- [x] Folha: shadow-3, entrada de baixo para cima em 320 ms; em reduced-motion nenhuma transição (inclusive `::backdrop`).
- [ ] Gaveta lateral no celular não fecha com Esc (o Flux não trata Esc nela); a gaveta sai na T32 (decisão 1), não mexi.

### Checkpoint J (29 e 30)
- [ ] Suíte e `tests/js` verdes.
- [ ] Doubt-driven sobre a tarefa 30.
- [ ] `conferente-visual` a 390 e 768, claro e escuro, com toque: arrastar as quatro folhas e usar o voltar do navegador na sequência folha → conversa → Fila.

## Tarefa 31: Barra superior do celular (56 px)  [testes] [doubt]
**Descrição:**
- O `flux:header lg:hidden`, que hoje só tem a gaveta, vira a barra de 56 px:
  - monograma ou logo da empresa;
  - título da tela;
  - busca (o mesmo `data-palette-open` do Ctrl+K);
  - sino.
- A gaveta sai ou fica conforme a decisão 1.
- **Um sino só carregado por página:** os ids `alerts-audio-enable` e `alerts-audio-status` são únicos, e não há consultas em dobro. Sugestão: `lazy` nos dois lugares, porque a cópia escondida por `display: none` nunca carrega.
- O título vem do `$title` da página. Na Fila, o "Fila" do cabeçalho da lista fica só para leitor de tela abaixo de `lg`, para não repetir.
**Critérios:**
- [x] A 390 e a 768: barra de 56 px com marca, título, busca e sino, cada alvo com 44 px; o sino abre a lista de alertas dentro da tela.
- [x] No HTML de qualquer tela há um só `id="alerts-audio-enable"` em uso, e um alerta novo (`BroadcastNotificationCreated`, que o `Bell` escuta) gera uma requisição de sino, não duas (no celular e no desktop).
- [x] A 1280, nada muda no menu lateral.
**Verificação:** `--filter "Sidebar|Bell|AccountMenu|Navigation"`; DevTools a 390, 768 e 1280 (aba Rede ao chegar um alerta).
**Arquivos:** `layouts/app/sidebar.blade.php`, `livewire/alerts/bell.blade.php` (se o painel precisar abrir de outro lugar), `livewire/inbox/queue.blade.php` (título), `app.css`
**Testes que mudam:** `SidebarTest` (gaveta e `lg:hidden`), `BellTest` e `BackupRestoredBellTest`, se conferirem o lugar do sino.
**Feito (11/12):** gaveta mantida até a Tarefa 32 (sem ela o celular ficaria sem navegação); `lazy` nos dois sinos, o do menu lateral escondido abaixo de `lg`; título da Fila (`#[Title]`) e `h1` só para leitor de tela abaixo de `lg`; painel do sino recua para caber na tela (`bell-position.js`).
**Depende de:** 26
**Tamanho:** M

## Tarefa 32: Barra inferior (68 px) e "Mais"  [testes] [doubt]
**Descrição:**
- **Barra:** abaixo de `lg`, a barra inferior tem Fila, Contatos, Histórico e Mais, com ícone e rótulo, `aria-current` no destino ativo e alvo de 44 px.
- **Selo da Fila:** decisão 3. Sai de uma instância de `QueueItem` só carregada no celular, sem dobrar consultas no desktop.
- **"Mais":** abre uma `.sheet` com os itens da decisão 2, por papel, lidos de `Navigation`.
- **Quando some:** na conversa (`body:has([data-open-ticket]…)`) e debaixo das folhas. Com a decisão 4 na opção A, a barra superior também some na conversa.
- **Alturas:** `layouts/inbox` e `layouts/app` descontam as barras e a área segura (`viewport-fit=cover` no `<meta viewport>` e `env(safe-area-inset-bottom)`).
**Critérios:**
- [x] Atendente, supervisor e admin veem no "Mais" só o que podem abrir, e o destino aberto fica marcado.
- [x] A barra não aparece na conversa nem por cima de uma folha. A lista da Fila e as telas comuns rolam até o fim sem ficar atrás da barra.
- [x] O selo da Fila muda ao vivo quando um SLA estoura.
**Feito (11/12):** `Navigation::more()` e `isCurrent()` (testados por papel e por rota); `QueueItem` com `bar` (lazy, só o vermelho, mesmo número do menu lateral, teste novo); barra `layouts/app/bottom-bar.blade.php` + `components/bottom-bar/`; gaveta removida (`flux:sidebar` escondido abaixo de `lg`); alturas por `--top-bar-h`/`--bottom-bar-h` no `body` (zeram no desktop e dentro da conversa do Inbox e do Histórico); `viewport-fit=cover` e `safe-area-inset-bottom` na barra, no compositor e nas folhas.
**Verificação:** `--filter "Sidebar|Navigation|QueueItem|SplitLayout"`; DevTools a 390 e 768 (Fila, Contatos, Configuração e conversa aberta).
**Arquivos:** `layouts/app/sidebar.blade.php`, `layouts/inbox.blade.php`, `layouts/app.blade.php`, `partials/head.blade.php`, `app.css` (o "Mais" num partial novo, se a sidebar crescer demais)
**Testes que mudam:** `SidebarTest::test_telas_de_altura_fixa_descontam_o_cabecalho_mobile_para_a_pagina` (confere a string `h-[calc(100dvh-3.5rem)]`; trocar por estado se der), `QueueItemTest` (cenário do selo da barra) e `ViewConventionsTest` (se entrar botão cru).
**Depende de:** 27, 31
**Tamanho:** M

### Checkpoint K (31 e 32): shell
- [ ] Suíte, PHPStan, Pint e build verdes.
- [ ] Doubt-driven sobre as tarefas 31 e 32: instância única do sino e do item da Fila, e as alturas.
- [ ] `conferente-visual` a 390 e 768, claro e escuro, com toque, com os três papéis:
  - navegar pela barra inferior e pelo "Mais";
  - faixas globais: WhatsApp desconectado e "Reconectando" logo abaixo da barra de cima, sem esconder a lista nem o compositor;
  - Fila vazia ("Ninguém esperando") e filtro sem resultado cabendo na tela.

## Tarefa 33: Fila no celular (Tela 1)  [testes]
**Descrição:**
- Abaixo de `lg`, o botão "Nova conversa" (`pencil-square`) sai do cabeçalho da Fila e vira um botão flutuante de 56 px (`radius` 18), acima da barra inferior. Ele dispara o mesmo `start-conversation`.
- A linha 1 fica com a urgência e a densidade; a busca, a etiqueta, a Automação e a ordem ficam na linha 2, com 44 px no toque (tarefa 26).
- O card a 390: a linha 3 (estado, setor, etiquetas, responsável) não vaza nem corta; até 6 etiquetas e depois "+N" (regra da Fase 2).
**Critérios:**
- [x] A 390, um só "Nova conversa" visível (o flutuante), que não cobre o último card (a lista reserva o espaço) e abre a folha da Nova conversa.
- [x] O cabeçalho da Fila cabe em 3 linhas a 390, sem rolagem horizontal.
- [x] A 1280, o cabeçalho é o da tarefa 13b.
**Verificação:** `--filter "Queue|NewConversation|DeferredWindows"` + `tests/js/new-conversation-replay`; DevTools a 390 e 768.
**Arquivos:** `livewire/inbox/queue.blade.php`, `livewire/inbox/queue-card.blade.php`, `app.css`
**Testes que mudam:** conferir `NewConversationModalTest` e `DeferredWindowsTest` (contam o gatilho "Nova conversa"?).
**Depende de:** 27, 32
**Tamanho:** S

## Tarefa 34: Cabeçalho da conversa no celular (Tela 2, decisões 4 e 5)  [testes]
**Descrição:**
- Abaixo de `lg`, o cabeçalho vira uma barra de duas linhas no máximo (hoje são 4 a 390).
- **Linha 1:**
  - Voltar;
  - avatar e nome com selo (tocar abre os detalhes);
  - o primário da decisão 5 (Encerrar, para a dona);
  - `ellipsis-vertical` "Mais ações e detalhes", com o menu da decisão 5.
- **Linha 2:** espera com SLA e protocolo. Telefone, setor e responsável ficam na folha de detalhes.
- No desktop, o cabeçalho da Fase 2 não muda. Os botões que mudam de lugar só no celular não podem ficar duas vezes no leitor de tela: o duplicado escondido usa `hidden`, não só cor ou posição.
**Critérios:**
- [x] A 390, nos estados sem dono, meu, de outro, na Automação e encerrado: no máximo 2 linhas, todo alvo com 44 px e nome inteiro ou com reticências, sem empurrar o primário para fora.
- [x] O menu só oferece o que a pessoa pode fazer (as mesmas regras de `$canTransfer` e `$canClose` e do menu "Mais ações" de hoje).
- [x] O anúncio do SLA ("SLA estourado") continua só quando muda.
**Verificação:** `--filter "InboxHeader|InboxHeaderLine|MuteSlaAlarm|InboxRouting|ClaimOnReply"`; DevTools a 390 e 768 nos 5 estados.
**Arquivos:** `partials/header.blade.php`, `components/conversation-header-line.blade.php`, `app.css`
**Testes que mudam:** `InboxHeaderTest` (Voltar, Detalhes, `header-transfer`, `header-more-menu`) e `InboxHeaderLineTest`.
**Depende de:** 33
**Tamanho:** M

## Tarefa 35: Detalhes no celular com Transferir e Encerrar (Tela 3, decisão 5)  [testes]
**Descrição:**
- Na folha de detalhes do Inbox (não no Histórico, que é só leitura), Transferir e Encerrar entram no topo como botões de 48 px. Eles usam o mesmo `openPanel`, a mesma autorização e só aparecem para quem pode.
- Tocar num deles fecha a folha de detalhes e abre a folha da ação.
- Ordem abaixo: etiquetas, ticket (com telefone, setor e responsável, que saíram do cabeçalho na tarefa 34) e atendimentos anteriores.
**Critérios:**
- [x] Os botões só aparecem com `$canTransfer`/`$canClose` e nunca no Histórico.
- [x] Ao fechar a folha da ação, o foco vai para um elemento visível da conversa.
- [x] A 1280 (coluna de detalhes), os botões não aparecem: o cabeçalho já os tem.
**Verificação:** `--filter "TicketDetailsBlocks|InboxPanelSelects|InboxRouting|HistoryPage"`; DevTools a 390.
**Arquivos:** `components/ticket-details.blade.php`, `livewire/inbox/inbox.blade.php` (passar `$canTransfer` e `$canClose`), `resources/js/ticket-details.js`
**Testes que mudam:** `TicketDetailsBlocksTest` (ordem dos blocos).
**Depende de:** 34
**Notas (11/12):** botões de 48 px só abaixo de `lg` (`.sheet-action` no app.css); foco volta ao gatilho visível pelo `modalClosed` (ação) e pelo `closeSheet` do voltar do sistema (`ticket-details.js`); ordem dos blocos e telefone em Contato não mudaram.
**Tamanho:** S

### Checkpoint L (33 a 35)
- [ ] Suíte, PHPStan, Pint e build verdes.
- [ ] `conferente-visual` a 390 e 768, claro e escuro, com toque: Fila, os 5 estados do cabeçalho, o menu "Mais ações e detalhes" e a folha de detalhes com Transferir e Encerrar.

#### Correções dos Checkpoints K e L (11/12)
- [x] X "Fechar" dos modais e folhas do Flux: ink-3 (claro 6,02:1, escuro 6,39:1; era 2,62:1), ink ao passar o mouse.
- [x] Folha "Mais": o foco abre no primeiro item e o fechamento devolve o foco ao botão "Mais".
- [x] Ticket encerrado: só a faixa "Encerrado" (o rodapé "Somente leitura" saiu); a 390 a faixa tem 2 linhas, e o resumo fica só nos Detalhes.
- [x] Histórico a 390: o `<h1>` fica só para leitor de tela abaixo de `lg`.
- [x] Minha conta › Aparência a 390: sem os ~45 px em branco antes das abas.
- [x] `InboxHeaderTest`: o teste de Transferir/Encerrar (assertSee) saiu; a regra fica provada em `TicketDetailsBlocksTest` (a mutação de abrir `canTransfer`/`canClose` derruba 3 cenários).
- Aguardam decisão do dono (não mexidos): barra superior fixa ao rolar e o topo da Fila no celular.

## Tarefa 36: Compositor de uma linha (decisões 7 e 8)  [testes]
**Descrição:**
- Abaixo de `lg`, o compositor fica em uma linha: anexar, texto, respostas rápidas (o "+" de hoje) e microfone, que vira um enviar redondo quando há texto.
- O segmentado Mensagem/Nota privada e o Mencionar seguem a decisão 8.
- A dica "Enter envia · Shift+Enter…" some no toque. Em nota, "Só a equipe vê" continua.
- No toque, o Enter segue a decisão 7 (opção A: quebra a linha, e o envio é pelo botão). As listas do `/` e do `@` continuam escolhendo com Enter.
- A barra de assumir ("Sem responsável · Assumir", "Conversa de Paula · Assumir de Paula") cabe em uma linha a 390, com o botão de 44 px.
**Critérios:**
- [x] No toque, o Enter quebra a linha (opção A) e o botão envia; no desktop, o Enter envia como hoje.
- [x] Com uma lista do `/` ou do `@` aberta, o Enter escolhe o item nos dois.
- [x] A 390, a linha do compositor tem todos os alvos de 44 px e o campo com pelo menos 160 px de largura; o modo nota continua `warn-soft` com "Salvar nota".
**Verificação:** `--filter "InboxComposerLayout|InboxComposerMode|InboxQuickReplies|ClaimOnReply"` + `tests/js/composer-*`; DevTools a 390 e 768.
**Arquivos:** `partials/composer.blade.php`, `resources/js/composer-mode.js`, `app.css`, `tests/js/composer-*.test.mjs`
**Testes que mudam:** `InboxComposerLayoutTest`, `InboxComposerModeTest` (dica e emoji) e o teste de Enter em `tests/js`.
**Depende de:** 35
**Tamanho:** M

## Tarefa 37: Toast no celular
**Descrição:**
- O `margin-bottom: 8.5rem` fixo do toast (`app.css:282`) passa a depender do que está embaixo:
  - acima do compositor de uma linha, na conversa;
  - acima da barra inferior, na Fila e nas outras telas;
  - o de hoje, no desktop.
- Largura até 360 px, menos 2 rem de margem.
**Critérios:**
- [x] A 390, o toast "Transferido para…" e o "Nota apagada." (com "Desfazer") não cobrem o campo nem a barra inferior. (Altura real do rodapé por ResizeObserver em `toast-position.js`; o X ganha "Fechar".)
- [x] A 1280, nada muda. (Exceção: o rodapé real tem 153 px, não 105; o toast sobe 17 px a mais e deixa de tocar o compositor.)
**Verificação:** DevTools a 390 (transferir, apagar nota), 768 e 1280.
**Arquivos:** `app.css`
**Depende de:** 36
**Tamanho:** XS

### Correções do Checkpoint M (11/12)
- [x] Voltar depois de recarregar uma conversa aberta por `wire:navigate`: o `seed` reescreve também `alpine.url` (`inbox-history.js`, teste JS novo).
- [x] Fila do menu lateral também `lazy` (uma instância por página no celular; `alerts-refresh` caiu de 2 para 1 instância de `queue-item`); selo da barra é o de estourados (`badge`); prova do `lazy` do sino e do menu ⋮ do cabeçalho.
- [x] Nova conversa: o aviso "Há texto digitado…" some ao fechar o modal (teste JS).
- [x] Folha "Mais" com nome (`aria-labelledby`) e botão "Mais" com `aria-current` quando uma tela dele está ativa.
- [x] O título dos modais e folhas reserva o lugar do X.
- [x] O voltar do sistema fecha a folha aberta (Transferir, Encerrar, Nova conversa, Mais) abaixo de `lg` (`sheet-history.js`, testes JS); desktop intocado.
- [x] Abas de Configuração a 390: rolam na horizontal, sem a barra de rolagem solta.
- [x] Botão de recolher o menu lateral: já tem nome ("Recolher ou expandir menu", via tooltip `aria-labelledby`), conferido no Chrome; nada a mudar.

### Checkpoint M (fim da Fase 3)
- [ ] Suíte, PHPStan, Pint e build verdes.
- [ ] `accessibility-engineering` a 390 com toque: leitor de tela na barra inferior, no "Mais", nas folhas e no cabeçalho da conversa; `prefers-reduced-motion` sem animação de folha.
- [ ] `conferente-visual` no Inbox inteiro a 390 e 768, claro e escuro, com toque, contra os achados dos checkpoints A, F e H.
- [ ] `revisor` (Opus) no diff da Fase 3.
- [ ] Atualizar o `05-inventario.md` (itens de celular).
- [ ] Sem PR: a PR única sai depois da Fase 4 (decisão do dono, 10/12).

# Tarefas: Redesenho · Fase 4 (Demais telas, desktop e celular)

**Skills e ordem.**
- Skills: `incremental-implementation`, `frontend-ui-engineering` e `test-driven-development`. Conferir com `browser-testing-with-devtools` e `accessibility-engineering`. [doubt] usa `doubt-driven-development` (no pedido ao `revisor`).
- O `implementador` faz uma tarefa por chamada, em sequência: quase todas dividem `app.css`, e as de Configuração dividem `settings-page`.
- As 36 decisões estão tomadas (`plan.md` › Fase 4 › "Decisões do dono (11/12, Fase 4)"): **nenhuma tarefa espera decisão das 36.** As escritas para a recomendada valem como estão; as que a decisão mudou (1, 25, 30 e 31, e o topo da Fila da Fase 3) foram reescritas em 11/12: 41 a 41e, 45c, 45d, 64a a 65, 74, 76 a 76c.
- Ficam as perguntas P1 a P6 (casos extremos, `plan.md` › "Perguntas em aberto da Fase 4"): cada tarefa que depende de uma está escrita para a recomendada e cita a pergunta. Elas tocam a 41, 41c, 45c, 64a, 64c, 64, 64f e 74. Só a 64c espera resposta (P1 muda quem recebe conversa); as outras podem começar.
- Ordem sugerida: sino (41 a 41e, 45c) primeiro; a Equipe no servidor (64a a 64d) logo depois, por ser o que mais arrisca; depois a ordem do arquivo.

**Índice por tela.** Globais 38–40 · Shell e sino 41–45d · Acesso 46, 48, 49, 49b · Erros 47 · Minha conta 50–54 · Instalação 55–57 · Contatos 58–60 · Histórico 61–63 · Equipe 64a–65 · Relatórios 66–68b · Auditoria 69–70 · Automação 71–74 · Configuração 75–83.

**Marcas.**
- **[testes]:** muda comportamento ou mexe em testes que já existem; o `revisor-de-testes` entra antes. Teste que só confere CSS ou marcação (classe, `data-`, estrutura) sai em vez de ser reescrito (CLAUDE.md).
- **[doubt]:** regra, dado, histórico do navegador ou concorrência; usar `doubt-driven-development`.

**Medição.**
- Quatro larguras: 1280 e 1920 (mouse), 390 e 768 com emulação de toque (DevTools › dispositivo móvel). Claro e escuro. Como chegar a cada tela (erros, instalação, duas etapas, papéis): `plan.md` › Fase 4 › "Como chegar às telas".
- Tarefa só visual se verifica no checkpoint; teste novo só para comportamento.

**Testes citados.** As listas de testes e os filtros vêm de grep e do CodeGraph; ainda não foram rodados.

## Tarefa 38: Estado vazio com ilustração  [testes]
**Descrição:**
- `components/empty-state.blade.php`: no lugar do ícone no círculo `muted`, uma ilustração SVG inline de balões (`accent-soft` e `line-strong`, `aria-hidden`, cerca de 96 px), título 16/600 em `ink` e frase 14 em `ink-2`.
- O modo `compact` (Fila, sino) continua com o ícone. A prop `icon` continua aceita (as telas não mudam a chamada).
**Critérios:**
- [x] As 13 telas que usam o componente mostram a ilustração sem mudar a chamada; o `compact` não muda.
- [x] Frase com ≥ 4,5:1 sobre `canvas` e `surface` nos dois temas.
- [x] A 390 a ilustração e o texto cabem sem rolagem horizontal.
**Verificação:** `--filter "EmptyState"`; DevTools (Contatos com busca sem resultado, Auditoria sem eventos, Relatórios "Hoje").
**Arquivos:** `resources/views/components/empty-state.blade.php`, `app.css` (se a ilustração usar classe)
**Testes que mudam:** `EmptyStateTest` (`test_icone_fica_num_circulo_fora_do_compacto` e `test_circulo_do_icone_usa_o_fundo_muted_visivel_no_tema_claro` conferem marcação: sair); `EmptyStateScreensTest` continua.
**Decisões:** nenhuma.
**Tamanho:** S

## Tarefa 39: Skeleton no formato do conteúdo (decisão 3)  [testes]
**Descrição:**
- `x-skeleton-rows` ganha a prop `shape`: `list` (o de hoje: avatar e duas barras), `table` (linhas de 44 px com 3 a 4 barras), `cards` (blocos de `radius-lg`) e `stats` (4 cartões de número).
- Brilho próprio de 1,4 s no lugar do `animate="pulse"` do Flux; parado em `prefers-reduced-motion`.
- Aplicar (opção A) onde já há `wire:loading`: Contatos (`table`), Histórico (`list`), período de Relatórios (`stats` e `cards`) e filtros da Auditoria (`table`).
- Outras opções: B acrescenta `lazy` em Equipe, Relatórios e Auditoria (com o skeleton como `placeholder`); C para no componente.
**Critérios:**
- [x] Mudar a busca, o período ou um filtro nessas telas mostra o skeleton no formato do conteúdo, sem spinner de página.
- [x] Com reduced-motion, nada anima.
- [x] O skeleton continua escondido do leitor de tela.
- [x] (Correção do checkpoint N) Skeleton de Relatórios ocupa a largura toda (o `wire:loading` o deixava `inline-block`; `w-full`); Contatos usa `table`, também a 390; o Livewire só esconde `wire:loading.delay` exato, então `.block` junto de `.delay` não serve.
**Verificação:** `--filter "SkeletonRows|ContactsIndex|HistoryFilters|AuditPage|ReportsMarkup"`; DevTools com a rede lenta (Slow 3G).
**Arquivos:** `components/skeleton-rows.blade.php`, `app.css`, `livewire/reports/index.blade.php`, `livewire/audit/index.blade.php` (Contatos e Histórico já usam)
**Testes que mudam:** `SkeletonRowsTest` (conferir se só confere marcação).
**Depende de:** 38
**Tamanho:** S

## Tarefa 40: Estado de erro de carregamento (decisão 2)  [testes] [doubt]
**Descrição:**
- Um componente `x-load-error` no visual do estado vazio: ícone em `danger-soft`, "Não deu para carregar…", "Nada se perdeu." (ou o texto da decisão 16) e o botão "Tentar de novo".
- Opção A: um ouvinte global (`resources/js/load-error.js`, registrado no `app.js`) no gancho de requisição do Livewire. Com status ≥ 500 ou sem rede, cancela o aviso padrão e mostra o estado de erro no componente que fez a requisição; "Tentar de novo" repete a ação (`$refresh`). O 419 e o 422 seguem o caminho de hoje.
- A regra (status → mostra ou não) fica numa função pura testada em `tests/js`.
- Outras opções: B só cria o componente para quem usar; C, a tarefa sai.
**Critérios:**
- [x] Com o servidor devolvendo 500 numa ação (ex.: filtro de Auditoria), a tela mostra o estado de erro e "Tentar de novo" refaz a ação quando o servidor volta.
- [x] Erro de validação e sessão expirada (419) não caem no estado de erro.
- [x] Nenhum texto digitado se perde (os campos ficam como estavam).
- [x] Sem o `<template>` do aviso na página (Acesso, erros) o erro segue o tratamento padrão do Livewire (sem `preventDefault`).
- [x] Com o aviso de reinício do sistema na página, 502/503/504, 404 do proxy e rede caída ficam com ele; o estado de erro só cobre 500 e similares.
- [x] (Correção do checkpoint N) Depois do "Tentar de novo" o foco vai para o componente (não para o body); se falhar de novo, volta ao botão. O 419 pergunta em português ("Esta página expirou. Quer recarregar a página?") e recarrega ao confirmar.
**Verificação:** `tests/js/load-error.test.mjs` (novo) e `tests/js/livewire-fetch`; DevTools (Network › bloquear a URL `/livewire/update`).
**Arquivos:** `resources/js/load-error.js`, `resources/js/app.js`, `components/load-error.blade.php`, `tests/js/load-error.test.mjs`
**Depende de:** 38
**Tamanho:** M

### Checkpoint N (38 a 40): estados globais
- [ ] Suíte, `tests/js`, PHPStan, Pint e build verdes.
- [ ] Doubt-driven sobre a 40 (o que o gancho cancela e o que deixa passar).
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro: vazio em Contatos, Auditoria e Relatórios; skeleton com rede lenta; estado de erro com `/livewire/update` bloqueado; reduced-motion.

## Tarefa 41: Sino com "Agora": estados do servidor (decisão 1)  [testes] [doubt]
**Descrição:**
- A fonte dos estados continua no `Banner` (montado sempre nos layouts `app` e `inbox`, sem `lazy`), que já calcula canais caídos (`ConnectionState::down()`), estourados da pessoa (`AlertRecipients::breachedFor`), `canSeeChannels` e o `mute`. Ele passa a publicar isso num store do Alpine (`alertState`: canais caídos com a assinatura `downSignature`, número de estourados, `canSeeChannels`) a cada render. O sino não pode ser a fonte: é `lazy`, tem duas cópias (`sidebar.blade.php:18` e `:66`) e some dentro da conversa no celular.
- A faixa continua desenhada nesta tarefa (sai na 41d), para o app não ficar sem aviso entre as tarefas.
- Painel do sino: seção **"Agora"** acima da lista (que passa a se chamar "Recentes"), desenhada no navegador a partir do store:
  - "WhatsApp desconectado: <canais>" (`danger`) com "Silenciar som" (15 min / 1 h, chama `Banner::mute`, qualquer papel) e "Ver canais" (só admin). O "Silenciar" é chamada ao servidor: só existe nesta linha;
  - "N conversas fora do SLA" (`danger`) com "Abrir na Fila" (o mesmo destino do "Abrir" da faixa de hoje);
  - estado some sozinho quando resolve; não tem "lido" nem "Dispensar".
- Ponto vermelho de 8 px no botão do sino com qualquer estado de "Agora"; o nome acessível diz "problema ativo" separado do número de não vistos.
- O som repetido (`alerts.js:162-165`, `STATES`) passa a ler o store, não `[data-alert]` da faixa.
- A regra "quais estados valem e se o ponto acende" fica numa função pura em `alerts-rules.js`.
- Perguntas P3 e P6 (`plan.md`): escrita para as recomendadas (o evento continua em "Recentes" junto do estado; dentro da conversa no celular não entra aviso novo).
**Critérios:**
- [x] Com um canal caído, qualquer papel vê o estado em "Agora" e o ponto vermelho em qualquer tela; abrindo direto uma conversa a 390 (barra superior e sino escondidos), o som vale e, ao voltar à Fila, o ponto já está aceso. "Ver canais" só para admin; silenciar 15 min / 1 h cala o som e o estado continua.
- [x] SLA: o estado mostra os estourados que a pessoa vê (regra de `breachedFor`) e some ao zerar, sem recarregar.
- [x] O som repetido toca e para nas mesmas condições de hoje (canal caído, SLA estourado).
**Verificação:** `--filter "Banner|Bell|ConnectionState|ChannelDownGrace|AlertRecipients"` + `tests/js/alerts-rules`; DevTools (canal desconectado, ticket estourado, conversa aberta a 390).
**Arquivos:** `livewire/alerts/banner.blade.php` (publica o store), `livewire/alerts/bell.blade.php` ("Agora" e ponto), `resources/js/alerts.js` (store e `STATES`), `resources/js/alerts-rules.js`, `tests/js/alerts-rules.test.mjs`
**Testes que mudam:** `BannerTest`: os cenários de regra (canal caído para qualquer papel, SLA só de quem toca, silenciar 15/60, "Ver canais" só admin) passam a conferir o estado do componente (`assertViewHas`, propriedades), não `data-alert`; `BellTest` não muda a regra do visto.
**Depende de:** 38
**Tamanho:** M

## Tarefa 41b: "Sem conexão com o servidor" no sino (decisão 1)  [testes] [doubt]
**Descrição:**
- Com o servidor fora, o Livewire não redesenha: este estado vive só no navegador. O `alerts.js` já calcula a fase (`connectionPhase`, carência de 30 s em `RECONNECT_GRACE_MS`); passa a escrevê-la no store `alertState` em vez de mostrar `#alerts-offline`/`#alerts-reconnecting` (os dois nós saem da faixa).
- "Reconectando" (primeiros 30 s): nada aparece (sem linha, ponto ou toast).
- Depois de 30 s: linha "Sem conexão com o servidor" (`danger`) em "Agora" e o ponto vermelho; somem sozinhos quando a conexão volta. O `alerts-refresh`/`realtime-reconnected` da volta continua.
**Critérios:**
- [x] Com o Reverb parado, nada nos primeiros 30 s; depois, a linha e o ponto; ao religar, somem sem recarregar.
- [x] O som do "sem conexão" segue a regra de hoje (toca na fase `down`).
- [x] `wire:navigate` durante a queda mantém a fase (o store vive fora do `body`).
**Verificação:** `tests/js/alerts-rules` (cenário novo do estado de conexão no store) + `--filter "AlertsPayload|Banner"`; DevTools com o Reverb parado.
**Arquivos:** `resources/js/alerts.js`, `resources/js/alerts-rules.js`, `livewire/alerts/bell.blade.php`, `livewire/alerts/banner.blade.php` (tira os dois nós), `tests/js/alerts-rules.test.mjs`
**Testes que mudam:** `AlertsPayloadTest` (`assertSee('id="alerts-offline"')`: sai); `BannerTest:391-398` (nós de conexão: sai).
**Depende de:** 41
**Tamanho:** S

### Checkpoint O (41 e 41b): "Agora" no sino
- [ ] Suíte, `tests/js`, PHPStan, Pint e build verdes.
- [ ] Doubt-driven sobre a 41 e a 41b: fonte do som sem a faixa, sino `lazy` ou escondido, quem vê cada estado, servidor fora.
- [ ] `conferente-visual` em 1280 e 390 (toque), claro e escuro, com os três papéis: canal caído, SLA estourado, Reverb parado mais de 30 s; ponto e "Agora" abrindo direto uma conversa a 390.

## Tarefa 41c: Toast que fica na queda (decisão 1)  [testes] [doubt]
**Descrição:**
- Quando o WhatsApp cai (assinatura nova: canal e `down_since`, a `downSignature` de hoje) ou o servidor passa de 30 s fora (`droppedAt`), aparece um toast `danger` que não some sozinho (`role="alert"`, botão "Fechar"). Fecha quando a pessoa fecha ou quando a ocorrência resolve.
- Uma vez por ocorrência, contada pelo **fechar**, não pelo mostrar: enquanto a ocorrência vale e ninguém fechou, o toast aparece em toda aba e volta depois de F5 e `wire:navigate`. Ao fechar, a assinatura vai para o `localStorage` (a mesma ideia do `alert-dismiss.js`; reaproveitar o que der antes de a 41d apagar a dispensa) e o evento `storage` fecha o toast nas outras abas. Queda nova (outro canal, ou o mesmo de novo) mostra de novo.
- WhatsApp: "WhatsApp desconectado: <canais>", com "Ver canais" (admin). Servidor: "Sem conexão com o servidor". O do servidor nasce no navegador (o servidor está fora).
- Flux: `duration: 0` mantém o toast aberto (documentação do Flux, conferida no Context7). Se o Flux não fechar um toast específico por código, usar um elemento próprio no visual do toast (Fase 1) e com o `toast-position.js` (acima do compositor no celular).
- O som de hoje não muda.
- A regra "mostra ou não" (assinatura atual × já fechada) é função pura em `alerts-rules.js`.
**Critérios:**
- [x] Canal cai: o toast fica até a pessoa fechar ou o canal voltar; F5, `wire:navigate` e outra aba continuam mostrando enquanto não fechado; fechado numa aba, fecha nas outras e não volta para a mesma queda.
- [x] Servidor fora há mais de 30 s: o toast aparece e fecha sozinho quando a conexão volta.
- [x] O leitor de tela anuncia uma vez; o foco não muda; a 390 o toast fica acima do compositor.
**Verificação:** `tests/js/alerts-rules` (regra nova) + `tests/js/toast-position`; DevTools (canal caído, Reverb parado, F5, duas abas, 390 com o compositor).
**Arquivos:** `resources/js/alerts.js`, `resources/js/alerts-rules.js`, `tests/js/alerts-rules.test.mjs`, `app.css` (só se o toast for próprio)
**Depende de:** 41b
**Tamanho:** M

## Tarefa 41d: As faixas globais saem (decisão 1)  [testes]
**Descrição:**
- `banner.blade.php` deixa de desenhar faixas: fica o que alimenta o store e a região `role="alert"` vazia e sempre presente (para o anúncio da queda). Some o `-mx-6 -mt-6` dos layouts `app` e `inbox` e a prop `inset`.
- Sai o "Dispensar avisos": `alert-dismiss.js` (e o import no `app.js`) e `DISMISSALS` em `alerts-rules.js`. O controle de "uma vez por ocorrência" da 41c fica.
- "WhatsApp voltou" deixa de ser faixa: já é item `connection` (`up`) do sino, enviado a todos por `ChannelAlerts`. Saem `Banner::onChannelStatus`, `recovered` e `dismissRecovered`.
- As faixas de dentro da conversa (`bot`, "Encerrado") não mudam.
**Critérios:**
- [x] Nenhuma tela tem faixa global no topo; o conteúdo não pula quando um canal cai ou volta.
- [x] Os cenários de regra da 41 à 41c continuam verdes.
- [x] Nenhum `data-dismiss`, `alert-dismiss` ou `data-alert-line` sobra em `resources/`.
**Verificação:** suíte inteira + `tests/js`; DevTools a 1280 e 390.
**Arquivos:** `livewire/alerts/banner.blade.php`, `app/Livewire/Alerts/Banner.php`, `layouts/app.blade.php`, `layouts/inbox.blade.php`, `resources/js/alert-dismiss.js` (apagar) e `resources/js/app.js`
**Testes que mudam (CLAUDE.md: confira estado, não marcação):** sair `AlertBannersCompactTest` e `DismissibleBannersTest` inteiros; de `BannerTest` saem os de marcação (uma região por tipo, um só Dispensar, linha vazia perde espaço, `data-signature`, CSS, "voltou" com `data-dismiss`) e ficam os de regra; de `alerts-rules.test.mjs` saem os de `DISMISSALS`.
**Depende de:** 41c
**Tamanho:** M

## Tarefa 41e: Especificação e textos alinhados (decisões 1, 30 e 31)
**Descrição:**
- `docs/redesenho/02-componentes.md`: "Faixa de aviso" fica só para as faixas da conversa (`bot`, "Encerrado"); "Sino": seções "Agora" e "Recentes", ponto vermelho com qualquer estado de "Agora", número `accent` dos não vistos; "Toast": o que fica na queda; "Barra inferior" (linha 50): "Mais" sem Automação.
- `docs/redesenho/03-telas.md`: linhas 14-15 (WhatsApp desconectado e Reconectando passam a ser estado no sino e toast; "Reconectando" não aparece nos primeiros 30 s); linha 217 (a Automação não abre abaixo de 1024 px, com a mensagem e o botão para a Fila); linha 223 (submenu com "Motivos de encerramento").
- Meus alertas › "Silenciar o alerta crítico": "A faixa vermelha continua até a conexão voltar." vira "O aviso no sino continua até a conexão voltar."; o comentário de `User::muteCriticalFor` acompanha.
**Critérios:**
- [x] Nenhuma linha da especificação manda faixa global, editor só leitura no celular ou Encerramento junto com Motivos.
- [x] O texto de Meus alertas não cita faixa.
**Verificação:** grep "faixa" em `docs/redesenho/0[23]*.md` e em `pages/settings/⚡alerts.blade.php`; `--filter "AlertSettingsPage"`.
**Arquivos:** `docs/redesenho/02-componentes.md`, `docs/redesenho/03-telas.md`, `resources/views/pages/settings/⚡alerts.blade.php`, `app/Models/User.php` (comentário)
**Depende de:** 41d
**Tamanho:** S

## Tarefa 45c: Selo e lista do sino (decisões 1 e 36)  [testes]
**Descrição:**
- Número dos não vistos numa pílula `accent` (hoje `bg-danger`, `bell.blade.php:15`); "9+" continua; a regra do visto (3 s aberto, `bell-seen.js`) não muda.
- O ponto vermelho (41) e a pílula podem aparecer juntos; o nome acessível do botão diz "N alertas não vistos" e, com ponto, "problema ativo".
- "Recentes": ícone do tipo, frase e "há N min"; rodapé com o estado do som (já existe). Conteúdo pela pergunta P2 (`plan.md`), escrito para a recomendada: os mesmos 20 últimos de até 7 dias de hoje.
**Critérios:**
- [x] Sem estado em "Agora", nada vermelho no sino; o número continua batendo com os não vistos.
- [x] O leitor de tela distingue não vistos e problema ativo.
**Verificação:** `--filter "Bell|BackupRestoredBell"` + `tests/js/bell-*`; DevTools a 1280 e 390.
**Arquivos:** `livewire/alerts/bell.blade.php`, `app/Livewire/Alerts/Bell.php` (só se P2 for B)
**Testes que mudam:** `BellTest` (o que conferir a cor da pílula sai).
**Depende de:** 41d
**Tamanho:** S

### Checkpoint O2 (41c a 45c): sino completo
- [x] Suíte, `tests/js`, PHPStan, Pint e build verdes (após as correções do conferente e do revisor, 11/12: 4281 passaram e 10 pulados; tests/js 617).
- [ ] Doubt-driven sobre a 41c (uma vez por ocorrência, entre abas e F5).
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro, com os três papéis: canal caído (toast, "Agora", ponto, silenciar, "Ver canais"), Reverb parado, SLA estourado, nenhuma faixa no topo no Inbox, em Contatos e em Configuração.

## Tarefa 42: Menu lateral do desktop (decisão 4)  [testes]
**Descrição:**
- Opção A, a partir de `lg`:
  - largura de 240 px (o trilho continua com o recolher do Flux);
  - no topo, a empresa (logo ou monograma e nome) e "Pessoa · Papel" (`UserRole::label()`);
  - títulos de grupo "Atendimento" (Fila, Contatos, Histórico) e "Acompanhamento" (Equipe, Relatórios, Automação, Auditoria), só quando o grupo tem item para a pessoa;
  - Configuração colada no rodapé, acima do menu do usuário;
  - item ativo em `surface` com borda `line`, `shadow-1` e ícone `accent`.
- No trilho, os títulos somem e cada item tem tooltip.
- Outras opções: B faz só largura, item ativo e Configuração no rodapé (sem títulos, sem "Pessoa · Papel"; o `SidebarTest` não muda).
**Critérios:**
- [x] Atendente vê só "Atendimento" (sem título vazio); supervisor e admin veem os dois grupos e a Configuração no rodapé.
- [x] Item ativo com contraste ≥ 3:1 do fundo e indicado também pela borda (não só cor); `aria-current` continua.
- [x] Recolhido, todo item tem nome acessível e tooltip.
**Verificação:** `--filter "Sidebar|Navigation|QueueItem|AccountMenu"`; DevTools 1280 e 1920, expandido e recolhido.
**Arquivos:** `layouts/app/sidebar.blade.php`, `app/Support/Navigation.php` (agrupar por seção, se preciso), `components/desktop-user-menu.blade.php`, `app.css`
**Testes que mudam:** `SidebarTest` (o `assertStringNotContainsString('Acompanhamento')` vira cenário por papel); `NavigationTest` se o agrupamento sair de `Navigation`.
**Depende de:** 41e
**Tamanho:** M

## Tarefa 43: Trilho por padrão no Inbox e memória (decisão 5)  [testes] [doubt]
**Descrição:**
- Opção A: ao entrar no Inbox (`layouts/inbox`), o menu abre recolhido (56 px) se a pessoa nunca escolheu; a escolha (expandido ou recolhido) fica no `localStorage` e vale nas próximas visitas, em todas as telas.
- A leitura acontece antes da primeira pintura (sem o menu "pular"), como o `details-memory` do painel de detalhes, e funciona com `wire:navigate`.
- **Antes de escrever código:** conferir no navegador se o Flux já guarda o recolhido (no `flux.min.js` só aparece `flux.appearance` no `localStorage`) e como ele expõe o estado (`data-flux-sidebar-collapsed-desktop`).
- Outras opções: B grava em `users` (migração e ação Livewire); C, a tarefa sai.
**Critérios:**
- [x] Primeira visita ao Inbox: trilho; nas outras telas, expandido.
- [x] Recolher ou expandir é lembrado depois de recarregar e de navegar.
- [x] Sem `localStorage` (navegador bloqueado), o app funciona com o padrão.
**Verificação:** `tests/js` da regra (novo), `tests/js/storage-blocked`; `--filter "Sidebar"`; DevTools 1280.
**Arquivos:** `public/js/sidebar-memory.js` (script clássico no `<head>`: um módulo do Vite roda depois do `flux.js`, que já montou o menu), `layouts/app/sidebar.blade.php`, `app.css` (nome em 2 linhas), `tests/js/sidebar-memory.test.mjs`
**Testes que mudam:** `SidebarTest` (`test_sidebar_e_recolhivel_no_desktop_para_todos_os_papeis`, se conferir o estado inicial).
**Depende de:** 42
**Tamanho:** S

### Checkpoint P0 (42 e 43): menu lateral
- [x] Suíte, `tests/js`, PHPStan, Pint e build verdes (correções do checkpoint em 11/12: 4294 testes, 643 no node).
- [ ] Doubt-driven sobre a 43 (memória com `wire:navigate`).
- [ ] `conferente-visual` em 1280 e 1920, claro e escuro, com os três papéis: menu lateral expandido e recolhido, trilho no Inbox, memória ao recarregar.

## Tarefa 44: Título da aba com "(N)" (decisão 6)  [testes] [doubt]
**Descrição:**
- Opção A: N = conversas com mensagens não lidas que a pessoa vê na Fila (o mesmo critério do selo do card). O título fica "(N) Tela · Empresa" e o "(N)" some com zero.
- Hoje não há total de não lidas: o `QueueItem` conta só aguardando e estourados (`SidebarState::counts`). Entra uma contagem agregada (uma consulta, com o mesmo filtro de visibilidade da Fila), calculada no `QueueItem` que já está carregado na página (uma instância por página, Fase 3), sem componente novo.
- O número vem do servidor no `<title>` (`partials/head`) e é atualizado ao vivo pelo mesmo evento que já redesenha o `QueueItem` (`ticket.updated`), em qualquer tela.
- Outras opções: B troca o critério para "esperando resposta"; C, a tarefa sai.
**Critérios:**
- [x] O N do título bate com a soma de conversas com selo de não lidas na Fila da pessoa e muda ao vivo quando chega mensagem ou a conversa é lida.
- [x] Ao navegar com `wire:navigate`, o título mantém o "(N)" e troca a tela.
- [x] No máximo uma consulta agregada a mais por evento, numa instância só (teste de contagem de consultas): zero a mais, não lidas dividem a consulta de "aguardando".
**Verificação:** `--filter "QueueItem|Sidebar|InboxQueryCount|QueueRenderCount"` + `tests/js` da formatação do título (novo); DevTools.
**Arquivos:** `partials/head.blade.php`, `app/Livewire/Navigation/QueueItem.php` (ou o contador escolhido), um JS de título, `resources/js/app.js`
**Depende de:** 43
**Tamanho:** M

## Tarefa 45: Barra superior fixa ao rolar no celular (decisão 8)
**Descrição:**
- Opção A: abaixo de `lg`, a barra superior (`data-top-bar`) fica fixa no topo enquanto a página rola, em todas as telas; o conteúdo desconta os 56 px (`--top-bar-h`, que já existe).
- Dentro da conversa as barras continuam sumindo (Fase 3).
- Outra opção: B, a tarefa sai.
**Critérios:**
- [x] A 390 e a 768, rolar Contatos, Configuração e Relatórios mantém a barra no topo, sem cobrir o título nem o toast que fica.
- [x] Âncoras e o foco por Tab não ficam escondidos atrás da barra (`scroll-padding-top`).
- [x] Margem lateral só uma (16 px, `max-lg:p-4` no main e `max-lg:p-0` nas páginas) em todas as telas, incluindo Contatos.
**Verificação:** suíte (`SidebarTest`); DevTools a 390 e 768 com toque.
**Arquivos:** `layouts/app/sidebar.blade.php`, `app.css`
**Depende de:** 41e
**Tamanho:** XS

## Tarefa 45d: Topo da Fila compacto no celular (pendência da Fase 3, decisão do dono de 11/12)
**Descrição:**
- Abaixo de `lg`, o cabeçalho da Fila (`livewire/inbox/queue.blade.php`, `<header class="border-b border-line p-4">`) fica mais baixo: respiro de 12 px no lugar de 16 e 8 px entre as linhas (hoje `mt-3`).
- O resumo de urgência (`.urg`) fica numa linha só, ao lado da densidade; a "espera mais antiga" usa a forma curta que já existe (`WaitLabel::narrow`). Nada some.
- A partir de `lg` nada muda.
**Critérios:**
- [x] A 390 e a 768 o resumo ocupa uma linha (fora do SLA, esperando, mais antiga) e a busca e as abas sobem; a 320 nada vaza nem sobrepõe.
- [x] Alvos continuam com 44 px no toque; o "fora do SLA" continua clicável.
**Verificação:** `--filter "QueueUrgency|InboxQueue"`; DevTools a 320, 390 e 768 com toque.
**Arquivos:** `livewire/inbox/queue.blade.php`, `app.css` (bloco `.urg`)
**Depende de:** 45
**Tamanho:** XS

### Checkpoint P (44 a 45d): shell
- [x] Suíte, `tests/js`, PHPStan, Pint e build verdes. (11/12, após as correções: 4292 passaram, 10 ignorados; 650 de `node --test`; só CSS mudou.)
- [ ] Doubt-driven sobre a 44 (contagem do título sem consulta a mais).
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro: título com "(N)" mudando ao vivo, barra fixa ao rolar, topo da Fila compacto.

## Tarefa 45b: Busca Ctrl+K  [testes]
**Descrição:**
- O diálogo (`#command-palette` em `layouts/app/sidebar.blade.php`) passa a 560 px, com o campo grande sem borda no topo.
- Grupos de hoje (Telas, Contatos, Tickets); o trecho digitado aparece em 600 no resultado (marcação no servidor, sem HTML do usuário: escapar antes de destacar).
- Rodapé com as teclas: "↑↓ navegar · Enter abrir · Esc fechar", em `ink-3`.
- A 390, o diálogo ocupa a largura menos 2 rem, como hoje.
**Critérios:**
- [x] Buscar, navegar com setas, abrir com Enter e fechar com Esc funcionam como hoje.
- [x] Um nome com `<` ou `&` aparece como texto, com o trecho destacado.
**Verificação:** `--filter "Palette"` + `tests/js/command-palette`; DevTools a 1280 e 390.
**Arquivos:** `layouts/app/sidebar.blade.php`, `livewire/search/palette.blade.php`, `app/Livewire/Search/Palette.php` (destaque), `app.css`
**Testes que mudam:** `PaletteTest` (cenário novo: destaque com texto escapado).
**Decisões:** nenhuma.
**Depende de:** 45
**Tamanho:** S

### Checkpoint P2 (45b): busca
- [ ] Suíte, `tests/js`, PHPStan, Pint e build verdes.
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro: Ctrl+K (destaque, teclado).

## Tarefa 46: Layout de Acesso
**Descrição:**
- `layouts/auth/simple.blade.php` segue o padrão do plano: marca de 48 px centrada no topo (logo ou monograma e o nome), coluna de 400 px, cartão `surface` `radius-xl` com 32 px; abaixo de `sm` sem cartão (sem borda nem fundo) e com 16 px nas laterais.
- Slot opcional `steps` acima do cartão para o "1 de 3" (usado na 56).
- O rodapé "Todo acesso é registrado na auditoria" continua (não é função nova).
- `layouts/auth/card.blade.php` e `split.blade.php` não são usados: ficam como estão.
**Critérios:**
- [x] Entrar, Confirmar senha, Duas etapas e Instalar mostram o layout novo a 1280 e a 390. (Instalar: pelo mesmo layout e testes verdes; não conferido no Chrome, pede banco descartável.)
- [x] A 390 não há cartão nem rolagem horizontal; os campos e o botão têm 44 px no toque. (Inclui as células do código de duas etapas, 44 px; a 320 px encolhem a 41.)
**Verificação:** `--filter "LoginScreen|TwoFactorChallenge|PasswordConfirmation|Install"`; DevTools.
**Arquivos:** `layouts/auth/simple.blade.php`, `app.css` (se precisar)
**Decisões:** nenhuma.
**Tamanho:** S

## Tarefa 47: Páginas de erro (decisões 14, 15 e 16)  [testes] [doubt]
**Descrição:**
- `errors/layout.blade.php` imita o layout de Acesso (sem `partials.head`): marca no topo, ilustração de balões com um traço de "quebrado" (SVG inline), título, frase, uma ação e "Erro 404" pequeno em mono embaixo.
- Marca (decisão 14, A): tenta ler o nome e o logo da empresa e, se o banco falhar, usa `app.name` e o monograma. A leitura fica dentro de um `try` no próprio layout ou num helper que não quebra.
- Textos da tabela de `03-telas.md` › Erros, com os ajustes da decisão 16 (B) no 419 e no 500.
- Ações: 403 e 404 "Voltar para a Fila" (`route('inbox')`); 419 "Entrar de novo" (`route('login')`); 500 "Tentar de novo" (link para a mesma URL; a CSP bloqueia script inline); 503 sem ação e com a recarga por `meta` de hoje.
- 503 (decisão 15, A): "Estamos em manutenção" e "Voltamos em alguns minutos. Esta página se atualiza sozinha."; com restauração em andamento, o texto de restauração de hoje.
**Critérios:**
- [x] O 500 renderiza com o banco fora do ar (marca cai no `app.name`).
- [x] Cada código tem título, frase, ação e o código em mono, como a tabela da especificação (com os ajustes decididos).
- [x] O 503 da restauração continua distinto do de manutenção.
**Verificação:** `--filter "ErrorPages|MaintenanceException|RestoreStatus"`; DevTools com o Postgres parado (500), `php artisan down` (503), URL inexistente (404), atendente em `/relatorios` (403), cookie de sessão apagado (419).
**Arquivos:** `errors/layout.blade.php`, `errors/403.blade.php`, `errors/404.blade.php`, `errors/419.blade.php`, `errors/500.blade.php` (o `503` só muda o texto de manutenção)
**Testes que mudam:** `ErrorPagesTest` (textos e o `href` do 404; `test_500_renderiza_sem_banco` continua e ganha o cenário da marca).
**Depende de:** 46
**Outras opções:** 14 B não lê o banco; 15 B deixa só um texto (muda `test_503_mantem_as_duas_mensagens`); 16 A usa as frases literais.
**Tamanho:** M (6 arquivos de view, mas 5 têm 5 linhas)

### Checkpoint Q (46 e 47)
- [ ] Suíte, PHPStan, Pint e build verdes.
- [x] Doubt-driven sobre a 47 (500 com o banco fora): prova em ErrorPagesTest (banco fora → app.name).
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro: Entrar e os cinco erros (como chegar: `plan.md`).

## Tarefa 48: Entrar (decisões 10, 11 e 12)  [testes]
**Descrição:**
- Senha com mostrar/ocultar (`viewable`).
- Erro de credencial no topo do cartão (decisão 11, A), num `role="alert"`, sem `aria-invalid` no e-mail; o texto não diz qual campo errou.
- Divisor "ou" e "Entrar com chave de acesso" (decisão 10, A; termo da decisão 12) como secundário com `finger-print`, reusando `x-passkey-verify` (o divisor dele hoje diz "Ou continue com e-mail": ajustar por prop, sem quebrar o uso em Confirmar senha).
- Primário "Entrar" com 40 px no desktop. "Manter conectado" e "Sem acesso?" continuam.
- Outras opções: 10 B não põe o botão; 11 B mantém o campo marcado, C deixa como hoje.
**Critérios:**
- [x] Credencial errada: um aviso no topo, anunciado pelo leitor de tela, e nenhum campo marcado como inválido.
- [x] "Entrar com chave de acesso" entra com uma chave cadastrada (fluxo de hoje do `auth-ui.js`).
- [x] O limite de tentativas e a auditoria de login não mudam.
**Verificação:** `--filter "LoginScreen|Authentication|LoginRateLimit|AuthAudit|PasskeyVerifyComponent"`; DevTools (Tab percorre a tela; chave de acesso com o autenticador virtual do DevTools › WebAuthn).
**Arquivos:** `pages/auth/login.blade.php`, `components/passkey-verify.blade.php`, `app/Providers/FortifyServiceProvider.php` (se o erro precisar sair do campo)
**Testes que mudam:** `LoginScreenTest` (`test_login_com_erro_marca_o_campo` vira "o erro aparece no topo sem marcar campo"); `PasskeyVerifyComponentTest`.
**Depende de:** 46
**Tamanho:** M

## Tarefa 49: Confirmar senha e Duas etapas (decisão 12)  [testes]
**Descrição:**
- Confirmar senha: "Para mexer na segurança, confirme sua senha", um campo e "Confirmar"; "Confirmar com chave de acesso" continua (termo da decisão 12).
- Duas etapas: `flux:otp` de 6 dígitos com rótulo em português ("Código do app autenticador"), "Usar código de recuperação" alternando para o campo de texto, e o erro do código "Código inválido. Confira no app autenticador." (tradução da mensagem do Fortify, não regra nova).
**Critérios:**
- [x] Código errado mostra "Código inválido. Confira no app autenticador."; código certo entra.
- [x] "Usar código de recuperação" e a volta ao código funcionam pelo teclado, com o foco no campo que aparece.
**Verificação:** `--filter "TwoFactorChallenge|PasswordConfirmation"`; DevTools (usuário de teste com 2FA).
**Arquivos:** `pages/auth/confirm-password.blade.php`, `pages/auth/two-factor-challenge.blade.php`, `lang/pt_BR.json`
**Testes que mudam:** `TwoFactorChallengeTest` (ganha o cenário do texto do erro, se não houver).
**Depende de:** 46
**Tamanho:** S

## Tarefa 49b: Apagar as views mortas de senha e e-mail (só com a decisão 9 = B)  [testes]
**Descrição:** apagar `pages/auth/forgot-password.blade.php`, `reset-password.blade.php` e `verify-email.blade.php` (sem rota) e os testes que só pulam (`PasswordResetTest`, `EmailVerificationTest`). O Fortify continua sem `resetPasswords` e `emailVerification`.
**Critérios:**
- [x] Nenhuma referência às views apagadas (grep) e a suíte verde.
**Verificação:** suíte inteira; `php artisan route:list` igual ao de antes.
**Arquivos:** as 3 views e os 2 testes
**Tamanho:** XS

### Checkpoint R (48 a 49b)
- [ ] Suíte, PHPStan, Pint e build verdes.
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro: Entrar (erro, chave de acesso), Confirmar senha e Duas etapas (como chegar: `plan.md`).

## Tarefa 50: Minha conta em uma coluna de 640 px  [testes]
**Descrição:**
- `components/settings-page.blade.php` ganha a largura `account` (640 px, uma coluna). `pages/settings/layout.blade.php` passa a usá-la.
- Segurança e Meus alertas deixam as duas colunas (`split`) e empilham os cartões.
- O submenu continua à esquerda no desktop e em abas que rolam no celular (já existe), com alvos de 44 px no toque.
**Critérios:**
- [x] Perfil, Segurança, Aparência e Meus alertas com conteúdo de no máximo 640 px a 1280 e a 1920.
- [x] A 390, sem rolagem horizontal e sem o espaço em branco antes das abas (correção da Fase 3 continua).
**Verificação:** `--filter "SplitLayout|SettingsPage|Appearance"`; DevTools.
**Arquivos:** `components/settings-page.blade.php`, `pages/settings/layout.blade.php`, `pages/settings/⚡security.blade.php`, `pages/settings/⚡alerts.blade.php`
**Testes que mudam:** `SplitLayoutTest` (os cenários de Segurança e Alertas conferem a classe do `split`: marcação, sair).
**Decisões:** nenhuma.
**Tamanho:** S

## Tarefa 51: Perfil (decisão 17)  [testes]
**Descrição:**
- Avatar de 96 px e "Trocar foto" (hoje "Escolher imagem"), que abre o recorte de `avatar-cropper.js` com máscara circular (o arquivo salvo continua quadrado). "Remover" continua.
- Nome e e-mail. "Salvar" aparece só depois de uma alteração (decisão 17, A), com o foco mantido no campo.
- Outras opções: B deixa o "Salvar" sempre visível; C sempre visível e desabilitado até alterar.
**Critérios:**
- [x] Sem alteração não há "Salvar"; ao digitar, ele aparece; salvar mostra o toast de hoje e o botão some de novo.
- [x] O recorte mostra o círculo e a foto salva aparece no menu e no avatar das telas.
**Verificação:** `--filter "ProfileUpdate|AvatarUploader|UserAvatar"` + `tests/js` do cropper (se houver); DevTools.
**Arquivos:** `pages/settings/⚡profile.blade.php`, `components/avatar-uploader.blade.php`, `resources/js/avatar-cropper.js` (máscara), `app.css`
**Testes que mudam:** `AvatarUploaderTest` (texto "Escolher imagem" → "Trocar foto").
**Depende de:** 50
**Tamanho:** S

## Tarefa 52: Segurança em três cartões (decisão 12)  [testes]
**Descrição:**
- Cartão Senha: "Trocar senha" abre o formulário de hoje dentro do cartão (`x-disclosure`); salvar fecha e mostra o toast.
- Cartão Duas etapas: selo "Ligada" (`ok`) ou "Desligada" (neutro), com texto, e a ação de hoje (ligar, desligar, códigos de recuperação). Textos em português (hoje vêm em inglês pelo `__()`).
- Cartão Chaves de acesso (termo da decisão 12): lista com nome, criada em e último uso, "Adicionar chave de acesso" e remover com `x-confirm-dialog` (no lugar do `flux:modal` próprio de hoje).
- O formulário de senha recolhido e a troca do modal vêm da especificação, não de decisão em aberto; se o dono preferir, o formulário fica aberto como hoje (só muda o primeiro item).
**Critérios:**
- [x] Trocar a senha, ligar e desligar o 2FA e adicionar ou remover uma chave funcionam como hoje.
- [x] O estado do 2FA aparece por selo e texto, não só cor.
- [x] Remover chave pede confirmação com o nome dela.
**Verificação:** `--filter "Security|TwoFactor|Passkey"` + `tests/js/confirm-dialog`; DevTools (autenticador virtual).
**Arquivos:** `pages/settings/⚡security.blade.php`, `pages/settings/⚡two-factor-setup-modal.blade.php` (textos), `lang/pt_BR.json`
**Testes que mudam:** `SecurityTest` (se conferir o modal de remoção).
**Depende de:** 50
**Tamanho:** M

### Checkpoint S (50 a 52)
- [x] Suíte, `tests/js`, PHPStan, Pint e build verdes (correções do checkpoint S, 11/12).
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro: Perfil (recorte, "Salvar"), Segurança (os três cartões).

## Tarefa 53: Aparência com miniaturas e densidade  [testes]
**Descrição:**
- Segmentado Claro / Escuro / Sistema com miniatura de cada tema (SVG inline com as cores do tema, `aria-hidden`) e rótulo em português.
- Abaixo, densidade da Fila (Confortável / Compacto), no mesmo `users.queue_density` do botão do cabeçalho da Fila (reusar `Account\QueueDensity` ou a ação dele).
**Critérios:**
- [x] Trocar o tema muda o app na hora; trocar a densidade aqui muda a Fila, e o botão da Fila mostra o mesmo estado.
- [x] A 390 o segmentado cabe sem rolagem; itens de 40 px num trilho de 44 no toque.
**Verificação:** `--filter "Appearance|QueueDensity"`; DevTools.
**Arquivos:** `pages/settings/⚡appearance.blade.php`, `app/Livewire/Account/QueueDensity.php` (se precisar de outra vista), `livewire/account/queue-density.blade.php`
**Testes que mudam:** `AppearanceTest` (confere `data-flux-radio-group-segmented`: marcação), `QueueDensityTest` (cenário novo: mudar na página).
**Decisões:** nenhuma.
**Tamanho:** S

## Tarefa 54: Meus alertas (decisão 18)  [testes]
**Descrição:**
- Opção B: as preferências de hoje, com o visual novo:
  - cada som num cartão com `flux:switch` e a frase do que dispara;
  - repetição, balão do navegador, volume, teste de som (Comum / SLA / Crítico) e silenciar crítico, como hoje;
  - o estado da permissão do navegador (Permitida, Bloqueada com o caminho para desbloquear, Não pedida), lido do `Notification.permission`.
- Outras opções: A troca as preferências por 5 tipos × "Na tela"/"Som" (muda `AlertSettings`, o JSON e `alerts-rules.js`, com migração: vira tarefa [doubt] própria); C acrescenta só as chaves de menção e WhatsApp desconectado.
**Critérios:**
- [x] Salvar grava o mesmo JSON de hoje (nenhuma chave nova ou removida).
- [x] Com a permissão bloqueada, a tela diz isso e como liberar; o interruptor do balão não fica ligado sem permissão.
**Verificação:** `--filter "AlertSettings"` + `tests/js/alerts-rules`; DevTools (permissão de notificação nos três estados).
**Arquivos:** `pages/settings/⚡alerts.blade.php`, `resources/js/settings-ui.js`
**Testes que mudam:** `AlertSettingsPageTest` (se conferir rótulos).
**Depende de:** 50
**Tamanho:** S

### Checkpoint T (53 e 54)
- [ ] Suíte, `tests/js`, PHPStan, Pint e build verdes.
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro: Aparência (tema e densidade refletida na Fila), Meus alertas (permissão nos três estados).

## Tarefa 55: Instalar com código (decisão 19)  [testes]
**Descrição:**
- Opção B: o formulário de hoje no layout de Acesso: código em mono (colável, `autocomplete="off"`), nome, e-mail, senha e confirmação; botão "Criar administrador".
- Erro do código: "Código não reconhecido. Confira o código de instalação." (no lugar de "Código inválido."). O limite de 5 tentativas por minuto não muda. Sem `SETUP_CODE`, a tela continua mostrando o comando.
- Outra opção: A separa em dois passos (código → "Continuar" → administrador), com o código guardado na sessão até criar o administrador: vira [doubt].
**Critérios:**
- [x] Código errado mostra o texto novo; certo cria o administrador e segue para Primeiros passos (como hoje).
- [x] A 390, sem rolagem horizontal; código e senha legíveis.
**Verificação:** `--filter "Install|RedirectToSetup|SetupState"`; DevTools num banco descartável.
**Arquivos:** `livewire/setup/install.blade.php`, `app/Livewire/Setup/Install.php` (texto do erro)
**Testes que mudam:** `InstallTest` (`assertSee('Código inválido.')` → texto novo).
**Depende de:** 46
**Tamanho:** S

## Tarefa 56: Primeiros passos (decisão 20)  [testes]
**Descrição:**
- Opção B: os três passos de hoje (Empresa, Segmento, Canal) passam ao layout de Acesso (sai `layouts/setup`), com "Passo N de 3" no slot de passos e "Sair" no topo.
- Empresa: nome e logo (`x-avatar-uploader` de hoje), com o monograma atualizando enquanto digita o nome (prévia ao vivo, só visual).
- Segmento: cartões de rádio no lugar dos botões; escolher aplica o modelo como hoje (`chooseSegment` com a guarda).
- Canal: QR de 240 px com moldura e instruções numeradas ("Abra o WhatsApp › Aparelhos conectados › Conectar aparelho"), "Gerar outro" no QR renovado, e o selo ao vivo de hoje. Conectar leva à Fila, como hoje; "Pular, conecto depois" continua.
- O QR do assistente não usa o cartão completo de Canais (Engine, último evento…): um partial só com nome da sessão, QR e estado, reusando `channel-qr.js`.
- Outras opções: A funde Empresa e Segmento, para em "Conectado" e cria o passo "Pronto" (muda `SetupState::STEPS`: [doubt]); C acrescenta só o "Pronto".
**Critérios:**
- [x] Os três passos, a guarda do segmento e o "Pular" funcionam como hoje.
- [x] O QR tem 240 px, as instruções numeradas e o estado anunciado ao mudar.
- [x] A 390, cada passo cabe sem rolagem horizontal.
**Verificação:** `--filter "FirstSteps|SetupState|ApplySegment|CreateChannel"` + `tests/js/channel-qr-options`; DevTools num banco descartável.
**Arquivos:** `livewire/setup/first-steps.blade.php`, `app/Livewire/Setup/FirstSteps.php` (layout), um partial do QR do assistente, `resources/js/channel-qr.js` (tamanho por atributo)
**Testes que mudam:** `FirstStepsTest` (`test_tela_limpa…` confere o layout).
**Depende de:** 55
**Tamanho:** M

## Tarefa 57: Restauração (decisão 21)  [testes]
**Descrição:**
- Opção B, na página pública `restore/progress.blade.php` (sem banco, sem marca da empresa):
  - visual do layout de Acesso;
  - barra de progresso com a etapa por extenso e "N de M" sobre as etapas de hoje (`RestoreProgress::STEPS`; o "Zerar o sistema" tem a lista dele);
  - aviso "Não feche esta página";
  - no fim, estado `ok` com o texto de conclusão e o redirecionamento de hoje (2,5 s);
  - na falha, bloco `danger-soft` com o que aconteceu e o que fazer.
- A barra tem `role="progressbar"` com valor e texto; a mudança de etapa é anunciada (`aria-live="polite"`).
- Outras opções: A troca o redirecionamento por "Entrar"; C mostra "Entrar" e redireciona.
**Critérios:**
- [x] A página mostra "Etapa · N de M" certo em cada etapa, no restaurar e no zerar.
- [x] Sucesso e falha têm ícone e texto, não só cor.
**Verificação:** `--filter "RestoreStatus|RestoreProgress|MaintenanceException"`; DevTools em `/restauracao` com o estado montado no Redis.
**Arquivos:** `restore/progress.blade.php`, `resources/js/restore-progress.js`
**Testes que mudam:** `RestoreStatusTest` (só se conferir marcação da lista).
**Depende de:** 46
**Tamanho:** S

### Checkpoint U (55 a 57): instalação
- [x] Suíte, `tests/js`, PHPStan, Pint e build verdes.
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro, **num banco descartável**: Instalar (erro e sucesso), os três passos, QR, Restauração (etapas, sucesso e falha).

## Tarefa 58: Lista de Contatos e o padrão "linha vira card"  [testes]
**Descrição:**
- **Antes de escrever código:** conferir se `flux:table`, `flux:table.row` e `flux:table.cell` repassam `role` e outros atributos ao HTML; se não, o padrão usa a tabela própria só nas telas que viram card.
- Entra o padrão `.table-cards` do plano (CSS, `role` explícitos e rótulo da célula só abaixo de `lg`) e a regra em `docs/ui-botoes.md`.
- Contatos usa o padrão: abaixo de `lg` cada contato é um card (avatar e nome, telefone, etiquetas, "Conversar"), com a linha inteira como alvo e o botão do nome com 44 px no toque (pendência: hoje 36/32).
- Desktop: tabela com avatar e nome, telefone e etiquetas, busca, filtro por etiqueta e "Novo contato" (primário) como hoje.
- Sem coluna nova (a decisão 22 entra na 59).
**Critérios:**
- [x] A 390 e a 768 com toque, cada contato é um card sem rolagem horizontal, e todo alvo tem 44 px.
- [x] A árvore de acessibilidade do DevTools mostra tabela, linhas e células também abaixo de `lg`.
- [x] Abrir a ficha e "Conversar" funcionam do card e da linha.
**Verificação:** `--filter "ContactsIndex|ContactsDrawer|ContactsLive|ContactTagsEverywhere|ChatButtons|PaginationColors"`; DevTools (árvore de acessibilidade).
**Arquivos:** `livewire/contacts/index.blade.php`, `app.css`, `docs/ui-botoes.md`
**Testes que mudam:** conferir `ContactsIndexTest` (se contar colunas ou `sm:table-cell`).
**Decisões:** nenhuma.
**Tamanho:** M

## Tarefa 59: Contatos: último atendimento e vazio (decisão 22)  [testes]
**Descrição:**
- Opção B:
  - coluna "Último atendimento" (data do último ticket encerrado ou "Em atendimento" se houver aberto), numa subconsulta da lista, sem N+1; no card do celular, uma linha;
  - estado vazio "Nenhum contato ainda" com "Novo contato" e, só para admin, "Conectar Google Contatos" (`configuracoes.google`). Com busca sem resultado, o vazio de busca de hoje.
- "Importar do Google" e o menu "Mais" não entram (ideia).
- Outras opções: A só o vazio com "Novo contato"; C acrescenta a importação em massa (plano próprio).
**Critérios:**
- [x] A coluna mostra a data certa para contato com e sem atendimento, e a lista faz o mesmo número de consultas com 1 ou 50 contatos.
- [x] Atendente e supervisor não veem "Conectar Google Contatos".
**Verificação:** `--filter "ContactsIndex"` (cenários novos: data e papel); DevTools.
**Arquivos:** `app/Livewire/Contacts/Index.php`, `livewire/contacts/index.blade.php`, `tests/Feature/Livewire/ContactsIndexTest.php`
**Depende de:** 58
**Tamanho:** S

## Tarefa 60: Ficha do contato (480 px e tela cheia)  [testes]
**Descrição:**
- O `flux:modal` flyout de Contatos passa de 448 para 480 px no desktop e ocupa a tela inteira abaixo de `lg`, com "Fechar" de 44 px no toque.
- Dentro: dados editáveis (modo leitura/edição de hoje), etiquetas, atendimentos como linha do tempo (marcador e linha `line`, protocolo, data, motivo, quem atendeu se já existir no `ContactCardData`) e "Iniciar conversa".
- Fechar a ficha com texto digitado segue a regra do `inboxModal` (Fase 3).
**Critérios:**
- [x] Abrir, editar, salvar e fechar funcionam como hoje nas quatro larguras; a 390 a ficha é tela cheia.
- [x] O foco volta ao contato que abriu a ficha.
**Verificação:** `--filter "ContactsDrawer|ContactCard|SaveContact|ContactCardData"`; DevTools.
**Arquivos:** `livewire/contacts/index.blade.php`, `livewire/contacts/contact-card-full.blade.php`, `app.css`
**Decisões:** nenhuma.
**Tamanho:** S

### Checkpoint V (58 a 60): Contatos
- [ ] Suíte, PHPStan, Pint e build verdes.
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro, com os três papéis: lista e cards, árvore de acessibilidade abaixo de `lg`, ficha, vazio.

## Tarefa 61: Filtros do Histórico em linha (decisão 24)  [testes]
**Descrição:**
- Opção B: sai o popover com "Aplicar"; os filtros ficam numa linha visível que quebra: período com presets (Hoje, 7 dias, 30 dias, Personalizado, que mostra as datas "De" e "Até"), setor, atendente (para quem já vê hoje), motivo e a busca (protocolo, contato ou texto).
- Cada mudança aplica na hora (`wire:model.live`), como os filtros da Auditoria; "Limpar filtros" aparece com filtro ativo.
- Os parâmetros de URL de hoje continuam valendo (links antigos abrem com os mesmos filtros).
- Outras opções: A acrescenta filtro por etiqueta (consulta nova em `HistoryResults`); C mantém o popover.
**Critérios:**
- [x] Cada filtro e cada preset filtram a lista; "Personalizado" com datas dá o mesmo resultado de hoje.
- [x] Um link com os filtros de hoje na URL abre a lista filtrada.
- [x] A 390 a linha de filtros cabe (quebra ou rola dentro), com alvos de 44 px.
- [x] (Checkpoint N) O placeholder da busca não corta em 1280 ("Contato, protoc"); o painel direito vazio do Histórico ("Escolha um ticket encerrado…") ganha a ilustração, como a lista vazia, ou fica só texto por decisão (T62/T63).
**Verificação:** `--filter "HistoryFilters|HistoryPage|HistorySearch|HistoryContactFilter|HistoryPagination"`; DevTools.
**Arquivos:** `livewire/history/index.blade.php`, `app/Livewire/History/Index.php` (presets)
**Testes que mudam:** `HistoryFiltersTest` (se usar o "Aplicar" do popover); cenários novos dos presets.
**Depende de:** 39
**Tamanho:** M

## Tarefa 62: Histórico em tabela a partir de lg (decisão 23)  [testes] [doubt]
**Descrição:**
- Opção A: a partir de `lg`, sem conversa aberta, a lista vira tabela de largura total: protocolo (mono), contato, setor, atendente, motivo, duração e encerrado em. A linha inteira abre a transcrição (painel na 63).
- Abaixo de `lg`, a lista de hoje (Fase 3) com o padrão `.table-cards` e a duração.
- Nenhuma mudança em `data-conversation-open`, `ticket-details` e no voltar do sistema nesta tarefa.
- Outra opção: B mantém o mestre-detalhe com a duração na linha (esta tarefa vira só visual).
**Critérios:**
- [x] A 1280 e a 1920 a tabela mostra as 7 colunas, com paginação e o vazio de hoje.
- [x] A 390 nada muda no fluxo da Fase 3 (abrir, voltar do sistema, folha de detalhes).
- [x] (Pedido do dono, T61) Abaixo de `lg`, à vista só busca e período; setor, atendente, motivo e datas em "Mais filtros (N)" (`<details>` nativo; N = filtros ativos ali dentro).
**Verificação:** `--filter "HistoryPage|HistoryPagination|HistoryLive|AccessibleNames|MorphKeys|ChildKeys"` + `tests/js/inbox-history`; DevTools.
**Arquivos:** `livewire/history/index.blade.php`, `app/Livewire/History/Index.php` (duração na consulta da lista, se faltar)
**Testes que mudam:** `HistoryPageTest` (se conferir a estrutura da lista).
**Depende de:** 61
**Tamanho:** M

## Tarefa 63: Transcrição em painel de 640 px (decisão 23)  [testes] [doubt]
**Descrição:**
- Opção A, a partir de `lg`: abrir um ticket desliza um painel lateral de 640 px por cima da tabela, com o topo (resumo do atendimento, motivo, "Encerrado em… por… · duração") e as bolhas só leitura de hoje; os detalhes (`ticket-details`) abrem dentro dele pelo botão de hoje.
- Fecha por "Fechar", Esc e clique fora; o foco volta à linha. O `ticketId` continua na URL (link direto abre o painel).
- Abaixo de `lg`, a conversa em tela cheia da Fase 3, sem mudança.
**Critérios:**
- [x] A 1280 e a 1920, abrir, rolar as mensagens antigas, abrir os detalhes e fechar funcionam; a tabela continua atrás.
- [x] Link direto com `ticketId` abre o painel; o voltar do navegador fecha o painel antes de sair da tela.
- [x] A 390, o fluxo da Fase 3 (conversa, folha de detalhes, voltar do sistema) não muda.
**Verificação:** `--filter "HistoryPage|HistoryLive|HistoryTimeline|TicketDetailsBlocks|Transcript"` + `tests/js/inbox-history`, `ticket-details-trap`, `storage-blocked`; DevTools a 1280, 1100 e 390.
**Arquivos:** `livewire/history/index.blade.php`, `resources/js/ticket-details.js` (se o painel precisar), `app.css`
**Testes que mudam:** `HistoryPageTest`, `HistoryLiveTest` (se conferirem a coluna).
**Depende de:** 62
**Tamanho:** M

### Checkpoint W (61 a 63): Histórico
- [x] **Achados da conferência parcial (11/12, corrigidos em 11/12; falta só a barra lateral de 40 px a 1024 com toque e o que está em "Não conferido"):** (1) abaixo de lg o voltar do sistema no Histórico sai da página em vez de fechar conversa/folha; (2) painel de transcrição sem role=dialog/aria-modal/nome; (3) 1024–1100 px: coluna Contato espremida e "Encerrado em" cortado; (4) faixa "duração N min" do painel deve usar Ticket::durationLabel() (quebra "0 / min" a 390); (5) filtros com Personalizado a 1024/1280 quebram fora da ordem e a página pula ~66 px. Baixos: protocolo 79×24 no toque; barra lateral 40 px a 1024 com toque; "Enviando" em ticket encerrado (ver se é seed); dois "Novo contato" no vazio de Contatos (admin); "·" solto no cabeçalho do painel. Não conferido: folha de detalhes no escuro, supervisor/atendente no Histórico, "Sem atendimento".
- [ ] Suíte, `tests/js`, PHPStan, Pint e build verdes.
- [ ] Doubt-driven sobre a 62 e a 63 (convivência com a folha de detalhes, `data-conversation-open` e o voltar do sistema).
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro: filtros e presets, tabela, painel, link direto, voltar do navegador, e a 390 o fluxo da Fase 3.

## Tarefa 64a: Último uso da pessoa no servidor (decisão 25)  [testes] [doubt]
**Descrição:**
- Hoje o servidor não sabe quem está online: o canal `team` (`routes/channels.php`) só autoriza, e os whispers não chegam a ele. Entra um sinal novo: `POST` numa rota do grupo `auth` (com limite por minuto, como `AgentRateLimits`) que grava o "último uso" da pessoa no cache (agora, com TTL de algumas horas).
- Um valor por pessoa, não por aba nem por aparelho: uma aba parada não derruba quem usa outra.
- Um serviço pequeno (ex.: `App\Services\Team\UserActivity`): `touch(User)`, `away(User): bool` (sem uso há 10 min, `AWAY_AFTER_MINUTES = 10`) e a leitura de várias pessoas de uma vez (`Cache::many`) para listas.
- Sem registro (cache limpo, deploy, quem nunca abriu): o uso é DESCONHECIDO (`lastUse` nulo, `away` falso), para um deploy não tirar conversa de quem trabalha. Quem decide o que fazer com "desconhecido" é a 64c (P1: offline não recebe).
**Critérios:**
- [x] O sinal grava; depois de 10 min sem sinal a pessoa está sem uso; um sinal novo a devolve na hora.
- [x] Sinal de usuário desativado ou sem sessão é recusado; o limite por minuto vale.
- [x] A leitura de N pessoas é uma ida ao cache, não N.
**Verificação:** `tests/Feature/Team/UserActivityTest.php` (novo; cenários com `travel`); `--filter "UserActivity"`.
**Arquivos:** `routes/web.php`, um controller pequeno (ex.: `app/Http/Controllers/ActivityController.php`), `app/Services/Team/UserActivity.php`, `tests/Feature/Team/UserActivityTest.php`
**Depende de:** nenhuma (pode ir logo depois da 41e: é o que mais arrisca na Equipe)
**Tamanho:** S

## Tarefa 64b: Uso medido no navegador (decisão 25)  [testes] [doubt]
**Descrição:**
- `resources/js/activity.js`: mouse (`pointermove`, `pointerdown`), teclado, toque e rolagem contam como uso; requisição do Livewire não conta.
- Manda o sinal da 64a no primeiro uso depois de 60 s ou mais do último (então "volta a Online no primeiro movimento") e nunca mais de um por minuto; aba oculta não manda.
- Entre abas do mesmo navegador, a hora do último sinal fica no `localStorage` para não duplicar; sem `localStorage`, cada aba manda o seu.
- A regra (manda ou não) é função pura testada.
**Critérios:**
- [x] Usando o app, no máximo um sinal por minuto por navegador; parado, nenhum.
- [x] Depois de 10 min parado, o primeiro movimento manda o sinal na hora.
- [x] Com `localStorage` bloqueado o app funciona.
**Verificação:** `tests/js/activity.test.mjs` (novo) + `tests/js/storage-blocked`; DevTools (Network: os sinais).
**Arquivos:** `resources/js/activity.js`, `resources/js/app.js`, `tests/js/activity.test.mjs`
**Depende de:** 64a
**Tamanho:** S

### Checkpoint W2 (64a e 64b): sinal de uso
- [ ] Suíte, `tests/js`, PHPStan, Pint e build verdes.
- [ ] Doubt-driven sobre a 64a e a 64b: o que conta como uso, várias abas e aparelhos, cache vazio depois de deploy, custo dos sinais.

## Tarefa 64c: Ausente não recebe da Automação (decisão 25)  [testes] [doubt]
**Espera a pergunta P1** (`plan.md`): muda quem recebe conversa. Escrita para a recomendada.
**Descrição:**
- `LiveQueue::assignable` passa a exigir também que a pessoa não esteja sem uso (`UserActivity::away`). O bloco Transferir que aponta para ela deixa a conversa na Fila do setor e toca o aviso da fila, pelo caminho que o "inativo" já usa (`enter`: `announce` quando ninguém assume).
- Pela recomendada da P1, quem está offline (sem sinal há 10 min) também cai na fila do setor: o servidor só sabe o "último uso".
- O simulador (`SimulatedEffects`) usa o mesmo `assignable`: diz "entraria na Fila do setor" quando a pessoa está ausente agora.
- Nenhuma outra entrega muda (Assumir, transferência manual, `ClaimTicket`).
**Critérios:**
- [x] Cenários (data provider): ativa e em uso recebe; ativa e sem uso há 10 min vai para a fila do setor com o aviso da fila; desativada vai para a fila (como hoje); ticket sem setor segue a fila geral.
- [x] O simulador diz o mesmo que a entrega real para a mesma pessoa no mesmo momento.
**Verificação:** `--filter "LiveEffects|LiveQueue|AutomationSimulator"`.
**Arquivos:** `app/Services/Bot/Effects/LiveQueue.php`, `tests/Feature/Bot/LiveEffectsTest.php`, `tests/Feature/Livewire/AutomationSimulatorTest.php` (ou `tests/Feature/Bot/BotSimulatorTest.php`)
**Outras opções:** P1 B exige saber quem está no canal `team` pelo servidor (API HTTP do Reverb): tarefa nova antes desta.
**Depende de:** 64a
**Tamanho:** S

## Tarefa 64d: "Ausente" na lista do Transferir (decisão 25)  [testes]
**Descrição:**
- `TicketPanel` (linha 198, onde nasce `$people` com `handling_count`) marca quem está sem uso, numa leitura só (64a).
- No modal (`partials/transfer.blade.php`), ao lado do nome: "Online" (`ok`) se está no canal `team` e em uso; "Ausente" (`warn`, selo e texto) se está no canal e sem uso; nada se está offline. Ausente continua escolhível.
**Critérios:**
- [x] Pessoa online e parada há 10 min aparece com "Ausente", e transferir para ela funciona e a entrega a ela.
- [x] Sem consulta por pessoa (teste de contagem de consultas).
**Verificação:** `--filter "Transfer|TicketPanel|InboxQueryCount"`; DevTools com duas sessões.
**Arquivos:** `app/Services/Inbox/TicketPanel.php`, `livewire/inbox/partials/transfer.blade.php`, `tests/Feature/Livewire/InboxRoutingTest.php` (cenário do Transferir com pessoa ausente)
**Depende de:** 64a
**Tamanho:** S

### Checkpoint W3 (64c e 64d): entrega
- [ ] Suíte, PHPStan, Pint e build verdes.
- [ ] Doubt-driven sobre a 64c (quem deixa de receber; simulador igual à entrega; cache vazio).
- [ ] `conferente-visual` a 1280 e 390: Transferir com uma pessoa online, uma ausente e uma offline.

## Tarefa 64e: Capacidade por pessoa (decisão 25)  [testes]
**Descrição:**
- Migração: `users.max_tickets` (inteiro pequeno, nulo = sem limite).
- Usuários: campo "Atende até N conversas ao mesmo tempo", só para admin (a decisão diz "editado pelo admin"); o supervisor, que também edita usuários, não vê o campo e salvar não mexe no valor. Vazio ou 1 a 99. Auditado como os outros campos do `SaveUser`.
- Só exibe: Assumir, Transferir e Automação não olham o limite.
**Critérios:**
- [x] Admin grava e limpa o limite; supervisor não vê nem altera (o valor fica depois de um salvar do supervisor).
- [x] Pessoa no limite continua recebendo por transferência e pela Automação.
**Verificação:** `--filter "UsersPage|SaveUser|UserAudit"`.
**Arquivos:** migração nova, `app/Models/User.php`, `app/Actions/Users/SaveUser.php`, `app/Livewire/Settings/Users.php`, `livewire/settings/users.blade.php` (os testes em `UsersPageTest`)
**Depende de:** nenhuma
**Tamanho:** M

## Tarefa 64f: SLA cumprido por pessoa (decisão 25)  [testes]
**Descrição:**
- `AttendanceReport::byAgent` ganha `sla_percent` por pessoa, das respostas que já agrupa por `agent_id` e com a regra de `slaPercent`; nenhuma consulta nova.
- Período pela pergunta P4 (`plan.md`), escrito para a recomendada: hoje, como o cartão "SLA cumprido hoje".
- Relatórios › Desempenho por atendente não ganha coluna (a Equipe é quem mostra).
**Critérios:**
- [x] O % da pessoa bate com as respostas dela dentro do SLA; sem resposta medida, nulo.
- [x] O número de consultas do relatório não muda.
**Verificação:** `--filter "AttendanceReport|ReportsSla"`.
**Arquivos:** `app/Services/Reports/AttendanceReport.php`, `tests/Feature/Reports/AttendanceReportTest.php`
**Depende de:** nenhuma
**Tamanho:** XS

## Tarefa 64: Equipe em tabela (decisão 25)  [testes]
**Descrição:**
- `flux:table` com o padrão `.table-cards`: avatar com ponto (Online `ok`, Ausente `warn`, Offline sem ponto), nome, setor(es), estado com selo e texto (Online / Ausente / Offline), carga, SLA cumprido hoje (número e barra; "—" sem resposta medida) e a primeira resposta mediana de hoje (`AttendanceReport`, sem consulta por pessoa).
- Carga: "3 de 5" com barra fina `accent`; sem limite, "3 em atendimento" sem barra; acima do limite, barra cheia e o número real ("6 de 5").
- Online/Offline vêm da presença (`teamPresence`, como hoje); Ausente = online e sem uso (64a). A tela relê a cada 60 s (`wire:poll.60s`) para o Ausente aparecer e sumir sem recarregar. "Em qual conversa" continua.
**Critérios:**
- [x] Online em uso: Online; online parado há 10 min: Ausente em até 1 min; app fechado: Offline.
- [x] Carga, SLA e mediana batem com a Fila e com Relatórios › Hoje.
- [x] A 390 cada pessoa é um card; as consultas não crescem com o número de pessoas.
**Verificação:** `--filter "TeamPage|AttendanceReport|UserActivity"` + `tests/js/presence-state`; DevTools com duas sessões (o "parado há 10 min" pelo cache ajustado à mão).
**Arquivos:** `livewire/team/index.blade.php`, `app/Livewire/Team/Index.php`, `resources/js/team-presence.js` (estado por linha), `tests/Feature/Team/TeamPageTest.php`
**Depende de:** 58, 64a, 64e, 64f
**Tamanho:** M

## Tarefa 65: Cartões de número da Equipe (decisão 25)  [testes]
**Descrição:**
- No topo, `x-stat`: Online agora (online e em uso, contado no navegador pela presença e pelo estado da 64; "N ausentes" abaixo quando houver), Em atendimento (soma), Fila sem responsável (abertos sem dono) e SLA cumprido hoje (% do `AttendanceReport` de hoje).
- "Online agora" muda ao vivo com a presença e a cada releitura de 60 s; os outros, na releitura.
**Critérios:**
- [x] Os quatro números batem com a tabela, com a Fila e com Relatórios › Hoje.
- [x] Rótulo e valor legíveis a 390 (2 por linha).
**Verificação:** `--filter "TeamPage|Stat"`; DevTools.
**Arquivos:** `livewire/team/index.blade.php`, `app/Livewire/Team/Index.php`, `resources/js/team-presence.js` (se o total ficar lá)
**Depende de:** 64
**Tamanho:** S

### Checkpoint X (64e a 65): Equipe
- [x] Suíte, `tests/js`, PHPStan, Pint e build verdes.
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro, como admin e supervisor: Usuários (campo de limite só para admin), Equipe (Online, Ausente, Offline, carga, SLA, cartões ao vivo).

## Tarefa 66: Relatórios: período fixo e cartões com variação (decisão 26)  [testes]
**Descrição:**
- O segmentado de período fica fixo ao rolar (`sticky` abaixo da barra de cima no celular) e com alvo de 44 px no toque (pendência: hoje 40).
- `x-stat` ganha número de 24/600 e a variação com seta (`arrow-up`/`arrow-down`) e texto ("+12 % sobre os 7 dias anteriores"), nunca só cor; nos 4 cartões, quando há base.
- Opção A: os 4 cartões de hoje com rótulos novos ("Atendimentos", "Primeira resposta (mediana)", "SLA cumprido", "Sem resposta além do SLA").
- Outras opções: B acrescenta filtros de setor e atendente (`AttendanceReport` filtra: [doubt]); C troca para média e "tempo médio de atendimento".
**Critérios:**
- [x] A variação aparece com seta e texto e some sem base, como hoje.
- [x] Rolar a página mantém o período à vista nas quatro larguras.
**Verificação:** `--filter "ReportsMarkup|Stat|AttendanceReport|ReportsSla"`; DevTools.
**Arquivos:** `livewire/reports/index.blade.php`, `components/stat.blade.php`, `app/Livewire/Reports/Index.php` (direção da variação)
**Testes que mudam:** `StatTest` (se conferir marcação), `ReportsMarkupTest` (rótulos).
**Depende de:** 39
**Tamanho:** M

## Tarefa 67: Gráficos de barras (decisão 27)  [testes]
**Descrição:**
- Volume por setor e Desempenho por atendente: barras finas com ponta arredondada de 4 px, cor `chart-1` (decisão 27, A), rótulo direto e tooltip no hover e no foco.
- Corrigir os rótulos sobrepostos de "Desempenho por atendente" a 390 (pendência): nome acima da barra ou truncado com `title`.
- Outras opções: B colore por `chart-*` na ordem do setor; C depende de cor no setor (decisão 32).
**Critérios:**
- [x] A 390 nenhum rótulo se sobrepõe, com 1 e com 10 atendentes (conferido com 13 atendentes e nome de 40 letras: o nome trunca e o valor fica à direita).
- [x] Tooltip aparece com mouse e com Tab (Esc fecha); `chart-1` já validado ≥ 3:1 nos dois temas (comentário em `app.css`).
**Verificação:** `--filter "BarChart|AgentChart"`; DevTools a 390 e 1280.
**Arquivos:** `components/bar-chart.blade.php`, `components/agent-chart.blade.php`, `app.css`
**Testes que mudam:** `BarChartTest`, `AgentChartTest` (os que conferem `fill-accent` ou estrutura).
**Depende de:** 66
**Tamanho:** S

## Tarefa 68: Tendência com crosshair  [testes]
**Descrição:**
- Tendência diária: linha de 2 px, crosshair que segue o mouse e o teclado (setas, com o gráfico focável), tooltip com dia e valor. Continua mostrando SLA cumprido por dia.
- Sem animação em reduced-motion.
**Critérios:**
- [x] O crosshair e o tooltip funcionam com mouse e com setas; o valor lido bate com a tabela do gráfico. (Também com toque; rótulos do eixo e do atendente sem sobreposição a 390.)
**Verificação:** `--filter "TrendChart"` + `tests/js` do crosshair (se a regra de ponto mais próximo ficar em JS); DevTools.
**Arquivos:** `components/trend-chart.blade.php`, um JS pequeno do crosshair (se não couber em Alpine), `app.css`
**Testes que mudam:** `TrendChartTest` (se conferir a estrutura do SVG).
**Decisões:** nenhuma.
**Depende de:** 66
**Tamanho:** S

## Tarefa 68b: "Ver como tabela" e legenda do mapa de calor  [testes]
**Descrição:**
- Cada gráfico (setor, atendente, tendência, mapa de calor) ganha título descritivo e um `<details>` "Ver como tabela" visível, que mostra a tabela que hoje é só para leitor de tela (sem duplicar no leitor).
- Mapa de calor com `heat-*` e a legenda "pouco → muito".
**Critérios:**
- [x] "Ver como tabela" abre e fecha nos quatro gráficos, pelo teclado, e o leitor de tela encontra a tabela uma vez só. (`<details>` fechado por padrão com a tabela dentro; a tabela sr-only dos dois gráficos antigos saiu; linhas focáveis da T67 continuam; 44 px no toque. Enter abre, Espaço fecha, conferido no Chrome.)
- [x] A legenda do mapa tem texto, não só cor. ("pouco" e "muito" ao redor de heat-0…5; as células usam heat-0…5.)
**Verificação:** `--filter "BarChart|AgentChart|TrendChart|Heatmap"`; DevTools.
**Arquivos:** `components/bar-chart.blade.php`, `components/agent-chart.blade.php`, `components/trend-chart.blade.php`, `components/heatmap.blade.php`
**Testes que mudam:** `BarChartTest`, `AgentChartTest`, `TrendChartTest`, `HeatmapTest` (os que conferem o `sr-only`).
**Depende de:** 67, 68
**Tamanho:** M

### Checkpoint Y (66 a 68b): Relatórios
- [x] (Correção do checkpoint Y, 11/12) Mapa de calor no claro: `@theme static` emite `heat-1…5` (e todos os tokens de cor; conferido no build: 42 de 42 no `:root`); linhas dos gráficos de barras com 44 px no toque (`min-height` em `[data-chart-row]`); Esc fecha a dica aberta só pelo mouse (listener na `window`, captura); mapa cabe a 360 px e a tabela "Aguardando…" vira card abaixo de `lg` e cabe de 1024 em diante, sem rolagem interna.
- [ ] Suíte, `tests/js`, PHPStan, Pint e build verdes.
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro, como supervisor: período fixo e variação (66), os quatro gráficos (tooltip, crosshair pelo teclado, "Ver como tabela"), sem rótulo sobreposto a 390.

## Tarefa 69: Auditoria: abas e trilha (decisão 28)  [testes]
**Descrição:**
- Abas (`components/audit-tabs.blade.php`) com o visual da especificação: texto `accent-content` e borda inferior de 2 px `accent` na ativa, 44 px no toque (pendência: hoje 38). Continuam links com `aria-current` (são rotas, não painéis).
- Opção A: nomes "Tickets" e "Sistema" de hoje.
- Trilha (eventos de ticket): ação como verbo por extenso no passado ("transferiu", "assumiu", "encerrou"), detalhe que expande (`x-disclosure`) quando passa de uma linha, e o padrão `.table-cards` no celular. Filtros (pessoa, ação, período) como hoje.
- Outras opções: B renomeia as abas para "Trilha de ações" e "Log do sistema"; C cria o log técnico (plano próprio).
**Critérios:**
- [x] Toda ação aparece como verbo por extenso, inclusive as de SLA.
- [x] Detalhe longo expande e recolhe pelo teclado.
- [x] A 390, cada evento é um card e as abas têm 44 px no toque.
- [x] (Checkpoint N) Os links de ticket (2026-000019 etc.) têm 44 px de alvo no toque (hoje 92x24); as abas Tickets e Sistema, 44 px (hoje 39).
**Verificação:** `--filter "AuditPage|TicketsAuditBadge|SlaEventText|HistoryTimeline"`; DevTools como supervisor e admin.
**Arquivos:** `components/audit-tabs.blade.php`, `livewire/audit/index.blade.php`, `app/Support/TicketEventText.php` (verbos)
**Testes que mudam:** `AuditPageTest` e `SlaEventTextTest` (textos das ações); conferir `HistoryTimelineTest` (usa o mesmo texto?).
**Depende de:** 58
**Tamanho:** M

## Tarefa 70: Auditoria: Sistema (decisão 28)  [testes]
**Descrição:**
- Opção A: a tabela de `audit_logs` de hoje com o padrão `.table-cards`, selo do grupo (no lugar do "nível" da especificação), "O que aconteceu", IP em mono e detalhe que expande. Filtros de hoje.
**Critérios:**
- [x] Dados e filtros iguais aos de hoje; só admin vê. (Colunas Data, Grupo, Ação, O que aconteceu, IP; frase com mais de 70 caracteres expande.)
- [x] A 390 cada registro é um card legível (sem rolagem horizontal; Enter abre e Espaço recolhe o detalhe).
**Verificação:** `--filter "SystemLogPage|SystemLogBadge|AuditAction"`; DevTools como admin.
**Arquivos:** `livewire/audit/system-log.blade.php`
**Depende de:** 69
**Tamanho:** S

## Tarefa 71: Lista de automações em cartões (decisão 29)  [testes]
**Descrição:**
- Vocabulário: "Novo workflow" → "Nova automação"; "Workflows" → "Automações" no título, subtítulo, painel e confirmações.
- Cada automação vira um cartão: nome, gatilho por extenso ("Toda conversa nova no WhatsApp Vendas", montado dos canais ativos de hoje), estado, última edição e as ações de hoje (Editar, Versões, Duplicar, Apagar).
- Estado (opção A): "Ativo" (publicado e ligado a canal), "Publicado" (sem canal), "Rascunho" (nunca publicado), com selo e texto.
- "Ativar em…" e "Ativo em…" com 44 px no toque (pendência: hoje 24).
- "Nova automação" abre os modelos de hoje.
- Outras opções: B acrescenta "conversas hoje" (contagem de `BotSession` por fluxo, sem N+1); C cria o estado "Com erro" (dado novo).
**Critérios:**
- [x] Nenhum "workflow" visível na tela (grep no blade e na classe).
- [x] O estado de cada cartão bate com versões e canais; ativar e desativar funcionam como hoje.
- [x] A 1024 com toque (tablet deitado) todo alvo tem 44 px (inclui "Ativar em Comercial · (11)…", hoje 231x35 a 390); abaixo de `lg` a tela é a mensagem da 74.
**Verificação:** `--filter "AutomationIndex|Navigation"`; DevTools.
**Arquivos:** `livewire/automation/index.blade.php`, `app/Livewire/Automation/Index.php` (textos e estado)
**Testes que mudam:** `AutomationIndexTest` (textos "workflow"); `NavigationTest` (se tiver o texto).
**Depende de:** 38
**Tamanho:** M

### Checkpoint Z (69 a 71)
- [ ] Suíte, PHPStan, Pint e build verdes.
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro: Auditoria (supervisor e admin; abas, verbos, expandir), lista de automações a 1280, 1920 e 1024 com toque (abaixo de `lg` a Automação não abre: Tarefa 74).

## Tarefa 72: Editor: canvas, blocos e conexões  [testes]
**Descrição:**
- Canvas em `canvas` com grade de pontos `line` (`.flow-canvas`).
- Bloco em `surface` com `radius-lg`: cabeçalho com ícone colorido pela categoria (`--flow-cat-*`) e título, corpo com o resumo e saídas com rótulo e bolinha (template do nó em `editor.js`).
- Estados: selecionado (borda `accent` e anel); inválido (borda `danger`, anel e ícone de alerta no cabeçalho); em execução (borda `ok` com anel pulsante, parado em reduced-motion).
- Conexões de 2 px `line-strong`; a selecionada em `accent`. Minimapa no canto inferior esquerdo a partir de 1100 px.
**Critérios:**
- [x] Os três estados aparecem com borda e ícone/anel (não só cor), nos dois temas.
- [x] Arrastar, ligar, desfazer e salvar funcionam como hoje.
**Verificação:** `--filter "AutomationEditor|AutomationSimulator"` + `tests/js/flow-*`; DevTools a 1280 e 1920 (simulador para o "em execução").
**Arquivos:** `resources/js/flow-editor/editor.js`, `resources/js/flow-editor/nodes.js` (se o resumo vier de lá), `app.css`
**Testes que mudam:** `tests/js/flow-appearance.test.mjs` (se conferir o template).
**Decisões:** nenhuma.
**Tamanho:** M

## Tarefa 73: Editor: barra superior e painel de 360 px  [testes]
**Descrição:**
- Barra superior: nome, "Testar", "Salvar" (hoje "Salvar rascunho") e "Publicar" (primário). O selo de estado da 71 (decisão 29, A) entra aqui.
- Painel de propriedades com 360 px (hoje 288). A lista de problemas sai da faixa acima do canvas e vai para o topo do painel; clicar num problema seleciona o bloco.
**Critérios:**
- [x] Salvar, Testar e Publicar funcionam como hoje; com problema, "Publicar" mostra a lista no painel.
- [x] Clicar num problema seleciona e mostra o bloco.
- [x] Notas da 73: a 1280 o canvas tem só ~540 px (paleta de 144 px, minimapa só a partir de 1536 px); ligar blocos pelo teclado com "Ligar a…" no painel do bloco (uma lista por saída); erro de saída sem ligação cita a saída pelo nome ("falta ligar a saída “Aberto”"); o leitor de tela ouve o movimento pelas setas ("Bloco X movido para a direita") e as ligações feitas pelo painel. Ligações em `ink-3` (já da 72); selecionar ligação fica de fora.
- Decisão: o botão "Validar" sai da barra (a especificação lista nome, Testar, Salvar e Publicar); "Publicar" com problema já mostra a lista no painel.
**Verificação:** `--filter "AutomationEditor|AutomationEditorSave|AccessibleNames"`; DevTools.
**Arquivos:** `livewire/automation/editor.blade.php`, `resources/js/flow-editor/editor.js` (selecionar pelo problema), `app.css`
**Testes que mudam:** `AutomationEditorTest`, `AutomationEditorSaveTest` (texto "Salvar rascunho").
**Depende de:** 72
**Tamanho:** M

## Tarefa 74: Automação só no computador (decisão 30)  [testes] [doubt]
**Descrição:**
- `Navigation::more` deixa de listar `automacao` (a folha "Mais" só existe abaixo de `lg`); o menu lateral (a partir de `lg`) e a busca Ctrl+K continuam com ela (pergunta P5, recomendada).
- Lista e editor: abaixo de `lg`, no lugar do conteúdo, o estado vazio "A Automação abre só no computador" com o botão "Ir para a Fila" (`route('inbox')`). O conteúdo fica escondido por CSS (`max-lg:hidden`), sem rota nova; o servidor não muda.
- Editor (`flow-editor/editor.js`): só inicia o canvas com `matchMedia('(min-width: 1024px)')`; ao passar para 1024 ou mais (tablet girando) inicia sem recarregar; ao voltar abaixo de 1024 não é destruído (alteração não salva continua ali ao girar de volta) e os atalhos de teclado não agem com o editor escondido. Abaixo de `lg` nada grava.
- O modo "só leitura" do plano antigo, a faixa "Para editar, use um computador" e o achado do Checkpoint A (a barra cobre o painel a 390) deixam de existir. Os textos da especificação mudam na 41e.
**Critérios:**
- [x] A 390 e a 768, "Mais" sem Automação; abrir `/automacao` ou `/automacao/{id}` mostra a mensagem e o botão para a Fila, sem canvas.
- [x] Girar de 768 para 1024 mostra a lista ou o editor sem recarregar; voltar abaixo de 1024 com alteração não salva não perde nem grava nada; nenhum atalho age escondido.
- [x] A 1280 nada muda para supervisor e admin.
**Verificação:** `--filter "Navigation|AutomationIndex|AutomationEditor"` + `tests/js` da regra de iniciar (se virar função pura); DevTools a 390, 768 e 1024, girando.
**Arquivos:** `app/Support/Navigation.php`, `livewire/automation/index.blade.php`, `livewire/automation/editor.blade.php`, `resources/js/flow-editor/editor.js`, `tests/Feature/Layout/NavigationTest.php`
**Testes que mudam:** `NavigationTest` (o cenário de `more()` por papel, linha 63, perde a Automação; `visible()` continua com ela).
**Depende de:** 73
**Tamanho:** M

### Checkpoint AA (72 a 74): editor
- [ ] Suíte, `tests/js`, PHPStan, Pint e build verdes.
- [ ] Doubt-driven sobre a 74 (editor escondido não grava, girar o tablet não perde alteração).
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro: blocos nos três estados, conexões, painel e problemas, a 390 e 768 a mensagem "A Automação abre só no computador" e o "Mais" sem Automação.
- Correções dos achados do checkpoint (11/12):
  - [x] Painel Testar: "Enviar" desabilitado depois do desfecho não mostra spinner (`:loading="false"`).
  - [x] Lista "Corrija antes de publicar/testar": itens de 24 px (44 no toque) com marcador alinhado.
  - [x] Ao abrir e em "Centralizar", o fluxo inteiro cabe na parte visível do canvas a 1024, 1280 e 1920 (sem o piso de zoom de 0,9: a 1024 e 1280 o zoom fica pequeno).
  - [x] Ao abrir (e em "Organizar blocos"), se o fit der zoom < 0,7 usa 0,7 com o Início no canto superior esquerdo da área livre (`openingView`); "Centralizar" continua sem piso.
  - [x] Selo "Alterações não publicadas" quando o rascunho salvo difere da última versão (`Workflow::hasUnpublishedChanges`); checkbox "Fila geral" alinhado ao texto; "id:" técnico escondido; select da Condição chama "Verificar".
  - [x] Barra Testar, Salvar, Publicar; Testar com rascunho inválido marca os blocos; minimapa continua só a partir de 1536 px e `03-telas.md` diz isso.

## Tarefa 75: Configuração em 720 px (decisão 31)  [testes]
**Descrição:**
- `settings-page` com a largura `form` de 720 px numa coluna para toda a Configuração; somem `wide` e `split` (Horário e SLA, Sistema e Backup empilham).
- Abaixo de `lg`, um só respiro lateral (corrige os dois `p-6` aninhados da página com o `settings-page`).
- Abas do submenu com 44 px no toque (pendência: hoje `h-10`).
- Cada tela com título, uma frase e seções em cartões (`x-panel`); salvar por seção onde hoje há botão global no fim.
**Critérios:**
- [x] A 1280 e a 1920, nenhuma tela de Configuração passa de 720 px de conteúdo; tabela larga vira card ou rola dentro do cartão.
- [x] A 390, um só respiro lateral e abas de 44 px no toque.
**Verificação:** `--filter "SettingsPage|SplitLayout|SettingsForms"`; DevTools em todas as telas de Configuração como admin.
**Arquivos:** `components/settings-page.blade.php` e o atributo `width` nas telas que usam `wide`/`split` (só a chamada)
**Testes que mudam:** `SplitLayoutTest` (marcação do `split`: sair), `SettingsPageTest`.
**Depende de:** 50, 58
**Tamanho:** M

## Tarefa 76: Feriados em página própria (decisão 31)  [testes]
**Descrição:**
- Rota nova `configuracoes/feriados` no grupo `can:admin`, com o componente `Holidays` (já faz `authorize('admin')`) como página: `#[Title('Feriados')]` e o `x-settings-page` na view.
- Horário e SLA deixa de embutir `<livewire:settings.holidays>` (`business-hours-page.blade.php:45`); o subtítulo dela perde "feriados".
- `Navigation::items`: "Feriados" (admin, ícone de calendário) no grupo Atendimento, depois de "Horário e SLA".
- Nada que grava muda.
**Critérios:**
- [x] Admin abre Feriados pelo submenu e pela busca Ctrl+K; supervisor e atendente recebem 403.
- [x] Horário e SLA não mostra mais os feriados; adicionar, importar e mudar o tipo funcionam como hoje.
**Verificação:** `--filter "Holidays|ImportHolidays|BusinessHoursPage|Navigation|Palette"`.
**Arquivos:** `routes/web.php`, `app/Support/Navigation.php`, `app/Livewire/Settings/Holidays.php`, `livewire/settings/holidays.blade.php`, `livewire/settings/business-hours-page.blade.php`
**Testes que mudam:** `HolidaysTest` (cenário novo: a rota dá 403 a supervisor e abre para admin); `NavigationTest` (item novo).
**Depende de:** 75
**Tamanho:** S

## Tarefa 76b: Motivos e Encerramento automático separados (decisão 31)  [testes]
**Descrição:**
- Rotas novas no grupo `can:admin`: `configuracoes/motivos-de-encerramento` (`Closing`, título "Motivos de encerramento") e `configuracoes/encerramento-automatico` (`AutoClose`, que já faz `authorize('admin')`, ganha `#[Title]` e o `x-settings-page`).
- `configuracoes/encerramento` redireciona (301) para `motivos-de-encerramento`: favorito e link antigo continuam funcionando.
- Motivos deixa de embutir `<livewire:settings.auto-close>` (`closing.blade.php:55`).
- `Navigation::items`: "Encerramento automático" e "Motivos de encerramento" no grupo Atendimento, depois de "Feriados" (a especificação não cita Motivos; fica junto do automático).
**Critérios:**
- [x] Admin abre as duas páginas pelo submenu e pela busca; supervisor e atendente recebem 403 nas duas; `/configuracoes/encerramento` leva a Motivos.
- [x] Criar, ordenar e apagar motivo e salvar o automático funcionam como hoje.
**Verificação:** `--filter "ClosingPage|AutoClosePage|AutoCloseSettings|MorphKeys|ChildKeys|Navigation"`.
**Arquivos:** `routes/web.php`, `app/Support/Navigation.php`, `app/Livewire/Settings/Closing.php` e `closing.blade.php`, `app/Livewire/Settings/AutoClose.php` e `auto-close.blade.php`
**Testes que mudam:** `ClosingPageTest` (URL nova; cenário do redirecionamento), `AutoClosePageTest` (cenário da rota: 403 a supervisor), `NavigationTest` (itens).
**Depende de:** 76
**Tamanho:** M

### Checkpoint AB0 (75 a 76b): páginas de Configuração
- [ ] Suíte, PHPStan, Pint e build verdes.
- [ ] `conferente-visual` em 1280 e 390 (toque), claro e escuro, como admin: 720 px em todas as telas; Feriados, Motivos de encerramento e Encerramento automático como páginas; o endereço antigo de Encerramento.

## Tarefa 76c: Grupos e rótulos do submenu (decisão 31)  [testes]
**Descrição:**
- Grupos da especificação em `Navigation::items`: "Atendimento" (Setores, Horário e SLA, Feriados, Encerramento automático, Motivos de encerramento, Respostas rápidas, Etiquetas), "Equipe" (Usuários), "Canais e integrações" (Canais, Google Contatos; hoje "Conexões") e "Empresa e sistema" (Empresa, Anexos e retenção, Backup, Sistema; hoje "Empresa").
- Rótulos "Empresa" (hoje "Empresa e assinatura") e "Backup" (hoje "Backup do banco").
**Critérios:**
- [x] Supervisor e admin veem os grupos só com os itens que podem abrir; nenhum grupo vazio.
- [x] A busca Ctrl+K encontra as telas pelos rótulos novos.
**Verificação:** `--filter "Navigation|Sidebar|SettingsPage|Palette|BackupRestoredBell|BackupAlerts|RestoreStatus"`; DevTools.
**Arquivos:** `app/Support/Navigation.php`, `tests/Feature/Layout/NavigationTest.php`
**Testes que mudam:** `NavigationTest` (grupos e rótulos); os textos "Configuração > Backup do banco" de `BackupRestoredBellTest`, `BackupAlertsTest` e `RestoreStatusTest` (decisão técnica do orquestrador).
**Depende de:** 76b
**Tamanho:** S

### Checkpoint AB0 (75 a 76b): páginas de Configuração
- [ ] Suíte, PHPStan, Pint e build verdes.
- [ ] `conferente-visual` em 1280 e 390 (toque), claro e escuro, como admin: 720 px em todas as telas; Feriados, Motivos de encerramento e Encerramento automático como páginas; o endereço antigo de Encerramento.

## Tarefa 76c: Grupos e rótulos do submenu (decisão 31)  [testes]
**Descrição:**
- Grupos da especificação em `Navigation::items`: "Atendimento" (Setores, Horário e SLA, Feriados, Encerramento automático, Motivos de encerramento, Respostas rápidas, Etiquetas), "Equipe" (Usuários), "Canais e integrações" (Canais, Google Contatos; hoje "Conexões") e "Empresa e sistema" (Empresa, Anexos e retenção, Backup, Sistema; hoje "Empresa").
- Rótulos "Empresa" (hoje "Empresa e assinatura") e "Backup" (hoje "Backup do banco").
**Critérios:**
- [x] Supervisor e admin veem os grupos só com os itens que podem abrir; nenhum grupo vazio.
- [x] A busca Ctrl+K encontra as telas pelos rótulos novos.
**Verificação:** `--filter "Navigation|Sidebar|SettingsPage|Palette|BackupRestoredBell|BackupAlerts|RestoreStatus"`; DevTools.
**Arquivos:** `app/Support/Navigation.php`, `tests/Feature/Layout/NavigationTest.php`
**Testes que mudam:** `NavigationTest` (grupos e rótulos); os textos "Configuração > Backup do banco" de `BackupRestoredBellTest`, `BackupAlertsTest` e `RestoreStatusTest` (decisão técnica do orquestrador).
**Depende de:** 76b
**Tamanho:** S

## Tarefa 77: Setores e Usuários (decisões 32 e 33)  [testes]
**Descrição:**
- Setores: lista com nome, estado (Ativo / Fora do menu / Desativado com selo), pessoas do setor (contagem de `sector_user`; decisão 32, B) e ordem. Excluir com ticket aberto (decisão 33, A): `DeleteSector` já recusa com "transfira ou encerre antes"; o aviso ganha o número de tickets.
- Usuários: tabela com o padrão `.table-cards`: nome e avatar, papel (Atendente / Supervisor / Administrador), setores, estado e ações por linha num botão de ícone com menu (Editar, Desativar/Reativar). "Novo usuário" primário.
- Outras opções: 32 C acrescenta "último acesso" (lido da auditoria de login); 33 B move os tickets na confirmação (regra nova: [doubt]).
**Critérios:**
- [ ] Criar, editar, ordenar, desativar e apagar setor funcionam como hoje; o aviso de exclusão bloqueada traz o número de tickets.
- [ ] Criar, editar, desativar e reativar usuário funcionam como hoje; a 390 cada usuário é um card.
- [ ] As contagens de pessoas não fazem uma consulta por setor.
- [ ] (Checkpoint P) Os botões "Editar" e "Desativar" da linha de Usuários têm 44 px de alvo no toque (hoje 68x24 e 69x24); com o botão de ícone com menu da descrição isso já se resolve.
**Verificação:** `--filter "SectorsCrud|SectorsPage|UsersPage|UserAvatar|UserAudit|SessoesEncerradas"`; DevTools como admin e supervisor.
**Arquivos:** `livewire/settings/sectors.blade.php`, `app/Livewire/Settings/Sectors.php`, `livewire/settings/users.blade.php`
**Testes que mudam:** `SectorsPageTest` (texto do aviso), `UsersPageTest` (se conferir botões soltos).
**Depende de:** 76c, 64e (o campo de limite já está no formulário)
**Tamanho:** M

### Checkpoint AB (76c e 77)
- [ ] Suíte, PHPStan, Pint e build verdes.
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro, como admin e supervisor: submenu (grupos e rótulos), Setores, Usuários.

### Correções dos checkpoints AB0 e AB (12/12)
- [x] Alvos de 44 px no toque: a regra global já dava 44 px aos botões `xs` por `::before` (medição por clique, não pelo retângulo); faltava espaço entre alvos vizinhos. Subir/Descer (Setores e Motivos) ficam lado a lado e Editar/Apagar (Etiquetas) e o interruptor ao lado da lixeira (Motivos) ganham folga no toque (`pointer-coarse:`), sem sobreposição.
- [x] Interruptor e caixa de seleção com rótulo: linha de 44 px de altura (o rótulo é `<label>`) e `::before` de 44 na caixa (Canais, Sistema); alvo medido: 324x44 e 143x44.
- [x] Seletor de arquivo de Feriados e Backup com 44 px no toque; "Mais opções" de Canais com 44.
- [x] Setores e Motivos sem o título do painel repetido.
- [x] Setores: recusa do servidor (ticket aberto, estado inválido) redesenha o seletor com o valor real (`refusals` na chave, como em Motivos).
- [x] Canais: "Mais ações do canal", "Salvar nome" e "Enviar teste" têm nome acessível (snapshot de acessibilidade).
- [x] Usuários a 1280: selo Administrador sem encostar em Setores; Motivos a 390 sem linha desalinhada.

## Tarefa 78: Horário e SLA, e Feriados (decisões 32 e 34)  [testes] [doubt]
**Descrição:**
- Grade da semana (decisão 34, A): uma linha por dia com o interruptor "Aberto" (`flux:switch`); ligado, as faixas do dia (uma ou mais) e "+ Faixa"; desligado = dia sem faixa (o que já significa "fechado" hoje).
- SLA de primeira resposta (global, como hoje) e a prévia "âmbar a partir de N min, vermelho depois de M" (decisão 32, B), com N = 80 % de M pela regra de `SlaClock`.
- Feriados (página própria desde a 76): lista agrupada por ano com selo do tipo (os 5 tipos de hoje), adicionar e importar por arquivo como hoje.
- Outras opções: 34 B força uma faixa por dia (perde o almoço); 34 C mantém o "dia sem faixa"; 32 A tira a prévia.
**Critérios:**
- [x] Ligar e desligar um dia e editar faixas gravam o mesmo formato de hoje; dia com almoço continua com duas faixas.
- [x] A prévia acompanha o valor digitado e bate com o âmbar do card da Fila.
- [x] Feriados agrupados por ano; adicionar e importar funcionam como hoje.
**Verificação:** `--filter "BusinessHoursPage|BusinessHours|Holidays|ImportHolidays|SettingsAudit"`; DevTools.
**Arquivos:** `livewire/settings/business-hours-page.blade.php`, `app/Livewire/Settings/BusinessHoursPage.php` (se o interruptor precisar de ação), `livewire/settings/holidays.blade.php`
**Testes que mudam:** `BusinessHoursPageTest` (cenário do interruptor: grava o mesmo que remover as faixas).
**Depende de:** 76
**Tamanho:** M

## Tarefa 79: Motivos de encerramento e Encerramento automático (decisão 32)  [testes]
**Descrição:**
- Motivos de encerramento (página própria desde a 76b): lista com ordem, "exige resumo" e ativo, como hoje, no visual de cartões.
- Encerramento automático (página própria): interruptor, "depois de N horas sem resposta do cliente", só no horário de atendimento, aviso antes e mensagem de despedida, como hoje; prévia da mensagem em bolha (decisão 32, B) que acompanha o texto.
- "Motivo usado" não entra (função nova).
**Critérios:**
- [x] Tudo grava como hoje; a prévia mostra o texto digitado com as quebras de linha (e o contador N / 500).
- [x] A 390 a prévia cabe sem rolagem horizontal.
**Verificação:** `--filter "ClosingPage|AutoClosePage|AutoCloseSettings|ChildKeys"`; DevTools.
**Arquivos:** `livewire/settings/closing.blade.php`, `livewire/settings/auto-close.blade.php`, um componente de prévia em bolha (`components/bubble-preview.blade.php`), `app.css`
**Depende de:** 76b
**Tamanho:** S

## Tarefa 80: Respostas rápidas e Etiquetas (decisão 32)  [testes]
**Descrição:**
- Respostas rápidas: tabela (padrão `.table-cards`) com atalho em mono (`/boleto`), texto truncado e setor; criar e editar num painel lateral (`flux:modal` flyout de 480 px; folha no celular) com contador de caracteres e prévia em bolha (decisão 32, B; o componente da 79).
- Etiquetas: lista com o chip, escopo (Contato / Conversa) e uso; editar com nome e a paleta dos 12 tons e prévia nos dois formatos (contato e conversa).
**Critérios:**
- [x] Criar, editar e apagar resposta rápida e etiqueta funcionam como hoje; fechar o painel com texto digitado não perde o texto sem aviso (regra do `inboxModal`).
- [x] O contador e a prévia acompanham a digitação.
**Verificação:** `--filter "QuickReplies|Tags|SelectPlaceholders|TicketTags"`; DevTools.
**Arquivos:** `livewire/settings/quick-replies.blade.php`, `app/Livewire/Settings/QuickReplies.php` (abrir/fechar o painel), `livewire/settings/tags.blade.php`
**Testes que mudam:** `QuickRepliesTest` (se usar o formulário inline).
**Depende de:** 79
**Tamanho:** M

### Checkpoint AC (78 a 80)
- [ ] Suíte, PHPStan, Pint e build verdes.
- [ ] Doubt-driven sobre a 78 (o interruptor grava o mesmo que hoje).
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro: Horário (dia com almoço), prévia do SLA, Feriados, Encerramento, Respostas rápidas (painel e folha), Etiquetas.
- [x] Correções do checkpoint: área de toque dos botões de 24 px já é 44 px por `::before` (medida com elementFromPoint, nada mudou); paleta de Etiquetas com 44 px e um grupo de rádio (setas); nomes com contexto em Motivos, Horário e Encerramento (fieldset); prévia vazia sem bolha; Fechar primeiro na ordem de Tab; painel lateral abaixo de `lg` vira folha embaixo (altura pelo conteúdo, até 90dvh).

## Tarefa 81: Canais e Google Contatos (decisão 32)  [testes]
**Descrição:**
- Canais: um cartão por número com estado (Conectado `ok` / Desconectado `danger` / Aguardando QR `warn`, selo e texto), número, sessão em mono e as ações de hoje; "Reconectar" mostra o QR no próprio cartão; "Desconectar" com `x-confirm-dialog`.
- Google Contatos: estado da conexão, conta e as ações de hoje (conectar, reconectar, desconectar). "Última sincronização" só com a decisão 32 = C.
**Critérios:**
- [x] Todas as ações do cartão (renomear, desativar, importar histórico, QR, pareamento por código) funcionam como hoje.
- [x] Estado por selo e texto, não só cor; a 390 o cartão e o QR cabem.
- [x] (Checkpoint N) Checkbox "Importar histórico" (18x18) e interruptor (32x20) com alvo de 24 px ou mais (WCAG 2.5.8), por espaçamento ou área de clique maior.
**Verificação:** `--filter "ChannelsScreen|ChannelsCalls|ChannelCardCalls|ChannelCardDesativado|InactiveChannel|GoogleConnection|GoogleAutoCreateSetting"` + `tests/js/channel-qr-options`; DevTools como admin.
**Arquivos:** `livewire/settings/channels.blade.php`, `livewire/settings/channel-card.blade.php`, `livewire/settings/google-contacts.blade.php`
**Depende de:** 75
**Tamanho:** M

## Tarefa 82: Empresa e Anexos e retenção (decisão 32)  [testes]
**Descrição:**
- Empresa: nome, logo (uploader com recorte de hoje) e a prévia do logo no menu e no login lado a lado; assinatura da empresa: ligada, modelo e posição como hoje (a escolha por pessoa, `users.sign_messages`, está sem uso), com o interruptor rotulado "Assinar com o nome de quem enviou" e prévia em bolha (decisão 32, B).
- Anexos e retenção: uso, prazo (constante de hoje) e a consequência por extenso ("Fotos com mais de N dias são apagadas toda noite"), "Executar expurgo agora" como hoje.
- Segmento, prazo editável e logo por arrastar não entram (decisão 32).
**Critérios:**
- [x] Nome, logo e assinatura gravam como hoje; a prévia muda com o modelo e a posição.
- [x] A frase de retenção usa o prazo real (`PurgeMediaCommand::RETENTION_DAYS`), não um número escrito à mão.
**Verificação:** `--filter "CompanyPage|CompanyLogo|CompanyNameUi|RetentionPage"`; DevTools.
**Arquivos:** `livewire/settings/company.blade.php`, `livewire/settings/retention.blade.php`
**Testes que mudam:** `RetentionPageTest` (frase).
**Depende de:** 79
**Tamanho:** S

## Tarefa 83: Backup e Sistema (decisão 35)  [testes] [doubt]
**Descrição:**
- Backup: "Criar backup agora" (primário), lista com data, tamanho e "Baixar", e "Restaurar" num cartão separado. Opção A: a confirmação continua pedindo a palavra digitada e ganha a caixa `danger-soft` com o texto da perda e a data do backup ("Tudo o que foi feito depois de 09/12, 03:00 se perde. Isso não pode ser desfeito.").
- Sistema: versão em mono, "Você está na última versão" ou "Versão X disponível" com notas e "Atualizar" (com `restart-overlay`); token e "Zerar sistema" continuam, com a mesma confirmação por palavra.
- Outra opção: B troca a palavra digitada por `x-confirm-dialog` (muda a proteção: [doubt] e testes de restauração).
**Critérios:**
- [x] Restaurar, atualizar e zerar continuam exigindo a palavra; o texto da perda mostra a data certa do backup escolhido.
- [x] Nenhuma ação destrutiva sai sem confirmação; o resto (baixar, enviar .dump, bancos guardados) funciona como hoje.
**Verificação:** `--filter "BackupsPage|BackupsRestore|SystemPage|ResetSystemPage|SystemUpdate"`; DevTools como admin (sem confirmar a restauração no banco real).
**Arquivos:** `livewire/settings/backups.blade.php`, `livewire/settings/system.blade.php`
**Testes que mudam:** `BackupsRestoreTest` (se conferir o texto da confirmação).
**Depende de:** 75
**Tamanho:** M

### Checkpoint AD (81 a 83)
- [ ] Suíte, `tests/js`, PHPStan, Pint e build verdes.
- [ ] Doubt-driven sobre a 83 (a palavra digitada continua protegendo).
- [ ] `conferente-visual` em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro, como admin: Canais (estados e QR), Google, Empresa (prévias), Retenção, Backup e Sistema (diálogos de confirmação abertos, sem confirmar).

### Correções do checkpoint AD (12/12)

- [x] 1. QR e Código de pareamento com 44 px no toque (conferido a 390).
- [x] 2. Toast que fica: `--alert-toast-h` entra no scroll-padding-bottom (Tab em Canais a 390 com canal caído: nenhum foco sob o toast).
- [x] 3. Textos: crases (Backup), "Ainda não consultado" (Sistema), "Passaram do prazo: 0 anexos" (Retenção), "Google Contatos".
- [x] 4. Caixa de seleção com 24 px clicáveis no desktop (interruptor já tinha 24; conferido por elementFromPoint).
- [x] 5. Confirmação de apagar canal (e das outras ações do cartão) em perigo.
- [x] 6. Ficha de Contatos: Fechar primeiro (x-flyout-close), foco no modal nativo (mesmo comportamento do painel de Etiquetas).
- [x] Extras: pint no GoogleConnectionTest; sem ids repetidos na Fila a 1280 e a 390.

### Checkpoint final (fim da Fase 4)
- [ ] Suíte inteira, `tests/js`, PHPStan, Pint e `npm run build` verdes.
- [ ] `accessibility-engineering` em 1280 e em 390 com toque: Tab percorre cada tela sem perder o foco; leitor de tela nas tabelas que viram card, nos gráficos ("Ver como tabela"), no sino ("Agora" e ponto), no toast que fica e nos estados de erro; `prefers-reduced-motion` sem animação.
- [ ] `conferente-visual` em todas as telas fora do Inbox (Acesso, Erros, Minha conta, Instalação, Contatos, Histórico, Equipe, Relatórios, Auditoria, Automação, Configuração), em 1280, 1920, 390 e 768 (toque em 390 e 768), claro e escuro, com os três papéis.
- [ ] `revisor` (Opus) no diff da Fase 4: `git diff 7815782a..HEAD` (só esta fase).
- [ ] Atualizar o `05-inventario.md` (o que saiu em cada fase e o que ficou como ideia).
- [ ] PR única (Fases 1 a 4) quando o dono pedir; depois, staging, teste e produção (decisão de 10/12).

### Correções da conferência parcial da Fase 4 (11/12)

- [x] 1. Relatórios › Desempenho por atendente: o vazio sai de dentro da tabela e fica centrado a 390 px.
- [x] 2. Contatos, busca sem resultado: vazio fora da tabela, centrado a 390 px.
- [x] 3. Ficha do contato: "Iniciar conversa" e "Editar contato" com 44 px no toque.
- [x] 4. Relatórios, lista do SLA: link do cliente (os "Carga NNN") com 44 px no toque.
- [x] 5. Segurança: parágrafo da verificação em duas etapas em `ink-2` (8,98:1 no claro, 10,54:1 no escuro).
- [x] 6. Confirmar senha: fundo do separador acompanha o da página abaixo de sm; título à esquerda (confirmar senha e duas etapas, pelo `x-auth-header`).
- [x] 7. Entrar: linha "Manter conectado" com 44 px no toque.
- [x] 8. Editor da Automação: (a) revalida depois de desfazer/refazer; (b) erros com o nome do bloco; (c) "entraria na Fila geral"; (d) blocos focáveis com nome, Enter abre o painel, Delete apaga, setas movem; (e) Validar grava o rascunho (intencional, testado) e a tela diz "Rascunho salvo às HH:MM".
- [x] 9. Ficha a 1280: foco no título ao abrir; "Dia Dia"/"Mês Mês" é do Chrome (confirmado numa página em branco), não se corrige no app.
- [x] 10. Contatos, busca no celular: placeholder "Buscar contatos" abaixo de sm; "Limpar campo" com 44 px no toque.
- [x] 11. Busca Ctrl+K: destaque com fundo `accent-soft` e texto `ink` (13:1 ou mais nos dois temas).

### Correções do checkpoint V/W, segunda rodada (11/12)

- [x] 1. Histórico: a tabela responde à largura do contêiner (`@container`), não à da tela: Motivo sai abaixo de 68rem e a Duração abaixo de 54rem; Contato com mínimo de 12rem. Conferido com a barra expandida a 1024 (Contato 191 px), 1100 (267), 1280 (351) e 1920 (767), sem rolagem horizontal.
- [x] 2. Folha de Detalhes a 390 com toque: "Histórico" e "Conversar" com 44 px (`.sheet .h-6` no CSS do toque).
- [x] 3. Alvos de toque a 390: player de áudio, "Abrir"/"Baixar", `.bubble-menu` e `.urg-overdue` já têm o `::before` de 44 px e ele vale (conferido com `elementFromPoint` acima e abaixo de cada alvo); sem mudança. Abas do compositor e rádio "Todos": exceção aceita (segmentados do Flux).
- [x] 4. `echo.js`: o meta "csrf-token" não existe; o `/broadcasting/auth` responde 200 porque o Laravel 13 aceita o mesmo site pelo `Sec-Fetch-Site`. O token passa a vir do `[data-csrf]` do Livewire (navegador sem esse cabeçalho não leva 419).

### Rodapé da conversa sem piscar o Assumir (12/12, fix/rodape-assumir)
- [x] Presença ainda desconhecida conta como sem colega: campo de resposta direto; o Assumir só aparece com colega confirmado e campo vazio (`ticket-presence.js`, teste em `tests/js/ticket-presence.test.mjs`). A corrida de dois envios segue no servidor (`ReplyClaim`).
- [x] Skeleton: conferido no Chrome (390 com toque e 1280, inclusive Slow 4G com CPU 6x). Não há quadro vazio nem quebrado entre o clique e a conversa pronta (troca num quadro só, rodapé já na altura final), então nenhum skeleton foi adicionado.


## Skeleton A: conversa e Fila (estados de carregamento)
- [x] Celular: tocar num card mostra na hora o esqueleto da conversa (cabeçalho, bolhas, rodapé na altura final); barras do celular somem no clique, sem pulo na troca.
- [x] Desktop: a conversa antiga esmaece na hora; passados 300 ms entra o esqueleto de bolhas; idem Detalhes (xl).
- [x] Transferir e Encerrar: cabeçalho esmaece enquanto o painel abre; formulário esmaece no envio. Ficha de Contatos: 2 idas viraram 1 e a linha esmaece. Histórico: linha esmaece.
- [x] Abas, busca e filtros da Fila: lista esmaece (100 ms) com aviso para leitor de tela. "Todos": o segundo passo é a inicialização do Alpine nos ~200 cards (sem mudança visível); não eliminado sem limitar a lista (fora do escopo).
- [x] aria-busy e região role="status" sempre presente; reduced-motion sem brilho (o atraso de 300 ms continua).

## Skeleton B: tabelas e páginas (estados de carregamento)
- [x] Auditoria, Histórico, Relatórios e Contatos: conteúdo de antes esmaece a partir de 100 ms; passados 300 ms o esqueleto o cobre (a região mantém a altura do conteúdo, sem pulo) e há altura mínima; resposta rápida não mostra esqueleto (componente `x-loading-region`).
- [x] aria-busy na região e `role="status"` sempre renderizado, com "Carregando…" só durante a carga (cai também em erro); abrir a ficha (Contatos, Histórico) e Transferir/Encerrar também avisam.
- [x] Respostas rápidas e Etiquetas: abrir o formulário é 1 pedido (antes 2).

## Skeleton C: navegação e editor (estados de carregamento)
- [x] Menu lateral (menos a Fila), Configuração e abas de Auditoria usam `wire:navigate.hover` (pré-carrega a página ao passar o mouse e também no foco por Tab, aceito: as páginas com `.hover` não gravam nada, auditado); a barra inferior do celular não (toque). Os cartões de ligação (atendimento anterior) e a Fila voltaram a `wire:navigate` simples (ver as correções da revisão). Clicar depois do hover navega sem pedido novo.
- [x] Barra de progresso do navigate na cor de destaque do tema (`--livewire-progress-bar-color: var(--color-accent)`, claro e escuro); o reduced-motion global já zera as transições.
- [x] Automação: o link Editar passa a usar `wire:navigate`. O módulo do editor vai para o `<head>` (`@push('head')`), que o Livewire espera antes de trocar o `<body>`. Ida e volta 3 vezes sem erro; `accumulateOnCtrl().destroy()` e o cancelamento do `matchMedia` evitam vazamento; sair no meio da montagem não deixa editor morto.
- [x] Esqueleto do canvas enquanto o editor monta (entra depois de 300 ms), `aria-busy` e `role="status"` "Carregando o editor…".
- [x] Contatos: fechar a ficha manda 1 pedido (`$set`), guardado por `selectedId` (ver as correções da revisão).

### Correções da revisão de fix/rodape-assumir (12/12)
- [x] I1: o cartão de ligação (atendimento anterior) volta a `wire:navigate` sem `.hover` (abrir `/inbox?ticket=ID` marca a conversa como vista). Auditoria dos outros `.hover`: nenhum `mount()`/`render()` das telas do menu, de Configuração e da Auditoria grava nada.
- [x] I2: Contatos, a guarda do `x-on:close` é `$wire.selectedId !== null`; fechar (X, Esc) limpa `?contato=` e F5 não reabre (Chrome, 1280 e 390).
- [x] M0: `role="status"` fora de qualquer elemento com `aria-busy` (loading-region, Fila, editor, Encerrar, Transferir, coluna da conversa); o cabeçalho, a coluna da conversa e os formulários de Encerrar e Transferir perderam o `aria-busy` porque guardam regiões vivas.
- [x] M3: a Fila sem `.hover` (página viva). O foco por Tab pré-carrega as páginas do menu: aceito, sem efeito colateral; `navigate-prefetch.js` foi removido (dependia de detalhe interno do Livewire).
- [x] M4: a coluna da conversa fica `inert` enquanto o esqueleto a cobre.
- [x] Editor/lista da Automação: o Voltar do navegador recarrega do servidor (`history-fresh.js`, evento `livewire:navigate` com `history` e `cached`), em vez de restaurar o HTML guardado (grafo e status velhos).
- [x] M2: o store `openTicket` zera ao sair do Inbox (o painel do Histórico não herda a espera).
- [x] M5: `x-on:close` morto removido de Etiquetas e Respostas rápidas, comentário corrigido.
- [ ] M1 (dois cliques rápidos em cards: o esqueleto some na segunda espera; o Livewire 4.4.10 adia a ação, não cancela) fora desta rodada: não corrigido.
- Editor da Automação, Salvar, "← Automação", Voltar: reabre com o grafo de antes do Salvar (8 blocos em vez de 9). Anterior à branch (o "← Automação" já usava `wire:navigate` e o Voltar do Livewire restaura o HTML guardado ao sair); só relatado.

## Para depois (anotado pelo dono em 12/12; não começar sem pedido)
- [x] (entregue no #222) Atendimento anterior aberto pela coluna da direita da conversa (ex.: ticket 15 no staging): hoje sai da Fila, vai para o Histórico e abre lá a folha do ticket anterior. Deve abrir só a folha/painel lateral com o histórico do atendimento anterior por cima da conversa atual; ao fechar, continua na Fila com a mesma conversa aberta (sem trocar de página nem perder rascunho/rolagem).
- [x] (entregue no #222) Editor da Automação: avisar ao sair com alterações não salvas (antes e depois do wire:navigate o rascunho não salvo some sem aviso).

### Ajustes da conferência rc.2 (12/12)
- [x] Esqueleto de Auditoria, Histórico, Relatórios e Contatos só depois de 1 s (`.delay.longest` no `loading-region`); esmaecido, `aria-busy` e `role="status"` seguem em 100 ms.
- [x] Abas da Fila (`data-test="queue-tabs"`) ganham os 44 px no toque pelo mesmo `::before` do segmentado de Relatórios e da densidade; no desktop nada muda.
- [x] Celular: o esqueleto da conversa entra no mesmo quadro da coluna (`x-bind:hidden` no lugar de `x-show`, que mostra só no `requestAnimationFrame` seguinte).

# Tarefas: PR A — folha do atendimento anterior, aviso de rascunho, Conectado de novo

Plano e decisões: `tasks/plan.md`, seção "PR A" no topo. Skills: `incremental-implementation` + `frontend-ui-engineering` + `test-driven-development`; `doubt-driven-development` no pedido ao `revisor` nas tarefas [doubt]; `revisor-de-testes` antes das tarefas [testes]. Comandos: `php artisan test --filter …`, `node --test tests/js/<arquivo>.test.mjs`, `npm run build`. Cobre os dois itens de "Para depois (12/12)" (não marcar aqui; só depois do merge).

## Tarefa 84: Paginação de Contatos e do Histórico esmaece (XS)
**Descrição:** acrescentar `page,gotoPage,nextPage,previousPage` ao `target` do `x-loading-region`, como na Auditoria (`audit/index.blade.php:26`). Contatos (`contacts/index.blade.php:29`) foi achado no staging. O Histórico (`history/index.blade.php:95`) tem o mesmo defeito e entra junto. O Log do sistema não tem `loading-region` e fica de fora.
**Critérios:**
- [x] Em Contatos e no Histórico, ir para as páginas 2 e 3 (números, "Próxima" e "Anterior") esmaece a lista a partir de 100 ms e põe `aria-busy`, com "Carregando…" no `role="status"`. Passado 1 s, entra o esqueleto, como na busca.
- [x] A busca, os filtros e o abrir da ficha continuam como hoje.
**Verificação:** suíte verde; DevTools com Network em Slow 4G a 1280 e a 390. Sem teste novo: `wire:target` é marcação (CLAUDE.md).
**Arquivos:** `resources/views/livewire/contacts/index.blade.php`, `resources/views/livewire/history/index.blade.php`
**Testes que mudam:** nenhum.
**Depende de:** nada
**Tamanho:** XS

## Tarefa 85: URL do desktop acompanha a conversa  [testes] [doubt]
**Descrição:** pergunta A1, escrita para a opção A. A partir de `lg` no Inbox, o `planSync` de `inbox-history.js` passa a devolver `replace` quando o `?ticket=` da URL difere da conversa da tela. Ele nunca devolve `push` (o Voltar continua como a decisão 6 da Fase 3). O `replace` acerta também o estado do Livewire (`alpine.url`, como o `seed` de todo.md:726). Com B, a tarefa vira "remover `?ticket=` depois do `mount()`" nos mesmos arquivos.
**Critérios:**
- [x] A 1280, abrir uma conversa a partir de `/inbox` sem parâmetro põe `?ticket=ID` sem entrada nova.
- [x] Chegar por `/inbox?ticket=A` e abrir B troca a URL para `?ticket=B` sem entrada nova. O Voltar sai do Inbox como hoje, e o F5 reabre B.
- [x] Redimensionar de 1280 para 390 com a conversa aberta, e de volta, não empilha entradas nem fecha a conversa: o Voltar segue a regra da largura em que está.
- [x] Fechar a conversa tira o parâmetro. Ir a outra tela por `wire:navigate` e voltar não reabre A.
- [x] Abaixo de `lg` e no Histórico (`wide`), nada muda: os cenários atuais de `tests/js/inbox-history.test.mjs` continuam passando.
**Verificação:** `node --test tests/js/inbox-history.test.mjs`, com cenários novos de `planSync` no desktop (data provider: mesma conversa, outra conversa, conversa fechada, primeira leitura); suíte JS inteira; DevTools a 1280 e a 390.
**Arquivos:** `resources/js/inbox-history.js`, `tests/js/inbox-history.test.mjs`
**Testes que mudam:** só os cenários novos; os de `narrow` e `wide` não mudam.
**Depende de:** nada
**Tamanho:** S

### Checkpoint AE (84 e 85)
- [ ] Suíte, `tests/js`, PHPStan, Pint e build verdes.
- [ ] Doubt-driven sobre a 85 (estado do histórico do navegador × Livewire).

## Tarefa 86: Atendimento anterior: componente e permissão  [testes] [doubt]
**Descrição:**
- **Componente novo:** `App\Livewire\Inbox\PreviousTicket`, com `$ticketId` público (a transcrição incluída precisa dele).
- **Leitura:** ouve `previous-ticket` (`{ id }`) e lê por `HistoryTicketView::for($user, $id)`, que já filtra por `inHistoryOf`.
- **A view entra mínima,** só com o que o teste precisa; o visual é a 87.
- **Fica de fora desta tarefa:** nenhum cartão aponta para o componente ainda. O link e o gatilho mudam juntos na 87, então a tela de hoje não muda aqui.
- **Nada passa por `Inbox::open()`:** ele zera rascunho e anexos e marca como visto.
**Critérios:**
- [x] O componente recebe o ticket só quando a pessoa o lê no histórico. Ticket de outro setor para o atendente, ticket ainda aberto ou id inexistente dão "Este atendimento não está disponível": sem 403 e sem derrubar a Fila (data provider com os papéis).
- [x] Abrir a folha não grava nada: o visto (`agent_seen_at`), os `ticket_events` e o ticket aberto no Inbox continuam como estavam.
**Verificação:** `--filter PreviousTicket`; suíte inteira.
**Arquivos:** `app/Livewire/Inbox/PreviousTicket.php` (novo), `resources/views/livewire/inbox/previous-ticket.blade.php` (novo), `tests/Feature/Inbox/PreviousTicketTest.php` (novo)
**Testes que mudam:** só o novo `PreviousTicketTest`: um teste de permissão com data provider e um de "não grava nada".
**Depende de:** nada
**Tamanho:** S

## Tarefa 87: Atendimento anterior: a folha no Inbox e o cartão que a abre  [testes] [doubt]
**Descrição:**
- **Link:** `ContactCardData::links()` passa a dar `preview: true` e `href` nulo no Inbox (ficha compacta e não só leitura) para o encerrado que a pessoa lê. O aberto (`select`), a ficha de Contatos e o painel do Histórico não mudam.
- **Desenho:** `flux:modal variant="flyout" position="right"` com classe `sheet`. No desktop tem 640 px, a mesma largura do painel do Histórico; abaixo de `lg` é a folha da Fase 3, com o `sheet-history.js` como está.
- **Onde monta:** o componente da 86 entra uma vez em `inbox.blade.php`, fora do `<aside id="ticket-details">`.
- **Gatilho:** em `contact-card-compact-more.blade.php`, o `x-link-card` do item com `preview` recebe `wire:click="$dispatch('previous-ticket', { id: … })"` e vira `<button>`.
- **Cabeçalho:** protocolo (mono), aberto e encerrado em, setor, motivo e, se houver, o resumo.
- **Corpo:** `@include('livewire.inbox.transcript', [..., 'readonly' => true])`, o mesmo do Histórico, dentro da mesma coluna rolável (`flex-col-reverse`, `reading-column`, `history/index.blade.php:190-198`). O aviso "Mostrando as últimas 200 mensagens" (`$hasMore`/`$limit`) fica fora do `@include` e é repetido. O autor de cada mensagem e o selo da Automação vêm de lá, e é por esse caminho que a IA vai entrar.
- **Rodapé:** link discreto "Abrir no Histórico" (`route('historico', ['ticketId' => …])`, `wire:navigate`).
- **O que não fazer:** não aninhar `x-ticket-details` nem duplicar a transcrição.
**Critérios:**
- [x] No `ContactCardDataTest::modos`, só o cenário "inbox, encerrado" muda (de `historico` para a folha); os outros cinco ficam iguais.
- [x] Clicar num anterior encerrado abre a folha sobre a conversa atual, com retorno em até 100 ms (esqueleto ou cartão esmaecido com `aria-busy`) e sem quadro vazio. A Fila e a conversa não recarregam.
- [x] Fechar (X, Esc, véu, arrastar; Voltar a 390) volta à mesma conversa, com rascunho, anexos e rolagem intactos e o foco no cartão que abriu.
  - A 390, com a folha de detalhes aberta, a folha nova abre por cima.
  - O Voltar fecha primeiro a nova, depois a de detalhes.
- [x] Acessibilidade:
  - título da folha como nome acessível;
  - foco preso na folha;
  - X e "Abrir no Histórico" com 44 px no toque e foco visível.
- [x] Sem ids repetidos na página com as duas transcrições. O console fica sem erro de autorização de canal: o `ticketChannel` do `@include` segura o `private-ticket.N` do anterior enquanto a folha existe, e o canal da conversa atual continua.
- [x] "Abrir no Histórico" fecha a folha antes de navegar (`leaveDialog`).
**Verificação:**
- `node --test tests/js/ticket-details-trap.test.mjs tests/js/inbox-history.test.mjs tests/js/sheet-history.test.mjs` e a suíte.
- DevTools a 1280 e a 390 com toque, claro e escuro.
- Conferir se o `flux:modal` dispara `modal-open`, que baixa o trap da folha de detalhes (`ticket-details.js`, `modal`). Se não disparar, o gatilho o dispara.
**Arquivos:** `resources/views/livewire/inbox/previous-ticket.blade.php`, `resources/views/livewire/inbox/inbox.blade.php`, `resources/views/livewire/contacts/contact-card-compact-more.blade.php`, `app/Services/Contacts/ContactCardData.php`, `tests/Feature/Contacts/ContactCardDataTest.php` e, só se a `.sheet` precisar de ajuste no flyout, `resources/css/app.css`
**Testes que mudam:**
- `ContactCardDataTest`: cenário "inbox, encerrado".
- `ContactCardCompactTest::test_mostra_so_os_5_ultimos_e_o_link_ao_historico`: o `revisor-de-testes` vê se ele confere o `href` do encerrado.
- O foco e a folha ficam no DevTools e nos `tests/js` existentes.
**Depende de:** 86
**Tamanho:** M

### Checkpoint AF (86 e 87)
- [ ] Suíte, `tests/js`, PHPStan, Pint e build verdes.
- [ ] Doubt-driven sobre a 86 (permissão) e a 87 (folha sobre folha a 390).
- [ ] `conferente-visual` a 1280 e a 390 (toque), claro e escuro:
  - abrir e fechar a folha pelos cinco caminhos;
  - o foco volta ao cartão;
  - o rascunho fica;
  - conversa com mensagens da equipe e da Automação;
  - "Abrir no Histórico".

## Tarefa 88: Editor: aviso ao sair por link e ao fechar a aba  [testes] [doubt]
**Descrição:**
- **Módulo novo:** `resources/js/flow-editor/leave-guard.js`, com uma regra pura (`planLeave`) e os ouvintes.
- **Liga e desliga:** o `flow-editor.js` liga a guarda quando `dirty` muda e a solta no `destroy()`.
- **Diálogo:** "Sair sem salvar?" fica no `editor.blade.php`, com três botões. O `confirm-dialog` tem só dois.
- **Antes de codar:** conferir no Context7 (Livewire 4, eventos de navegação) que `livewire:navigate` é cancelável e o que vem em `detail`.
**Critérios:**
- [x] Com mudança não salva, qualquer saída por `wire:navigate` abre o diálogo: menu, "← Automação", Ctrl+K, link do sino. Sem mudança, nada aparece, inclusive logo depois de Salvar, Validar, Publicar e Restaurar versão.
- [x] Os botões do diálogo:
  - **"Salvar e sair"** usa o mesmo `save()`. Com `result.saved` falso, fica no editor, fecha o diálogo e mostra os erros; com sucesso, segue para o destino.
  - **"Sair sem salvar"** segue sem gravar.
  - **"Continuar editando"** é o foco inicial e também vale para o Esc. Fica no editor e devolve o foco ao gatilho, ou ao canvas se o gatilho sumiu.
- [x] Fechar ou recarregar a aba com mudança mostra o aviso do navegador. O ouvinte `beforeunload` só existe enquanto há mudança, é desarmado antes de uma saída confirmada e não sobra depois de ir e voltar 3 vezes.
**Verificação:** `node --test tests/js/flow-leave-guard.test.mjs` (novo; data provider: com e sem mudança, cada origem, cada escolha, salvar recusado) e `tests/js/flow-editor-register.test.mjs`; DevTools a 1280.
**Arquivos:** `resources/js/flow-editor/leave-guard.js` (novo), `resources/js/flow-editor.js`, `resources/views/livewire/automation/editor.blade.php`, `tests/js/flow-leave-guard.test.mjs` (novo)
**Testes que mudam:** só o novo `flow-leave-guard.test.mjs`; o `flow-editor-register.test.mjs` tem de continuar passando.
**Depende de:** nada
**Tamanho:** M

## Tarefa 89: Editor: Voltar do navegador com mudança não salva  [testes] [doubt]
**Descrição:**
- **O problema:** no Voltar e no Avançar a URL já trocou quando o `livewire:navigate` chega (comentário do `history-fresh.js`).
- **O que a guarda faz:** cancela, repõe a entrada do editor uma vez e abre o mesmo diálogo da 88.
- **Ordem dos ouvintes:** a guarda decide antes do `history-fresh.js`, que passa a ignorar um evento já cancelado (`defaultPrevented`).
- **Ao confirmar a saída:** a guarda é desarmada (`beforeunload` incluído) e só então segue para o destino. Para `/automacao(/id)`, segue recarregando do servidor como hoje, sem o aviso nativo.
**Critérios:**
- [x] Com mudança, Voltar ou Avançar abre o diálogo, e a página e a URL continuam no editor.
  - "Continuar editando" fica no editor, e o Voltar seguinte abre o diálogo de novo, sem laço e sem empilhar entradas.
  - "Sair sem salvar" e "Salvar e sair" (que respeita o salvar recusado) vão ao destino do Voltar.
- [x] Sem mudança, o Voltar é igual a hoje: `/automacao` recarrega do servidor e o `tests/js/history-fresh.test.mjs` continua passando.
- [x] Nunca aparecem os dois avisos (o diálogo e o nativo) para a mesma saída.
**Verificação:** `node --test tests/js/history-fresh.test.mjs tests/js/flow-leave-guard.test.mjs` (cenário novo: evento já cancelado é ignorado); DevTools a 1280, ida e volta 3 vezes com e sem mudança.
**Arquivos:** `resources/js/flow-editor/leave-guard.js`, `resources/js/history-fresh.js`, `tests/js/history-fresh.test.mjs`, `tests/js/flow-leave-guard.test.mjs`
**Testes que mudam:** `history-fresh.test.mjs` ganha o cenário "evento já cancelado é ignorado"; os cenários de hoje não mudam.
**Depende de:** 88
**Tamanho:** S

### Checkpoint AG (88 e 89)
- [ ] Suíte, `tests/js` e build verdes.
- [ ] Doubt-driven sobre a 88 e a 89 (ordem dos ouvintes, desarme, Voltar sem laço).
- [ ] `conferente-visual` a 1280 (o editor só abre de 1024 para cima), claro e escuro: o diálogo nas três saídas (link, Voltar, aba) e o teclado (Tab, Esc, foco de volta).

## Tarefa 90: Conectado de novo: a regra  [testes]
**Descrição:** perguntas A2 e A4, escritas para a opção A. Em `alerts-rules.js`, uma função pura (ex.: `recoveredKinds`) diz quando mostrar o aviso `ok`. "Apareceu" quer dizer que o `toastKinds` incluiu o tipo **neste carregamento da página** e nesta ocorrência; depois de um F5, conta só o que o `toastKinds` incluiu de novo (ele já considera o `closed` guardado):
- **`server`:** a fase volta a `ok` depois de o toast "Sem conexão com o servidor" ter aparecido nesta queda, mesmo que a pessoa o tenha fechado depois.
- **`whatsapp`:** `down` fica vazio depois de o toast do WhatsApp ter aparecido nesta ocorrência.
- **Sem aviso:**
  - "Reconectando" (menos de 30 s, nenhum toast) não gera aviso;
  - um canal que volta com outro ainda caído também não: o texto do toast de queda é que muda.
**Critérios:**
- [x] Cenários (data provider):
  - queda curta → nada;
  - queda longa e volta → `server`;
  - queda longa com toast fechado e volta → `server`;
  - WhatsApp cai e volta → `whatsapp`;
  - dois canais, um volta → nada; o segundo volta → `whatsapp`;
  - F5 durante a queda, mais de 30 s fora e volta → `server`. Uma página que abre com o socket fora entra em `down` pelo `nextOffline`/`connectionPhase`, sem precisar ter conectado antes;
  - toast fechado, F5, volta antes de 30 s → nada (não apareceu neste carregamento).
- [x] O `toastKinds` e o `closedAfter` não mudam de regra (os testes atuais passam).
**Verificação:** `node --test tests/js/alerts-rules.test.mjs`
**Arquivos:** `resources/js/alerts-rules.js`, `tests/js/alerts-rules.test.mjs`
**Testes que mudam:** `alerts-rules.test.mjs` ganha os cenários novos; os de `toastKinds` e `closedAfter` não mudam.
**Depende de:** nada
**Tamanho:** S

## Tarefa 91: Conectado de novo: o aviso no toast
**Descrição:** pergunta A3, escrita para a opção A. A ideia 6 é seguida com a adaptação do plano: o `alert-toast.js` usa a regra da 90 e troca o toast de queda pelo aviso `ok` no mesmo popover `x-alert-toast`, na camada de cima. Textos do documento: "Conectado de novo. As mensagens estão em dia." e "WhatsApp conectado de novo". Visual `ok` com `check-circle`, nas cores de token. Sem botão e sem roubar o foco.
**Critérios:**
- [x] O aviso aparece no lugar do toast de queda, sem empurrar nada e sem empilhar com outro toast. Some em 4 s; com reduced-motion também fica 4 s e sai sem transição.
- [x] O leitor de tela anuncia uma vez:
  - por uma região `role="status"` que já está no DOM, fora do popover fechado;
  - o texto é escrito uma vez e limpo ao sumir;
  - o de queda continua `role="alert"`;
  - o "WhatsApp voltou" de "Recentes" no sino não é falado de novo.
- [x] O `--alert-toast-h` acompanha o aviso, e o foco por Tab não fica sob ele.
**Verificação:**
- `tests/js` e build.
- DevTools a 1280 e a 390 (toque), claro e escuro:
  - parar o Reverb por mais de 30 s e religar;
  - derrubar a sessão do WAHA e religar;
  - repetir com reduced-motion emulado;
  - console limpo.
**Arquivos:** `resources/js/alert-toast.js`, `resources/views/components/alert-toast.blade.php` e, se faltar a variante `ok`, `resources/css/app.css`
**Testes que mudam:** nenhum (a regra é testada na 90; o resto é visual e leitor de tela, conferidos no DevTools).
**Depende de:** 90
**Tamanho:** S

### Checkpoint final da PR A
- [ ] Suíte inteira, `tests/js`, PHPStan, Pint e `npm run build` verdes.
- [ ] `accessibility-engineering` a 1280 e a 390 (toque):
  - folha do anterior (foco, Esc, Voltar, 44 px);
  - diálogo do editor (teclado);
  - aviso `ok` (anúncio único, reduced-motion).
- [ ] `conferente-visual` a 1280 e a 390 (toque), claro e escuro:
  - as cinco frentes (84 a 91);
  - "sem ids repetidos" e console limpo.
- [ ] `revisor` (Opus) no diff da PR A, com `doubt-driven-development` nas tarefas [doubt].
- [x] Marcar os dois itens de "Para depois (12/12)" (feito na tarefa 133) e abrir a PR quando o dono pedir.

### Correções da revisão (PR A)
- [x] 1: `x-loading-region` da folha do anterior usa `target="__dispatch"` (o evento chega como `$wire.call('__dispatch')`; conferido em vendor/livewire, `containsTargets` compara com o nome do método).
- [x] 5: `PreviousTicket::hide()` ligado ao `wire:close` zera `ticketId`: a próxima abertura começa no esqueleto e o canal `ticket.N` é solto. Teste novo.
- [x] 2: diálogo "Sair sem salvar?" ganha o nome do h2 pelo `inboxModal` (o `aria-labelledby` no `flux:modal` ia para o `ui-modal`).
- [x] 3: sair pelo Voltar recarrega o destino no `popstate` (não depende mais do `history-fresh`). Teste JS novo.
- [x] 4: cenários "encerrado que o usuário não lê" no provider de `ContactCardDataTest` (substituem o teste solto).
- [x] Nits feitos: comentário do X do Flux, `try/finally` no `saveAndLeave`, h2 da folha com "Atendimento anterior" só para leitor de tela. Pulados: juntar os dois textos do "Conectado de novo" (decisão de texto/UX) e enxugar a tabela do `planLeave` (mexe em testes que passam; fora do escopo barato).

# Tarefas: Ideia 1 — Desfazer transferir/encerrar

Plano em `tasks/plan.md` (seção "Ideia 1"). Branch `feat/desfazer-transferir-encerrar`. Tarefas escritas para a recomendação A da pergunta D1 (ação feita na triagem não se desfaz). A 96 só entra se o dono escolher B.

## Tarefa 92: Retrato do estado anterior nos eventos de transferir, reatribuir e encerrar  [testes] [doubt]
**Descrição:** `TransferTicket`, `HandOverTicket` e `CloseTicket` gravam `payload['before']` no evento que já criam (`transferred`, `reassigned`, `closed`).
- O retrato vem da linha travada dentro da transação.
- Transferir e reatribuir guardam `status`, `sector_id`, `assigned_user_id` e `last_message_id` (maior `messages.id` do par contato e canal, ou nulo).
- Encerrar guarda o mesmo, mais `closed_at`, `closed_reason`, `close_reason_id`, `close_summary` e `auto_close_paused_at`.
- No `CloseTicket`, a linha passa a ser lida com `lockForUpdate` **depois** da trava da `BotSession`, mantendo a ordem sessão → ticket.
**Critérios:**
- [x] Cenários (data provider), cada um conferindo o `before` gravado:
  - transferir para a fila;
  - entregar a uma pessoa em outro setor (`transferred`);
  - entregar no mesmo setor (`reassigned`);
  - encerrar um ticket marcado "Não fecha sozinho" (o `before` traz o `auto_close_paused_at`).
- [x] Assinaturas e retorno `bool` iguais; nenhum outro efeito muda (os testes atuais de roteamento, encerramento, Automação e encerramento automático passam, ajustados só no payload).
- [x] O `before` não aparece em texto na Auditoria nem no Histórico.
**Verificação:** `php artisan test --filter='RoutingActions|HandOverTicket|ClaimAndClose|CloseWithSummary|PauseAutoClose|BotLockOrder|HistoryTimeline|AuditPage'`, PHPStan e Pint
**Arquivos:** `app/Actions/Inbox/TransferTicket.php`, `app/Actions/Inbox/HandOverTicket.php`, `app/Actions/Inbox/CloseTicket.php`, `tests/Feature/Inbox/RoutingActionsTest.php`, `tests/Feature/Inbox/HandOverTicketTest.php`
**Testes que mudam:**
- `RoutingActionsTest` compara o payload inteiro (linhas 76, 177, 192, 297) e passa a comparar sem o `before`, ou com ele.
- O `revisor-de-testes` confere, antes, os demais `assertSame` de payload (`HandOverTicketTest`, `ClaimAndCloseTest`, `CloseWithSummaryTest`).
**Depende de:** nada
**Tamanho:** M

## Tarefa 93: Ação UndoTicketChange e TicketPolicy::undo  [testes] [doubt]
**Descrição:** novo `app/Actions/Inbox/UndoTicketChange.php`, `__invoke(TicketEvent $event, User $by): bool`. Falso quer dizer recusado.
- **Numa transação, nesta ordem:**
  - encerrar: `Ticket::lockOpening(contato, canal)`;
  - transferir com setor de origem: o setor (`lockForUpdate`, incluindo apagados);
  - depois, o ticket com `lockForUpdate`.
- **Recusa quando:**
  1. o tipo não é `transferred`/`reassigned`/`closed` ou não há `before`;
  2. `actor_user_id` é nulo ou diferente de `$by->id`, ou `$by` está inativo;
  3. passaram mais de 10 s (`WINDOW_SECONDS = 10`, `created_at` contra `now()`);
  4. existe qualquer `TicketEvent` do ticket com `id` maior;
  5. existe `Message` do par contato e canal com `id > before.last_message_id`;
  6. o estado atual não é o que o evento diz que deixou: setor e dono de destino, ou status `encerrado`;
  7. `before.status` é `pendente` (D1-A);
  8. encerramento: já existe outro ticket aberto do par contato e canal;
  9. o setor de origem foi apagado ou o dono anterior está inativo.
- **Restaura:** um `update` das colunas do retrato, mais `updated_at`. Grava `transfer_undone` (para `transferred`/`reassigned`) ou `close_undone`, com ator `$by` e payload `['undone_event_id' => id]`. Dispara `TicketUpdated`.
- **`TicketEventText`:**
  - `TYPES`: "Transferência desfeita" e "Encerramento desfeito";
  - `VERBS`: "desfez a transferência" e "desfez o encerramento".
- **`TicketPolicy::undo(User $user, TicketEvent $event)`:** `$user->active && $event->actor_user_id !== null && $event->actor_user_id === $user->id`.
**Critérios:**
- [x] Desfaz (data provider: transferir para a fila, entregar em outro setor, reatribuir, encerrar):
  - o ticket volta a status, setor, responsável, `closed_*`, `close_reason_id`, `close_summary` e `auto_close_paused_at` de antes;
  - o evento novo é gravado com o ator;
  - o original continua lá.
- [x] Recusa (data provider), sem mudar o ticket nem gravar evento:
  - 11 s depois;
  - mensagem nova do cliente no ticket;
  - mensagem que abriu um ticket novo depois do encerramento;
  - mensagem de saída nova;
  - outro usuário;
  - evento posterior (ex.: etiqueta);
  - ação feita em ticket pendente;
  - setor de origem apagado;
  - dono anterior inativo;
  - evento sem ator (encerramento automático).
- [x] `TicketPolicy::undo` só para quem fez (cenário no `TicketPolicyTest`).
- [x] O selo da Auditoria mostra os dois verbos, e o filtro por tipo os lista.
**Verificação:** `php artisan test --filter='UndoTicketChange|TicketPolicy|TicketEventVerb|AuditPage'`, PHPStan e Pint
**Arquivos:** `app/Actions/Inbox/UndoTicketChange.php` (novo), `app/Policies/TicketPolicy.php`, `app/Support/TicketEventText.php`, `tests/Feature/Inbox/UndoTicketChangeTest.php` (novo), `tests/Feature/Inbox/TicketPolicyTest.php`
**Testes que mudam:**
- `TicketPolicyTest` ganha cenários.
- `TicketEventVerbTest` só muda se exigir a lista fechada de tipos.
**Depende de:** 92
**Tamanho:** M

### Checkpoint AH (92 e 93)
- [ ] Suíte inteira, PHPStan e Pint verdes.
- [ ] `revisor` (Opus) com `doubt-driven-development` no diff de 92 e 93. Pontos a conferir:
  - ordem das travas contra a ingestão (`lockOpening`), o `DeleteSector` e o bot;
  - "nulo nunca casa com nulo";
  - nada restaurado fora do retrato.

## Tarefa 94: Inbox: toast com "Desfazer" e o método undo  [testes] [doubt]
**Descrição:**
- **`TicketPanel`:** `transfer()` e `close()` devolvem `?int`, o id do evento criado. Depois do sucesso, é o último `TicketEvent` do ticket com esse ator e tipo `transferred`/`reassigned` ou `closed`; nulo quando nada mudou.
- **`Inbox`:**
  - guarda `#[Locked] public ?int $lastUndoableEventId`;
  - nos toasts atuais de transferir e encerrar (6 s), acrescenta `action: ['label' => 'Desfazer', 'event' => 'ticket-undo', 'params' => ['eventId' => $id]]`, só quando o ticket não estava `PENDENTE` antes da ação (D1-A).
- **`#[On('ticket-undo')] undo(int $eventId)`:**
  - confere o id contra `lastUndoableEventId` e busca o `TicketEvent` pelo id, **sem** `selected()`;
  - `can('undo', $event)` falso dá aviso, não 403;
  - chama `UndoTicketChange` e zera `lastUndoableEventId`.
- **Se deu certo:**
  - toast `success`: "Transferência desfeita." / "Encerramento desfeito.";
  - `dispatch('ticket-moved')`;
  - no encerramento, reabre a conversa (`open()`), já que o `ticketId` foi zerado.
- **Se recusou:** toast `warning` "Não dá mais para desfazer: o ticket mudou."
**Critérios:**
- [x] Cenários (Livewire, data provider):
  - transferir e desfazer: o ticket volta e a conversa segue aberta;
  - encerrar e desfazer: o ticket volta aberto e selecionado;
  - id diferente do guardado: recusa;
  - outro usuário (componente de outra sessão): recusa;
  - depois de 10 s: recusa com o toast de aviso.
- [x] Transferir ou encerrar um ticket pendente não oferece a ação (o evento `toast-show` sai sem `action`).
- [x] Os fluxos atuais de transferir e encerrar não mudam (avisos de corrida, `notice`, fechar o painel).
**Verificação:** `php artisan test --filter='InboxRouting|InboxTest|InboxUndo|CloseWithSummary'`, PHPStan e Pint
**Arquivos:** `app/Services/Inbox/TicketPanel.php`, `app/Livewire/Inbox/Inbox.php`, `tests/Feature/Livewire/InboxUndoTest.php` (novo) e, se o teste de toast atual quebrar, `tests/Feature/Livewire/InboxRoutingTest.php`
**Testes que mudam:** `InboxRoutingTest`/`InboxTest` só se conferirem o `toast-show` inteiro, e o `revisor-de-testes` confere antes. Fora isso, nenhum: `TicketPanel::transfer()/close()` só é chamado pelo `Inbox`.
**Depende de:** 93
**Tamanho:** M

## Tarefa 95: "Desfazer" no celular, no teclado e fora do Inbox
**Descrição:** o botão de ação do toast do Flux tem 32 px.
- No toque (`pointer: coarse`), ganha alvo de 44 px em `app.css`, com tokens, sem copiar o componente.
- Conferir se o botão tem nome acessível ("Desfazer") e se o toast continua acima do compositor no celular (`toast-position.js`).
- Se clicar em "Desfazer" depois de um `wire:navigate` para fora do Inbox deixar o botão girando, o `toast-position.js` fecha o toast de ação no `livewire:navigate`.
**Critérios:**
- [x] Alvo de 44 px no toque (`pointer: coarse` em `app.css`); no desktop o visual do Flux continua. Não conferido no DevTools (sem `.env`/app no ambiente do agente).
- [x] Teclado (lido no JS do Flux 2.22, não no navegador): o botão tem nome acessível (o rótulo "Desfazer" é texto do botão) e o toast é `aria-atomic`. O prazo só pausa no hover (`mouseenter`) e com a aba escondida; **não pausa no foco**. Achado para o dono: quem navega só por teclado pode perder a janela de 6 s.
- [x] Nada fica girando ao clicar depois de sair do Inbox: o Flux fecha o toast 150 ms depois do clique se nenhuma requisição Livewire começou (`dismissAfterLoading`); sem mudança no `toast-position.js`.
**Verificação:**
- `npm run build`.
- DevTools a 1280 e a 390 (toque), claro e escuro:
  - transferir, desfazer; encerrar, desfazer;
  - esperar 7 s;
  - sair para Contatos e clicar;
  - reduced-motion;
  - console limpo.
**Arquivos:** `resources/css/app.css` e, se preciso, `resources/js/toast-position.js`
**Testes que mudam:** nenhum (visual e acessibilidade, conferidos no DevTools).
**Depende de:** 94
**Tamanho:** S

### Checkpoint AI (94 e 95)
- [ ] Suíte inteira, `tests/js`, PHPStan, Pint e `npm run build` verdes.
- [ ] `conferente-visual` a 1280 e a 390 (toque), claro e escuro:
  - desfazer transferência e encerramento;
  - recusa depois de mensagem do cliente (mandar pelo WhatsApp de teste nos 10 s);
  - Auditoria com "desfez a transferência" e "desfez o encerramento";
  - segunda aba vendo o ticket voltar em tempo real.
- [ ] `accessibility-engineering` no toast com ação.

## Tarefa 96 (só se D1 = B): desfazer ação feita durante a triagem  [testes] [doubt]
**Descrição:**
- **Retrato:** o `before` de transferir, entregar e encerrar a partir de `PENDENTE` inclui a sessão (`state`, `waiting`, `expires_at`) e os campos `waiting_since`/`sla_*`.
- **`UndoTicketChange`:**
  - trava a `BotSession` antes de tudo e restaura sessão, status `pendente` e relógio;
  - aceita como posterior só o `bot_ended_by_team` gravado pela própria ação.
- **Travas:** revisar o `lockBotSession` de `TransferTicket`/`HandOverTicket`. O `$pending` é lido antes da transação, e com volta a pendente a leitura pode ficar velha. A trava passa a valer sempre que houver sessão, conforme o comentário pede.
**Critérios:**
- [ ] Cenários: desfazer transferência e encerramento feitos na triagem devolvem a sessão ativa, com `waiting` e `expires_at`, e o SLA de antes.
- [ ] Teste de corrida no molde do `BotLockOrderTest`: transferir e desfazer não se travam em ciclo.
**Verificação:** `php artisan test --filter='UndoTicketChange|BotLockOrder|RoutingActions|ExpireSessions'`
**Arquivos:** `app/Actions/Inbox/TransferTicket.php`, `app/Actions/Inbox/HandOverTicket.php`, `app/Actions/Inbox/CloseTicket.php`, `app/Actions/Inbox/UndoTicketChange.php`, `tests/Feature/Inbox/UndoTicketChangeTest.php`
**Testes que mudam:** `BotLockOrderTest` ganha o cenário de corrida; os de 92 e 93 ganham o caso pendente.
**Depende de:** 93 (e 94, para tirar o filtro de pendente do toast)
**Tamanho:** M

### Checkpoint final da Ideia 1
- [ ] Suíte inteira, `tests/js`, PHPStan, Pint e `npm run build` verdes.
- [ ] `revisor` (Opus) no diff da PR, com `doubt-driven-development` nas tarefas [doubt].
- [ ] Abrir a PR quando o dono pedir.

## Correções da revisão (Ideia 1)
Achados da revisão em `scratchpad/ideia1/revisao.md`. I2 (prazo do toast) fica com o dono.
- [x] I2 (decisão do dono): o aviso com "Desfazer" mantém 6 s e pausa também com o foco do teclado dentro (`resources/js/toast-focus-pause.js` dispara o `mouseenter`/`mouseleave` que o Flux já escuta); `UndoTicketChange::WINDOW_SECONDS` passa de 10 para 60 s (cenários de 59 s aceito e 61 s recusado).
- [x] I1: `TranscriptQuery::EVENTS` ganha `transfer_undone` e `close_undone` (cenários no provider de `TranscriptQueryTest`; o filtro vive na consulta, não na linha do tempo).
- [x] M-a: sem retrato quando não há ator (`CloseTicket`, `TransferTicket`); índice `messages (contact_id, channel_id, id)` com `create index concurrently`, como a migration `add_incoming_sent_at_index_to_messages`.
- [x] M-b: `ticket_notes` do ticket criada na hora do evento ou depois recusa o desfazer.
- [x] M-c: cenários "outro ticket aberto do par" e "setor que não recebe" no provider `recusas` (confirmados por mutação: M1 e M5 agora falham).
- [x] M-d: `$undoableEventIds` (lista `#[Locked]`, até 10) no lugar de `$lastUndoableEventId`; clicar no aviso antigo não invalida o novo.
- [x] Nits feitos: 1 (`Sector::lockForReceiving`) e 2 (aviso conferido no provider; cenários e teste duplicados saíram).
- Nits pulados: 3 (bool da ação separado do id do evento), 4 (policy e ação repetem "mesmo ator e ativo") e 5 (duas abas): mexem em assinaturas e fora do que é barato.


# Tarefas: Ideia 2 — Reabrir ticket encerrado

Plano em `tasks/plan.md` (seção "Ideia 2"). Branch `feat/reabrir-ticket`. Tarefas escritas para as recomendações de R1 (SLA recomeça na reabertura), R2 (só o mais recente do par) e R3 (sem métrica nova). Toda chamada ao `implementador` repete a regra do CodeGraph; o índice está no #218, então o que mudou depois (Ideia 1, PR A) se lê do worktree.

## Tarefa 97: Janela "Reabrir até N horas" em Configuração › Encerramento automático  [testes]
**Descrição:**
- `AutoCloseSettings::reopenHours(): int` lê `auto_close.reopen_hours` com leitor próprio: inteiro de 0 a 168, padrão 24 (o `minutes()` recusa menos de 15 e não serve). `reopen_hours` entra em `KEYS`. Fica fora do `snapshot()`: a rodada do encerramento automático não o usa.
- A tela ganha uma seção própria, depois da despedida: campo numérico "Reabrir até (horas)", com a ajuda "0 desliga o botão Reabrir. Vale mesmo com o encerramento automático desligado." A validação vai de 0 a 168, com a mensagem "Use de 0 a 168 horas.". O campo não fica escondido nem desabilitado pelo switch "Encerrar chamados parados".
**Critérios:**
- [x] Cenários de leitura (data provider): sem valor → 24; 0 → 0; 168 → 168; 169, -1, texto → 24.
- [x] Salvar pela tela grava a chave; valor fora da faixa dá erro de validação e não grava.
- [x] Os campos atuais da tela não mudam (os testes de `AutoClosePageTest` passam sem ajuste).
**Verificação:** `php artisan test --filter='AutoCloseSettings|AutoClosePage|SettingsForms'`, PHPStan e Pint
**Arquivos:** `app/Settings/AutoCloseSettings.php`, `app/Livewire/Settings/AutoClose.php`, `resources/views/livewire/settings/auto-close.blade.php`, `tests/Feature/AutoClose/AutoCloseSettingsTest.php`, `tests/Feature/Livewire/AutoClosePageTest.php`
**Testes que mudam:** os dois ganham cenários; nenhum é apagado.
**Depende de:** nada
**Tamanho:** M

## Tarefa 98: Coluna `reopened_at` e piso do encerramento automático  [testes] [doubt]
**Descrição:**
- Migration `add_reopened_at_to_tickets`: `timestamp('reopened_at')->nullable()`, sem índice (coluna nula em Postgres é instantânea). `Ticket`: cast `datetime`, `@property` e `fillable` se o model usar lista.
- `AutoCloseClock::step`: a base é `max(última mensagem que conta, reopened_at)`. O aviso vale só se `auto_close_warned_at` for posterior a essa base; o prazo X conta dela.
- `AutoCloseCandidates::ids`: o mesmo corte em SQL, com `greatest(lm.sent_at, coalesce(tickets.reopened_at, lm.sent_at))` nos dois ramos do `case`. O pré-filtro continua nunca deixando de fora um vencido.
- Nada grava `reopened_at` ainda (é a 100); com a coluna nula, o comportamento é o de hoje.
**Critérios:**
- [x] Cenários (data provider, relógio e pré-filtro juntos), com a última mensagem nossa e velha:
  - `reopened_at` recente: `NONE` e fora dos candidatos;
  - `reopened_at` mais velho que o prazo X: entra e avisa ou encerra como hoje;
  - marca de aviso anterior à reabertura: não vale (conta X desde a reabertura);
  - `reopened_at` nulo: igual a hoje.
- [x] Os testes atuais de `AutoCloseClockTest` e `AutoCloseCandidatesTest` passam sem ajuste.
**Verificação:** `php artisan test --filter='AutoCloseClock|AutoCloseCandidates|AutoCloseEcho|PauseAutoClose|CloseInactiveTickets'`, `php artisan migrate` num banco de teste, PHPStan e Pint
**Arquivos:** `database/migrations/2026_12_12_000001_add_reopened_at_to_tickets.php` (novo), `app/Models/Ticket.php`, `app/Services/AutoClose/AutoCloseClock.php`, `app/Services/AutoClose/AutoCloseCandidates.php`, `tests/Feature/AutoClose/AutoCloseClockTest.php` (e o cenário do pré-filtro em `AutoCloseCandidatesTest.php`)
**Testes que mudam:** ganham cenários; nenhum é apagado.
**Depende de:** nada
**Tamanho:** M

### Checkpoint AJ (97 e 98)
- [ ] Suíte inteira, PHPStan e Pint verdes.
- [ ] `revisor` (Opus) com `doubt-driven-development` na 98. Pontos a conferir:
  - o pré-filtro nunca exclui quem o relógio daria como vencido;
  - o expediente (`businessHoursOnly`) conta da nova base.

## Tarefa 99: Evento `reopened` na Auditoria e na conversa  [testes]
**Descrição:**
- `TicketEventText::TYPES['reopened'] = 'Reaberto'` e `VERBS['reopened'] = 'reabriu o ticket'`. O rótulo lê bem sem ator, para quando o autor não for pessoa.
- `TranscriptQuery::EVENTS` ganha `reopened`, para a linha aparecer na conversa (como `close_undone`).
- O `detail()` não muda: o payload não vira texto.
- Vem antes da ação, para o teste "todo tipo gravado pelo app tem rótulo" nunca ficar vermelho entre as tarefas.
**Critérios:**
- [x] O selo da Auditoria e o filtro por tipo listam "Reabriu o ticket".
- [x] Cenário novo no provider de `TranscriptQueryTest`: o evento `reopened` entra na conversa.
- [x] A frase da linha do tempo é "Ana reabriu o ticket"; sem ator, "Reaberto".
**Verificação:** `php artisan test --filter='TicketEventVerb|TicketTimeline|TranscriptQuery|AuditPage'`, PHPStan e Pint
**Arquivos:** `app/Support/TicketEventText.php`, `app/Services/Inbox/TranscriptQuery.php`, `tests/Feature/Inbox/TranscriptQueryTest.php` e, se precisar, `tests/Feature/Timeline/TicketTimelineTest.php`
**Testes que mudam:**
- `TicketEventVerbTest` e `TicketTimelineTest::test_todo_tipo_gravado_pelo_app_tem_rotulo` exigem a lista completa e devem passar só com as entradas novas.
- O `revisor-de-testes` confere antes.
**Depende de:** nada
**Tamanho:** S

## Tarefa 100: Ação `ReopenTicket` e `TicketPolicy::reopen`  [testes] [doubt]
**Descrição:**
- **Novo `app/Actions/Inbox/ReopenTicket.php`:** `__invoke(Ticket $ticket, User $by): bool`. A regra está no plano, seção "Arquitetura".
- **Transação, nesta ordem:** `Ticket::lockOpening(contato, canal)` → `Sector::lockForReceiving(sector_id)` quando o ticket tem setor (setor que não recebe mais recusa; sem setor não há essa trava) → ticket com `lockForUpdate`. A ação não toca a `BotSession`.
- **Recusa (falso, sem mudar nada):**
  - não está encerrado;
  - `closed_reason` `importado`/`mesclado`;
  - `reopenHours()` é 0 ou `closed_at` < `now() - N h`;
  - existe ticket do par contato e canal com `id` maior (fora `importado`/`mesclado`) ou com status ≠ `encerrado` (R2);
  - setor não recebe;
  - `$by` inativo ou `! $by->canHandleSector(sector_id)`.
- **Grava (um `forceFill`):**
  - `status = em_atendimento` e `assigned_user_id = $by->id`;
  - `closed_at`, `closed_reason`, `close_reason_id`, `close_summary`, `auto_close_warned_at` nulos;
  - `reopened_at = now()`;
  - SLA (R1-A): `sla_warn_at`, `sla_due_at`, `sla_warned_at`, `sla_breached_at`, `sla_alarm_muted_at` nulos e `waiting_since` = `now()` se `last_inbound_at > last_outbound_at` (ou sem saída), senão nulo.
- **Evento e aviso:** evento `reopened` com ator `$by` e `payload.previous` (`closed_at`, `closed_reason`, `close_reason_id`, `close_summary`, `assigned_user_id`). `TicketUpdated` sai depois do commit.
- **`TicketPolicy::reopen(User $user, Ticket $ticket): bool`:** a mesma regra sem as travas (ativo, encerrado, motivo, janela, setor, nenhum ticket mais novo nem aberto no par).
**Critérios:**
- [x] Reabre dentro da janela: o estado gravado e o evento conferidos no banco, em cenários (data provider) de atendente do setor, supervisor e admin.
- [x] Recusa, em cenários (data provider), sem mudar o ticket:
  - fora da janela;
  - janela 0;
  - ticket mais novo aberto;
  - ticket mais novo encerrado (R2);
  - outro aberto do par;
  - `importado`;
  - `mesclado`;
  - setor apagado;
  - atendente de outro setor;
  - usuário inativo;
  - já reaberto (segundo clique).
- [x] Não bloqueiam (cenários de sucesso): ticket `importado` mais novo do par; ticket sem setor reaberto por atendente ativo.
- [x] O ticket aberto em outro canal do mesmo contato não bloqueia.
- [x] SLA (R1-A):
  - reaberto com o cliente sem resposta: depois de rodar o `SlaClock`, não há `sla_breached` e o `sla_due_at` conta da reabertura;
  - reaberto com a última mensagem nossa: sem espera.
- [x] Mensagem depois da reabertura: a ingestão (`InboundTicket`) põe a mensagem no ticket reaberto e não abre outro.
- [x] Encerramento automático: depois da reabertura de um ticket fechado por inatividade, a rodada (`AutoCloseRun`) não o fecha de novo.
- [x] Desfazer: encerrar, reabrir e tentar desfazer o encerramento é recusado (cenário novo no provider `recusas` de `UndoTicketChangeTest`).
- [x] `TicketPolicyTest` ganha os cenários de `reopen`.
**Verificação:** `php artisan test --filter='ReopenTicket|TicketPolicy|UndoTicketChange|SlaClock|CloseInactiveTickets'`, PHPStan e Pint (os cenários de ingestão e de rodada do encerramento automático ficam no `ReopenTicketTest`)
**Arquivos:** `app/Actions/Inbox/ReopenTicket.php` (novo), `app/Policies/TicketPolicy.php`, `tests/Feature/Inbox/ReopenTicketTest.php` (novo), `tests/Feature/Inbox/TicketPolicyTest.php`, `tests/Feature/Inbox/UndoTicketChangeTest.php`
**Testes que mudam:** só ganham cenários.
**Depende de:** 97, 98 e 99
**Tamanho:** M

### Checkpoint AK (99 e 100)
- [ ] Suíte inteira, PHPStan e Pint verdes.
- [ ] `revisor` (Opus) com `doubt-driven-development` no diff de 98 a 100. Pontos a conferir:
  - ordem das travas contra a ingestão, o `DeleteSector` e o Desfazer;
  - a corrida com mensagem do cliente;
  - a policy e a ação dizem a mesma regra;
  - nada além das colunas listadas muda;
  - a espera do SLA não volta pela "adoção" do `SlaClock`.
- [x] O dono respondeu R1, R2 e R3 (12/12, como recomendadas; registrado em `tasks/plan.md`).

## Tarefa 101: Botão "Reabrir" na faixa do encerrado (Inbox)  [testes] [doubt]
**Descrição:**
- **Concern `app/Livewire/Inbox/Concerns/ReopensTicket.php` com `reopen()`:**
  - pega o `selected()`;
  - `can('reopen')` falso ou a ação recusando dá o toast `warning` "Não dá para reabrir: o prazo acabou ou o cliente já tem outro atendimento.", não 403;
  - deu certo: toast `success` "Ticket {protocolo} reaberto.", `dispatch('ticket-moved')`, a conversa continua aberta e `notice` nulo.
- **`Inbox::render`:** passa `canReopen` (policy) só quando o ticket aberto está encerrado.
- **Faixa `ok`** (`inbox.blade.php:38`): `flux:button size="xs"` "Reabrir", com `wire:click="reopen"` (uma instrução; build CSP) e `wire:loading.attr="disabled"`. Fica na mesma linha da frase no desktop; no celular, a faixa não passa de 2 linhas.
- **Texto:** sem `canReopen` (fora da janela, outro atendimento), a faixa fica como hoje.
**Critérios:**
- [x] Cenários (Livewire, data provider):
  - reabrir pelo Inbox: o ticket volta em atendimento com o usuário como dono e o compositor pode responder (`can('reply')`);
  - `canReopen` falso fora da janela e com ticket mais novo (conferido nos dados da view, não no HTML);
  - janela vencida com a tela aberta: o toast de aviso, sem 403 e sem mudar o ticket.
- [x] Os fluxos de encerrar, desfazer e "Voltar ao ticket anterior" não mudam (`InboxUndoTest`, `InboxTest` verdes).
**Verificação:** `php artisan test --filter='InboxReopen|InboxUndo|InboxTest|CloseWithSummary'`, PHPStan, Pint e `npm run build`
**Arquivos:** `app/Livewire/Inbox/Concerns/ReopensTicket.php` (novo), `app/Livewire/Inbox/Inbox.php`, `resources/views/livewire/inbox/inbox.blade.php`, `tests/Feature/Livewire/InboxReopenTest.php` (novo)
**Testes que mudam:** nenhum; o `revisor-de-testes` confere se algum teste do Inbox lê a faixa encerrada.
**Depende de:** 100
**Tamanho:** M

## Tarefa 102: Relatórios e Histórico com o reaberto  [testes]
**Descrição:** nenhuma mudança de código esperada, só testes que travam o comportamento. Se um deles falhar, corrigir na menor mudança.
- `AttendanceReport`: ticket encerrado, reaberto e encerrado de novo conta uma vez em `opened` e em `by_agent.assigned`/`closed` (no nome de quem ficou com ele), e a 1ª resposta é a original.
- Histórico: com o painel aberto num ticket que é reaberto, o redesenho pelo `ticket.updated` fecha o painel sem erro, e o ticket sai da lista. Ao encerrar de novo, volta.
**Critérios:**
- [x] Cenário novo em `AttendanceReportTest` (no provider existente, se houver).
- [x] Cenário novo em `HistoryLiveTest`.
**Verificação:** `php artisan test --filter='AttendanceReport|HistoryLive|HistoryPage|InboxClosedTab'`
**Arquivos:** `tests/Feature/Reports/AttendanceReportTest.php`, `tests/Feature/History/HistoryLiveTest.php` (redesenho pelo `ticket.updated`)
**Testes que mudam:** só ganham cenários.
**Depende de:** 100
**Tamanho:** S

### Checkpoint AL (101 e 102), final da Ideia 2
- [ ] Suíte inteira, `tests/js`, PHPStan, Pint e `npm run build` verdes.
- [ ] `conferente-visual` a 1280 e a 390 (toque), claro e escuro:
  - aba "Encerrados" → abrir → Reabrir → responder;
  - segunda aba de outro atendente vendo o ticket sair de "Encerrados" em tempo real;
  - Auditoria com "reabriu o ticket";
  - Configuração com o campo novo;
  - console limpo (CSP).
- [ ] `accessibility-engineering` no botão da faixa (nome, foco, alvo de 44 px no toque).
- [ ] `revisor` (Opus) no diff da PR, com `doubt-driven-development` nas tarefas [doubt].
- [ ] Abrir a PR quando o dono pedir.

## Ajustes da conferência rc.6
Origem: conferência da rc.6 no staging. Um commit por item.
- [x] 1. Editor da Automação: "Continuar editando" devolve o foco ao link clicado. Causa: o clique do mouse num link do menu navega sem focá-lo (não houve `focusin` no link), então `document.activeElement` na hora do aviso era o botão "Mensagem" da paleta, e o `trigger` guardava ele. O leave-guard agora guarda o último link apertado (`pointerdown`; o teclado e o "continuar editando" o esquecem) e o editor o usa antes do `activeElement`. O Flux só devolve o foco ao que tinha foco ao abrir (`dialog.close()` nativo), não a "primeiro focável". Teste em `tests/js/flow-leave-guard.test.mjs`.
- [x] 2. Anel do "Desfazer" cortado: o `overflow-hidden` da linha do aviso (Flux) cortava topo e base; a linha passa a `overflow: clip` com `overflow-clip-margin: 4px` (o anel de 2 px + 2 px de afastamento já era o padrão).
- [x] 3. Pausa por foco nos primeiros ~1,2 s: não reproduzido. O Flux liga `mouseenter`/`mouseleave` de forma síncrona no `showToast` (não espera animação), e no staging um aviso com ação focado aos 50 ms, 400 ms e 1,5 s ficou vivo depois de 9 s nos três. Hipótese: o `queue-focus-first` (resources/js/queue-focus.js) move o foco para a Fila logo após encerrar/transferir, o que dispara `focusout` e retoma o prazo (esperado). Sem mudança de código.
- [x] 4. Folha do anterior: `aria-busy` na raiz do conteúdo quando o esqueleto é renderizado direto (sem ticket e sem id), junto com ele.
- [x] 5. Posição da Fila depois de desfazer: sem bug. A Fila ordena por `waiting_since`, `coalesce(last_inbound_at, opened_at)` e `id` (TicketQueueQuery), não por `updated_at`; encerrar, transferir e desfazer não mexem nesses campos (só o transferir saindo da triagem, que o desfazer recusa). Se a posição mudou na tela, foi a atualização ao vivo, não o dado.

## Correções da revisão (Ideia 2)
Origem: revisão do diff da PR (I1, M1 a M3 e nits). Um commit por achado; os nits juntos.
- [x] I1. "Reabrir" com alvo de 44 px no toque (`pointer-coarse:min-h-11 pointer-coarse:min-w-11`, mesma regra do "Desfazer" do aviso).
- [x] M1. Aviso próprio quando o ticket já foi reaberto por outra pessoa: "Este atendimento já foi reaberto." (o resto segue com a frase do prazo ou de outro atendimento). Teste em `InboxReopenTest`.
- [x] M2. Cenário "setor desativado" no provider `reabrir` do `TicketPolicyTest` (mutante da cláusula do setor agora morre).
- [x] M3. `wire:target="reopen"` no loading do botão.
- [x] Nits. (a) leave-guard: o link apertado só vale por 2 s (clique que não navegou não devolve o foco num Voltar muito depois); teste em `flow-leave-guard.test.mjs`. (b) `role="status"` da faixa passou para o bloco do texto, fora do botão.
- [x] Foco depois de Reabrir: no desktop o `init` do `composerMode` já foca o campo quando o foco está no body (o botão clicado some com a faixa), coberto por "abrir a conversa com o foco no body foca o campo" (`composer-focus.test.mjs`); o `composer-focus` da ação cobre o resto. No toque o campo não ganha foco sozinho (teclado por cima da conversa), só se o evento chegar depois do `x-on` novo. Sem mudança de código; falta conferir no Chrome com teclado e no celular (`conferente-visual`).

# Tarefas: PR B — Ideias 3 e 4 (atalhos de teclado na Fila e ações no Ctrl+K)

Plano: `tasks/plan.md`, seção "PR B". Especificação: `docs/redesenho/04-ideias.md`, seções 3 e 4. Lições das PRs anteriores valem em todas: uma instrução por expressão Alpine (build CSP); nada de componente Livewire novo dentro do grid do Inbox; PHPStan roda na config inteira; conferir no navegador local (o servidor dev deste checkout mostra a branch).

## Tarefa 103: Coluna `users.keyboard_shortcuts`  [testes]
**Descrição:**
- Migration `add_keyboard_shortcuts_to_users` com o próximo prefixo livre (`2026_12_12_000001` já tem dois arquivos; ex.: `2026_12_12_000002`): `boolean('keyboard_shortcuts')->default(true)`, com `down`.
- `User`: `'keyboard_shortcuts' => true` em `$attributes`, cast `boolean` e `@property bool $keyboard_shortcuts` (padrão da `queue_density`).
**Critérios:**
- [x] Usuário novo começa com os atalhos ligados (lido do banco com `fresh()`).
**Verificação:** `php artisan test --filter='KeyboardShortcuts|QueueDensity'`, PHPStan e Pint
**Arquivos:** `database/migrations/2026_12_12_000002_add_keyboard_shortcuts_to_users.php`, `app/Models/User.php`, `tests/Feature/Livewire/KeyboardShortcutsTest.php`
**Testes que mudam:** nenhum; um arquivo novo.
**Depende de:** nada
**Tamanho:** S

## Tarefa 104: Interruptor "Atalhos de teclado" em Minha conta › Aparência  [testes]
**Descrição:**
- Novo `App\Livewire\Account\KeyboardShortcuts` (como `QueueDensity`): `public bool $enabled` (não `$on`: no navegador `$wire.on` é função do Livewire) lido da conta no `mount`; `updatedEnabled` grava com `forceFill`; sem usuário, não grava. View com `flux:switch` rotulado "Atalhos de teclado".
- `⚡appearance.blade.php`: painel novo "Atalhos de teclado", com o subtítulo "J e K trocam de conversa, E encerra, A assume e R vai para a resposta. Aperte ? na Fila para ver todos." e o componente.
**Critérios:**
- [x] Desligar e religar grava na conta (data provider: `false`, `true`).
- [x] O componente abre com o valor gravado; sem usuário autenticado não grava.
- [x] A página Aparência abre (o `AppearanceTest` passa sem ajuste).
**Verificação:** `php artisan test --filter='KeyboardShortcuts|Appearance|QueueDensity|ViewConventions'`, PHPStan e Pint
**Arquivos:** `app/Livewire/Account/KeyboardShortcuts.php`, `resources/views/livewire/account/keyboard-shortcuts.blade.php`, `resources/views/pages/settings/⚡appearance.blade.php`, `tests/Feature/Livewire/KeyboardShortcutsTest.php`
**Testes que mudam:** nenhum; o arquivo da 103 ganha os casos.
**Depende de:** 103
**Tamanho:** S

## Tarefa 105: `queue-keys.js`: funções puras e o ouvinte único  [testes]
**Descrição:**
- Novo `resources/js/queue-keys.js`, registrado em `app.js` ao lado de `command-palette`, no mesmo formato (exports puros + bloco `if (typeof document !== 'undefined')`).
- Puras:
  - `shortcutFor(event)`: `j`→`next`, `k`→`prev`, `e`→`close`, `a`→`claim`, `r`→`reply`, `?`→`help` (por `event.key`, letras em qualquer caixa); `null` com Ctrl, Alt ou Meta (exceto AltGr: com `event.getModifierState?.('AltGraph')`, Ctrl+Alt não contam, porque no teclado brasileiro o "?" pode vir assim no Windows), `repeat`, `isComposing`, `defaultPrevented` ou alvo de digitação.
  - `isTypingTarget(el)`: input de texto (não checkbox, radio, botão), textarea, select, `isContentEditable`, `role=combobox`/`textbox`.
  - `stepCard(count, current, action)`: índice do próximo/anterior, sem dar a volta; `current = -1`: `next` → 0, `prev` → -1 (nada); lista vazia → -1.
- Ouvinte (`keydown` no documento): só age com `[data-queue-keys]` na página e sem `dialog[open]`. Ação reconhecida leva `preventDefault`.
  - `next`/`prev`: cards `.queue-card` visíveis (mesmo teste de `queue-focus.js::firstFocusable`; exportar dali um `visibleCards` em vez de copiar), atual = `aria-current="true"`; `card.click()`, `card.focus()`, `scrollIntoView({ block: 'nearest' })`.
  - `reply`: `window.dispatchEvent(new Event('composer-focus'))`.
  - `close`: `CustomEvent('ticket-shortcut', { detail: { action: 'close' } })` na janela.
  - `claim`: clica o `[data-shortcut="a"]` visível (Assumir ou "Assumir de"); sem ele, `ticket-shortcut` `claim`.
  - `help`: `document.getElementById('queue-keys-help')?.showModal()`.
- Sem efeito visível até a tarefa 106 desenhar o `data-queue-keys`.
**Critérios:**
- [x] Teste de unidade das três funções puras em tabela: cada tecla, cada modificador, "?" com AltGr (Ctrl+Alt + `AltGraph`) vale, `repeat`, composição, `defaultPrevented`, cada tipo de alvo, pontas da lista e lista vazia.
- [x] O `queue-focus.test.mjs` continua passando com o `visibleCards` exportado.
**Verificação:** `node --test tests/js/queue-keys.test.mjs tests/js/queue-focus.test.mjs` (ou o script de `tests/js` do `package.json`), `npm run build`
**Arquivos:** `resources/js/queue-keys.js`, `resources/js/queue-focus.js`, `resources/js/app.js`, `tests/js/queue-keys.test.mjs`
**Testes que mudam:** nenhum; um arquivo novo.
**Depende de:** nada
**Tamanho:** M

### Checkpoint AM (103 a 105): preferência e teclado
- [x] Suíte inteira, `tests/js`, PHPStan, Pint e `npm run build` verdes; `php artisan migrate` no banco local.
- [x] DevTools: Minha conta › Aparência mostra o interruptor ligado; desligar, recarregar e ver desligado (claro e escuro, 1280 e 390).

## Tarefa 106: Inbox atende `ticket-shortcut` e mostra as dicas  [testes] [doubt]
**Descrição:**
- `Inbox`: `#[On('ticket-shortcut')] public function shortcut(string $action): void`. Sem ticket aberto, não faz nada. `claim`: só se `can('claim', $ticket)`, chama `claim()`. `close`: só se `can('close', $ticket)`, chama `openPanel('close')`. Outro valor ou política negada: nada (sem `notice`, sem 403). Ler o ticket como `claim()` faz (sem 404 para quem perdeu a corrida: aí não faz nada).
- `inbox.blade.php`: `data-queue-keys` na raiz só com `auth()->user()->keyboard_shortcuts` (passar `$shortcuts` pelo `render`).
- Com `$shortcuts`: `tooltip:kbd="E"` + `aria-keyshortcuts="E"` no Encerrar do cabeçalho (`header.blade.php`); `tooltip:kbd="A"` + `aria-keyshortcuts="A"` no Assumir e no "Assumir de <nome>" (`composer.blade.php`). `data-shortcut="a"` nos dois botões de assumir sempre (é gancho do JS). Conferir no Context7 se `tooltip:kbd` exige `tooltip`; se exigir, `tooltip="Encerrar"`.
**Critérios:**
- [x] Cenários (data provider) do `shortcut`: `close` da dona abre o painel (`panel = 'close'`, `modal-show`); `close` de atendente em ticket de outro, de ticket encerrado e sem ticket: nada; `claim` em ticket sem dono do setor: fica com quem apertou; `claim` em ticket de outro: nada muda e `notice` segue nulo; ação desconhecida: nada.
- [x] Nenhum teste existente de `claim`, `openPanel` ou `takeover` muda.
- [x] Com a preferência desligada, o Inbox não ativa o `queue-keys` (conferido no navegador, não por marcação).
**Verificação:** `php artisan test --filter='InboxShortcut|ClaimOnReply|CloseWithSummary|TicketPolicy|InboxTest|InboxUndo|InboxPending|MorphKeys|ViewConventions'`, PHPStan e Pint; `revisor` com `doubt-driven-development` neste diff (ação em ticket por evento de navegador).
**Arquivos:** `app/Livewire/Inbox/Inbox.php`, `resources/views/livewire/inbox/inbox.blade.php`, `resources/views/livewire/inbox/partials/header.blade.php`, `resources/views/livewire/inbox/partials/composer.blade.php`, `tests/Feature/Inbox/InboxShortcutTest.php`
**Testes que mudam:** nenhum; um arquivo novo.
**Depende de:** 103, 105
**Tamanho:** M

## Tarefa 107: Diálogo "?" com a lista de atalhos
**Descrição:**
- Novo `resources/views/livewire/inbox/partials/shortcuts-help.blade.php`: `<dialog id="queue-keys-help" aria-labelledby="queue-keys-help-title">` com título "Atalhos de teclado", lista `<dl>` (J "Próxima conversa", K "Conversa anterior", E "Encerrar", A "Assumir", R "Responder", ? "Esta lista", Ctrl K "Buscar") e botão "Fechar" (`flux:button type="submit"` dentro de `<form method="dialog">`, sem Alpine; `<button>` cru entraria na contagem do `ViewConventionsTest`). Estilo do `#command-palette`.
- Incluído em `inbox.blade.php` só com `$shortcuts`, no mesmo nível dos outros diálogos (fora das células do grid). Esc e foco de volta são do `<dialog>` nativo.
**Critérios:**
- [x] "?" abre a lista; Esc e "Fechar" fecham e o foco volta ao que estava.
- [x] Com a lista aberta, J/K/E/A/R não fazem nada (`dialog[open]`).
- [x] Contraste e foco visível nos dois temas.
**Verificação:** `npm run build`; DevTools no Inbox a 1280 px, claro e escuro; console sem erro de CSP
**Arquivos:** `resources/views/livewire/inbox/partials/shortcuts-help.blade.php`, `resources/views/livewire/inbox/inbox.blade.php`
**Testes que mudam:** nenhum (só marcação; o `ViewConventionsTest` passa sem ajuste, ou ganha a contagem do partial novo se a convenção pedir).
**Depende de:** 105, 106
**Tamanho:** S

### Checkpoint AN (106 e 107): atalhos na Fila
- [ ] Suíte inteira, `tests/js`, PHPStan, Pint e `npm run build` verdes.
- [ ] `conferente-visual` a 1280 (teclado) e a 390 (toque), claro e escuro:
  - J, J, J, K na Fila: cada um abre o card certo, o foco fica no card e nada é digitado no compositor;
  - R foca o campo sem escrever "r"; com o foco no campo, J/K/E/A/R são texto comum;
  - E na conversa da dona abre o diálogo Encerrar (não encerra); E em ticket de outro (atendente) e em encerrado não faz nada;
  - A em ticket sem dono, com e sem colega na conversa, assume; A em ticket de outro abre a confirmação do "Assumir de" (supervisor) ou não faz nada (atendente sem a chave);
  - grupo "Na automação" recolhido: J pula os cards escondidos;
  - Ctrl+K aberto, diálogo "?" aberto ou Encerrar aberto: as letras não agem;
  - Aparência: desligar o interruptor, voltar à Fila: nada responde, sem tooltip de atalho;
  - "?" num teclado ABNT2 (com e sem AltGr) abre a lista;
  - celular: sem tooltip, nada quebra;
  - console limpo (CSP).
- [ ] `accessibility-engineering`: `aria-keyshortcuts`, diálogo "?" (nome, foco, Esc) e o interruptor (rótulo, estado).

## Tarefa 108: `App\Services\Search\PaletteActions`  [testes] [doubt]
**Descrição:**
- `for(User $user, string $term, ?int $ticketId): list<array{label: string, url?: string, action?: string, phone?: string}>`, na ordem (as do ticket primeiro: para o admin, "Ir para" tem uns 20 itens):
  1. Com `$ticketId`: o ticket por `Ticket::query()->readableBy($user)`; "Assumir <protocolo>" (`action: 'claim'`) se `can('claim')`; "Encerrar <protocolo>" (`action: 'close'`) se `can('close')`. Id que o usuário não vê: nenhuma das duas.
  2. "Nova conversa" (`action: 'new'`), só para usuário ativo. Se o termo é telefone, o rótulo é "Nova conversa com " + `PhoneFormat::display` do id e leva `phone` (o texto digitado); nesse caso não passa pelo filtro de texto. Telefone = só dígitos, espaço e `()+-.`, pelo menos 10 dígitos, `PhoneFormat::toWaId` não nulo e fora do formato de protocolo (`/^\d{4}-\d+$/`).
  3. "Trocar tema (claro/escuro)" (`action: 'theme'`).
  4. "Ir para": `Navigation::visible($user)` (mesmo `gate` das rotas), rótulo "Ir para <item>" e, na seção Configuração, "Ir para Configuração › <item>"; `url: route(...)`.
- Filtro: o mesmo dobrado (`Str::lower(Str::ascii())`) de `Palette::screens`, sobre o rótulo; termo vazio lista tudo.
**Critérios:**
- [x] Cada papel (atendente, supervisor, admin; data provider) vê só os "Ir para" que `Navigation::visible` dá, com "Configuração › " nos de Configuração; usuário inativo não vê "Nova conversa".
- [x] Termo telefone (data provider: "16 99999-9999", "(16) 99999-9999", "+55 16 99999 9999") vira "Nova conversa com (16) 99999-9999" com `phone`; não vira: "123", "2026-000901" e "2026-0009" (protocolo), "16 9999" (menos de 10 dígitos), texto com letras.
- [x] Assumir/Encerrar seguem a política (sem dono, da dona, de outro com atendente e com supervisor, encerrado) e somem com id que o usuário não lê.
- [x] O filtro acha "configuracao" em "Configuração › Setores".
- [x] A ordem é: ações do ticket, Nova conversa, Trocar tema, Ir para.
**Verificação:** `php artisan test --filter='PaletteActions|Navigation'`, PHPStan e Pint
**Arquivos:** `app/Services/Search/PaletteActions.php`, `tests/Feature/Search/PaletteActionsTest.php`
**Testes que mudam:** nenhum; um arquivo novo.
**Depende de:** nada
**Tamanho:** S

## Tarefa 109: `NewConversation` montado uma vez no layout  [testes]
**Descrição:**
- Tirar `<livewire:inbox.new-conversation defer :key="'new-conversation'" />` de `inbox/inbox.blade.php`, `contacts/index.blade.php` e `history/index.blade.php`; pôr uma vez em `layouts/app/sidebar.blade.php`, ao lado do `#command-palette` (todas as telas autenticadas usam esse layout, inclusive o `layouts/inbox`).
- Conferir que `new-conversation-replay.js` (placeholder `data-new-conversation-pending`) segue cobrindo o clique antes do componente chegar, e que o `redirectRoute('inbox')` de "já há conversa aberta" funciona fora do Inbox. Custo aceito: um pedido `defer` a mais nas telas que não o tinham.
**Critérios:**
- [x] "Nova conversa" abre pela Fila, pelo "Conversar" de Contatos e da ficha, pelo cartão de contato recebido, pelo Histórico (`TranscriptPage` despacha `start-conversation`) e de uma tela sem ele antes (Relatórios, por `$dispatch` no console).
- [x] O `revisor-de-testes` decide o destino dos testes de chave fixa (`ChildKeysTest::test_nova_conversa_tem_chave_fixa_*`, `HistoryPageTest` linha ~179), que deixam de valer porque o componente sai da árvore das páginas; a prova nova é "o layout monta `inbox.new-conversation`" num teste de página.
**Verificação:** `php artisan test --filter='ChildKeys|HistoryPage|NewConversationModal|ChatButtons|ContactTagsEverywhere|SelectPlaceholders|ViewConventions'`, `npm run build`
**Arquivos:** `resources/views/layouts/app/sidebar.blade.php`, `resources/views/livewire/inbox/inbox.blade.php`, `resources/views/livewire/contacts/index.blade.php`, `resources/views/livewire/history/index.blade.php`, `tests/Feature/Livewire/ChildKeysTest.php` (e `tests/Feature/History/HistoryPageTest.php`, se o revisor mandar)
**Testes que mudam:** os de chave fixa da Nova conversa (apagar ou trocar, conforme o `revisor-de-testes`).
**Depende de:** nada
**Tamanho:** M

## Tarefa 110: Nova conversa com o telefone preenchido  [testes]
**Descrição:** `NewConversation::open(?int $contactId = null, string $phone = '')`: depois do `reset`, sem contato, `$this->phone = mb_substr(trim($phone), 0, 32)`. Contato escolhido ignora o telefone.
**Critérios:**
- [x] Cenário novo (no provider existente do `NewConversationModalTest`, se houver): `start-conversation` com `phone` abre a janela com o campo "Ou um telefone novo" preenchido; sem `phone`, vazio como hoje; texto acima de 32 é cortado.
**Verificação:** `php artisan test --filter='NewConversationModal'`, PHPStan e Pint
**Arquivos:** `app/Livewire/Inbox/NewConversation.php`, `tests/Feature/Livewire/NewConversationModalTest.php`
**Testes que mudam:** só ganham cenários.
**Depende de:** 109
**Tamanho:** S

### Checkpoint AO (108 a 110): ações e Nova conversa
- [x] Suíte inteira, PHPStan, Pint e `npm run build` verdes.
- [x] DevTools: "Nova conversa" abre pela Fila, Contatos, ficha, Histórico e com `start-conversation` + `phone` disparado no console em Relatórios (campo do telefone preenchido); console limpo.

## Tarefa 111: Grupo "Ações" na paleta Ctrl+K  [testes] [doubt]
**Descrição:**
- `Palette`: `public ?int $ticketId = null` (vem do navegador; não confiável; a lista o confere por `readableBy` e política); `results()` devolve `tickets`, `contacts` e `actions` (`PaletteActions::for`), sem `screens`. Tickets (R1, recomendação (a)): o protocolo igual ao termo (sem caixa) vem primeiro, depois os parciais como hoje.
- `palette.blade.php`: grupos na ordem Tickets, Contatos, Ações. Linha com `url` segue `<a wire:navigate>`; linha com `action` é `<button type="button" role="option" data-palette-option data-palette-action="…">` (com `data-phone` na Nova conversa), **sem expressão Alpine**. O `<button>` cru entra na lista aprovada do `ViewConventionsTest` (`test_botoes_crus_restantes_sao_os_aprovados`), com o motivo (opção de listbox). "Nada encontrado" olha os três grupos. Placeholder e `aria-label`: "Buscar contato, protocolo ou ação".
- `command-palette.js`:
  - **todo** `open()` manda `ticketId = Alpine.store('openTicket')?.confirmed ?? null` e pede a lista de novo, no mesmo pedido que limpa o texto, com `pending = true` (a lista do carregamento `defer` foi desenhada sem ticket; sem isso Assumir/Encerrar nunca aparecem com o campo vazio, nem depois de trocar de card). Se o componente ainda não chegou, o envio vai no `afterContent`;
  - clique em `[data-palette-action]`: `claim`/`close` → `CustomEvent('ticket-shortcut', { detail: { action } })` na janela; `new` → `CustomEvent('start-conversation', { detail: { phone } })`; `theme` → `window.Flux.dark = ! window.Flux.dark`. O clique já fecha o diálogo.
**Critérios:**
- [x] `PaletteTest`: a ordem dos grupos é Tickets, Contatos, Ações; o protocolo exato vem primeiro; os testes de "Telas" passam a conferir "Ir para" dentro de Ações (o `revisor-de-testes` aponta quais mudam e quais repetem o `PaletteActionsTest` e saem).
- [x] `ticketId` de ticket que o usuário não vê não lista Assumir/Encerrar.
- [x] No navegador, com o campo vazio: Ctrl+K no Inbox com ticket sem dono → "Assumir" assume; trocar de card e abrir de novo → as ações são do card novo; com a dona → "Encerrar" abre o diálogo; "Nova conversa com (16) …" abre a janela com o telefone; "Trocar tema" troca; Enter e setas funcionam nos botões como nos links.
**Verificação:** `php artisan test --filter='Palette|InboxShortcut|NewConversationModal|ViewConventions'`, `node --test tests/js/command-palette.test.mjs`, PHPStan, Pint e `npm run build`; `revisor` com `doubt-driven-development` (id do ticket vindo do navegador).
**Arquivos:** `app/Livewire/Search/Palette.php`, `resources/views/livewire/search/palette.blade.php`, `resources/js/command-palette.js`, `tests/Feature/Search/PaletteTest.php`, `tests/Unit/ViewConventionsTest.php`
**Testes que mudam:** `test_sem_busca_so_as_telas_que_o_papel_abre`, `test_a_busca_filtra_telas_sem_acento_nem_caixa`, `test_sem_resultado_mostra_nada_encontrado_e_cada_grupo_tem_no_maximo_5`, talvez `test_o_markup_e_um_combobox_com_listbox_e_opcoes_com_id` (o `revisor-de-testes` antes).
**Depende de:** 106, 108, 110
**Tamanho:** M

### Checkpoint AP (111), final da PR B
- [x] Suíte inteira, `tests/js`, PHPStan, Pint e `npm run build` verdes.
- [x] `conferente-visual` a 1280 e a 390 (toque), claro e escuro:
  - Ctrl+K vazio: Ações com Nova conversa, Ir para (por papel: atendente, supervisor, admin) e Trocar tema;
  - Ctrl+K com protocolo exato: o ticket em primeiro; com telefone: "Nova conversa com (16) …";
  - no Inbox com ticket aberto: Assumir/Encerrar só quando o botão também apareceria;
  - Nova conversa pela paleta em Relatórios, Contatos e Histórico;
  - console limpo (CSP).
- [x] `accessibility-engineering`: opções-botão dentro do listbox (`role=option`, `aria-activedescendant`), leitura dos grupos.
- [ ] `revisor` (Opus) no diff da PR, com `doubt-driven-development` nas tarefas [doubt] (106, 108, 111).
- [ ] Abrir a PR quando o dono pedir.

### Correções da revisão (PR B)
Revisão independente do `d4fb9a85` (aprovar com ajustes menores). Decisão do dono em R1: manter a busca por trecho do protocolo e pôr o protocolo exato em primeiro (já feito).
- [x] Menor 1: lista "?" com `wire:ignore`, não fecha quando a Fila é redesenhada (conferido no Chrome com `$refresh`).
- [x] Menor 2: Assumir/Encerrar da paleta levam o id do ticket do rótulo (`data-ticket-id` no evento); `shortcut()` não age se a conversa aberta é outra. Teste: cenário "ticket do pedido não é o aberto" no data provider `ignored`.
- [x] Menor 3: `assertOk()` nos testes de "não faz nada"; mutação sem `can('close')` agora morre (403). A mutação sem `readableBy` em `PaletteActions` é equivalente: assumir (setor ou sem setor, fila humana) e encerrar (dono ou todos os setores) já implicam leitura, então não há cenário que a mate; fica como defesa em profundidade.
- [x] Menor 4: `defer.bundle` na paleta e na Nova conversa (3 requisições em /relatorios, antes 4).
- [x] Menor 5: `data-key-nav` sai com qualquer tecla que não seja J/K (Tab, Enter, R...), `keepsKeyNav` com teste em node.
- [x] Menor 6: PaletteTest sem os 3 testes repetidos (a regra fica no PaletteActionsTest; um cenário de `ticketId` chegando ao serviço).
- [x] Nits: telefone no replay da Nova conversa; ⌘K na lista de atalhos (`data-palette-hint`); nome do teste do Histórico; teste de guest removido; `shouldListen` exportado com teste (WCAG 2.1.4) e teste de servidor (`assertViewHas('shortcuts')`) do desligamento na conta.

# Tarefas: Ideia 5 — Cor do sistema

Plano: `tasks/plan.md`, seção "Ideia 5" (tabela de valores e contraste lá). Especificação: `docs/redesenho/04-ideias.md`, seção 5, com as mudanças do dono de 12/12. Lições que valem em todas: uma instrução por expressão Alpine (build CSP); PHPStan na config inteira; conferir no Chrome local (o servidor dev deste checkout mostra a branch); teste confere valor/evento, não marcação `data-`.

## Tarefa 112: Parser do `ThemeTokensTest` por bloco  [testes]
**Descrição:**
- `themes()` passa a ler o claro só do bloco `@theme static { … }` e o escuro só do `.dark { … }` de `@layer theme` (por cima do claro, como hoje). Nada mais do arquivo entra na conta, para que blocos `[data-accent=…]` futuros não sobrescrevam o Oceano.
- Sem mudar CSS nem valores: é a preparação da 113.
**Critérios:**
- [x] Todos os testes do `ThemeTokensTest` passam sem mudar nenhuma asserção (o Oceano lido é o mesmo de antes: conferir com um dump temporário das duas versões de `themes()`, não commitado).
- [x] Um bloco `[data-accent="x"] { --color-bubble-out: #000000; }` colado no fim do `app.css` (só local, desfeito depois) não muda o resultado de `themes()`.
**Verificação:** `php artisan test --filter=ThemeTokens`, PHPStan e Pint. `revisor-de-testes` antes (mudança no auxiliar que todos os testes usam).
**Arquivos:** `tests/Unit/ThemeTokensTest.php`
**Testes que mudam:** só o auxiliar `themes()`.
**Depende de:** nada
**Tamanho:** S

## Tarefa 113: Enum `AccentPalette` e os blocos de cada paleta no `app.css`  [testes] [doubt]
**Descrição:**
- `App\Enums\AccentPalette`: `OCEANO`, `INDIGO`, `ROXO`, `FUCSIA` (`oceano`, `indigo`, `roxo`, `fucsia`), `label()` e `themeColor()` (o `accent` claro da tabela do plano).
- `app.css`, dentro de `@layer theme` e depois do `.dark`: para cada caso, `[data-accent="x"] { … }` e `.dark[data-accent="x"] { … }` com os valores da tabela do plano, em hex literal: os 7 tokens (`accent`, `accent-hover`, `accent-content`, `accent-foreground`, `accent-soft`, `bubble-out`, `quote`) mais `bot` e `bot-soft` (Oceano repete os valores base; as três novas usam o ciano). Comentário de uma linha com o porquê do ciano.
- `ThemeTokensTest`: um auxiliar devolve, para cada caso do enum, claro e escuro = base + bloco da paleta. Os testes que medem pares com token de paleta (bolha, citação, `read`/`ink-2`/`ink-3` nos fundos de bolha, contraste mínimo, `paresDeTexto`, tinta do bot, selo, anel de foco) passam a correr em todas as paletas (data provider pela paleta ou laço; o `revisor-de-testes` escolhe o mais simples). Os de tokens fixos (etiquetas, filete, `talk`, valores exatos do Oceano) ficam como estão.
- Testes novos: (a) cada caso do enum tem os dois blocos, com exatamente os mesmos 9 tokens e nenhum outro; (b) o bloco do Oceano é igual aos valores base; (c) `themeColor()` é o `accent` do bloco claro.
**Critérios:**
- [x] Todos os pares da tabela do plano passam (≥ 4,5:1 texto, ≥ 3:1 ícone/anel) em Índigo, Roxo e Fúcsia, claro e escuro. Se algum falhar, sobe um degrau do Tailwind e atualiza a tabela do plano.
- [x] Uma paleta com um token a mais, a menos ou fora da lista derruba o teste (a).
- [x] Sem `data-accent` no `<html>` a tela é idêntica à de hoje (Oceano base).
**Verificação:** `php artisan test --filter=ThemeTokens`, PHPStan, Pint e `npm run build`; no Chrome, `document.documentElement.dataset.accent = 'roxo'` (e os outros) no claro e no escuro: botão, bolha, selo de não lidas, anel de foco, bolha da Automação em ciano; `getComputedStyle(document.documentElement).getPropertyValue('--color-accent')` bate com a tabela. `revisor` com `doubt-driven-development` (valores e cascata).
**Arquivos:** `app/Enums/AccentPalette.php`, `resources/css/app.css`, `tests/Unit/ThemeTokensTest.php`
**Testes que mudam:** os de contraste com token de paleta passam a cobrir as 4 paletas (`revisor-de-testes` antes).
**Depende de:** 112
**Tamanho:** M

### Checkpoint AQ (112 e 113): tokens
- [ ] `ThemeTokensTest` verde nas 4 paletas; suíte inteira, PHPStan, Pint e `npm run build` verdes.
- [ ] Chrome (troca manual do `data-accent`): Fila, conversa com bolha da equipe e da Automação, Configuração; claro e escuro; nenhuma cor de estado mudou.
- [ ] Dono vê as cores no navegador antes da tela de escolha (P1 e P2 do plano).

## Tarefa 114: Setting `company.accent_palette` e o painel "Cor do sistema"  [testes]
**Descrição:**
- `CompanySettings::accentPalette(): AccentPalette` (`tryFrom`; ausente ou inválido → Oceano) e `setAccentPalette(AccentPalette)`. Não entra em `save(array)`.
- `Company`: `public string $accentPalette` lido no `mount`; `updatedAccentPalette()` com `authorize('admin')`, valida com `Rule::enum(AccentPalette::class)` (mensagem "Escolha uma das cores."), grava e `dispatch('accent-changed', palette: …)`.
- `company.blade.php`: painel "Cor do sistema" entre Logotipo e "Nome e assinatura", subtítulo "Vale para todos. Muda a cor dos botões, da seleção e das suas mensagens; avisos e a Automação mantêm as cores próprias." Grade de 4 cartões no padrão do Tema (Aparência): `role="radiogroup" aria-label="Cor do sistema"`, `<label>` + `<input type="radio" class="peer sr-only" wire:model.live="accentPalette">`, nome visível, miniatura SVG `aria-hidden` com metade clara (`<g data-accent="x">`) e metade escura (`<g class="dark" data-accent="x">`): botão primário (`fill-accent` + barra `fill-accent-foreground`), bolha da equipe (`fill-bubble-out` + linhas de texto em hex fixo do `ink` de cada tema) e selo de não lidas (`fill-accent`); fundos em hex fixo como nas miniaturas do Tema. Oceano marcado "(padrão)".
**Critérios:**
- [x] `CompanyPageTest`: escolher cada cor grava e a tela reabre com ela (data provider pelos casos do enum) e despacha `accent-changed` com o valor.
- [x] Valor fora da lista: erro de validação, nada gravado, `accentPalette()` segue a anterior.
- [x] `CompanySettings::accentPalette()` devolve Oceano sem nada salvo e com lixo salvo (data provider: nada, `'verde'`, `42`).
- [x] Teclado: setas trocam o cartão e gravam; anel de foco visível no cartão.
**Verificação:** `php artisan test --filter='CompanyPage|SettingsForms|AccessibleNames|ViewConventions'`, PHPStan, Pint, `npm run build`.
**Arquivos:** `app/Settings/CompanySettings.php`, `app/Livewire/Settings/Company.php`, `resources/views/livewire/settings/company.blade.php`, `tests/Feature/Livewire/CompanyPageTest.php`
**Testes que mudam:** nenhum; casos novos no `CompanyPageTest`.
**Depende de:** 113
**Tamanho:** M

## Tarefa 115: `data-accent` no `<html>`, `theme-color` e troca sem recarregar
**Descrição:**
- `layouts/app/sidebar.blade.php` e `layouts/auth/simple.blade.php`: `data-accent="{{ \App\Settings\CompanySettings::accentPalette()->value }}"` no `<html>`. `errors/layout`, `restore/progress` e `welcome` não mudam (sem banco: Oceano).
- `partials/head.blade.php`: `theme-color` claro = `accentPalette()->themeColor()` (o escuro segue `#0D131D`).
- Bundle (`resources/js/app.js` ou módulo pequeno importado nele, no padrão dos outros): `window.addEventListener('accent-changed', (e) => { document.documentElement.dataset.accent = e.detail.palette })`. Sem Alpine.
**Critérios:**
- [x] Admin escolhe Roxo em Empresa: a página inteira (menu, botões, foco) muda na hora, sem recarregar; navegar com `wire:navigate` mantém o Roxo.
- [x] Outro usuário logado vê o Roxo na próxima navegação; a tela de login mostra o Roxo.
- [x] Página de erro (ex.: 404 sem login) continua Oceano; console limpo (CSP).
**Verificação:** `php artisan test --filter='Sidebar|LoginScreen|ErrorPages|Appearance'` (passam sem ajuste), `npm run build`; Chrome conforme os critérios.
**Arquivos:** `resources/views/layouts/app/sidebar.blade.php`, `resources/views/layouts/auth/simple.blade.php`, `resources/views/partials/head.blade.php`, `resources/js/app.js`
**Testes que mudam:** nenhum (o valor já é coberto na 114; o atributo é marcação, conferida no Chrome).
**Depende de:** 114
**Tamanho:** S

## Tarefa 116: Miniaturas do Tema (Aparência) com a cor da empresa
**Descrição:** `⚡appearance.blade.php`: nas três miniaturas, os retângulos hoje `#1763D1`/`#6FA8FF` passam a `class="fill-accent"`, dentro de `<g data-accent="{{ accentPalette()->value }}">` (claro) e `<g class="dark" data-accent="…">` (escuro; no "Sistema", nos dois `<g clip-path>` que já existem). O resto da miniatura segue em hex fixo.
**Critérios:**
- [x] Com Fúcsia, as miniaturas Claro, Escuro e Sistema mostram o fúcsia claro e o escuro certos, com a página no claro e no escuro.
- [x] Com Oceano, ficam iguais às de hoje.
**Verificação:** `php artisan test --filter=Appearance`, `npm run build`; Chrome.
**Arquivos:** `resources/views/pages/settings/⚡appearance.blade.php`
**Testes que mudam:** nenhum.
**Depende de:** 114 (usa `CompanySettings::accentPalette()`)
**Tamanho:** S

### Checkpoint AR (114 a 116): escolha e aplicação
- [ ] Suíte inteira, `tests/js`, PHPStan, Pint e `npm run build` verdes.
- [ ] `conferente-visual` a 1280 e a 390, claro e escuro, nas 4 paletas: Empresa (cartões, prévia nas duas metades, teclado), Fila, conversa (bolha da equipe, bolha da Automação em ciano nas novas, citação, tique de lida), Ctrl+K, toast, login; troca sem recarregar e depois `wire:navigate`; console limpo.
- [ ] `accessibility-engineering`: radiogroup (nome, estado, setas), anel de foco nas 4 paletas, prévia escondida do leitor de tela.

## Tarefa 117: Documento da Ideia 5 com a decisão
**Descrição:** `docs/redesenho/04-ideias.md`, seção 5: trocar Violeta/Amora por Índigo, Roxo e Fúcsia (origem: temas do Flux, Tailwind 4), com a tabela de valores final (a da 113, se mudou algum tom), a regra do ciano da Automação nas três, a seleção recusada com o motivo (estado, `read`, Oceano, Violeta ≈ Roxo), "grava ao escolher; quem escolhe vê na hora, os demais na próxima navegação" e as respostas de P1 a P3.
**Critérios:**
- [x] A seção 5 descreve o que foi entregue; nenhuma menção a Violeta/Amora como opção.
**Verificação:** leitura; links e nomes de arquivo conferidos.
**Arquivos:** `docs/redesenho/04-ideias.md`
**Depende de:** 115, 116
**Tamanho:** S

### Checkpoint AS (117), final da Ideia 5
- [ ] `revisor` (Opus) no diff da PR, com `doubt-driven-development` na 113 (valores, cascata, parser do teste).
- [ ] Abrir a PR quando o dono pedir.

### Correções da revisão (Ideia 5)
Revisão independente do `6998ecd9` (sem crítico). Decisões no `tasks/plan.md` ("Decisões da revisão"): P1 = 4 cartões, P2 = ciano do documento, P3 = sem Reverb; M-3 e M-5 mantidos.
- [x] Importante 1: menção em nota com `text-accent-content`; par `accent-content`/`accent-soft` no `ThemeTokensTest` nas 4 paletas e teste que barra `text-accent` cru (só a logo da página de erro, desenho em `currentColor`, fica de fora; não há outro uso).
- [x] Importante 2: ícone de check no cartão marcado e contorno `Highlight` em forced-colors, em Empresa e no Tema (conferido no Chrome: claro, escuro, 390 e forced-colors emulado).
- [x] M-1: `required` na validação; cenários `''` e `' '` no data provider.
- [x] M-2: `AuditAction::AccentPaletteUpdated` (Configurações), só quando o valor muda; frase em `AuditLogText`.
- [x] M-4: `accent-color.js` guarda a última cor (servidor ou `accent-changed`) e reaplica após o Voltar (`livewire:navigate` com `history` + `cached`); teste em node e conferido no Chrome.
- [x] M-6: admin rebaixado com a tela aberta recebe 403 (data provider por papel; mutação sem `authorize` derruba).
- [x] M-7: `errors/layout` lê a paleta no mesmo `try` da marca; erro de banco cai no Oceano.
- [x] M-3 e M-5: mantidos como decididos (registrados no plano).

# Tarefas: Ideia 7 — `{{espera}}` na Automação

Plano: `tasks/plan.md`, seção "Ideia 7" (decisões, tabela do texto e P1 a P3). Especificação: `docs/redesenho/04-ideias.md`, seção 7, com as decisões do dono de 12/12. Lições que valem em todas: PHPStan na config inteira (`vendor/bin/phpstan analyse`, sem caminho); conferir no Chrome local (o servidor dev deste checkout mostra a branch; não pará-lo); teste confere valor/banco/evento, não marcação. Os textos ao cliente seguem a tabela do plano; se o dono mudar P1 a P3, ajustar 120 e 124 antes de implementar.

## Tarefa 118: Primeira resposta humana por lista positiva de origens  [testes] [doubt]
**Descrição:**
- `MessageOrigin::countsAsHumanReply(): bool`: verdadeiro só para `PAINEL` e `FORA_DO_PAINEL` (`in_array`, sem `default` que inclua casos novos).
- `OutboundStatus` (linha 41) e `PanelEcho::adopt` (linha 66) trocam `origin !== MessageOrigin::BOT` por `origin->countsAsHumanReply()`. Comentários atualizados ("a Automação e a IA não são trabalho humano").
**Critérios:**
- [x] Teste com data provider sobre **todos** os `MessageOrigin::cases()` e um mapa explícito do esperado: caso sem entrada no mapa derruba o teste.
- [x] Mensagem da Automação confirmada (envio e eco) não marca `first_human_reply_at` nem fecha a espera; do painel marca (se já houver teste disso, ele segue verde sem ajuste; se não, um cenário por caminho).
- [x] Suíte de SLA e relatórios verde sem mudar teste.
**Verificação:** `php artisan test --filter='MessageOrigin|OutboundStatus|PanelEcho|Sla|AttendanceReport'`, `vendor/bin/phpstan analyse`, `vendor/bin/pint --test`.
**Arquivos:** `app/Enums/MessageOrigin.php`, `app/Services/Inbox/OutboundStatus.php`, `app/Services/Inbox/PanelEcho.php`, `tests/Unit/Enums/MessageOriginTest.php` (novo)
**Testes que mudam:** nenhum; teste novo.
**Depende de:** nada
**Tamanho:** S

## Tarefa 119: `AttendanceReport::medianFirstResponse`  [testes] [doubt]
**Descrição:** `medianFirstResponse(?Sector $sector, CarbonInterval $window): ?int` (decisão 2 do plano): tickets com `first_human_reply_at` entre `now() - $window` e `now()` e `first_wait_started_at` não nulo, sem importado (`withoutImported`), `sector_id` igual ao do setor ou qualquer um com `null`; segundos de expediente com `$this->hours->snapshot()->businessSecondsBetween` (mesmo parse de fuso do `responses()`); amostras de 0 s fora; menos de `MIN_SAMPLES = 3` → `null`; senão `median()`. Sem cache aqui.
**Critérios:**
- [x] Data provider de cenários: 3 respostas no setor → a mediana; 2 → `null`; resposta de outro setor não entra; `null` soma todos os setores e a Fila geral; resposta dada antes da janela fica fora; importado fica fora; amostra de 0 s (respondida com a empresa fechada) fica fora e não conta para o mínimo; espera que começou antes da abertura conta só do abrir (feriado incluso).
- [x] Ticket só com mensagens da Automação não entra (depende da 118).
**Verificação:** `php artisan test --filter=AttendanceReport`, `vendor/bin/phpstan analyse`, `vendor/bin/pint --test`.
**Arquivos:** `app/Services/Reports/AttendanceReport.php`, `tests/Feature/Reports/AttendanceReportTest.php`
**Testes que mudam:** nenhum; casos novos.
**Depende de:** 118
**Tamanho:** S

## Tarefa 120: Texto de `{{espera}}` (`Vars::wait`)  [testes] [doubt]
**Descrição:** `Vars::wait(?int $seconds, bool $open, string $nextOpening): string`, pura, conforme a tabela do plano (P2): fechado → `"a partir de {$nextOpening}"` ou "em breve" se o rótulo vier vazio; aberto sem dados → "em breve"; senão o degrau para cima ("cerca de 1 min", "cerca de 5 min", "cerca de 10 min", "cerca de 15 min", "cerca de 30 min", "cerca de 1 hora", "mais de 1 hora"). Ainda **não** entra em `BUILTIN` (a 122 faz, junto do `BotRun`, para o `BuiltinVarsTest` seguir verde).
**Critérios:**
- [x] Data provider com as bordas: 0, 1, 60, 61, 300, 301, 600, 900, 1800, 3600, 3601 s, `null` aberto, fechado com rótulo ("a partir de amanhã às 8h"), fechado sem rótulo, fechado com número (o número é ignorado).
- [x] Nenhuma saída tem "0 min", espaço duplo ou "a partir de " sem complemento.
**Verificação:** `php artisan test --filter=Vars`, `vendor/bin/phpstan analyse`, `vendor/bin/pint --test`.
**Arquivos:** `app/Services/Bot/Vars.php`, `tests/Unit/Bot/VarsTest.php` (novo ou o existente de `Vars`)
**Testes que mudam:** nenhum.
**Depende de:** nada (paralela à 119)
**Tamanho:** S

### Checkpoint AT (118 a 120): conta e texto
- [x] Suíte inteira, `vendor/bin/phpstan analyse` e `vendor/bin/pint --test` verdes.
- [ ] `revisor` com `doubt-driven-development` só na regra (lista de origens, janela, descarte de 0 s, mínimo de 3) e na tabela do texto, antes de ligar no bot.
- [x] Dono respondeu P1 a P3 (ou vale a recomendação): valeu a recomendação (decidida pela sessão, a confirmar com o dono).

## Tarefa 121: `BotEffects::firstResponseMedian` com cache de 60 s na produção  [testes]
**Descrição:** (decisão 3) método novo na interface. `LiveEffects`: `Cache::remember('espera:'.($sector?->id ?? 'todos'), 60, fn (): array => ['s' => app(AttendanceReport::class)->medianFirstResponse($sector, CarbonInterval::hours(2))])['s']`. `SimulatedEffects`: o mesmo cálculo sem cache.
**Critérios:**
- [x] `LiveEffectsTest`: resposta nova dentro de 60 s não muda o valor; depois de 61 s (`travel`) muda; setores diferentes e "todos" não dividem a mesma chave; "sem dados" (`null`) também fica em cache.
- [x] O simulado não grava cache (coberto pela 122 no `BotSimulatorReadOnlyTest`).
**Verificação:** `php artisan test --filter='LiveEffects|BotSimulator'`, `vendor/bin/phpstan analyse`, `vendor/bin/pint --test`.
**Arquivos:** `app/Services/Bot/Effects/BotEffects.php`, `app/Services/Bot/Effects/LiveEffects.php`, `app/Services/Bot/Effects/SimulatedEffects.php`, `tests/Feature/Bot/LiveEffectsTest.php`
**Testes que mudam:** nenhum; casos novos.
**Depende de:** 119
**Tamanho:** M

## Tarefa 122: `{{espera}}` resolvida pelo bot  [testes] [doubt]
**Descrição:**
- `Vars::BUILTIN`: `'espera' => 'Tempo de espera do setor'`, depois de `proximo_horario`.
- `BotRun::vars()`: `'espera' => fn (): string => Vars::wait(…)`, na mesma posição; setor pela decisão 5 (sessão `setor_id` → setor que recebe, senão `null`); `$open = $this->fx->isOpen()`; mediana só se aberto (`$this->fx->firstResponseMedian($sector)`); rótulo por `BusinessHours::nextOpeningLabel(now())`.
- `BotEngine::deliver`: o extra do aviso de encaminhamento ganha `espera` do setor resolvido; `BotRun::say` aceita `array<string, string|Closure(): string>`.
**Critérios:**
- [x] `BotSimulatorTest` (data provider pelo relógio): mensagem com `{{espera}}` sai "… cerca de 5 min." com 3 respostas recentes de ~3 min no setor escolhido no menu e relógio "aberto"; "… em breve." sem dados; "… a partir de …" com relógio "fechado"; o aviso de encaminhamento com `{{espera}}` usa o setor entregue.
- [x] `BotSimulatorReadOnlyTest`: o grafo do teste passa a ter `{{espera}}` numa mensagem e continua sem escrita no banco nem `KeyWritten`.
- [x] `BuiltinVarsTest` e `AutomationEditorTest` verdes sem ajuste (chaves na mesma ordem); pergunta com variável `espera` é recusada pelo validador (cenário no teste de validação existente, se ele usar data provider dos embutidos).
**Verificação:** `php artisan test --filter='BotSimulator|BuiltinVars|AutomationEditor|FlowValidator|Engine'`, `vendor/bin/phpstan analyse`, `vendor/bin/pint --test`.
**Arquivos:** `app/Services/Bot/Vars.php`, `app/Services/Bot/BotRun.php`, `app/Services/Bot/BotEngine.php`, `tests/Feature/Bot/BotSimulatorTest.php`, `tests/Feature/Bot/BotSimulatorReadOnlyTest.php`
**Testes que mudam:** `BotSimulatorReadOnlyTest` ganha a variável no grafo (`revisor-de-testes` antes: o teste fica mais forte, não mais fraco).
**Depende de:** 120, 121
**Tamanho:** M

## Tarefa 123: Dicas do editor e conferência dos fluxos salvos
**Descrição:**
- `resources/views/livewire/automation/editor.blade.php` linhas 273 e 305: acrescentar `{{espera}}` às listas escritas à mão (a lista do "Inserir variável" já vem de `Vars::BUILTIN`).
- Conferir no banco local, e entregar ao dono a consulta para produção, se algum rascunho ou versão publicada tem pergunta com `variavel` = `espera` (`workflows.draft` e `workflow_versions`, regex `"variavel"\s*:\s*"espera"`). Achou: avisar o dono antes do merge.
**Critérios:**
- [x] Chrome local, editor da Automação: "Inserir variável" mostra "Tempo de espera do setor" e insere `{{espera}}` no campo; as dicas mostram a variável.
- [x] Simulador nos três relógios (aberto, fechado, real) com uma Mensagem `Tempo de resposta agora: {{espera}}.`: texto plausível em cada um, nenhum `{{espera}}` literal; console limpo.
- [x] Resultado da consulta registrado no relatório da tarefa: banco de dev, 0 rascunhos e 0 versões com pergunta `espera`. Consulta para produção: `select id from workflows where draft::text ~ '"variavel"\s*:\s*"espera"'` e o mesmo em `workflow_versions` (coluna do grafo).
**Verificação:** `php artisan test --filter='AutomationEditor|ViewConventions'`; Chrome conforme os critérios.
**Arquivos:** `resources/views/livewire/automation/editor.blade.php`
**Testes que mudam:** nenhum.
**Depende de:** 122
**Tamanho:** S

### Checkpoint AU (121 a 123): a variável no bot
- [x] Suíte inteira, `vendor/bin/phpstan analyse`, `vendor/bin/pint --test` e `npm run build` verdes.
- [ ] (feito a 1280 claro no Chrome local pela sessão: lista, dicas e simulador nos três relógios, console sem erro; falta 390 e escuro, a cargo do `conferente-visual`) `conferente-visual` a 1280 e a 390, claro e escuro: editor (lista de variáveis, dicas, teclado no seletor) e simulador nos três relógios; console limpo.

## Tarefa 124: Modelo da Distribuidora com `{{espera}}`  [testes]
**Descrição:** `Distribuidora::route`: o texto do `_aviso` passa a ser o da P1 (recomendação a: "Certo! Seu protocolo é {{protocolo}}. Você entrou na fila. Tempo de resposta agora: {{espera}}."; troca o "um atendente responde em instantes", não soma). Se o dono escolher a alternativa (b) da P1, esta tarefa espera a tarefa extra do setor do Transferir e o texto nomeia o setor. Workflows já criados do modelo não mudam.
**Critérios:**
- [x] `SegmentTemplatesTest`: no simulador, cada ramo da Distribuidora termina com o aviso renderizado sem `{{` e com o protocolo `TESTE` e um dos textos da tabela.
**Verificação:** `php artisan test --filter='SegmentTemplates|WorkflowTemplates'`, `vendor/bin/phpstan analyse`, `vendor/bin/pint --test`; no Chrome, criar workflow pelo modelo e simular um ramo.
**Arquivos:** `app/Services/Bot/Templates/Segments/Distribuidora.php`, `tests/Feature/Bot/SegmentTemplatesTest.php`
**Testes que mudam:** os que comparam o texto antigo do aviso, se houver (`revisor-de-testes` antes).
**Depende de:** 122, P1
**Tamanho:** S

## Tarefa 125: Documento da Ideia 7 com a decisão
**Descrição:** `docs/redesenho/04-ideias.md`, seção 7: a regra entregue (resposta humana por origem, janela pela resposta dada, expediente, 0 s fora, mínimo 3, setor ou empresa), a tabela do texto, o cache no efeito de produção (e por quê), o simulador e as respostas de P1 a P3; o exemplo do modelo como ficou.
**Critérios:**
- [x] A seção 7 descreve o que foi entregue; nomes de método e arquivo conferem com o código.
**Verificação:** leitura.
**Arquivos:** `docs/redesenho/04-ideias.md`
**Depende de:** 124
**Tamanho:** S

### Checkpoint AV (124 e 125), final da Ideia 7
- [ ] `revisor` (Opus) no diff da PR, com `doubt-driven-development` em 118, 119, 120 e 122 (origem, conta, texto ao cliente, setor).
- [ ] Abrir a PR quando o dono pedir.

## Correções da revisão (Ideia 7)
- [x] I-1: `{{espera}}` vira "a partir de {próxima abertura}" quando a mediana em expediente atravessa o fechamento (`BotEffects::closesWithin`; cenários 17:55, antes do almoço, meio do expediente; teste do efeito no `LiveEffectsTest`).
- [x] M-1: o teste do aviso de encaminhamento ganhou um setor lento (Suporte); trocar o setor entregue pela empresa inteira derruba o teste (conferido por mutação).
- [x] M-2: plano diz Redis em produção.
- [x] M-3: plano, `docs/redesenho/04-ideias.md` (seção 7) e `docs/automacao-e-ia.md` registram que `PanelEcho::match` e `StoreInbound` também precisam olhar a origem quando a IA vier (nada implementado).
- [x] M-4 (decidido pela sessão, a confirmar com o dono): `DefaultWorkflow` usa `{{espera}}` no aviso da fila; só instalação nova, fluxos salvos não mudam.
- [x] M-5: degraus mantidos (1, 5, 10, 15, 30, 60 min), como na especificação.

# Tarefas: Fase 6 — DESIGN.md, PRODUCT.md, mapa da IA e pendências de acessibilidade

Plano e decisões: `tasks/plan.md`, seção "Fase 6" no topo. Branch `docs/fase-6`. Skills: `frontend-ui-engineering` + `accessibility-engineering` em 126–127; `documentation-and-adrs` em 128–132 (131 é o mapa da IA, 132 o `PRODUCT.md`). Comandos: `php artisan test --filter …`, `vendor/bin/phpstan analyse` (config inteira), `vendor/bin/pint --test`, `npm run build`. Conferir no Chrome local antes do build.

## Tarefa 126: Medir a área de toque dos achados do staging e corrigir o que falhar
**Descrição:** No Chrome local, a 390 px **com toque emulado** (`hover: none` e `pointer: coarse`; sem isso vale o alvo de 24 px do mouse), medir a área que recebe o toque, não a caixa. Os números do staging vieram do pedido do dono; o relatório da conferência não foi achado no repositório. Para cada alvo: `document.elementFromPoint` no centro ± 22 px na vertical e na horizontal (até a largura que o alvo tem) deve devolver o próprio alvo ou um filho dele. Alvos: switch "Assinar com o nome de quem enviou" (Configuração › Empresa), "N fora do SLA" (topo da Fila), abas Mensagem/Nota privada (compositor) e **todo controle focável do cabeçalho da Fila e de dentro do popover de filtro** (abas, funil, Automação, campo e opções do `x-tag-picker`, hoje `min-h-8`), com caixa e área de toque de cada um. Corrigir só o que falhar, no bloco `@media (hover: none)` do `app.css` (linhas ~999–1052) e com o padrão que ele já usa. Opção de lista cresce de verdade (`min-height: 2.75rem`), sem `::before`, para não cobrir a vizinha.
**Critérios:**
- [x] Tabela no relatório da tarefa: alvo, caixa (largura x altura) e área de toque medida, antes e depois.
- [x] Todos os alvos da lista com área de toque ≥ 44 x 44 (ou 44 de altura na largura toda, para opção de lista) com toque emulado; no desktop (1280, mouse), nada muda de tamanho.
- [x] Nenhum `::before` novo cobre um alvo vizinho (`elementFromPoint` no vizinho continua devolvendo o vizinho).
- [x] Se nada falhar, nenhum CSS entra: o relatório registra os números e diz que o achado do staging era a caixa (ou o mouse), não a área de toque.
**Verificação:** Chrome local a 390 com toque e a 1280 sem toque, claro e escuro; `npm run build`; `php artisan test --filter=ViewConventions`.
**Arquivos:** `resources/css/app.css` (só se algo falhar); `resources/views/components/tag-picker.blade.php` só se a classe precisar de um gancho (`data-*`).
**Testes que mudam:** nenhum (estilo não leva teste, pelo `CLAUDE.md`).
**Depende de:** nada
**Tamanho:** S

**Resultado (13/12, Chrome local, 390 px, toque emulado: `hover: none` e `pointer: coarse`; `elementFromPoint` no centro ± 21,5 px na vertical e na horizontal, até a largura do alvo):**

| Alvo | Caixa | Área de toque, antes | Depois |
|---|---|---|---|
| Switch "Assinar com o nome de quem enviou" | 32x20 | 44x44 (`ui-switch::before`) | igual |
| "N fora do SLA" | 52x24 | 52x44 (`.urg-overdue::before`) | igual |
| Abas Mensagem / Nota privada | 96x42, 129x42 | 46 de altura (`::before` de -2 px) | igual |
| Abas da Fila (Todos, Aguardando, Meus, Encerrados) | x40 | 44 (`::before`) | igual |
| Funil, Automação, ordem, busca, campo do `x-tag-picker` | 44x44, 53x44, 200x44, 262x44 | 44 | igual |
| **Opção do `x-tag-picker`** | 252x32 | **32** (falhava) | 252x44 (`min-height: 2.75rem`, sem `::before`; opções lado a lado, sem sobreposição) |

Só a opção da lista falhava; o resto do staging era a caixa, não a área de toque. Desktop (mouse): a regra está em `@media (hover: none)`, nada muda.
Fora do escopo, visto e não mexido: o `span` do protocolo no cabeçalho da conversa (79x44, `tabindex`) devolveu o vizinho nos pontos de baixo (pode ser só oclusão pelo rodapé; não conferido).

## Tarefa 127: Encerrar e Transferir: escolha visível no alto contraste
**Descrição:** (P1) acrescentar ao `$card` de `partials/close.blade.php:5` e `partials/transfer.blade.php:8` as classes que a Cor do sistema usa: `forced-colors:has-checked:outline-4 forced-colors:has-checked:outline-[Highlight]`. O rádio nativo continua visível, e o ponto dele é o sinal que não depende de cor. Pelo pedido do dono (B, padrão da P1) entra também o check no canto (`svg` com `peer-checked:block`, rádio com `peer`, como em `settings/company.blade.php:29`), e o cartão ganha `relative`. Se o dono responder A, o check fica de fora. Sem Alpine novo.
**Critérios:**
- [x] Com `forced-colors: active` emulado (DevTools › Rendering), o cartão escolhido tem contorno visível em Encerrar (motivo) e em Transferir (setor e pessoa); o não escolhido, não.
- [x] Sem alto contraste, claro e escuro, o cartão escolhido mostra o check (com B) e nada mais muda; foco por teclado (setas no grupo de rádios) segue com o anel.
- [x] Transferir: trocar de setor recria os rádios de pessoa e o contorno acompanha o escolhido (o morph do comentário da linha 40).
**Verificação:** Chrome local a 1280 e a 390 (folha), claro, escuro e alto contraste emulado; `php artisan test --filter='CloseWithSummary|ClaimAndClose|SetUserCanTransfer|TransferDeadlock'` (regressão, sem caso novo); `npm run build`.
**Arquivos:** `resources/views/livewire/inbox/partials/close.blade.php`, `resources/views/livewire/inbox/partials/transfer.blade.php`
**Testes que mudam:** nenhum.
**Depende de:** P1 (sem resposta, vale o pedido: B)
**Tamanho:** S
**Feito (13/12):** decisão P1 = A (registrada no plan.md): só o contorno em forced-colors, sem check. Conferido a 390 no Chrome local com forced-colors emulado: o cartão escolhido tem contorno de 4 px Highlight em Encerrar (motivo) e em Transferir (setor e pessoa), o não escolhido, nenhum; trocar de setor recria os rádios de pessoa e o contorno acompanha.

### Checkpoint AW (126 e 127): acessibilidade
- [ ] Suíte inteira, `vendor/bin/phpstan analyse`, `vendor/bin/pint --test` e `npm run build` verdes.
- [ ] `conferente-visual` a 390 **com toque emulado** e a 1280, claro e escuro, mais alto contraste emulado em Encerrar e Transferir; console limpo. O pedido diz para medir a área de toque, não a caixa.

## Tarefa 128: `DESIGN.md` novo na raiz: mover, tokens e Cor do sistema
**Descrição:** (decisão 1) `git mv -f docs/redesenho/DESIGN-novo.md DESIGN.md` num commit só (o texto do pacote, sem ajuste), para o diff do ajuste, nos commits seguintes, ficar legível. O `-f` sobrescreve: o `--follow` não atravessa para o histórico do `DESIGN-novo.md`, que fica em `git log -- docs/redesenho/DESIGN-novo.md`. Depois:
- **Frontmatter:** cada par token→valor, nos dois temas, confere com o bloco certo do `app.css` (`@theme`, `.dark` e os quatro `[data-accent]`, claro e escuro). Corrigir o que divergir, a favor do código.
- **Colors:** subseção "Cor do sistema" com as 4 paletas (`AccentPalette`: Oceano, que é o padrão, Índigo, Roxo e Fúcsia; blocos `[data-accent]` do `app.css` ~508–595). Diz que o administrador escolhe em Configuração › Empresa, que vale para todos, que `data-accent` fica no `<html>` e muda também o `theme-color`, e que a Automação (`bot`/`bot-soft`) vai para o ciano nas três paletas novas e só fica violeta no Oceano (Ideia 5, neste plano); os avisos mantêm as cores próprias.
- `docs/redesenho/README.md`: a linha do `DESIGN-novo.md` passa a dizer que ele virou o `DESIGN.md` da raiz em 13/12 (Fase 6), e o item 9 da ordem é marcado como feito.
**Critérios:**
- [x] `docs/redesenho/DESIGN-novo.md` não existe mais; a troca é um commit próprio.
- [x] Todo hex do frontmatter existe no `app.css` (comando abaixo sem saída; prova presença, não o par) e cada par token→valor foi conferido por bloco, com a tabela no relatório.
- [x] Nenhuma referência viva a `DESIGN-novo.md` fora do histórico (`grep -rn DESIGN-novo docs README.md .claude` só acha a nota do README do pacote).
**Verificação:** `for h in $(awk '/^---$/{n++; next} n==1' DESIGN.md | grep -oiE '#[0-9a-f]{6}' | sort -u); do grep -qi "$h" resources/css/app.css || echo "falta $h"; done`; `php artisan test --filter='ThemeTokens|ViewConventions'`.
**Arquivos:** `DESIGN.md`, `docs/redesenho/DESIGN-novo.md` (sai), `docs/redesenho/README.md`
**Depende de:** AW
**Tamanho:** S

## Tarefa 129: `DESIGN.md`: tipografia, layout, movimento e componentes como estão no código
**Descrição:** (decisão 2) revisar as seções Typography, Layout, Elevation, Motion, Shapes e Components contra o código, com a fonte de cada afirmação:
- regras nomeadas do `DESIGN.md` antigo que ainda valem seguem com o mesmo nome (no mínimo "The Mono Is Code Rule", citada em `tests/Unit/ViewConventionsTest.php:255`);
- seções que só o antigo tem (Cards/Containers, Inputs/Fields, Navigation) entram no que ainda for verdade (`x-panel`, `settings-page` com 640/720 px, menu lateral, barra de baixo no celular);
- Layout: celular 390 no escopo, Fila → conversa → detalhes em folha (`.sheet`, até 640 px entre 640 e 1023), flyouts (`x-flyout-close`), diálogos que viram folha;
- Components: selo de estado com ícone (`TicketStatus::icon`), segmentado, menu, toast com "Desfazer" (6 s), diálogo de confirmação, paleta Ctrl+K com o grupo "Ações".
**Critérios:**
- [x] Nenhuma frase descreve componente ou medida que o código não tem (conferido por `codegraph explore` ou grep de cada item; a lista das consultas vai no relatório).
- [x] O que o pacote pedia e não foi feito sai do texto ou vira "não feito", sem ficar descrito como existente.
- [x] Linhas de prosa até ~125 caracteres.
**Verificação:** leitura contra o código; `php artisan test --filter=ViewConventions`.
**Arquivos:** `DESIGN.md`; `tests/Unit/ViewConventionsTest.php` (só o comentário, se o nome da regra mudar)
**Depende de:** 128
**Tamanho:** M

## Tarefa 130: `DESIGN.md`: padrões de interação, acessibilidade e CSP
**Descrição:** seção nova (ou dentro de Components) com o que é padrão da casa:
- **Carregamento:** `x-loading-region` (esmaece em 100 ms; esqueleto só depois de 1 s, `.longest`, sem pulo de altura; `role="status"` irmão, fora do `aria-busy`); `skeleton-rows`, `conversation-skeleton` (coluna `inert` enquanto o esqueleto cobre) e `flow-canvas-skeleton`; `.skeleton` com contorno em `forced-colors`.
- **Atalhos:** atalhos da Fila (`queue-keys.js`, preferência em Minha conta › Aparência, diálogo "?"), Ctrl+K.
- **Acessibilidade:** alvos de 24 px no mouse e 44 no toque, por `@media (hover: none)` e `::before` transparente sem mudar o desenho (resultado da 126); foco de 2 px `accent-content`; estado nunca só por cor (selo com ícone, rádio visível ou check, `forced-colors` como na 127); `prefers-reduced-motion`.
- **CSP:** build do Alpine com CSP, uma instrução por expressão; nada de `style`/script inline nem serviço de terceiros.
- Do's and Don'ts atualizados com esses padrões.
**Critérios:**
- [x] Cada padrão cita o componente ou arquivo que o implementa, e o nome confere com o código.
- [x] O texto do `DESIGN.md` e o de `docs/redesenho/README.md` ("Regras que não mudam") não se contradizem.
**Verificação:** leitura contra o código.
**Arquivos:** `DESIGN.md`
**Depende de:** 126, 127, 129
**Tamanho:** M

### Checkpoint AX (128 a 130): DESIGN.md
- [x] (13/12, nits corrigidos) `revisor` lê o `DESIGN.md` contra o código (amostra de 10 afirmações com fonte, todos os hex e as 4 paletas) e relata o que diverge.

## Tarefa 131: Mapa dos pontos de encaixe da IA em `docs/automacao-e-ia.md`
**Descrição:** seção nova "Onde a IA encaixa no código (mapa de 13/12)", depois de "Regras para a IA", com a tabela do plano (seção "Mapa da IA"): ponto, arquivo:símbolo, hoje, quando a IA vier e risco. Mais a regra de leitura (`match` sem `default` é seguro; comparação com `BOT`/`PAINEL` e lista de exclusão são o risco). A linha "Outras comparações com a origem" vira uma lista com uma linha por arquivo: o que ele decide hoje e a pergunta que a IA levanta ("automática como `BOT`?" ou "terceiro caso?"). Além do grep pelo enum, uma varredura por valor cru (`'bot'`, `'pendente'`, `'fora_do_painel'`, `'painel'`, `whereIn('origin'`, `closed_reason`, SQL em `selectRaw`/`whereRaw`) em `app/`, `resources/views` e `resources/js`; o que achar entra na lista. Nada é implementado.
**Critérios:**
- [x] Os pontos pedidos estão no mapa: `BotEntry`; status pendente/triagem; `NoteOrigin`; `MessageOrigin` (`countsAsHumanReply`, `PanelEcho::match`, `StoreInbound`); `MessageAuthor`; ator dos eventos (`actor_user_id` → `actor_origin`); Auditoria (`actor_label`: já aceita ator não humano); relatórios por responsável (resolvido e assistido pela IA); `{{espera}}`.
- [x] Todo arquivo:símbolo citado existe (`codegraph explore` com os nomes; consultas listadas no relatório) e as linhas citadas conferem.
**Verificação:** leitura; `codegraph explore "<símbolos da tabela>"`.
**Arquivos:** `docs/automacao-e-ia.md`
**Depende de:** nada (pode ir em paralelo à 126; vem antes da 132, que aponta para ela)
**Tamanho:** S
**Feito (13/12):** mapa em `docs/automacao-e-ia.md` ("Onde a IA encaixa no código"), com a varredura por valor cru; símbolos e linhas conferidos no código; `actor_origin` marcado como ainda inexistente.

## Tarefa 132: `PRODUCT.md` atualizado
**Descrição:** manter o marcador `impeccable:product-schema` e o formato. Mudar:
- Users: o atendente usa no computador **e no celular**;
- Operating Context: celular no escopo (390 px de referência, Inbox com folhas); sai "Celular fora do escopo";
- Accessibility: WCAG 2.2 AA no desktop e no celular, alvo de 24 px no mouse e 44 no toque, estado nunca só por cor;
- Capabilities: o que já foi entregue (desfazer transferir/encerrar, reabrir com o mesmo protocolo, atalhos da Fila, ações no Ctrl+K, cor do sistema com 4 paletas, `{{espera}}` na Automação);
- IA: depois da v1, com as regras de `docs/automacao-e-ia.md` em resumo (três autores, dois modos, fora da conta de resposta humana, métricas separadas) e o link para o mapa da 131; o aviso ao cliente segue decisão em aberto.
**Critérios:**
- [x] Nenhuma frase diz que o celular está fora do escopo ou que a meta vale só no desktop.
- [x] Cada ideia entregue citada existe na `main` (PRs #224, #226, #227, #228 e #229).
- [x] Nada inventado na "Evidence on Hand" (sem número de cliente nem depoimento).
**Verificação:** leitura; `grep -n "fora do escopo\|em desktop" PRODUCT.md` sem resultado.
**Arquivos:** `PRODUCT.md`
**Depende de:** 130 (mesmo vocabulário de acessibilidade) e 131 (link para o mapa)
**Tamanho:** S

## Tarefa 133: Higiene: "Para depois" entregues e bancos de teste locais
**Descrição:**
- `tasks/todo.md`: os dois itens de "Para depois (anotado pelo dono em 12/12)" foram entregues na PR A (#222, `dacd683a`). Marcar `[x]` com "(entregue no #222)", e também a linha "Marcar os dois itens de 'Para depois (12/12)'…" do checkpoint final da PR A. Só marcar; nenhum texto antigo é reescrito.
- **Máquina local, não é código:** `psql -l` (ou `docker exec` no Postgres local) e listar `fluxie_dev_test_1` a `_4`. Se existirem e nenhum `php artisan test --parallel` estiver rodando, `dropdb` em cada um (o paratest recria quando precisa). O resultado vai no relatório da tarefa; nada no repositório muda.
**Critérios:**
- [x] Os dois itens e a linha do checkpoint marcados, com a PR citada.
- [x] Relatório diz quais bancos existiam e quais foram apagados.
**Verificação:** `grep -n "Para depois" -A3 tasks/todo.md`; `psql -l | grep fluxie_dev_test` sem saída.
**Arquivos:** `tasks/todo.md`
**Depende de:** nada
**Tamanho:** S
**Feito (13/12):** itens marcados. Bancos locais (Postgres `pg-test`, via `docker exec`): existiam `fluxie_dev_test_1` a `_4`, sem conexão aberta; os quatro foram apagados. Também saiu `timeline.blade.php` da lista de `font-mono` do `ViewConventionsTest` (a view não usa mais).

### Checkpoint AY (131 a 133), final da Fase 6
- [ ] Suíte inteira, `vendor/bin/phpstan analyse`, `vendor/bin/pint --test` e `npm run build` verdes.
- [ ] `revisor` (Opus) no diff da PR: `DESIGN.md`, `PRODUCT.md` e o mapa contra o código; CSS e blade da 126 e da 127.
- [ ] Abrir a PR quando o dono pedir.
