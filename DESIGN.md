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
typography:
  display:
    fontFamily: "Onest, ui-sans-serif, system-ui, sans-serif"
    fontSize: "2rem"
    fontWeight: 700
    lineHeight: "2.5rem"
  headline:
    fontFamily: "Onest, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 600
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
  button-secondary:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    typography: "{typography.button}"
    rounded: "{rounded.md}"
    height: "32px"
    padding: "0 12px"
  button-danger:
    backgroundColor: "{colors.danger}"
    textColor: "#ffffff"
    typography: "{typography.button}"
    rounded: "{rounded.md}"
    height: "32px"
    padding: "0 12px"
  input:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    height: "40px"
  queue-card:
    typography: "{typography.body}"
    rounded: "{rounded.lg}"
    padding: "10px 12px"
  queue-urgency:
    backgroundColor: "{colors.surface}"
    typography: "{typography.label}"
    rounded: "{rounded.lg}"
    padding: "8px 12px"
  status-badge:
    typography: "{typography.label}"
    rounded: "{rounded.full}"
    padding: "0 8px"
  tag-chip-contact:
    typography: "{typography.label}"
    rounded: "{rounded.xs}"
    padding: "0 8px"
  tag-chip-conversation:
    typography: "{typography.label}"
    rounded: "{rounded.full}"
    padding: "0 8px"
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
    padding: "8px 12px"
  bubble-team:
    backgroundColor: "{colors.bubble-out}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.lg}"
    padding: "8px 12px"
  bubble-bot:
    backgroundColor: "{colors.bot-soft}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.lg}"
    padding: "8px 12px"
  note:
    backgroundColor: "{colors.warn-soft}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.lg}"
    padding: "8px 12px"
  dialog:
    backgroundColor: "{colors.surface}"
    rounded: "{rounded.xl}"
    padding: "24px"
---

# Design System: Fluxie Inbox

## Overview

**Norte: “A fila não esquece ninguém”**

Central de atendimento por WhatsApp para pequenas e médias empresas, instalada no servidor do cliente. Quem usa vê a **empresa cliente**: o administrador configura nome e logo, e sem logo o app mostra um monograma com a inicial. O produto não tem marca própria. O ícone do app é neutro (um balão com duas barras, “Balão com fila”) e serve a qualquer cliente.

A personalidade é **amigável e leve**, próxima do universo de mensagens, mas com cara própria: azul Oceano, neutros azulados, cantos arredondados e ilustrações leves só em estado vazio, primeiros passos e erro. Onde o atendente passa o dia, na Fila e na conversa, a densidade é de ferramenta: corpo de 14 px, metadados de 12 px, botões de 32 px e um modo compacto da Fila.

O **diferencial é a urgência**:

- a Fila abre em “Mais urgente” (quem espera resposta há mais tempo vem primeiro);
- o topo da Fila mostra quantos esperam, quantos passaram do SLA e qual é a espera mais antiga;
- o tempo de espera de cada card é a informação mais forte da tela: colorido pelo SLA e sempre com número.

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

O sistema é **Flux 2 grátis (v2.22.0) + Tailwind 4 + Livewire 4 + Alpine**. Componente próprio só quando o Flux grátis não tem, e sempre estilizado por tokens. Os ícones são Heroicons; nada vem de terceiros em tempo de execução.

## Colors

Neutros azulados para estrutura e texto. Um azul de ação (`accent`). Três cores de estado, a da Lida e a da Automação, que sempre aparecem com texto ou ícone. Os valores do frontmatter são os de `resources/css/app.css` (`@theme` no claro, `.dark` no escuro) com a paleta Oceano.

- **Azul Oceano** (`accent` `#1763D1`; escuro `#6FA8FF`): ação primária, seleção, não lidas e foco. `accent-content` é o texto, link, ícone e anel de foco de destaque. `accent-soft` é o fundo do item ativo.
- **Bolha da equipe** (`bubble-out`): azul claro. A do cliente é `surface` com borda.
- **Automação** (`bot`): violeta no Oceano e ciano nas outras três paletas (ver "Cor do sistema"). É tudo o que a Automação disse ou fez.
- **Lida** (`read`): azul-petróleo, longe do azul de ação.
- **Estado:** `ok` (verde: conectado, dentro do SLA), `warn` (âmbar: SLA a 80 %, aviso e nota privada) e `danger` (vermelho: SLA estourado, erro, ação destrutiva). Cada um tem a sua versão `-soft` de fundo.

### Cor do sistema

O administrador escolhe a cor de destaque em Configuração › Empresa (`AccentPalette`, gravada em `company.accent_palette`), e ela vale para todos. O `<html>` leva `data-accent` e a `<meta name="theme-color">` clara segue o `accent` da paleta (`partials/head.blade.php`). Quem escolhe vê a mudança na hora; os demais, na próxima navegação. Sem escolha ou com valor inválido, vale o Oceano.

| Paleta | `accent` claro / escuro | `bot` claro / escuro |
|---|---|---|
| Oceano (padrão) | `#1763D1` / `#6FA8FF` | `#6440C4` / `#B9A4FF` |
| Índigo | `#4F39F6` / `#7C86FF` | `#0A6C7D` / `#4FD0E0` |
| Roxo | `#9810FA` / `#C27AFF` | `#0A6C7D` / `#4FD0E0` |
| Fúcsia | `#C800DE` / `#ED6AFF` | `#0A6C7D` / `#4FD0E0` |

Cada paleta é um par de blocos `[data-accent="x"]` e `.dark[data-accent="x"]` no `app.css`, e troca os mesmos 9 tokens: `accent`, `accent-hover`, `accent-content`, `accent-foreground`, `accent-soft`, `bubble-out`, `quote`, `bot` e `bot-soft`. A Automação vai para o ciano nas três paletas novas porque o violeta dela ficaria perto demais do destaque. Estado (`ok`, `warn`, `danger`) e `read` não mudam com a paleta. O `theme-color` escuro é fixo em `#0D131D`. O `ThemeTokensTest` mede os pares de cada paleta e confere o `theme-color` com o CSS.

### Named Rules

- Todo token tem par claro e escuro. O escuro é escolhido à mão, não é inversão.
- Estado nunca aparece só pela cor.
- Vermelho só para destruir, para SLA estourado e para erro.
- Âmbar só para aviso e nota privada.
- Os pares de texto passam de 4,5:1 nos dois temas, medidos em `tests/Unit/ThemeTokensTest.php`.
- Etiquetas têm 12 tons (`.tag-*`, enum `TagColor`). Os blocos da Automação têm 6 categorias (`--flow-cat-*`). Os gráficos usam `chart-1…6` em ordem fixa, com a cor seguindo a série, e o mapa de calor usa `heat-0…5`.

## Typography

**Onest** é a fonte da interface. Ela tem altura-x alta, aberturas largas, acentos completos e números tabulares. **JetBrains Mono** fica só para protocolo, versão e identificador técnico. As duas vêm por `@fontsource` e são empacotadas pelo Vite, sem CDN.

### Hierarchy

| Papel | Tamanho / linha | Peso |
|---|---|---|
| Display | 32 / 40 | 700 |
| Título de página | 24 / 32 | 600 |
| Título de seção | 20 / 28 | 600 |
| Título | 16 / 24 | 600 |
| Corpo | 14 / 20 | 400 |
| Botão | 14 / 20 | 500 |
| Metadado | 12 / 16 | 400 a 600 |
| Código | 12 / 16 mono | 400 |

### Named Rules

- O piso é 12 px.
- Números (hora, contador, telefone, tabela) usam `tabular-nums`.
- Rótulo de autor da bolha é texto comum, não mono.

## Layout

- **Desktop:** de 1280 a 1920 px.
  - Menu lateral de 240 px com a marca do cliente no topo. No Inbox, ele recolhe para um trilho de 64 px.
  - Inbox: Fila (`clamp(320px, 25vw, 400px)`), conversa (flexível) e detalhes (320 px, alternável).
- **Celular:** 390 px.
  - Barra superior de 56 px e barra inferior de 68 px com Fila, Contatos, Histórico e Mais.
  - Inbox: Fila → conversa → detalhes em folha. Diálogos abrem como folha.
- **Configuração:** um padrão só (`settings-page`), com submenu à esquerda e conteúdo de 720 px em cartões.
- **Espaço:** base de 4 px. Página com 32 px no desktop e 16 px no celular; painel com 20 px.
- **Alvos:** 24 px no desktop e 44 px no toque.

## Elevation & Depth

A profundidade vem de tom e borda; sombra só no que flutua ou se destaca.

### Shadow Vocabulary

- `shadow-1`: botão secundário, campo e card selecionado.
- `shadow-2`: menu, popover, sino e Ctrl+K.
- `shadow-3`: diálogo, toast e folha.

## Motion

- 120 ms: hover e pressionar.
- 200 ms: card que sobe na Fila, bolha nova e toast.
- 320 ms: diálogo e folha.
- Curva: `cubic-bezier(.22, 1, .36, 1)`.
- A Fila e a conversa só se movem quando chega mensagem (View Transitions).
- Com `prefers-reduced-motion: reduce`, tudo cai para 0,01 ms.

## Shapes

Quanto maior o objeto, maior o canto:

- `xs` 4: etiqueta de contato e setor;
- `sm` 8: botão xs, menu e mídia;
- `md` 10: botão, campo e segmentado;
- `lg` 14: card, bolha, cartão e menu;
- `xl` 20: diálogo e folha;
- `full`: selo, pílula e avatar.

## Components

O mapa completo, com Flux ou próprio, está em `docs/redesenho/02-componentes.md`. Resumo:

### Buttons

Flux button. Uma primária por contexto. Secundário com fundo `surface`, borda `line-strong` e `shadow-1`. Sutil para ações de baixo peso. Destrutivo só para apagar. Botão de ícone sempre com nome acessível.

### Fila (signature)

1. **Resumo de urgência:** esperando resposta, fora do SLA (clicável) e espera mais antiga.
2. **Segmentado “Mais urgente / Mais recente”:** padrão urgente, lembrado por pessoa.
3. **Busca.**
4. **Abas:** Todos, Aguardando, Meus e Encerrados.
5. **Chips de etiqueta.**
6. **Grupo recolhido “Na automação”.**
7. **Divisor “Já respondidos”** na ordem urgente.

O card tem três linhas:

- nome e tempo de espera colorido pelo SLA;
- prévia e não lidas;
- estado, setor, até 6 etiquetas e responsável.

O card aberto fica em `surface`, com borda e barra `accent` de 3 px. No compacto, uma linha só, com 44 px.

### Conversa (signature)

- **Cabeçalho:** contato, protocolo, estado, responsável, SLA e as ações Assumir/Transferir/Encerrar (uma primária).
- **Bolhas por autor:** cliente, equipe (com nome), Automação, pelo celular da empresa e nota privada.
- Toda bolha tem hora e, nas da equipe, o tique de enviada, entregue ou lida.
- **Compositor:** em nota privada fica âmbar inteiro. Tem respostas rápidas com “/”, menção com “@”, voz, anexo e citação.

### Chips

Etiqueta de contato retangular e cheia; etiqueta de conversa em pílula com contorno. Selo de status em pílula, com ícone e texto.

### Feedback

- Toast embaixo, no centro, sumindo em 6 s.
- Faixa de aviso no topo da área de conteúdo (desconectado, reconectando, Automação atendendo).
- Diálogo de confirmação só quando há perda, e diz o que se perde: “Isso não pode ser desfeito.”

## Do's and Don'ts

### Do:

- Mostrar o tempo de espera e o estado em todo lugar onde aparece um ticket.
- Usar o vocabulário fixo: Automação, Fila, Histórico, Contatos, Relatórios, Auditoria, Configuração, protocolo, setor, etiqueta, resposta rápida e nota privada.
- Ilustração leve em vazio, primeiros passos e erro, desenhada em SVG com tokens.
- Medir contraste de todo par de texto novo no `ThemeTokensTest`.

### Don't:

- Cor como única pista de estado.
- Vermelho para ação que não destrói.
- Termo técnico em tela de atendente.
- Fonte, ícone ou serviço de terceiros em tempo de execução.
- Confirmação em ação que se desfaz (ideia 1: desfazer em vez de perguntar).
