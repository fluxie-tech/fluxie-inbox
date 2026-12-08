---
name: Fluxie Inbox
description: Central de atendimento por WhatsApp para o expediente inteiro; neutra, densa e com cor só para estado.
colors:
  ink: "#18181b"
  ink-2: "#52525b"
  ink-3: "#71717a"
  line: "#e4e4e7"
  canvas: "#fafafa"
  surface: "#ffffff"
  muted: "#f4f4f5"
  accent: "#27272a"
  accent-foreground: "#ffffff"
  accent-soft: "#e4e4e7"
  bubble-out: "#e4e4e7"
  warn: "#92400e"
  warn-soft: "#fffbeb"
  warn-line: "#fcd34d"
  danger: "#b42318"
  ok: "#166534"
  bot: "#4338ca"
  read: "#0369a1"
  ink-dark: "#fafafa"
  ink-2-dark: "#d4d4d8"
  ink-3-dark: "#a1a1aa"
  line-dark: "#3f3f46"
  canvas-dark: "#18181b"
  surface-dark: "#27272a"
  muted-dark: "#303036"
  accent-dark: "#ffffff"
  accent-foreground-dark: "#27272a"
  accent-soft-dark: "#3f3f46"
  bubble-out-dark: "#52525b"
  warn-dark: "#fbbf24"
  warn-soft-dark: "#3b2f0d"
  warn-line-dark: "#78561a"
  danger-dark: "#f87171"
  ok-dark: "#4ade80"
  bot-dark: "#a5b4fc"
  read-dark: "#7dd3fc"
typography:
  headline:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 500
    lineHeight: "2rem"
  title-lg:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 600
    lineHeight: "1.5rem"
  title:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 600
    lineHeight: "1.25rem"
  body:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: "1.25rem"
  button:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 500
    lineHeight: "1.25rem"
  label:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 500
    lineHeight: "1rem"
  numeric:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 500
    lineHeight: "2rem"
  numeric-inline:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 400
    lineHeight: "1rem"
  code:
    fontFamily: "JetBrains Mono, ui-monospace, monospace"
    fontSize: "0.75rem"
    fontWeight: 400
    lineHeight: "1rem"
rounded:
  sm: "4px"
  md: "6px"
  lg: "8px"
  xl: "12px"
  full: "9999px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "12px"
  lg: "16px"
  xl: "24px"
  2xl: "32px"
components:
  button-primary:
    backgroundColor: "{colors.accent}"
    textColor: "{colors.accent-foreground}"
    typography: "{typography.button}"
    rounded: "{rounded.md}"
    height: "32px"
    padding: "0 12px"
  button-subtle:
    textColor: "{colors.ink-2}"
    typography: "{typography.button}"
    rounded: "{rounded.md}"
    height: "32px"
    padding: "0 12px"
  button-danger:
    backgroundColor: "#dc2626"
    textColor: "#ffffff"
    typography: "{typography.button}"
    rounded: "{rounded.md}"
    height: "32px"
    padding: "0 12px"
  input:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.lg}"
    height: "40px"
  input-sm:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    height: "32px"
  panel:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    typography: "{typography.title-lg}"
    rounded: "{rounded.xl}"
  stat:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    typography: "{typography.numeric}"
    rounded: "{rounded.xl}"
    padding: "16px"
  status-badge:
    typography: "{typography.label}"
    rounded: "{rounded.full}"
    padding: "2px 8px"
  tag-chip-contact:
    typography: "{typography.label}"
    rounded: "{rounded.sm}"
    padding: "2px 8px"
  tag-chip-conversation:
    typography: "{typography.label}"
    rounded: "{rounded.full}"
    padding: "2px 8px"
  unread-badge:
    backgroundColor: "{colors.accent}"
    textColor: "{colors.accent-foreground}"
    typography: "{typography.numeric-inline}"
    rounded: "{rounded.full}"
    padding: "0 6px"
  bubble-customer:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.xl}"
    padding: "8px 12px"
  bubble-team:
    backgroundColor: "{colors.bubble-out}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.xl}"
    padding: "8px 12px"
  note:
    backgroundColor: "{colors.warn-soft}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.xl}"
    padding: "8px 12px"
---

# Design System: Fluxie Inbox

## Overview

**Creative North Star: "A Mesa de Turno"**

Uma bancada de trabalho para o expediente inteiro. O atendente passa oito horas aqui, então a superfície é neutra e densa e
não chama atenção para si: tudo é zinco, do grafite ao branco, e a marca é o próprio neutro (grafite no tema claro, branco no
escuro). Nada pede atenção até algo precisar dela. Quando precisa, a cor aparece como sinal de estado (verde, âmbar, vermelho,
índigo da Automação) e sempre acompanhada de texto.

A densidade é de ferramenta, não de vitrine: texto de corpo em 14 px, metadados em 12 px, botões de 32 px, colunas fixas na
caixa de entrada. Números (contadores, hora, data, telefone, valores de relatório) ficam em Inter com `tabular-nums`;
JetBrains Mono é só para código (protocolo, versão, sessão, URL, identificador técnico, nome de arquivo) e para o rótulo de
autor das bolhas. A profundidade vem de tom e borda, não de sombra; o que flutua ganha sombra.

Os componentes são discretos e firmes: pouco peso em repouso, resposta clara ao foco e ao clique, uma ação primária por
contexto. O sistema é Flux 2 (versão grátis) sobre Tailwind 4; componente próprio só quando o Flux grátis não tem. Há tema claro
e escuro, escolhidos pela pessoa (Claro, Escuro, Sistema); todo token tem par nos dois, e os pares de texto têm contraste medido
em teste (`tests/Unit/ThemeTokensTest.php`). O movimento é curto e funcional: 200 ms com `cubic-bezier(0.22, 1, 0.36, 1)`, e
com `prefers-reduced-motion: reduce` toda animação e transição cai para 0,01 ms.
A fila e a conversa só se movem quando chega mensagem (View Transitions do Livewire; `skipTransition()` em toda outra requisição):
o card que recebe mensagem desliza para o novo lugar e a bolha nova sobe 8 px com opacidade de 0 a 1, em 200 ms. Cada lista
rolável é um grupo contido (`view-transition-group: contain`, `overflow: clip`), a raiz fica sem nome e sem clique.
A resposta do próprio atendente também anima: bolha nova é bolha nova, de quem for.
Nota interna nova de colega (não a própria, não as que já estavam na tela) chega com o fundo âmbar saindo da cor da borda em 1,2 s
(`data-new-note`), sem som; reduced-motion a reduz a 0,01 ms.
A conversa do Inbox é feita de páginas, cada uma um componente com o seu intervalo `[de, até)` de mensagens (e as notas desse intervalo): abre com as 50 mensagens mais recentes, a mais nova em uma página viva com cerca de 15 (a viva só passa de 30 antes de selar) e o resto numa página selada; "Ver anteriores" no topo acrescenta uma página de mais 50 (sem animação; a ancoragem de rolagem do contêiner fica desligada só durante a carga, e a página antiga remonta na mesma resposta, já com o separador de dia, e a vista fica onde estava: na primeira página só desce o separador de dia, uns 19 px, pelo mouse e pelo teclado; o bloco do botão fica fora da ancoragem e o JS repõe o `scrollTop`) e some quando não há mais. O casco da conversa guarda só a lista de páginas e a mais antiga mostrada (`sent_at` e id), então mensagem nova só soma e a mais antiga não sai; ele só se redesenha quando a lista muda (a conversa vazia que ganha a primeira mensagem ou nota, uma página nova) e, nos demais eventos, só avisa a página que mudou (a dona da mensagem, da reação ou da edição; a dona da nota e a seguinte; todas quando muda o `reply` ou o dia, ou o WebSocket volta), que relê o próprio intervalo; o mesmo evento repetido não avisa de novo. A viva ouve o `message.created` do ticket direto do Echo (o casco não a avisa nele, só sela e cuida das outras páginas), para a mensagem nova chegar no mesmo POST do casco em vez de esperar a segunda requisição; as seladas não ouvem o Echo. Se o ticket some ou o usuário perde o acesso, o casco esvazia e as páginas se redesenham vazias. Mensagem que chega com horário antes da viva reconstrói as páginas (mesmas fronteiras, ids novos) e a viva que passa de 30 sela uma vez. Só a viva anima a bolha nova e leva a âncora do envio; ao selar, a viva nova monta sabendo o maior id que o casco tinha antes do evento, então a mensagem que selou também anima. A página mais antiga carregada nem consulta o lead. Os menus da conversa (ações, barra de reação, flutuantes) são do casco e existem sempre no Inbox. A citação ganha âncora sempre que a mensagem original existe no ticket; o salto só acontece quando a página dela está carregada (`quote-jump.js` ignora âncora sem elemento). O teto é 1.000 mensagens, e no teto o botão dá lugar ao aviso de abrir o Histórico depois de encerrar. As notas acompanham o intervalo de cada página, não têm teto e, sem anteriores, vêm todas.

Anti-referências confirmadas: o SaaS colorido de CRM (gradientes, ilustrações, cards coloridos, cor de marca forte) e a cara de
terminal (monoespaçada como estilo, caixa-alta espalhada).

**Key Characteristics:**
- Neutro zinco do começo ao fim; a marca não tem matiz.
- Cor só para estado, sempre com texto.
- Densidade de ferramenta: 14 px de corpo, 12 px de metadado, 32 px de botão.
- Inter para ler e para contar (`tabular-nums`); JetBrains Mono só para código.
- Plano por tom e borda; sombra no que flutua.
- Dois temas com contraste medido em teste.

## Colors

Uma escala zinco completa para estrutura e texto, mais cinco cores de estado que só aparecem quando há algo a dizer.

### Primary
- **Grafite de Marca** (`accent`; branco no escuro): botão primário, selo de não lidas, borda do bloco selecionado no editor.
  É a marca, e a marca é neutra. `accent-content` (mesmo valor) é o texto e o anel de foco de marca.
- **Zinco Suave** (`accent-soft`): fundo do selo `accent`.
- **Bolha da equipe** (`bubble-out`; zinc-200 no claro, zinc-600 no escuro): fundo da bolha da equipe, token próprio para o escuro
  não depender do `accent-soft`. A mensagem "nossa" é um neutro mais escuro que o fundo, nunca uma cor.

### Tertiary
Cores de estado:
- **Âmbar de Nota** (`warn`, `warn-soft`, `warn-line`): SLA perto de estourar, o ponto de "Reconectando ao servidor…" na linha de avisos e nota interna.
- **Vermelho de Atraso** (`danger`): SLA estourado, erro, ação destrutiva, bloco inválido no editor.
- **Verde de Pronto** (`ok`): conectado, concluído, bloco ativo na simulação.
- **Índigo da Automação** (`bot`): tudo que a Automação disse ou fez (bolha com 15 % de índigo sobre `canvas`, rótulo, selo).
- **Céu de Lida** (`read`): só o tique de "Lida", como no WhatsApp.

### Neutral
- **Tinta** (`ink`): texto principal, títulos, nome do contato.
- **Tinta Média** (`ink-2`): texto secundário, prévia da mensagem, subtítulos.
- **Tinta Clara** (`ink-3`): metadado, hora, rótulo de campo, título de grupo do menu. Passa 4,5:1 sobre `canvas` e `surface`.
- **Linha** (`line`): toda borda de 1 px e divisória.
- **Bancada** (`canvas`): fundo do menu lateral, cabeçalho dos blocos do editor, fundo de selo neutro e do chip de setor.
- **Folha** (`surface`): fundo das colunas de trabalho, painéis, cards, campos e bolha do cliente.
- **Recuo** (`muted`): fundo discreto que precisa aparecer sobre `surface` (ícone do estado vazio, linha em destaque).

Etiquetas têm paleta própria de 11 tons (azul, céu, anil, violeta, lilás, fúcsia, rosa, turquesa, ciano, ardósia, pedra) em
`resources/css/app.css` (`.tag-<tom>`), cada um com fundo, texto e contorno nos dois temas. É a única cor livre do sistema e é
escolha do usuário, não do design. O editor de Automação tem cores de categoria de bloco (`--flow-cat-*`) que aparecem só no
ícone do bloco.

### Named Rules
**The Color Is Signal Rule.** Verde, âmbar, vermelho, índigo e céu marcam estado; nunca enfeitam, nunca viram destaque de marca.
Se a cor não muda o que a pessoa vai fazer, não entra.

**The Red Means Late Rule.** Vermelho é só SLA estourado, erro e ação destrutiva. O botão `danger` não serve de "chamar atenção".

**The Amber Is Private Rule.** Âmbar é nota interna, aviso e SLA perto de estourar. Nenhuma bolha de mensagem é âmbar.

**The Never Only Color Rule.** Todo estado tem texto (ou `sr-only`); o ponto colorido é decorativo.

## Typography

**Body Font:** Inter (400, 500, 600), com `ui-sans-serif, system-ui, sans-serif`
**Code Font:** JetBrains Mono (400, 500), com `ui-monospace, monospace`

**Character:** Inter neutra e legível em tamanho pequeno carrega todo o texto e todos os números (com `tabular-nums` para
alinhar em coluna, variantes `cv05` e `cv08` ligadas no corpo); JetBrains Mono aparece só onde o conteúdo é código.

### Hierarchy
- **Headline** (500, 24 px, 32 px): título da página no cabeçalho (`flux:heading size="xl"`), um por tela.
- **Title large** (600, 16 px, 24 px): título de painel (`x-panel`) e nome do contato no topo da conversa.
- **Title** (600, 14 px, 20 px): nome do contato no card, título de estado vazio.
- **Body** (400, 14 px, 20 px): mensagens, campos, texto de painel.
- **Button** (500, 14 px, 20 px): texto dos botões do Flux.
- **Label** (400–500, 12 px, 16 px): metadado, hora, prévia, selos, chips, abas da fila, legendas. É o tamanho mais usado do
  sistema e o piso: nada abaixo de 12 px.
- **Numeric** (Inter 500, 24 px, `tabular-nums`): valor de resumo nos relatórios. **Numeric inline** (Inter 400, 12–14 px,
  `tabular-nums`): contadores das abas, selo de não lidas, hora, data, telefone, valores das tabelas de relatório e auditoria.
- **Code** (JetBrains Mono 400, 12 px, 16 px; `typography.code`): protocolo, versão, sessão, URL, identificador técnico, nome
  de arquivo, atalho de teclado ("Ctrl K") e o rótulo de autor ou estado da bolha.

### Named Rules
**The Mono Is Code Rule.** JetBrains Mono é só para código: protocolo, versão, sessão, URL do webhook, identificador técnico e
nome de arquivo. Hora, data, telefone, contadores e valores de tabela ou card usam Inter com `tabular-nums`. O único rótulo
em mono é o de autor ou estado da bolha, em caixa-alta e 12 px ("Automação · resposta automática", nota interna, enviada pelo
celular, falha no envio). Nunca para texto corrido, nunca como estilo.

**The Quiet Caps Rule.** Caixa-alta em Inter, 12 px e espaçada fica para títulos de seção técnica (seções do simulador da
Automação, título de `x-disclosure`). Não se espalha para títulos de página nem de painel.

**The Twelve Floor Rule.** 12 px é o menor texto do sistema. `text-[10px]` e `text-[11px]` foram removidos pela auditoria e não
voltam.

## Layout

Aplicação de desktop, conferida em 720p, 1080p e 2K. Abaixo de `lg` (1024 px) o menu lateral vira cabeçalho com gaveta; o celular
não é alvo.

- **Moldura:** menu lateral fixo e recolhível (Flux sidebar, fundo `canvas`, borda à direita) e a área principal em `surface`.
  Busca global no menu com atalho Ctrl K.
- **Caixa de entrada:** grade de colunas fixas que ocupa a altura da janela (`100dvh`). A fila acompanha a tela, de 320 a 420 px
  (`clamp(320px,22vw,420px)`) a partir de `lg`, e a conversa é flexível. Em `2xl` (1536 px): conversa e painel de detalhes de
  320 px (largura ajustável pela variável `--details-w`). O Histórico usa a mesma grade. Cada coluna rola por conta própria.
  O conteúdo da conversa (transcrição e composer) ocupa a largura da área da conversa, sem limite de 860 px, e acompanha a tela
  (estica em 1080p/2K, encolhe em 720p); o cabeçalho e as faixas também ocupam a largura toda e a barra de rolagem fica na borda da área.
  Painel de detalhes, em ordem de uso: Etiquetas, Observações, Atendimentos anteriores, Contato e Ticket. O Ticket é uma linha
  (protocolo em mono e "aberto dd/mm HH:mm"); canal, setor e responsável ficam só no cabeçalho.
- **Fila e conversa, dois componentes:** a Fila é o `App\Livewire\Inbox\Queue` (`livewire/inbox/queue.blade.php`), filha do `Inbox` com `wire:key="queue"`. Ela guarda o estado da lista: `tab` e `tagId` na URL, `search` fora da URL, ordenação e densidade. Sem ticket aberto, o `Inbox` mostra só a conversa e o resumo do dia. O destaque do card aberto é do navegador, não do servidor: a store Alpine `openTicket` e o `aria-current` no card; o clique marca na hora (otimista) e, se a abertura falha (403 ou 404), o hook `commit.fail` devolve o destaque ao ticket que segue aberto.
  A Fila redesenha em `ticket.updated` de ticket que ela desenhou, que o usuário vê (aberto e visível a ele) ou de qualquer um com filtro ativo (aba diferente de Todos, etiqueta ou busca) ou na aba Encerrados (os `#[Locked] $drawnIds` e `$unreadIds` guardam o que o último desenho mostrou; sem payload válido, redesenha), `ticket.seen` só de cartão desenhado com não lidas (o visto do responsável zera as não lidas; vai só ao canal `inbox`, e só a Fila o ouve; responder pelo painel grava o visto antes do `message.created`, que já redesenha a Fila), `message.created` de saída (na hora, e o `ticket.updated` do `OutboundStatus::sent` a redesenha de novo quando zera a espera e o SLA, porque o cliente esperava resposta, e é pulado pelo digest quando nada visível muda), `.tags.changed` (e `tags-changed` do painel), `.channel.status`, `contact-saved`, `realtime-reconnected`, mudança de densidade, `contact.updated` do contato de um card e troca de aba, etiqueta ou busca. O `Inbox` redesenha em `ticket.updated` só do ticket aberto (de qualquer um quando nenhum está aberto, por causa do resumo), `contact.updated` só do contato do ticket aberto, `.channel.status`, `contact-saved`, `realtime-reconnected` e `tags-changed`; ele não ouve `message.created`. A conversa aberta (`Transcript`: `message.created`, `message.status`, `ticket.updated`; o casco avisa só a página que mudou, a viva ouve o `message.created` sozinha, e só redesenha quando as páginas mudam) e as etiquetas do painel (`TicketTags`: `ticket.updated`) ouvem só o canal privado do próprio ticket (`private-ticket.{id}`, a mesma autorização da presença), não o da empresa; `message.status` sai só nesse canal, e `ticket.updated` sai em `inbox` e no do ticket (não mais no `users.N`; `message.created` segue nos três, e o som do responsável vem do `users.N`). O `ticket.updated` leva o `contact_id`: a ficha do contato (`ContactCard`) ignora, sem consultar o banco, o evento de outro contato; o `tags.changed` das etiquetas e a ficha do contato (`ContactCard`) seguem no canal `inbox`. O `message.created` de entrada não redesenha a Fila: só marca o ticket em `#[Locked] $arriving` (no máximo 10), e o `ticket.updated` que o `AnnounceInbound` despacha em seguida redesenha e anima. Por mensagem do cliente é um redesenho: o cartão da conversa aberta pelo responsável (ou de qualquer um, sem responsável) sai sem selo, porque o visto zera o selo em instantes e desenhá-lo custaria um segundo redesenho no `ticket.seen`; quem só espia vê o número real, e o visto do responsável que vem depois redesenha de novo (dois). Com a aba do navegador em segundo plano o visto só é gravado quando a aba volta, mas a Fila já desenha o cartão aberto sem o selo; em outra aba ou aparelho do mesmo usuário o número aparece. O visto também é gravado no `ticket.updated` com a conversa aberta e a aba visível, o que cobre a troca de responsável (assumir, transferir, soltar): a Fila já desenhou o cartão sem selo e o banco acompanha. O "digitando…" do cliente é lido do Redis em todo render da Fila; o `queuePresence` observa o atributo `data-client-presence` e semeia de novo a cada mudança, e o `seed` só põe o id que a store ainda não tem (o que o Reverb já trouxe vale mais), então um cartão que entra num redesenho com o cliente digitando já o mostra; e não repõe o id que parou há menos de um TTL (`stoppedAt`, gravado pelo `set` sem rótulo, o "parou" de verdade; TTL vencido só apaga, e não bloqueia o seed), para um redesenho atrasado não trazer de volta o "digitando…" que já parou. Histórico, medido em 07/12 (2ª leva, 1080p, CPU 6x) antes desta regra (a Tarefa 2B): em 3 de 8 mensagens a Fila redesenhou duas vezes, sempre pelo `ticket.seen` que vinha ~4,5 s depois; a regra foi aprovada pelo advisor no lugar do dono e hoje o redesenho é um só por mensagem do cliente. Uma ação na conversa (clicar num card, enviar, Transferir) não leva o HTML da Fila na resposta: com 205 tickets, clicar num card passou de 1.095 KB para 115 KB e abrir Transferir de 1.082 KB para 94 KB. O selo de não lidas some no clique, no navegador (`data-seen-on-open` no cartão e `data-read` posto por `openTicket.open`; o próximo redesenho da Fila apaga o atributo), e o `ticket.seen` não volta à aba que abriu (`dontBroadcastToCurrentUser`); nas outras abas e aparelhos ele some pelo eco (o `ticket.seen` ou o `message.created` que a ação dispara), não pela resposta da ação. O `.tags.changed` na Fila passa pelo digest (só redesenha se algo visível mudou, depois de esquecer a etiqueta do filtro apagada), e o `TicketTags` pula o redesenho quando nada visível mudou (assinatura `#[Locked]`). A busca da Fila e a da Nova conversa têm teto de 100 caracteres, no servidor e no `maxlength` do campo. Antes de redesenhar por `ticket.updated` (com `ticket_id`), `ticket.seen` com selo ou `refresh()`, a Fila compara um digest (`QueueDigest`, em `#[Locked] $digest`) dos dados visíveis (cartões, contagens das abas, etiquetas, densidade, ordem, aba, busca) com o do último desenho e pula Blade e rede quando nada visível mudou (uma nota, o `ticket.updated` que repete o `message.created` de saída, uma etiqueta já desenhada); a leitura é a mesma que o `render()` usa na requisição. A presença do cliente fica fora do digest, porque vive no navegador; a aba Encerrados sempre redesenha. A animação (`message.created`) não força o redesenho: com os dados iguais a Fila pula, porque nada visível se moveu. Assumir um ticket fora da seção atual faz a Fila rolar até o card depois de ele mudar de seção (`queue-reveal`, depois `queue-revealed`).
  A tela da conversa é um esqueleto (`inbox.blade.php`) mais `partials/{header,transfer,close,composer,summary}`, cada uma com o contrato de variáveis no comentário da primeira linha. Armadilha: não escrever `@php` dentro de comentário Blade, porque o Blade extrai o `@php` antes de tirar o comentário.
- **Cabeçalho da conversa:** o Inbox e o Histórico usam o mesmo componente (`x-conversation-header-line`): nome em 16 px semibold,
  selos de setor e responsável e a linha protocolo (mono) · telefone · canal. O canal só aparece com 2 ou mais canais ativos e sai
  da vista em coluna estreita; ali protocolo e telefone descem de linha inteiros e o canal é cortado com reticências ou sai da
  vista. O rótulo de SLA é só do Inbox.
  Ticket marcado como "Não fecha sozinho" mostra, logo após o selo de status, um cadeado discreto (`lock-closed` micro, `text-ink-3`,
  com `title` e `aria-label`, sem texto visível); sem a marca, nada aparece. Com o alarme do SLA silenciado, o card mostra ao lado do
  cadeado um `bell-slash` micro (`text-ink-3`, `title`/`aria-label` "Alarme do SLA silenciado", Compacto e Confortável). No menu ⋯ do
  cabeçalho, o item "Silenciar alarme do SLA" (`bell-slash`, `check` à direita quando silenciado) aparece para quem pode encerrar
  quando o SLA estourou ou já está silenciado, mesmo com o encerramento automático desligado (o menu existe se houver ao menos um item).
  O botão "Encerrar" é o último do cabeçalho, afastado das outras ações, e é o único cheio (`variant="primary"`, cor da marca:
  escuro no tema claro e claro no escuro): é a ação que se procura de relance.
  Presença da equipe (conversa aberta, não encerrada): antes das ações do cabeçalho, as iniciais dos colegas que estão vendo a
  conversa, em círculos de 24 px sobrepostos (`bg-accent-soft`, 12 px semibold, `title` com o nome completo), até 3 e "+N" ao lado;
  sem ninguém, nada aparece; um texto só para leitor de tela lista os nomes. Acima do campo de resposta, uma linha de 12 px
  `text-ink-2` ("Maria está digitando…" ou "está gravando áudio…", `aria-live="polite"`) enquanto um colega digita; nota interna não
  gera o aviso e a linha some sozinha em 8 s sem sinal. As regiões vivas (`role="status" aria-live="polite"`) dos presentes,
  deste aviso e do "digitando…" do cliente ficam sempre no DOM, com o `x-show` num filho: o leitor de tela só anuncia o texto que
  muda numa região que já existia. O SLA do cabeçalho segue o mesmo padrão, com chave por conversa, para trocar de conversa não
  virar anúncio. Estado em `resources/js/ticket-presence.js` (store `ticketPresence`).
  Transferir: a lista de pessoas marca com " · online" no fim do texto da opção quem está no canal `team` (`<option>` nativo não
  aceita cor nem ícone; store `teamPresence` em `resources/js/team-presence.js`).
  Confirmação no envio: se um colega do painel ou o celular respondeu ao cliente depois de o atendente começar a escrever (ou gravar), o
  envio não sai e abre o diálogo único de confirmação do app (`confirm-dialog`, mesmo visual das ações destrutivas, tom primário) com
  o título "Maria respondeu enquanto você escrevia. Enviar mesmo assim?" (ou "Chegou uma resposta pelo celular…"), botões Cancelar e
  Enviar, sem `confirm()` do navegador e sem atalho de teclado. "Cancelar" fecha e o texto (ou a gravação) continua onde estava;
  "Enviar" manda do mesmo jeito. Respostas do próprio usuário, do bot e do encerramento automático não perguntam.
  Foco no campo: ao abrir uma conversa pela lista o campo de resposta já recebe o foco, desde que não haja foco num campo de texto fora do compositor (busca da Fila, ficha, nota); o card da Fila focado pelo clique não impede; só na primeira vez que aquele ticket é aberto (o campo recriado em tempo real, quando um colega assume ou devolve, não rouba o foco); sem campo (leitura, "Assuma o ticket para responder") nada é focado. "Responder" numa bolha também devolve o foco ao campo, com a barra "Respondendo a…" já desenhada.
  Envio repetido: cada envio do campo de resposta leva um código; se a resposta do servidor se perde depois de a mensagem sair e o
  atendente manda de novo o mesmo texto e anexos, nada sai em dobro: o campo é limpo e a faixa de aviso mostra "Essa mensagem já tinha saído.".
  Assumir ao responder: em conversa sem responsável que o usuário pode assumir, o campo de resposta aparece (e o Assumir some do
  rodapé) quando a presença é conhecida e nenhum colega está nela; com colega, ou enquanto a presença é desconhecida, o rodapé mostra
  "Assuma o ticket para responder." com o botão Assumir (o do cabeçalho segue) e, havendo colega, "Maria também está aqui" (primeiro
  nome, `text-ink-3`), alternados por `x-show` com `$store.ticketPresence.colleagueViewing(id)`, sem atalho de teclado. Se um colega aparece
  quando já há texto ou anexo no campo, o campo não some (perder o foco no meio da digitação é pior): fica, com "Maria também está aqui"
  acima dele; a regra do servidor e a corrida do assumir seguem protegendo. Enviar texto,
  anexo ou voz nesse campo assume a conversa e envia, nesta ordem: validação (inclusive limite com assinatura, arquivo e teto de envios), pergunta de resposta concorrente, assumir, envio;
  quem ficou com a conversa antes recebe o aviso "Maria assumiu esta conversa antes de você." e o rascunho e os anexos ficam como estavam; a gravação fica na prévia quando o envio é recusado (arquivo inválido ou teto de envios); quando alguém assume a conversa, inclusive um colega mais rápido na hora do envio ou o próprio atendente pelo cabeçalho, o campo é trocado e a gravação some. O botão Assumir numa tela velha avisa o que houve: "Este ticket já foi encerrado por outra pessoa." se o ticket já encerrou,
  "Você já assumiu esta conversa." se o responsável é quem clicou (a mesma pessoa em outra aba), ou o aviso de quem ficou com a conversa. Quem só pode assumir não gera "digitando…" nem "gravando áudio…". Pendente (triagem do bot) segue sem campo.
- **Páginas de configuração e listas:** cabeçalho de página (`x-page-header`: título, subtítulo, ações à direita, abas assentadas
  na borda de baixo) e conteúdo centralizado com `max-w-4xl`. A barra de rolagem tem espaço reservado (`scrollbar-gutter: stable`)
  para o bloco centralizado não pular entre páginas.
  A partir de `2xl`, as páginas com vários painéis independentes (Sistema, Horário e SLA, Meus alertas, Segurança,
  Backup, Canais e
  Relatórios) põem os painéis numa grade de duas colunas (`grid gap-5 2xl:grid-cols-2 2xl:items-start`; nos Relatórios, Volume por
  setor e Desempenho por atendente) e as de formulário alargam a seção para `max-w-7xl` (`x-settings-page
  width="split"`). Painel de
  tabela, lista longa ou formulário de campos lado a lado ocupa as duas colunas (`2xl:col-span-2`). Abaixo de `2xl` nada muda de
  lugar: toda classe da grade leva o prefixo `2xl:`. Páginas de um painel só continuam numa coluna. Backup e Canais seguem sem
  limite de largura (`width="wide"`) e só ganham a grade.
- **Editor de Automação:** tela cheia, canvas com grade de pontos de 24 px, minimapa só a partir de 1100 px.
- **Ritmo:** escala de 4 px. Os passos reais: 4, 8, 12, 16, 24, 32 px. Cabeçalho de painel com 16 × 14 px; card de resumo com
  16 px; estado vazio com 32 px (24 × 16 px na versão compacta).

## Elevation & Depth

Plano por padrão, sem dogma. A profundidade vem de três tons (`canvas` atrás, `surface` à frente, `muted` recuado) e da borda de
1 px em `line`. Sombra aparece no que flutua sobre o resto: menus, popovers, modais (as do Flux) e os blocos do editor, que se
arrastam sobre o canvas.

### Shadow Vocabulary
- **Bloco do editor** (`box-shadow: 0 1px 3px rgb(0 0 0 / 0.12)`): bloco em repouso no canvas.
- **Anel de estado do bloco** (`box-shadow: 0 0 0 3px color-mix(in srgb, <estado> 40%, transparent)`): selecionado (`accent`),
  inválido (`danger`, 30 %), ativo na simulação (`ok`, 4 px, 35 %).
- **Flutuantes do Flux** (`shadow-xs` a `shadow-xl` do Tailwind): botões `outline`, campos, menus, dropdowns e modais, como o Flux
  entrega.

## Shapes

Cantos suaves e consistentes por tamanho do objeto: quanto maior o contêiner, maior o raio.

- **4 px:** chip de etiqueta do contato, chip de setor no card da fila.
- **6 px:** botões no tamanho padrão de tela (`sm`, 32 px) e `xs` (24 px); campos `sm` em linhas densas.
- **8 px:** campos no tamanho padrão do Flux (40 px) e botões no tamanho base (40 px, só formulário de página inteira, como o
  login); cabeçalho do bloco do editor.
- **10–12 px:** painéis, cards de resumo, bolhas de mensagem, nota interna, bloco do editor (10 px).
- **Redondo:** selo de status, chip de etiqueta da conversa, avatar, selo de não lidas, ponto de SLA.

Borda é sempre 1 px em `line`, exceto o bloco do editor (1,5 px) e a bolha enviada pelo celular (tracejada em `ink-3`).

## Components

### Buttons
Só `flux:button`; regras completas em `docs/ui-botoes.md`.
- **Shape:** cantos de 6 px no tamanho de tela (32 px de altura); 8 px no tamanho base (40 px).
- **Primary:** fundo Grafite de Marca, texto branco (invertido no escuro). No máximo um por contexto.
- **Filled / Subtle / Ghost:** secundário com peso, secundário discreto (cancelar, filtros) e terciário sem borda.
- **Danger:** fundo vermelho com texto branco, só para destrutivo e SLA estourado. O vermelho do Flux sobe um degrau
  (`--color-red-500: #dc2626`, `--color-red-600: #b91c1c`) para passar AA.
- **Ícone sem texto:** sempre com `aria-label` e, quando couber, `tooltip`.
- **Carregando:** o spinner do próprio Flux; ações vizinhas em `flux:button.group`.

### Chips
- **Etiqueta do contato:** cheia, cantos de 4 px, fundo e texto do tom (`--tag-bg`, `--tag-fg`).
- **Etiqueta da conversa:** redonda, translúcida, contorno do tom a 50 % e fundo a 15 % (`--tag-line`).
- **Selo de status** (`x-status-badge`): redondo, 12 px, ponto colorido decorativo + texto. Fundos: `ok`, `danger` e `bot` a 10 %
  da própria cor; `warn` em `warn-soft`; `accent` em `accent-soft`; `neutral` em `canvas` com contorno `line`. O tom vem do enum
  (`tone()`), fonte única.

### Cards / Containers
- **Painel** (`x-panel`): cantos de 12 px, borda `line`, fundo `surface`, sem sombra. Faixa de cabeçalho com título 16 px/600,
  subtítulo 12 px em `ink-3` e ações à direita, separada por borda.
- **Resumo** (`x-stat`): mesmo contêiner, 16 px de respiro, rótulo 12 px e valor em Inter 24 px com `tabular-nums`
  (vermelho só quando o valor é atraso; em `ink-3`, `tone="muted"`, quando o número está desatualizado, como com o verificador de SLA parado).
- **Mapa de calor** (`x-heatmap`, Relatórios "Mensagens recebidas por hora"): grade de HTML e CSS, sem biblioteca; linhas seg a dom,
  colunas 7h a 20h e "fora"; células de 32 px de altura, cantos de 2 px, vão de 4 px. Intensidade = `ink` misturado ao transparente
  por `color-mix` (12 a 85 %, proporcional ao maior valor; zero fica em `muted`); traço de 2 px `ok` na base marca a hora inteira
  dentro de uma faixa de atendimento. Rótulos 12 px em `ink-3`; legenda abaixo; a grade (largura mínima das trilhas, cerca de 37 rem) rola na horizontal dentro do
  painel, e o desenho é `aria-hidden` com a tabela `sr-only` equivalente.
- **Tendência do SLA** (`x-trend-chart`, Relatórios "SLA cumprido por dia", só em 7 e 30 dias): linha `ink` de 2 px do % cumprido por dia de
  abertura (fuso de exibição), eixo de 100 % até um piso dinâmico (menor valor na dezena de baixo menos 10, no máximo 70, mínimo 0; marcas a cada 10) e faixa `ok` a 14 % da meta para cima com
  linha de 1 px. SVG só com a geometria (`preserveAspectRatio="none"`, `vector-effect="non-scaling-stroke"`, nenhum `<text>`); eixos,
  pontos (10 px) e rótulos ficam em HTML posicionado em %, texto 12 px; o último dia sempre tem rótulo. Dia abaixo da meta: ponto `danger`, e abaixo do gráfico a linha
  "Abaixo da meta: 27/10 (50%), ..." (ou "Todos os dias na meta ou acima."); dia sem resposta medida: sem ponto; sem nenhum dia medido, estado vazio. Desenho `aria-hidden`, tabela `sr-only` com "abaixo da meta". Em Hoje, o estado vazio manda escolher 7 ou 30 dias.
- **1ª resposta por atendente** (`x-agent-chart`, Relatórios "Desempenho por atendente", abaixo da tabela): uma trilha por atendente de 0 até o maior entre SLA x 1,5 e a maior mediana, em passos de 5 min;
  marca vertical `ok` (2 px) no SLA com o rótulo "SLA N min" no eixo, ponto `ink` de 10 px (centro preso dentro da trilha) na mediana, com o valor no formato da tabela ("4 min 12 s"; a comparação com o SLA é em segundos); o rótulo "SLA" encosta na ponta e esconde o número dela quando a marca fica a menos de 15 % (ou mais de 85 %) da trilha e linha de 2 px entre o ponto e a marca. Acima do SLA: ponto, linha e valor
  em `danger` com "acima do SLA" em texto (12 px) sob o valor; sem mediana: "—" e nenhum ponto. Desenho `aria-hidden`, tabela `sr-only` com "acima do SLA" ou "dentro do SLA". O "Volume por setor" (`x-bar-chart`) fica contido em `max-w-[560px]`.
- **Estado vazio** (`x-empty-state`): ícone num círculo `muted` de 44 px, título 14 px/600, descrição 12 px em `ink-3`, ação
  opcional.
- **Aviso de reinício** (`x-restart-overlay`, em todas as telas logadas): camada superior (popover manual, acima de diálogos) com
  véu `bg-black/40` e desfoque e, no centro, um cartão (cantos de 12 px, borda `line`, fundo `surface`, sombra `xl`, 14 px em
  `ink-2`) com um giro de 16 px (parado com movimento reduzido) e "Reiniciando o sistema. A página volta sozinha."; com o próprio
  navegador sem rede, "Sem conexão. A página volta sozinha.". Só aparece com a queda confirmada (o `/up` não responde): o resto da
  página fica inerte, uma região `sr-only` com `role="status"` anuncia o texto e, quando o `/up` volta, a página recarrega uma vez.
  Falha passageira (o `/up` responde) não mostra o aviso: um toast `warning` diz "A ação não terminou. Tente de novo.".

### Inputs / Fields
- **Style:** campos do Flux no tamanho padrão (40 px, cantos de 8 px, 14 px de texto), borda zinco com fundo `surface`. O tamanho
  `sm` (32 px, cantos de 6 px) fica para linhas densas e filtros.
- **Focus:** anel de 2 px na cor de marca com 2 px de afastamento sobre `surface`.
- **Error:** borda vermelha do Flux e mensagem abaixo do campo.

### Navigation
- **Menu lateral:** itens do Flux sidebar com ícone de 16 px, grupos com título em `ink-3` (o zinc-400 do Flux não passava
  contraste), Configuração separada no fim, recolhível para só ícones. Item ativo pelo estado do Flux.
  O selo vermelho de SLA estourado no item Fila conta o mesmo que a faixa (`breachedFor`): sem o silenciado e sem o pendente,
  e só o que o usuário recebe o alerta de SLA; some no refresh quando nada mais estoura.
- **Sino:** o aviso de som desligado mora nele: ícone `speaker-x-mark` de 12 px no canto do botão e, no rodapé do popover, a linha
  "Som desligado neste navegador" com "Ativar som". Mesma regra de antes (sem som ativo e sem lembrança, ou alerta crítico); não é
  faixa e não se dispensa.
  Um `role="status"` fora do botão anuncia o aviso ao leitor de tela quando o ícone aparece.
  O horário de cada alerta ("há 3 minutos") vem pronto do servidor e só muda quando o sino redesenha (novo alerta ou navegação).
- **Linha de avisos:** uma só faixa no topo (`surface`, borda de baixo `line`, texto `ink` de 12 px, cerca de 30 px), em vez de
  uma faixa colorida por aviso. Cada aviso é um ponto de 8 px (só ele leva a cor: `danger`, `warn`, `ok`) e o texto. Ordem:
  WhatsApp desconectado, sem conexão com o servidor (vermelhos, `role="alert"`), reconectando (âmbar), SLA estourado e "WhatsApp
  voltou" (`role="status"`). A conexão é âmbar nos primeiros 30 s e vermelha depois; som crítico e balão só no vermelho. Só a
  lista de canais encolhe (nome inteiro no `title`). Um ✕ dispensa todos os avisos à vista; sem nenhum à vista, a linha some.
  É o único aviso de WhatsApp desconectado: o menu lateral não repete, nem recolhido. A regra é canal a canal (canal ativo com
  queda confirmada).
- **Tela Equipe** (`/equipe`, supervisor e admin; item `users` no menu): uma linha por usuário ativo num painel `divide-y`:
  ponto de 8 px (`ok` cheio online, só borda `ink-3` offline) com o texto "online"/"offline" ao lado (leitor de tela lê o estado),
  nome, "em 2026-000010 (Contato)" com link `/inbox?ticket=ID` quando o usuário está vendo uma conversa Aguardando ou Em atendimento,
  "na Fila" quando online sem conversa, e à direita "N em atendimento" (do banco). Quem vê qual conversa vem de avisos no canal `team`
  (sem um canal por conversa); só Aguardando e Em atendimento entram na lista; a tela redesenha no máximo a cada 1,5 s por `ticket.updated`.
  Privacidade (decisão do dono, 05/12): todo usuário ativo recebe pelo canal `team` "usuário X vê o ticket N", só com o id; protocolo e nome só aparecem para quem já pode ver a conversa na Equipe.
- **Foco de teclado:** contorno de 2 px em `accent-content`, afastado 2 px, em todo elemento interativo.

### Conversa (signature)
A transcrição distingue quem falou pela forma e pelo tom, nunca por cor de marca. Toda bolha é cheia, de cantos de 8 px (`rounded-lg`),
sem borda e com uma sombra fina (`0 1px .5px rgb(0 0 0 / .13)`):
- **Fundo da conversa:** token `talk`, nas duas áreas que rolam a conversa (Inbox e Histórico): `muted` (`#f4f4f5`) no claro, para a bolha
  branca do cliente aparecer sem borda; no escuro, igual ao `canvas`. O texto secundário (`ink-2`) passa sobre ele nos dois temas.
- **Cliente:** bolha `surface` (no escuro `#27272a`), sem borda e sem nome: o cabeçalho já diz quem é.
- **Equipe:** bolha `bubble-out`, sem borda. Na primeira bolha do grupo leva o nome do atendente (12 px semibold `ink`; "Você" para o
  próprio usuário) dentro dela, no topo.
- **Automação:** bolha com 15 % de índigo sobre `canvas` e o rótulo "Automação · resposta automática" em JetBrains Mono 12 px,
  caixa-alta, índigo (`typography.code`).
- **Enviada pelo celular:** bolha `bubble-out` (o fundo da equipe) com borda tracejada em `ink-3` (3:1 sobre `bubble-out`, coberto pelo `ThemeTokensTest`), sempre de quatro cantos arredondados e sem cauda. O aviso
  "Enviada pelo celular" (ícone de celular de 14 px e 12 px `ink-2`) abre a bolha, sem caixa-alta nem mono.
- **Mensagem apagada:** ícone `no-symbol` de 16 px e o texto em 14 px `ink-2` itálico ("Mensagem apagada pelo cliente", "...pelo atendente"
  ou "...no celular"), sem caixa-alta nem mono.
- **Cauda:** só a primeira bolha de cada grupo, fora a tracejada, tem o canto de cima do lado do autor reto (`border-start-start-radius: 0` no cliente,
  `border-start-end-radius: 0` na equipe, com `.bubble--out`) e uma cauda curva: um pseudo-elemento da bolha (`.bubble--tail::before`), com
  máscara da mesma curva de 8 × 13 px na cor da bolha (`--bubble-bg`), por fora dela e espelhada na equipe.
  As seguintes ficam com os quatro cantos arredondados.
- **Reação:** pílula `surface` sem borda, com contorno de 2 px da cor do fundo da conversa (`talk`), presa à borda de baixo da bolha.
- **Menu e reação da bolha:** um botão de menu e um de reação por conversa, que seguem o mouse sobre a bolha (o menu no canto de
  cima, do lado do fim, com degradê da cor da bolha ou em círculo sobre mídia e citação; a reação ao lado da bolha, do lado de
  dentro da conversa). Cada bolha com menu tem um único botão nativo, invisível até ganhar foco e sempre visível no toque, que
  abre o menu com as reações; a rolagem esconde os flutuantes, e o flutuante de bolha meio escondida sob o cabeçalho ou o campo
  de resposta não aparece.
- **Nota interna:** card âmbar (`warn-soft`, borda `warn-line`), cantos de 12 px.
- **Listas do compositor** (`/` das respostas rápidas, `@` da menção e o quadro do botão de respostas rápidas): balões flutuantes por cima da
  conversa (`absolute bottom-full`, `shadow-lg`), altura máxima com rolagem por dentro; nunca empurram a barra de resposta nem mudam a
  altura do rodapé. A lista de respostas vem do servidor uma vez por página (a próxima abertura só busca de novo depois de um aviso
  `quick-replies.changed` do Reverb, ou da reconexão) e o `/` e o botão filtram no navegador (até 6 no `/`; o quadro do botão mostra todas); Enter com o `/` aberto põe o texto no campo e não envia.
- **@menção na nota:** no modo nota, digitar `@` abre uma lista (`listbox`, até 6 pessoas, filtrada pelo texto depois do `@`) acima do
  campo; clicar insere `@Nome ` e guarda o id. Com a lista aberta, setas movem a escolha, Enter escolhe (não envia a nota) e Esc
  fecha; fechada, as teclas são as de sempre. O campo ganha `aria-autocomplete`, `aria-controls` e `aria-activedescendant` (sem papel `combobox`, que o textarea
  não admite) e um `role="status"` anuncia a quantidade. A lista fecha ao perder o foco e recalcula se o cursor anda sem digitar. Na nota gravada, o `@Nome` de quem foi avisado ganha `accent-soft` com texto `accent` e peso médio. O servidor
  confere cada id (ativo, não o autor, pode ver o ticket); quem é avisado recebe no sino "Mencionou você numa nota", que abre a
  conversa, com o mesmo som de "Ticket atribuído".
- **Separador de dia:** o texto (12 px `ink-2`) entre dois filetes de 1 px que enchem a linha (`ink-3` a 40 % nos dois temas: cerca de 1,7:1 sobre `talk` no claro e 2,2:1 no escuro; o `line` puro sumia: 1,15:1 no claro e 1,7:1 no escuro), com "Hoje", "Ontem", dia da
  semana e data, ou a data completa em outro ano.
- **Agrupamento:** mensagens seguidas do mesmo autor, direção e origem em até 5 minutos formam um grupo. Só a primeira leva a
  cauda e, se for da equipe, o nome (dentro da bolha); as seguintes ficam a 2 px da anterior, com os quatro cantos arredondados.
  Hora e tiques seguem em cada bolha. Automação e mensagem do celular não levam nome.
- **Áudio:** estilo WhatsApp. Play sem círculo (ícone `ink` de 22 px) e onda de barras fixas de 2 px com 1,4 px de vão, em número que cabe na largura (recalculado ao redimensionar, sem novo download). Cada barra é a média da onda de 64 valores (0 a 100), desenhada direto, sem renormalizar. A onda vale o que vier do servidor (`media_waveform`, com `media_seconds`: aparece desde o primeiro quadro e o arquivo só baixa ao tocar); sem ela (áudio gravado no painel ou antigo) o navegador decodifica pelo método do WhatsApp (64 blocos, média do valor absoluto, normalizada pelo maior) e guarda no `localStorage` por mensagem (até 300, chaves `fluxie-wave2:`; as da versão antiga somem ao gravar a primeira nova), e até lá as barras esperam baixas e iguais e crescem para a real em 150 ms (sem transição com movimento reduzido). Numa visita seguinte a onda guardada vale como a do servidor: desenha desde o primeiro quadro e o arquivo só baixa ao tocar. O progresso é contínuo (tocada `ink`, não tocada `ink-3` a 55 %, a em andamento com gradiente na fração) e uma bolinha `read` de 11 px marca a posição. A velocidade "1×" só aparece tocando; o espaço fica reservado (`invisible`) para a onda não mudar de largura. Só no áudio do cliente:
  microfone de 14 px na linha da duração, `ink-3` antes de ouvir e `read` depois do fim; ao pausar no meio, a linha mostra
  "continua em m:ss" e o próximo play retoma dali (memória no `localStorage` do navegador, sem servidor). Um áudio por vez.
  O "Ver anteriores" remonta a página que deixa de ser a primeira (decisão C13 da 1c, para a página vir na mesma resposta), então os
  players dela são recriados, as barras da onda são redesenhadas e o áudio que tocava ali para; a posição fica guardada, porque o
  player grava a posição do áudio recebido ao pausar.
- **PDF:** o botão "Abrir" (ao lado de "Baixar", abaixo do cartão) abre uma prévia por cima do app, na mesma janela (sem nova aba), como a foto (a foto ampliada também só existe com a prévia aberta, num `template x-if`, para toda foto da conversa não baixar duas vezes): véu `bg-black/85`, título com o nome do arquivo, "Baixar" (`download`) e X no topo e o leitor do navegador num `iframe` que ocupa o resto da tela (só existe com a prévia aberta, para o PDF não baixar ao carregar a conversa). Ao abrir, o foco vai para o X (assim o Esc funciona logo); Esc, clique fora e X fecham, e o foco volta ao "Abrir". É um diálogo (`role="dialog"`, `aria-modal`, nome do arquivo como rótulo). Com o foco dentro do PDF o Esc não chega ao app (limite do navegador): ali fecha-se pelo X ou clicando fora. Mídia expirada não mostra o botão.
- **Foto:** a prévia é a mesma janela do PDF: `role="dialog"`, `aria-modal`, rótulo "Imagem", foco no X ao abrir e de volta à foto ao fechar; o `alt` da foto e da figurinha segue a direção, "enviada" ou "recebida".
- **Vídeo e foto em HD:** o WhatsApp manda a cópia HD como segunda mensagem (filha, `associationType` 5 no vídeo e 10 na foto); ela é ignorada na entrada e fica só a bolha da versão normal.
- **Onda do áudio:** áudio recebido (ou mandado pelo celular) guarda `media_waveform` (64 valores de 0 a 100) e `media_seconds` (segundos inteiros), lidos do proto `audioMessage.waveform` (base64) e `seconds`, também na importação do histórico. A onda vira nula quando falta, não tem 64 valores de 0 a 100 ou é toda igual (o eco de um áudio gravado no painel pode chegar zerado); a duração vira nula quando falta, é menor que 1 ou passa de 86400 (fração usa a parte inteira). Número fora da faixa do inteiro (1e30) nunca é convertido: vira nulo, e o ack e o horário caem no padrão, para a mensagem ser gravada do mesmo jeito.
- **Medida da mídia:** foto, vídeo e figurinha guardam `media_width` e `media_height` (px, 1 a 20000; os dois nulos se faltar ou for inválido). Vem do proto do WhatsApp (`imageMessage`, `videoMessage`, `stickerMessage`), também na importação do histórico; a foto enviada pelo painel é medida no arquivo (com a orientação EXIF de 5 a 8 aplicada: foto em pé não nasce deitada), e o vídeo enviado pelo painel fica sem medida. Serve para a bolha reservar a caixa antes de a mídia carregar. A caixa nasce no tamanho final: foto com medida `w-72` com `aspect-ratio: L / A` inline (inteiros) `max-h-80` e `min-h-20` (a panorâmica não vira faixa de 1 px; o `object-cover` corta as laterais), imagem `size-full object-cover`; foto sem medida `w-72 h-80`; figurinha `size-40` com `object-contain`; vídeo em pé `aspect-[9/16] w-44`, deitado ou sem medida `aspect-video w-72`, com `object-contain` sobre fundo preto. Foto e vídeo ficam rente à moldura de 3 px da bolha, com cantos de 6 px (`rounded-md`); a caixa reservada não muda.
- **Figurinha:** a simples (webp com arquivo, sem citação, sem legenda, não apagada, nem do bot nem do celular) fica sem bolha; se abre um grupo da equipe, o nome do atendente (12 px semibold `ink`) vai acima da imagem, do lado da equipe, num bloco `gap-1` (4 px) com ela. Imagem `size-40` e, 12 px abaixo (`.bubble--sticker`, `gap: .75rem`, só entre a imagem e a pílula), a hora numa pílula `rounded-lg px-2 py-0.5` de 12 px `ink-2` com o fundo da bolha do autor (`--bubble-bg`) e a sombra fina; cliente à esquerda, equipe à direita com os tiques. A reação mora num invólucro `relative` da imagem e fica presa à base dela (`-bottom-3`, sem depender de medida fixa), do lado em que fica a hora (a linha não ganha a folga `mb-3` das bolhas com reação, já que a pastilha cai dentro dos 12 px) (`start-2` no cliente, `end-2` na equipe), e o menu vira o círculo flutuante. Qualquer outro caso (citação, apagada, celular, legenda, com falha ou na fila) mantém a bolha.
- **Arquivo:** cartão `rounded-md` em `black/6` (`black/22` no escuro), sem borda, com selo de 34 px, nome em até 2 linhas (`line-clamp-2`), "TIPO · tamanho" e a hora embaixo à direita, dentro dele. Fora do cartão vai uma linha de botões de texto (também `data-document-card`, para o clique direito manter o menu nativo do navegador): 14 px médio em `accent-content`, sem fundo em repouso e com `black/6` (`black/22` no escuro) só ao passar o mouse; PDF com "Abrir" e "Baixar" lado a lado (`grid-cols-2`); os outros tipos só "Baixar".

Bolhas ocupam até 75 % da largura e no máximo 68ch, cerca de 75 caracteres de texto (`max-w-[min(75%,68ch)]`, medida de
leitura), 14 px de texto. O respiro vem do texto, não da bolha: a bolha tem 3 px de moldura e cada trecho de texto (rótulo, corpo,
edição, falha, aviso, hora embaixo) leva `px-1.5 py-[3px]`; citação e mídia ficam fora desse respiro. A hora do texto flutua no fim da última linha (`float-end ms-2.5 mt-[3px] leading-4`) e cai para a linha de baixo quando não cabe. Quando a IA existir, ganha um terceiro autor próprio (`docs/automacao-e-ia.md`).
- **Citação:** botão colado na moldura (`rounded-md border-s-[3px] border-quote`, caixa `bg-black/6`, `dark:bg-black/22`), nome em `quote` (`#4338ca` no claro, `#a5b4fc` no escuro) e trecho em até duas linhas (`line-clamp-2`). A barra "Respondendo a…" do campo não muda.

### Card da fila (signature)
Linha densa com avatar no meio da altura do card (`self-center`, nos dois modos e em Encerrados; ícone do canal no canto de
baixo; sem ponto de SLA no avatar), nome 14 px/600, chips de setor e etiquetas em 12 px, prévia da
última mensagem em `ink-2` e selo de não lidas redondo em Grafite de Marca com o número em Inter com `tabular-nums` (o cartão aberto pelo responsável, ou sem responsável, nasce sem selo e o selo some no clique: ver a seção da Fila e conversa). O cartão aberto (`aria-current`) ganha uma barra de 3 px à esquerda em `accent` (`box-shadow: inset`) sobre o fundo `muted`, que o hover também usa; nos dois, o texto cinza do cartão (hora, hora do Encerrados `closed-card-time`, canal, "+N", protocolo, "Sem mensagens ainda", cadeado `keep-open-lock` e sino mudo `sla-alarm-muted`) sobe de `ink-3` para `ink-2`, que passa 4,5:1 sobre `muted`. O selo some no clique pelo atributo `data-unread-badge`. Card fora da tela não é desenhado: `content-visibility: auto` com `contain-intrinsic-size` de 84 px no Confortável e 64 px no Compacto (medidos). O tempo
de espera é o único sinal de SLA no card: `danger` semibold no estourado, `warn` perto de estourar, `ink-3` no resto (`title` e
`sr-only` com o estado). Sem selo de status
visível (o rótulo da seção já diz o estado; o card o leva em `sr-only`). Com atendente, uma linha só com o primeiro nome em
`ink-2`, cortado com reticências (`title` com o nome completo); sem foto do atendente e sem protocolo, e a linha nunca quebra.
O card não mostra quem está vendo a conversa e não assina o canal de presença (eram centenas de canais numa fila
grande): as iniciais de quem vê aparecem só no cabeçalho da conversa aberta.
O avatar do card é um `span` próprio (`.queue-avatar`, partial `queue-avatar`), no tamanho e nas cores do `flux:avatar` `lg`, com as iniciais de `App\Support\Initials` (a regra do Flux) e a foto por cima com fallback. É exceção consciente ao `x-avatar`, porque era 39% do custo do card; as outras telas seguem com `x-avatar`.
Seções na ordem Aguardando, Em atendimento e, no fim, "Na automação · N" recolhida (`x-disclosure`; na visão Pendentes é a lista
inteira). Rótulos de seção em `h2` neutros (`ink-2`), fixos no topo ao rolar (`sticky`, fundo `surface`), 16 px a mais acima de cada grupo. A ordem é da pessoa (`users.queue_sort`) e vale dentro de cada seção. "Mais urgente" (padrão): quem espera resposta (`waiting_since`) vem antes, o mais antigo primeiro; quem já foi respondido segue pela última mensagem do cliente, a mais recente primeiro. "Mais recente": só pela última mensagem do cliente (`last_inbound_at`, ou a abertura). O horário do card não muda. Um botão `sm` `subtle` com ícone `arrows-up-down` e o nome da ordem atual ("Mais urgente" ou "Mais recente") fica sob as abas, à direita; clicar troca para a outra (dica "Trocar para …"), e some na aba Encerrados. Ticket marcado como "Não fecha sozinho" ganha
um cadeado discreto (`lock-closed` micro, `text-ink-3`; no hover e no aberto sobe para `ink-2`) antes da hora, nos dois modos, centralizado na vertical da linha
(`self-center`). Abas da fila (Todos, Aguardando, Meus, Mais) em controle segmentado do Flux, com o contador em Inter com
`tabular-nums`. As três abas não encolhem abaixo do rótulo.
O "Mais" com visão escolhida (Pendentes ou Encerrados) perde o chevron em qualquer largura: a variante preenchida já marca o
escolhido e o botão segue abrindo o menu.

A reação do atendente (painel ou celular) a uma mensagem do cliente conta como resposta e zera a espera e o SLA; a do cliente, não.

Densidade Compacto (escolha do usuário, vale para todos os cards da coluna, inclusive Encerrados): a foto e o selo do canal ficam
do tamanho do Confortável (pedido do dono: a foto não encolhe); muda só o respiro (`py-2`) e some a linha da
prévia. O selo de não lidas sobe para a linha do nome, depois da hora, e nunca some;
o "digitando…" toma o lugar da hora enquanto durar. O Confortável é o descrito acima.

## Do's and Don'ts

### Do:
- **Do** usar os tokens (`ink`, `line`, `surface`, `accent`...) e nunca a cor zinco crua; cada token tem par no tema escuro.
- **Do** medir em `ThemeTokensTest` todo par novo de texto e fundo (4,5:1 para texto, AA).
- **Do** manter 12 px como menor texto e 24 px como menor alvo de clique.
- **Do** dar texto a todo estado (selo, ponto de SLA com `sr-only`, tique de lida).
- **Do** usar Inter com `tabular-nums` para número, hora, data, telefone e valor; JetBrains Mono só para código e rótulo de
  bolha.
- **Do** usar o Flux grátis antes de criar componente próprio; os próprios (`x-panel`, `x-stat`, `x-status-badge`) imitam o
  desenho do Flux.
- **Do** manter uma só ação primária por contexto.

### Don't:
- **Don't** virar SaaS colorido de CRM: nada de gradiente, ilustração decorativa, card colorido ou cor de marca forte.
- **Don't** virar terminal: JetBrains Mono e caixa-alta não são estilo; fora de código, rótulo de bolha e título de seção técnica,
  não entram.
- **Don't** usar vermelho para destacar algo que não é atraso, erro ou destruição.
- **Don't** usar âmbar fora de nota interna e aviso.
- **Don't** usar cor de estado (verde, âmbar, vermelho, índigo, céu) como enfeite ou para separar seção.
- **Don't** pôr texto abaixo de 12 px (`text-[10px]`, `text-[11px]`).
