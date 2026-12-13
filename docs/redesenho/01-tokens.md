# 01 · Tokens, fontes e cores de apoio

O código pronto está em `resources/css/redesenho-tokens.css`. Este arquivo explica onde cada bloco entra e o que testar.

## 1. Onde entra cada bloco no `resources/css/app.css`

1. **Imports de fonte:** as 3 linhas `@import '@fontsource…'` vão logo depois de `@import '../../vendor/livewire/flux/dist/flux.css';`. Antes, rode `npm i @fontsource-variable/onest @fontsource/jetbrains-mono`. O Vite copia os `.woff2` para `public/build`, que é a mesma origem do app, então a CSP (`font-src 'self'`) não precisa mudar.
2. **`@theme { … }`:** substitui o bloco `@theme` inteiro. Os nomes antigos continuam todos. Entram estes novos:
   - `line-strong`, `accent-hover`, `ok-soft`, `danger-soft`, `bot-soft`;
   - `chart-1…6` e `heat-0…5`;
   - `radius-*`, `shadow-1…3`, `duration-fast` e `duration-medium`.
3. **`@layer theme { .dark { … } }`:** substitui o bloco `.dark` atual.
4. **Etiquetas:** substitua as linhas `.tag-*` atuais pelas 12 do arquivo e acrescente `case OLIVA = 'oliva';` em `App\Enums\TagColor`. Ele entra antes de `ARDOSIA`, para a ordem das amostras ficar igual à do canvas. Confira se o seletor de cor de etiqueta (Configuração › Etiquetas) lista o tom novo.
5. **Categorias da Automação:** troque os 12 valores `--flow-cat-*`. Fala (violeta) e Ação (petróleo) deixam de se confundir com o azul de seleção.
6. **Inter:** apague o bloco “Variantes da Inter: cv05/cv08”. A Onest já separa `l`, `I` e `1`.

## 2. Tabela de tokens

| Token | Claro | Escuro | Papel |
|---|---|---|---|
| `ink` | `#0F1B2D` | `#EEF3FA` | Texto principal |
| `ink-2` | `#3D4A5E` | `#C3CDDB` | Texto secundário, prévia da mensagem |
| `ink-3` | `#566478` | `#93A0B4` | Metadado, hora, rótulo de campo |
| `line` | `#DFE6EF` | `#283346` | Borda e divisória |
| `line-strong` (novo) | `#C3CEDC` | `#3A475D` | Borda de campo e de botão secundário |
| `canvas` | `#F4F7FB` | `#0D131D` | Fundo da página e do menu |
| `surface` | `#FFFFFF` | `#151D2A` | Cartão, painel, campo, bolha do cliente |
| `muted` | `#EAF0F7` | `#1E2838` | Hover, selo neutro, trilho |
| `accent` | `#1763D1` | `#6FA8FF` | Ação primária, seleção, não lidas |
| `accent-hover` (novo) | `#1354B5` | `#8AB9FF` | Hover do primário |
| `accent-content` | `#1450AB` | `#8DBBFF` | Texto, link e ícone de destaque; anel de foco. No canvas aparece como `accent-ink` |
| `accent-foreground` | `#FFFFFF` | `#06172F` | Texto sobre `accent` |
| `accent-soft` | `#E3EEFF` | `#14284A` | Fundo de item ativo e de selo de destaque |
| `bubble-out` | `#DDEBFF` | `#1B3358` | Bolha da equipe |
| `talk` | `#F4F7FB` | `#0D131D` | Fundo da conversa |
| `quote` | `#1450AB` | `#8DBBFF` | Nome na citação |
| `ok` / `ok-soft` (novo) | `#13703A` / `#E5F4EB` | `#5CD38C` / `#10291D` | Conectado, dentro do SLA |
| `warn` / `warn-soft` / `warn-line` | `#8A4B00` / `#FFF3D6` / `#E9B44C` | `#F4B547` / `#33260A` / `#7A5714` | Aviso, SLA a 80 %, nota privada |
| `warn-foreground` | `#FFFFFF` | `#0D131D` | Texto sobre `warn` |
| `danger` / `danger-soft` (novo) | `#BE1E2D` / `#FDECEC` | `#FF7B7B` / `#3A1518` | SLA estourado, erro, ação destrutiva |
| `danger-foreground` | `#FFFFFF` | `#1B0A0C` | Texto sobre `danger` |
| `bot` / `bot-soft` (novo) | `#6440C4` / `#F0EBFF` | `#B9A4FF` / `#2A2147` | Automação: selo, bolha, autor |
| `read` | `#006A8E` | `#5CC8F0` | Tique de lida |

Gráficos: `chart-1…6`, em ordem fixa:

- claro: `#1763D1`, `#E0731F`, `#0E9488`, `#7B4FD9`, `#D9478A`, `#8A9A10`;
- escuro: `#4F86EC`, `#D9752A`, `#1B9C8E`, `#8F78F5`, `#DB5596`, `#8E9E1C`.

A paleta foi validada em faixa de luminosidade, croma mínimo, separação para daltonismo entre vizinhos e 3:1 contra a superfície. Mapa de calor: `heat-0…5`, um tom só (azul), do claro ao escuro.

Regras dos gráficos:

- A cor segue a série (o setor ou a pessoa), nunca a posição. Um filtro que tira séries não repinta as que ficam.
- Mais de 6 séries viram “Outros”.
- Verde, âmbar e vermelho de estado nunca entram como série.
- Legenda e rótulo direto usam `ink`/`ink-2`, nunca a cor da série.

## 3. Contraste medido (WCAG 2.2, fórmula de luminância relativa)

| Par | Claro | Escuro |
|---|---|---|
| `ink` / `canvas` | 16,09:1 | 16,70:1 |
| `ink` / `surface` | 17,28:1 | 15,18:1 |
| `ink-2` / `surface` | 8,98:1 | 10,54:1 |
| `ink-3` / `surface` | 6,02:1 | 6,39:1 |
| `ink-3` / `canvas` | 5,60:1 | 7,03:1 |
| `ink-3` / `muted` | 5,25:1 | 5,60:1 |
| `accent-foreground` / `accent` | 5,61:1 | 7,45:1 |
| `accent-foreground` / `accent-hover` | 7,09:1 | 8,93:1 |
| `accent-content` / `surface` | 7,59:1 | 8,61:1 |
| `accent-content` / `accent-soft` | 6,49:1 | 7,46:1 |
| `ink` / `bubble-out` | 14,32:1 | 11,34:1 |
| `ink-3` / `bubble-out` | 4,99:1 | 4,77:1 |
| `quote` / `surface` | 7,59:1 | 8,61:1 |
| `ink` / `warn-soft` | 15,67:1 | 13,24:1 |
| `warn` / `warn-soft` | 6,17:1 | 8,12:1 |
| `warn-foreground` / `warn` | 6,80:1 | 10,24:1 |
| `ok` / `ok-soft` | 5,42:1 | 8,22:1 |
| `ok` / `surface` | 6,16:1 | 8,99:1 |
| `danger` / `danger-soft` | 5,39:1 | 6,44:1 |
| `danger` / `surface` | 6,15:1 | 6,75:1 |
| `danger-foreground` / `danger` | 6,15:1 | 7,64:1 |
| `bot` / `bot-soft` | 5,87:1 | 6,98:1 |
| `bot` / `surface` | 6,84:1 | 7,91:1 |
| `ink` / `bot-soft` | 14,84:1 | 13,39:1 |
| `read` / `bubble-out` | 5,04:1 | 6,61:1 |
| `read` / `surface` | 6,08:1 | 8,84:1 |

Todos os pares de texto passam de 4,5:1. O tique de lida é ícone (o mínimo é 3:1) e passa de 4,5:1 mesmo assim.

### Atualizar `tests/Unit/ThemeTokensTest.php`

- Em `TOKENS`, acrescente `line-strong`, `accent-hover`, `ok-soft`, `danger-soft` e `bot-soft`.
- Acrescente aos pares medidos:
  - `accent-foreground/accent-hover`
  - `ok/ok-soft`
  - `danger/danger-soft`
  - `bot/bot-soft`
  - `ink/bot-soft`
  - `read/bubble-out`
- O teste de etiquetas percorre `TagColor::cases()`, então o `oliva` entra sozinho depois do case novo.

## 4. Etiquetas (12 tons)

Formato: fundo / texto / contorno. O chip do contato é retangular (`radius-xs`) e cheio. O da conversa é uma pílula com contorno `tag-line` e fundo a 70 %.

| Tom | Claro | Escuro |
|---|---|---|
| Azul | `#D8EDFF` / `#0B4C92` / `#90BAF1` | `#182E4B` / `#A9D4FF` / `#39659B` |
| Céu | `#CEF2FF` / `#005785` / `#78C2E6` | `#003346` / `#91DDFF` / `#006D91` |
| Anil | `#E2EAFF` / `#3B4392` / `#A6B3F1` | `#252B4C` / `#BFCDFF` / `#535D9C` |
| Violeta | `#EDE6FF` / `#543A8B` / `#BBACEB` | `#302749` / `#D5C6FF` / `#685796` |
| Lilás | `#F7E3FF` / `#67327D` / `#CDA6DF` | `#392442` / `#E8C0FA` / `#79508A` |
| Fúcsia | `#FFE0F7` / `#752B69` / `#DCA2CE` | `#40213A` / `#F7BBE9` / `#864C7A` |
| Rosa | `#FFDFEA` / `#81254A` / `#E89FB5` | `#46202D` / `#FFB9CE` / `#904961` |
| Turquesa | `#CBF6EF` / `#006256` / `#6FCABF` | `#003732` / `#89E5D9` / `#00756B` |
| Ciano | `#CAF4FC` / `#005D74` / `#6CC7D7` | `#00353E` / `#86E2F2` / `#007283` |
| Oliva (novo) | `#EAEFCD` / `#4C5400` / `#B5BF7B` | `#2D3108` / `#CFD994` / `#62691B` |
| Ardósia | `#E2E9F0` / `#434E5B` / `#AEB9C4` | `#2C3136` / `#CBD6E1` / `#606A74` |
| Pedra | `#EDE7DF` / `#564B3E` / `#C0B5AA` | `#342F2A` / `#DDD2C6` / `#71675D` |

O texto sobre o fundo passa de 6:1 nos dois temas em todos os tons.

Os contornos foram escurecidos até 3:1 sobre `surface` (decisão de 10/12/2026): o contorno é o que diferencia a etiqueta da conversa da do contato. Mesmo matiz, misturado com o próprio texto do tom.

## 5. Categorias de bloco da Automação

Elas pintam o ícone do bloco e o fundo dele (o tom a 10–15 %). Cada categoria tem sempre ícone e título; a cor é só reforço.

| Categoria | Ícone (Heroicons mini) | Claro | Escuro |
|---|---|---|---|
| Início | `play-circle` | `#137738` | `#8CD19A` |
| Fala | `chat-bubble-left-ellipsis` | `#6453A7` | `#BCB2FC` |
| Espera | `clock` | `#8D5500` | `#E5B46F` |
| Lógica | `arrows-right-left` | `#1666AA` | `#89C3FE` |
| Ação | `bolt` | `#007686` | `#5FD1DD` |
| Fim | `stop-circle` | `#6E5F63` | `#C7BABD` |

## 6. Tipografia

| Papel | Tamanho / linha | Peso | Uso |
|---|---|---|---|
| Display | 32 / 40 | 700 | Login, estado vazio grande, instalação |
| Título de página | 24 / 32 | 600 | Um por tela |
| Título de seção | 20 / 28 | 600 | Cabeçalho de painel largo, diálogo grande |
| Título | 16 / 24 | 600 | Nome do contato na conversa, título de painel |
| Corpo | 14 / 20 | 400 (botão 500, nome no card 600) | Mensagens, campos, botões |
| Metadado | 12 / 16 | 400–600 | Hora, selo, rótulo. É o piso do sistema |
| Código | 12 / 16 mono | 400 | Protocolo, versão, identificador |

Números (hora, contador, telefone, tabela) usam `tabular-nums`. A monoespaçada deixa de ser usada no rótulo de autor das bolhas, que passa a ser texto comum em 12 px.

## 7. Raio, espaço, sombra e movimento

- **Raio:**
  - `xs` 4: etiqueta de contato e setor;
  - `sm` 8: botão xs, item de menu, mídia;
  - `md` 10: botão, campo, segmentado;
  - `lg` 14: card da Fila, bolha, cartão, menu;
  - `xl` 20: diálogo e folha do celular;
  - `full`: selo, pílula e avatar.
- **Espaço:** base de 4 px.
  - Card da Fila: 10 × 12 no confortável e 6 × 10 no compacto.
  - Painel: 20.
  - Página: 32 no desktop e 16 no celular.
- **Sombra:** só no que flutua ou se destaca.
  - `shadow-1`: botão secundário, campo, card selecionado;
  - `shadow-2`: menu, popover, sino, Ctrl+K;
  - `shadow-3`: diálogo, toast, folha do celular.
- **Movimento:**
  - `duration-fast` 120 ms: hover e pressionar;
  - `duration-fast` 200 ms: card que sobe na Fila, bolha nova, toast;
  - `duration-medium` 320 ms: diálogo e folha entrando.
  - Curva: `ease-out`.
  - A regra global de `prefers-reduced-motion` continua. “Digitando…” fica parado e o skeleton para de brilhar.
