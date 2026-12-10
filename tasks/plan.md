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
