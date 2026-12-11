# Botões da interface

Só `flux:button` (Flux grátis; o botão do Pro é o mesmo). O `x-ui.button` próprio foi removido; um teste (`tests/Unit/ViewConventionsTest.php`) impede a volta.

## Quando usar cada variante

| Variante | Uso | Exemplo |
|---|---|---|
| `primary` | **A** ação principal da tela ou da seção. No máximo uma por contexto. | "Nova conversa", "Assumir", "Salvar contato", "Entrar" |
| `filled` | Ação secundária com peso (precisa se destacar do fundo, ou vem em grupo). | "Reconectar", "Editar contato" (em `flux:button.group`) |
| `subtle` | Ação secundária discreta, linha densa, cancelar. | "Cancelar", "Detalhes", filtros |
| `ghost` | Ação terciária sem borda nem fundo. | "Apagar canal" |
| `danger` | **Só** ação destrutiva ou de alerta crítico. | "Apagar", "Abrir atendimento" (aviso de SLA estourado) |

Vermelho é só para SLA estourado e erro: `danger` não serve de "destaque".

## Tamanho (decidido em 01/12/2026)

- **`sm` (32 px) em toda tela do app**, inclusive a ação principal ("Novo contato", "Salvar alterações", "Nova conversa").
- **`xs` (24 px)** só em ação de linha de lista densa (subir, descer, renomear, apagar) e em faixas de aviso.
- **Sem `size` (40 px)** só nas telas de entrada (`pages/auth`), de instalação (`livewire/setup`), de erro e no compositor da
  conversa, onde o botão acompanha o campo de texto. `ViewConventionsTest::test_botao_de_40px_so_onde_a_regra_permite` trava isso.

## Alvo de toque (44 px)

No toque (`@media (hover: none)`, no fim do `app.css`) o CSS leva a 44 px o que o blade declara menor; **o blade não troca `size`**: escreva o tamanho de desktop e deixe o CSS cuidar do resto.

- `sm` (32) e botão de ícone (`size-10`, `w-8`) passam a 44; campo `size="sm"` e de 40 px passam a 44 de altura.
- `xs` (24), o resumo "fora do SLA" (`.urg-overdue`), "Abrir" da faixa, o menu e o reenvio da bolha, os botões do player de áudio e do cartão de documento ganham a área de 44 por um `::before` transparente: o que se vê não muda, só onde o dedo acerta. Botão pequeno novo entra na lista do `app.css` (ou usa `xs`).
- A faixa de aviso encosta no cabeçalho (`z-10`): lá a área sobe só até o topo da linha e o resto vai para baixo.
- Cabeçalhos de bloco do painel de detalhes (`summary.min-h-9`) e o botão do usuário no menu lateral passam a 44 com `min-height`.
- Exceção decidida: o controle segmentado (abas da Fila, Mensagem/Nota privada) tem trilho de 44 e itens de 40; o item do Flux tem `overflow-hidden!`, então a área extra não cabe num `::before`.
- Como conferir: emulação de toque no Chrome (a regra só vale com `pointer: coarse`) e `elementFromPoint` nas bordas dos 44 px.

## Tabela que vira card (`.table-cards`)

Para listas com várias colunas que não cabem no celular (Contatos; depois Histórico, Equipe, Auditoria e Configuração). É a mesma `flux:table`, sem segunda marcação (nada de lista e tabela duplicadas). Modelo: `resources/views/livewire/contacts/index.blade.php`.

- **Abaixo de `lg`** (1023 px e menos, o layout de celular) o `app.css` esconde o cabeçalho (só leitor de tela) e cada linha vira um card: 1ª célula e a última na primeira linha (título e ação), as do meio na largura toda. De `lg` para cima é a tabela de sempre.
- **`role` explícito** em `<table>` (`table`), `<thead>`/`<tbody>` (`rowgroup`), `<tr>` (`row`) e `<th>`/`<td>` (`columnheader`/`cell`): com o `display` trocado o Safari perde a semântica. O `flux:table`, `.rows`, `.row`, `.column` e `.cell` repassam `role` ao HTML; o `flux:table.columns` não repassa ao `<tr>`, então o `<thead>` é escrito à mão (`data-flux-columns`).
- Classes do Flux com `!important` (`px-4!`) levam o prefixo `lg:`, para não brigar com o card.
- **Ação de linha só com ícone**: no card o botão que disputa espaço com o nome vira ícone (`livewire.contacts.chat-button` com `iconOnly`: texto em `max-lg:sr-only`, `aria-label` "Conversar com <nome>" e `title`); a partir de `lg` volta o texto.
- **Rótulo da célula**: `<span class="table-cards-label" aria-hidden="true">Telefone</span>` antes do valor; só aparece no card (o leitor de tela já tem o cabeçalho).
- **Célula sem conteúdo** (ex.: contato sem etiqueta): `data-empty` nela, para não deixar uma linha vazia no card.
- **Linha inteira como alvo**: botão com `after:absolute after:inset-0` na 1ª célula e `relative` na linha; ações da linha numa célula com `relative z-10`. No toque o botão leva `[@media(hover:none)]:min-h-11` (44 px).
- A caixa da tabela (`overflow-hidden rounded-xl border`) é só de `lg` para cima (`lg:`): abaixo disso os cards têm a própria borda.
- Conferir: árvore de acessibilidade do DevTools (`take_snapshot` com `verbose`) mostra tabela, linhas e células abaixo de `lg`, a 390 e a 768 com toque.

## Campo na mesma linha de um botão

Campo e select que dividem a linha com um botão usam `size="sm"` (32 px, `radius-md`), a altura do botão: "Criar setor", "Adicionar"
(feriado), painéis Transferir/Encerrar, busca de Contatos. Formulário de página inteira, sem botão na linha, mantém o campo de
40 px. Ícone de 24 px numa linha de campos de 32 fica centrado (`items-center`).

## Ícone

- Botão só de ícone é sempre quadrado (o Flux faz sozinho sem texto; com texto curto como "B", usar `square`), `subtle`, 32 px em
  barras e 24 px em linhas, com `aria-label` e dica no mouse (`title` ou `tooltip`; nunca `tooltip` em gatilho de `flux:dropdown`,
  que dá `InvalidStateError` no Esc).
- Nada de ícone desenhado como texto ("+", "−"): usar `icon="plus"`/`icon="minus"`.
- Lixeira e outras ações destrutivas de linha: cinza em repouso e vermelha ao apontar ou focar
  (`class="hover:text-danger! focus-visible:text-danger!"`); a confirmação continua.

## Regras

- **Ícone sem texto** sempre com `aria-label` e, quando couber, `tooltip` (o tooltip só aparece com mouse: o `aria-label` é o que vale em toque e leitor de tela).
- **Ações vizinhas** usam `flux:button.group` com `variant="filled"` ou `outline` (as variantes `subtle` e `ghost` não se colam).
- **Carregamento**: `flux:button` com `wire:click` ou `type="submit"` já mostra o spinner e bloqueia o clique; não repetir com `wire:loading` à mão, só `wire:loading.attr="disabled"` quando o botão faz uma chamada longa e há outras ações na tela. Exceção: o Reenviar e os Cancelar/Salvar da edição na bolha são `<button>` crus (`.bubble-action`), pelo peso do HTML por bolha (decisão do dono, 06/12); o Reenviar perde o spinner, e o toque em dobro é barrado no servidor pela trava por `updated_at` de `ResendTicketMessage`.
- **Destrutivo** pede confirmação (`wire:confirm`) e usa o texto do que será perdido.
- Mantém `wire:click`, `wire:confirm`, `x-on:click`, `data-testid`/`data-test` ao trocar o componente.
- `<button>` cru só para **gatilho interno** (abas `role="tab"`, itens de menu e de lista selecionável, controles do Alpine). Os que sobram estão listados em `ViewConventionsTest` com o motivo; mudar a lista é uma decisão, não um acaso. O nome do cabeçalho da conversa é outro (`<button>` sobre o título, só abaixo de `lg`, que abre os detalhes; o menu ⋮ tem o mesmo caminho). A bolha da conversa é a outra exceção aprovada (botão mínimo do menu, Reenviar e edição), contada em `ViewConventionsTest`.
- Cru que precisa parecer Flux copia as proporções do componente grátis equivalente (ex.: "Responder | Nota privada" usa o desenho do
  `flux:radio.group variant="segmented"`: trilho `h-8 rounded-lg bg-muted p-[3px]`, opção `rounded-md px-3 text-sm font-medium`,
  escolhida em `bg-surface shadow-xs`). Os componentes Pro (fluxui.dev) servem só de referência visual; nunca copiar o código deles.
- Arquivo: `<x-file-picker>` (botão `outline sm` + nome do arquivo em português), nunca o `input type="file"` nativo, que mostra o
  rótulo na língua do navegador ("Choose file").

## Migração do `x-ui.button`

`primary` → `variant="primary"`; `secondary` → `variant="filled"`; `ghost` → `variant="ghost"`; `type` e `wire:*` ficam como estavam.
