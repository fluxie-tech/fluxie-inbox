# Menores do navegador leve — plano de execução

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** fechar os menores anotados das partes 1 a 3 do navegador leve e do status do canal, cada um com teste, e tirar as
linhas de `docs/superpowers/menores-pendentes.md`.

**Architecture:** correções pontuais, cada uma no seu componente:
- eventos da conversa também em `private-ticket.{id}`;
- cursor `(sent_at, id)` na conversa;
- contagem agregada da Fila;
- comando agendado de reconsulta do canal;
- carga adiada de componentes e de JS;
- ajustes no menu da bolha e no compositor.

**Tech Stack:** Laravel 13, Livewire 4.4 (build CSP), Alpine CSP, Reverb, PostgreSQL 18, Vite, `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-05-menores-navegador-leve-design.md`

## Global Constraints

- Nenhuma correção tira acesso de quem hoje vê um ticket nem dá acesso a quem não vê; a autorização do canal do ticket é a
  regra existente de `ticket.{id}` em `routes/channels.php` (usuário ativo e `can('view')`).
- O "Vendo esta conversa" (presença em `presence-ticket.{id}`) não pode quebrar.
- Livewire com a API nativa (ler o `vendor/` quando preciso); nunca JS paralelo ao Livewire.
- Testes com `DB_PORT=5433`; pasta com `--parallel`. Commits em português com prefixo e
  `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Sem `@SuppressWarnings` novo. Arquivos em LF.
- Cada tarefa tira a(s) sua(s) linha(s) de `docs/superpowers/menores-pendentes.md` e atualiza o `DESIGN.md` quando muda o
  que ele descreve, no mesmo commit.
- Conferência visual: 1280x720, 1920x1080, 2560x1440, 390x844 e 360x800.

## Review Focus

1. Conversa aberta quando chega mensagem do PRÓPRIO ticket: continua aparecendo na hora (canal novo assinado e ouvido). Teste
   na Task 1.
2. Usuário que perdeu acesso ao ticket (transferido para setor que ele não vê) não recebe mais os avisos do canal do ticket:
   a autorização nega na próxima assinatura. Teste de autorização na Task 1.
3. Conversa com mensagem recuperada/importada (id alto, `sent_at` antigo) aberta e "Ver anteriores" clicado: nenhuma mensagem
   some nem se repete. Teste na Task 2.
4. Canal desativado ou com sessão inexistente no WAHA (404) durante a reconsulta: não reativa o canal; o 404 vira STOPPED como
   na tela de Canais, e um erro de um canal não impede os outros. Testes na Task 4.
5. Editor do bot aberto direto pela URL (sem passar por outra página): continua funcionando com o JS carregado à parte.
   Conferência no navegador na Task 6.

---

### Task 1: avisos da conversa no canal do ticket

**Files:**
- Modify: `app/Events/InboxEvent.php:36-42` (`broadcastOn`)
- Modify: `app/Livewire/Inbox/Transcript.php:47-51` (`#[On]` → `getListeners()`)
- Modify: `app/Livewire/Inbox/TicketTags.php:45` (só o `ticket.updated`; `tags.changed` fica em `inbox`)
- Modify: `DESIGN.md` (ouvintes da conversa)
- Test: `tests/Feature/Inbox/BroadcastTest.php`, `tests/Feature/Inbox/PresenceChannelsTest.php`, `tests/Feature/Livewire/InboxTranscriptTest.php`, `tests/Feature/Livewire/TicketTagsTest.php`

**Interfaces:**
- Produces: `InboxEvent::broadcastOn()` devolve `private-inbox`, `private-ticket.{ticketId}` e (com responsável)
  `private-users.{id}`. `Transcript` ouve `echo-private:ticket.{ticketId},.message.created|.message.status|.ticket.updated`.
  `TicketTags` ouve `echo-private:ticket.{ticketId},.ticket.updated`.
- `ContactCard`, `Inbox`, `Queue`, `QueueItem`, `Banner` e `History\Index` NÃO mudam (decisão do dono: a ficha segue ao vivo
  no canal da empresa).

- [ ] **Step 1: testes que falham**
  - `test_eventos_do_ticket_saem_tambem_no_canal_privado_do_ticket`: os nomes de `broadcastOn()` de `MessageCreated`,
    `MessageStatusChanged` e `TicketUpdated` contêm `private-ticket.{id}` e continuam com `private-inbox`.
  - `test_canal_privado_do_ticket_autoriza_quem_ve_e_nega_quem_nao_ve`: em `PresenceChannelsTest`, POST
    `/broadcasting/auth` com `channel_name=private-ticket.{id}`. Quem vê o ticket recebe 200; atendente de outro setor, usuário
    inativo, id inexistente e id não numérico recebem 403.
  - `test_conversa_ouve_o_canal_do_proprio_ticket`: `Livewire::test(Transcript::class, ['ticketId' => $id])` e
    `getListeners()` (ou o efeito de `dispatch` do evento com o nome `echo-private:ticket.{id},.message.created`) re-renderiza.
    O nome `echo-private:inbox,.message.created` não está mais entre os ouvintes.
  - O mesmo para `TicketTags` com `.ticket.updated`.
- [ ] **Step 2:** rodar os 4 arquivos; esperado FAIL nos testes novos.
- [ ] **Step 3:** implementar. O filtro `ticket_id === $this->ticketId` de `refreshForEvent` fica como defesa.
- [ ] **Step 4:** rodar `tests/Feature/Inbox tests/Feature/Livewire --parallel`; esperado PASS.
- [ ] **Step 5:** commit `perf: conversa ouve só o canal do próprio ticket`.

### Task 2: "Ver anteriores" por cursor, com teto

**Files:**
- Modify: `app/Services/Inbox/TranscriptQuery.php:22-51`
- Modify: `app/Livewire/Inbox/Transcript.php:43-46,94-97,152-175`
- Modify: `resources/views/livewire/inbox/messages.blade.php` (botão e aviso do teto)
- Test: `tests/Feature/Inbox/TranscriptQueryTest.php`, `tests/Feature/Livewire/InboxTranscriptTest.php`

**Interfaces:**
- Produces:
  - `TranscriptQuery::for(User $user, int $ticketId, ?array $from = null, int $page = self::PAGE): array{messages, notes, hasMore, oldest: ?array{sent_at: string, id: int}}`.
    Com `$from = null`, traz as últimas `PAGE`. Com `$from`, traz tudo de `(sent_at, id) >= $from` até a mais nova.
  - `TranscriptQuery::MAX = 1000`.
  - `Transcript` guarda `#[Locked] public ?array $from` no lugar de `$shown`.
  - `loadOlder()` recua o cursor em `PAGE` (busca a `(sent_at, id)` da 50ª anterior) até a tela ter `MAX` mensagens.

- [ ] **Step 1: testes que falham**
  - `test_mensagem_nova_nao_tira_a_mais_antiga_da_tela`: ticket com 50 mensagens. A primeira render fixa o cursor; chegam 3
    novas; a render mostra 53 e a mais antiga continua.
  - `test_ver_anteriores_respeita_sent_at_com_id_alto`: uma mensagem com id maior e `sent_at` anterior a todas, depois
    `loadOlder()`. Ela aparece exatamente uma vez, na ordem de `sent_at`.
  - `test_ver_anteriores_para_no_teto`: com `MAX` reduzido no teste (ou 1.010 mensagens), depois do teto `hasMore` é falso
    e a view mostra o aviso
    `Para ver mensagens mais antigas, abra a conversa no Histórico depois de encerrar.` (texto exato) sem o botão.
  - `test_nota_anterior_a_primeira_mensagem_aparece_sem_mais_anteriores`: ticket com nota criada antes da 1ª mensagem e
    menos de 50 mensagens; a nota aparece.
- [ ] **Step 2:** rodar; FAIL.
- [ ] **Step 3:** implementar. Sem anteriores (`hasMore` falso), as notas não têm limite inferior.
- [ ] **Step 4:** rodar `tests/Feature/Inbox/TranscriptQueryTest.php tests/Feature/Livewire/InboxTranscriptTest.php tests/Feature/Inbox/NoteMentionTest.php`, mais `node --test tests/js/load-older.test.mjs`; PASS.
- [ ] **Step 5:** commit `fix: Ver anteriores guarda a mais antiga e tem teto de 1.000`.

### Task 3: contagens numa consulta

**Files:**
- Modify: `app/Services/Inbox/TicketQueueQuery.php:102-110` (`counts`)
- Modify: `app/Models/Channel.php:85-88` (`showsNumberInHeader`)
- Test: `tests/Feature/Livewire/InboxClosedTabTest.php` (ou o teste de contagem de consultas da Fila que já existe), `tests/Feature/Models/ChannelTest.php`

**Interfaces:**
- Produces:
  - `counts(User $user): array{pendentes: int, aguardando: int, meus: int}` mantém o retorno, agora numa consulta só, com
    `count(*) filter (where ...)` sobre `open()`. As duas primeiras somam só `visibleTo`; `meus` soma por `assigned_user_id`,
    também entre os abertos fora de `visibleTo`.
  - `showsNumberInHeader()` lembrado por requisição com `once()`.

- [ ] **Step 1: testes que falham**
  - `test_contagens_saem_numa_consulta`: `DB::enableQueryLog`, chamar `counts()`; 1 consulta, mesmos números do cenário com
    pendente, aguardando, meu fora do meu setor, e encerrado que não conta.
  - `test_shows_number_in_header_consulta_uma_vez_por_requisicao`: duas chamadas, 1 consulta.
  - Baixar o teto de consultas do teste da Fila sem ticket aberto pela diferença medida.
- [ ] **Step 2:** rodar; FAIL.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** rodar `tests/Feature/Livewire tests/Feature/Models --parallel`; PASS.
- [ ] **Step 5:** commit `perf: contagens da Fila numa consulta só`.

### Task 4: status do canal — reconsulta e "Iniciando" condicional

**Files:**
- Create: `app/Console/Commands/RefreshChannelStatusCommand.php` (`app:refresh-channel-status`)
- Modify: `routes/console.php` (agenda a cada 5 min, `withoutOverlapping(10)`)
- Modify: `app/Services/Waha/ChannelLink.php:17-23` (`start`)
- Test: `tests/Feature/Console/RefreshChannelStatusCommandTest.php`, `tests/Feature/Waha/ChannelLinkTest.php` (criar se não existir)

**Interfaces:**
- Consumes: `ChannelLink::refresh(Channel $channel): array{missing: bool, status: ?ChannelStatus}` (sem mudança; NÃO grava
  `status_event_ms`).
- Produces: o comando percorre `Channel::query()->where('active', true)` e chama `refresh` em cada um. Exceção (WAHA fora,
  timeout) vira `Log::warning` com o `channel_id` e segue para o próximo; o comando sai com sucesso.

- [ ] **Step 1: testes que falham** (`Http::fake` do WAHA):
  - `test_reconsulta_corrige_o_status_de_cada_canal_ativo`: canal WORKING no banco, WAHA responde STOPPED; depois do comando o
    canal fica STOPPED. O canal inativo não é consultado (`Http::assertSentCount`).
  - `test_erro_num_canal_nao_para_os_outros`: o primeiro responde 500 e o segundo WORKING; o segundo é atualizado, há um
    `Log::warning` e o exit code é 0.
  - `test_sessao_inexistente_vira_stopped`: o WAHA responde 404.
  - `test_reconsulta_nao_mexe_em_status_event_ms`.
  - `test_comando_agendado_a_cada_cinco_minutos`: o `Schedule` tem `app:refresh-channel-status` com expressão `*/5 * * * *`.
  - `test_start_nao_sobrescreve_status_que_chegou_durante_o_inicio`: o fake do WAHA, ao receber o `start`, grava no banco
    WORKING com `last_event_at` novo (simula o webhook). Depois de `start()`, o canal continua WORKING.
  - `test_start_grava_iniciando_sem_aviso_no_meio`.
- [ ] **Step 2:** rodar; FAIL.
- [ ] **Step 3:** implementar. O `start` lê `last_event_at` antes da chamada ao WAHA, relê o canal depois e só grava
  STARTING se não mudou.
- [ ] **Step 4:** rodar `tests/Feature/Console tests/Feature/Waha tests/Feature/Jobs/HandleWahaEventTest.php tests/Feature/Channels --parallel`; PASS.
- [ ] **Step 5:** commit `fix: status do canal se reconsulta a cada 5 min e Iniciando não sobrescreve`.

### Task 5: Nova conversa e Ctrl+K carregam depois da página

**Files:**
- Modify: `resources/views/livewire/inbox/inbox.blade.php:64`, `resources/views/livewire/contacts/index.blade.php:93`, `resources/views/livewire/history/index.blade.php:165`, `resources/views/layouts/app/sidebar.blade.php:121`
- Test: `tests/Feature/Livewire/NewConversationTest.php` (ou o existente) e `tests/Feature/Search/*`

**Interfaces:** `<livewire:inbox.new-conversation defer />` e `<livewire:search.palette defer />` (atributo `defer` do
Livewire 4, `vendor/livewire/livewire/src/Features/SupportLazyLoading/SupportLazyLoading.php:56-62`): carregam logo depois da
página, não por viewport.

- [ ] **Step 1: teste que falha:** `test_nova_conversa_e_busca_nao_renderizam_na_carga_da_pagina`. GET `/inbox`: o HTML não
  tem o conteúdo da janela (`data-testid` do formulário da Nova conversa e da paleta) e tem o placeholder do Livewire.
- [ ] **Step 2:** rodar; FAIL.
- [ ] **Step 3:** implementar. Sem placeholder visível (a janela está fechada).
- [ ] **Step 4:** rodar `tests/Feature/Livewire tests/Feature/Search --parallel`; PASS. No navegador: Ctrl+K logo após
  carregar abre a busca; "Conversar" no cartão de contato abre a Nova conversa; console limpo.
- [ ] **Step 5:** commit `perf: Nova conversa e busca carregam depois da página`.

### Task 6: conversor de áudio e editor do bot fora do JS de toda página

**Files:**
- Modify: `resources/js/voice-config.js:7,20-25` (`import()` de `./webm-to-ogg.js` dentro de `voiceFile`)
- Modify: `resources/js/app.js:41`, `vite.config.js` (entrada `resources/js/flow-editor.js`), `resources/views/livewire/automation/editor.blade.php` (`@vite` da entrada)
- Test: `tests/js/voice-config.test.mjs`, `tests/Feature/Automation/*` (teste da página do editor)

**Interfaces:** `voiceFile(blob, mime)` mantém a assinatura (já é `async`). `flowEditor` continua registrado em
`alpine:init`. A entrada do editor precisa executar antes de o Alpine iniciar; se o `@vite` na view não garantir isso,
use outro caminho que garanta.

- [ ] **Step 1: testes que falham**
  - `voice-config.test.mjs`: o fonte de `voice-config.js` não tem `import ... from './webm-to-ogg.js'` estático; os testes
    de conversão existentes continuam passando.
  - `test_pagina_do_editor_carrega_o_js_do_editor`: o HTML do editor referencia a entrada `flow-editor`; o de `/inbox` não.
- [ ] **Step 2:** rodar; FAIL.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** `node --test tests/js`, `npm run build` (o `app-*.js` encolhe: anotar o antes e o depois no ledger) e
  `tests/Feature/Automation --parallel`; PASS. No navegador: abrir o editor direto pela URL, arrastar um bloco, salvar; gravar
  e enviar uma voz na conversa local.
- [ ] **Step 5:** commit `perf: conversor de áudio e editor do bot carregam sob demanda`.

### Task 7: respostas rápidas recarregam ao abrir a lista

**Files:**
- Modify: `resources/js/composer-mode.js:240-250`
- Test: `tests/js/composer-quick-replies.test.mjs`

**Interfaces:** a cada abertura da lista do `/` (o campo passa de não-`/` para `/...`), uma nova `$wire.quickReplyList()`.
A lista antiga fica na tela até a nova chegar. Digitar dentro da mesma lista aberta não refaz a chamada.

- [ ] **Step 1: teste que falha:** `reabrir a lista busca de novo`. Abrir, fechar e abrir de novo: 2 chamadas. Digitar mais
  letras com a lista aberta: continua 1 chamada.
- [ ] **Step 2:** `node --test tests/js/composer-quick-replies.test.mjs`; FAIL.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** `node --test tests/js`; PASS.
- [ ] **Step 5:** commit `fix: lista do / traz respostas rápidas novas`.

### Task 8: menu da bolha — texto da edição, foco e posição

**Files:**
- Modify: `resources/js/conversation-context-menu.js` (`saveEdit` :321, devolução de foco após reagir, escolher item e salvar)
- Modify: `resources/js/menu-placement.js:11-21`
- Test: `tests/js/conversation-context-menu.test.mjs`, `tests/js/menu-placement.test.mjs`

**Interfaces:**
- `saveEdit`: se a bolha deixou de ser editável, a edição fica aberta com o texto e mostra o aviso
  `O prazo de 15 minutos para editar acabou. Copie o texto se quiser enviá-lo de novo.`
- Foco: depois de reagir, escolher item do menu ou salvar, o foco vai para a bolha (o elemento com o `data-message-id` e
  `tabindex`), nunca para um botão escondido.
- `placeMenu`: com `menuWidth` maior que a tela, `left` fica em `margin`. O resultado sempre cumpre
  `left >= margin && left + menuWidth <= viewportWidth - margin` quando cabe. A chamada em `openActions` mede a largura
  depois de `shown(menu)` e de um `requestAnimationFrame`.

- [ ] **Step 1: testes que falham**
  - `saveEdit fora do prazo mantém o texto e avisa`.
  - `foco volta para a bolha depois de reagir`, `... depois de escolher item`, `... depois de salvar`.
  - `placeMenu nunca sai da tela`: casos com o botão a 1 px da borda direita, `viewportWidth` 1280, `menuWidth` 209.
- [ ] **Step 2:** `node --test tests/js/conversation-context-menu.test.mjs tests/js/menu-placement.test.mjs`; FAIL.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** `node --test tests/js`; PASS.
- [ ] **Step 5:** commit `fix: menu da bolha não perde o texto, devolve o foco e não sai da tela`.

### Task 9: um seletor de densidade só

**Files:**
- Modify: `resources/views/layouts/app/sidebar.blade.php:48,96`
- Modify: `resources/views/components/desktop-user-menu.blade.php` (se o `hidden lg:block` estiver nele)
- Test: `tests/Feature/Layout/*` (teste do layout)

**Interfaces:** o cabeçalho de celular (`<flux:header class="lg:hidden">`) deixa de montar `<livewire:account.queue-density />`.
O menu de usuário do menu lateral passa a aparecer também na gaveta abaixo de `lg` (hoje é `hidden lg:block`), para o
celular continuar com o seletor.

- [ ] **Step 1: teste que falha:** `test_layout_monta_um_seletor_de_densidade_so`. GET `/inbox`: o HTML tem exatamente uma
  ocorrência de `data-test="queue-density"`.
- [ ] **Step 2:** rodar; FAIL.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** rodar `tests/Feature/Layout --parallel`; PASS. No navegador a 390x844: abrir a gaveta, o seletor está lá
  e muda a densidade da Fila.
- [ ] **Step 5:** commit `fix: um seletor de densidade da Fila só`.

### Task 10: medir "Undefined variable" e cliques rápidos (controlador + conferente-visual)

Sem implementador. Servidor local com Reverb, como em `servidor-local-banco-proprio`.

- [ ] **Step 1: "Undefined variable".** CPU 6x; trocar de conversa e disparar `TicketUpdated` do ticket que se deixa aos 300 ms
  (`php artisan tinker --execute=...`), 5 vezes. Contar os "Undefined variable" no console.
- [ ] **Step 2: cliques rápidos.** Alternar o menu entre duas bolhas o mais rápido possível, 10 vezes; o menu abre sempre na
  bolha clicada e com `aria-expanded` certo.
- [ ] **Step 3:** registrar no ledger. O que ainda acontecer vira tarefa nova neste plano (11a, 11b), com RED reproduzindo,
  antes da Task 11.

### Task 11a: resposta não se aplica a componente já removido (achado da Task 10)

Medição da Task 10 (06/12, Reverb local): trocar de conversa A→B com um refresh de A em voo dá 13 "Alpine Expression
Error: Undefined variable" + 13 `Uncaught Error` (tag-picker e menu "Copiar"), reproduzido 5/5 segurando a resposta (fetch
retido): a raiz do `inbox.transcript`/`inbox.ticket-tags` de A já saiu do documento quando a resposta chega, e o
`morph2` (`vendor/livewire/livewire/dist/livewire.esm.js:16496-16506`, `16260-16276`) não confere `isConnected`. Não há
veto público do morph; o único ponto com veto é o gancho `morph.updating` (`skip()`, `livewire.esm.js:16354`). Dispatches
e redirect rodam em `onMorphed` e não dependem do morph.

**Files:**
- Create: `resources/js/skip-detached-morph.js` (registrado onde os outros `Livewire.hook` já ficam)
- Test: `tests/js/skip-detached-morph.test.mjs`

**Interfaces:** `Livewire.hook('morph.updating', ...)`: quando o elemento é a raiz do componente (`el === component.el`) e
`!el.isConnected`, chama `skip()`. Componente conectado: nada muda.

- [ ] **Step 1: teste que falha:** raiz desconectada → `skip` chamado; raiz conectada ou elemento filho → `skip` não chamado.
- [ ] **Step 2:** implementar e registrar; `node --test tests/js`; `npm run build`.
- [ ] **Step 3 (controlador + conferente-visual):** a reprodução retida da Task 10 vai de 5/5 para 0/5; o controle sem troca
  continua atualizando a conversa; Encerrar e Transferir no ambiente local continuam (dispatch/redirect).
- [ ] **Step 4:** a linha "Trocar de conversa enquanto chega `ticket.updated`..." sai de `menores-pendentes.md`; commit
  `fix: resposta do Livewire não se aplica a componente que já saiu da tela`.

### Task 11b: baratos do celular (achados da conferência da Task 11, 06/12)

Conferência em 390x844 e 360x800: Contatos mostra só a coluna Contato (a tabela tem `min-w-[52rem]` e rola por dentro; o
"Conversar" fica fora da tela) e a página tem 48 px de margem à esquerda contra 16 px na Fila; no Histórico a segunda linha
do item (`protocolo · setor`, `history/index.blade.php:91`) trunca o setor e o chip de status some em alguns itens. Só CSS ou
poucas linhas (spec, "Celular").

**Files:**
- Modify: `resources/views/livewire/contacts/index.blade.php` (seção `p-6`, `flux:table` `min-w-[52rem]`, colunas Telefone e
  Etiquetas)
- Modify: `resources/views/livewire/history/index.blade.php` (segunda linha do item, ~:91)
- Test: o teste de view existente de Contatos e do Histórico

- [ ] **Step 1: teste que falha:** abaixo de `sm`, Telefone e Etiquetas saem da tabela (`hidden sm:table-cell` nas colunas e
  células) e a tabela perde a largura mínima (`sm:min-w-[52rem]`); o telefone continua visível no celular dentro da célula
  Contato (`sm:hidden`). Margem da seção `p-4 sm:p-6`.
- [ ] **Step 2:** Histórico: a segunda linha quebra em vez de cortar o setor (`flex-wrap`/`min-w-0`) e o chip de status fica
  visível.
- [ ] **Step 3:** `npm run build`; testes das duas telas; controlador confere 390x844 e 360x800 (Contatos sem rolagem
  interna, "Conversar" à vista) e 1280x720 (tabela igual a antes).
- [ ] **Step 4:** commit `fix: Contatos e Histórico cabem no celular`.

Ficam para o dono (lista no relato final): placeholder da busca cortado em Contatos/Histórico; cabeçalho da conversa com
~250 px no celular (Encerrar na 3ª linha).

### Task 11: fechamento

- [ ] **Step 1:** em `menores-pendentes.md` não sobra linha das seções "Segunda leva", "Parte 1" e "status do canal"; as
  seções vazias saem.
- [ ] **Step 2:** conferência visual (conferente-visual) em 1280x720, 1920x1080, 2560x1440, 390x844 e 360x800: Fila,
  conversa, "Ver anteriores", menu da bolha, Nova conversa, Ctrl+K, Histórico e Contatos, mais console e CSP. O que achar no
  celular que for CSS ou poucas linhas vira tarefa nesta leva; o resto vai numa lista para o dono.
- [ ] **Step 3:** portão 6 (`revisor-final`) e portão 7, como no `CLAUDE.md`.
