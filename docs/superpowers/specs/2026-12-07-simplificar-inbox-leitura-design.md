# Simplificar a Inbox, subfatia 1c: leitura e tela (design)

Data: 07/12/2026. Branch: `refactor/simplificar-inbox` (local, o mesmo da 1a e da 1b; PR único no fim da Inbox, só com pedido).
Prompt de origem: `docs/prompt-revisao0712.md`. Levantamento (local, git-ignorado): `.superpowers/sdd/2026-12-07-simplificar-inbox-leitura/`
(`levantamento-L.md`, `-C.md`, `-S.md`, `-P.md`, `logs-production.md`).

## Por quê

O dono vê lentidão ao trocar de conversa na production e pediu revisar a causa, não só simplificar. A 1c é a tela da Inbox: a
conversa, a Fila, o painel e os serviços que os leem. Simplificar aqui é cortar redesenhos e leituras repetidas sem mudar o que o
atendente vê; as poucas mudanças visíveis abaixo foram escolhidas pelo dono.

Sucesso: abrir uma conversa com não lidas não redesenha mais a Fila inteira na própria aba; o casco da conversa lê o ticket uma vez por
abertura, evento e "Ver anteriores"; o "Ver anteriores" chega numa resposta só; nenhum comportamento muda fora da lista "Decisões do dono".

Anti-objetivos: desfazer decisão da leva "navegador leve 2" (casco + páginas filhas avisadas por evento, Fila com digest, página de
50, marcadores do morph ligados); mexer em Blade além do mínimo que uma tarefa exige (Blade e JS são a 1d); afrouxar PHPStan, PHPMD,
Pint ou CI; índice ou migration.

## Escopo (23 arquivos, 3.683 linhas PHP)

- `app/Livewire/Inbox/`: `Inbox`, `Queue`, `NewConversation`, `TicketTags`, `Transcript`, `TranscriptPage` e `Concerns/`
  (`ComposesMessages`, `ActsOnMessages`, `RefreshesOnContactUpdate`, `TakesNotes`): 2.155 linhas.
- `app/Services/Inbox/`: `MessageView`, `NewConversationChoices`, `QueueOverview`, `QuickReplyLookup`, `Quote`, `TicketLookup`,
  `TicketPanel`, `TicketQueueQuery`, `TicketTextSearch`, `TimelineRow`, `TranscriptQuery`, `TranscriptSync`, `TranscriptTimeline`:
  1.528 linhas.
- Fora da lista, só onde a tarefa exige: `app/Events/TicketSeen.php` e `app/Actions/Inbox/MarkTicketSeenByAgent.php` (P1, P5),
  `app/Support/QueueDigest.php` (P3), `app/Services/Inbox/ReplyClaim.php` (L9), `app/Services/Inbox/TicketNoteTrash.php` (menor da
  1b), `app/Livewire/Concerns/ForgetsMissingTag.php` (L2), `resources/views/livewire/inbox/transcript.blade.php:105` (C13),
  `queue-card.blade.php` e o CSS da Fila (P2).
- `HistoryResults`, `HistorySearch`, `HistoryTicketView` ficam para a fatia 7 (Histórico), como o prompt divide.

## Retrato inicial

| Medida | Valor |
|---|---|
| Linhas PHP / Blade tocável / JS | 3.683 / 2 pontos (C13, P2) / 0 |
| PHPMD (`phpmd.xml`, só os 23 arquivos) | 0 avisos |
| PHPStan (level max, só os 23 arquivos) | 0 erros |
| Testes afetados (`codegraph affected -d 2`) | 150 arquivos; 1.964 testes verdes (6.542 asserções, ~100 s em paralelo) |

**Production (só leitura, OK do dono, 07/12, das 14:38 às 19:37 UTC):** 2.210 `/livewire/update` (o log de acesso não traz duração);
**0 avisos de carga preguiçosa (N+1)**; 21 "Ack descartado: mensagem nunca apareceu" no worker (prova nova para o menor M2 da 1a,
que vai a `menores-pendentes.md`); `HandleWahaEvent` com mediana de 29,6 ms e máximo de 708,7 ms.

**Staging (`.superpowers/sdd/navegador-leve-2/medicao-final-staging.md`, CPU 6x):** abrir conversa longa = 690 ms de tarefa longa e
249 KB; uma abertura com não lidas trouxe, ~1,3 s depois, um `inbox.queue __dispatch` de 754 KB (a Fila inteira, 153 cartões).

## Causa da lentidão (P1 a P3)

1. Abrir uma conversa com não lidas chama `MarkTicketSeenByAgent` (`MarkTicketSeenByAgent.php:47`), que despacha `TicketSeen` no
   canal `inbox`. O Livewire 4.4 já envia `X-Socket-ID` em toda requisição (`vendor/livewire/livewire/dist/livewire.esm.js:16731-16735`),
   mas o Laravel só exclui a aba de origem quando o evento tem `socket`, preenchido por `InteractsWithSockets`
   (`BroadcastEvent.php:127`). `TicketSeen` não o usa (só `AlertsRead` usa, `AlertsRead.php:16,21`). O eco volta à mesma aba e
   `Queue::seen` (`Queue.php:135-144`) redesenha a Fila inteira.
2. Hoje é esse eco que apaga o selo de não lidas do cartão aberto na aba de quem abriu: `Queue::read` (`Queue.php:277-282`) zera o
   `unread` do cartão aberto quando o usuário é o responsável ou o ticket não tem dono, mas a Fila não redesenha no `select` (o
   `openTicketId` chega por `$set(..., false)`, `resources/js/ticket-details.js:49-51`).
3. O digest da Fila inclui `openTicketId` (`Queue.php:256`), então o primeiro evento depois de trocar de conversa sempre muda o
   digest e redesenha, mesmo sem nada visível novo. O que a tela usa do aberto já está no digest (o `unread` zerado de cada cartão) ou
   é um bool (a seção "Na automação" aberta quando o aberto é pendente, `queue.blade.php:101`).

## Abordagens

1. **Simplificar dentro dos arquivos atuais (escolhida pelo dono).** Cada achado vira uma tarefa pequena no arquivo onde mora:
   o eco do visto, o digest, as leituras repetidas do ticket, os redesenhos sem mudança, os guardas repetidos. Nenhuma classe
   nova além de métodos privados. Troca: os arquivos grandes (`ComposesMessages` com 443 linhas, `Inbox` com 377) continuam
   grandes; o ganho é de consultas e de redesenhos, não de estrutura.
2. **Extrair ou juntar.** Unir `Transcript::open` e `TranscriptSync` num serviço só de estado da conversa; tirar do `Inbox` a
   parte de painel (Transferir/Encerrar) para um componente filho; juntar `TicketLookup` e as leituras do `TranscriptQuery`.
   Troca: menos duplicação, mas mexe na fronteira casco/páginas da leva "navegador leve 2" (que custou duas rodadas de
   conferência visual) e cria snapshot novo de Livewire, com risco de redesenho a mais em vez de a menos. Custo L.
3. **Não mexer.** Só o P1 (o eco do visto, a causa da lentidão) e os menores escolhidos. Troca: resolve o maior sintoma, mas
   deixa as leituras repetidas e os redesenhos inúteis que a medição mostra, e a próxima lentidão começa do mesmo lugar.

Recomendação: a 1. O sintoma principal (P1, P2, P3) cabe nela inteiro, e as leituras repetidas (C2, S1) saem sem mudar a
fronteira entre componentes. A revisão do Histórico (fatia 7) é a hora de reavaliar a 2.

## Achados que entram

Muda comportamento: "não" é simplificação (refactor); "sim" está em "Decisões do dono". Linhas aproximadas: localizar pelo símbolo.

| ID | Tipo | Sev. | arquivo:linha | Problema | Efeito concreto | Proposta | Muda? | Custo |
|---|---|---|---|---|---|---|---|---|
| P1 | Performance | Alto | `app/Events/TicketSeen.php:12`; `MarkTicketSeenByAgent.php:47` | O eco do visto volta à aba que abriu e redesenha a Fila inteira (754 KB) | Cada abertura com não lidas gera ~754 KB e ~1,9 s de tarefa longa na própria aba (CPU 6x) | `TicketSeen` com `InteractsWithSockets` + `dontBroadcastToCurrentUser()` no construtor (padrão do `AlertsRead`); só este evento | sim (D-P1) | S |
| P2 | Performance | Alto | `queue-card.blade.php:7,67,100`; CSS da Fila | Sem o eco, o selo do cartão aberto ficaria até o próximo redesenho, e voltaria a aparecer ao abrir outro cartão ou ao voltar à lista no celular (a Fila não redesenha) | Sem ele, o corte do P1 deixaria o selo velho no cartão aberto | O servidor marca o cartão cujo selo o visto do usuário zera (responsável ou sem dono, a mesma regra de `Queue::read:280`); o clique no cartão põe nele um atributo de "lido" (Alpine, junto do `$store.openTicket.set`); o CSS esconde o selo do cartão marcado e lido. O atributo é posto de forma imperativa no clique (`$el.setAttribute`), nunca por ligação reativa do Alpine, que voltaria depois do morph e esconderia uma não lida real. O atributo não está no HTML do servidor, então o próximo redesenho da Fila o apaga e mostra o número real (zero, ou o de mensagem nova) | sim (D-P1) | S |
| P3 | Performance | Médio | `Queue.php:256`; `QueueDigest.php:34` | `openTicketId` no digest força redesenho no 1º evento após trocar de conversa | Um redesenho inteiro da Fila no primeiro evento depois de trocar de conversa | Trocar `openTicketId` por `openInPending` (bool) no contexto do digest. O 1º evento depois de abrir um ticket com não lidas ainda redesenha (o `unread` zerado muda o digest), e isso é certo; o ganho é nos tickets sem não lidas | não | S |
| C1 | Performance | Médio | `TranscriptQuery.php:33,90`; `TranscriptTimeline.php:104` | `ticket.channel` carregado em toda mensagem só para `replies()` rodar `can('reply')` | Mais 2 consultas e 50 relações carregadas por página aberta | `range()` já tem o ticket: passá-lo a quem precisa e tirar `ticket.channel` do `with` | não | S |
| C2 | Performance | Médio | `TranscriptQuery.php:62,81,137,159,190`; `TranscriptSync.php:30`; `Transcript.php:92,173,203` | Cada método relê o ticket com `readableBy`: 3 a 4 leituras por abertura, evento ou `loadOlder` | 2 a 3 consultas a mais por abertura, evento ou "Ver anteriores" | No casco (`Transcript`, `TranscriptSync`, `opening`/`older`/`more`/`readable` do `TranscriptQuery`): ler e autorizar uma vez por requisição e passar o `Ticket` (assinaturas recebem `Ticket` em vez de `int`). Cada `TranscriptPage` é componente próprio e segue com a sua leitura no `range` (passar o `Ticket` como prop o reidrataria por consulta). A caracterização fixa o número de consultas de antes e o alvo de depois | não | M |
| C3 | Performance | Baixo | `Transcript.php:222,313` | `more()` roda 2 vezes por "Ver anteriores" com o mesmo cursor | 1 consulta a mais por "Ver anteriores" | Guardar o resultado em propriedade privada da requisição | não | S |
| C4 | Performance | Baixo | `Transcript.php:106` | `seenUpdates` lê a linha inteira | Colunas inteiras de mensagem lidas à toa na abertura | `get(['id', 'updated_at'])` | não | S |
| C5 | Performance | Baixo | `TranscriptSync.php:88` | `status()` faz `Message::find` com `select *` | O corpo e a mídia da mensagem lidos a cada mudança de status | Selecionar só `id`, `sent_at`, `updated_at` | não | S |
| C7 | Simplificação | Médio | `Transcript.php:94-111` x `TranscriptSync.php:46-56` | `open()` reimplementa o que o `Sync` calcula (`day`, `empty`, `newestId`, `seenUpdates`, `canReply`, notas) e a constante `TS` existe nos dois | Duas cópias da mesma regra de estado, que podem divergir | A abertura passa a ser um método do `TranscriptSync` que devolve o estado; o `Transcript` só o aplica. Caracterização antes: o estado de `open()` para os casos de hoje | não | M |
| C8 | Simplificação | Baixo | `Transcript.php:283-289` | As 8 chaves do estado escritas duas vezes | Chave nova no estado esquecida num dos dois lugares | Um método privado que lê e outro que aplica o estado | não | S |
| C9 | Simplificação | Baixo | `Transcript.php` (6 pontos); `TranscriptPage.php:88` | `auth()->user(); assert(...)` repetido | Ruído: 7 cópias de duas linhas | `private function user(): User`, como em `Inbox.php:333` | não | S |
| C10 | Consistência | Baixo | `TranscriptPage.php:78-94` | `deleteNote` não confere que o autor ainda lê o ticket | O ex-leitor apaga a nota e o Desfazer falha em seguida | Ler o ticket com `readableBy` antes (como o `restoreNote`) | sim (D-L12) | S |
| C13 | Bug | Médio | `transcript.blade.php:105`; `Transcript.php:228`; `TranscriptPage.php:71-75` | "Ver anteriores" desce 19 a 30 px: o `lead` chega num 2º POST | A conversa desce 19 a 30 px e um POST a mais a cada "Ver anteriores" | `$loop->first` entra na chave do filho: a página que deixa de ser a primeira é remontada na própria resposta do `loadOlder`, já com `oldest=false`; sai o `dispatch .lead` e o `gainLead`. Conferência visual obrigatória (com mídia na página antiga) | sim (menor aprovado) | M |
| L1 | Performance | Médio | `ComposesMessages.php:235` | `recording()` sem `#[Renderless]`: a tela da conversa redesenha a cada 4 s de gravação | A tela da conversa inteira redesenha a cada 4 s enquanto se grava áudio | `#[Renderless]`, como o `typing()` | não | S |
| L2 | Realtime | Médio | `ForgetsMissingTag.php:35`; `Queue.php:27,34` | `.tags.changed` sempre redesenha a Fila | A Fila inteira redesenha a cada etiqueta mudada em qualquer lugar | Depois do `forgetMissingTag`, passar pelo `unchanged()` (o digest já tem os nomes das etiquetas dos cartões, `QueueDigest.php:71`); conferir antes que o filtro de etiqueta e a lista de etiquetas do filtro estão no digest, e incluí-los se não | não | S |
| L3 | Realtime | Baixo | `NewConversation.php:66-67` | `tagsChanged()` redesenha a janela fechada | Um redesenho inútil por mudança de etiqueta, com a janela fechada | `skipRender()` com a janela fechada | não | S |
| L4 | Realtime | Baixo | `TicketTags.php:42,53,159-169` | Todo `.ticket.updated` do ticket redesenha as etiquetas | 3 consultas e um redesenho por mensagem do ticket aberto | Pular o render quando os ids aplicados e disponíveis não mudaram (assinatura privada) | não | S |
| L5 | Performance | Baixo | `TicketTags.php:36,161` | `mount()` lê o ticket só para o 404 e o `render()` lê de novo | 1 consulta a mais ao abrir as etiquetas | Tirar a leitura do `mount()`, se os testes confirmarem que o 404 vem do `render()` na mesma requisição | não | S |
| L6 | Segurança | Baixo | `Inbox.php:47` | `$panel` público aceita `$set` forjado e desenha Transferir/Encerrar sem permissão (a ação recusa depois) | O painel de Transferir/Encerrar aparece para quem não pode usá-lo | `#[Locked]` em `$panel`: nenhuma view nem JS escreve nele (só `openPanel`/`closePanel`, no servidor, que o lock não barra; conferido na doc do Livewire 4.4). O `$set` forjado passa a dar erro. Teste com `$set('panel', ...)` forjado | sim (D-L6) | S |
| L7 | Simplificação | Baixo | `ComposesMessages.php:363-373` | `readableTicket()` repete `TicketLookup::readable()` | Duas cópias da leitura com autorização, que podem divergir | Usar `lookup()->readable(...)` + o mesmo 404 | não | S |
| L8 | Simplificação | Baixo | `Inbox.php:170-199,240` | O guarda "já encerrado" aparece 3 vezes; `toggleAutoClosePause` e `toggleSlaAlarm` têm o mesmo corpo | Três cópias do mesmo guarda; dois métodos com o mesmo corpo | Um helper privado para o guarda; um privado comum para os dois toggles | não | S |
| L9 | Consistência | Baixo | `Inbox.php:122-132`; `ReplyClaim.php:38-50`; `ComposesMessages.php:382-399` | Duas redações e duas implementações de "perdeu a corrida do assumir" | Dois textos diferentes para a mesma situação | Uma redação só, a do `ReplyClaim` ("<Nome> assumiu esta conversa antes de você.", ou "Outra pessoa" sem responsável). O `can('claim')` FICA no `Inbox::claim` (o `ReplyClaim::claim` não confere a policy; quem confere é o `needed()`); quando a policy ou o `ClaimTicket` recusam, o aviso sai da mesma fonte do `ReplyClaim` | sim (D-L9) | S |
| L12 | Segurança | Baixo | `Queue.php:44`; `NewConversation.php:22` | `$search` sem teto vai a `ilike` a cada tecla | Busca de milhares de caracteres vai ao `ilike` a cada tecla | Teto de 100 caracteres no servidor (`updatedSearch` corta) | sim (D-L12) | S |
| S1/S9 | Performance | Médio | `Inbox.php:65,69,77,78`; `TicketLookup.php:12-15,49-52` | Com `?ticket=` o ticket é lido 4 vezes; `select` repete `findOrFail` + `authorize`; `handoff` lê sem escopo | 3 consultas a mais ao abrir por link (`?ticket=`) | O `select` lê e autoriza uma vez e passa o `Ticket` ao `handoff` (que deixa de ler); 403/404 iguais a hoje | não | M |
| S3 | Performance | Baixo | `TicketQueueQuery.php:50-51` | 2 consultas a `tags` por leitura da Fila (+1 com filtro) | 1 a 2 consultas a mais por leitura da Fila | Uma consulta, separada por `scope` em memória; o filtro usa a mesma coleção | não | S |
| S5 | Performance | Baixo | `NewConversationChoices.php:50` | Ticket inteiro só para `channel_id`; canais completos só para contar | Linhas inteiras lidas só para um id e uma contagem | `value('channel_id')`; canais por `pluck('id')` | não | S |
| S7 | Simplificação | Baixo | `TicketPanel.php:58,214-220` | Três definições de "setor que recebe" | A regra de "setor que recebe" pode divergir entre os três | Usar `SectorStatus::receivesTickets()` / `Sector::scopeReceivingTickets` | não | S |
| S8 | Simplificação | Baixo | `TicketLookup.php:71-77` | `get(['id'])->map(...)` + `array_values` | Ruído de conversão | Forma direta que o Larastan aceite (`pluck` vira `mixed`: manter `get([...])->map` se precisar) | não | S |
| N1 | Performance | Baixo | `TicketNoteTrash.php` (`restore`/`touchTicket`) | Menor da 1b: o ticket é lido 2 vezes no Desfazer | 1 consulta a mais no Desfazer da nota | Passar o ticket já lido ao `touchTicket` | não | S |

## Decisões do dono (07/12)

- **Abordagem 1** (simplificar nos arquivos atuais).
- **D-P1, selo some na hora:** ao abrir uma conversa sua ou sem dono, o selo de não lidas do cartão some no clique, pelo navegador,
  em vez de ~1,3 s depois com a Fila inteira redesenhada. As outras abas do mesmo usuário e a equipe continuam recebendo o
  `TicketSeen`. Quem só espia (supervisor, admin, ticket de outro) continua vendo o número real.
- **D-L9, um texto só:** perder a corrida do Assumir mostra "<Nome> assumiu esta conversa antes de você.", o mesmo do envio.
- **D-L6, painel travado:** o formulário de Transferir/Encerrar só é desenhado para quem pode transferir/encerrar.
- **D-L12, limites:** a busca da Fila e da Nova conversa corta em 100 caracteres; apagar nota exige que o autor ainda leia o ticket.
- **Menores:** entram C13 ("Ver anteriores" salta), N1 (find duplicado no Desfazer) e o N+1 pelo log real, que deu 0 avisos na
  production: fecha sem código, registrado aqui. O cartão novo sem "digitando…" fica para a 1d.
- **Production:** leitura dos logs feita com OK do dono; nada foi alterado.

## Fica de fora, e por quê

- P4, primeira página menor que 50: muda a rolagem inicial e contraria a página de 50 da leva navegador leve 2.
- C12, `realtime-reconnected` avisando todas as páginas: tem causa real (reação e edição não mexem em `updated_at`); só com medida.
- L11, o `Inbox` sem ticket redesenhando a cada `ticket.updated`: decisão comentada (o resumo do dia); só com medida.
- S10 (visibilidade x habilidades da policy): divergência deliberada e comentada.
- S12 (`showsContact`) e C11: já são "uma consulta só" por página/evento.
- S5, empate de `opened_at` entre dois tickets do contato: suspeita de bug sem prova; vai a `menores-pendentes.md`.
- Memorizar por requisição (S2 `counts`, S4 `Sector::count`, S6 canais/setores da Nova conversa, S11 `canHandleSector`), decisão
  minha depois do builder check: cada tecla e cada redesenho já são uma requisição nova, e na mesma requisição cada um roda uma
  vez (S2 só roda duas vezes na carga da página). Não corta nada no uso real, e um memo `scoped` ou no `User` daria valor velho no
  `Livewire::test` e numa requisição que muda e depois lê.
- C6, guardar o `lead` da página viva, decisão minha: propriedade privada não sobrevive à requisição, e a pública levaria
  `Message`/`Carbon` ao snapshot e precisaria de invalidação quando as notas da vizinha mudam. São 2 consultas leves por render.
- P5, trocar o `refresh()` do visto: o `refresh()` também traz mudanças concorrentes que quem chama pode ler; 1 consulta não paga o
  risco.
- Índices (`tickets.assigned_user_id`, `sector_id`, `contact_id`; trigram em `contacts` e `tickets.protocol`): só anotados no
  levantamento; nenhuma migration nesta fatia.
- `select` com `findOrFail` + `authorize`: trocar por `lookup->selected` daria 404 no lugar de 403; mantém-se o 403.

## Como provar

- Antes de C1, C2, C7 e S1: teste de caracterização que conta consultas (`DB::listen`) na abertura, num `message.created`, num
  `loadOlder` e no `select`, e fixa o estado que `open()` monta. Nasce verde; o ledger registra.
- P1: teste que serializa o `TicketSeen` despachado numa requisição com `X-Socket-ID` e afirma o `socket`; teste de que a Fila não
  recebe o próprio eco não é possível no PHP (é o Reverb): a prova no navegador fica para a conferência visual.
- P2: teste de render do cartão (marca presente para responsável e sem dono, ausente para quem espia) e conferência no navegador:
  selo some no clique; espiando, fica; "abrir A, depois B" (o selo de A não volta); "voltar à lista" no celular; mensagem nova
  em A depois de sair (o número volta).
- P3: `QueueDigestTest` + teste da Fila: trocar de conversa e receber um evento sem mudança visível não redesenha.
- C13: os testes de `TranscriptShellTest:84`, `TranscriptShellEventsTest:109` e `TranscriptPageTest:102-104` mudam para o novo
  caminho (página remontada com o lead na resposta do `loadOlder`) e a conferência visual mede o desvio com e sem mídia.
- Portão 7 completo, mais `conferente-visual` (Blade e CSS mudaram): local, 720p, 1080p, 2K e celular.

## Decisões minhas depois do builder check (o dono confere ao ler)

- P2 ganhou o atributo de "lido" posto no clique (Alpine no cartão), porque só esconder o selo enquanto o cartão está aberto o
  traria de volta ao abrir outro cartão ou voltar à lista no celular. É um toque mínimo no Blade da Fila, dentro do que a D-P1 pede.
- L9: o `can('claim')` continua no `Inbox::claim`; recusa da policy e derrota na corrida dão o mesmo aviso (hoje também dão).
- Saíram S2, S4, S6, S11, C6 e P5 (ver "Fica de fora").

## O que fica com quem constrói

- O nome do atributo e da marca do cartão (P2) e onde mora a regra do CSS.
- A ordem das tarefas, desde que as caracterizações venham antes do que elas protegem.
