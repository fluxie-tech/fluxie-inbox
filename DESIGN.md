---
name: Fluxie Inbox
description: Central de atendimento por WhatsApp para o expediente inteiro. É amigável e leve fora do trabalho intenso, densa na Fila e na conversa, e mostra a urgência em primeiro lugar.
colors:
  ink: "#0F1B2D"
  ink-2: "#3D4A5E"
  ink-3: "#566478"
  line: "#DFE6EF"
  line-strong: "#C3CEDC"
  canvas: "#F4F7FB"
  surface: "#FFFFFF"
  muted: "#EAF0F7"
  accent: "#1763D1"
  accent-hover: "#1354B5"
  accent-content: "#1450AB"
  accent-foreground: "#FFFFFF"
  accent-soft: "#E3EEFF"
  bubble-out: "#DDEBFF"
  talk: "#F4F7FB"
  quote: "#1450AB"
  ok: "#13703A"
  ok-soft: "#E5F4EB"
  warn: "#8A4B00"
  warn-foreground: "#FFFFFF"
  warn-soft: "#FFF3D6"
  warn-line: "#E9B44C"
  danger: "#BE1E2D"
  danger-foreground: "#FFFFFF"
  danger-soft: "#FDECEC"
  bot: "#6440C4"
  bot-soft: "#F0EBFF"
  read: "#006A8E"
  read-soft: "#E0F0F5"
  ink-dark: "#EEF3FA"
  ink-2-dark: "#C3CDDB"
  ink-3-dark: "#93A0B4"
  line-dark: "#283346"
  line-strong-dark: "#3A475D"
  canvas-dark: "#0D131D"
  surface-dark: "#151D2A"
  muted-dark: "#1E2838"
  accent-dark: "#6FA8FF"
  accent-hover-dark: "#8AB9FF"
  accent-content-dark: "#8DBBFF"
  accent-foreground-dark: "#06172F"
  accent-soft-dark: "#14284A"
  bubble-out-dark: "#1B3358"
  talk-dark: "#0D131D"
  quote-dark: "#8DBBFF"
  ok-dark: "#5CD38C"
  ok-soft-dark: "#10291D"
  warn-dark: "#F4B547"
  warn-foreground-dark: "#0D131D"
  warn-soft-dark: "#33260A"
  warn-line-dark: "#7A5714"
  danger-dark: "#FF7B7B"
  danger-foreground-dark: "#1B0A0C"
  danger-soft-dark: "#3A1518"
  bot-dark: "#B9A4FF"
  bot-soft-dark: "#2A2147"
  read-dark: "#5CC8F0"
  read-soft-dark: "#10303D"
typography:
  headline:
    fontFamily: "Onest, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 500
    lineHeight: "2rem"
  title-lg:
    fontFamily: "Onest, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.25rem"
    fontWeight: 600
    lineHeight: "1.75rem"
  title:
    fontFamily: "Onest, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 600
    lineHeight: "1.5rem"
  body:
    fontFamily: "Onest, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: "1.25rem"
  button:
    fontFamily: "Onest, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 500
    lineHeight: "1.25rem"
  label:
    fontFamily: "Onest, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 600
    lineHeight: "1rem"
  numeric:
    fontFamily: "Onest, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 600
    lineHeight: "2rem"
  code:
    fontFamily: "JetBrains Mono, ui-monospace, monospace"
    fontSize: "0.75rem"
    fontWeight: 400
    lineHeight: "1rem"
rounded:
  xs: "4px"
  sm: "8px"
  md: "10px"
  lg: "14px"
  xl: "20px"
  full: "9999px"
components:
  button-primary:
    backgroundColor: "{colors.accent}"
    textColor: "{colors.accent-foreground}"
    typography: "{typography.button}"
    rounded: "{rounded.md}"
    height: "32px"
  button-secondary:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    typography: "{typography.button}"
    rounded: "{rounded.md}"
    height: "32px"
  button-danger:
    backgroundColor: "{colors.danger}"
    textColor: "#FFFFFF"
    typography: "{typography.button}"
    rounded: "{rounded.md}"
    height: "32px"
  input:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    height: "40px"
  queue-card:
    typography: "{typography.body}"
    padding: "12px 16px"
  status-badge:
    typography: "{typography.label}"
    rounded: "{rounded.full}"
    padding: "2px 8px"
  tag-chip-contact:
    typography: "{typography.label}"
    rounded: "{rounded.xs}"
    padding: "2px 8px"
  tag-chip-conversation:
    typography: "{typography.label}"
    rounded: "{rounded.full}"
    padding: "2px 8px"
  unread-badge:
    backgroundColor: "{colors.accent}"
    textColor: "{colors.accent-foreground}"
    typography: "{typography.label}"
    rounded: "{rounded.full}"
    padding: "0 6px"
  bubble-customer:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.lg}"
  bubble-team:
    backgroundColor: "{colors.bubble-out}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.lg}"
  bubble-bot:
    backgroundColor: "{colors.bot-soft}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.lg}"
  note:
    backgroundColor: "{colors.warn-soft}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.xl}"
    padding: "8px 12px"
  dialog:
    backgroundColor: "{colors.surface}"
    rounded: "{rounded.xl}"
    padding: "20px"
---

# Design System: Fluxie Inbox

## Overview

**Norte: “A fila não esquece ninguém”**

Central de atendimento por WhatsApp para pequenas e médias empresas, instalada no servidor do cliente. Quem usa vê a
**empresa cliente**: o administrador configura nome e logo, e sem logo o app mostra um monograma com a inicial. O
produto não tem marca própria. O ícone do app é neutro (um balão com duas barras, “Balão com fila”) e serve a qualquer
cliente.

A personalidade é **amigável e leve**, próxima do universo de mensagens, mas com cara própria: azul Oceano, neutros
azulados, cantos arredondados e ilustrações leves só em estado vazio, primeiros passos e erro. Onde o atendente passa
o dia, na Fila e na conversa, a densidade é de ferramenta: corpo de 14 px, metadados de 12 px, botões de 32 px e um
modo compacto da Fila.

O **diferencial é a urgência**:

- a Fila abre em “Mais urgente” (quem espera resposta há mais tempo vem primeiro);
- o topo da Fila avisa em texto quantas conversas estão atrasadas e há quanto tempo, e o menu mostra o mesmo número;
- o estado e o tempo de espera de cada card são a informação mais forte da tela: "Atrasada · 40 min", em texto, com a cor do prazo.

Três papéis usam o mesmo painel:

- **atendente:** o caminho mais curto no que faz o dia todo;
- **supervisor:** não precisa caçar o que acompanha;
- **administrador:** configura sem jargão onde não precisa.

**Princípios**

1. A fila não esquece ninguém: estado e tempo de espera sempre visíveis.
2. O caminho mais curto para o que se faz o dia todo.
3. Linguagem de quem atende, não de quem programa.
4. Sinal, não ruído: cor forte, alerta e confirmação só quando mudam o que a pessoa vai fazer.

**Anti-referências:**

- template de SaaS;
- verde do WhatsApp;
- creme, serifa ou terracota;
- gradiente decorativo;
- emoji como ícone;
- monoespaçada como estilo;
- copiar identidade, cores ou componentes de Intercom, Crisp ou WhatsApp.

O sistema é **Flux 2 grátis (v2.22.0) + Tailwind 4 + Livewire 4 + Alpine**. Componente próprio só quando o Flux grátis
não tem, e sempre estilizado por tokens. Os ícones são Heroicons; nada vem de terceiros em tempo de execução.

## Colors

Neutros azulados para estrutura e texto. Um azul de ação (`accent`). Três cores de estado, a da Lida e a da Automação,
que sempre aparecem com texto ou ícone. Os valores do frontmatter são os de `resources/css/app.css` (`@theme` no
claro, `.dark` no escuro) com a paleta Oceano.

- **Azul Oceano** (`accent` `#1763D1`; escuro `#6FA8FF`): ação primária, seleção, não lidas e foco. `accent-content` é
  o texto, link, ícone e anel de foco de destaque. `accent-soft` é o fundo do item ativo.
- **Bolha da equipe** (`bubble-out`): azul claro. A do cliente é `surface` com borda.
- **Automação** (`bot`): violeta no Oceano e ciano nas outras três paletas (ver "Cor do sistema"). É tudo o que a
  Automação disse ou fez.
- **Lida** (`read`): azul-petróleo, longe do azul de ação. `read-soft` é o fundo dela nos ícones da Auditoria.
- **Estado:** `ok` (verde: conectado, dentro do SLA), `warn` (âmbar: SLA a 80 %, aviso e nota privada) e `danger`
  (vermelho: SLA estourado, erro, ação destrutiva). Cada um tem a sua versão `-soft` de fundo.

### Cor do sistema

O administrador escolhe a cor de destaque em Configuração › Empresa (`AccentPalette`, gravada em
`company.accent_palette`), e ela vale para todos. O `<html>` leva `data-accent` e a `<meta name="theme-color">` clara
segue o `accent` da paleta (`partials/head.blade.php`). Quem escolhe vê a mudança na hora; os demais, na próxima
navegação. Sem escolha ou com valor inválido, vale o Oceano.

| Paleta | `accent` claro / escuro | `bot` claro / escuro |
|---|---|---|
| Oceano (padrão) | `#1763D1` / `#6FA8FF` | `#6440C4` / `#B9A4FF` |
| Índigo | `#4F39F6` / `#7C86FF` | `#0A6C7D` / `#4FD0E0` |
| Roxo | `#9810FA` / `#C27AFF` | `#0A6C7D` / `#4FD0E0` |
| Fúcsia | `#C800DE` / `#ED6AFF` | `#0A6C7D` / `#4FD0E0` |

Cada paleta é um par de blocos `[data-accent="x"]` e `.dark[data-accent="x"]` no `app.css`, e troca os mesmos 9
tokens: `accent`, `accent-hover`, `accent-content`, `accent-foreground`, `accent-soft`, `bubble-out`, `quote`, `bot` e
`bot-soft`. A Automação vai para o ciano nas três paletas novas porque o violeta dela ficaria perto demais do
destaque. Estado (`ok`, `warn`, `danger`) e `read` não mudam com a paleta. O `theme-color` escuro é fixo em `#0D131D`.
O `ThemeTokensTest` mede os pares de cada paleta e confere o `theme-color` com o CSS.

### Named Rules

- Todo token tem par claro e escuro. O escuro é escolhido à mão, não é inversão.
- Estado nunca aparece só pela cor.
- Vermelho só para destruir, para SLA estourado e para erro.
- Âmbar só para aviso e nota privada.
- **Ícone colorido por família só na Auditoria** (`AuditFamily`, `x-audit-action`): quadrado de 26 px, canto `sm`, decorativo, ao lado do nome
  da ação. `accent`: ticket e usuários; `bot`: Automação; `read`: mensagem e backup; neutro: etiqueta, nota, contato, SLA silenciado ou
  religado, acesso, configuração e tipo desconhecido. `danger` só em SLA estourado e falha; `warn` só em login recusado, violação da CSP e
  atualização desfeita.
- Os pares de texto passam de 4,5:1 nos dois temas, medidos em `tests/Unit/ThemeTokensTest.php`.
- Etiquetas têm 12 tons (`.tag-*`, enum `TagColor`). Os blocos da Automação têm 6 categorias (`--flow-cat-*`). Os
  gráficos usam `chart-1…6` em ordem fixa, com a cor seguindo a série, e o mapa de calor usa `heat-0…5`.

## Typography

**Onest** é a fonte da interface e **JetBrains Mono** fica só para código. As duas são declaradas em `vite.config.js`
(`bunny('Onest', 400–700)` e `bunny('JetBrains Mono', 400 e 500)`): o `laravel-vite-plugin` baixa os arquivos na hora do
build e o app os serve de `public/build`, então o navegador não consulta serviço de terceiros. O `@fonts` do
`partials/head.blade.php` as carrega. O tema não redefine a escala de tamanhos: vale a do Tailwind 4 (`text-xs` a
`text-2xl`).

### Hierarchy

| Papel | Tamanho / linha | Peso | Onde |
|---|---|---|---|
| Título de página | 24 / 32 | 500 | `flux:heading size="xl"` em `x-page-header` |
| Título de entrada | 20 / 28 | 600 | `h1` de login, instalação e `x-auth-header` |
| Título | 16 / 24 | 600 | `x-panel`, diálogos, nome na conversa, estado vazio |
| Corpo | 14 / 20 | 400 | mensagens, campos, prévia do card, texto de painel |
| Botão | 14 / 20 | 500 | `flux:button` sm e base; o `xs` usa 12 / 16 |
| Metadado | 12 / 16 | 400 a 600 | hora, selo, chip, aba, legenda, mensagem de erro |
| Número de resumo | 24 / 32 | 600 | `x-stat`, com `tabular-nums` |
| Código | 12 / 16 mono | 400 | protocolo, sessão, URL, versão, código do evento |

### Named Rules

- **The Mono Is Code Rule.** JetBrains Mono é só para código: protocolo, sessão, URL de webhook, versão, IP, código do evento
  (Auditoria) e nome de arquivo. Conferido na revisão (nenhum teste trava desde 18/12/2026).
  Hora, data, telefone e contador usam Onest com `tabular-nums`. A exceção é o rótulo da nota privada (`note.blade.php`),
  em mono, caixa-alta e 12 px. Nunca para texto corrido.
- **The Twelve Floor Rule.** O piso é 12 px (`text-xs`). `ViewConventionsTest` recusa `text-[10px]`, `text-[11px]` e afins.
- **The Quiet Caps Rule.** Caixa-alta com `tracking-wide` (ou `tracking-wider`) só em título de seção pequena (divisor "Já respondidas", blocos do
  editor da Automação, seções da ficha do contato). Não vai em título de página nem de painel.
- O rótulo de autor da bolha (`author-line`) é texto comum de 12 px em 600, não mono.

## Layout

- **Desktop (a partir de `lg`, 1024 px):**
  - Menu lateral `flux:sidebar` de 240 px (`w-60`), recolhível por `flux:sidebar.collapse` para um trilho de 84 px em que
    cada ícone mantém o nome embaixo (regras em `app.css` sobre os `data-flux-*`: o Flux não tem opção para isso).
  - Inbox em colunas (`inbox.blade.php`): Fila em `clamp(320px, 22vw, 420px)`, conversa flexível e, a partir de `xl`
    (1280 px), os detalhes em 320 px (`--details-w`), que o botão "Detalhes" mostra ou esconde. De `lg` a `xl`, Detalhes
    abre em tela cheia por cima da conversa; abaixo de `lg`, como folha.
- **Celular e tablet (abaixo de `lg`; o celular de referência é 390 px):**
  - Barra superior de 56 px e barra inferior de 68 px mais a área segura do aparelho (`--top-bar-h`, `--bottom-bar-h`).
  - A barra inferior tem Fila, Contatos, Histórico e Mais (`layouts/app/bottom-bar.blade.php`); "Mais" abre uma folha com quem
    está logado (avatar, nome e papel), os destinos, o tema (Claro, Escuro, Sistema) ali mesmo e, separado por espaço e borda, o "Sair".
  - Inbox em três passos: Fila → conversa (com "Voltar") → detalhes em folha. Com a conversa aberta as duas barras somem.
  - A Fila e a conversa (`layouts/inbox`, `data-fixed-screen`) cabem exatas na altura visível: o body usa `min-h-dvh` (nunca `100vh`, que no
    iPhone é a altura com a barra do Safari escondida) e o documento não rola. As listas e as folhas têm `overscroll-behavior: contain`.
  - App instalado (`viewport-fit=cover`): a barra de cima e o cabeçalho da conversa somam `env(safe-area-inset-top)`. Minha conta mostra
    como instalar: instrução no Safari do iPhone, botão "Instalar o app" quando o Chrome oferece (`install-tip.js`).
  - No toque, campo de texto com 14 px ou menos sobe para 16 px (`app.css`): abaixo disso o iPhone dá zoom ao tocar.
- **Folha (`.sheet`):** abaixo de `lg`, os modais Transferir, Encerrar, Nova conversa e Mais, e o painel de detalhes, descem
  para o rodapé com alça, até 88 % da altura, cantos `xl` em cima e fundo `black/40`. Entre 640 e 1023 px a folha tem no
  máximo 640 px e fica centralizada. No toque, arrastar a alça para baixo a fecha (`sheet-drag.js`). Acima de `lg` é
  modal central.
- **Painel lateral (flyout):** o X vem de `x-flyout-close`, que o põe primeiro na ordem de Tab.
- **Configuração:** `x-settings-page` com submenu à esquerda (224 px, `lg:w-56`) e conteúdo em coluna de 720 px; Minha conta
  usa 640 px (`width="account"`). Abaixo de `lg` o submenu vira uma faixa horizontal que rola.
- **Espaço:** escala de 4 px do Tailwind. O cabeçalho de painel usa `px-4 py-3.5`.
- **Alvos:** 24 px no mouse e 44 px no toque (ver "Acessibilidade").

## Elevation & Depth

A profundidade vem de tom e borda; a sombra marca o que flutua ou se destaca. Os três tokens estão no `@theme`
e têm versão própria no `.dark`:

- `shadow-1`: botão secundário, campo, item ativo do menu lateral e item marcado do segmentado.
- `shadow-2`: menu do Flux, `x-popover`, o menu de respostas rápidas do compositor e a dica dos gráficos.
- `shadow-3`: modais (`.inbox-modal`), folha, painel do Histórico, toast do Flux e `confirm-dialog`.

A bolha de mensagem tem a sua sombra fina (`0 1px .5px`), definida em `.bubble`. Cartão e painel não têm sombra.

## Motion

O movimento só muda a forma de chegar ao estado final; layout, cor e texto ficam idênticos. Prefira `transform` e
`opacity`; o que anima fora disso está nas Exceções. Nada trava clique, tecla ou rolagem, e toda animação pode ser interrompida.

### Tokens (`resources/css/app.css`, `@theme`)

- `--duration-fast` (200 ms): botão, chevron, pílula da aba, fade do esqueleto, erro do campo, vazio, cor do sistema, o
  FLIP das listas (Fila, Setores, Motivos; o fantasma de saída da Fila) e as View Transitions que restam (bolha nova, nota,
  chips).
- `--duration-medium` (320 ms): entrada da folha e do painel do Histórico, slide entre telas (Primeiros passos, conversa
  no celular), círculo do tema, barra da restauração, contador.
- `--ease-out` (`cubic-bezier(.22, 1, .36, 1)`): tudo que entra ou sai.
- `--ease-spring` (`linear()` com sobra de uns 10%): o que o dedo move e volta (botão, pílula da aba, chevron).
- Ao animar algo novo, use estes tokens (`var(--duration-fast)` no CSS, `duration-(--duration-fast) ease-(--ease-out)` no
  Tailwind). No JS, `motion.js` lê o token (`durationMedium`, `tokenMs`). Os usos antigos sem token estão nas Exceções.

### Reduced-motion

- Regra global (`@media (prefers-reduced-motion: reduce)` no fim do `app.css`): animação e transição caem para 0,01 ms, o
  brilho do esqueleto para, folhas e diálogos entram sem transição, o botão não encolhe e os pseudo-elementos das View
  Transitions não animam.
- Os padrões em JS consultam `reducedMotion()` (`motion.js`): contador, cor do sistema e tema trocam direto, sem View
  Transition; a Fila troca seca, sem deslize, fantasma nem entrada; o toast abre na hora. Os de CSS que só valem com movimento ficam em `prefers-reduced-motion: no-preference`
  (erro do campo, vazio, slide do Primeiros passos).
- O que fica: o estado final, o foco, o texto e o anúncio ao leitor de tela. O atraso de 300 ms do esqueleto do canvas da
  Automação (`.pending-skeleton`) não é movimento e continua.

### Onde cada padrão vive e como reaproveitar

- Botão pressionado: `[data-flux-button]:active` (`app.css`) encolhe a 0,96. `press-feedback.js` marca `data-pressed` por
  `--duration-fast` no Enter, que não acende `:active` (o Espaço acende). Vale para todo `flux:button`, sem marcar nada.
- Chevron: `rotate` com `duration-(--duration-fast) ease-(--ease-spring)` (`x-disclosure`, `x-chart-table`; o do Histórico usa o padrão do Tailwind, ver Exceções).
- Aba que desliza: `tab-indicator.js` (`Alpine.data('tabIndicator')`). No `flux:radio.group` segmented, ponha
  `x-data="tabIndicator"` e um `<span data-tab-indicator aria-hidden hidden wire:ignore>`.
  Fila, período de Relatórios e Densidade usam. O `wire:ignore` impede o morph de
  refazer a pílula; sem JS ou com a aba oculta, vale a pílula do Flux.
- Número que conta: `count-to.js` (puro: `parseValue`, `createCounter`) e `stat-counter.js` (`Alpine.data('countTo')`).
  Cartão de métrica (`x-stat`), selo de não lidas, selo de SLA e sino. Conta só entre dois números pt-BR com o mesmo
  prefixo e sufixo (inteiro e percentual); "—", duração e o slot "Online agora" trocam secos. O número que anima é
  `aria-hidden` num filho `wire:ignore`; o valor final fica num `sr-only`. O "(N)" do título da aba não anima: é texto
  do navegador.
- Esqueleto que sai: classe `.skeleton-fade` (`x-loading-region`, `x-conversation-skeleton`, esqueleto do canvas da
  Automação): fade de saída com o mesmo tamanho, sem layout shift.
- Conversa que chega: `decode-talk.js` decodifica as mensagens à vista por uma grade de caracteres (`ascii-reveal`, ~0,25 s, do meio da
  tela para fora; o efeito nunca pode custar mais que isso em leitura). O texto já entra escondido (`data-decode-hold`): a bolha cheia do esqueleto vira a de verdade e o texto se forma nela, sem
  aparecer pronto antes. Só ao abrir por um card; a falha que volta à conversa anterior não anima. A biblioteca baixa no
  clique e, se não chegar antes da resposta ou o computador estiver lento, a conversa aparece direto. Reduced-motion e `forced-colors`: sem efeito.
- Vazio que entra: `x-empty-state` (`[data-empty-state]`) sobe 8 px com `@starting-style`, atrasado por
  `--duration-fast` para esperar a lista colapsar. Vale em toda tela que usa o componente.
- Campo: o `[data-flux-error]` entra com fade e sobe 4 px (`@starting-style`). `x-password-rules` +
  `password-rules.js` (a conta) e `password-rules-ui.js` (liga ao campo) marcam cada requisito enquanto se digita; a
  lista vem do servidor (`PasswordRequirements`) e o teste PHP e o `node --test` leem a mesma fixture. O erro do servidor
  ocupa o lugar da lista, sem empurrar o layout. O aviso do telefone é `phone-hint.js` (fixture própria, contra
  `PhoneFormat::toWaId`).
- Direção do slide: `slide-direction.js` marca `<html data-slide>` em cada `livewire:navigate` e `livewire:navigated`
  (avançar entra da direita, o voltar do navegador da esquerda). Primeiros passos usa `wire:transition.navigate` na
  raiz do passo; a conversa no celular usa o nome `conversa` (`open-ticket.js` desliza o clique no card na hora).
- Tema: `theme-reveal.js` envolve `Flux.applyAppearance` e revela o tema novo em `clip-path: circle()` (`html.theme-reveal`)
  a partir do clique (centro do controle, no teclado; centro da tela, na paleta de comandos). `accent-color.js` troca a
  cor do sistema com fade da raiz (`html.accent-fade`); o Voltar do navegador continua restaurando a cor atual.

### Listas por FLIP (Fila, Setores, Motivos)

- `flip.js` é o módulo a reaproveitar numa lista nova: `measureTops` mede o topo das linhas antes do DOM mudar, `slide` desliza
  cada uma do lugar medido ao novo (WAAPI, só `transform`, `--duration-fast`) e `isNear` diz se a linha está a até 160 px da área
  visível. Cada tela decide QUANDO animar; o `flip.js` só sabe COMO. O clique, a tecla e a rolagem
  seguem livres durante o deslize, e uma mudança no meio parte da posição visual (retarget).
- Fila (`queue-flip.js`): o servidor decide SE anima, em `Queue::$animate` (`App\Support\ListChange`: entrou + saiu + trocou de
  lugar; quem manteve a ordem relativa não conta): de 1 a 20 mudanças. Fica falso no primeiro desenho, com 0 mudanças (abrir um
  ticket só muda o destaque) e com mais de 20. O navegador decide o QUANDO: sem reduced-motion e com a aba à vista (aba escondida
  troca seca). Só os cards a até 160 px da área visível e o divisor "Já respondidas" deslizam; os longe e os da aba Encerrados
  trocam secos, então o custo não cresce com a lista.
- O card que sai deixa um fantasma (clone inerte, sem clique, na camada `[data-queue-ghosts]`, `wire:ignore`) que encolhe
  (`scaleY`) e esmaece; o que entra faz o inverso; o Desfazer devolve o card com a mesma entrada. Uma troca seca no meio de uma
  animação a encerra. Anima também no Safari e no Firefox: só usa WAAPI.
- Setores e Motivos de encerramento animam por FLIP (`keep-row-focus.js`, com o `flip.js`), só depois de Subir/Descer; o mesmo arquivo devolve o foco ao botão.

### Listas (View Transitions)

- O que ainda usa View Transition: a bolha nova da conversa, a nota apagada, a etiqueta removida (ticket e contato) e o
  deslize Fila <-> conversa no celular. O Livewire anima com `wire:transition="nome-ID"` no item; o servidor decide se roda ou se
  pula (`skipTransition()` no `render`). Para animar uma lista nova com View Transition: nome único por item e uma regra de quando
  pula; para uma lista de linhas que só trocam de lugar, prefira o FLIP acima.
- Nota apagada e etiqueta removida (ticket e contato) só animam em remover e desfazer; o resto da tela pula. A conversa
  só anima a bolha nova (maior id cresce na página viva). Transcript e Histórico pulam sempre; o Inbox só desliza no
  celular (Fila <-> conversa), e o desktop troca de conversa sem transição.
- `view-transition-guard.js`: só a espera do toast de nota e etiqueta. O toast de uma ação espera a transição acabar, porque um
  popover aberto com conteúdo faz o Livewire pular a transição. Sem transição, em reduced-motion ou com a aba escondida, o
  toast abre na hora; a aba escondida nunca anima (regra do navegador). A Fila não entra: o toast do Desfazer dela não espera
  a Fila, só no caso de haver uma nota ou um chip à vista (a conversa aberta ao lado), quando pode esperar até ~100 ms por uma
  transição que não começa (decisão da sessão, 13/12/2026; aceito).

### Exceções

O que existe hoje e foge do token ou do "só `transform` e `opacity`". Ao animar algo novo, não siga estas; ao mexer em
uma delas, prefira trazê-la para o token. Decididas pelo dono em 13/12/2026 (as quatro primeiras); as demais são o que o
código já tinha, registrado pela sessão.

- Folhas e painel do Histórico: a curva é o `ease-out` do CSS (`app.css`) e do `sheet-drag.js`; o CSS usa o token de tempo,
  mas o `sheet-drag.js` fixa `ANIMATION = 200` (ms) no código.
- `x-collapse.duration.200ms` do compositor: modificador do Alpine, que não lê variável CSS.
- Animações em laço: brilho do esqueleto (1,4 s; `background-position`, e `transform` nas bolhas da conversa), `flow-pulse` do canvas da Automação (`box-shadow`) e o
  truque de 1 ms do `.pending-skeleton`.
- O `clip-path` do círculo do tema.
- A decodificação da conversa: desenha em canvas e usa os tempos da biblioteca, sem token (escolha do dono, 27/12/2026).
- Pisca uma vez, registrado pela sessão: a nota nova de colega pisca o fundo âmbar por 1,2 s (`nota-nova`, `--ease-out`;
  `background-color`).
- Fora de `transform` e `opacity`: `width` da barra da restauração (`restore/progress`, `restore-progress.js`), `height` da onda
  do áudio (`audio-player`) e `background-color` dos requisitos de senha (`transition-colors` em `x-password-rules`).
- Sem token (150 ms e a curva padrão do Tailwind): chevron do Histórico, botão do áudio (`hover:scale-105`),
  `transition-opacity` de `close` e `transfer` e `transition-colors` do 2FA. O editor do fluxo usa 0,12 s e 0,1 s
  (`flow-editor/editor.js`). `animate-pulse` e `animate-spin` (Fila, compositor, tela de reinício) são laços do Tailwind.

## Shapes

Quanto maior o objeto, maior o canto (tokens `--radius-*`):

- `xs` 4: etiqueta de contato, tempo de espera e esqueleto;
- `sm` 8: botão `xs`, item de menu e item do segmentado;
- `md` 10: botão, campo e trilho do segmentado;
- `lg` 14: menu, popover, bolha e cartão de escolha dos modais;
- `xl` 20: `x-panel`, `x-stat`, nota privada, `confirm-dialog` e topo da folha;
- `full`: selo de estado, etiqueta de conversa, selo de não lidas e avatar.

O card da Fila é uma linha reta, sem canto: a lista inteira é um bloco com divisórias.

## Components

O mapa, com Flux ou próprio (histórico do pacote), está em `docs/arquivo/2026-12-redesenho/02-componentes.md`. O sistema usa o Flux grátis e só cria
componente próprio quando o Flux grátis não tem; o próprio é estilizado por tokens e fica em `resources/views/components`.

### Buttons

Só `flux:button` (`docs/ui-botoes.md`; `<button>` cru só para gatilho interno, conferido na revisão).

- Tamanho `sm` (32 px) em toda tela do app. `xs` (24 px) só em linha densa. Sem `size` (40 px) em entrada, instalação,
  erro e no compositor.
- Uma `primary` por contexto. Secundário com fundo `surface`, borda `line-strong` e `shadow-1`. `subtle` para ação leve.
  `danger` só para apagar ou alerta crítico.
- Botão de ícone sempre com `aria-label` (e `title` ou `tooltip` quando o ícone não basta).

### Fila (signature)

O cabeçalho (`livewire/inbox/queue.blade.php`) é para quem está começando: cada controle tem nome, e o avançado fica a um clique.

1. "Fila" e "Nova conversa", com nome. Abaixo de `lg` o título está na barra superior e o botão flutua, também com nome.
2. O aviso "2 atrasadas · há 40 min" com "Ver", só com alguma atrasada. "Ver" abre Todas em "Mais urgente" e leva o foco à
   que espera há mais tempo entre as contadas. O leitor de tela é avisado só quando a contagem muda.
3. Busca ("Buscar cliente") e o botão "Filtros" (`x-popover`), com etiqueta, "Só na automação" (só em Todas e Para assumir, e só com
   alguém lá), ordem e tamanho da lista.
4. Os filtros ligados (etiqueta e automação), cada um com o seu X, e "Limpar filtros", que não mexe na busca. O botão mostra quantos
   são. Ordem e tamanho são preferências da conta: não contam nem são limpas. Em Encerradas a etiqueta não filtra e não aparece.
5. As abas, em segmentado: Todas, Para assumir, Minhas e Encerradas. O número de Minhas conta as que esperam a resposta da pessoa; a
   lista mostra também as já respondidas.

- No celular, rolando a lista para baixo, o aviso, a busca e o "Nova conversa" saem do caminho (ficam os filtros ligados e as abas);
  rolando para cima, voltam (`queue-scroll.js`). Com texto na busca, o cabeçalho fica.
- **Conta de atrasadas:** uma só no aviso, no menu e na barra do celular (`Ticket::slaOverdueFor`): as da pessoa e as sem responsável que
  ela vê; supervisor e admin, todas. Silenciar cala o sino, não tira do número. A de um colega fica marcada no card, mas não conta.

A ordem padrão é "mais urgente". Em Encerradas e com "Só na automação" ligado a ordem fica desabilitada, com o motivo escrito
embaixo. Na ordem urgente, o divisor "Já respondidas · aguardam o cliente" separa quem já recebeu resposta.

O card (`queue-card.blade.php`) tem três linhas:

- nome e estado em texto: "Atrasada · 40 min", "Vence logo · 26 min", "Esperando · 14 min", "Respondido" ou "Na automação";
- prévia (em `ink` com não lidas, em `ink-2` sem) e o selo de não lidas; com rascunho guardado no navegador, a prévia vira
  "Rascunho: ..." (`card-draft.js`). O nome fica em 600 só com não lidas (500 sem);
- de quem é a vez e o setor: "Para assumir · SAC", "Com você · Financeiro", "Com Camila · SAC" ou "Sem ação sua agora" (Automação);
  e, à direita, cadeado e alarme silenciado.

Etiquetas e canal ficam nos Detalhes da conversa. O card aberto (`aria-current`) fica em `muted` com barra `accent` de 3 px à
esquerda. O modo compacto é uma linha só, de 44 px, com nome, estado e não lidas; em card com menos de 384 px o estado desce para uma
segunda linha, para o nome continuar legível.

### Conversa (signature)

- **Cabeçalho** (`partials/header.blade.php`): avatar, nome, selo de estado, quem mais está vendo, "Detalhes",
  "Transferir", o
  menu "Mais ações" (Não fecha sozinho, Silenciar alarme) e "Encerrar", que é primário para a dona da conversa. O "Assumir"
  fica na barra do compositor, não no cabeçalho. Abaixo de `lg` o cabeçalho é uma barra de uma linha, com o menu ⋮.
- **Bolhas por autor** (`.bubble`): cliente em `surface`; equipe em `bubble-out`, com a cauda do outro lado; Automação em
  `bot-soft` com borda `bot`; enviada pelo celular da empresa em `bubble-out` com borda tracejada. A figurinha solta não tem
  fundo. A nota privada é um cartão `warn-soft` com borda `warn-line`, fora do desenho das bolhas.
- Toda bolha tem hora e, nas da equipe, o tique de enviada, entregue ou lida. O menu da bolha fica sempre à vista no toque.
- A bolha vai até 75 % da largura e, abaixo de `lg`, até 88 %. O dia é uma pílula `surface` de 96 px, sem sombra, presa ao
  topo enquanto se rola por ele (`sticky`): todas têm a mesma largura para a do dia seguinte cobrir a anterior. Longe do fim
  (mais de meia tela), aparece o "Ir para o fim" redondo de 44 px no canto, com a contagem das mensagens do cliente que chegaram
  nesse tempo (`talk-scroll.js`). Aberta pelo card com não lidas, a conversa marca "Novas mensagens" (pílula `accent-soft`)
  sobre a primeira delas.
- No toque, deslizar a bolha para a direita (64 px) responde a ela, como o "Responder" do menu.
- **Compositor** (`partials/composer.blade.php`): alterna Mensagem e Nota privada (em nota o campo fica âmbar inteiro). Tem
  respostas rápidas pelo "/" (`quick-reply-search.js`), menção pelo "@" na nota (`mention-search.js`), emoji, anexo, gravar
  áudio e citação ("Cancelar resposta").
  - No toque a linha é "+", campo e microfone/Enviar: o "+" junta Anexar, Respostas rápidas, Nota privada (ou Mensagem ao cliente) e,
    em nota, Mencionar. As abas só aparecem em nota, como a dica e o "Sair da nota"; "Salvar nota" vira ícone.
  - O campo cresce até 40 % da altura e rola por dentro; a 90 % do limite do servidor aparece o contador ("n / 4096").
  - O microfone só aparece quando o navegador grava num formato que vira OGG/Opus (`recordableMime`); sem ele, fica o Enviar.
- **Detalhes** (`components/ticket-details.blade.php`): com prazo correndo, o SLA é a primeira coisa do painel (faixa com ícone, no
  tom do estado). Depois vêm Contato, Etiquetas (um bloco com "Desta conversa" e "Do contato, em todas as conversas"), Atendimento (setor,
  responsável, canal e aberto em; na Inbox o protocolo fica no cabeçalho, no Histórico ele abre o bloco), Observações (aberta
  sempre que existe) e Atendimentos anteriores, cada um em duas linhas: protocolo
  e "data · setor · quem atendeu · motivo", mais a 1ª linha do resumo do encerramento para quem lê aquele atendimento. O número do
  WhatsApp aparece uma vez só (linha Telefone); quem pode corrigir vê o botão "Corrigir número do WhatsApp".
  - Em folha (abaixo de `xl`) o topo é o nome do contato e o X; abaixo de `lg`, Transferir e Encerrar ficam numa barra presa ao pé
    da folha, perto do polegar.

### Chips

- `x-tag-chip`: etiqueta de contato retangular (4 px) e cheia; etiqueta de conversa em pílula com contorno. A cor é uma das
  12 `.tag-*`.
- `x-status-badge`: pílula com ponto e texto, no tom do `TicketStatus::tone()`.
- `x-unread-badge`: pílula `accent` com o número ("99+" acima de 99) e texto para o leitor de tela.

### Cards / Containers

- `x-panel`: borda `line`, fundo `surface`, canto `xl`, sem sombra; cabeçalho com título 16 px/600, subtítulo 12 px em
  `ink-3` e ações à direita, separado por borda. `x-stat`: o mesmo contêiner, com rótulo de 12 px e valor de 24 px. A nota de comparação diz "melhor" ou "pior"
  em texto e cor (`ok`/`danger`) pelo sentido da métrica; a seta só diz se subiu ou desceu. Em Relatórios os quatro cartões
  ficam em duas colunas já no celular, e o nome que espera além do SLA abre a própria conversa.
- `x-empty-state` (ícone ou ilustração, título e descrição) e `x-load-error` para vazio e erro de carga.
- Gráficos de Relatórios em HTML e SVG com tokens, sem biblioteca: `x-bar-chart`, `x-trend-chart`, `x-agent-chart` e
  `x-heatmap`. Cada um tem o desenho `aria-hidden` e o "Ver como tabela" (`x-chart-table`), que abre uma tabela sob o
  gráfico.
  - O mapa de calor escreve o pico ("Pico: ter 14h, 23 mensagens") e, no toque, o valor da célula tocada embaixo dele.
  - "Desempenho por atendente" é uma lista só: a barra da mediana contra o SLA e, sob o nome, assumidos e encerrados (sem tabela
    que rola de lado). "Motivos de encerramento" e "Volume por etiqueta e por canal" usam o `x-bar-chart`.

- **Auditoria:** a coluna Ação leva o nome em português e a Código, o valor gravado. De 1024 px até a largura
  em que a coluna cabe, Código e IP vão numa linha mono sob o Detalhe (`x-audit-detail`): a aba Tickets mostra a coluna Código a partir de
  1280 px, e a Sistema, Código e IP a partir de 1440. Abaixo de `lg` ficam no card.

### Inputs / Fields

Campos do Flux: borda `line-strong`, fundo `surface`, canto `md` e `shadow-1`. O padrão tem 40 px; o `sm` (32 px) fica para
linhas densas, como a busca da Fila. Foco com o anel único do app e a borda `accent`. O erro vem em `data-invalid`, com borda
`danger` e a mensagem abaixo, em 12 px. O segmentado (`flux:radio.group variant="segmented"`) tem trilho `muted`, e o item
marcado sobe para `surface` com `shadow-1`.

### Navigation

- **Menu lateral:** `flux:sidebar` com a marca da empresa no topo, "Buscar Ctrl K", os destinos de `App\Support\Navigation` e
  o item ativo em `surface` com borda `line`. A lista é a mesma da barra inferior no celular.
  A Fila leva o selo "2 atrasadas"; recolhido, o número vai sobre o ícone. O nome e o papel da pessoa ficam só no rodapé (recolhido, o
  avatar com "Conta").
  No toque (iPad com o menu lateral) cada item tem 44 px. "Configuração" abre a última tela de Configuração aberta na sessão
  (`RememberSettingsPage`), ou a primeira que a pessoa vê.
- **Busca Ctrl+K** (`livewire/search/palette.blade.php`): `<dialog>` com combobox e três grupos: Tickets, Contatos e Ações.
- **Menu e dropdown** do Flux: `surface`, borda `line`, canto `lg`, `shadow-2`, item de 32 px (44 no toque).

### Feedback

- **Toast** (`flux:toast.group`) embaixo, no centro. O aviso com "Desfazer" (transferir, encerrar, tirar etiqueta)
  some em 6 s; apagar nota tem "Desfazer" de 8 s.
  O que precisa ficar é o `x-alert-toast`, em camada própria:
  "WhatsApp desconectado" (com "Ver canais" para o administrador e, para os outros, "Avise o administrador") e "Sem conexão
  com o servidor", ambos `role="alert"`, que só saem quando a pessoa fecha ou a queda se resolve.
  - No claro o toast é invertido (fundo `ink`); no escuro segue o tema: `surface` com borda `line-strong`, texto `ink` e ícone no tom
    do aviso.
  - O alerta de SLA do sino tem "Abrir a mais atrasada" (`/inbox?atrasada=1`): abre a conversa estourada há mais tempo entre as que
    a pessoa vê.
- **Diálogo de confirmação** (`x-confirm-dialog`, um só, aberto por `data-confirm`): título, texto e botões Cancelar e
  Confirmar,
  este em `danger` quando destrói. Só aparece onde não há "Desfazer".
- **Faixa da atualização** (`x-update-banner`): flutua abaixo do cabeçalho da conversa e dos filtros da Fila, sem empurrar o layout nem receber clique. Aparece em todas as
  telas do pedido de atualização até o reinício, com contagem nos últimos 30 s; o leitor de tela ouve só a troca de estado.
- **Aviso de reinício** (`x-restart-overlay`): cobre a página e deixa o resto inerte até o sistema voltar. Só entra quando o app
  cai de fato.

## Interaction Patterns

### Carregamento

- **`x-loading-region`** (`target`, slot e slot `skeleton`): o conteúdo de antes esmaece a partir de 100 ms
  (`wire:loading.delay.shorter`) e, passado 1 s (`.delay.longest`), fica invisível mas ocupa o mesmo espaço, sem pulo de
  altura, enquanto o esqueleto o cobre. Resposta rápida não pisca esqueleto. O `role="status"` com o texto vem num irmão da
  região, fora do `aria-busy`, para o leitor de tela não segurar o aviso.
- **`x-skeleton-rows`** (`list`, `stats` ou `cards`), **`x-conversation-skeleton`** e **`x-flow-canvas-skeleton`**:
  sempre `aria-hidden`. Ao abrir uma conversa a coluna esmaece, fica `inert` (o Tab não chega ao que o esqueleto cobre) e o
  esqueleto entra no clique, sem atraso: com o servidor longe a resposta leva uns 500 ms, e atrasado ele sumia antes de ser
  visto. O nome e a foto já são os do cliente, lidos do card clicado (`openTicket.contact`), no mesmo lugar da tela pronta; as
  bolhas são cheias, com a forma e as cores das de verdade (`.bubble`) e o brilho atravessando cada uma (`.bubble-shine`); o rodapé e os
  campos dos Detalhes são barras. Tudo igual para toda conversa. Mudou o cabeçalho, o rodapé ou o topo dos Detalhes: acerte
  `x-conversation-skeleton` junto, senão o nome pula quando a resposta chega. O do canvas da Automação aparece depois de 300 ms (`.pending-skeleton`), porque o editor costuma montar rápido.
- **`.skeleton`**: barra `muted` com brilho de 1,4 s. Em `forced-colors` ganha contorno de 1 px, porque o fundo some.

### Atalhos

- **Fila** (`queue-keys.js`): J e K trocam de conversa, E encerra, A assume, R vai para a resposta e "?" abre a lista
  (`shortcuts-help.blade.php`, um `<dialog>`). Não valem dentro de campo de texto. Quem liga é o interruptor "Atalhos de
  teclado" em Minha conta › Aparência (`Account\KeyboardShortcuts`). O botão com atalho leva o `aria-keyshortcuts`.
- **Ctrl+K** (ou ⌘K) abre a busca (`command-palette.js`); o item "Buscar" do menu lateral anuncia o atalho.

### Acessibilidade

- **Alvos:** 24 px no mouse (WCAG 2.5.8). No toque (`@media (hover: none)`, no fim do `app.css`) o botão `sm` e os de ícone
  vão a 44 px, e os pequenos (`xs`, `.queue-overdue-open`, o menu e o reenvio da bolha, os botões do player de áudio) ganham a área
  de 44 por um `::before` transparente, sem mudar o desenho. O blade não troca `size` para o toque. A exceção é o
  segmentado, com trilho de 44 e itens de 40 (`docs/ui-botoes.md`).
  Opção de lista (`x-tag-picker`, paleta Ctrl+K, "Ações da mensagem", cartões de rádio dos modais, item do `flux:menu`) cresce de
  verdade (`min-height: 2.75rem`), sem `::before`, para não cobrir a vizinha.
- **Foco:** anel de 2 px em `accent-content`, afastado 2 px, em todo elemento interativo (`:focus-visible`, em `@layer
  base`),
  sem transição. No card da Fila o anel fica por dentro.
- **Estado nunca só por cor:** o selo de estado tem texto; o tempo de espera tem ícone e
  número; o botão ligado leva `aria-pressed` ("Só na automação", ordem da Fila); o cartão escolhido em Encerrar e
  Transferir tem o rádio nativo visível; na Cor do sistema o rádio é invisível e por isso o cartão leva um check.
- **Alto contraste (`forced-colors`):** o cartão escolhido ganha contorno de 4 px `Highlight`
  (`forced-colors:has-checked:outline-4`) em Encerrar, Transferir, Cor do sistema e nos cartões de tema de Aparência. Em Encerrar e Transferir não há check,
  porque o rádio nativo já mostra a escolha. O esqueleto ganha contorno (ver Carregamento).
- **Movimento:** `prefers-reduced-motion: reduce` zera animação e transição (ver Motion).
- **Leitor de tela:** mudança de estado vai em região `role="status"` que já existia no DOM (a contagem de atrasadas, a
  espera do esqueleto, o texto de quem está vendo a conversa); a espera que sobe sozinha fica fora, com `aria-live="off"`.

### CSP e Alpine

- **Política** (`SecurityHeaders`, `CSP_MODE=enforce` por padrão): `default-src 'self'`; `script-src 'self'` mais o hash do
  script de aparência do Flux, sem `unsafe-eval` (`LIVEWIRE_CSP_SAFE`, ligado por padrão); `connect-src` só do próprio
  domínio e do websocket do Reverb. `style-src` aceita `unsafe-inline`, porque o Flux e o Livewire escrevem `style`; o
  app só usa `style` para geometria e posição (barras e marcas dos gráficos, menus flutuantes, player de áudio) e para
  apontar um token de cor do mapa de calor.
- **Build CSP do Alpine:** ele não avalia strings. Cada atributo `x-`, `@` ou `wire:` leva **uma instrução**, sem seta,
  crase, `?.`, `??`, `new`, `if`, método dentro do `x-data` nem atribuição a nó do DOM. A lógica mora em componentes
  registrados em `resources/js`. `tests/Unit/AlpineCspSubsetTest.php` varre `resources/views` e aponta arquivo e linha.
- **Sem terceiros em tempo de execução:** fontes baixadas no build (ver Typography), ícones Heroicons do Flux, nenhum CDN.

## Do's and Don'ts

### Do:

- Mostrar o tempo de espera e o estado em todo lugar onde aparece uma conversa.
- Nas telas do atendente, "conversa" (não "ticket"), "atrasada" (não "SLA estourado") e "vence logo" (não "perto de estourar"). Equipe,
  Relatórios, Auditoria e Configuração ficam com "ticket" e "SLA". Texto que os dois lados leem tem uma versão para cada
  (`TicketEventText::screenLabel`, `ClosedReason::screenLabel`).
- Usar o vocabulário fixo: Automação, Fila, Histórico, Contatos, Relatórios, Auditoria, Configuração, protocolo, setor,
  etiqueta, resposta rápida e nota privada.
- Ilustração leve em vazio, primeiros passos e erro, desenhada em SVG com tokens.
- Medir contraste de todo par de texto novo no `ThemeTokensTest`.
- Envolver em `x-loading-region` a região que recarrega, com esqueleto e o `role="status"` fora do `aria-busy`.
- Escrever o tamanho de desktop no blade e deixar o CSS levar o alvo a 44 px no toque.
- Pôr a lógica de Alpine em `resources/js` e deixar nos atributos só uma instrução.
- Dar contorno em `forced-colors` ao cartão escolhido e ao esqueleto.

### Don't:

- Cor como única pista de estado.
- Vermelho para ação que não destrói.
- Termo técnico em tela de atendente. Na Auditoria, só na coluna Código, ao lado do nome em português.
- Fonte, ícone ou serviço de terceiros em tempo de execução.
- Confirmação em ação que se desfaz (ideia 1: desfazer em vez de perguntar).
- Script inline, `unsafe-eval` ou expressão do Alpine fora do subconjunto do build CSP.
- `font-mono` fora de código, ou texto abaixo de 12 px.
- `<button>` cru onde cabe `flux:button`.
