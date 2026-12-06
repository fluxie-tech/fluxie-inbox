# Navegador leve, 2ª leva: chegar aos 500 ms

Data: 06/12/2026. Dono: Jessé. Branch da parte 1: `perf/navegador-leve-2-menores`.
Spec anterior: `docs/superpowers/specs/2026-12-04-navegador-leve-design.md` (1ª leva, PRs #193 a #196).

## Intenção

A 1ª leva fez a conversa abrir em 1,22 s de tarefa longa (CPU 6x, 205 cartões na Fila). Antes eram 19,6 s. A meta era 500 ms
e não foi atingida. O dono quer terminar o trabalho: abrir e usar a conversa sem a tela congelar num PC fraco, com a Fila
cheia, sem perder nada do que o app faz.

O que sobrou, medido:

- **A conversa ainda é pesada por bolha.** O `Transcript` é 311 KB dos 400 KB da resposta, cerca de 4,6 a 5,8 KB por bolha.
  Os pesos são: comentários de morph do Livewire (22%), o botão de reação `flux:button` (21%) e as classes do botão do menu
  (18%).
- **O redesenho da conversa cresce com o que está carregado.** São 312 KB com 50 mensagens e 1,2 MB com 200. Cada mensagem
  nova, reação ou "Ver anteriores" redesenha tudo.
- **A Fila custa 1 MB e cerca de 0,4 s de servidor a cada evento.** O Blade dos cartões é 75% do tempo, e só o avatar é 39%
  dele. Cada mensagem do cliente redesenha a Fila duas vezes.
- **Abrir a conversa ainda acorda 5 componentes,** porque marcar como vista dispara um `ticket.updated` completo. O "Nova
  conversa" também se recarrega a cada abertura.

Medição de base no staging, em 06/12, com a carga fictícia de 150 conversas. O piso de rede é de uns 165 ms.

| O quê | Até o 1º byte | HTML |
|---|---|---|
| Abrir `/inbox` (Fila inteira, 153 cartões) | 765 a 1.363 ms | 962 KB (40 KB gzip) |
| Abrir a conversa longa (200 mensagens) | 446 a 491 ms | 409 KB (28 KB gzip) |
| Abrir uma conversa curta | 372 a 521 ms | 96 KB |
| `new-conversation:__lazyLoad` extra a cada abertura | 257 a 291 ms | 21 KB |

Os levantamentos detalhados desta spec ficaram no scratchpad da sessão de 06/12, fora do git. O que importa deles está aqui.

## Objetivos

- Abrir uma conversa com no máximo **500 ms de tarefa longa** (CPU 6x no chrome-devtools, Fila com 150 a 205 cartões).
- Um evento de tempo real redesenha só o que mudou. A mensagem nova não redesenha a conversa inteira, e marcar como vista não
  acorda a tela toda.
- Menos HTML por bolha e por cartão, sem mudar o que o atendente vê.
- Fechar os menores que tocam os mesmos arquivos.

## Fora do escopo

- **Trocar a arquitetura da Fila** (componente por cartão ou "Mostrar mais"). Esta leva enxuga a Fila e mede. A escolha
  entre as duas é do dono depois da medição, numa spec ou adendo novo.
- O bug do status do canal fora de ordem. Ele já está corrigido no branch `fix/status-canal-fora-de-ordem`, ainda não
  mergeado, e segue o caminho dele.
- Os outros itens de `menores-pendentes.md` que o dono não escolheu: T2, T9, M-4, M2 e o `phpmd.xml`.

## Não pode acontecer (anti-objetivos)

- Perder qualquer coisa que a 1ª leva protegeu: presença, "digitando", tempo real, rascunho, onda do áudio, reações, citar,
  editar, apagar, reenviar, notas com @menção, animação da bolha nova.
- Esconder conversa da Fila. Todas as abertas continuam visíveis; isto vem da 1ª spec e continua valendo.
- Uma atualização trocar blocos de lugar ou misturar estado entre bolhas ou cartões. É o risco de desligar os marcadores de
  morph, e precisa de conferência no navegador.
- Perder o acesso por teclado ao menu e à reação da bolha. Também não entra atalho de teclado novo: o dono não quer atalhos
  para operar.
- Ficar mais lento na máquina rápida, ou piorar a carga inicial da Fila.

## Decisões do dono (06/12)

| Tema | Decisão |
|------|---------|
| Forma | Uma spec com partes; um branch e um PR por parte; cada parte medida no staging antes da próxima |
| Ordem | Menores (com a parte 4 da 1ª spec) → bolha leve → conversa por página → Fila enxuta |
| Menores | Todos os grupos entram: tempo real, Fila e presença, servidor, conversa |
| Selo do menu | Igual à faixa: o silenciado sai do selo, e a regra é uma só (`AlertRecipients::breachedFor`) |
| Respostas rápidas | Carregam uma vez e recarregam por evento: criar, editar ou apagar, **e também quando os setores do usuário mudam** |
| Marcar como vista | Evento próprio `ticket.seen`, **ouvido só pela Fila** |
| N+1 (`preventLazyLoading`) | **Só aviso no log** em dev e teste; a leva corrige o que aparecer; o erro de verdade vem depois |
| Bolha: botões | **Um botão de menu e um de reação flutuantes por conversa** para mouse e toque, no lugar dos dois botões por bolha; **cada bolha mantém um único botão nativo mínimo** para teclado e leitor de tela (decidido depois do builder check) |
| Bolha: marcadores | **Desligar `inject_morph_markers` no app todo** |
| Bolha: `content-visibility` | Só se o trace mostrar que layout e pintura pesam |
| Conversa por página | Um componente filho por página; a **última página (a viva) com cerca de 15 mensagens**; o pai avisa a página que mudou **por evento**, sem props `#[Reactive]` (decidido depois do builder check) |
| Fila | **Enxugar e medir antes**; a escolha de arquitetura vem depois |
| Menores pendentes que entram | Presença no navegador (T3, T4), rascunho de nota que some, segurança do envio no `Inbox` (M-5, T5, T6, F2) e testes frágeis (`ContactLiveTest` e os 7 `assertNotPushed`) |
| Carga no staging | Fica até o fim da leva; sai com `bash .superpowers/seed-medicao/staging.sh remove` |

## Abordagens consideradas

**Fila.** Medidas locais com 205 cartões:

| Abordagem | O que dá | O que custa | Decisão |
|---|---|---|---|
| A. Enxugar | Avatar próprio no cartão (até −35% do render), um redesenho por mensagem do cliente em vez de dois, presença lida só na carga, pular evento de ticket que o usuário não vê | Mantém 1 MB por evento quando algo muda | **Escolhida agora** |
| B. Componente por cartão | Atualizar um cartão custa ~80 ms e 21 KB fixos (protótipo medido) | Carga inicial +530 ms de servidor e +200 KB; 206 componentes no navegador (não medido); ~23 arquivos de teste reescritos | Depois da medição, com o dono |
| C. "Mostrar mais" por seção | −60% na carga e em cada evento | Esconde conversa, o que é anti-objetivo | Só com o dono revendo o anti-objetivo |
| D. `wire:stream` do cartão | Cobre 40 a 60% dos eventos | Não reordena; não se sabe se o proxy do Coolify deixa o stream passar | Reserva |
| `@island` | — | Não cabe dentro de `@foreach` (doc do 4.4) | Descartada |
| Lista em Alpine a partir de JSON | — | É o JS paralelo que o dono proibiu | Descartada |

**Bolha.** Classes nomeadas no CSS e botão próprio no lugar do `flux:button` são diretos. O dono escolheu as duas opções mais
agressivas: botões flutuantes por conversa (−28 KB e ~100 elementos a mais que só deixar os botões leves) e marcadores
desligados no app todo (−70 KB, contra −48 KB de só agrupar as partes raras). O preço é o risco de morph e de teclado, que vai
para a conferência visual.

**Conversa.** Um filho Livewire por página. A primeira versão desta spec usava props `#[Reactive]`. O builder check mostrou
no vendor (`livewire.esm.js` `interceptPartition` e `getDeepChildrenWithBindings`; `SupportReactiveProps::shouldSkipUpdate`)
que toda ação de qualquer ancestral, inclusive o `Inbox`, junta um commit de cada filho reativo. Esse filho só é pulado se o
pai direto renderizou o stub. Uma ação do `Inbox`, como o `typing()` que sai a cada poucos segundos, redesenharia todas as
páginas. O dono escolheu o aviso por evento.

| Alternativa | Por que ficou de fora |
|---|---|
| Props `#[Reactive]` | Qualquer ação do avô redesenha todas as páginas |
| Remontar a página trocando a chave (`page-{id}-{rev}`) | Mais simples, mas perde áudio, menu aberto e Alpine da página |

| Alternativa | Por que foi descartada |
|---|---|
| `@island` | Não cabe em laço e não corrige o separador entre páginas |
| `#[Renderless]` com `$wire` | É JS paralelo |
| `wire:replace` | Perde o estado do Alpine e do áudio |
| `lazy` | Só atrasa a carga, não isola o redesenho |
| Filhos que ouvem o Echo sozinhos | N filhos hidratam por evento de websocket, e não resolve o `lead` |

## Como (decidido)

Cada parte segue os portões do `CLAUDE.md`: plano próprio, SDD, TDD, revisão e portão 7. Depois de cada parte vem a medição
no staging (ver "Como medir").

### Parte 1a: menores de tempo real, servidor, conversa e Fila (branch `perf/navegador-leve-2-menores`)

**Conversa**
1. **`wire:key="new-conversation"`** em `inbox.blade.php:64`, `contacts/index.blade.php:94` e `history/index.blade.php:165`.
   Sem chave, o Livewire gera uma a partir do último `wire:key` do pai, que é o do rodapé (`composer-{ticket}-{modo}`). Ela muda
   a cada ticket e a cada Assumir, e o filho é remontado com o placeholder do `defer`. Também ganham chave
   `settings.holidays` (`business-hours-page.blade.php:45`) e `settings.auto-close` (`closing.blade.php:55`).
2. **`closeAll` com guarda:** `transcript.blade.php:38` passa a usar `scroll.window.capture.passive` e só fecha se algo
   estiver aberto (`conversation-context-menu.js`).

**Tempo real**
3. **`ticket.seen`:** `MarkTicketSeenByAgent` deixa de despachar `TicketUpdated` e despacha `TicketSeen`, com `ticket_id`.
   - Só a `Queue` ouve. `Inbox`, `ContactCard`, `Banner`, `QueueItem` e `Transcript` não ouvem.
   - O builder check conferiu todos os ouvintes de `ticket.updated`, inclusive `History\Index` e `team-presence.js`: nenhum
     depende do visto.
   - `TicketSeen` sobrescreve `broadcastOn` para ir só ao canal `inbox`. Se herdasse do `InboxEvent`, iria também a
     `ticket.N` e `users.N`.
   - O envio (`OutgoingMessages.php:61`) marca como visto e depois despacha o seu `TicketUpdated`. Ali o visto **não** emite
     `TicketSeen`, para a Fila não redesenhar duas vezes. Minha decisão.
   - Os testes `AgentSeenTest.php:62-70` e `:159-166` passam a esperar `TicketSeen`.
4. **B1:** sair do `private-ticket.N` ao trocar de conversa, com `Echo.leaveChannel('private-ticket.N')`. Não usar
   `Echo.leave('ticket.N')`: ele sai também do `presence-ticket.N` e derrubaria a presença. Isso acontece no `unwatch` de `ticket-presence.js`, num
   `setTimeout(0)` depois do cleanup do Livewire (o `Echo.private` recria o canal se a saída vier antes) e só se o ticket não
   foi reaberto. O `Transcript` do Histórico também precisa sair; o construtor decide se o contador vai para a raiz do
   `transcript.blade.php`.
5. **B2:** `MessageStatusChanged` vai só para `ticket.N`. `TicketUpdated` vai para `inbox` e `ticket.N`, sem `users.N`.
   `MessageCreated` continua nos três, porque o som do responsável vem do `users.N`.
6. **B3:** o evento leva `contact_id` quando existe. O `ContactCard::refresh` pula sem consultar se o contato é outro, e o
   `find` repetido entre `refresh` e `render` sai.

**Fila e presença**
7. `ClientPresence::states` passa a usar `Cache::many`.
8. `client-presence.js` muta o store por chave, sem reatribuir o objeto.
9. `PREVIEW_SQL` passa a `left(body, 200)`.
10. O avatar só leva `x-data` quando tem foto.

**Servidor**
11. `refresh-channel-status` ganha `->runInBackground()`.
12. `Model::handleLazyLoadingViolationUsing(...)` grava aviso no log fora da produção. A leva roda a suíte, lê os avisos e
    corrige os `with()` que faltam.
13. `LastInboundMark::note` esquece a marca (`Cache::forget`, num `try` próprio) quando o lock ou o cache falha.

**Selo igual à faixa**
14. `SidebarState::counts()['breached']` passa a usar `AlertRecipients::breachedFor($user)->count()`. Para quem não é
    supervisor, o número muda de propósito: o `breachedFor` filtra por responsável e setor. `QueueItemTest` e `BannerTest`
    precisam ser atualizados.

**Respostas rápidas**
15. Um store Alpine global carrega a lista uma vez, na primeira necessidade. Ela é marcada como velha por um evento novo
    `quick-replies.changed`, no canal `inbox`, no molde do `TagsChanged`. O evento dispara:
    - ao salvar ou apagar uma resposta;
    - em `DeleteSector`;
    - onde os setores de um usuário mudam.

    `realtime-reconnected` também marca a lista como velha. A próxima abertura recarrega.

**Menores pendentes escolhidos**
16. Os itens escolhidos pelo dono:
    - `composer-mode.js:44`: o rascunho de nota volta depois do reload, lembrando o modo no `sessionStorage`.
    - T3 (`presence-state.js`) e T4 (`ticket-presence.js` e `echo.js`), como descritos em `menores-pendentes.md`.
    - M-5: `Inbox::$ticketId` com `#[Locked]`, e `send` e `sendVoice` com o filtro de visibilidade. Os testes que usam
      `->set('ticketId', ...)` passam a usar `->call('select', id)`.
    - T5, T6 e F2, em `ComposesMessages`, `ConcurrentReply` e `SendOnce`.
    - Os testes frágeis: o `ContactLiveTest` passa a provar o `skipRender`, e o `assertNotPushed` vira uma closure que exclui
      só `BroadcastEvent`.

    Os itens feitos saem de `menores-pendentes.md` no mesmo PR.

### Parte 1b: limpezas da parte 4 da 1ª spec (branch próprio)

1. O cartão do canal só faz poll quando não está `WORKING` (ou tem `recoverPending`). O `wire:poll` sai do `x-panel` para um
   `div` interno condicional, no padrão de `backups.blade.php:2`.
2. Os itens do sino ficam sem `relativeTime`. O texto pronto do servidor basta.
3. CSS: saem as linhas 6 e 7 de `app.css`, que são redundantes com o `flux.css`, e entra
   `@source not ".../flux/stubs/resources/views/flux/card"`. Antes, conferir que nenhum componente do Flux usado aqui chama
   `flux:card` por dentro, e medir o CSS antes e depois do build.
4. O `WhatsappWarning` sai, e fica só a faixa (`ConnectionState::down()`): componente, view, teste, linha no `sidebar`, e
   `SidebarState::whatsappDown()`. O `DESIGN.md` muda no mesmo commit.
5. Os relatórios passam a usar `<x-panel title subtitle>`.
6. A ficha do contato se divide em dois arquivos, compacta e completa. A regra do link do histórico vai para
   `ContactCardData`, recebendo `readonly` e `compact`.

A divisão em 1a e 1b foi decisão minha: a 1a mexe em comportamento e tempo real, e a 1b em limpezas visuais com conferência
nas resoluções. Separadas, as duas revisões ficam menores.

### Parte 2: bolha leve (branch próprio)

Antes de mudar, o trace no navegador (ver "Como medir"). Ele decide o item 5.

1. **Classes nomeadas no CSS** para o invólucro da bolha (`.bubble`, `--out`, `--bot`, `--outside`, `--sticker`, `--tail`,
   com `--bubble-bg` no CSS) e para a linha. A cauda vira CSS (máscara ou pseudo-elemento), mantendo um atributo `data-tail`
   para os testes.
2. **Botões flutuantes por conversa.** Saem o chevron (`transcript.blade.php:213`) e a carinha (`:231`) de cada bolha.
   - A raiz da conversa ganha um botão de menu e um de reação. Eles se posicionam junto da bolha sob o mouse ou com o foco,
     por `mouseover`/`focusin` delegados na raiz (`conversation-context-menu.js`).
   - O menu e a barra de reação continuam únicos, como já são.
   - O lado (entrada ou saída) e a posição sobre mídia (`menuOverMedia`) passam a ser lidos da bolha.
   - Os flutuantes servem ao mouse. Também se escondem no mesmo `closeAll` da rolagem (`transcript.blade.php:38`).
   - **Teclado e leitor de tela** (decisão do dono depois do builder check):
     - Cada bolha mantém **um único `<button>` nativo mínimo**, com uma classe, o ícone por CSS e cerca de 100 B. Ele fica
       invisível até ganhar foco, e abre o menu, que já traz as reações.
     - É a parada de Tab da bolha. O caminho de hoje, Menu ou Shift+F10 na bolha focada (`conversation-context-menu.js:129`),
       continua.
     - Não entra atalho novo nem lógica de foco própria.
   - **Toque** (sem hover): o botão mínimo fica visível, como o chevron já fica hoje em `hover:none`. O toque não ganha um
     passo a mais. Minha decisão.
3. **Botão próprio:** o "Reenviar" e os outros `flux:button` que sobrarem dentro da bolha viram `<button>` com classe
   própria, onde não precisam do estado de carregamento do Flux.
4. **Marcadores de morph desligados:** `inject_morph_markers => false` em `config/livewire.php:211`, no app todo, em commit
   próprio no fim da parte, para poder voltar sozinho.
   - Antes de desligar, o construtor lista os blocos `@if` das views Livewire que ficam ao lado de elemento com estado
     (`x-data`, campo, `<audio>`, modal) e dá `wire:key` a esses blocos.
   - A conferência visual percorre todas as telas Livewire: Fila, conversa, ficha, faixa, sino, Contatos, Histórico,
     Configurações, automação e relatórios. Em cada uma, dispara as atualizações que mostram ou escondem blocos.
   - Se aparecer bloco trocado e não houver correção barata, volta-se ao plano de agrupar as partes raras (`hasTop` e
     `hasBottom` no `MessageView`), e isso é relatado ao dono.
   - O builder check conferiu no vendor 4.4.10:
     - Sem os marcadores, o morph pareia por chave (`wire:key`, `wire:id`, `id`) e, sem chave, pela posição entre irmãos.
     - `smart_wire_keys` continua ligado.
     - O único outro consumidor dos marcadores é o `x-sort`, que o app não usa.
     - O Flux compila pelo mesmo precompilador.
   - Pontos de risco conhecidos, que ganham `wire:key`:
     - Os irmãos do `<section>` de `inbox.blade.php` (~33-55): cabeçalho, painel Transferir/Encerrar, aviso PENDENTE,
       `$previous` e `$notice`, todos antes do `div.vt-talk-list` que contém o `Transcript`. O próprio `vt-talk-list` também.
     - `contacts/contact-card.blade.php`.
     - `settings/channel-card.blade.php`.
     - `history/index.blade.php`.
     - `settings/holidays.blade.php` e `settings/auto-close.blade.php`.
   - Já protegidos: as linhas (`message-N`, `note-N`), os menus únicos, o player de áudio (`wire:ignore`) e os cartões.
   - As partes 3 e 4 mudam a estrutura da conversa e da Fila. Cada uma **repete a conferência de morph** das telas que toca.
5. **`content-visibility: auto`** nas linhas da conversa, só se o trace mostrar layout e pintura pesando. Nesse caso, a
   pastilha de reação e a cauda precisam caber na caixa da linha (padding em vez de margem), e a rolagem até a citação e o
   "Ver anteriores" precisam ser conferidos.

Meta de bytes, medida no ticket longo do seed local (50 bolhas): de cerca de 320 KB para **≤ 140 KB**, com os elementos
caindo pelo menos 29%. Vira teste: o tamanho do HTML de 50 bolhas de texto abaixo de um teto.

### Parte 3: conversa por página (branch próprio)

O `Transcript` vira um casco: menu único, "Ver anteriores", `data-newest-message-id`, estado vazio e a lista de páginas. Cada
página é um filho `Inbox\TranscriptPage`.

**Páginas**
- O estado do pai, todo `#[Locked]`, é uma lista `pages` de `{id, from, to}`.
  - `id` vira a chave `page-{id}`.
  - `from` e `to` são cursores `(sent_at, id)`.
- Ao abrir, as ~35 mais antigas das 50 formam uma página selada, e as ~15 mais novas formam a **página viva**. O "Ver
  anteriores" acrescenta páginas de 50.
- Quando a viva passa de cerca de 15 mensagens, ela sela e abre outra.

**O filho**
- Props `#[Locked]`, fixas desde a montagem: `ticketId`, `pageId`, `from`, `to` e o destaque de nota. **Nenhuma
  `#[Reactive]`.**
- O filho calcula sozinho, no servidor, a cada render:
  - `lead`: o último item antes do `from`, numa consulta pequena;
  - `canReply`;
  - `today`.
- O filho consulta só o seu intervalo, mensagens e notas pelo `created_at`, e mantém a conferência `Ticket::readableBy`: o
  filho não confia no pai.
- O laço de `transcript.blade.php` vira um partial, usado pela página e pelo Histórico.

**Fronteira entre páginas**
- `TranscriptTimeline::build(..., ?array $lead)` semeia o dia e o grupo com o lead, que o filho lê sozinho, como acima. Assim, o separador de dia e a continuação
  do grupo atravessam a fronteira.
- O "Ver anteriores" redesenha a página nova e a que perdeu o posto de mais antiga, não todas.

**Eventos**
- O pai acha a página certa e avisa só ela, com `$this->dispatch('transcript-page-changed', pageId: ...)`.
  - Cada página tem `#[On('transcript-page-changed')]`. A página com outro id faz `skipRender()`, e só a certa se redesenha.
  - Todas viajam na mesma requisição, com commits pequenos sem render. O morph mantém o DOM, e o áudio e o Alpine sobrevivem.
  - O construtor escolhe entre um evento com `pageId` e um nome por página (`transcript-page-changed.{id}`), que nem hidrata
    as outras.
- Como o pai acha a página certa:
  - Mensagem nova: um delta pequeno por `id > newestId` ou `updated_at >= syncedAt`.
  - Reação, edição, revogação e status: pelo `message_id` do `message.status`. A reação não toca `updated_at`, então o id é
    obrigatório.
  - Nota criada ou apagada: compara contagem e maior id por página, e incrementa a página dona e a seguinte.
- Mensagem com cursor anterior à página viva (recuperada, ou fusão de contato) reconstrói tudo.
- `realtime-reconnected` avisa todas as páginas.
- Mudança de `canReply` (Assumir, Transferir) e virada do dia avisam todas as páginas.

**Por que não `#[Reactive]`** (builder check, vendor 4.4.10)
- `interceptPartition` e `getDeepChildrenWithBindings` juntam um commit de cada descendente reativo em toda ação de qualquer
  ancestral.
- `SupportReactiveProps::shouldSkipUpdate` só pula o filho se o pai direto renderizou o stub naquela requisição.
- O `typing()` do `Inbox`, o Assumir e o abrir painel redesenhariam todas as páginas.
- Sem props reativas, o pai **pode continuar pulando o redesenho** (`seen()`, ticket alheio), como hoje.

**Primeira tarefa do plano: spike**
- Antes de gravar a parte 3, um teste prova no Livewire instalado que:
  - uma ação `#[Renderless]` do `Inbox` (`typing`) não redesenha nenhuma página;
  - o aviso por evento redesenha só a página certa.
- Ele conta os renders por componente. Se o spike contradisser esta análise, a parte para e volta ao dono.

**Outros pontos**
- A animação da bolha nova passa a ser decidida pela página viva, que guarda o próprio `newestId`. Precisa de spike no
  navegador antes de fechar a tarefa.
- "Reenviar" dentro do filho chama o `Inbox` (`$parent.$parent` ou `$wire.$parent.$parent`), mantendo o `data-confirm`.
- Conferência de morph da conversa no fim da parte, porque os marcadores estão desligados desde a parte 2.
- A citação ganha âncora sempre que a original existe no ticket, com uma consulta em lote por página.

### Parte 4: Fila enxuta (branch próprio)

1. **Um redesenho por mensagem do cliente.**
   - Com `message.created` de entrada, a `Queue` guarda num `#[Locked]` que deve animar, e pula o redesenho. O `ticket.updated`
     que sempre vem em seguida redesenha e anima.
   - A saída (`out`) continua redesenhando, porque o `ticket.updated` dela pode não vir.
   - Os testes `InboxMotionTest:90` e `:195` mudam.
   - Contando o `ticket.seen` da parte 1a: por mensagem do cliente com a conversa aberta, a Fila redesenha uma vez só. Para
     isso, a `Queue` junta o `ticket.seen` e o `ticket.updated` do mesmo ticket na mesma requisição, que o Livewire já
     agrupa. Um teste conta os renders da `Queue` por mensagem recebida e por mensagem enviada.
2. **Presença só na carga:** `clientPresence` é calculado só quando não é request do Livewire.
3. **Avatar próprio no cartão:** um span com classe nomeada no lugar de `x-avatar`/`flux:avatar`, só no cartão. As outras 17
   telas seguem com `x-avatar`.
   - Ele preserva os `data-testid` e a foto com fallback de iniciais.
   - É exceção consciente à regra "Flux antes de componente próprio": medido, é 39% do custo do cartão.
4. **Pular evento de ticket invisível:** `refresh(array $payload)` lê `ticket_id` e pula se o ticket não é visível ao usuário.
   Sem payload, redesenha.
5. **Menos marcadores e classes no cartão:** `@class` e ternários no lugar de `@if` onde couber; o `aria-current` repetido vai
   para CSS.
6. **Digest**, se depois de 1 a 5 ainda sobrar custo: hash dos dados visíveis, e pular Blade e rede quando nada visível mudou.
   O construtor só faz depois de medir, e pergunta ao dono se o ganho for pequeno.

Ao fim, a medição no staging (CPU 6x) volta ao dono. Ele decide se a Fila precisa de arquitetura nova (abordagens B, C ou D).

## Como medir (cada parte)

O agente `conferente-visual`, com chrome-devtools, mede no staging com a carga fictícia (150 conversas, ticket longo
`2026-900150`) e no servidor local com o `AmbienteDeTesteSeeder`:

- O trace de abrir a conversa longa e uma curta, CPU 6x: tarefa mais longa, tempo total e número de elementos.
- O tamanho do HTML da resposta e o tempo até o 1º byte, de 3 a 5 amostras, contra a tabela de base acima.
- A rede depois de abrir: quantos `__lazyLoad` e `__dispatch` saem, e quais componentes acordam.
- Partes 3 e 4: os bytes e o tempo de um evento (mensagem nova, reação), com 50 e com 200 mensagens carregadas.
- As resoluções 720p, 1080p e 2K, e celular 390x844 e 360x800, nas partes que mudam o visual (1b e 2).

Os números de cada parte entram no ledger e no PR.

## Restrições

- Livewire nativo, lendo o vendor instalado (v4.4.10). Nada de React nem de renderizador JS paralelo.
- Sem atalhos de teclado novos. O acesso por Tab continua.
- Implementadores um por vez, e testes no Postgres e no Redis do `CLAUDE.md`.
- O staging está em escopo. A production só com o OK do dono, por Release.
- A carga fictícia fica no staging até o fim da leva. Os relatórios do staging incluem a carga até lá.

## Deixado ao construtor

- Os nomes dos arquivos e das classes novas: partials, `TranscriptPage`, `TicketSeen`, `QuickRepliesChanged`, as classes CSS.
- Onde mora o contador de canais do B1 (`ticket-presence.js` ou a raiz do `transcript.blade.php`).
- Evento único com `pageId` ou um nome por página na parte 3.
- O ponto exato onde os setores de um usuário mudam, para o `quick-replies.changed`.
- Se a parte 2 precisa de `content-visibility` (pelo trace).
