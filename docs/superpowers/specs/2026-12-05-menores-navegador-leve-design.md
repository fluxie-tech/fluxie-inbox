# Menores do navegador leve — design

Data: 05/12/2026. Branch `fix/menores-navegador-leve` (da `main` em `4976c2d2`, depois das partes 1 a 3 do navegador leve).
Decisões do dono tomadas em três rodadas de perguntas no chat de 05/12 (registradas no ledger
`.superpowers/sdd/2026-12-05-menores-navegador-leve/progress.md`).

## Intenção

O dono quer que os achados menores das revisões não fiquem para trás: tudo o que ficou anotado nas seções "Segunda leva do
navegador leve", "Parte 1 do navegador leve" e "status do canal fora de ordem" de `docs/superpowers/menores-pendentes.md`, mais o
Menor 2 da revisão final da parte 3, entra nesta leva. Junto, a conferência no celular volta a valer.

Sucesso: cada item corrigido com teste (ou, nos dois itens de medir, medido e corrigido se ainda acontecer), as linhas
correspondentes saem de `menores-pendentes.md`, e a rc seguinte passa no staging em 720p, 1080p, 2K e no celular.

## Não objetivos e anti-objetivos

- Não mexer na production; ela sobe por Release, com o dono.
- Não refazer a Fila nem a conversa: cada item é uma correção pontual no dono certo.
- Anti-objetivo: nenhuma correção pode tirar acesso de quem hoje vê um ticket nem dar acesso a quem não vê.
- Anti-objetivo: o "Vendo esta conversa" (presença no canal `ticket.{id}`) não pode quebrar.
- Celular: nesta leva só se corrige o barato que a conferência achar (CSS ou poucas linhas). O resto vira lista para o dono.

## Restrições

- Laravel 13, Livewire 4.4 (build CSP), Alpine CSP, Reverb. Correção com a API nativa do Livewire, lendo o `vendor/` quando
  preciso; nunca JS paralelo ao Livewire.
- Autorização de canal: a regra que já existe em `routes/channels.php` para `ticket.{id}` (usuário ativo e `can('view')`).
- Conferência visual em 1280x720, 1920x1080, 2560x1440, 390x844 e 360x800.

## Approaches (itens com mais de um caminho)

### 1. Conversa recebe só os avisos do próprio ticket

Hoje `InboxEvent::broadcastOn()` (`app/Events/InboxEvent.php:36`) manda `message.created`, `message.status` e `ticket.updated`
só para `private-inbox` (e para `users.{responsável}`). Conversa (`Transcript`), ficha (`ContactCard`) e etiquetas
(`TicketTags`) ouvem o canal da empresa e descartam os outros tickets; cada aviso de outro ticket ainda gera uma requisição
por navegador com conversa aberta.

- **A (escolhida pelo dono): canal privado `ticket.{id}`.** O evento também sai em `PrivateChannel('ticket.'.$ticketId)`. O
  Laravel tira o prefixo `private-`/`presence-` antes de procurar a regra, então a autorização é a mesma de `ticket.{id}` que
  já existe, sem regra nova (confirmar com teste de autorização do canal privado). `private-ticket.N` e `presence-ticket.N`
  são canais distintos no Reverb: sair de um não sai do outro.
- B: nome novo (`ticket-events.{id}`) com uma segunda regra igual. Mesmo efeito, duas regras para manter iguais.
- C: escutar no canal de presença. Descartada: no fim do componente o Livewire chama `Echo.leave(canal)` para listeners
  `echo-presence` (`vendor/livewire/livewire/dist/livewire.esm.js:16771-16781`), o que derrubaria o "Vendo esta conversa".

Quem muda: `Transcript` e `TicketTags` passam a ouvir `echo-private:ticket.{id},...`. `ContactCard` continua no canal da
empresa (decisão do dono, 05/12): a ficha lista os outros atendimentos do contato e se atualiza quando qualquer ticket dele
muda. `Inbox`, `Queue`, `QueueItem`, `Banner` e `History\Index` também continuam no canal da empresa (precisam de todos os
tickets). O canal `private-inbox` continua recebendo os mesmos eventos.

Só `ticket.updated`, `message.created` e `message.status` saem no canal do ticket. `contact.updated` e `tags.changed` não têm
ticket e continuam só no canal da empresa, com os seus ouvintes como estão. Os ouvintes com o id no nome do canal saem de
`#[On]` para `getListeners()` (como em `Banner`). Cada ticket visitado deixa o `private-ticket.N` assinado até recarregar
(o Livewire só para de escutar canal privado, não sai dele): custo de um POST de autorização por ticket novo, aceito.

### 2. "Ver anteriores"

Hoje `Transcript::$shown` é uma quantidade (`app/Livewire/Inbox/Transcript.php:45`, `loadOlder` em :94): mensagem nova
empurra para fora a mais antiga carregada, e não há teto próprio.

- **A (escolhida): guardar a mais antiga + teto.** A conversa guarda o id da mensagem mais antiga mostrada; mensagem nova só
  soma. "Ver anteriores" recua 50 por vez até 1.000 mensagens na tela; depois o botão some e aparece o aviso de que o resto
  da conversa fica no Histórico depois de encerrar. Sem mensagens anteriores (`hasMore` falso), as notas anteriores à primeira
  mensagem passam a aparecer (hoje `TranscriptQuery.php:39` as corta).
- B: a mesma coisa sem teto. Descartada pelo dono.

### 3. Contagens em dobro sem conversa aberta

Fila (`Queue`) e resumo do dia (`Inbox`) fazem as mesmas 3 contagens (`TicketQueueQuery::counts`) e cada um chama
`Channel::showsNumberInHeader()` (`app/Models/Channel.php:85`).

- **A (escolhida): uma consulta em vez de três.** `counts` passa a fazer as três contagens numa consulta só (agregados com
  `FILTER`), e `showsNumberInHeader()` é lembrado dentro da requisição. Cada componente continua contando na hora: nenhum
  número pode sair velho.
- B: contar uma vez e reaproveitar entre os componentes. Descartada: numa requisição com vários componentes, uma ação que
  roda depois da primeira contagem deixaria o outro com o número de antes.

### 4. Status do canal

- **A (escolhida): reconsulta a cada 5 min + "Iniciando" condicional.** Um comando agendado a cada 5 min consulta a sessão
  de cada canal ativo no WAHA (o mesmo `ChannelLink::refresh` da tela de Canais) e grava a hora da consulta em
  Erro num canal é registrado no log e não para os outros. `ChannelLink::start()` só grava STARTING se nenhum status chegou
  pelo webhook durante o início: relê o canal depois da chamada ao WAHA e não grava se `last_event_at` mudou desde a
  leitura de antes (o webhook sempre grava `last_event_at`; `status_event_ms` só quando o WAHA manda `timestamp`).
- **Ajuste depois da revisão (chamada minha):** a reconsulta **não** grava `status_event_ms`. Essa marca usa o relógio do
  WAHA; gravar o relógio do app nela faria, com os relógios desencontrados, o app descartar um webhook verdadeiro mais novo.
  Se uma repetição atrasada de webhook velho desfizer a reconsulta, a reconsulta seguinte (5 min) corrige de novo; as
  repetições do WAHA param em ~13 min.
- B: consultar só canais fora de WORKING. Descartada: não pega o caso "o app acha que está conectado e caiu".

## Itens com um caminho só

| # | Item | Onde | O que muda |
|---|------|------|------------|
| 5 | Nova conversa e Ctrl+K montados em toda carga | `inbox.blade.php:64`, `contacts/index.blade.php:93`, `history/index.blade.php:165`, `layouts/app/sidebar.blade.php:121` | Carregar logo depois da página (não por viewport: a janela está fechada e precisa receber o evento de abrir e o atalho) |
| 6 | Conversor de áudio e editor do bot no JS de toda página | `resources/js/voice-config.js:7`, `resources/js/app.js:41` | `webm-to-ogg` só quando gravar; o editor do bot só na página do editor. A página do editor tem de abrir igual |
| 7 | Respostas rápidas velhas na lista do "/" | `resources/js/quick-reply-search.js` | Recarregar a lista ao abrir |
| 8 | Editar perde o texto quando passa o prazo de 15 min | `resources/js/conversation-context-menu.js` (`saveEdit`) | O texto digitado fica na tela com o aviso de que o prazo acabou |
| 9 | Foco em botão escondido depois de reagir, escolher item ou salvar | menu da bolha | O foco volta para a bolha |
| 10 | Menu da bolha 8,8 px fora da tela (uma vez, 720p) | `resources/js/menu-placement.js` (`placeMenu`) | Medir depois de desenhar e sempre prender dentro da tela |
| 11 | Cabeçalho de celular com segundo seletor de densidade | `layouts/app/sidebar.blade.php:96` | Sai o do cabeçalho; fica o do menu lateral (no celular, pela gaveta) |

## Itens de medir antes

| # | Item | Como medir | Se acontecer |
|---|------|-----------|--------------|
| 12 | ~13 "Undefined variable" no console ao trocar de conversa quando chega `ticket.updated` do ticket que se deixa | Servidor local com Reverb, CPU 6x, evento aos 300 ms da troca (como em 04/12) | Não aplicar resposta a componente já removido, com a API do Livewire no cliente. Pouco provável que o item 1 resolva: a ficha continua ouvindo `contact.updated` e `tags.changed` no canal da empresa |
| 13 | Corrida com cliques rápidos entre bolhas | Navegador, cliques alternados rápidos entre duas bolhas | Corrigir no menu da bolha |

## Celular

Depois das correções, conferência em 390x844 e 360x800 das telas de Fila, conversa, Histórico e Contatos. O que for CSS ou
poucas linhas entra nesta leva; o resto vai para uma lista que o dono escolhe (a auditoria antiga está em
`docs/ux-audit/2026-11-15-ux-audit-mobile.md`).

## Fica para o construtor

- Os nomes e a forma dos testes; a forma exata da consulta agregada; onde mora o comando agendado e seu nome.
- Como a página do editor do bot carrega o seu JS (entrada própria do Vite ou `import()`), desde que o Alpine registre o
  componente antes de iniciar.
- O cursor do "Ver anteriores" é a dupla `(sent_at, id)` da mais antiga, não só o id: a consulta ordena por `sent_at`, e
  mensagem recuperada ou importada pode ter id alto e `sent_at` antigo.
- O texto do aviso de prazo da edição e do aviso de teto do "Ver anteriores".
- Ao terminar cada item, a linha correspondente sai de `docs/superpowers/menores-pendentes.md`; o `DESIGN.md` acompanha o que
  descreve (canais e ouvintes da conversa).
