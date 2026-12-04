# Navegador leve: o app parar de travar em computador com pouca memória

Data: 04/12/2026. Dono: Jessé. Branch da parte 1: `perf/conversa-leve`.

## Intenção

O app trava em computadores com menos memória que a máquina de desenvolvimento (32 GB): clique que não responde, conversa que
não abre, Encerrar que trava, tela que não carrega. Na máquina do dono não acontece. O dono quer menos código e menos trabalho no
navegador, sem perder o que o app faz hoje.

A análise de 04/12 (pesquisa na doc do Livewire 4 e do Laravel 13, web.dev e developer.chrome.com; quatro auditorias do código
com verificação independente; medição no staging com a CPU 6x mais lenta) mostrou que o peso não está no tamanho do JS (54 KB
com gzip) nem no tamanho dos arquivos Blade. Está em três lugares:

1. **Abrir a conversa.** Com 32 mensagens o servidor devolve 598 KB de HTML; do clique ao fim do desenho: 1,4 s (CPU normal) e
   5,0 s (CPU 6x), com uma tarefa única de 2,5 s com a tela congelada. Cada mensagem custa ~13 KB e ~51 elementos, 56% deles
   menus escondidos (o menu inteiro, uma segunda barra de reações e o editor, em cada bolha). A conversa carrega até 200
   mensagens (`TranscriptQuery.php:14`).
2. **A Fila inteira volta a cada clique.** A Fila não tem limite (`TicketQueueQuery::open`) e, no uso do dono, tem 100 a 150
   conversas abertas. Ela mora no mesmo componente que o compositor e os painéis (`Inbox.php:353-377`), então enviar, assumir,
   abrir Transferir ou receber uma mensagem redesenha os 150 cards.
3. **Tempo real espalhado.** Toda mensagem de qualquer cliente gera `ticket.updated`, que redesenha em toda aba aberta a Fila,
   a ficha, as etiquetas, a faixa do topo e o selo do menu (no Histórico, a lista e a conversa aberta também). Cada card da Fila
   assina um canal de presença próprio (150 assinaturas e 150 pedidos de autorização) e um relógio de 1 s reavalia todos os
   cards mesmo sem mudança.

## Objetivos

- Abrir uma conversa e clicar dentro dela sem congelar a tela num PC fraco, com a Fila cheia (150 conversas).
- Um evento de tempo real redesenha só o que mudou na tela de quem está vendo.
- Menos código: apagar o que duplica, simplificar antes de otimizar.
- Blade da tela da conversa dividido em partes legíveis.

## Fora do escopo (segunda leva, já anotada em `docs/superpowers/menores-pendentes.md` nesta mesma branch)

- Os dois MutationObservers do documento (`alerts.js:228`, `alert-dismiss.js:88`) e o `setInterval` de 5 s.
- Voltar à aba recarregar 5 a 6 componentes sempre (`alerts.js:294-299`); a saída é só recarregar após ~60 s fora ou queda do
  websocket.
- `new-conversation` e a paleta de busca montados em toda tela (candidatos a `lazy`).
- Import dinâmico do `webm-to-ogg` e dos módulos do editor de automação.
- Cabeçalho de celular duplicado no layout (`sidebar.blade.php:58-114`): celular está fora desde 23/11; não mexer sem o dono.
- Canal de websocket por ticket para a conversa aberta (hoje ela ouve o canal da empresa e descarta os outros tickets).

## Não pode acontecer (anti-objetivos)

- Perder o que o dono pediu em levas anteriores: presença da equipe ("quem está vendo" e "digitando" no cabeçalho da conversa,
  tela Equipe), tempo real na Fila, Histórico e Contatos, rascunho salvo, onda do áudio, reações, responder citando, editar,
  apagar, reenviar, notas com @menção.
- Esconder conversa da Fila (todas as abertas continuam visíveis).
- Mensagem que vai para o cliente sem o atendente ver o texto no campo (ver respostas rápidas).
- Ficar mais lento na máquina rápida.

## Decisões do dono (04/12)

| Tema | Decisão |
|------|---------|
| Mensagens ao abrir a conversa | As últimas **50**, com "Ver anteriores" no topo (mais 50 por clique) |
| Iniciais de "quem está vendo" | **Saem dos cards da Fila**; ficam só no cabeçalho da conversa aberta |
| Fila | **Todas** as abertas visíveis; separar para redesenhar só quando a lista muda |
| Separar a Fila | **Componente Livewire próprio** (padrão do `Transcript`), não `@island` |
| Menu da mensagem | **Um menu e uma barra de reações para a conversa inteira**, abertos sobre a bolha clicada |
| Alt+P no compositor | **Remover** (regra: sem atalhos de teclado) |
| Respostas rápidas | Botão abre a lista **sem ir ao servidor**. A lista do `/` **fica**, filtrando no navegador. Quando sobra uma resposta, **1º Enter põe o texto no campo, 2º Enter envia**. Nada sai sem passar pelo campo |
| Entrega | **4 partes, nesta ordem**, cada uma testada e medida no staging antes da próxima |
| Pendências antigas incluídas | T4, T7 (presença), T8 (Equipe), T10 (notas sumindo), `contact.updated` redesenhando tudo |

## Abordagens consideradas

**Separar a Fila.**
- **Componente próprio (escolhida).** A Fila vira `Inbox\Queue` (nome final do construtor), filho do `Inbox`, como o
  `Transcript` já é. Só se redesenha quando ela própria muda. Padrão documentado ("Start with extracting a Blade component
  first", nesting.md) e provado no projeto.
- `@island` no `Inbox`: menos arquivo, mas a ilha só enxerga propriedades públicas e `with()`
  (`vendor/livewire/livewire/src/Features/SupportIslands/HandlesIslands.php:202-225`), é pulada no re-render do pai, e
  atualizá-la pelo tempo real depende de `renderIsland()`, que não está na documentação. Rejeitada pelo risco a cada
  atualização do Livewire.
- Compositor como componente próprio e Fila no pai: não alcança `select()` e `openPanel()`, que também redesenham a Fila.
  Rejeitada.

**Menu da mensagem.**
- **Um menu só (escolhida).** Estende o `conversationContextMenu` que já fica na raiz do transcript
  (`transcript.blade.php:28-35`). A bolha fica com o botão do menu e os `data-*` de que o menu precisa (id, permissões, se tem
  texto para copiar etc.). Corta o HTML vindo do servidor e os elementos na tela.
- `<template x-if="open">` por bolha: corta os elementos na tela, mas o servidor continua mandando os ~13 KB por mensagem e o
  morph continua comparando. Metade do ganho. Rejeitada.

**Ilhas para o "Ver anteriores".** O `wire:island.prepend` do Livewire 4 faria o carregamento incremental, mas traz as mesmas
restrições de ilha. Escolhido: o `Transcript` guarda quantas mensagens mostra (50, 100, 150...) e redesenha; o custo maior só
acontece quando o atendente pede.

## Como (decidido)

### Parte 1: conversa leve (branch `perf/conversa-leve`)

1. **Menu único da mensagem.** Sai de cada bolha o `x-data="messageMenu"` com o menu inteiro (`transcript.blade.php:219-272`), a
   barra de reação rápida (`:283-295`) e o `x-data="messageEdit"` sempre presente (`:108`). Um menu e uma barra de reações na raiz
   do transcript abrem sobre a bolha clicada. O editor de mensagem é montado só na bolha em edição. Os 4 ouvintes `.window` por
   bolha somem (ficam os da raiz). Mesmos botões, mesmas permissões, mesma posição visual.
2. **50 mensagens e "Ver anteriores".** `TranscriptQuery` carrega as 50 mais recentes e as notas do mesmo intervalo de tempo
   (resolve T10: hoje pega as 200 notas mais antigas e as novas podem sumir). "Ver anteriores" no topo busca mais 50, mantendo a
   mensagem que estava na tela no mesmo lugar. A citação de mensagem fora do que foi carregado já não rola (`quote-jump.js:1-2`);
   manter assim.
3. **Compositor à prova de falha.** Sem o Alpine ligado, enviar não pode recarregar a página nem pôr o rascunho na URL (visto na
   produção: `/inbox?draft=...`). `method="dialog"` no `<form>` de `inbox.blade.php:465` (fora de um `<dialog>`, o envio nativo
   não navega); o `submit.prevent` do Alpine segue igual.
4. **Áudio.** Com a onda já guardada no navegador (`audio-player.js:76-82`), não baixar nem decodificar o arquivo de novo: tratar
   como onda do servidor (só `audio.src`).
5. **Fotos e vídeo.** A prévia ampliada de cada foto (`media.blade.php:41-48`, teleportada para o `body` com `<img>` sem lazy) só
   existe quando aberta, como o PDF já faz (`:111`). Vídeo fica com `preload="metadata"` (decisão do dono, 04/12: manter o primeiro quadro).
6. **Alt+P.** Apagar o ouvinte (`inbox.blade.php:366`) e o texto "(Alt+P alterna)" (`:545`).
7. **Respostas rápidas no navegador.** As respostas do usuário (até 50, `QuickReplyLookup::all`) vêm uma vez com o compositor; o
   botão abre a lista sem ir ao servidor (sai `toggleQuickReplies` e o `$wire.set` do `click.outside`). Digitar `/` filtra a mesma
   lista no navegador (sai o `$wire.$set('draft')` com debounce de `:532` e `useQuickReply`). Setas e Enter como na lista do `@`
   (`composer-mode.js`, `mentionKey`): Enter põe no campo a resposta destacada; com uma só na lista, ela já está destacada. O
   texto entra editável e o próximo Enter envia. A lista completa das respostas que o usuário vê (sem o corte de 50 do botão: o
   cadastro não tem teto) vem do servidor uma vez, na primeira abertura do botão ou no primeiro `/`, por um método `#[Renderless]`;
   depois o filtro é todo no navegador. O `expandShortcut` do servidor (`ComposesMessages::send`, `:158-165`) **fica** como rede de
   segurança: ele já põe o texto no campo em vez de enviar, e cobre o Enter que o navegador não interceptar (Alpine desligado).
8. **Cálculo de apresentação fora do Blade.** As ~45 linhas de `@php` por mensagem (`transcript.blade.php:60-105`) vão para o PHP
   que monta a linha do transcript (`TranscriptTimeline` ou uma classe de apresentação ao lado), com as permissões calculadas uma
   vez por render, não 5 a 6 por mensagem.

### Parte 2: tempo real

1. **Cada componente ignora o evento de outro ticket ou contato.** `TicketTags` e `ContactCard` dão `skipRender()` quando o evento
   não é do ticket (ou contato) na tela; o `ContactCard` fora do modo compacto deixa de ouvir `ticket.updated` (por
   `getListeners()`, não ida e volta para descartar). `History\Index` só redesenha se o ticket do evento está na página mostrada ou
   aberto. `contact.updated` na Fila, Histórico e Contatos só redesenha se o contato está na tela (pendência antiga).
2. **Faixa do topo e selo do menu continuam ao vivo, mais baratos** (dono, 04/12: "manter como hoje, otimizando o código"). A
   faixa (`Banner.php:29`) e o selo da Fila (`QueueItem.php:22`) seguem ouvindo `ticket.updated`, mas no evento só recalculam o
   número (`AlertRecipients::breachedFor`, contagem da Fila) e dão `skipRender()` quando ele não mudou. Quase todo evento passa a
   não trazer HTML.
3. **Presença sem relógio inútil (T4).** O `tick()` de `ticket-presence.js:166-175` só faz `version++` quando algo mudou ou venceu
   ("vendo" e "digitando" que expiraram). Parado, o custo vai a quase zero.
4. **Cards sem iniciais (T7).** Sai o `ticketViewers` do `queue-card.blade.php:36-42`: some um canal de presença por card. Fica um
   canal, o da conversa aberta (cabeçalho, `inbox.blade.php:197`).
5. **Tela Equipe sem um canal por conversa (T8).** Hoje a Equipe assina `ticket.{id}` para cada conversa aberta
   (`team/index.blade.php:5-7`, sem limite). Quem está vendo uma conversa passa a anunciar isso também no canal `team` que toda
   página já assina (`team-presence.js:26`); a Equipe lê dali. Sai a varredura do DOM a cada segundo (`team-presence.js:62-77`) e
   o refresh da Equipe ganha um freio (debounce).
6. **Um relógio para os horários relativos.** `relative-time.js:37` cria um `setInterval` por elemento (2 por card, 20 no sino);
   passa a um relógio compartilhado.

### Parte 3: Fila separada e Blade da conversa

1. **Fila como componente próprio.** Vão para ele: cabeçalho da fila (busca, abas, etiqueta, ordem), lista e cards
   (`inbox.blade.php:18-145`), as contagens e o card de encerrado (hoje duplicado inline em `:76-97`, passa a usar o
   `queue-card`). O `Inbox` fica com a conversa, o cabeçalho, os painéis e o compositor. Clicar num card avisa o `Inbox`; o card
   selecionado se destaca sem redesenhar a lista inteira. A Fila se redesenha quando muda (evento de ticket da fila, busca, aba,
   etiqueta, ordem, densidade), não a cada ação do compositor ou do cabeçalho.
2. **Cards fora da tela não custam desenho:** `content-visibility: auto` com `contain-intrinsic-size` nos cards da Fila (web.dev).
3. **`inbox.blade.php` em partes**, com `@include` (convenção do projeto: `queue-card`, `quote-preview`): cabeçalho da conversa,
   Transferir, Encerrar, compositor, resumo.

### Parte 4: limpezas

1. Cartão do canal consulta o WAHA a cada 5 s só enquanto não está conectado (`channel-card.blade.php:20`), como backups e system.
2. Sino: itens sem `x-data="relativeTime"` (`bell.blade.php:41`); o texto vem pronto do servidor.
3. CSS: apagar `resources/css/app.css:6-7` (repetem o `@source` do `flux.css` e apontam para `flux-pro`, que não existe) e um
   `@source not` para as stubs do `flux:card`, que o app não usa (medido: −119 KB, −26%). Conferir que nenhuma tela usa
   `flux:card` antes.
4. Aviso "WhatsApp desconectado" num lugar só: sai `WhatsappWarning` (classe, view, teste) e fica a faixa do topo.
   **Atenção:** as regras diferem (`SidebarState::whatsappDown` exige nenhum canal ativo `WORKING`; a faixa olha canal a canal).
   Vale a regra da faixa.
5. Relatórios usam o `x-panel` que já existe (`reports/index.blade.php`, 5 blocos copiados).
6. Ficha do contato: modo compacto e completo em arquivos separados; a regra de link dos atendimentos anteriores vai para
   `ContactCardData` (hoje duplicada no Blade, `contact-card.blade.php` ~26-32 e 147-148).

## Entrega

Um plano só (`docs/superpowers/plans/2026-12-04-navegador-leve.md`) com a **parte 0** (cenário do seeder e medição de base) e a
**parte 1** detalhadas; as partes 2 a 4 esboçadas, refinadas depois da medição da anterior. Um branch e um PR por parte, cada um
saindo da `main` depois do merge do anterior (PR empilhado fecha com o auto-delete). A spec e as notas vão no PR da parte 1.

## Notas para o construtor (do builder check)

- O `transcript.blade.php` também serve o Histórico (`history/index.blade.php:151`, `readonly`). O menu único vale lá e respeita
  `$readonly`; o Histórico mantém o limite de 200 com `hasMore` (`HistoryTicketView.php:17`).
- "Editar" no menu único liga o editor da bolha pelo navegador, sem ida ao servidor.
- Parte 3: `TicketQueueQuery::snapshot` entrega dados das duas metades. Dividir em dois: a Fila fica com listas, contagens,
  etiquetas e `showSector`; o `Inbox` com o que o cabeçalho usa (`clientPresence` do ticket aberto, `showChannel`). `tab`, `tagId`,
  `search` e a ordem passam ao filho com o `#[Url]`; os testes do `Inbox` que fazem `->set('tab')` etc. migram.
- O payload de `ticket.updated` tem `ticket_id`, `message_id` e `type` (`InboxEvent::broadcastWith`). Se o `ContactCard` compacto
  precisar saber o contato, acrescentar `contact_id` ao payload.
- Sino: a parte 2 move o `relativeTime` para o relógio compartilhado e a parte 4 o tira dos itens do sino; com o texto vindo do
  servidor, o "há X min" não avança com o menu aberto (aceito: o sino redesenha a cada alerta e ao navegar).

## Como medir (cada parte)

- Cenário novo no `AmbienteDeTesteSeeder` (classe em `database/seeders/Cenarios/`, com assert no `AmbienteDeTesteSeederTest`):
  **150 conversas abertas** e **uma conversa com 200 mensagens** (texto, foto, áudio, notas no meio). O `FilaCheia` atual é menor.
- Antes da parte 1, medir a base local e no staging, CPU 6x pelo chrome-devtools: KB do POST ao abrir a conversa, tempo do clique
  ao fim do morph, maior tarefa longa, elementos no DOM, canais de websocket, timers. Repetir ao fim de cada parte e registrar no
  ledger.
- Meta da parte 1: abrir a conversa de 200 mensagens em CPU 6x sem tarefa acima de 500 ms. Meta da parte 3: ação do compositor
  com 150 cards na Fila não devolve o HTML da Fila.

## Restrições

- Laravel 13, Livewire 4.4.10 com `csp_safe` (avaliador CSP do Alpine: expressões simples, lógica em `Alpine.data`), Flux 2 free.
- Sem dependência nova.
- Testes: Livewire (PHP) para servidor e markup; `node --test tests/js` para a lógica JS que sair do Blade (presença, filtro das
  respostas rápidas, relógio).
- `DESIGN.md` muda no mesmo commit quando o comportamento descrito mudar.
- Production não se toca; staging para medir.

## Deixado ao construtor

- Nomes de classes, eventos e arquivos novos.
- Como o menu único recebe os dados da bolha (`data-*` ou objeto por id), desde que o HTML por mensagem caia de verdade.
- Como manter a posição da rolagem no "Ver anteriores".
- Como a Fila e o `Inbox` se avisam (evento Livewire ou propriedade), desde que a ação do compositor não redesenhe a Fila.
