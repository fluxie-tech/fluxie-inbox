# Plano de implementação: Redesenho 2026-12 · Fase 1 (Fundação)

Especificação: `design-system-novo/` (vai para `docs/redesenho/` na tarefa 2). Inventário das telas: `docs/redesenho/05-inventario.md`.

## Visão geral

A fase 1 cobre os itens 1 a 3 do pacote: tokens e fontes, ícone e `<head>`, componentes base. Ela muda a cara do app inteiro (de zinc para o azul Oceano) sem mudar comportamento. Sai em **uma PR** (decisão de 10/12: PR por fase).

## Decisões de arquitetura

- Os tokens novos substituem os blocos `@theme`, `.dark`, `.tag-*` e `--flow-cat-*` do `app.css`. Todos os nomes antigos continuam (conferido: nenhum some, entram 36).
- **Fontes:** hoje Inter e JetBrains Mono vêm pelo `bunny()` do `laravel-vite-plugin` 3.2.1, que busca em `fonts.bunny.net` no build e emite os arquivos em `public/build` (conferido no código do plugin e nos `.woff2` gerados). Falta conferir se o Bunny tem a Onest; o peso 700 entra na lista. Trocar `bunny('Inter')` por `bunny('Onest')` dispensa os 2 pacotes `@fontsource` do pacote e o `@import`. A CSP não muda nos dois caminhos. → **decisão do dono.**
- **Simulação do `ThemeTokensTest` com os tokens novos (10/12):** todas as asserções de contraste passam, menos duas. (1) O valor exato de `bubble-out` muda, como esperado. (2) **Os 12 contornos novos de etiqueta (`--tag-line`) ficam entre 1,9:1 e 2,9:1 sobre `surface`, e o teste exige 3:1.** Como `swatch()` é por definição o contorno claro (o teste e a migração de etiquetas usam isso), a bolinha do seletor também ficaria pálida. → **Decidido (10/12):** escurecer cada contorno, misturando-o com o próprio `--tag-fg`, até 3:1 (mesmo matiz). O contorno é o que diferencia a etiqueta de conversa da de contato. O teste e o `swatch()` não mudam de regra.
- Componente base = CSS por token sobre o Flux (`[data-flux-*]`) e ajustes nos componentes próprios que já existem (`confirm-dialog`, `popover`, `alerts/banner`). Não entra componente novo.

## Tarefas

Ver `tasks/todo.md`.

## Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| `--radius-xs…xl` no `@theme` redefine os `rounded-*` do Tailwind no app inteiro (≈130 usos; `rounded-lg` passa de 8 para 14 px, inclusive dentro do Flux) | Alto (visual) | Conferir as telas principais no DevTools. Se o botão do Flux ficar com 14 px, fixar 10 px por CSS no `[data-flux-button]` |
| Onest não estar no Bunny (não conferido) | Médio | O `npm run build` falha na hora; o plano B é o `@fontsource` do pacote |
| `ThemeTokensTest` confere valores exatos (ex.: `bubble-out` = `#e4e4e7`) | Baixo | Atualizar para os valores novos na mesma tarefa |
| Azul em todo `primary`, selo e foco: regressão visual espalhada | Médio | Checkpoint visual claro/escuro antes da PR |

## Achados do checkpoint A para fases seguintes

- Fase Conversa: bolha da Automação com fundo `bot/15` (lavanda escuro) em vez de `bot-soft`, sem borda `bot` 25 % nem `cpu-chip`.
- Fase Celular: alvos de toque abaixo de 44 px (menu 40, "Nova conversa" 32, segmentado 28, "Dispensar avisos" 24, amostras de cor 28).
- Demais telas (Automação): a 390 px a barra do canvas cobre o painel; a especificação pede só leitura com a faixa "Para editar, use um computador".
- Ambiente local: a faixa "Reconectando" aparece com o Reverb no ar (provável `REVERB_PUBLIC_URL` localhost × página em 127.0.0.1); não é do redesenho.

## Perguntas em aberto

- ~~Fontes~~: decidido `bunny()` com Onest; `@fontsource` só se o Bunny não tiver a Onest.
- ~~Título~~: decidido só o separador "Tela · Empresa" agora; o "(N)" fica para a fase Inbox.
- O manifest fica estático ("Atendimento"), sem rota com o nome da empresa (o pacote diz "se der")?

## Fase 2 · Inbox desktop (Fila + Conversa)

Especificação: `docs/redesenho/02-componentes.md` e `03-telas.md` (Inbox). Inventário: `05-inventario.md`, Parte A. O celular fica para a Fase 3. A entrega sai na **mesma PR da Fase 1**: o dono decidiu em 10/12 juntar Fundação e Inbox numa PR só, na branch `redesign/fundacao`.

### Decisões do dono (10/12/2026)

- **Aba Pendentes:**
  - a aba sai e os tickets na Automação viram o grupo recolhido "Na automação", no topo de Todos e de Aguardando;
  - `?tab=pendentes` passa a abrir Todos;
  - o rótulo do status muda de "Pendente" para "Na automação" no app inteiro.
- **Lista:**
  - deixa de agrupar por status e fica plana;
  - na ordem "Mais urgente", um divisor "Já respondidos · aguardam o cliente" separa quem espera de quem já foi respondido;
  - na ordem "Mais recente", não há divisor.
- **SLA âmbar a 80 %:** hoje é 75 % (`SlaClock::WARN_RATIO`). O `sla_warn_at` é gravado uma vez por espera, então a cor do card, o `slaState()` e o alerta `SlaWarning` mudam juntos.
- **Resumo de urgência:** mostra quem espera resposta, quantos estão fora do SLA e a espera mais antiga. O número "fora do SLA" é um botão que abre Todos em "Mais urgente", com o foco no primeiro card.
- **Filtro por etiqueta:**
  - um botão de ícone (`funnel`, 32 px) na linha da busca abre o `tag-picker` atual num popover;
  - com uma etiqueta ativa, aparece um chip "× Etiqueta" para limpar.
- **Densidade:** o controle vai para o cabeçalho da Fila e sai do menu do usuário. No modo compacto, a linha 3 do card some.
- **Card:**
  - a prévia mostra "Você: …" quando a última mensagem é de saída;
  - o tempo de espera aparece colorido pelo SLA e sempre com número;
  - o cadeado e o ícone do canal ficam como estão.
- **Pegar a conversa (decidido depois de o dono relatar que o fluxo atual confunde):**
  - **Um lugar só:** o botão fica na barra do compositor. O cabeçalho deixa de ter Assumir e Tomar e fica com Transferir e Encerrar.
  - **Ticket sem dono:** quem envia a mensagem assume, como hoje (`ReplyClaim`). Se um colega estiver na conversa, a barra mostra "Sem responsável · [Assumir]" antes de liberar.
  - **Ticket de outra pessoa:** a barra mostra "Conversa de Paula · [Assumir de Paula]", com confirmação. Só depois disso dá para escrever ao cliente. Nota privada continua liberada sem assumir.
  - **Regra nova:** supervisor e admin deixam de responder ao cliente sem ser donos. Muda `TicketPolicy::reply`.
  - O nome "Tomar" sai; o evento gravado continua `taken_over`.
- **Transferir e Encerrar:** viram modal (`flux:modal`, 480 e 440 px), com as mesmas regras do servidor. Transferir mostra o toast "Transferido para Setor · Pessoa".
- **Faixa da Automação:** mantém a regra atual, em que o ticket na Automação não tem compositor. O texto passa a descrever o que acontece hoje.
- **Conversa:**
  - eventos de sistema (assumiu, transferiu, encerrou) aparecem como uma linha central;
  - textos: "Nota privada", "Pelo celular da empresa" e "Tentar de novo";
  - "Antes:" das edições fica recolhido;
  - o menu da bolha fica completo;
  - "Não fecha sozinho" e "Silenciar alarme" continuam no menu "Mais ações";
  - os avatares de quem está vendo ficam.

### Arquitetura

- **Consulta da Fila:**
  - `TicketQueueQuery::queue()` passa a devolver `list` (os não pendentes, na ordem do SQL) e `pending` (sem o filtro de status da aba);
  - o ramo `pendentes` e a chave dele em `counts()` saem;
  - normalizar a aba no `mount()` e também ao ler, porque o `#[Url]` hidrata depois.
- **Divisor:** `QueueOverview::dividerBefore(list, sort)` devolve o id do primeiro ticket sem `waiting_since`. Efeito pretendido: um `em_atendimento` com espera passa na frente de um `aguardando` já respondido.
- **Urgência:**
  - `TicketQueueQuery::urgency($user)` faz uma consulta só, com `Ticket::slaOverdue` + `visibleTo` e um escopo público `awaiting`, que expõe o `waitingForHuman`;
  - não usa `SidebarState`, porque ele exclui o alarme silenciado;
  - entra no `QueueDigest`, com o mais antigo gravado como instante ISO.
- **"Você:":** um prefixo no `PREVIEW_SQL`. O `QueueDigest` passa a ler `list` + `pending` e `waiting_since !== null`.
- **Modais:**
  - `openPanel()` autoriza e despacha `modal-show`;
  - fechar pelo X, por Esc ou clicando fora chama `closePanel()`;
  - `transfer()`, `close()`, `TicketPanel::*Rules` e o `$panel` com `#[Locked]` não mudam;
  - o `inbox-panel.js` e os forms inline saem.
- **Eventos na conversa:**
  - `TranscriptQuery::range()` passa a trazer os `TicketEvent` (`claimed`, `transferred`, `reassigned`, `taken_over`, `closed`);
  - `TranscriptTimeline` cria a linha `event`, com a frase de `TicketTimeline::sentence()`;
  - a assinatura da página selada (`TranscriptSync`) passa a contar os eventos.

### Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| Testes da Fila presos à estrutura antiga (`InboxSectionOrderTest`, `InboxViewSwitchTest`, `QueueBotSectionTest`, `TicketQueueQueryCountsTest`, `QueueDigestTest`, `InboxQueueComponentTest`) | Alto | Chamar o `revisor-de-testes` antes das tarefas marcadas com [testes]; reescrever as asserções por estado |
| `QueueDigest`/`skipRender` esconder uma mudança nova (divisor, "Você:", urgência) | Alto | Teste do digest para cada campo; orçamento de consultas (`QueueRenderCountTest`, `InboxQueryCountTest`) |
| Regra nova de responder (supervisor precisa assumir) | Alto | doubt-driven; testes de política com cenários; nota privada liberada |
| Modal com o `$panel` fora de sincronia | Médio | Testar o ciclo abrir → fechar com X e Esc → reabrir |
| Eventos na paginação selada | Alto | Dividir em duas tarefas (dados e visual); doubt-driven |
| Esperas em curso continuarem a 75 % | Médio | Pergunta em aberto 1 |

### Decisões técnicas das tarefas 12–13 (orquestrador, 10/12)
- Ordem em Encerrados: só a interface desabilita. Esc na busca fixa limpa o termo. O filtro de etiqueta aplica ao escolher. O listener morto `queue-density-changed` sai.

### Decisões técnicas das tarefas 14–15 (orquestrador, 10/12)
- Compacto mantém cadeado e alarme silenciado como ícones. Leitor de tela: estado + minutos. "Você:" em toda saída, inclusive apagada; nota não entra. Tempo: agora / N min / N h / N d; respondido sem tempo. Meus esconde o responsável. Teste de N+1 do card fica.

### Perguntas respondidas pelo dono (10/12): todas no padrão abaixo, exceto a 5, em que o botão "Mencionar" ENTRA (`at-symbol`, só em nota, insere "@" e abre a lista)

1. Esperas já em curso ficam em 75 % até a próxima resposta? (Padrão: sim, sem recálculo.)
2. Encerrados vira a 4ª aba fixa, sem o menu "Mais" e sem contador? (Padrão: sim.)
3. "Fora do SLA" conta também o alarme silenciado? (Padrão: sim, com a mesma definição do card; o selo do menu pode dar outro número.)
4. Os eventos de sistema também aparecem no Histórico, que usa a mesma timeline? E o `bot_handoff`? (Padrão: aparecem no Histórico; o `bot_handoff` fica de fora.)
5. O botão "Mencionar" (`at-symbol`) entra? (Padrão: não; o "@" no texto continua.)
6. A busca vira campo fixo? (Padrão: sim.) E o segmentado de ordem em Encerrados? (Padrão: desabilitado, com o motivo escrito.)
7. Ticket já respondido mostra "respondido" em `ink-3`, e o tempo vira "13 min" sem o "há"? (Padrão: sim, mudando `WaitLabel` e `relative-time.js` juntos.)
8. "Você:" vale para toda mensagem de saída (equipe, celular, Automação)? (Padrão: sim.)
9. Se ninguém espera, o divisor aparece no topo? (Padrão: não aparece.)

## Fase 3 · Celular (Inbox e shell)

Especificação: `docs/redesenho/03-telas.md` (Shell, Inbox › Celular, cinco estados) e `02-componentes.md` (botão de ícone, segmentado, menu, toast, barra inferior, folha, compositor). Inventário: `05-inventario.md`, Parte B §2 e "Inbox · Fila e Celular" §5. Achados: checkpoints A, F e H (pasta `scratchpad/checkpoint-h` e `correcoes-f-relatorio.md`).

### Visão geral

- Larguras: 390 px (celular) e 768 px (de 640 a 1023 px vale o layout de celular com conteúdo mais largo). Abaixo de `lg` (1024 px) o app já mostra uma coluna por vez; a Fase 3 não muda isso.
- Escopo: o celular das telas do Inbox que já existem (Fila, Conversa, Detalhes, Transferir, Encerrar, Nova conversa), o shell (barra superior, barra inferior, "Mais") e o celular dos estados globais que já existem (faixas de aviso, vazio, toast).
- Fora: Contatos, Histórico, Configuração etc. (Fase 4). Estado de erro e skeletons novos continuam pendentes no inventário (decisões 9 e 19 da Parte B) e não entram aqui.
- A Fase 3 deixa três padrões para a Fase 4 usar sem código novo: alvo de 44 px no toque, a classe `.sheet` (folha) e a barra superior/inferior.
- **Entrega:** sem PR própria. O dono decidiu (10/12) uma PR só depois da Fase 4, que vai para staging, é testada e segue para produção. As Fases 5 e 6 vêm depois.

### Decisões já tomadas que valem no celular

- A ordem da Fila é o botão de ícone da tarefa 13b (`fire`/`clock`), não o segmentado de 40 px de Tela 1.
- As abas da Fila continuam o segmentado da Fase 2 (as 4 cabem a 390 px; o CSS já leva o trilho a 44 px no toque). Não rolam na horizontal.
- O lugar de assumir é a barra do compositor (Fase 2). Ver a decisão em aberto 5.
- O texto digitado não se perde por Esc nem clique fora (`inboxModal`); a regra vale também para arrastar a folha e tocar no véu.

### Arquitetura

- **Alvo de 44 px:** um gatilho só, `@media (hover: none)`, o que o `app.css` já usa (segmentado, itens de menu, botão da bolha). O layout (barras, folha) muda pela largura (`< lg`); o tamanho do alvo muda pelo toque. O blade não troca `size` (o `ViewConventionsTest::test_botao_de_40px_so_onde_a_regra_permite` continua valendo): o CSS leva `flux:button` e `flux:input size="sm"` a 44 px. Botão `xs` em linha densa (faixa, bolha, chip) ganha a área de 44 px por um `::before` transparente, sem mudar o que se vê, como o `.bubble-menu` de hoje.
  - **Consequência para os checkpoints:** o conferente emula toque (DevTools › dispositivo móvel). Sem isso ele mede 32 px a 390 e reprova. Não está claro se o checkpoint H emulou toque (as capturas mostram o trilho das abas com 44 px e o botão da bolha sempre visível, que só existem em `hover: none`); por isso a tarefa 26 mede de novo "Ações da mensagem" e os itens de menu de 40 px.
- **Folha:** `variant` e `position` do `flux:modal` são do servidor e não mudam pela largura, e um segundo modal duplicaria `wire:model` e ids. Por isso a folha é uma classe CSS (`.sheet`) sobre o mesmo `<dialog>`: abaixo de `lg` ele vai para baixo, com topo `radius-xl`, alça de 40×4 (`::before`), até 88 % da altura, rolagem por dentro e véu no `::backdrop`. No desktop nada muda. O token `overlay` citado em 02-componentes não existe em `01-tokens.md`: o véu usa o mesmo do Ctrl+K (`black/40`).
  - O `<aside>` dos detalhes não é `<dialog>`: ganha o mesmo visual por um atributo (`data-sheet`) e um véu próprio. Ele é usado também pelo Histórico, que herda a folha.
  - **Arrastar para fechar:** um ouvinte delegado no documento para `.sheet` e `[data-sheet]`, num arquivo só (`sheet-drag.js`), sem tocar nos blades. No `<dialog>`, fechar passa pelo mesmo `cancel` do Esc, então a guarda de texto do `inboxModal` vale. No `<aside>`, dispara um evento que fecha a folha.
- **Voltar do sistema:** o ticket aberto não está na URL, e o `wire:navigate` tem o próprio `popstate`. O Chrome do Android já fecha `<dialog>` modal no voltar (close watcher); a tarefa confere isso antes de escrever código. Sobram o `<aside>` e a conversa aberta. Ver a decisão 6.
- **Shell:**
  - A barra superior e a barra inferior entram em `layouts/app/sidebar.blade.php`, só abaixo de `lg`.
  - O sino e o item da Fila são componentes Livewire com uma instância só hoje. Uma segunda instância duplicaria ids (`alerts-audio-enable`, `alerts-audio-status`) e a consulta de contagens a cada `ticket.updated`. Critério: uma instância carregada por página (por exemplo, `lazy` com carga ao aparecer na tela, já que a parte escondida por `display: none` nunca aparece).
  - A barra inferior some na conversa pelo CSS `body:has([data-open-ticket]:not([data-open-ticket=""]))`. O atributo vem do servidor no primeiro desenho e o morph o atualiza, sem depender do Alpine (mesma ideia do `data-hide-below-lg`). Nas folhas, o `<dialog>` fica na camada de cima e cobre a barra.
  - Alturas: `layouts/inbox` hoje é `h-[calc(100dvh-3.5rem)]` (`SidebarTest:24` confere a string). Com a barra inferior, a Fila desconta 56 + 68 px e a área segura do iPhone (`env(safe-area-inset-bottom)`, que pede `viewport-fit=cover` no `<meta viewport>`). A conversa desconta só a barra de cima (ou nenhuma: ver a decisão 4).
- **1024 a 1279 px:** a especificação não cobre. Os detalhes continuam abrindo por cima em tela cheia, como hoje (decisão das correções do H: coluna a partir de `xl`).
- **Toast:** o `margin-bottom: 8.5rem` fixo (`app.css:282`) depende da altura do compositor e da barra inferior, então fica para a última tarefa.

### Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| CSS de 44 px no toque cresce linhas densas (faixa de aviso, chips, bolha) | Médio | `xs` ganha só a área de toque por `::before`; conferir a 390 com toque nos dois temas |
| Segunda instância de sino ou de item da Fila (ids repetidos, consultas em dobro) | Alto | Critério explícito na tarefa; [doubt] |
| Histórico do navegador × `wire:navigate` (voltar sai do Inbox ou entra em laço) | Alto | Tarefa separada, [doubt], conferir o comportamento nativo antes |
| Folha no `<aside>` quebra o foco preso (`x-trap`) ou o Histórico | Médio | `ticket-details-trap.test.mjs` e `storage-blocked.test.mjs` verdes; Histórico no aceite |
| Testes que conferem marcação do shell (`SidebarTest`, `AlertBannersCompactTest`, `InboxHeaderTest`) | Médio | `revisor-de-testes` antes das tarefas [testes]; trocar a conferência de string por estado quando der |
| Arrastar fecha com texto digitado | Médio | O arrasto passa pelo `cancel` do `<dialog>`; teste em `tests/js` |

### Decisões em aberto para o dono

Cada uma diz quais tarefas muda. O orquestrador pergunta ao dono antes da primeira tarefa que a decisão muda: a 26 não espera nenhuma; a 27 e a 28 esperam só a 9; a 30 espera a 6; a 31 e a 32, a 1 a 4; a 34 e a 35, a 4 e a 5; a 36, a 7 e a 8.

1. **Gaveta × barra inferior.** Hoje o celular tem o botão de gaveta (`flux:sidebar.toggle`) e nenhuma barra inferior. Muda as tarefas 31 e 32.
   - A. A barra inferior (Fila, Contatos, Histórico, Mais) substitui a gaveta, que sai do celular. **Recomendado:** é o que a especificação pede, e o "Mais" cobre o resto.
   - B. Barra inferior e gaveta juntas (a gaveta fica no topo, com o menu do usuário).
   - C. Fica só a gaveta, e a barra inferior vai para depois. Neste caso a tarefa 32 sai, e a 31 só ganha título, busca e sino.
2. **O que vai no "Mais".** A especificação lista Equipe, Relatórios, Automação, Auditoria, Configuração e Minha conta. Não cita Aparência nem Sair, que hoje ficam no menu do usuário (`desktop-user-menu`). Para o atendente, só sobra Minha conta. Muda a tarefa 32.
   - A. Os itens da especificação, por papel (`Navigation::primary` e `settingsEntry`), mais Aparência (claro, escuro, sistema) e Sair no fim. **Recomendado:** sem isso, quem usa só o celular não sai nem troca o tema.
   - B. Só os itens da especificação, com Sair dentro de Minha conta.
   - C. Os itens da especificação e Sair, sem Aparência.
3. **Selo da Fila na barra inferior.** A especificação diz "selo vermelho de atrasados". O menu lateral mostra aguardando (amarelo) e estourados (vermelho, sem o alarme silenciado). O resumo de urgência conta o silenciado. Muda a tarefa 32.
   - A. Só o vermelho, com o número de `SidebarState` (igual ao menu e à faixa). **Recomendado:** é o mesmo número que a pessoa já vê no desktop.
   - B. Vermelho com estourados e, sem estourados, um ponto `accent` com aguardando (como o menu recolhido).
   - C. O número "fora do SLA" do resumo de urgência (conta o silenciado).
4. **Barra superior dentro da conversa.** A especificação diz que só a barra inferior some na conversa. Mas a Tela 2 já tem a própria barra (Voltar, nome, ações): com a de cima são duas barras, mais de 110 px num celular de 844. Muda as tarefas 32 e 34.
   - A. Na conversa, as duas barras somem; o cabeçalho da conversa é a barra (o Voltar leva à Fila, onde ficam busca e sino). **Recomendado.**
   - B. A barra de cima fica na conversa, como diz a especificação.
5. **Cabeçalho da conversa no celular (Tela 2) × Fase 2.** A Tela 2 pede "Assumir ou Encerrar" no cabeçalho, mas na Fase 2 o Assumir foi para a barra do compositor. A Tela 3 põe Transferir e Encerrar na folha de detalhes. O que vai no menu `ellipsis-vertical` ("Mais ações e detalhes") não está escrito. Muda as tarefas 34 e 35.
   - A. Vale a Fase 2, sem Assumir no cabeçalho. O primário é Encerrar, só para a dona. O menu tem Detalhes, Transferir, Encerrar (quando não é o primário), "Não fecha sozinho" e "Silenciar alarme". A folha de detalhes também tem Transferir e Encerrar de 48 px no topo. **Recomendado:** um lugar só para assumir, e o menu reaproveita o dropdown que já existe.
   - B. Como a especificação: Assumir volta ao cabeçalho no celular (primário de 44 px), além da barra do compositor.
   - C. O `ellipsis-vertical` abre direto a folha de detalhes, sem menu. A folha tem Transferir, Encerrar, "Não fecha sozinho" e "Silenciar alarme".
6. **Voltar do sistema.** A especificação pede: "o voltar fecha a folha antes de sair da conversa". Hoje o voltar sai do Inbox, porque o ticket aberto não fica no histórico. Muda a tarefa 30.
   - A. A folha e a conversa entram no histórico do navegador: o voltar fecha a folha, depois a conversa (volta à Fila) e só então sai. Só abaixo de `lg`. **Recomendado:** é o que o celular espera.
   - B. Só a folha entra no histórico; com a conversa aberta, o voltar sai do Inbox, como hoje.
   - C. Não mexer no histórico; ficam o botão Voltar da tela e o Esc. A tarefa 30 sai.
7. **Enter no celular.** No teclado do celular não há Shift: hoje o Enter sempre envia, e não dá para quebrar a linha. A dica "Enter envia · Shift+Enter…" aparece cortada. Muda a tarefa 36.
   - A. No toque (`hover: none`), o Enter quebra a linha e o envio é pelo botão redondo; a dica some. **Recomendado:** é o padrão do WhatsApp, que o cliente final usa.
   - B. O Enter continua enviando, e a dica só some.
8. **Linha única do compositor.** A especificação diz "anexar, texto, respostas rápidas e microfone". Não diz onde ficam o emoji, o segmentado Mensagem/Nota privada e o Mencionar (este só em nota, decisão da Fase 2). Muda a tarefa 36.
   - A. O emoji sai no toque, porque o teclado do celular já tem. O segmentado fica numa linha acima, com 40 px. O Mencionar fica na linha única, só em nota, no lugar do anexar (que não existe em nota). **Recomendado.**
   - B. O emoji fica, e a linha tem 5 alvos de 44 px, com um campo mais estreito.
   - C. O segmentado vai para dentro do menu "+" do compositor.
9. **Folha entre 640 e 1023 px.** "Conteúdo mais largo" não diz a largura da folha. Muda as tarefas 27 e 28.
   - A. Largura total, como no celular.
   - B. No máximo 640 px, centrada embaixo. **Recomendado:** a 768 px, uma folha de largura total estica campos e cartões demais.
   - C. Modal central, como no desktop.

#### Decisões do dono (11/12)
1. Barra inferior substitui a gaveta no celular.
2. "Mais": itens da especificação por papel + Aparência + Sair.
3. Selo da Fila na barra inferior: só o vermelho de estourados, o mesmo número do menu lateral e da faixa (sem silenciados).
4. Dentro da conversa somem as barras do app; o cabeçalho da conversa é o topo.
5. Cabeçalho da conversa no celular segue a Fase 2 (sem Assumir no topo; Encerrar primário só para a dona; menu ⋮ com Detalhes, Transferir, Encerrar, Não fecha sozinho e Silenciar alarme; folha de detalhes com Transferir e Encerrar de 48 px).
6. Voltar do sistema: fecha a folha → sai da conversa para a Fila → sai do app.
7. No toque, Enter quebra a linha e o envio é pelo botão; no desktop nada muda.
8. Compositor no toque sem emoji; Mensagem/Nota privada numa linha acima (40 px); Mencionar no lugar do anexo em nota.
9. Folhas entre 640 e 1023 px: no máximo 640 px, centradas embaixo.
Sequência (11/12): Fases 3 e 4 seguidas; PR única depois da Fase 4.

#### Decisões técnicas do orquestrador (Fase 3, sobre `testes-fase3.md`)
- Etiquetas no card: continuam 2 + "+N" (decidido no Checkpoint E); o "6" do plano da T33 está superado.
- Selo da barra inferior: o mesmo número do menu lateral (SidebarState/slaBreachedFor, sem silenciados). O resumo "fora do SLA" da Fila continua contando silenciados — diferença intencional.
- Telefone continua no bloco Contato (decisão da Fase 2, Tarefa 25); a T35 não o move.
- O "Mais" sai de um método em Navigation, testado por estado por papel.
- Foco ao fechar a folha (T28/T35): teste JS só se a lógica ficar em JS.
- T36: os nomes acessíveis "Enviar" e "Gravar áudio" continuam.
- SidebarTest: escopar o helper linksTo a ui-sidebar.
- T37 também dá nome acessível "Fechar" ao X do toast do Flux (texto fixo no componente; resolver no JS do toast ou com o menor ajuste possível).
- T34 cobre também o cabeçalho da conversa do Histórico a 390 (mesmo componente de linha).
- Para a Fase 4 (vistos no Checkpoint K/L a 390): alvos < 44 px no toque em Contatos (botão do nome 36/32 px), abas de Configuração (40), seletor de período de Relatórios (40), abas de Auditoria (38), "Ativar em…" da Automação (24); rótulos sobrepostos em Relatórios › Desempenho por atendente.
- Abas da Fila (segmentado do Flux) ficam com 40 px dentro do trilho de 44 — exceção aceita (T26).
