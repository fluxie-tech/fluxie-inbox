# Evolução da interface: correções da crítica e melhorias maiores

Data: 30/11/2026. Branch: `feat/ui-evolucao`. Um PR só ao final, com todas as fatias.

## Intenção

A crítica de UI/UX de 30/11/2026 deu 28/40 ao produto: base sólida, problemas de detalhe concentrados na tela onde o atendente
passa o dia (a conversa aberta) e na confiança do supervisor nos números. O dono aprovou, por perguntas e por duas páginas de
antes/depois, cinco correções e um conjunto de melhorias maiores. O objetivo é o mesmo do `PRODUCT.md`: a fila não esquece
ninguém, o atendente responde sem atrito e o supervisor confia no que vê.

`PRODUCT.md` e `DESIGN.md` (raiz) são as referências de produto e de visual; este branch os atualiza onde as regras mudam.

## Objetivos

1. Na conversa, saber quem falou e quando sem depender do alinhamento, nos dois temas e em 720p, 1080p e 2K.
2. Uma faixa de aviso só, por prioridade, que não grite mais por uma queda passageira do que por um atraso real.
3. O painel de detalhes mostra primeiro o que o atendente usa.
4. Relatórios sem contradição, com gráficos que ajudem a escalar a equipe e acompanhar o SLA.
5. Login com o contato certo em cada instalação.
6. Tipografia, layout em telas grandes, áudio, movimento e densidade da fila nas formas aprovadas abaixo.

## Não-objetivos

- Atalhos de teclado na fila (J/K, A, E): recusados pelo dono.
- Celular: fora do escopo do produto desde 23/11.
- Trocar a família de fonte, a paleta zinco ou o mundo visual do `DESIGN.md`.
- Flux Pro (gráficos pagos) e bibliotecas novas de gráfico ou de áudio.

## Anti-objetivos

- Cor de estado usada como enfeite, ou vermelho para o que não é atraso, erro ou destruição.
- Esconder do leitor de tela o que hoje ele anuncia (faixas com `role="alert"`/`role="status"`, tabela equivalente dos gráficos).
- Perder comportamento existente: dispensar faixa com assinatura, silenciar 15 min/1 h, um áudio por vez, carregamento do áudio só
  quando aparece, tiques e "editada" na hora da bolha, "Voltar ao ticket anterior".
- Texto abaixo de 12 px ou alvo de clique abaixo de 24 px em qualquer elemento novo.

## Restrições

- Stack: Laravel 13, Livewire 4.4, Flux 2 grátis, Tailwind 4, Alpine; CSP estrita (`script-src 'self'`, sem script de outra origem).
- Tokens de cor só em `resources/css/app.css`, com par claro/escuro; todo par novo de texto e fundo medido em
  `tests/Unit/ThemeTokensTest.php` (4,5:1).
- Conferência visual em 1280×720, 1920×1080 e 2560×1440, claro e escuro, pelo agente `conferente-visual`.
- Fuso de exibição: `config('app.display_timezone')` (Brasília); o banco guarda em `app.timezone`.
- Processo do `CLAUDE.md`: um plano por fatia em `docs/superpowers/plans/`, TDD por tarefa, implementadores um por vez.

## Abordagens

Escolhidas pelo dono em 30/11, depois da recomendação.

| Decisão | Escolhida | Alternativas e por que não |
|---|---|---|
| Organização | Uma spec; um plano por fatia, em sequência, no mesmo branch; um PR no fim | Plano único de ~40 tarefas (ruim de revisar); specs separadas (seis aprovações) |
| Faixa única | Um componente Blade desenha a linha por prioridade; estados do servidor vêm do `Alerts\Banner`, os do navegador (conexão, som) de um estado do Alpine; `alert-dismiss.js` e as assinaturas continuam | Manter os dois componentes empilhados por CSS: prioridade dividida em dois lugares, não resolve a cor |
| Movimento | `wire:transition` do Livewire 4 (View Transitions nativas), nome por card | Animação própria em JS (FLIP): mais código para manter |
| Gráficos | Componentes próprios HTML/SVG no padrão do `x-bar-chart` (tabela `sr-only`, tokens) | Flux Charts (Pro, pago); Chart.js (canvas, refazer tema e acessibilidade) |
| Áudio | Evoluir `resources/js/audio-player.js` | wavesurfer.js: dependência a mais para o que o player já faz |
| "Ouvido" e posição do áudio | `localStorage` do navegador, por mensagem | Tabela por usuário ou "ouvido" para a equipe: migração e tela a mais |
| Densidade | Coluna `users.queue_density` | Dentro de `alert_settings`: mistura alerta com aparência |
| Contato do login | Chave `access_contact_user_id` em `CompanySettings` | Nome fixo no texto: errado em outra instalação |

## Fatia 1: conversa e tipografia

**Bolhas.** Token novo `--color-bubble-out` para a bolha da equipe: `#e4e4e7` no claro (igual a hoje) e `#52525b` no escuro (hoje
`#3f3f46`); o texto `ink` passa 4,5:1 sobre ele nos dois temas (medir). No escuro, a bolha do cliente fica sem preenchimento, só com
a borda `line`. A bolha da Automação e a enviada pelo celular não mudam. `accent-soft` não muda (é usado em selos).

**Largura.** Bolha com `max-width: min(75%, 68ch)`.

**Separador de dia.** Entre mensagens de dias diferentes (no fuso de exibição), uma marca centralizada: "Hoje", "Ontem", senão
"seg., 24/11"; de outro ano, "24/11/2025". Texto 12 px `ink-2` em pílula `surface` com borda `line`. Notas internas entram na
mesma linha do tempo.

**Agrupamento.** Mensagens seguidas do mesmo autor ficam num grupo: 2 px entre bolhas (hoje o espaço normal) e o canto do lado do
autor menos arredondado nas bolhas seguintes à primeira. Na primeira bolha do grupo, acima dela, uma linha de autor em 12 px:
nome do contato (cliente), "Você" (o usuário logado) ou o nome do colega (equipe). A Automação mantém o rótulo próprio dentro da
bolha e não ganha linha de autor. A hora e os tiques continuam em cada bolha (`message-time`). Um grupo termina quando muda o autor,
muda o dia ou passam mais de 5 minutos entre duas mensagens (decisão do construtor desta spec, ajustável).

**Cabeçalho da conversa.** Nome em 16 px. Setor e responsável viram chips (`rounded-sm`, `canvas`, 12 px) que não encolhem; o
resto da linha (protocolo, telefone, canal) encolhe com reticências.

**Tipografia.** JetBrains Mono fica só para código: protocolo, versão, sessão, URL, identificador técnico, nome de arquivo e os
rótulos de autor/estado dentro da bolha. Hora, data, telefone, contadores, valores de tabela e de cartão passam para Inter com
`font-variant-numeric: tabular-nums` (classe utilitária única). O corpo ganha `font-feature-settings: "cv05", "cv08"` (l com cauda
e I com serifa, para distinguir l/I/1). Títulos de painel (`x-panel`) e o nome no cabeçalho da conversa passam a 16 px (600).
O `DESIGN.md` muda junto: regra "Mono Counts" reescrita, tamanho de 16 px na hierarquia, token da bolha.

**Acessibilidade mínima tocada nesta fatia.** A hora "há N min." em `ink-3` sobre o card selecionado (`muted`) dá 4,40:1: o card
selecionado usa `ink-2` para a hora (ou outro par que passe, medido).

**Pares sobre a bolha nova.** Além de `ink`, medir sobre `--color-bubble-out` nos dois temas a hora da bolha (`ink-2`), o tique de
lida (`read`) e links. Texto pede 4,5:1; tique e ícone, 3:1. Se algum falhar, o construtor ajusta o tom da bolha dentro da escala
zinco ou a cor do texto dentro da bolha, nessa ordem, e registra no `DESIGN.md`.

## Fatia 2: layout e painel de detalhes

**Grade do inbox.** Coluna da fila `clamp(320px, 22vw, 420px)` a partir de `lg`; painel de detalhes de 320 px em `2xl`
(hoje 280). Abaixo de `2xl` o painel continua como gaveta (já existe: botão "Detalhes" abre a folha); a partir de `2xl` ele
continua coluna, aberto por padrão, com o recolher que já existe.

**Coluna de leitura.** O conteúdo da conversa (transcrição e composer) fica numa coluna de no máximo 860 px centralizada na área
da conversa; o cabeçalho da conversa continua na largura toda.

**Painel de detalhes.** Ordem: Etiquetas, Observações, Contato, Ticket. O bloco Ticket vira uma linha: protocolo (mono) e
"aberto dd/mm HH:mm". Canal, setor e responsável saem do painel (estão no cabeçalho). "Atendimentos anteriores" fica onde está,
depois de Observações.

**Configuração e Relatórios em 2K.** A partir de `2xl`, páginas com dois ou mais painéis independentes usam duas colunas e largura
máxima maior; formulários de um painel só continuam numa coluna. Quais páginas entram fica com o construtor, com a lista no plano.

## Fatia 3: faixa única e fila

**Faixa única.** Uma linha de ~30 px no topo (onde hoje empilham as faixas), fundo `surface`, borda de baixo `line`, texto 13 px.
Um ponto colorido e um texto curto por estado ativo, nesta ordem:

1. WhatsApp desconectado (vermelho): "WhatsApp desconectado: <canais>". As ações (Silenciar som 15 min, Silenciar 1 h, Ver canais
   só para admin) vão para um menu "…" no fim da linha.
2. Conexão do painel caída (estado do navegador): âmbar "Reconectando ao servidor…" nos primeiros 30 s; depois vermelho
   "Sem conexão com o servidor".
3. SLA estourado (vermelho): "SLA estourado: N", com o link "Abrir" (a rota da fila, como hoje).
4. WhatsApp voltou (verde): "WhatsApp voltou: <canal>", some em 10 s, só se nenhum canal segue caído (regra atual).

"Som desligado neste navegador" sai da faixa e vai para o rodapé do popover do sino, com o botão "Ativar som"; o botão do sino
mostra um ícone pequeno de som cortado enquanto o som estiver bloqueado.

Um "✕" dispensa a linha inteira: cada estado visível é dispensado com a assinatura atual (a regra do `alert-dismiss.js`); um
estado novo ou com assinatura nova traz a linha de volta. Os estados críticos (WhatsApp, conexão em vermelho) ficam numa região
`role="alert"` e os demais em `role="status"`, as duas sempre presentes no DOM. Sem nenhum estado, a linha não ocupa espaço.

**Movimento.** `wire:transition` com nome por card da fila (`card-{id}`): o card que recebe mensagem sobe animado; a bolha nova da
conversa entra com subida de 8 px e opacidade. Duração 200 ms com o `--ease-out` do projeto. Com `prefers-reduced-motion: reduce`,
sem animação (as regras de View Transition também desligadas).

**Densidade da fila.** Coluna `users.queue_density` (`confortavel` padrão, `compacto`). No menu do usuário, abaixo de
Claro/Escuro/Sistema, um grupo "Fila" com Compacto e Confortável, gravado na conta. Compacto: avatar de 28 px, sem a linha de
prévia da mensagem, respiro vertical menor; o resto do card igual. O selo de não lidas sobe para a linha do nome, ao lado da hora
(nunca some: regra do #173), e o "digitando…" do cliente aparece no lugar da hora enquanto durar.

## Fatia 4: áudio

No `audio-player.js` e na view `audio-player.blade.php`:

- **Onda pela média de volume (RMS)** de cada trecho, normalizada pelo maior trecho, com mínimo de 12% (como hoje).
- **Barras de largura fixa:** 3 px com 2 px de vão; a quantidade sai da largura da onda e é recalculada quando a largura muda.
  O fallback (arquivo grande ou falha ao decodificar) usa a mesma geometria.
- **Progresso contínuo:** barras tocadas em `ink`, não tocadas em `ink-3` translúcido, a barra em andamento preenchida em parte.
- **Play mais leve:** 36 px, fundo `muted` com contorno `line`, ícone `ink` (alvo ≥ 24 px mantido).
- **Ouvido e retomar** (só em áudio recebido do cliente): ao tocar até o fim, o áudio fica marcado como ouvido (ícone de microfone
  em `read`); ao pausar no meio, a posição fica guardada e a linha da duração mostra "continua em m:ss". As duas coisas vivem no
  `localStorage` do navegador, por id da mensagem, com `try/catch` (sem armazenamento, o player funciona como hoje). A posição se
  apaga ao terminar.
- Mantém: um áudio por vez, carregar só quando aparece, velocidade 1×/1,5×/2×, slider acessível, hora e tiques fora do
  `wire:ignore`.

## Fatia 5: relatórios

**Contradição.** Hoje o cartão "Sem resposta além do SLA" (`AttendanceReport::for`, `overdue`) e a lista (`waiting`) usam
consultas diferentes: o cartão conta `sla_due_at <= now` sem o escopo `open()`; a lista pega `sla_warn_at <= now` e inclui os
"perto de estourar". A causa exata do caso visto (cartão 1, lista vazia) é confirmada pelo processo de depuração antes da correção.

- **Uma definição de "vencido agora"**, num lugar só e usada pelo cartão, pela lista e pela faixa de SLA: ticket aberto, em
  espera (`waiting_since`), com `sla_due_at <= now`.
- **A lista continua com vencidos e perto de vencer** (os selos "SLA estourado" e "Perto de estourar" já existem), vencidos
  primeiro. O limite de 50 linhas fica, com uma linha "e mais N" quando passar. Sem ninguém: "Ninguém perto nem além do SLA agora."
- **Desatualizado:** o `sla_due_at` de uma espera nova só é calculado pelo verificador de SLA (`SlaClock::schedule`). Com o
  verificador parado (a checagem `schedulerStale` que já existe), o número do cartão fica em `ink-3` com "desatualizado:
  verificador parado".
- Plural certo: "1 ticket vencido agora".

**SLA cumprido e 1ª resposta no expediente** (decisão do dono). Os dois passam a usar o mesmo relógio do alerta: segundos de
expediente (`BusinessHours`), do início da primeira espera por atendimento humano (entrada na fila) até a primeira resposta
humana. "Cumprido" = esse tempo ≤ SLA em minutos. A mediana sai em minutos de expediente, calculada no PHP. A fonte do início da
primeira espera (eventos existentes ou coluna nova) fica com o construtor, que confere `SlaClock`, `TicketEvent` e o teste
`test_pendente_nao_entra_no_sla` para o tempo em "pendente" e na Automação ficar fora, como no alerta. Os números de hoje vão mudar
e o cartão diz "horário de expediente" no rótulo.

**Meta de SLA cumprido** (decisão do dono): configuração nova, padrão 90%, na mesma tela onde se define o SLA em minutos, com
validação (1 a 100) e registro na auditoria como as outras configurações.

**Gráficos novos** (todos com tabela equivalente `sr-only` e tokens do tema):

1. **Mapa de calor hora × dia da semana:** mensagens recebidas do cliente no período, no fuso de exibição, de 7h a 20h (as horas
   fora disso somadas numa coluna "fora" ou omitidas, decisão do construtor). Intensidade em tons de `ink`; as horas dentro do
   horário comercial cadastrado marcadas com um traço `ok` na base da célula.
2. **Tendência diária:** % de SLA cumprido por dia (tickets abertos no dia com primeira resposta) em linha, com a meta
   configurada como faixa; dias abaixo da meta em vermelho. Só nos períodos de 7 e 30 dias; em "Hoje" o painel diz para escolher
   7 ou 30 dias.
3. **1ª resposta mediana por atendente:** ponto por atendente numa escala de minutos, com a meta (o SLA em minutos) como marca
   vertical e a linha entre o ponto e a meta; acima da meta em vermelho.
4. **Volume por setor:** o `x-bar-chart` com largura máxima de 560 px.

**Comparação nos cartões.** Abertos, 1ª resposta mediana e SLA cumprido mostram a variação contra o período anterior de mesmo
tamanho ("+12% vs 7 dias anteriores"); em "Hoje", contra ontem até a mesma hora. Os períodos são só os de
`Reports\Index::PERIODS` (Hoje, 7, 30). Período anterior sem tickets ou com valor nulo: sem variação (só o valor atual).

## Fatia 6: login e Empresa

Chave nova `access_contact_user_id` em `CompanySettings`. Em Configuração → Empresa, um campo "Contato para acesso" lista os
administradores ativos (papel admin e `active`, o mesmo critério de `AlertRecipients::admins()`). Regras do nome mostrado no login,
nesta ordem: o admin escolhido, se ainda for admin ativo; senão o admin ativo mais antigo (`created_at`, depois `id`); sem nenhum,
"o administrador do sistema". O login é público, então mostra **só o primeiro nome** (decisão do dono): "O acesso é criado pelo
administrador. Precisa de um novo? Fale com Jessé." Some o "Rafael Costa" fixo de `pages/auth/login.blade.php:46`. A troca vai
para a auditoria como as outras configurações da Empresa.

## Fatia 7: menores da crítica

Aprovados pelo dono; cada um conferido no código antes de corrigir.

1. **Sino coerente:** a recuperação de mensagens que não recupera nada (0 mensagens) não cria alerta; o "N novos" do topo do sino
   conta os mesmos itens que mostram o ponto de não lido.
2. **Tamanhos no padrão:** alvos de clique com pelo menos 24×24 px (o número do ticket clicável, 79×16 hoje; o checkbox do editor
   de Automação, 13×13), aumentando a área sem mudar o desenho; os 9 `text-[13px]` (sino, lista de Automação, Contatos, card de
   Canais, login) passam a 12 ou 14 px.
3. **Conversa vazia e Esc:** ticket sem mensagens mostra o estado vazio "Nenhuma mensagem neste atendimento ainda" (`x-empty-state`
   compacto) em vez da coluna em branco; Esc fecha a busca Ctrl K mesmo com o popover do sino aberto.
4. **Canais e Histórico:** no card do canal ficam à vista Reconectar e Importar agora; Desconectar, Desativar, Excluir sessão e
   Recuperar mensagens vão para um menu "Mais opções", as destrutivas em vermelho e com confirmação dizendo o que se perde. A lista
   do Histórico mostra o motivo de encerramento de cada atendimento num selo.

## Verificação

- TDD por tarefa (RED visto antes do código). Lógica nova com teste próprio: agrupamento e separador de dia, regra do contato do
  login, consultas dos relatórios (incluindo SLA e mediana em expediente, a definição única de vencido e a meta configurada),
  densidade gravada, menores da fatia 7, contraste dos tokens novos, cálculo RMS e quantidade de barras
  (`node --test tests/js`).
- Testes existentes das faixas (`BannerTest`, `DismissibleBannersTest`) e do transcript adaptados, não apagados.
- Portão 7 do `CLAUDE.md` completo, suíte com Redis.
- Conferência visual final nas três resoluções e nos dois temas, mais um cenário novo no `AmbienteDeTesteSeeder` com conversa de
  dois dias, áudio recebido e tickets vencidos para os relatórios.

## Fica com o construtor

- Quais páginas de Configuração e Relatórios usam duas colunas em 2K.
- Horas fora de 7h–20h no mapa de calor.
- O limite de 5 minutos do agrupamento (pode ajustar com justificativa).
- A fonte do início da primeira espera para o SLA dos relatórios.
- Nomes internos de componentes, classes e métodos.

## Decisões tomadas sem o dono (para conferir)

- Linha de autor só com o nome; hora e tiques continuam em cada bolha.
- Grupo de mensagens termina com mais de 5 minutos entre elas.
- Som desligado: ícone pequeno no botão do sino, além do rodapé do popover.
- O "✕" da faixa única dispensa todos os estados visíveis de uma vez, cada um com a sua assinatura.
- No compacto, não lidas ao lado da hora e "digitando…" no lugar da hora.
- Lista dos relatórios mantém "perto de vencer", com "e mais N" acima de 50.
- "Ouvido" só em áudio recebido do cliente.
- `queue_density` em coluna própria, não em `alert_settings`.
