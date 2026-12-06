# Navegador leve, 2ª leva, parte 1a: menores — plano de execução

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** fechar os itens 1 a 16 da parte 1a da spec: menos redesenho por evento de tempo real, menos trabalho no servidor e na Fila, selo
igual à faixa, respostas rápidas carregadas uma vez e os menores pendentes escolhidos pelo dono.

**Architecture:** correções pontuais, cada uma no seu componente:
- eventos com canais e payload mais justos (`ticket.seen` só para a Fila, `contact_id` no `ticket.updated`);
- o navegador solta o `private-ticket.N` da conversa que saiu da tela;
- leituras mais leves na Fila (cache em lote, prévia cortada, avatar sem Alpine quando não tem foto);
- respostas rápidas num cache único por página (no módulo `composer-mode.js`) que só recarrega por evento;
- envio do `Inbox` mais seguro (`#[Locked]`, código de envio em dois estados).

**Tech Stack:** Laravel 13, Livewire 4.4.10 (build CSP), Alpine CSP, Flux 2, Reverb + laravel-echo/pusher-js, PostgreSQL 18, Redis 8,
`node --test`.

**Spec:** `docs/superpowers/specs/2026-12-06-navegador-leve-2-design.md` (parte 1a, itens 1 a 16). Os menores do item 16 estão descritos em
`docs/superpowers/menores-pendentes.md`.

**Branch:** `perf/navegador-leve-2-menores`, saindo da `main`. É a primeira parte da pilha 1a → 1b → 2 → 3 → 4: não depende de nenhuma
outra. As âncoras deste plano são por símbolo e arquivo; números de linha são só orientação.

## Linha de base (antes da Tarefa 1, feita pelo controlador)

Não é tarefa do implementador. O controlador despacha o agente `conferente-visual` (sonnet, medium), com chrome-devtools, no servidor local
na `main`, com o `AmbienteDeTesteSeeder` (Fila de ~205 cartões e a conversa longa):
- trace de abrir a conversa longa e uma curta, CPU 6x: tarefa mais longa, tempo total e número de elementos;
- tamanho do HTML da resposta e tempo até o 1º byte, de 3 a 5 amostras;
- rede depois de abrir: quantos `__lazyLoad` e `__dispatch` saem e quais componentes acordam;
- canais do pusher assinados depois de abrir três conversas seguidas (`Object.keys(window.Echo.connector.pusher.channels.channels)`).

Os números vão ao ledger `.superpowers/sdd/2026-12-06-navegador-leve-2-parte-1a-menores/progress.md`. A medição da Tarefa 17 compara contra eles.

## Global Constraints

- Livewire nativo, lendo o vendor instalado (v4.4.10). Nada de React nem de renderizador JS paralelo. Sem atalho de teclado novo.
- Perder nada do que a 1ª leva protegeu: presença, "digitando", tempo real, rascunho, onda do áudio, reações, citar, editar, apagar, reenviar,
  notas com @menção, animação da bolha nova. Nenhuma conversa aberta some da Fila.
- O texto do cliente nunca viaja pelo websocket: o payload dos eventos leva só ids e tipo.
- Testes no Postgres de teste na porta 5432 (padrão do `phpunit.xml`, onde o `pg-test` escuta); `DB_PORT=5433` só se a 5432 estiver
  ocupada por outro contêiner. Pasta inteira com `--parallel`.
  Recorte dos afetados:
  `git status --porcelain | cut -c4- | codegraph affected --stdin -d 2 --quiet | xargs -r php artisan test`.
- Teste com TTL ou expiração simula com `Cache::forget`, nunca `travel()`.
- Commits em português com prefixo e a linha final `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Sem `@SuppressWarnings` novo.
  Arquivos em LF.
- Cada tarefa tira a(s) própria(s) linha(s) de `docs/superpowers/menores-pendentes.md` e atualiza o `DESIGN.md` quando muda o que ele
  descreve (canais dos eventos, selo do menu, respostas rápidas), no mesmo commit.
- Implementadores um por vez. Modelo por tarefa no cabeçalho de cada uma (`implementador`; `haiku` só onde o plano traz o código inteiro).

## Review Focus

1. Trocar de conversa A → B → A rápido (no mesmo tique): a conversa A continua recebendo mensagem nova ao vivo; o canal `private-ticket.A`
   não é solto enquanto alguém ainda o usa. Testes node na Tarefa 5.
2. Ticket de supervisor ou de atendente que não é o responsável: abrir a conversa não zera nada e não dispara evento nenhum (nem
   `ticket.seen`). Teste na Tarefa 3.
3. Fila com a conversa aberta e mensagem enviada pelo painel: a Fila ainda redesenha uma vez (pelo `message.created` de saída) mesmo
   sem o `ticket.seen` do envio, e o visto já está gravado quando o `message.created` sai. Testes na Tarefa 3.
4. Prévia cortada em 200 caracteres (contados em caracteres, não em bytes), com os rótulos de mídia (Foto, Áudio etc.) e o prefixo
   `Apagada · ` intactos. Teste na Tarefa 7.
5. Respostas rápidas: uma resposta criada enquanto a lista estava carregando não fica de fora para sempre (a busca em curso na hora do
   evento não marca a lista como nova). Teste node na Tarefa 11.

## O que esta parte entrega às partes seguintes (por símbolo)

- `App\Events\TicketSeen` (`ticket.seen`, só no canal `inbox`) e `MarkTicketSeenByAgent::__invoke(Ticket, User, bool $announce = true)`.
  A parte 4 conta os redesenhos da `Queue` com ele.
- `TicketUpdated::broadcastWith()` com `contact_id`; `MessageStatusChanged` só em `ticket.N`; `TicketUpdated` sem `users.N`.
- `createChannelRefs` (`resources/js/presence-state.js`) e o `Alpine.data('ticketChannel')` na raiz de `transcript.blade.php`. A parte 3
  (páginas da conversa) precisa manter esse elemento na raiz do casco.
- O guarda de `closeAll()` em `conversation-context-menu.js` e o `scroll.window.capture.passive` em `transcript.blade.php`; a parte 2 esconde
  os botões flutuantes no mesmo `closeAll`.
- `Inbox::$ticketId` `#[Locked]` e `Inbox::deselect()`; testes de `Inbox` abrem ticket com `->call('select', $id)`.
- `TestCase::assertNothingPushedExceptBroadcasts()` para testes novos.

---

### Tarefa 0: pré-voo (controlador, só leitura)

Antes de despachar a Tarefa 1, o controlador confere o plano contra o branch e anota no ledger o que mudou. Nenhum arquivo é editado.

- [ ] Os símbolos citados existem com o nome do plano: `MarkTicketSeenByAgent`, `OutgoingMessages::record`, `InboxEvent::broadcastOn`,
  `ContactCard::refresh`, `ClientPresence::states`, `TicketQueueQuery::PREVIEW_SQL`, `LastInboundMark::note`, `SidebarState::counts`,
  `QuickReplies::save/delete`, `DeleteSector::__invoke`, `SaveUser` (o `sectors()->sync`), `ComposesMessages::send/sendVoice/compose/finishSend`,
  `ConcurrentReply::question`, `SendOnce::first/release`, `SendComposedMessage::refusal`.
- [ ] Os testes citados existem: `AgentSeenTest::test_o_responsavel_abre_e_a_tela_de_todos_se_atualiza` e
  `::test_abrir_sem_novidade_nao_dispara_atualizacao`; `BroadcastTest::test_payload_do_evento_nao_contem_texto` e
  `::test_eventos_do_ticket_saem_tambem_no_canal_privado_do_ticket`; `QueueRoutingTest::test_eventos_de_tempo_real_vao_para_a_fila_realtime`;
  `DisparosTest::test_payload_de_mensagem_leva_direcao_e_nenhum_texto`; `ContactLiveTest::test_evento_de_outro_contato_nao_renderiza`;
  `ClaimOnReplyTest::test_perdedor_recebe_o_aviso_mesmo_em_ticket_sem_setor_assumido_por_outro_setor`; os cinco testes de
  `tests/js/composer-quick-replies.test.mjs` citados na Tarefa 11. (`QueueRoutingTest:48` e `DisparosTest:142` já conferidos no pré-voo:
  não afirmam canais e não mudam na Tarefa 4.)
- [ ] Vendor: `WithFileUploads::_finishUpload` termina em `app('livewire')->updateProperty(...)`; confirmar que esse caminho chama o
  `updatingVoice` do componente (Tarefa 14). Se não chamar, a Tarefa 14 apaga a gravação antiga no começo de `sendVoice` em vez do hook.
- [ ] Vendor: o filho `defer` entra em `snapshot['memo']['children']` com a chave dada por `:key` (Tarefa 1).
- [ ] `docker ps`: `pg-test` na 5432 (o `phpunit.xml`); nenhum servidor local usando o `fluxie_test`.
- [ ] **Confirmação ao dono (não bloqueia a Tarefa 13).** A spec (item 16) já decidiu `#[Locked]` mais o filtro de visibilidade em
  `send` e `sendVoice`. O filtro muda dois comportamentos, ambos quando o ticket deixou de ser legível depois do `select`:
  - quem perde a corrida do assumir num ticket sem setor, assumido por alguém de outro setor: hoje
    `test_perdedor_recebe_o_aviso_mesmo_em_ticket_sem_setor_assumido_por_outro_setor` espera `'Maria assumiu esta conversa antes de você.'`;
    com o filtro, `'Esta conversa não está mais disponível para você.'` (o nome é de um ticket que o usuário já não lê);
  - ticket transferido para um setor que o usuário não vê (ou usuário que saiu do setor do ticket): hoje `send` e `sendVoice` dão 403;
    com o filtro, o mesmo aviso, rascunho e gravação mantidos, nada enviado (Tarefa 13, Step 3).

  Decidido (advisor, no lugar do dono ausente, 06/12): uma frase neutra para os dois casos, já que no segundo ninguém assumiu:
  `'Esta conversa não está mais disponível para você.'`. Se o dono quiser outra frase, troca-se a frase; o filtro fica.

---

### Tarefa 1: chaves fixas dos filhos

Modelo: `implementador` sonnet, medium (5 views e 1 teste).

**Files:**
- Modify: `resources/views/livewire/inbox/inbox.blade.php` (`<livewire:inbox.new-conversation defer />`)
- Modify: `resources/views/livewire/contacts/index.blade.php` (mesmo filho)
- Modify: `resources/views/livewire/history/index.blade.php` (mesmo filho)
- Modify: `resources/views/livewire/settings/business-hours-page.blade.php` (`<livewire:settings.holidays />`)
- Modify: `resources/views/livewire/settings/closing.blade.php` (`<livewire:settings.auto-close />`)
- Test: `tests/Feature/Livewire/ChildKeysTest.php` (novo)

**Interfaces:**
- Produces: as chaves `new-conversation`, `holidays` e `auto-close`, no formato do projeto (`:key="'new-conversation'"`, como o
  `:key="'transcript-'.$ticket->id"` que já existe). Na spec, `settings.holidays` e `settings.auto-close` são os nomes dos componentes que
  ganham chave; as chaves ficam `holidays` e `auto-close` (só têm de ser fixas e únicas no pai).

- [ ] **Step 1: testes que falham.** Em `ChildKeysTest`:
  - `test_nova_conversa_tem_chave_fixa_no_inbox_e_nao_remonta_ao_trocar_de_ticket`: `Livewire::test(Inbox::class)` com dois tickets
    visíveis; `$screen->snapshot['memo']['children']` tem a chave `new-conversation`; depois de `->call('select', $a)` e
    `->call('select', $b)`, o id do filho (`[1]` do par) é o mesmo da primeira render.
  - `test_nova_conversa_tem_chave_fixa_em_contatos_e_no_historico`: a chave `new-conversation` em `Contacts\Index` e `History\Index`.
  - `test_feriados_e_encerramento_automatico_tem_chave_fixa`: as chaves `holidays` e `auto-close` nos componentes das páginas de
    configurações que os incluem (admin logado).
- [ ] **Step 2:** `php artisan test tests/Feature/Livewire/ChildKeysTest.php`. Esperado: FAIL (a chave gerada não é `new-conversation`).
- [ ] **Step 3:** pôr `:key` nas cinco tags.
- [ ] **Step 4:** rodar o arquivo e `tests/Feature/Livewire/NewConversation*Test.php`. Esperado: PASS.
- [ ] **Step 5:** commit `perf: nova conversa e filhos das configurações com chave fixa`.

### Tarefa 2: fechar menus da conversa só quando há algo aberto

Modelo: `implementador` haiku (código inteiro abaixo, 2 arquivos + 1 teste).

**Files:**
- Modify: `resources/js/conversation-context-menu.js` (`closeAll`)
- Modify: `resources/views/livewire/inbox/transcript.blade.php` (o `x-on:scroll.window.capture` da raiz)
- Test: `tests/js/conversation-context-menu.test.mjs`, `tests/Feature/Livewire/InboxTranscriptTest.php`

**Interfaces:**
- Produces: `closeAll()` não toca no estado quando nada está aberto (a parte 2 também esconde ali os botões flutuantes).

- [ ] **Step 1: testes que falham.**
  - No bloco do componente `conversationContextMenu` do teste node:
    - `test('closeAll sem nada aberto não mexe no estado', ...)`: com `open`, `actionsOpen` e `barOpen` falsos, `c.closeAll()` deixa
      `c.openSeq` igual.
    - Um segundo caso: com `barOpen = true`, `closeAll()` o fecha.
  - `InboxTranscriptTest::test_rolagem_fecha_menus_com_ouvinte_passivo`: o HTML do `Transcript` tem
    `x-on:scroll.window.capture.passive="closeAll()"`.
- [ ] **Step 2:** `node --test tests/js/conversation-context-menu.test.mjs` e
  `php artisan test tests/Feature/Livewire/InboxTranscriptTest.php`. Esperado: FAIL (`openSeq` sobe; atributo sem `.passive`).
- [ ] **Step 3:** implementar.

```js
closeAll() {
    if (!this.open && !this.actionsOpen && !this.barOpen) return;

    this.closeOthers();
    this.closeActions();
},
```

  Na raiz de `transcript.blade.php`: `x-on:scroll.window.capture.passive="closeAll()"`.
- [ ] **Step 4:** `node --test tests/js/conversation-context-menu.test.mjs tests/js/conversation-menu-state.test.mjs` e
  `php artisan test tests/Feature/Livewire/InboxTranscriptTest.php`. Esperado: PASS.
- [ ] **Step 5:** commit `perf: rolagem só fecha os menus da conversa quando há um aberto`.

### Tarefa 3: `ticket.seen` só para a Fila

Modelo: `implementador` sonnet, medium.

**Files:**
- Create: `app/Events/TicketSeen.php`
- Modify: `app/Actions/Inbox/MarkTicketSeenByAgent.php` (`__invoke`)
- Modify: `app/Services/Inbox/OutgoingMessages.php` (`record`)
- Modify: `app/Livewire/Inbox/Queue.php` (`refresh`: mais um `#[On]`)
- Modify: `DESIGN.md` (eventos de tempo real)
- Test: `tests/Feature/Inbox/AgentSeenTest.php`, `tests/Feature/Inbox/BroadcastTest.php`, `tests/Feature/Livewire/InboxQueueComponentTest.php`

**Interfaces:**
- Produces:
  - `final class TicketSeen extends InboxEvent`: `__construct(int $ticketId)`; `broadcastOn(): array` devolve só
    `[new PrivateChannel('inbox')]`; `type()` devolve `'ticket.seen'`. Payload `{ticket_id, message_id: null, type: 'ticket.seen'}`.
  - `MarkTicketSeenByAgent::__invoke(Ticket $ticket, User $by, bool $announce = true): void`: despacha `TicketSeen` (não mais
    `TicketUpdated`) quando grava o visto e `$announce` é verdadeiro.
  - `OutgoingMessages::record` chama com `announce: false` e passa a marcar o visto **antes** do `MessageCreated::dispatch` (hoje vem
    depois): o `MessageCreated` redesenha a Fila, e nenhum evento posterior ao visto a redesenharia.
  - `Queue::refresh` ouve também `echo-private:inbox,.ticket.seen`. `Inbox`, `ContactCard`, `Banner`, `QueueItem`, `Transcript`,
    `History\Index` e `team-presence.js` não ouvem.

- [ ] **Step 1: testes que falham.**
  - `AgentSeenTest::test_o_responsavel_abre_e_a_tela_de_todos_se_atualiza`: `Event::fake([TicketSeen::class, TicketUpdated::class])`;
    espera `TicketSeen` despachado e `TicketUpdated` não.
  - `AgentSeenTest::test_abrir_sem_novidade_nao_dispara_atualizacao`: espera nem `TicketSeen` nem `TicketUpdated`.
  - `AgentSeenTest::test_supervisor_que_so_espia_nao_dispara_visto` (novo): supervisor abre; `TicketSeen` não despachado.
  - `AgentSeenTest::test_responder_pelo_painel_zera_sem_ticket_seen_e_com_message_created` (novo): com
    `Event::fake([TicketSeen::class, MessageCreated::class])`, `OutgoingMessages::create` do responsável zera as não lidas, despacha
    `MessageCreated` e não despacha `TicketSeen`.
  - `BroadcastTest::test_ticket_seen_vai_so_para_o_canal_da_fila` (novo): `broadcastOn()` de `new TicketSeen($id)` é
    `[new PrivateChannel('inbox')]`; `broadcastAs()` é `'ticket.seen'`; `broadcastWith()` não tem texto.
  - `tests/Feature/Livewire/InboxQueueComponentTest.php`:
    - `->dispatch('echo-private:inbox,.ticket.seen', ['ticket_id' => $id])` redesenha a `Queue` (`assertArrayHasKey('html', $screen->effects)`);
    - `->dispatch('echo-private:inbox,.message.created', ['ticket_id' => $id, 'message_id' => $m, 'type' => 'message.created', 'direction' => 'out'])`
      também redesenha (o `Queue::messageArrived` não pula o render). Este é reforço (PASS já no Step 2) e guarda o Review Focus 3.
  - `AgentSeenTest::test_visto_gravado_antes_do_message_created` (novo): sem fake do `MessageCreated`, um
    `Event::listen(MessageCreated::class, ...)` lê do banco as não lidas do ticket na hora do despacho; `OutgoingMessages::create` do
    responsável → o valor lido já é zero.
- [ ] **Step 2:** rodar `AgentSeenTest`, `BroadcastTest` e o teste da Fila. Esperado: FAIL (classe `TicketSeen` não existe).
- [ ] **Step 3:** implementar como nas Interfaces. `TicketSeen` sobrescreve `broadcastOn` (se herdasse, iria a `ticket.N` e `users.N`).
- [ ] **Step 4:** rodar o recorte dos afetados e `tests/Feature/Inbox tests/Feature/Livewire --parallel`. Esperado: PASS.
- [ ] **Step 5:** commit `perf: marcar como vista avisa só a Fila (ticket.seen)`.

### Tarefa 4: canais dos eventos e `contact_id` na ficha (B2, B3)

Modelo: `implementador` sonnet, medium.

**Files:**
- Modify: `app/Events/MessageStatusChanged.php` (`broadcastOn`)
- Modify: `app/Events/TicketUpdated.php` (`broadcastOn`, `broadcastWith`)
- Modify: `app/Livewire/Contacts/ContactCard.php` (`refresh`)
- Modify: `DESIGN.md` (canais dos eventos)
- Modify: `docs/superpowers/menores-pendentes.md` (sai a linha do `ContactLiveTest`)
- Test: `tests/Feature/Inbox/BroadcastTest.php`, `tests/Feature/Livewire/ContactLiveTest.php`, `tests/Feature/Livewire/ContactCardTest.php`

**Interfaces:**
- Produces:
  - `MessageStatusChanged::broadcastOn()` = `[private-ticket.{id}]`.
  - `TicketUpdated::broadcastOn()` = `[private-inbox, private-ticket.{id}]`, sem `users.N`. `MessageCreated` continua nos três (o som do
    responsável vem do `users.N`, `resources/js/alerts.js`).
  - `TicketUpdated::broadcastWith()` = o do pai mais `'contact_id' => int|null` (o `contact_id` do ticket na construção).
  - `ContactCard::refresh(array $payload = [])`: com `editing` pula; com `contact_id` no payload, pula sem consultar se for de outro
    contato e redesenha sem consultar se for o seu; sem `contact_id` e com `ticket_id`, uma consulta só
    (`Ticket::whereKey($id)->where('contact_id', $this->contactId)->exists()`); sem payload (reconexão), redesenha. O `find` do contato
    fica só no `render()`.

- [ ] **Step 1: testes que falham.**
  - `BroadcastTest::test_eventos_do_ticket_saem_tambem_no_canal_privado_do_ticket`: reescrever com as listas exatas acima por classe
    (`MessageStatusChanged` sem `private-inbox`; `TicketUpdated` sem `private-users.*` mesmo com responsável).
  - `BroadcastTest::test_ticket_updated_leva_o_contato_e_nenhum_texto` (novo): `broadcastWith()` ===
    `['ticket_id' => $t->id, 'message_id' => null, 'type' => 'ticket.updated', 'contact_id' => $t->contact_id]`.
  - `ContactLiveTest::test_evento_de_outro_contato_nao_renderiza`: além do estado, `assertArrayNotHasKey('html', $card->effects)`
    (o padrão de `BannerTest`). Este é só reforço do teste: o `ECHO` dele é `.contact.updated`, que cai em `contactUpdated` e já pula. O
    esperado é PASS já no Step 2. Se falhar, é bug: `superpowers:systematic-debugging`.
  - `ContactCardTest::test_ticket_updated_de_outro_contato_nao_consulta_nem_redesenha` (novo): com `DB::enableQueryLog()`,
    `->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $outro, 'contact_id' => $outroContato])` faz zero consultas em
    `contacts` e `tickets` dentro do `refresh` e não tem `html` nos efeitos; com o `contact_id` da ficha, redesenha.
- [ ] **Step 2:** rodar os arquivos. Esperado: FAIL.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** `tests/Feature/Inbox tests/Feature/Livewire tests/Feature/Alertas --parallel`. Esperado: PASS.
- [ ] **Step 5:** commit `perf: status da mensagem só no canal do ticket e ficha pula evento de outro contato`.

### Tarefa 5: soltar o `private-ticket.N` da conversa que saiu (B1)

Modelo: `implementador` sonnet, medium.

**Files:**
- Modify: `resources/js/presence-state.js` (novo `createChannelRefs`)
- Modify: `resources/js/ticket-presence.js` (novo `Alpine.data('ticketChannel')`)
- Modify: `resources/views/livewire/inbox/transcript.blade.php` (elemento na raiz)
- Test: `tests/js/presence-state.test.mjs`, `tests/js/ticket-presence.test.mjs`, `tests/Feature/Inbox/PresenceMarkupTest.php`

**Interfaces:**
- Produces:
  - `export function createChannelRefs(leave, defer = (fn) => setTimeout(fn, 0))` → `{ hold(ticketId), release(ticketId), count(ticketId) }`.
    `release` que leva a contagem a 0 agenda pelo `defer` e só chama `leave(\`private-ticket.${id}\`)` se, na hora, a contagem ainda for 0.
    `release` sem `hold` não faz nada e não deixa contagem negativa.
  - O store `ticketPresence` ganha `channels = createChannelRefs((name) => window.Echo?.leaveChannel(name))`.
  - `Alpine.data('ticketChannel', (ticketId) => ({ init() { hold }, destroy() { release } }))`.
  - Em `transcript.blade.php`, antes da raiz do menu:
    `<span wire:key="ticket-channel-{{ $ticketId }}" x-data="ticketChannel({{ $ticketId }})" hidden aria-hidden="true"></span>`.
    Serve ao `Inbox` (filho `Transcript`) e ao Histórico (o `TicketTags` readonly de lá assina o mesmo canal; o `$ticketId` existe nos dois
    componentes). A chave por ticket faz o morph trocar o elemento, e com isso rodam `destroy` e `init`.
  - Nunca `Echo.leave('ticket.N')`: ele sai também do `presence-ticket.N` e derruba a presença. O `defer` existe porque o cleanup do
    Livewire chama `Echo.private(...).stopListening` e recriaria o canal se a saída viesse antes.
  - Fora do escopo: na página Contatos, o `ticket-tags` de `contacts/contact-card.blade.php:10` também assina `private-ticket.N`, e
    nenhum `ticketChannel` o segura nem o solta ali. Fica como hoje (não é regressão; o B1 é da conversa no `Inbox` e no Histórico).

- [ ] **Step 1: testes que falham.**
  - `presence-state.test.mjs`:
    - `createChannelRefs solta o canal quando a última conversa sai`: hold(5), release(5), roda o `defer` → `leave` chamado uma vez
      com `'private-ticket.5'`.
    - `A → B → A no mesmo tique não solta A`: hold(5), release(5), hold(5) e só então o `defer` → `leave` não chamado.
    - `release sem hold não faz nada`: release(9), roda o `defer` → `leave` não chamado, `count(9)` é 0.
    - `duas partes no mesmo ticket`: hold(5) duas vezes, release(5) uma vez → `leave` não chamado.
  - `ticket-presence.test.mjs`: `ticketChannel(5).destroy()` depois de `init()` chama `window.Echo.leaveChannel('private-ticket.5')`
    depois de um `setTimeout(0)` e nunca chama `leave('ticket.5')` nem `leaveChannel('presence-ticket.5')`.
  - `PresenceMarkupTest::test_conversa_e_historico_seguram_o_canal_do_ticket` (novo): o HTML do `Transcript` e do `History\Index` com
    ticket aberto tem `x-data="ticketChannel({id})"`.
- [ ] **Step 2:** `node --test tests/js/presence-state.test.mjs tests/js/ticket-presence.test.mjs` e o teste PHP. Esperado: FAIL.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** os mesmos comandos e `tests/Feature/Inbox/Presence*Test.php`. Esperado: PASS. A conferência no navegador fica na
  Tarefa 17 (canais depois de trocar três conversas, presença ainda viva).
- [ ] **Step 5:** commit `perf: conversa que sai da tela solta o canal privado do ticket`.

### Tarefa 6: presença no navegador (T3, T4 e o texto "também está aqui")

Modelo: `implementador` sonnet, medium.

**Files:**
- Modify: `resources/js/presence-state.js` (`createPresence`, `typingLabel`, novo `createAuthHandler`)
- Modify: `resources/js/ticket-presence.js` (`selfId`, `pagehide`/`pageshow`)
- Modify: `resources/js/echo.js` (`channelAuthorization.customHandler` passa a usar `createAuthHandler`)
- Modify: `docs/superpowers/menores-pendentes.md` (saem T3, T4 e a parte node do T6)
- Test: `tests/js/presence-state.test.mjs`, `tests/js/ticket-presence.test.mjs`

**Interfaces:**
- Produces:
  - `createPresence(...).needsRequest(now)` só considera colegas que estão em `people` (membros do canal).
  - `createPresence(...).signature(now)` também poda: abas com `now - at >= VIEWING_TTL_MS` saem; usuário sem aba sai de `seen`; quem
    digita com `now - at >= TYPING_TTL_MS` sai de `typers`.
  - `typingLabel(typist)`: `''` sem `typist`; o primeiro nome é `typist.name.trim().split(/\s+/)[0]`, e `'Alguém'` quando vazio. Esse
    primeiro nome sai de um helper exportado (`firstName(name)`) que o `colleagueLabel` de `ticket-presence.js` também usa (hoje ele
    faz o mesmo `split(' ')[0]`).
  - `export function createAuthHandler({ request, currentSocketId, delayFor, schedule = setTimeout })` → a função
    `({ socketId, channelName }, callback) => void` do `customHandler`. Depois do atraso, lê o socket de `currentSocketId() ?? socketId`
    (não o capturado antes do atraso). Resposta não-ok chama `callback(Object.assign(new Error(\`HTTP ${status}\`), { status }), null)`.
    O pusher-js só repassa `status` no `pusher:subscription_error` para a classe interna `HTTPAuthError`, que não é exportada; o
    `status` fica no erro e na mensagem. Nada no app lê esse `status` hoje.
  - `echo.js`: `request` é o `fetch` de hoje; `currentSocketId = () => window.Echo?.socketId?.()`; `delayFor = (channelName) => authDelay({ reconnecting, channelName })`.
  - `ticket-presence.js`: `selfId` (lido no `alpine:init`) é `null` quando o meta `alert-user` falta ou não é inteiro positivo, e aí `watch` volta sem assinar.
    `pagehide` chama `notViewing` de cada entrada `viewingOn` e guarda quais eram. `pageshow` com `event.persisted` chama `viewing` delas
    de novo.

- [ ] **Step 1: testes que falham.**
  - `presence-state.test.mjs`:
    - `needsRequest ignora quem não é membro`: um `viewing` de id fora de `members` com idade 31 s → `false`.
    - `needsRequest nas bordas`: idade exatamente 30 000 ms → `false`; 30 001 → `true`; 44 999 → `true`; 45 000 → `false`.
    - `typingLabel com nome vazio ou com espaço na frente`: `{ name: '' }` → `'Alguém está digitando…'`; `{ name: '  Ana Lima' }` →
      `'Ana está digitando…'`.
    - `signature poda o que venceu`: um colega visto há 46 s some de `viewers` e de `needsRequest`, e um novo `viewing` dele volta a
      contar.
    - `createAuthHandler usa o socket da hora do envio` e `createAuthHandler leva o status do erro`.
  - `ticket-presence.test.mjs`:
    - `sem o meta alert-user o watch não assina`: o harness já tem `document.querySelector` mutável e refaz `listeners['alpine:init']()`
      (como o teste `unwatch sai só do canal de presença`). Trocar o `querySelector` por `() => null`, rodar o `alpine:init` de novo,
      conferir que `Echo.join` não é chamado e devolver o `querySelector` original no fim do teste.
    - `colleagueLabel diz o primeiro nome de quem está vendo`: com membros `[{id: 3, name: 'Maria Souza'}]` e `viewing(3)`, é
      `'Maria também está aqui'`; com `name: '  Ana Lima'`, `'Ana também está aqui'`; sem ninguém, `''`.
    - `pagehide avisa que saiu e pageshow persistido volta a anunciar`: o `listeners['pagehide']()` faz o whisper `left`, e
      `listeners['pageshow']({ persisted: true })` faz o whisper `viewing`.
- [ ] **Step 2:** `node --test tests/js/presence-state.test.mjs tests/js/ticket-presence.test.mjs`. Esperado: FAIL.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** `node --test tests/js` e `npm run build`. Esperado: PASS e build sem erro.
- [ ] **Step 5:** commit `fix: presença poda o vencido, ignora quem saiu do canal e reautoriza com o socket atual`.

### Tarefa 7: Fila mais leve (itens 7 a 10)

Modelo: `implementador` sonnet, medium.

**Files:**
- Modify: `app/Services/Inbox/ClientPresence.php` (`states`)
- Modify: `resources/js/client-presence.js` (`set`)
- Modify: `app/Services/Inbox/TicketQueueQuery.php` (`PREVIEW_SQL`)
- Modify: `resources/views/components/avatar.blade.php`
- Test: `tests/Feature/Inbox/ClientPresenceTest.php`, `tests/js/client-presence.test.mjs` (novo), `tests/Feature/Livewire/InboxQueuePreviewTest.php`,
  `tests/Feature/Components/AvatarComponentTest.php`

**Interfaces:**
- Produces:
  - `ClientPresence::states(array $ticketIds): array<int, string>`: a mesma assinatura e o mesmo retorno, numa ida ao cache só
    (`Cache::many` com as chaves `client-presence:{id}`), devolvido de volta por id do ticket. `states([])` → `[]` sem tocar no cache.
  - `client-presence.js`: `set` muta `this.states[ticketId] = state` e `delete this.states[ticketId]`, sem reatribuir `this.states`.
  - `PREVIEW_SQL`: `when body <> '' then left(body, 200)`. O resto da expressão fica igual.
  - `x-avatar`: o `x-data="{ failed: false }"` só vai na raiz quando há `$src`. Sem foto, a raiz não tem `x-data`.

- [ ] **Step 1: testes que falham.**
  - `ClientPresenceTest::test_states_le_tudo_numa_ida_ao_cache`: `Cache::shouldReceive('many')->once()->with(['client-presence:1', 'client-presence:2', 'client-presence:3'])->andReturn([...])`
    e `Cache::shouldNotReceive('get')`, com três ids → o retorno por id do ticket. Não usar `Cache::spy()`: o `many` do spy devolve
    `null` e o `foreach` quebra. Também `test_states_sem_ids_nao_consulta_o_cache` (`shouldNotReceive('many')` e `('get')`). O
    `test_states_devolve_so_digitando_e_gravando` continua passando.
  - `tests/js/client-presence.test.mjs` (novo; o `queue-presence.test.mjs` é do `open-ticket.js` e não importa `client-presence.js`):
    harness no molde de `composer-quick-replies.test.mjs`, com `document = { addEventListener, querySelector: () => null }` (o módulo
    chama o `querySelector` no `alpine:init`) e `window.Alpine.store` guardando o store. Depois de `set(1, 'digitando')` e de
    `set(1, 'parou')`, `store.states` é o mesmo objeto do começo.
  - `InboxQueuePreviewTest::test_previa_corta_em_200_caracteres` (a busca da Fila nunca olhou o texto da mensagem, então o corte não a
    afeta): corpo de 300 caracteres com acento (`str_repeat('ação ', 60)`) → o `preview` do ticket em `TicketQueueQuery::queue(...)` é
    `mb_substr($body, 0, 200)` (`mb_strlen` 200: `left` conta caracteres, não bytes). No mesmo teste, uma imagem sem texto continua
    `'Foto'` e a mesma mensagem longa apagada (`revoked_at`) vira `'Apagada · '.mb_substr($body, 0, 200)`.
  - `AvatarComponentTest::test_avatar_sem_foto_nao_tem_alpine` e `::test_avatar_com_foto_tem_o_fallback`: sem `src`, o HTML não contém
    `x-data`; com `src`, contém `x-data` e `x-on:error`.
- [ ] **Step 2:** rodar os quatro. Esperado: FAIL.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** `tests/Feature/Inbox tests/Feature/Livewire tests/Feature/Components --parallel` e `node --test tests/js`. Esperado:
  PASS. O `Cache::many` só se prova de verdade na suíte com Redis da Tarefa 16.
- [ ] **Step 5:** commit `perf: Fila lê a presença em lote, corta a prévia e avatar sem foto não liga o Alpine`.

### Tarefa 8: agenda em segundo plano e marca do cliente que falha

Modelo: `implementador` haiku (código inteiro abaixo).

**Files:**
- Modify: `routes/console.php` (linha do `app:refresh-channel-status`)
- Modify: `app/Services/Inbox/LastInboundMark.php` (`note`)
- Test: `tests/Feature/Console/ScheduleTest.php`, `tests/Feature/Inbox/PresenceSendTest.php`

- [ ] **Step 1: testes que falham.**
  - `ScheduleTest::test_comando_agendado_a_cada_cinco_minutos`: esse teste já afirma o evento de `app:refresh-channel-status` (`*/5`,
    `withoutOverlapping`, `expiresAt` 10) pelo helper `event()`; ganha mais uma asserção: `runInBackground` verdadeiro.
  - `PresenceSendTest::test_marca_que_falha_ao_gravar_e_esquecida`: `LastInboundMark::note($id, 5)`; segurar
    `Cache::lock('presence-last-in-lock:'.$id, 10)`; `note($id, 6)` → `Cache::get('presence-last-in:'.$id)` é `null` (antes ficava 5, e o
    visto seguinte não consultava o banco).
- [ ] **Step 2:** rodar os dois arquivos. Esperado: FAIL.
- [ ] **Step 3:** implementar. Em `routes/console.php`:
  `Schedule::command('app:refresh-channel-status')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();`.
  No `catch` de `LastInboundMark::note`, depois do `Log::warning` que já existe: `self::forget($ticketId);` (o `forget` tem o `try` próprio).
- [ ] **Step 4:** os dois arquivos e `tests/Feature/Inbox/Presence*Test.php`. Esperado: PASS.
- [ ] **Step 5:** commit `fix: status do canal em segundo plano e marca do cliente esquecida quando falha`.

### Tarefa 9: N+1 vira aviso no log e a leva corrige até uns 10 pontos

Modelo: `implementador` sonnet, medium.

**Files:**
- Modify: `app/Providers/AppServiceProvider.php` (`configureDefaults`)
- Modify: os pontos com `with()` faltando que a suíte mostrar (até ~10)
- Modify: `docs/superpowers/menores-pendentes.md` (o que passar de ~10 entra numa seção nova, com `arquivo:linha` e a relação)
- Test: `tests/Feature/LazyLoadingWarningTest.php` (novo)

**Interfaces:**
- Produces: fora da produção, `Model::preventLazyLoading()` com
  `Model::handleLazyLoadingViolationUsing(fn (Model $model, string $relation) => Log::warning('Carga preguiçosa (N+1)', ['model' => $model::class, 'relation' => $relation]))`.
  Nada lança exceção. Na produção, nada muda.

- [ ] **Step 1: teste que falha.** `LazyLoadingWarningTest::test_carga_preguicosa_grava_aviso_e_nao_quebra`: `Log::spy()`; dois tickets;
  `Ticket::query()->get()->first()->contact` → `Log::shouldHaveReceived('warning')->with('Carga preguiçosa (N+1)', ['model' => Ticket::class, 'relation' => 'contact'])`,
  sem exceção.
- [ ] **Step 2:** rodar. Esperado: FAIL (nenhum aviso).
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** truncar `storage/logs/laravel.log`, rodar `LOG_CHANNEL=single php artisan test --parallel`, depois
  `grep -o '"model":"[^"]*","relation":"[^"]*"' storage/logs/laravel.log | sort | uniq -c | sort -rn`. Corrigir os mais frequentes com
  `with()`/`load()` no ponto de origem, até ~10. Cada correção leva um teste de consultas no teste já existente da tela ou serviço
  (contagem de consultas ou `Log::spy` sem aviso). O resto vai para `menores-pendentes.md`. Teste que quebrar porque mocka ou conta
  chamadas de `Log` se resolve com o `with()` na origem, nunca afrouxando o teste.
- [ ] **Step 5:** suíte inteira com `--parallel`. Esperado: PASS. Commit `perf: carga preguiçosa vira aviso no log e corrige os N+1 mais comuns`.

### Tarefa 10: selo do menu igual à faixa

Modelo: `implementador` haiku (código inteiro abaixo).

**Files:**
- Modify: `app/Support/SidebarState.php` (`counts`)
- Modify: `DESIGN.md` (selo de SLA do menu)
- Test: `tests/Feature/Alertas/BannerTest.php`, `tests/Feature/Navigation/QueueItemTest.php`

- [ ] **Step 1: testes que falham.**
  - `BannerTest::test_selo_do_menu_nao_conta_o_silenciado`: dois estourados do usuário, um com `sla_alarm_muted_at = now()` →
    `SidebarState::counts($dono)['breached']` é 1 (hoje 2) e igual a `breachedFor($dono)->count()`.
  - `BannerTest::test_selo_do_atendente_segue_a_regra_da_faixa`: atendente do setor X; estourado `EM_ATENDIMENTO` do setor X com outro
    responsável → `breached` 0 (antes 1, pelo `visibleTo`).
  - `QueueItemTest::test_o_selo_vermelho_some_no_refresh_quando_o_ticket_deixa_de_estar_estourado`: continua passando. O usuário do
    `User::factory()` padrão só conta em `breachedFor` com ticket sem responsável e sem setor (ou dele): se o cenário depender do
    `visibleTo`, ajustar os dados para um desses.
- [ ] **Step 2:** `php artisan test tests/Feature/Alertas/BannerTest.php tests/Feature/Navigation/QueueItemTest.php`. Esperado: FAIL.
- [ ] **Step 3:** em `SidebarState::counts`: `'breached' => app(AlertRecipients::class)->breachedFor($user)->count(),`.
- [ ] **Step 4:** `tests/Feature/Alertas tests/Feature/Navigation tests/Feature/Layout --parallel` (o `SidebarTest` tem os testes de
  `queue-badge` e `sla-badge`, que passam por `SidebarState::counts`). Esperado: PASS.
- [ ] **Step 5:** commit `fix: selo de SLA do menu segue a mesma regra da faixa`.

### Tarefa 11: respostas rápidas carregam uma vez

Modelo: `implementador` sonnet, medium.

**Files:**
- Create: `app/Events/QuickRepliesChanged.php`
- Modify: `app/Livewire/Settings/QuickReplies.php` (`save`, `delete`)
- Modify: `app/Actions/Sectors/DeleteSector.php` (`__invoke`)
- Modify: `app/Actions/Users/SaveUser.php` (depois do `sectors()->sync`)
- Modify: `resources/js/quick-reply-search.js` (novo `createQuickReplyCache`)
- Modify: `resources/js/composer-mode.js` (`loadQuickReplies`, `toggleQuickMenu`, `onQuickReply`; sai `reloadQuickReplies`)
- Modify: `DESIGN.md` (respostas rápidas)
- Test: `tests/Feature/Livewire/QuickRepliesTest.php`, `tests/Feature/Livewire/SectorsCrudTest.php`, o teste de `SaveUser` (usuários),
  `tests/js/quick-reply-search.test.mjs`, `tests/js/composer-quick-replies.test.mjs`

**Interfaces:**
- Produces:
  - `QuickRepliesChanged implements ShouldBroadcast, ShouldDispatchAfterCommit` no molde exato de `TagsChanged`: fila `realtime`, canal
    `inbox`, `broadcastAs` = `'quick-replies.changed'`, payload `[]`.
  - Disparado em: `QuickReplies::save` (sempre que grava); `QuickReplies::delete` (quando apagou alguma); `DeleteSector` (depois de
    apagar); `SaveUser` quando `$sectorsChanged` ou quando o papel mudou (o papel decide se vê todas).
  - `export function createQuickReplyCache()` → `{ get(fetch): Promise<list>, invalidate(): void }`. `get` devolve a lista guardada se
    ela não está velha; senão reaproveita a busca em curso ou chama `fetch()`. Uma busca que começou antes de um `invalidate` entrega a
    lista para quem a pediu, mas não marca a lista como nova.
  - `composer-mode.js`: um cache por página, criado no `alpine:init`. Ele fica velho com
    `window.Echo?.private('inbox').listen('.quick-replies.changed', ...)` (só com o meta `alert-user`, como em `client-presence.js`) e com
    `window.Livewire?.on('realtime-reconnected', ...)`. Tudo dentro do callback do `alpine:init` que já existe, sem nenhum
    `document.addEventListener` novo em `composer-mode.js`: o `alpine:init` roda com o Livewire já carregado (é ele quem inicia o
    Alpine), e os harnesses guardam o último `addEventListener` como `initHandler` sem olhar o nome do evento, então copiar o
    `document.addEventListener('livewire:init', ...)` do `listenSettings` de `alerts.js` trocaria o `initHandler` deles. Com guardas,
    porque `composer-focus.test.mjs` e `storage-blocked.test.mjs` montam `document = { addEventListener }` sem `querySelector` e sem
    `Livewire`: `document.querySelector?.('meta[name="alert-user"]')?.content`, `window.Echo?.…` e `window.Livewire?.on(...)`.
    `loadQuickReplies()` = `cache.get(() => $wire.quickReplyList()).then((list) => (this.quickReplies = list))`. O botão e o `/` usam
    `loadQuickReplies()`. O `quickReplyList` do servidor não muda.

- [ ] **Step 1: testes que falham.**
  - PHP: `QuickRepliesTest::test_salvar_e_apagar_avisam_as_telas` (`Event::fake([QuickRepliesChanged::class])`; criar, editar e apagar
    → despachado três vezes; apagar id inexistente → não despacha); `SectorsCrudTest::test_apagar_setor_avisa_as_respostas_rapidas`;
    no teste de usuários, `test_mudar_setores_do_usuario_avisa_as_respostas_rapidas` e `test_salvar_sem_mudar_setores_nem_papel_nao_avisa`;
    `BroadcastTest::test_quick_replies_changed_vai_para_o_canal_da_fila` (canal `private-inbox`, nome, payload vazio).
  - `quick-reply-search.test.mjs`:
    - `cache busca uma vez`: dois `get` seguidos → `fetch` chamado uma vez.
    - `invalidate faz a próxima abertura buscar`.
    - `busca em curso no invalidate não marca a lista como nova`: `get` (pendente), `invalidate`, resolve → o próximo `get` busca de novo.
    - `falha não guarda nada`: `fetch` rejeita → o próximo `get` busca de novo.
  - `composer-quick-replies.test.mjs`: os testes que hoje afirmam "busca a cada abertura" passam a afirmar o cache:
    - `botão busca de novo a cada abertura e insere no cursor` vira `botão busca uma vez e insere no cursor`;
    - `reabrir a lista busca de novo e digitar com ela aberta não busca` vira `reabrir a lista não busca de novo`;
    - `a lista antiga fica até a nova chegar e resposta atrasada não sobrescreve a mais nova` vira o mesmo cenário depois de um
      `quick-replies.changed`;
    - `escolher a resposta e digitar / de novo busca outra vez` vira `... não busca de novo`;
    - `busca velha que falha não fecha a lista da mais nova` vira `falha na busca depois do evento não apaga a lista anterior`.
    - Mais um teste novo: `quick-replies.changed faz a próxima abertura buscar`.
    - Harness: o cache é um por `alpine:init`, então o helper `open()` roda `initHandler()` de novo a cada teste (cache novo; sem isso a
      lista de um teste vaza para o seguinte). O `document.querySelector` do arquivo passa a devolver `{ content: '7' }` para o meta
      `alert-user`, e um stub de `window.Echo.private('inbox').listen` guarda o ouvinte num objeto `handlers`, para o teste chamar
      `handlers['.quick-replies.changed']()`.
- [ ] **Step 2:** rodar os PHP e `node --test tests/js/quick-reply-search.test.mjs tests/js/composer-quick-replies.test.mjs`. Esperado: FAIL.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** `tests/Feature/Livewire tests/Feature/Inbox --parallel`, `node --test tests/js` e `npm run build`. Esperado: PASS.
- [ ] **Step 5:** commit `perf: respostas rápidas carregam uma vez e recarregam por evento`.

### Tarefa 12: o rascunho de nota volta depois do reload

Modelo: `implementador` sonnet, medium.

**Files:**
- Modify: `resources/js/composer-mode.js` (`init`, `toggle`)
- Modify: `docs/superpowers/menores-pendentes.md` (sai a linha do `composer-mode.js:44`)
- Test: o arquivo node que já monta `factories.composerMode` (ex.: `tests/js/composer-focus.test.mjs`)

**Interfaces:**
- Produces: `toggle(to)` grava o modo em `sessionStorage['composer-mode:{userId}:{ticketId}']` (num `try`, como o `save`). No `init`,
  dentro do `$nextTick` de hoje, o modo lido é `'note'` ou `'reply'` (qualquer outro valor vale `'reply'`). O modo nota só volta **se
  há rascunho de nota** (`this.load('note') !== ''`): sem ele, abre em Responder, para ninguém salvar nota achando que respondeu. Com nota:
  `this.mode = 'note'`, `this.set(this.load('note'), false)` e `$dispatch('composer-mode', 'note')`. Não chama `toggle` (ele foca o campo)
  nem muda a regra de foco do `init`.

- [ ] **Step 1: testes que falham.**
  - `nota com rascunho volta no modo nota depois do reload`: `toggle('note')`, digitar `oi nota`, recriar o componente (novo `init`) →
    `mode === 'note'` e o campo com `oi nota`.
  - `modo nota sem rascunho de nota abre em responder`.
  - `sem modo guardado abre em responder` e `valor estranho no sessionStorage abre em responder`.
  - `sessionStorage bloqueado não quebra o init` (o `getItem` lança).
- [ ] **Step 2:** `node --test` no arquivo. Esperado: FAIL.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** `node --test tests/js`. Esperado: PASS.
- [ ] **Step 5:** commit `fix: rascunho de nota volta depois de recarregar a página`.

### Tarefa 13: `Inbox::$ticketId` travado (M-5)

Modelo: `implementador` sonnet, medium.

**Files:**
- Modify: `app/Livewire/Inbox/Inbox.php` (`$ticketId`, novo `deselect`)
- Modify: `app/Livewire/Inbox/Concerns/ComposesMessages.php` (`send`, `sendVoice`: o filtro de visibilidade da spec)
- Modify: `resources/views/livewire/inbox/partials/header.blade.php` (o botão "Voltar para a lista")
- Modify: os testes de `Inbox` com `->set('ticketId', ...)`: em `ClaimOnReplyTest`, `CloseWithSummaryTest`, `MuteSlaAlarmTest`,
  `NoteMentionTest`, `SaveNoteTest`, `SignatureTest`, `BubbleFormattingTest`, `InboxAttachmentsTest`, `InboxHeaderTest`,
  `InboxPanelSelectsTest`, `InboxRenderRulesTest`, `InboxVoiceTest`, `QuickRepliesTest` e `SelectPlaceholdersTest`, só onde o componente
  é `Inbox`. O `HistoryPageTest` e o `ContactCardTest` são de outros componentes e não mudam.
- Modify: `docs/superpowers/menores-pendentes.md` (sai M-5)
- Test: `tests/Feature/Livewire/InboxHeaderTest.php`, `tests/Feature/Inbox/ClaimOnReplyTest.php`

**Interfaces:**
- Produces: `#[Locked] public ?int $ticketId = null;`. `public function deselect(): void` zera `ticketId`, `notice` e `replyToId`,
  descarta anexos e fecha o painel, sem marcar nada como visto. O header chama `wire:click="deselect"` no lugar de `$set('ticketId', null)`.
  Os testes abrem ticket com `->call('select', $id)`.
  - Filtro de visibilidade (spec, item 16; sempre, não é opcional): `send` e `sendVoice` leem o ticket com
    `Ticket::query()->readableBy($this->user())->find($this->ticketId)`. Se ele existe mas não é legível,
    `notice = 'Esta conversa não está mais disponível para você.'`, o rascunho e a gravação ficam, e nada sai (sem 404). O comentário
    "Sem o filtro de visibilidade" de `send` sai junto. As duas mudanças (o texto do aviso no ticket sem setor assumido por outro setor,
    e o 403 que vira aviso quando o ticket saiu do que o usuário vê) vão ao ledger (ver Tarefa 0).

- [ ] **Step 1: testes que falham.**
  - `InboxHeaderTest::test_ticket_aberto_nao_muda_por_fora`: `$this->expectException(CannotUpdateLockedPropertyException::class)`
    (`Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException`, como em `ContactCardTest::test_contactid_nao_pode_ser_trocado_pelo_navegador`)
    e então `Livewire::test(Inbox::class)->call('select', $a)->set('ticketId', $b)`.
  - `InboxHeaderTest::test_voltar_para_a_lista_fecha_a_conversa`: `->call('select', $a)->call('deselect')->assertSet('ticketId', null)`.
    O HTML do header tem `wire:click="deselect"`.
  - `ClaimOnReplyTest::test_perdedor_recebe_o_aviso_mesmo_em_ticket_sem_setor_assumido_por_outro_setor` passa a esperar
    `'Esta conversa não está mais disponível para você.'`, com `draft` mantido e nada enviado.
- [ ] **Step 2:** rodar `InboxHeaderTest` e `ClaimOnReplyTest`. Esperado: FAIL.
- [ ] **Step 3:** implementar, e trocar `->set('ticketId', X)` por `->call('select', X)` nos testes de `Inbox`. O `select` marca como visto e
  despacha `MarkTicketSeenJob`. Teste com `Queue::fake()` ou `Event::fake()` que passar a ver esse job ou evento é ajustado no próprio
  teste, sem mudar o código.
  - Os testes em que o usuário **não vê** o ticket não passam pelo `select` (ele dá 403 antes da ação). É todo teste com
    `set('ticketId'` cujo usuário não vê o ticket; hoje:
    - `ClaimOnReplyTest::test_quem_nao_pode_assumir_nao_responde` e `::test_setor_alheio_em_aguardando_nao_usa_o_campo` (os quatro
      casos do provider);
    - `CloseWithSummaryTest::test_quem_nao_ve_o_ticket_nao_abre_o_painel_de_encerramento` (`assertNotFound`);
    - a parte `$alheio` de `SaveNoteTest::test_nota_em_ticket_encerrado_ou_de_outro_atendente_e_recusada` (`assertStatus(404)`).

    Conferir os demais com `git grep -n "set('ticketId'" tests`. Os com `assertForbidden` em `MuteSlaAlarmTest`, `InboxHeaderTest`,
    `NoteMentionTest` e `InboxVoiceTest` são de permissão (o usuário vê o ticket), então só trocam para `select`. Os de visibilidade se
    refazem no molde das corridas: o ticket nasce visível ao usuário (`sector_id` nulo ou o setor dele, ou responsável que permite ver),
    o usuário faz `select`, e só então o ticket muda para fora do que ele vê (`update([...])`). As ações sem o filtro novo
    (`commitUpload`, `typing`, `recording`, `openPanel`, `saveNote`) seguem esperando o mesmo status (403/404). `send` e `sendVoice`,
    que agora passam pelo filtro, deixam de dar 403 nesse caso: o teste espera o aviso do filtro, nada enviado e `assigned_user_id`
    nulo (em `test_quem_nao_pode_assumir_nao_responde` e no caso `sendVoice` do provider, que passa de `403` a esse aviso).
  - Nunca se contorna o `#[Locked]` (reflexão, `forceFill` no componente) para manter um teste vivo.
- [ ] **Step 4:** `tests/Feature/Inbox tests/Feature/Livewire --parallel`. Esperado: PASS.
- [ ] **Step 5:** commit `fix: ticket aberto no Inbox só muda pelo select`.

### Tarefa 14: envio mais seguro (T5, T6, F2)

Modelo: `implementador` sonnet, medium.

**Files:**
- Modify: `app/Services/Inbox/ConcurrentReply.php` (`question`)
- Modify: `app/Services/Inbox/SendOnce.php` (novos `confirm`, `wasSent`)
- Modify: `app/Livewire/Inbox/Concerns/ComposesMessages.php` (`send`, `finishSend`, novo `updatingVoice`)
- Modify: `app/Actions/Inbox/SendComposedMessage.php` (`refusal`)
- Modify: `docs/superpowers/menores-pendentes.md` (saem T5, a parte PHP do T6 e F2)
- Test: `tests/Feature/Inbox/ConcurrentReplyTest.php`, `tests/Feature/Inbox/SendOnceTest.php`, `tests/Feature/Inbox/ClaimOnReplyTest.php`,
  `tests/Feature/Livewire/InboxVoiceTest.php`

**Interfaces:**
- Produces:
  - `ConcurrentReply::question`: a resposta do painel conta quando `author_user_id` é nulo (autor apagado) ou diferente de quem envia.
    Para essa resposta sem autor, o texto é `'Outra pessoa respondeu enquanto você escrevia. Enviar mesmo assim?'`. O do celular
    (`FORA_DO_PAINEL`) continua `'Chegou uma resposta pelo celular…'`.
  - `SendOnce`:
    - `first(User, ?string): bool` passa a anotar `'pending'` por `PENDING_SECONDS = 60`;
    - `confirm(User, ?string): void` grava `'sent'` por `TTL_SECONDS = 600`;
    - `wasSent(User, ?string): bool` diz se o valor é `'sent'`;
    - `release` não muda.
  - `ComposesMessages::send`: quando `first` é falso e `wasSent` é verdadeiro, faz o de hoje ("Essa mensagem já tinha saído.", limpa o
    campo). Quando `first` é falso e `wasSent` é falso, `notice = 'O envio anterior ainda não terminou. Tente de novo em instantes.'`,
    sem limpar o campo nem a bandeja.
  - `finishSend` sem `error` chama `SendOnce::confirm`. Comentário de atalho no `confirm`:
    `// shortcut: processo morto entre gravar e confirmar deixa 'pending' por 60 s e o reenvio depois disso pode duplicar; raro, rever se aparecer.`
  - `updatingVoice(): void`: uma gravação nova que chega apaga o temporário da anterior que esperava o diálogo (o "Cancelar" mantém a
    prévia, e "Enviar" de novo sobe outra cópia, `resources/js/voice-recorder.js`). Se o pré-voo mostrar que o upload não chama o hook, a
    mesma limpeza vai para o começo de `sendVoice`, antes de ler `$this->voice`.
  - `SendComposedMessage::refusal`: sem texto e com arquivos, se nenhum arquivo passa em `AttachmentRules::validate` (ou nenhum existe
    mais no disco), devolve o erro do primeiro. Assim quem só podia assumir não assume para não enviar nada.

- [ ] **Step 1: testes que falham.**
  - `ConcurrentReplyTest::test_resposta_do_painel_de_autor_apagado_tambem_pergunta`: mensagem `PAINEL`, `OUT`, `author_user_id` nulo,
    depois da âncora → a pergunta acima.
  - `SendOnceTest::test_envio_que_nao_terminou_nao_limpa_o_campo`: `SendOnce::first` já chamado para o código, sem `confirm` →
    `send(sendKey: código)` deixa `draft`, `notice` = a frase de "ainda não terminou", nada enviado.
  - `SendOnceTest::test_envio_confirmado_repetido_diz_que_ja_saiu`: o caso de hoje, agora depois do `confirm`.
  - `SendOnceTest::test_pendente_vence_em_60_segundos`: `Cache::forget` da chave simula a expiração e o reenvio sai.
    Os testes de hoje (`test_mesmo_codigo_duas_vezes_envia_uma_so` e o resto) continuam passando.
  - `ClaimOnReplyTest::test_anexos_todos_recusados_nao_assumem`: quem só pode assumir, sem texto, com um anexo cujo temporário foi apagado
    do disco (o caminho que `SendOnceTest::test_repeticao_com_anexo_ja_apagado_nao_envia_e_zera_a_bandeja` já monta) → erro na tela,
    `assigned_user_id` continua nulo, nada enviado. Alternativa mais barata, se a bandeja aceitar o arquivo no teste:
    `UploadedFile::fake()->create('a.exe', 10)` (tipo que `AttachmentRules::validate` recusa), sem mexer no disco.
  - `InboxVoiceTest::test_nova_gravacao_apaga_a_que_esperava_o_dialogo`: `set('voice', $a)`, `call('sendVoice', $id)` com pergunta de
    resposta concorrente; `set('voice', $b)` → o temporário de `$a` não existe mais e `$b` existe.
- [ ] **Step 2:** rodar os quatro arquivos. Esperado: FAIL.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** `tests/Feature/Inbox tests/Feature/Livewire --parallel`. Esperado: PASS.
- [ ] **Step 5:** commit `fix: envio não perde texto preso, conta autor apagado e não assume sem enviar`.

### Tarefa 15: testes de fila que conferem tudo menos o broadcast

Modelo: `implementador` sonnet, medium (8 arquivos, troca mecânica).

**Files:**
- Modify: `tests/TestCase.php` (novo helper)
- Modify: os 10 pontos do commit `4e17ddb4`: `tests/Feature/Console/CloseInactiveTicketsTest.php` (2), `tests/Feature/Google/GoogleSyncTriggersTest.php` (3),
  `tests/Feature/Inbox/FillContactNameTest.php`, `tests/Feature/Inbox/OutboxResendTest.php`, `tests/Feature/Inbox/SendMediaTest.php`,
  `tests/Feature/Inbox/SyncContactPhotoTest.php`, `tests/Feature/Livewire/ContactCardTest.php`. Achar com `git show 4e17ddb4`.
- Modify: `docs/superpowers/menores-pendentes.md` (sai a linha dos sete arquivos)
- Test: `tests/Feature/TestCaseHelpersTest.php` (novo)

**Interfaces:**
- Produces: `protected function assertNothingPushedExceptBroadcasts(): void` em `Tests\TestCase`: falha se `Queue::pushedJobs()` tem
  alguma classe além de `Illuminate\Broadcasting\BroadcastEvent`, e a mensagem lista as classes. Cada ponto do commit `4e17ddb4` troca
  `Queue::assertNotPushed(X::class)` por esse helper.

- [ ] **Step 1: teste que falha.** Em `tests/Feature/TestCaseHelpersTest.php` (novo; `tests/Unit` não sobe o app para o `Queue::fake()`):
  `test_helper_aceita_broadcast_e_recusa_outro_job`. `Queue::fake()`; `Queue::push(new BroadcastEvent(new TagsChanged))` → passa;
  `Queue::push(new SendTicketMessageJob(1))` (o mesmo construtor do `QueueRoutingTest`) → `assertNothingPushedExceptBroadcasts` lança
  `ExpectationFailedException`.
- [ ] **Step 2:** rodar. Esperado: FAIL (método não existe).
- [ ] **Step 3:** implementar o helper e trocar os 10 pontos.
- [ ] **Step 4:** rodar os 8 arquivos. Esperado: PASS. Se algum falhar, é job indevido de verdade: parar e chamar
  `superpowers:systematic-debugging`, sem afrouxar o teste.
- [ ] **Step 5:** commit `test: filas dos testes recusam qualquer job que não seja broadcast`.

### Tarefa 16: portão 7 (controlador)

Antes desta tarefa, o portão 6: o agente `revisor-final` (opus, medium) revisa o branch inteiro. Os achados baratos se corrigem com RED antes.

- [ ] `vendor/bin/pint --parallel --test --cache-file=.pint.cache`. Código de saída 0.
- [ ] `vendor/bin/phpstan analyse --no-progress`. Código de saída 0.
- [ ] `vendor/bin/phpmd analyze app --format text --ruleset phpmd.xml`. Código de saída 0.
- [ ] `node --test tests/js`. Código de saída 0.
- [ ] `npm run build`. Código de saída 0.
- [ ] Suíte com Redis: `MSYS_NO_PATHCONV=1 docker run -d --name redis-test -p 6379:6379 redis:8-alpine redis-server --databases 32`,
  depois `CACHE_STORE=redis QUEUE_CONNECTION=redis SESSION_DRIVER=redis REDIS_CLIENT=predis REDIS_HOST=127.0.0.1 REDIS_PORT=6379 php artisan test --parallel`.
  Código de saída 0. Depois, `docker rm -f redis-test`.
- [ ] Cada código de saída lido sem `| tail` no meio (ou com `set -o pipefail`), e anotado no ledger.
- [ ] `docs/superpowers/menores-pendentes.md` sem as linhas fechadas: `composer-mode.js:44`, os sete arquivos, `ContactLiveTest`, T3, T4,
  T5, T6, M-5 e F2. T2, T9, M-4 e M2 ficam.

### Tarefa 17: medição local da parte (controlador)

O controlador despacha o `conferente-visual` (sonnet, medium), com chrome-devtools, no servidor local deste branch com o
`AmbienteDeTesteSeeder`, do mesmo jeito da linha de base:
- [ ] Trace de abrir a conversa longa e uma curta, CPU 6x: tarefa mais longa, tempo total, número de elementos.
- [ ] HTML da resposta e tempo até o 1º byte, de 3 a 5 amostras.
- [ ] Rede depois de abrir: `__lazyLoad` do "Nova conversa" não se repete ao trocar de conversa nem ao Assumir; abrir uma conversa com não
  lidas acorda só a `Queue` (o `ticket.seen`), sem `Inbox`, `ContactCard`, `Banner` e `QueueItem`.
- [ ] Canais: depois de trocar três conversas, só o `private-ticket` da aberta continua assinado. `presence-ticket.N` e "Vendo esta
  conversa" seguem funcionando com dois navegadores.
- [ ] Respostas rápidas: abrir o botão duas vezes faz um `quickReplyList` só; salvar uma resposta em Configurações noutra aba faz a próxima
  abertura buscar de novo.
- [ ] Console sem erro e sem violação de CSP.
- [ ] Os números vão ao ledger e, no fim da leva, ao PR, ao lado da linha de base.
