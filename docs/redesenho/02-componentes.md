# 02 · Componentes: Flux ou próprio, medidas e estados

“Flux” é o Flux 2 grátis, v2.22.0. “Próprio” é um componente Blade do app, estilizado só por tokens.

## Estados comuns a todo componente interativo

Cada componente nos estados que a tela usa: padrão, hover, foco visível, ativo, desabilitado, carregando, erro e vazio.

| Estado | Regra |
|---|---|
| Hover | Só com `@media (hover: hover)`, para o fundo não grudar no toque. Primário: `accent-hover`. Secundário e sutil: `muted`. |
| Foco visível | Anel de 2 px em `accent-content`, com `outline-offset` de 2 px. Em lista que corta o anel, use `-2px`. Nunca remova o outline sem pôr outro. |
| Ativo | `translateY(1px)` por 120 ms. |
| Desabilitado | Opacidade de .45, `cursor: not-allowed`, sem sombra e com `aria-disabled` ou `disabled`. Junto, um texto curto explica o motivo. |
| Carregando | Spinner de 16 px no lugar do ícone e o rótulo mantido (“Enviando…”). A largura não muda. O botão fica `disabled`. |
| Erro | Borda `danger` e mensagem de 12 px abaixo, com o ícone `exclamation-circle`. O texto diz o que fazer, não só o que deu errado. |
| Vazio | Ilustração leve (balões em `accent-soft`, SVG inline), título de 16 px e uma frase do que vai acontecer. Ação só se existir uma a fazer. |

## Mapa

| Componente | Base | Arquivo hoje | Medidas e regras |
|---|---|---|---|
| Botão primário, secundário, sutil e destrutivo | **Flux: button** (`primary`, `filled` → secundário, `subtle`, `danger`) | — | 32 px de altura, `radius-md`, 14 px / 500, ícone mini de 16. Tamanhos `xs` (24 px), `sm` (32 px) e base de 40 px só em formulário de página inteira. Uma primária por contexto. O secundário usa fundo `surface`, borda `line-strong` e `shadow-1`. Vermelho só para destruir. |
| Botão de ícone | **Flux: button** com `icon` + `square` | — | 32 × 32 no desktop e 44 × 44 no toque. `aria-label` sempre e tooltip com o mesmo texto. |
| Campo, área de texto e select | **Flux: input / textarea / select / field / label / description / error** | — | 40 px (formulário) ou 32 px (barra de filtro), `radius-md`, borda `line-strong`, `shadow-1`. Foco: borda `accent` e anel. Rótulo de 12 / 600 em `ink-2`. |
| Seleção segmentada | **Flux: radio.group variant="segmented"** | — | Trilho em `muted` com borda `line`. O item ligado fica em `surface` com `shadow-1`. Itens de 26 px no desktop e 40 px no celular (o trilho fica com 44). Usos: Aparência, densidade da Fila, **ordem da Fila**, Mensagem/Nota privada. |
| Abas da Fila e das páginas | **Próprio** (o Flux grátis não tem tabs) | `livewire/inbox/queue.blade.php`, `components/audit-tabs.blade.php` | `role="tablist"`. A aba ativa tem texto `accent-content` e borda inferior de 2 px `accent`. O contador vai numa pílula `muted` (ativa: `accent-soft`). No celular, rola na horizontal e cada aba tem 44 px. |
| Menu e dropdown | **Flux: dropdown + menu** (com `menu.checkbox` e `menu.radio`) | — | `radius-lg`, `shadow-2`, itens de 32 px (no toque, 44). Item destrutivo em `danger`. Atalho de teclado à direita em `ink-3`, só se o atalho existir. |
| Popover (sino, seletor de etiquetas, respostas rápidas) | **Próprio** | `components/popover.blade.php`, `resources/js/popover.js` | O mesmo visual do menu. Fecha com Esc e com clique fora, e o foco volta ao gatilho. |
| Diálogo de confirmação | **Flux: modal** | `components/confirm-dialog.blade.php` | `radius-xl`, `shadow-3`, 440 px. Título em forma de pergunta (“Excluir a resposta rápida “/boleto”?”). Quando há perda, a caixa `danger-soft` diz o que se perde e termina com “Isso não pode ser desfeito.” Botões: Cancelar (sutil) e a ação (danger só se destrói). |
| Toast | **Flux: toast** | — | Fundo `ink`, texto `canvas`, `radius-lg`, `shadow-3`, até 360 px. Aparece embaixo, no centro (no celular, acima do compositor). `role="status"`; erro usa `role="alert"`. Some em 6 s. Ação opcional sublinhada (“Desfazer”, ideia 1). **Toast que fica** (`components/alert-toast.blade.php`): quando o WhatsApp cai ou o servidor fica fora, só some quando a pessoa fecha ou a ocorrência resolve. Aparece uma vez por ocorrência: volta em F5 e em outra aba até ser fechado. O administrador vê “Ver canais”. O som continua. |
| Faixa de aviso | **Flux: callout** | — | Só dentro da conversa, abaixo do cabeçalho: `bot` (Automação atendendo) e `ok` (Encerrado). Ícone de 20, texto de 14 e ação à direita em botão `xs` secundário. Não há faixa global: nada no topo empurra o layout. WhatsApp desconectado, SLA estourado e queda do servidor são estado no sino e toast (ver Sino e Toast); `livewire/alerts/banner.blade.php` não desenha nada, só publica esse estado. |
| Avatar com selo de canal | **Flux: avatar** + próprio | `components/avatar.blade.php`, `livewire/inbox/queue-avatar.blade.php` | Tamanhos 24, 36 (card), 40 (cabeçalho), 48 e 72 (detalhes). Sem foto: iniciais com cor estável derivada do nome, usando os 12 tons de etiqueta (`tag-bg`/`tag-fg`). Selo de canal de 16 px no canto inferior direito, com anel `surface`. Equipe online: ponto `ok` de 10 px. |
| Selo de status | **Flux: badge** | `components/status-badge.blade.php` | 20 px, pílula, 12 / 500, ícone micro de 12. Pendente → **Na automação** (`bot`), Aguardando (`warn`, relógio), Em atendimento (`accent`, balões), Encerrado (`ok`, check). |
| Selo de não lidas | **Flux: badge** | `components/unread-badge.blade.php` | Mínimo de 20 px, `accent`/`accent-foreground`, 12 / 600, tabular. 99+ no máximo. Leitor de tela: “N não lidas”. |
| Tempo de espera | **Próprio** | dentro do `queue-card` | 12 / 600, tabular. Dentro do SLA: texto `ok`, sem fundo. A 80 %: `warn` sobre `warn-soft`, com `clock`. Estourado: `danger` sobre `danger-soft`, com `exclamation-triangle`. Já respondido: “respondido” em `ink-3`. Leitor de tela: “N min de espera”. |
| Etiqueta | **Próprio** | `components/tag-chip.blade.php` | Contato: retangular `radius-xs`, cheia. Conversa: pílula com contorno `tag-line`. Altura de 20, 12 / 500. O botão “×” tem 16 px visuais e `aria-label` “Tirar etiqueta X”. Mais que 6 na Fila vira “+N”. |
| Seletor de etiquetas | **Flux: dropdown + menu.checkbox** | `components/tag-picker.blade.php` | Busca no topo, caixas de marcar e “Criar etiqueta "…"” no fim, só para quem pode criar. |
| **Resumo de urgência da Fila** (novo) | **Próprio** | `livewire/inbox/queue.blade.php` | Ver `03-telas.md` › Fila. Três números em 14 / 700, tabulares: esperando resposta, fora do SLA (`danger`, clicável) e espera mais antiga. `role="status"`, atualizado em tempo real. |
| **Divisor “Já respondidos”** (novo) | **Próprio** | idem | 12 / 600 `ink-3` com uma linha `line` até o fim. Aparece só na ordem “Mais urgente”, entre quem espera resposta e quem já foi respondido. |
| Card de ticket | **Próprio** | `livewire/inbox/queue-card.blade.php`, classes `.queue-card` | Ver a tabela própria abaixo. |
| Grupo “Na automação” | **Próprio** | `queue.blade.php` | Botão de largura total no topo da lista, fundo `bot-soft`, borda tracejada `bot`, ícone `cpu-chip`, contagem e chevron. Começa recolhido, com `aria-expanded`. Os cards dentro ficam sem a linha de metadados. |
| Bolhas | **Próprio** | `livewire/inbox/messages.blade.php`, `.bubble*` no app.css | Ver a tabela própria abaixo. |
| Compositor | **Próprio** (com Flux: textarea e button) | `livewire/inbox/partials/composer.blade.php`, `composer-mode.js` | Ver a tabela própria abaixo. |
| Sino de alertas | **Flux: dropdown** + próprio | `livewire/alerts/*`, `bell-seen.js` | Número `accent` (pílula) com os alertas não vistos (“9+” no máximo) e ponto vermelho de 8 px com qualquer estado de “Agora”, separados. Nome acessível: “N alertas não vistos” (“1 alerta não visto”) e “problema ativo”. O painel tem duas seções: **“Agora”**, o que continua errado (WhatsApp desconectado com “Silenciar som 15 min / 1 h” e, para o administrador, “Ver canais”; conversas fora do SLA com “Abrir na Fila”; “Sem conexão com o servidor” depois de 30 s), que some sozinho ao resolver, sem “lido” nem “Dispensar”; e **“Recentes”**, os últimos 20 de até 7 dias, com ícone de tipo, frase e “há N min”. “Reconectando” (primeiros 30 s) não acende nada. Rodapé com o estado do som. |
| Busca Ctrl+K | **Próprio** (Flux: modal; command é Pro) | `livewire/search/palette.blade.php`, `command-palette.js` | 560 px, campo grande sem borda e grupos Contatos e Tickets (Ações entra com a ideia 4). Destaque do trecho digitado em 600. Rodapé com as teclas. |
| Skeleton | **Flux: skeleton** | `components/skeleton-rows.blade.php` | Fila: avatar e duas barras. Conversa: bolhas alternadas. Brilho de 1,4 s, que para com reduced-motion. |
| Estado vazio | **Próprio** | `components/empty-state.blade.php` | Ilustração SVG inline em `accent-soft`/`line-strong` (sem imagem externa), título de 16 / 600 e frase de 14 em `ink-2`. |
| Menu lateral (desktop) | **Flux: sidebar + navlist** | `layouts/app/sidebar.blade.php` | 240 px. No topo, a empresa: logo ou monograma, com nome e “Pessoa · Papel”. Logo abaixo, a busca (“Buscar” com `Ctrl K`). Grupos Atendimento (Fila, Contatos, Histórico), Acompanhamento (Equipe, Relatórios, Automação, Auditoria) e Configuração embaixo. O item ativo fica em `surface` com borda, `shadow-1` e ícone `accent`. No Inbox, ele recolhe para um **trilho de 56 px** (só ícones, com tooltip). |
| Barra inferior (celular) | **Próprio** | idem | 68 px e 4 destinos: Fila (com selo vermelho de atrasados), Contatos, Histórico e Mais. Em “Mais” ficam Equipe, Relatórios, Auditoria, Configuração e Minha conta (a Automação não abre no celular). Barra superior de 56 px com monograma, título, busca e sino. |
| Folha (celular) | **Próprio** (Flux: modal com `variant="flyout"` e `position="bottom"` se servir; senão próprio) | — | `radius-xl` só no topo, alça de 40 × 4, até 88 % da altura, véu `overlay`. Fecha com arrasto para baixo, toque no véu ou botão “Fechar”. |
| Tabela (Equipe, Usuários, Auditoria, Histórico) | **Flux: table** | — | Cabeçalho de 12 / 600 em `ink-3` sobre `canvas`, linhas de 44 px e números tabulares. Ações por linha num botão de ícone com menu. No celular, a linha vira um card. |
| Cartão de número (Relatórios, Equipe) | **Flux: card** + próprio | `components/stat.blade.php` | Rótulo de 12 em `ink-3`, número de 24 / 600 tabular e variação com ícone de seta e texto (“+12 % na semana”), nunca só cor. |
| Gráficos | **Próprio** (chart é Pro) | `components/bar-chart.blade.php`, `trend-chart.blade.php`, `agent-chart.blade.php`, `heatmap.blade.php` | Cores `chart-*` e `heat-*`. Barras finas com ponta arredondada de 4 px na ponta de dado. Linha de 2 px. Tooltip no hover em todo gráfico. Legenda com 2 séries ou mais, e rótulo direto em até 4. Sempre há uma tabela alternativa (`<details>`, “Ver como tabela”). |

## Card de ticket

O card tem três linhas e o avatar fica à esquerda.

| Linha | Conteúdo | Regras |
|---|---|---|
| 1 | Nome (14 / 600, truncado) · tempo de espera à direita | O tempo usa as cores de SLA descritas acima, sempre com número |
| 2 | Prévia da última mensagem (14 / 400, `ink-2`; não lido: `ink`) · selo de não lidas | “Você: …” quando a última é da equipe. Cliente digitando: “digitando…” em `accent-content` itálico, com três pontos animados |
| 3 | Estado · setor (`radius-xs`, borda `line`) · até 6 etiquetas · responsável (`user` + nome; “Você” quando é a pessoa) | No modo **compacto** esta linha some e as linhas 1 e 2 viram uma só (44 px de altura) |

- **Selecionado** (`aria-current="true"`): fundo `surface`, borda `line`, `shadow-1` e barra de 3 px `accent` à esquerda.
- **Hover:** `muted`.
- **Foco:** anel por dentro (`-2px`).
- Leitor de tela: o card é um `<button>` cujo texto inclui o tempo (“42 min de espera”) e as não lidas (“4 não lidas”).

## Bolhas

| Autor | Fundo | Rótulo acima | Lado |
|---|---|---|---|
| Cliente | `surface` + borda `line` | — (nome só em grupo) | Esquerda |
| Equipe | `bubble-out` | Nome de quem enviou (12, `ink-3`). Repete só quando muda o autor | Direita |
| Automação | `bot-soft` + borda `bot` a 25 % | `cpu-chip` + “Automação” em `bot` | Direita |
| Pelo celular da empresa | `surface` + borda tracejada de 1,5 px `line-strong` | `device-phone-mobile` + “Pelo celular da empresa” | Direita |
| Nota privada | `warn-soft` + borda `warn-line` | `lock-closed` + “Nota privada · Nome · só a equipe vê” | Centro, 86 % da largura |

- **Tipos de mensagem:**
  - texto;
  - foto (até 240 px de largura, `radius-md` por dentro);
  - vídeo vertical e horizontal (play de 44 px e duração sobreposta);
  - áudio (play redondo `accent`, onda em `accent`, duração, velocidade 1×/1,5×/2×);
  - documento (ícone de 40 × 48 em `danger-soft` para PDF, nome, “PDF · 182 KB · 1 página”, botão “Baixar”);
  - figurinha (sem bolha, 112 px);
  - localização (mapa estático desenhado e endereço);
  - contato (avatar, nome, telefone e botão “Conversar”);
  - visualização única (ícone “1” tracejado e “Só abre no celular da empresa”);
  - citação (caixa interna com o nome em `quote`);
  - reação (pílula sobreposta à borda de baixo);
  - editada (“editada ·” antes da hora);
  - apagada (bolha tracejada, `no-symbol` e texto em itálico `ink-3`).
- **Rodapé de toda bolha:** a hora (12, tabular, `ink-3`) e, nas da equipe, o estado da entrega:
  - Enviando: `clock`;
  - Enviada: um tique;
  - Entregue: dois tiques;
  - Lida: dois tiques em `read`;
  - Falhou: `exclamation-circle` `danger`, com “Não foi enviada. Tentar de novo” logo abaixo.

  Cada tique tem texto para leitor de tela.
- **Eventos de sistema** (transferência, assumiu, encerrou): linha central de 12 px `ink-3`, com ícone micro e hora.
- **Divisor de dia:** pílula `surface` com borda, 12 / 600.

## Compositor

- **Topo:**
  - segmentado “Mensagem / Nota privada”;
  - à direita, a dica “Enter envia · Shift+Enter quebra a linha” (em nota: “Só a equipe vê”, em `warn`, 600).
- **Em nota privada**, a caixa inteira fica `warn-soft` com borda `warn-line`, e o botão diz “Salvar nota”. Não dá para confundir o que vai para o cliente.
- **Barra:** Anexar, Emoji, Respostas rápidas (`bolt`, ou “/” no início do texto), Mencionar (`at-symbol`, ou “@”, só em nota), Gravar áudio e Enviar (primário, desabilitado com texto vazio).
- **Respostas rápidas:** popover acima da caixa, com o atalho em mono `accent-content` e o texto truncado. Setas navegam, Enter insere e Esc fecha.
- **Respondendo citando:** faixa `muted` acima do texto com “Respondendo a Nome”, a prévia e “×”. Anexos aparecem como chips com nome, tamanho e “×”.
- **Gravando:** a barra troca por Descartar, ponto pulsante `accent`, tempo, onda e “Enviar áudio”.
- **Sem responsável e com colega na conversa:** linha “Assuma o ticket para responder. Paula também está aqui.” com o botão Assumir. Sem colega, enviar já assume (é o comportamento atual: `ReplyClaim`).
- **Celular:** uma linha só, com anexar, texto, respostas rápidas e microfone (troca por enviar redondo quando há texto). Todos os alvos têm 44 px.
