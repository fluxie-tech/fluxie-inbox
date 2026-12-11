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

## Fase 2 · Inbox desktop (Fila + Conversa)

Especificação: `docs/redesenho/02-componentes.md` e `03-telas.md` (Inbox). Inventário: `05-inventario.md`, Parte A. O celular fica para a Fase 3. A entrega sai na **mesma PR da Fase 1**: o dono decidiu em 10/12 juntar Fundação e Inbox numa PR só, na branch `redesign/fundacao`.

### Decisões do dono (10/12/2026)

- **Aba Pendentes:**
  - a aba sai e os tickets na Automação viram o grupo recolhido "Na automação", no topo de Todos e de Aguardando;
  - `?tab=pendentes` passa a abrir Todos;
  - o rótulo do status muda de "Pendente" para "Na automação" no app inteiro.
- **Lista:**
  - deixa de agrupar por status e fica plana;
  - na ordem "Mais urgente", um divisor "Já respondidos · aguardam o cliente" separa quem espera de quem já foi respondido;
  - na ordem "Mais recente", não há divisor.
- **SLA âmbar a 80 %:** hoje é 75 % (`SlaClock::WARN_RATIO`). O `sla_warn_at` é gravado uma vez por espera, então a cor do card, o `slaState()` e o alerta `SlaWarning` mudam juntos.
- **Resumo de urgência:** mostra quem espera resposta, quantos estão fora do SLA e a espera mais antiga. O número "fora do SLA" é um botão que abre Todos em "Mais urgente", com o foco no primeiro card.
- **Filtro por etiqueta:**
  - um botão de ícone (`funnel`, 32 px) na linha da busca abre o `tag-picker` atual num popover;
  - com uma etiqueta ativa, aparece um chip "× Etiqueta" para limpar.
- **Densidade:** o controle vai para o cabeçalho da Fila e sai do menu do usuário. No modo compacto, a linha 3 do card some.
- **Card:**
  - a prévia mostra "Você: …" quando a última mensagem é de saída;
  - o tempo de espera aparece colorido pelo SLA e sempre com número;
  - o cadeado e o ícone do canal ficam como estão.
- **Pegar a conversa (decidido depois de o dono relatar que o fluxo atual confunde):**
  - **Um lugar só:** o botão fica na barra do compositor. O cabeçalho deixa de ter Assumir e Tomar e fica com Transferir e Encerrar.
  - **Ticket sem dono:** quem envia a mensagem assume, como hoje (`ReplyClaim`). Se um colega estiver na conversa, a barra mostra "Sem responsável · [Assumir]" antes de liberar.
  - **Ticket de outra pessoa:** a barra mostra "Conversa de Paula · [Assumir de Paula]", com confirmação. Só depois disso dá para escrever ao cliente. Nota privada continua liberada sem assumir.
  - **Regra nova:** supervisor e admin deixam de responder ao cliente sem ser donos. Muda `TicketPolicy::reply`.
  - O nome "Tomar" sai; o evento gravado continua `taken_over`.
- **Transferir e Encerrar:** viram modal (`flux:modal`, 480 e 440 px), com as mesmas regras do servidor. Transferir mostra o toast "Transferido para Setor · Pessoa".
- **Faixa da Automação:** mantém a regra atual, em que o ticket na Automação não tem compositor. O texto passa a descrever o que acontece hoje.
- **Conversa:**
  - eventos de sistema (assumiu, transferiu, encerrou) aparecem como uma linha central;
  - textos: "Nota privada", "Pelo celular da empresa" e "Tentar de novo";
  - "Antes:" das edições fica recolhido;
  - o menu da bolha fica completo;
  - "Não fecha sozinho" e "Silenciar alarme" continuam no menu "Mais ações";
  - os avatares de quem está vendo ficam.

### Arquitetura

- **Consulta da Fila:**
  - `TicketQueueQuery::queue()` passa a devolver `list` (os não pendentes, na ordem do SQL) e `pending` (sem o filtro de status da aba);
  - o ramo `pendentes` e a chave dele em `counts()` saem;
  - normalizar a aba no `mount()` e também ao ler, porque o `#[Url]` hidrata depois.
- **Divisor:** `QueueOverview::dividerBefore(list, sort)` devolve o id do primeiro ticket sem `waiting_since`. Efeito pretendido: um `em_atendimento` com espera passa na frente de um `aguardando` já respondido.
- **Urgência:**
  - `TicketQueueQuery::urgency($user)` faz uma consulta só, com `Ticket::slaOverdue` + `visibleTo` e um escopo público `awaiting`, que expõe o `waitingForHuman`;
  - não usa `SidebarState`, porque ele exclui o alarme silenciado;
  - entra no `QueueDigest`, com o mais antigo gravado como instante ISO.
- **"Você:":** um prefixo no `PREVIEW_SQL`. O `QueueDigest` passa a ler `list` + `pending` e `waiting_since !== null`.
- **Modais:**
  - `openPanel()` autoriza e despacha `modal-show`;
  - fechar pelo X, por Esc ou clicando fora chama `closePanel()`;
  - `transfer()`, `close()`, `TicketPanel::*Rules` e o `$panel` com `#[Locked]` não mudam;
  - o `inbox-panel.js` e os forms inline saem.
- **Eventos na conversa:**
  - `TranscriptQuery::range()` passa a trazer os `TicketEvent` (`claimed`, `transferred`, `reassigned`, `taken_over`, `closed`);
  - `TranscriptTimeline` cria a linha `event`, com a frase de `TicketTimeline::sentence()`;
  - a assinatura da página selada (`TranscriptSync`) passa a contar os eventos.

### Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| Testes da Fila presos à estrutura antiga (`InboxSectionOrderTest`, `InboxViewSwitchTest`, `QueueBotSectionTest`, `TicketQueueQueryCountsTest`, `QueueDigestTest`, `InboxQueueComponentTest`) | Alto | Chamar o `revisor-de-testes` antes das tarefas marcadas com [testes]; reescrever as asserções por estado |
| `QueueDigest`/`skipRender` esconder uma mudança nova (divisor, "Você:", urgência) | Alto | Teste do digest para cada campo; orçamento de consultas (`QueueRenderCountTest`, `InboxQueryCountTest`) |
| Regra nova de responder (supervisor precisa assumir) | Alto | doubt-driven; testes de política com cenários; nota privada liberada |
| Modal com o `$panel` fora de sincronia | Médio | Testar o ciclo abrir → fechar com X e Esc → reabrir |
| Eventos na paginação selada | Alto | Dividir em duas tarefas (dados e visual); doubt-driven |
| Esperas em curso continuarem a 75 % | Médio | Pergunta em aberto 1 |

### Decisões técnicas das tarefas 12–13 (orquestrador, 10/12)
- Ordem em Encerrados: só a interface desabilita. Esc na busca fixa limpa o termo. O filtro de etiqueta aplica ao escolher. O listener morto `queue-density-changed` sai.

### Decisões técnicas das tarefas 14–15 (orquestrador, 10/12)
- Compacto mantém cadeado e alarme silenciado como ícones. Leitor de tela: estado + minutos. "Você:" em toda saída, inclusive apagada; nota não entra. Tempo: agora / N min / N h / N d; respondido sem tempo. Meus esconde o responsável. Teste de N+1 do card fica.

### Perguntas respondidas pelo dono (10/12): todas no padrão abaixo, exceto a 5, em que o botão "Mencionar" ENTRA (`at-symbol`, só em nota, insere "@" e abre a lista)

1. Esperas já em curso ficam em 75 % até a próxima resposta? (Padrão: sim, sem recálculo.)
2. Encerrados vira a 4ª aba fixa, sem o menu "Mais" e sem contador? (Padrão: sim.)
3. "Fora do SLA" conta também o alarme silenciado? (Padrão: sim, com a mesma definição do card; o selo do menu pode dar outro número.)
4. Os eventos de sistema também aparecem no Histórico, que usa a mesma timeline? E o `bot_handoff`? (Padrão: aparecem no Histórico; o `bot_handoff` fica de fora.)
5. O botão "Mencionar" (`at-symbol`) entra? (Padrão: não; o "@" no texto continua.)
6. A busca vira campo fixo? (Padrão: sim.) E o segmentado de ordem em Encerrados? (Padrão: desabilitado, com o motivo escrito.)
7. Ticket já respondido mostra "respondido" em `ink-3`, e o tempo vira "13 min" sem o "há"? (Padrão: sim, mudando `WaitLabel` e `relative-time.js` juntos.)
8. "Você:" vale para toda mensagem de saída (equipe, celular, Automação)? (Padrão: sim.)
9. Se ninguém espera, o divisor aparece no topo? (Padrão: não aparece.)
