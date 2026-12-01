# Rodada de debug de 01/12 — design curto

Pedido do dono (01/12/2026): resolver juntos os bugs visuais anotados hoje, o pedido do painel de detalhes e os 3 menores pendentes
da inbox, antes da rodada do impeccable nas outras telas. Componentes do Flux free de preferência.

## Itens e causa raiz (investigada com `superpowers:systematic-debugging`)

1. **Barra lateral sobe com a página** (print 171715, Relatórios rolado). Causa: os gráficos de Relatórios trazem uma
   `<table class="sr-only">` (dados para leitor de tela). `sr-only` limita um bloco a 1 px, mas não a altura de uma tabela, que cresce
   com o conteúdo; posicionada em absoluto perto do fim, ela estende o documento além do `<body>` (medido: documento 3230 px,
   `body` 3183,5 px). A barra do Flux é `position: sticky` dentro da grade do `body`: quando a rolagem passa do fim do `body`, ela é
   empurrada para cima (topo −46,5 px e faixa vazia embaixo). Prova: com a tabela dentro de um `<div class="sr-only">`, o documento
   fica do tamanho do `body` e a barra fica no lugar. Arquivos: `components/{agent-chart,bar-chart,heatmap,trend-chart}.blade.php`.
2. **Auditoria: rótulo da coluna Ação vaza sobre o Ticket.** Causa: `flux:table` é `table-fixed` + `whitespace-nowrap`; a coluna Ação
   tem `w-44` (176 px; no Sistema `w-56`) e o `x-status-badge` é `whitespace-nowrap`. Rótulos como "Automação avisou o cliente do
   encerramento por inatividade" (376 px) estouram a célula.
3. **"Atendimentos anteriores" aberto por padrão e lembrado** (pedido): hoje `:open="false"` e o `x-disclosure` não guarda nada.
4. **Menores da inbox** (`docs/superpowers/menores-pendentes.md`, R2, R5, R7b).

## Decisões do dono (perguntas interativas de 01/12)

- Auditoria: **o selo quebra linha** quando não cabe (colunas mantêm a largura), em Tickets e Sistema; continua o `x-status-badge` da casa.
- Lembrança aberto/fechado **no navegador** (localStorage), para **todos os blocos do painel de detalhes**; só o padrão de
  "Atendimentos anteriores" muda para aberto.
- Os 3 menores entram nesta rodada.

## Approaches

- Barra: (a) tabela dentro de `div.sr-only` — **escolhida**, corrige na origem e vale para os 4 gráficos; (b) `overflow: clip` no
  `body`/main — esconde o sintoma e pode cortar popovers; (c) mexer no sticky do Flux — o Flux está certo, quem quebra é o conteúdo.
- Auditoria: (a) selo quebra linha — **escolhida pelo dono**; (b) `flux:badge` só na Auditoria; (c) rótulos mais curtos.
- Lembrança: (a) localStorage por bloco no próprio `x-disclosure` (`remember="chave"`) — **escolhida**; (b) coluna no usuário.

## Não objetivos

Trocar o `x-status-badge` pelo `flux:badge` no app todo (fica para a rodada do impeccable); mudar textos dos rótulos de auditoria;
lembrar blocos de outras telas.

## Restrições

Alpine no build CSP (nada de método inline em `x-data`/`x-on`: componentes em `resources/js`); `localStorage` sempre em try/catch e a
tela funciona sem ele; sem atalhos de teclado; conferência visual em 720p/1080p/2K, claro e escuro.
