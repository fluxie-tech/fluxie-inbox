# Redesenho 2026-12 · pacote de implementação

Este pacote é para quem vai implementar o redesenho no código (Claude Code ou uma pessoa). Leia este arquivo inteiro antes de abrir os outros.

O desenho de referência está no canvas **“Redesenho do app de atendimento”** (claude.ai). Ele tem três páginas:

1. Ícone, cor e fonte
2. Design system
3. Inbox, com protótipos navegáveis no desktop e no celular

Neste pacote, tudo o que é decisão está escrito, então dá para implementar sem abrir o canvas. O canvas serve para conferir o resultado visual.

## Decisões fechadas

| Assunto | Decisão |
|---|---|
| Ícone do app | Opção A, “Balão com fila”: balão branco com duas barras, sobre um quadrado azul `#1763D1`. Os arquivos prontos estão em `public/`. |
| Paleta | **B · Oceano**: azul `#1763D1` (claro) e `#6FA8FF` (escuro), com neutros azulados. Na mesma mudança, a Automação passa a violeta (`bot`) e o tique de lida passa a azul-petróleo (`read`), para não competirem com o azul de ação. |
| Fonte | **Onest** (interface) e **JetBrains Mono** (protocolo, versão e identificadores). O `laravel-vite-plugin` baixa as duas do Bunny Fonts no build (`vite.config.js`) e o app as serve de `public/build`, sem CDN em tempo de execução, então a CSP não muda. |
| Marca | O app não tem marca própria. Quem usa vê o nome e o logo da empresa cliente; sem logo, aparece um monograma com a inicial. O título da aba segue o formato “(não lidas) Tela · Empresa”. |
| Fila | **“Mais urgente” é a ordem padrão e o diferencial do produto.** O topo da Fila ganha um resumo de urgência e um controle segmentado “Mais urgente / Mais recente” sempre à vista. Detalhes em `03-telas.md`. |
| Ideias | As 7 ideias foram aprovadas e entram como tarefas de código em `04-ideias.md`. |

## Arquivos do pacote

| Arquivo | O que é | O que fazer |
|---|---|---|
| `docs/redesenho/README.md` | Este guia | — |
| `docs/redesenho/01-tokens.md` | Tokens, contraste medido, fontes, etiquetas, Automação e gráficos | Aplicar no `resources/css/app.css` e no `ThemeTokensTest` |
| `resources/css/redesenho-tokens.css` | Os blocos CSS prontos (`@theme`, `.dark`, etiquetas, Automação, fontes) | Copiar para dentro do `app.css`, substituindo os blocos equivalentes, e depois **apagar este arquivo** |
| `docs/redesenho/02-componentes.md` | Componente → Flux ou próprio, com medidas e estados | Implementar ou ajustar cada componente |
| `docs/redesenho/03-telas.md` | Mudanças de layout e de fluxo, tela por tela, com os estados de cada uma | Aplicar tela a tela |
| `docs/redesenho/04-ideias.md` | As 7 funções novas: comportamento, arquivos, dados e testes | Uma PR por ideia |
| `DESIGN.md` (raiz) | Design system. Era o `docs/redesenho/DESIGN-novo.md`; virou o `DESIGN.md` da raiz em 13/12 (Fase 6). O histórico do `DESIGN-novo.md` está em `git log -- docs/redesenho/DESIGN-novo.md`. | Já substituiu o antigo; manter igual ao código |
| `public/favicon.svg`, `favicon.ico`, `apple-touch-icon.png`, `icon-192.png`, `icon-512.png`, `icon-maskable-512.png`, `site.webmanifest` | Ícone do app | Substituem os arquivos do Laravel em `public/`. Ligar o manifest no `<head>` (ver `03-telas.md`, “Shell”). |

`01-tokens.md`, `02-componentes.md`, `03-telas.md` e `04-ideias.md` são o pacote do redesenho (histórico); a fonte atual do design system é o `DESIGN.md` da raiz.

## Ordem de implementação (uma PR por item)

1. **Tokens e fontes.** As fontes vêm do `laravel-vite-plugin` (Bunny Fonts, em `vite.config.js`); não instale pacote de fonte. Troque `@theme` e `.dark`, etiquetas (incluindo o tom novo `oliva` em `App\Enums\TagColor`) e cores da Automação. Atualize `tests/Unit/ThemeTokensTest.php` (lista de tokens e pares). Rode a suíte.
2. **Ícone e `<head>`.** Arquivos de `public/`, link do manifest, `theme-color` e título da aba no formato “(N) Tela · Empresa”.
3. **Componentes base.** Botão, campo, segmentado, menu, diálogo, toast e faixa de aviso: alturas, raios e estados conforme `02-componentes.md`.
4. **Fila.** Resumo de urgência, segmentado de ordem, divisor “Já respondidos”, card de ticket e grupo “Na automação”.
5. **Conversa.** Cabeçalho, bolhas, compositor e painel de detalhes.
6. **Celular do Inbox.** Fila → conversa → detalhes em folha.
7. **Demais telas**, na ordem de `03-telas.md`.
8. **Ideias**, uma PR cada, na ordem de `04-ideias.md`.
9. **DESIGN.md novo.** (feito em 13/12, Fase 6) Vai junto da PR 1 ou da última; o que importa é que ele descreva o que está no código.

## Regras que não mudam

- Interface toda em português do Brasil. O vocabulário é fixo: Automação (nunca “Bot”), Fila, Histórico, Contatos, Relatórios, Auditoria, Configuração, protocolo, setor, etiqueta, resposta rápida e nota privada. Em tela de atendente não entra termo técnico.
- Flux 2 grátis, v2.22.0 (a do `composer.lock`). O que o Flux grátis não tem vira componente próprio, estilizado só por tokens. Nada de fonte, ícone ou serviço de terceiros; os ícones são Heroicons (mini 20 e micro 16).
- WCAG 2.2 AA:
  - texto com no mínimo 12 px;
  - alvo de 24 px no desktop e de 44 px no toque;
  - foco sempre visível (anel de 2 px `accent-content`, afastado 2 px);
  - todo botão de ícone com nome acessível;
  - estado nunca indicado só por cor.
- Cor forte, alerta e confirmação só quando mudam o que a pessoa vai fazer. Vermelho só para ação destrutiva, SLA estourado e erro.
- Testes seguem o `CLAUDE.md`: um teste por comportamento; confira estado, banco ou evento, e não marcação nem CSS.

## Como conferir cada PR

- `ThemeTokensTest` verde: todos os pares de texto passam de 4,5:1 nos dois temas (os valores esperados estão em `01-tokens.md`).
- Compare a tela no claro e no escuro com o quadro equivalente do canvas.
- Com `prefers-reduced-motion: reduce`, nada anima.
- Teclado: Tab percorre a tela inteira e o foco nunca some.
- Celular em 390 px: sem rolagem horizontal, e todo alvo de toque tem 44 px.
