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
- [x] "Fora do SLA" bate com o estado do card, inclusive com o alarme silenciado (decisão do dono); o banner e o selo do menu (`Ticket::slaBreachedFor`) não contam o silenciado, e a diferença é intencional.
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
