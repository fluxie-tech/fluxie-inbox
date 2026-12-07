# Navegador leve, 2ª leva, parte 4: Fila enxuta — plano de execução

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** a Fila (`App\Livewire\Inbox\Queue`) redesenha uma vez só por mensagem do cliente e pula os eventos que não mudam nada
para o usuário. O cartão fica mais leve (avatar próprio, classes no CSS) e a presença do cliente é lida só na carga da página. No
fim, a medição local volta ao dono, que decide entre as abordagens B, C e D.

**Architecture:**
- A `Queue` guarda em `#[Locked]` o que desenhou da última vez: os ids dos cartões, os ids com não lidas e os tickets cuja mensagem
  do cliente acabou de chegar.
- Com isso, cada ouvinte decide no servidor se redesenha, e o gancho `RenderIfAnyCallRenders` continua valendo quando vários eventos
  caem na mesma requisição.
- O avatar do cartão vira um `span` com classe nomeada e as classes fixas do cartão vão para `app.css`.
- O digest (Tarefa 7) só entra se a medida da Tarefa 6 mostrar ≥ 20% de redesenhos poupados.

**Tech Stack:** Laravel 13, Livewire 4.4.10 (build CSP), Alpine CSP, Flux 2, Reverb + laravel-echo, PostgreSQL 18, Redis 8, Tailwind 4.

**Spec:** `docs/superpowers/specs/2026-12-06-navegador-leve-2-design.md`, seções "Parte 4: Fila enxuta", "Abordagens consideradas" (Fila) e
"Como medir".

**Branch:** `perf/navegador-leve-2-fila`. Sai da `main` depois do #200 (era: de `perf/navegador-leve-2-paginas`, ou de `perf/navegador-leve-2-bolha` se a parte 3 fosse pulada
pelo spike). Pilha 1a → 1b → 2 → 3 → 4. As âncoras são por símbolo e arquivo; números de linha são só orientação.

**Ledger:** `.superpowers/sdd/2026-12-06-navegador-leve-2-parte-4-fila/progress.md`.

> **Correções do pré-voo (07/12, controlador).** Valem sobre o texto abaixo. Detalhes em
> `.superpowers/sdd/navegador-leve-2/preflight-parte-4.md`.
> - **Branch:** sai da `main` depois do #200 (90bfee3d), que já tem as partes 1a a 3.
> - **Marcadores de morph seguem LIGADOS** (`config/livewire.php` `inject_morph_markers => true`). A Tarefa 7 da parte 2 foi segurada
>   para uma fatia própria. Onde o plano diz "desligados desde a parte 2" (seções "O que esta parte usa", Global Constraints e Task 0):
>   - o `wire:key` em elemento com estado novo continua bom, mas não é obrigatório;
>   - na Tarefa 5, um `@if` de bloco ainda gera um par de comentários de morph. Converta para ternário ou `@class` só o `@if ($closedCard)`
>     dos atributos da raiz do cartão. Os `@if` de bloco ao lado de elemento com estado ficam como estão.
> - **Visto de entrada:** quem grava é `Transcript::messageCreated` → `handleEvent`, que chama `markSeenByAgent` só com a aba visível. A
>   página viva ouve o Echo sozinha e não grava o visto. O `refreshForEvent` agora só trata `message.status` e `ticket.updated`.
> - **Linhas do `InboxMotionTest`:** os testes estão em `:97`, `:104` e `:203`.
> - **Postgres de teste na porta 5432**, como no `phpunit.xml`. Não use a 5433.
> - **Co-autor dos commits do implementador:** `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>`.
> - **Decisões do dono** (Tarefa 2B; B, C ou D no relatório): nesta leva vão ao advisor e ficam em
>   `.superpowers/sdd/navegador-leve-2/decisoes-advisor.md`.

> **Decisão pendente do dono (não trava as Tarefas 1 a 5):** o cartão da conversa aberta pelo responsável pode nascer sempre com zero
> não lidas?
> - Sem isso, uma mensagem do cliente com a conversa aberta redesenha a Fila **uma vez** quando o visto é gravado antes de a Fila ler
>   (ordem A da Tarefa 2) e **duas** quando é gravado depois (ordem B). A ordem é uma corrida entre dois pedidos (o `Transcript`
>   grava o visto, a `Queue` lê), então pode variar de uma mensagem para outra. Só a medição no navegador responde.
> - Com isso, a ordem B também fica em uma, mas o cartão aberto deixa de mostrar o selo mesmo com a aba em segundo plano, quando o
>   visto ainda não foi gravado.
> - Logo depois da Tarefa 2, o controlador faz a contagem rápida do Step 7 dela no navegador. Todas as mensagens com 1 morph: a
>   Tarefa 2B fica fora sem perguntar. Qualquer mensagem com 2: pergunta ao dono, com a distribuição medida, e grava a resposta no
>   ledger. Sim: roda a Tarefa 2B. Não: a distribuição vai ao relatório.

## O que esta parte usa das anteriores (por símbolo)

- Parte 1a:
  - `App\Events\TicketSeen` (`ticket.seen`, só no canal `inbox`, payload `{ticket_id, message_id: null, type}`);
  - `MarkTicketSeenByAgent::__invoke(Ticket, User, bool $announce = true)`;
  - `OutgoingMessages::record` marca o visto com `announce: false` antes do `MessageCreated`;
  - o `#[On('echo-private:inbox,.ticket.seen')]` em `Queue::refresh`;
  - `TicketUpdated::broadcastWith()` com `contact_id`;
  - `x-avatar` com `x-data` só quando há `$src`;
  - `PREVIEW_SQL` com `left(body, 200)` e `ClientPresence::states` com `Cache::many`;
  - o teste `InboxQueueComponentTest::test_visto_e_mensagem_nova_redesenham_a_fila`.
- Parte 2: `inject_morph_markers => false` em `config/livewire.php`. Sem marcadores, um `@if` não gera comentário de morph; o item 5 da
  spec rende só bytes de classe.
- Parte 3 (se não foi pulada): o casco `Transcript` continua gravando o visto em `message.created` de entrada com a aba visível
  (`refreshForEvent` → `markSeenByAgent`). Se foi pulada, é o `Transcript` de hoje, com o mesmo comportamento.
- Sempre: `App\Livewire\Hooks\RenderIfAnyCallRenders`. Numa requisição com várias chamadas, ele só pula o render se todas votaram
  `skipRender`.

## Global Constraints

- Livewire nativo, lendo o vendor instalado (v4.4.10). Nada de React nem de renderizador JS paralelo. Sem atalho de teclado novo; o
  acesso por Tab continua.
- Não esconder conversa da Fila: todas as abertas continuam visíveis. Nada de componente por cartão nem "Mostrar mais": isso é das
  abordagens B e C, decisão do dono depois da medição.
- Perder nada do que a 1ª leva protegeu: presença ("digitando…" no cartão), tempo real, animação do cartão que sobe, destaque do
  cartão aberto (`aria-current` pela store `openTicket`), não lidas, SLA, etiquetas, densidade Compacto/Confortável.
- Uma atualização não pode trocar cartões de lugar nem misturar estado entre eles. Os marcadores de morph estão desligados desde a
  parte 2, então todo elemento com estado novo leva `wire:key`.
- Estado de servidor que decide pular render é sempre `#[Locked]`. Payload de evento vindo do navegador só serve como seletor:
  `ticket_id` passa por `filter_var(..., FILTER_VALIDATE_INT)`.
- Sem payload (ou sem `ticket_id`), o ouvinte redesenha, como hoje. A exceção é o `ticket.seen`: ele só zera o selo de um cartão,
  então sem `ticket_id` válido não há o que zerar e ele pula.
- `refresh()` continua sem parâmetros, porque `contact-saved` e `queue-density-changed` mandam parâmetros nomeados.
- O avatar próprio vale **só no cartão da Fila** (aberto e encerrado). As outras 17 telas seguem com `x-avatar`; é exceção consciente à
  regra "Flux antes de componente próprio".
- O digest entra **só** se a Tarefa 6 medir ≥ 20% de redesenhos poupados.
- Testes no Postgres de teste do `CLAUDE.md` (`DB_PORT=5433` nesta máquina). Recorte dos afetados:
  `git status --porcelain | cut -c4- | codegraph affected --stdin -d 2 --quiet | xargs -r php artisan test`. Mudança só em Blade:
  rodar os testes do componente (`InboxQueueCardTest`, `InboxQueueComponentTest`).
- Commits em português com prefixo e a linha final `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Arquivos em LF. Sem
  `@SuppressWarnings` novo.
- O `DESIGN.md` muda no mesmo commit do comportamento que descreve: o parágrafo "A Fila redesenha em …" (seção da Fila e conversa) e
  "Card da fila (signature)".
- Implementadores um por vez; o modelo vem no cabeçalho de cada tarefa.

## Definições (usadas por todas as tarefas)

- **Filtro ativo:** `$tab !== 'todos' || $tagId !== null || trim($search) !== ''`.
- **Visível agora:** `Ticket::query()->open()->visibleTo($user)->whereKey($id)->exists()`. O `open()` é obrigatório: o `visibleTo` do
  admin e do supervisor não põe condição, e sem ele um encerrado passaria por visível.
- **Fora da Fila:** `ignores(int $id)` é verdadeiro quando **todas** valem:
  - a aba não é `encerrados`;
  - não há filtro ativo;
  - `$id` não está em `$drawnIds`;
  - o ticket não está visível agora.

  Com filtro ativo, nunca pula: um ticket visível mas fora do filtro (aba `meus`, etiqueta, busca) ainda muda os contadores das abas.
- **Estado `#[Locked]` novo da `Queue`** (todos `list<int>`, gravados no fim de `render()`):
  - `$drawnIds`: ids dos cartões de `pending`, `waiting` e `active`. Na aba `encerrados`, `[]`. São ~1 KB no snapshot com 205 cartões.
  - `$unreadIds`: dos `$drawnIds`, os que foram desenhados com `unread > 0`.
  - `$arriving`: tickets cuja mensagem do cliente chegou e cujo `ticket.updated` ainda não veio. No máximo 10 (`array_slice(..., -10)`).

## Review Focus

1. Ticket transferido para outro setor, ou encerrado por outra pessoa, some da Fila do atendente no evento seguinte. Ele não está mais
   visível, mas estava desenhado. Teste na Tarefa 1.
2. Com a aba `meus`, uma etiqueta ou uma busca ativa, um ticket de fora do filtro que muda de estado ainda atualiza os contadores
   "Aguardando N" e "Meus N". Teste na Tarefa 1.
3. A animação do cartão que sobe pertence ao ticket da mensagem: um `ticket.updated` de outro ticket não a consome, e ela não volta num
   redesenho depois (aba, busca, `refresh`). Teste na Tarefa 2.
4. Avatar com foto que falha ao carregar (URL vencida, 404) mostra as iniciais. Contato que ganha ou perde foto entre dois redesenhos não
   herda o Alpine do outro estado. Testes na Tarefa 4; foto quebrada conferida no navegador na Tarefa 9.
5. Redesenho pelo Livewire não apaga o "digitando…" de quem já estava digitando. A raiz da Fila mantém `data-client-presence` (vazio)
   para o `queuePresence.init()` não quebrar. Teste na Tarefa 3.

---

### Task 0: pré-voo (controlador, só leitura)

O plano foi escrito antes das partes 1a, 1b, 2 e 3 existirem. Antes de despachar a Tarefa 1, o controlador confere o plano contra o branch
de saída e anota no ledger só o que divergir. Nenhum arquivo é editado.

- [ ] Símbolos: `Queue::{refresh, messageArrived, reveal, render, user, openTicketIdForContact}`, `RefreshesOnContactUpdate::contactUpdated`,
  `TicketQueueQuery::{queue, open, counts}`, `ClientPresence::states`, `TicketSeen`, `MarkTicketSeenByAgent::__invoke` com `$announce`,
  `MessageCreated::broadcastWith` com `direction`, `AnnounceInbound::announce` (despacha `MessageCreated` e depois `TicketUpdated`),
  `RenderIfAnyCallRenders`.
- [ ] O que as partes anteriores deixaram:
  - o `#[On('echo-private:inbox,.ticket.seen')]` está em `Queue::refresh`;
  - `config/livewire.php` com `inject_morph_markers => false`; se ainda for `true`, anotar e manter o item 5 assim mesmo;
  - `x-avatar` com `x-data` só com foto;
  - onde o visto de mensagem de entrada é gravado (casco da parte 3 ou `Transcript` de hoje).
- [ ] Testes citados existem com estes nomes:
  - `InboxMotionTest::test_a_mensagem_que_chega_anima_a_fila` e `::test_a_mensagem_que_chega_com_ticket_aberto_anima_a_fila`;
  - `::test_abrir_ticket_trocar_aba_e_buscar_nao_animam`;
  - `InboxQueueComponentTest::test_visto_e_mensagem_nova_redesenham_a_fila` e `::test_raiz_da_fila_semeia_presenca_com_ttl`;
  - os 5 xpaths `//*[@data-flux-avatar]` e os asserts `py-2`/`py-3` de `InboxQueueCardTest`;
  - `ContactPhotoViewTest::test_fila_e_cabecalho_do_ticket_mostram_a_foto_do_contato_pela_rota_propria` e
    `::test_contato_sem_foto_fica_com_monograma`.
- [ ] Dispatches na `Queue` com `ticket_id`: `grep -rln "Queue::class" tests` (21 arquivos hoje) e, neles,
  `grep -n "dispatch('echo-private:inbox,.ticket\.\(updated\|seen\)'\|message.created" `. Anotar os que despacham `ticket.seen` para card
  sem não lidas, ou `ticket.updated` de ticket fora da lista: esses passam a pular render e entram na Tarefa 1 ou 2 como teste que
  muda.
- [ ] Ordem no navegador: em `vendor/livewire/livewire/dist/livewire.esm.js`, ler como dois eventos de websocket que caem na mesma janela
  viram uma requisição: se os commits de componentes diferentes saem na ordem em que foram enfileirados e se o servidor os processa
  nessa ordem. Anotar se a `Queue` (que ouve `message.created` e `ticket.updated`) tende a ser processada antes do `Transcript` que grava
  o visto: essa é a ordem B da Tarefa 2. Se a leitura não fechar, fica para a contagem de POSTs da Tarefa 9.
- [ ] `docker ps`: `pg-test` de pé; nenhum servidor local usando o `fluxie_test`.

---

### Task 1: a Fila sabe o que desenhou (eventos de ticket fora da lista e visto sem selo)

Modelo: `implementador`, sonnet, medium.

**Files:**
- Modify: `app/Livewire/Inbox/Queue.php`
- Modify: `DESIGN.md` (parágrafo "A Fila redesenha em …")
- Test: `tests/Feature/Livewire/QueueRenderCountTest.php` (novo), `tests/Feature/Livewire/InboxQueueComponentTest.php`

**Interfaces:**
- Consumes: `TicketQueueQuery::queue(...)` (chaves `pending`, `waiting`, `active`; cada `Ticket` com o atributo `unread`); o escopo
  `Ticket::open()->visibleTo($user)`.
- Produces (na `Queue`):
  - `#[Locked] public array $drawnIds = []` e `#[Locked] public array $unreadIds = []` (ver Definições);
  - `public function ticketUpdated(array $payload = []): void` com `#[On('echo-private:inbox,.ticket.updated')]`, que sai de cima de
    `refresh()`;
  - `public function seen(array $payload = []): void` com `#[On('echo-private:inbox,.ticket.seen')]`, que também sai de cima de
    `refresh()`;
  - `private function ticketFrom(array $payload): ?int`, que devolve o `ticket_id` validado ou `null`;
  - `private function ignores(int $id): bool` (ver Definições).
  - `refresh(): void {}` continua com `channel.status`, `contact-saved`, `realtime-reconnected`, `tags-changed` e `queue-density-changed`.

- [ ] **Step 1: testes que falham.** Em `QueueRenderCountTest` (novo):
  - setUp: `Queue::fake()` (o facade de fila), um `ATENDENTE` `me` num setor, um canal conectado. O componente é importado como
    `use App\Livewire\Inbox\Queue as QueueComponent;`, como no `InboxMotionTest`, porque `Queue` é o facade;
  - helpers: `rendered(Testable $t): bool` (`array_key_exists('html', $t->effects)`) e
    `ticket(array $attrs = []): Ticket` (padrão `AGUARDANDO` no setor de `me`).

  Testes:
  - `test_ticket_fora_da_lista_e_invisivel_nao_redesenha`: um ticket `AGUARDANDO` de outro setor. `ticket.updated` com o `ticket_id`
    dele → `assertFalse(rendered)`.
  - `test_ticket_desenhado_que_deixa_de_ser_visivel_redesenha_e_sai`: um ticket desenhado vai para outro setor
    (`update(['sector_id' => $outro])`) → `ticket.updated` → `assertTrue(rendered)` e `assertDontSee` o nome do contato. O próximo
    `ticket.updated` dele não redesenha.
  - `test_ticket_novo_visivel_redesenha`: a Fila montada, um ticket novo do setor criado depois → `ticket.updated` → `rendered` e o nome
    do contato aparece.
  - `test_com_filtro_ativo_nunca_pula`: três montagens (`tab => 'meus'`, `tagId` de uma etiqueta existente, `search => 'zzz'`). Um ticket
    invisível → `ticket.updated` → `rendered` nas três.
  - `test_aba_encerrados_nunca_pula`: `tab => 'encerrados'`, ticket invisível → `rendered`.
  - `test_admin_pula_encerrado_que_nao_desenhou`: `ADMIN`, ticket `ENCERRADO` → `ticket.updated` → `assertFalse(rendered)`. Ticket
    aberto qualquer → `rendered`.
  - `test_ticket_updated_sem_payload_redesenha`: `dispatch('echo-private:inbox,.ticket.updated')` → `rendered`.
  - `test_ticket_updated_com_id_invalido_redesenha`: `['ticket_id' => 'abc']` → `rendered` (o `filter_var` dá `false`, tratado como
    sem payload).
  - `test_ticket_updated_com_id_em_texto_vale_como_inteiro`: o ticket invisível do primeiro teste, com `['ticket_id' => (string) $id]`
    → `assertFalse(rendered)`.
  - `test_visto_sem_ticket_id_nao_redesenha`: `dispatch('echo-private:inbox,.ticket.seen')` e `['ticket_id' => 'abc']` →
    `assertFalse(rendered)` nos dois.
  - `test_visto_de_card_sem_nao_lidas_nao_redesenha`: um ticket desenhado com `unread = 0` → `ticket.seen` → `assertFalse(rendered)`.
  - `test_visto_de_card_com_nao_lidas_redesenha_e_zera`: um ticket com 2 mensagens `IN` e `assigned_user_id = me`. A Fila mostra
    `data-testid="card-unread"`. Depois `MarkTicketSeenByAgent` para `me` e `ticket.seen` → `rendered` e `assertDontSeeHtml('card-unread')`.
    Um segundo `ticket.seen` → `assertFalse(rendered)`.
  - `test_visto_e_ticket_updated_na_mesma_requisicao_redesenha`: card sem não lidas. Os dois numa requisição só, pelo mesmo caminho do
    `RenderIfAnyCallRendersTest` (ler esse teste para o formato) → `rendered`.

  Em `InboxQueueComponentTest::test_visto_e_mensagem_nova_redesenham_a_fila`, o `ticket.seen` passa a ser de um ticket com 1 mensagem
  `IN` (não lida) e `assigned_user_id` nulo, para continuar redesenhando. A mensagem é criada **antes** de `$this->queue()` montar,
  porque `$unreadIds` é gravado no render da montagem. A parte do `message.created` `out` fica como está.
- [ ] **Step 2:** `php artisan test tests/Feature/Livewire/QueueRenderCountTest.php`. Esperado: FAIL nos testes de "não redesenha"
  (hoje tudo redesenha) e PASS nos de "redesenha".
- [ ] **Step 3: implementar** em `Queue.php` as assinaturas do Interfaces.
  - `ticketUpdated`: `$id = $this->ticketFrom($payload)`; `if ($id !== null && $this->ignores($id)) $this->skipRender();`.
  - `seen`: pula quando não há `$id` válido ou quando `$id` não está em `$unreadIds`. Visto só zera selo; sem selo desenhado, nada
    muda.
  - `render()`: o retorno de `TicketQueueQuery::queue` passa a ficar numa variável local `$data` antes do `view(...)` (a Tarefa 2B e a 7
    usam esse nome). Depois disso, grava `$drawnIds` e `$unreadIds` a partir de `pending`, `waiting` e `active` (na aba `encerrados`, os
    dois vazios), com `modelKeys()` e o atributo `unread`.
  - O comentário de `refresh()` e o docblock da classe dizem quem ouve o quê.
- [ ] **Step 4:** a Step 2 de novo → PASS; depois os afetados:
  `git status --porcelain | cut -c4- | codegraph affected --stdin -d 2 --quiet | xargs -r php artisan test`. Teste antigo que quebrar
  por despachar `ticket.seen`/`ticket.updated` de card fora da lista (lista do pré-voo) é ajustado para um ticket desenhado com não
  lidas. Nenhum outro teste é afrouxado.
- [ ] **Step 5:** `DESIGN.md`, parágrafo "A Fila redesenha em …":
  - `ticket.updated` de ticket que ela desenhou, que o usuário vê, ou de qualquer um com filtro ativo ou na aba Encerrados;
  - `ticket.seen` só de cartão desenhado com não lidas.
- [ ] **Step 6:** commit `perf: Fila pula ticket.updated de ticket que não desenhou nem vê e visto de cartão sem selo`.

---

### Task 2: um redesenho por mensagem do cliente

Modelo: `implementador`, sonnet, medium.

**Files:**
- Modify: `app/Livewire/Inbox/Queue.php` (`messageArrived`, `ticketUpdated`)
- Modify: `DESIGN.md` (mesmo parágrafo)
- Test: `tests/Feature/Livewire/QueueRenderCountTest.php`, `tests/Feature/Livewire/InboxMotionTest.php`

**Interfaces:**
- Consumes: `ticketFrom`, `ignores`, `$drawnIds` e `$unreadIds` da Tarefa 1; `MarkTicketSeenByAgent`; `OutgoingMessages::create`;
  `OutboundStatus::sent`.
- Produces: `#[Locked] public array $arriving = []` (ver Definições). A Tarefa 6 conta renders com estes nomes.

- [ ] **Step 1: testes que falham** em `QueueRenderCountTest`:
  - helpers:
    - `animated(Testable $t): bool` = `! (($t->effects['transition']['skip'] ?? false) === true)`;
    - `created(int $ticketId, int $messageId, ?string $direction)`, que despacha `echo-private:inbox,.message.created` com
      `['ticket_id' => …, 'message_id' => …, 'type' => 'message.created', 'direction' => …]`;
    - `inbound(Ticket $t): Message` (`Message::factory()->for($t)` com `direction IN`, `sent_at now()`).
  - Cenário de base: ticket `T` `EM_ATENDIMENTO` com `assigned_user_id = me`, Fila montada com `openTicketId = T`, e outro ticket `U`
    visível. Cada teste conta os renders da sequência numa variável `$renders`.
  - `test_mensagem_do_cliente_com_visto_antes_da_leitura_redesenha_uma_vez` (**ordem A**):
    1. `inbound(T)`; `created(T, m, 'in')` → não redesenha.
    2. `MarkTicketSeenByAgent(T, me)`; `ticket.updated(T)` → redesenha e anima.
    3. `ticket.seen(T)` → não redesenha.

    `assertSame(1, $renders)`.
  - `test_mensagem_do_cliente_com_visto_depois_da_leitura_redesenha_duas_vezes` (**ordem B**, o caso que a decisão do dono resolve):
    1. `inbound(T)`; `created(T, m, 'in')` → não redesenha;
    2. `ticket.updated(T)` → redesenha, com `card-unread`;
    3. `MarkTicketSeenByAgent(T, me)`; `ticket.seen(T)` → redesenha.

    `assertSame(2, $renders)`. Comentário no teste: "a Tarefa 2B, se o dono aprovar, faz este número cair para 1".
  - `test_mensagem_do_cliente_em_outro_ticket_redesenha_uma_vez_e_anima`: `created(U, m, 'in')` (sem render) → `ticket.updated(U)` →
    render animado. `assertSame(1, $renders)`.
  - `test_envio_pelo_painel_redesenha_na_hora_e_no_sent`: `OutgoingMessages::create(T, me, 'ok')`, depois `created(T, m, 'out')` →
    render animado. Depois `OutboundStatus::sent($m, T, ['id' => 'x'])` (o que o `SendTicketMessage::deliver` chama após a resposta
    do WAHA) e `ticket.updated(T)` → render sem animação. `assertSame(2, $renders)`.
  - `test_message_created_sem_payload_redesenha_e_anima`: `dispatch('echo-private:inbox,.message.created')` → render animado.
  - `test_a_animacao_e_do_ticket_da_mensagem` (Review Focus 3):
    1. `created(U, m, 'in')`;
    2. `ticket.updated(T)` → render **sem** animação;
    3. `ticket.updated(U)` → render animado;
    4. `call('refresh')` → render sem animação.
  - `test_mensagem_de_ticket_invisivel_nao_marca_animacao`: `created(X, m, 'in')`, com `X` invisível e fora da lista → não redesenha e
    `assertSame([], $t->get('arriving'))`.

  Em `InboxMotionTest`:
  - `test_a_mensagem_que_chega_anima_a_fila` (:88) e `test_a_mensagem_que_chega_com_ticket_aberto_anima_a_fila` (:191) passam ao fluxo
    real. O `message.created` com `direction 'in'` e o `ticket_id` do ticket não redesenha (`assertArrayNotHasKey('html', ...)`). O
    `ticket.updated` seguinte anima (`assertFalse($this->pulou(...))`).
  - `test_abrir_ticket_trocar_aba_e_buscar_nao_animam` fica igual.
- [ ] **Step 2:** `php artisan test tests/Feature/Livewire/QueueRenderCountTest.php tests/Feature/Livewire/InboxMotionTest.php`.
  Esperado: FAIL nos de mensagem de entrada (hoje `message.created` sempre redesenha).
- [ ] **Step 3: implementar.**
  - `messageArrived(array $payload = [])`, nesta ordem:
    1. `$id = ticketFrom`;
    2. com `$id` e `ignores($id)`: `skipRender` e fim;
    3. com `$id` e `direction === 'in'`: acrescenta `$id` a `$arriving` (sem repetir, no máximo 10), `skipRender` e fim;
    4. senão: `$this->animate = true`. É a saída, ou um evento sem payload.
  - `ticketUpdated`: **antes** do teste de `ignores`, se `$id` está em `$arriving`, tira de lá e liga `$this->animate`. A marca é
    consumida mesmo quando o render é pulado.
  - O comentário de `messageArrived` explica:
    - a mensagem de entrada espera o `ticket.updated` que o `AnnounceInbound` sempre despacha em seguida;
    - a saída redesenha na hora, porque o `ticket.updated` do envio pelo painel (`OutboundStatus::sent`) só vem depois da resposta
      do WAHA, e não vem se o envio falhar ou ficar na caixa de saída;
    - efeito aceito: se o `ticket.updated` chegar antes do `message.created` (a fila `realtime` pode ter mais de um worker), o id
      fica em `$arriving` e o próximo `ticket.updated` daquele ticket anima sem mensagem nova. O limite de 10 contém o dano.
- [ ] **Step 4:** Step 2 de novo → PASS; afetados pelo `codegraph affected` → PASS.
- [ ] **Step 5:** `DESIGN.md`: o `message.created` de entrada não redesenha a Fila sozinho, e é o `ticket.updated` seguinte que
  redesenha e anima; o de saída redesenha e anima na hora, e o `ticket.updated` do `OutboundStatus::sent` redesenha de novo quando
  o WAHA responde. Nas notas da seção, a contagem por mensagem do cliente: uma com o visto gravado antes da leitura, duas se depois.
- [ ] **Step 6:** commit `perf: mensagem do cliente redesenha a Fila uma vez, pelo ticket.updated`.
- [ ] **Step 7 (controlador): qual ordem o navegador produz.**
  - Ambiente e injeção da mensagem como na Tarefa 9, logado como **atendente** responsável pelo ticket.
  - Com a conversa aberta, injetar pelo menos 5 mensagens do cliente, espaçadas, e contar os morphs `inbox.queue` de cada uma em
    `__medir.morphs`.
  - A ordem é uma corrida entre dois pedidos e pode vir misturada. Gravar a distribuição (ex.: 4×1, 1×2). Todas com 1: a Tarefa 2B
    fica fora. Qualquer uma com 2: a pergunta do topo vai ao dono, com a distribuição. Só a Tarefa 2B garante 1.
  - Gravar no ledger a distribuição e a leitura do `livewire.esm.js` do pré-voo (não fechou: `Queue` e `Transcript` mandam pedidos
    separados, e o `interceptAction` adia ação de componente com mensagem em voo).

---

### Tarefa 2B (só com o "sim" do dono): cartão aberto pelo responsável sem não lidas

Modelo: `implementador`, haiku, medium (a tarefa traz o código e toca 2 arquivos).

**Files:** Modify: `app/Livewire/Inbox/Queue.php` (`render`). Test: `tests/Feature/Livewire/QueueRenderCountTest.php`.

- [ ] **Step 1:** em `QueueRenderCountTest`:
  - `test_mensagem_do_cliente_com_visto_depois_da_leitura_redesenha_duas_vezes` passa a se chamar `..._redesenha_uma_vez` e espera
    `1`, com o `ticket.updated(T)` desenhando T sem `card-unread`.
  - Novo `test_supervisor_que_espia_ve_as_nao_lidas_do_responsavel`: `SUPERVISOR` com `openTicketId = T` (T de outro atendente, com
    2 mensagens `IN`) → `card-unread` aparece.
  - Rodar. Esperado: FAIL só no teste renomeado para `..._uma_vez`. O do supervisor já passa hoje e fica como guarda da condição do
    `assigned_user_id`.
- [ ] **Step 2:** em `render()`, logo depois de ler `$data` e antes de gravar `$unreadIds`. Se a Tarefa 7 já entrou, o trecho vai
  para a leitura compartilhada (a que `unchanged()` e `render()` usam), para o digest e o desenho verem o mesmo `unread`:

  ```php
  // O responsável (ou qualquer um, sem responsável) está com a conversa aberta: o visto zera o selo em instantes, e desenhá-lo
  // custaria um segundo redesenho no `ticket.seen`. Quem só espia vê o número real.
  $open = $this->openTicketId === null ? null : collect([$data['pending'], $data['waiting'], $data['active']])->flatten(1)->firstWhere('id', $this->openTicketId);
  if ($open !== null && in_array($open->assigned_user_id, [null, $user->id], true)) {
      $open->setAttribute('unread', 0);
  }
  ```
- [ ] **Step 3:** Step 1 de novo → PASS; afetados → PASS. `DESIGN.md`: o cartão da conversa aberta pelo responsável não mostra não
  lidas.
- [ ] **Step 4:** commit `perf: cartão aberto pelo responsável nasce sem selo de não lidas`.

---

### Task 3: presença do cliente só na carga da página

Modelo: `implementador`, sonnet, medium.

**Files:**
- Modify: `app/Services/Inbox/TicketQueueQuery.php` (`queue`, docblock)
- Modify: `app/Livewire/Inbox/Queue.php` (`render`)
- Test: `tests/Feature/Livewire/InboxQueueComponentTest.php`

**Interfaces:**
- Produces: `TicketQueueQuery::queue(User $user, string $tab, ?int $tagId, string $search, QueueSort $sort, bool $withPresence = true): array`.
  Com `false`, `clientPresence` é `[]` e `ClientPresence::states` não é chamado.
- `Queue::render` passa `withPresence: ! \Livewire\Livewire::isLivewireRequest()`, o mesmo teste que `queue.blade.php` já usa para
  `data-hide-below-lg`.

- [ ] **Step 1: teste que falha.** `InboxQueueComponentTest::test_redesenho_pelo_livewire_nao_le_a_presenca`:
  1. um ticket visível e `Cache::put('client-presence:'.$id, 'digitando', 60)`;
  2. a montagem mostra `digitando` em `data-client-presence`;
  3. `$this->mock(ClientPresence::class, fn ($m) => $m->shouldNotReceive('states'))`;
  4. `->call('refresh')` → `assertSeeHtml('data-client-presence="[]"')`.

  O `test_raiz_da_fila_semeia_presenca_com_ttl` continua (montagem).
- [ ] **Step 2:** `php artisan test --filter=test_redesenho_pelo_livewire_nao_le_a_presenca`. Esperado: FAIL (o mock recebe `states`).
- [ ] **Step 3:** implementar como no Interfaces. O Blade não muda: o atributo continua em todo render, porque
  `queuePresence.init()` (`resources/js/ticket-details.js`) faz `JSON.parse` dele quando o Alpine liga. Ele só é lido nesse momento,
  então `[]` num redesenho não apaga o estado da store.
- [ ] **Step 4:** Step 2 de novo → PASS; `InboxClientPresenceTest` e os afetados → PASS.
- [ ] **Step 5:** commit `perf: Fila lê a presença do cliente só na carga da página`.

---

### Task 4: avatar próprio no cartão

Modelo: `implementador`, sonnet, medium.

**Files:**
- Create: `app/Support/Initials.php`
- Create: `resources/views/livewire/inbox/queue-avatar.blade.php`
- Modify: `resources/views/livewire/inbox/queue-card.blade.php` (os dois `<x-avatar>`)
- Modify: `resources/css/app.css` (junto de `.queue-card`)
- Modify: `DESIGN.md` ("Card da fila (signature)")
- Test: `tests/Unit/InitialsTest.php` (novo), `tests/Feature/Livewire/InboxQueueCardTest.php`,
  `tests/Feature/Livewire/ContactPhotoViewTest.php`

**Interfaces:**
- Produces:
  - `App\Support\Initials::of(string $name): string`. É a regra do `flux:avatar`
    (`vendor/livewire/flux/stubs/resources/views/flux/avatar/index.blade.php`): partes por espaço, sem vazias. Duas ou mais dão
    `strtoupper` da 1ª letra de cada uma das duas primeiras; uma dá `strtoupper` da 1ª mais `strtolower` da 2ª; nome vazio dá `''`.
    Usar as mesmas funções do Flux, para o cabeçalho (`x-avatar`) e o cartão mostrarem as mesmas iniciais.
  - O partial `livewire.inbox.queue-avatar` recebe `$item` (o ticket) e desenha:

  ```blade
  @php($src = $item->contact->avatarUrl())
  <span data-testid="card-avatar" class="queue-avatar" wire:key="card-avatar-{{ $item->id }}-{{ $src ? 'f' : 'i' }}" aria-hidden="true" @if ($src) x-data="{ failed: false }" @endif>
      <span>{{ \App\Support\Initials::of($item->contact->label()) }}</span>
      @if ($src)<img src="{{ $src }}" alt="" loading="lazy" x-show="! failed" x-on:error="failed = true">@endif
  </span>
  ```

  A chave muda com a presença da foto: sem marcadores de morph, o elemento é trocado em vez de ganhar `x-data` depois de o Alpine já
  ter ligado. O `aria-hidden` repete o `decorative` de hoje.

- [ ] **Step 1: testes que falham.**
  - `InitialsTest`: `'Maria Souza'` → `'MS'`; `'  Ana   Paula  Lima '` → `'AP'`; `'maria'` → `'Ma'`; `''` e `'   '` → `''`;
    `'+55 16 99752-4950'` → `'+1'` (o rótulo de telefone, como o Flux faz).
  - `InboxQueueCardTest`:
    - os 5 xpaths `//*[@data-flux-avatar]` passam a `//*[@data-testid="card-avatar"]`. O `assertContains('[:where(&)]:text-base', ...)`
      vira `assertContains('queue-avatar', ...)`, e os `assertNotContains('size-7', ...)` ficam;
    - novo `test_card_nao_usa_o_avatar_do_flux`: nos cards aberto e encerrado não há `data-flux-avatar`, e há `card-avatar`;
    - novo `test_avatar_com_foto_tem_fallback_e_sem_foto_nao_liga_o_alpine`: com `avatar_url`, o `card-avatar` tem `x-data` e um `img`
      com `x-on:error`. Sem foto, não tem `x-data`, e o texto é `MS` para `Maria Souza`;
    - novo `test_chave_do_avatar_muda_com_a_foto` (Review Focus 4): o `wire:key` do `card-avatar` termina em `-f` com foto e em `-i`
      sem foto; o mesmo ticket troca de chave quando o `avatar_url` do contato é limpo e a Fila redesenha (`call('refresh')`).
  - `ContactPhotoViewTest::test_fila_e_cabecalho_do_ticket_mostram_a_foto_do_contato_pela_rota_propria`: a rota aparece ao menos uma vez
    no HTML da `Queue` e uma no do `Inbox`. O `data-size="lg"` passa a ser contado só no `Inbox` (`>= 1`), e a `Queue` tem `card-avatar`.
    O `test_contato_sem_foto_fica_com_monograma` (`assertSee('MS')`) fica.
- [ ] **Step 2:** `php artisan test tests/Unit/InitialsTest.php tests/Feature/Livewire/InboxQueueCardTest.php tests/Feature/Livewire/ContactPhotoViewTest.php`.
  Esperado: FAIL.
- [ ] **Step 3: implementar.**
  - `Initials::of` e o partial.
  - Em `queue-card.blade.php`, os dois `<x-avatar ... />` viram `@include('livewire.inbox.queue-avatar')`. O invólucro
    `relative shrink-0 self-center`, com o ícone do canal, fica.
  - CSS em `app.css`, ao lado de `.queue-card`, com as variáveis do `@theme` e o mesmo seletor de modo escuro que o arquivo já usa.
    Medidas do `flux:avatar` `lg` redondo de hoje:
    - `.queue-avatar`: `position: relative`; `display: grid`; `place-items: center`; `flex: none`; `width`/`height` `3rem`;
      `border-radius: 9999px`; `background: var(--color-accent-soft)`; `color: var(--color-ink-2)`; `font-size: 1rem`;
      `font-weight: 500`; `user-select: none`;
    - `::after`: anel interno de 1 px, `rgb(0 0 0 / .07)` no claro e `rgb(255 255 255 / .1)` no escuro;
    - `> img`: absoluto, `inset: 0`, `100%`, `object-fit: cover`, `border-radius: inherit`.
- [ ] **Step 4:** Step 2 de novo → PASS; afetados → PASS. O `codegraph affected` não vê Blade nem CSS: rodar também
  `tests/Unit/ViewConventionsTest.php`, `tests/Unit/AlpineCspSubsetTest.php` e `tests/Unit/ThemeTokensTest.php` (varrem as views e o
  CSS e passam a ver o partial novo) e `InboxQueueComponentTest`.
- [ ] **Step 5:** `DESIGN.md`, "Card da fila (signature)": o avatar do card é um `span` próprio (`.queue-avatar`, partial
  `queue-avatar`), no tamanho e nas cores do `flux:avatar` `lg`. É exceção consciente ao `x-avatar`, porque era 39% do custo do card.
  As outras telas seguem com `x-avatar`.
- [ ] **Step 6:** commit `perf: avatar próprio no cartão da Fila`.

---

### Task 5: menos classes no cartão

Modelo: `implementador`, sonnet, medium.

**Files:**
- Modify: `resources/views/livewire/inbox/queue-card.blade.php` (raiz do `<button>` e o tom da hora)
- Modify: `resources/css/app.css`
- Test: `tests/Feature/Livewire/InboxQueueCardTest.php`, `tests/Feature/Livewire/InboxQueueComponentTest.php`

**Interfaces:**
- Produces: a raiz do card com `class="queue-card"`, mais `queue-card--compact` no Compacto e nada mais. O tom neutro da hora com a
  classe `queue-time` no lugar de `text-ink-3 group-aria-[current=true]:text-ink-2`. Os tons `danger` e `warn` ficam como estão.

- [ ] **Step 1: testes que falham.** Em `InboxQueueCardTest`:
  - os `assertContains('py-2'|'py-3', classes(card))` viram `assertContains('queue-card--compact', ...)` no Compacto e
    `assertNotContains('queue-card--compact', ...)` no Confortável;
  - `test_cartao_selecionado_usa_muted`: sai o `assertContains('group', ...)` e o `assertContains('aria-[current=true]:bg-muted', ...)`;
    ficam o `assertNotContains('bg-muted', ...)` e o `x-bind:aria-current`;
  - `test_hora_do_card_selecionado_usa_ink_2_e_a_dos_outros_ink_3`: a hora de todo card tem `queue-time` e não tem `text-ink-3`,
    `text-ink-2` nem `group-aria-[current=true]:text-ink-2`;
  - novo `test_raiz_do_card_so_tem_as_classes_nomeadas`: as classes da raiz dos cards aberto e encerrado são exatamente `['queue-card']`
    (Confortável) e `['queue-card', 'queue-card--compact']` (Compacto);
  - novo `test_css_do_card_cobre_o_que_saiu_do_html`: `app.css` contém:
    - `.queue-card:hover` dentro de `@media (hover: hover)`;
    - `.queue-card[aria-current="true"]`, `.queue-card--compact` e `.queue-time`;
    - `scroll-margin-top` numa regra que exclui `[data-card="closed"]`.

  O `InboxQueueComponentTest::test_card_chama_o_pai_e_destaca_no_navegador` (`x-bind:aria-current`) fica igual: o atributo continua
  por card, para o leitor de tela; o que vai para o CSS são as classes repetidas.
- [ ] **Step 2:** `php artisan test tests/Feature/Livewire/InboxQueueCardTest.php`. Esperado: FAIL.
- [ ] **Step 3: implementar.**
  - As classes fixas da raiz vão para `.queue-card`, ao lado da regra de `content-visibility` que já existe:
    `flex w-full items-start gap-3 px-4 py-3 text-start aria-[current=true]:bg-muted`, e o `scroll-mt-9` vira
    `scroll-margin-top: calc(var(--spacing) * 9)` (2.25rem; só no aberto: `.queue-card:not([data-card="closed"])`). Em CSS puro,
    sem utilitário.
  - As regras `.queue-card { content-visibility: auto; contain-intrinsic-size: auto 84px; }` e
    `.queue-card--compact { contain-intrinsic-size: auto 64px; }` já existem e o
    `InboxQueueComponentTest::test_card_fora_da_tela_nao_e_desenhado` exige esse texto (inclusive `.queue-card--compact {`). O
    `padding-block` do Compacto entra nessa regra ou em outra depois dela, sem apagar o texto atual.
  - O `hover:bg-muted` vira `.queue-card:hover` dentro de `@media (hover: hover)`, como o Tailwind 4 gera (o build de hoje tem esse
    `@media`). Sem isso, o toque deixa o fundo grudado no celular.
  - O `group` sai: o único `group-*` do card é o da hora, que vira `.queue-time`. Nenhum dos componentes que o card desenha
    (`unread-badge`, `tag-chip`, `keep-open-lock`, `sla-alarm-muted`, `status-badge`) usa `group-*` (conferido com `grep -F "group-"`
    em 06/12). Se o pré-voo achar um, o `group` fica na raiz e o teste de "exatamente" o inclui.
  - O `py-2` vai para `.queue-card--compact`.
  - `.queue-card[aria-current="true"] .queue-time` pega `color: var(--color-ink-2)`, e `.queue-time` pega `ink-3`.
  - O bloco `@if ($closedCard) … @else … @endif` dos atributos da raiz vira atributos com ternário, quando sai mais curto.
  - Sem `@apply` de utilitário com variante. Cores pelas variáveis do `@theme`.
- [ ] **Step 4:** Step 2 de novo → PASS; `InboxQueueComponentTest`, `tests/Unit/ViewConventionsTest.php`,
  `tests/Unit/AlpineCspSubsetTest.php` e `tests/Unit/ThemeTokensTest.php` → PASS (mudança só em Blade e CSS dá zero afetados no
  `codegraph affected`); `npm run build` sem erro.
- [ ] **Step 5:** commit `perf: classes fixas do cartão da Fila no CSS`.

---

### Task 6: medida do digest (controlador)

O controlador faz esta tarefa, sem despachar implementador. O arquivo de medida **não é commitado** e é apagado no fim.

- [ ] **Step 1:** criar `tests/Feature/Livewire/QueueDigestMeasureTest.php`, com `RefreshDatabase` e `$this->freezeTime()`.
  - Montagem: `me` `ATENDENTE` de um setor (é o perfil da Tarefa 9; para admin a regra de ticket invisível não poupa nada), 30
    tickets abertos (20 `AGUARDANDO`, 10 `EM_ATENDIMENTO`) divididos entre o setor de `me` e outro; `me` responsável por `T` e `U`,
    ambos do setor dele. Fila montada com `openTicketId = T`.
  - A cada passo, a mudança no banco vem antes do despacho; despachos com o payload real dos eventos.
  - Sequência fixa:
    1. Mensagem do cliente em `T`: `inbound(T)`; `message.created(in)`; `MarkTicketSeenByAgent(T, me)`; `ticket.updated(T)`;
       `ticket.seen(T)`.
    2. Mensagem do cliente em `U`: `inbound(U)`; `message.created(in)`; `ticket.updated(U)`.
    3. Envio pelo painel em `T`: `$m = OutgoingMessages::create(T, me, 'ok')`; `message.created(out)`;
       `OutboundStatus::sent($m, T, ['id' => 'x'])` (a resposta do WAHA); `ticket.updated(T)`.
    4. Envio pelo celular em `U`: mensagem `OUT` em `U` e `U->recordOutbound(now())`; `message.created(out)`; `ticket.updated(U)`.
    5. Abrir `U`: `MarkTicketSeenByAgent(U, me)`; `ticket.seen(U)`.
    6. Nota em `T`: `TicketNote::factory()->for(T)`; `ticket.updated(T)`.
    7. Etiqueta em `T`: `T->tags()->attach(etiqueta de conversa)`; `ticket.updated(T)`; `dispatch('tags-changed')`.

    Confirmação de entrega não entra: o `ApplyAck` despacha só `MessageStatusChanged` (canal `ticket.N`), nunca `ticket.updated`.
    O eco `fromMe` do envio pelo painel (`PanelEcho::adopt`, outro `ticket.updated(T)`) também fica fora: só acontece quando o eco
    chega antes da resposta do WAHA (o `match` exige `wa_message_id` nulo), então não é de todo envio e inflaria o `I`.
  - Conta: `R` são os despachos que renderizaram (`effects['html']` presente). `I` são os que renderizaram com HTML idêntico ao último
    render.
  - O teste imprime com `fwrite(STDERR, …)` duas linhas e passa sempre:
    - `R`, `I` e `I/R` da sequência inteira;
    - as mesmas contas só com os passos da lista da spec (1, 2, 3, 5, 6 e 7: mensagens, visto, nota, etiqueta), sem o envio pelo
      celular (4).
  - Quem despacha `TicketUpdated` no envio (conferido no pré-voo, para o ledger): `OutboundStatus::sent` em todo envio que o WAHA
    aceita; `PanelEcho::adopt` só quando o eco `fromMe` chega antes da resposta; `park`, `failed` e o `ApplyAck` não despacham.
- [ ] **Step 2:** `php artisan test tests/Feature/Livewire/QueueDigestMeasureTest.php`. Gravar as duas linhas no ledger.
- [ ] **Step 3:** portão. O número que decide é o da lista da spec. O da sequência inteira vai junto ao relatório, dizendo que a mistura
  de eventos muda o resultado.
  - `I/R ≥ 0,20` na lista da spec: despachar a Tarefa 7.
  - Abaixo: a Tarefa 7 fica fora, e o número vai ao relatório da Tarefa 9 como `Desvio: digest fora (I/R = x)`.
  - Apagar o arquivo de medida nos dois casos.

---

### Tarefa 7 (condicional, só se a Tarefa 6 passou): digest dos dados visíveis

Modelo: `implementador`, sonnet, medium.

**Files:**
- Create: `app/Support/QueueDigest.php`
- Modify: `app/Livewire/Inbox/Queue.php`
- Modify: `DESIGN.md`
- Test: `tests/Unit/QueueDigestTest.php` (novo), `tests/Feature/Livewire/QueueRenderCountTest.php`

**Interfaces:**
- Produces:
  - `App\Support\QueueDigest::of(array $data, array $view): string`. É o `sha1` de `serialize` de uma estrutura só com escalares.
    `$data` é o retorno de `TicketQueueQuery::queue`. `$view` é `['compact' => bool, 'sort' => string, 'tab' => string,
    'tagId' => ?int, 'search' => string, 'openTicketId' => ?int]`.
  - Entra no hash, por ticket de `pending`, `waiting` e `active`, **na ordem**:
    - `id`, `status->value`, `contact->label()`, `contact->avatarUrl()`;
    - `unread`, `preview`, `slaState()`;
    - o `$at` do card (`waiting_since ?? last_inbound_at ?? opened_at`) em ISO;
    - `auto_close_paused_at !== null`, `isSlaAlarmMuted()`;
    - `assignee?->name`, `sector?->name`;
    - `channel` (`id`, `name`, `phoneLabel()`, `kind->value`);
    - as etiquetas do contato e do ticket (`id` e os campos que `resources/views/components/tag-chip.blade.php` lê).
  - Entra também: `tabCounts`; `contactTags` e `ticketTags` (`id`, `name`, `scope` e os campos do `tag-chip`); `showSector`;
    `showChannel`. **Fica fora** `clientPresence`, que é da store do navegador.
  - Na `Queue`:
    - `#[Locked] public string $digest = ''`;
    - `private ?array $data = null` e `private ?array $dataKey = null`, que não persistem;
    - `private function unchanged(): bool`: lê os dados, guarda em `$this->data` com `$this->dataKey = [tab, tagId, search, sort]`,
      compara o digest e, se mudou, grava o novo. Na aba `encerrados`, devolve sempre `false`.
- Os ouvintes chamam `if ($this->unchanged()) $this->skipRender();` depois das regras das Tarefas 1 e 2 e só quando elas não pularam:
  `ticketUpdated`, `seen`, a saída de `messageArrived` e `refresh`. `contactUpdated` (trait) fica como está.
- `render()` reaproveita `$this->data` só se `$this->dataKey` for igual à tupla de agora (com o `sort` lido do usuário nesse
  momento, depois de um `chooseQueueSort`); senão lê de novo. Uma requisição que junta `ticket.updated` e `setQueueSort` não desenha
  a ordem velha. Grava o `$digest` do que desenhou, também em troca de aba, busca, etiqueta e ordem.

- [ ] **Step 1: testes que falham.**
  - `QueueDigestTest`, com uma `Queue` real de 2 tickets e `freezeTime()`:
    - o mesmo dado dá o mesmo digest;
    - mudar `unread`, `preview`, uma etiqueta, `sector`, `tabCounts` ou `compact` muda o digest;
    - `clientPresence` diferente não muda.
  - `QueueRenderCountTest`:
    - `test_nota_nao_redesenha_a_fila` (passo 6 da Tarefa 6);
    - `test_envio_pelo_celular_redesenha_uma_vez` (passo 4: 1 render em vez de 2);
    - `test_etiqueta_redesenha_uma_vez` (passo 7);
    - `test_aba_encerrados_sempre_redesenha`;
    - `test_render_por_troca_de_aba_grava_o_digest`: trocar de aba e voltar, depois um `ticket.updated` sem mudança → não redesenha;
    - `test_ticket_updated_e_troca_de_ordem_na_mesma_requisicao_desenham_a_ordem_nova`: `ticket.updated` e `setQueueSort` numa
      requisição só (formato do `RenderIfAnyCallRendersTest`) → o HTML sai na ordem nova.
- [ ] **Step 2:** `php artisan test tests/Unit/QueueDigestTest.php tests/Feature/Livewire/QueueRenderCountTest.php`. Esperado: FAIL.
- [ ] **Step 3:** implementar como no Interfaces. Se a Tarefa 2B entrou, o zerar do cartão aberto vai para dentro da leitura que
  `unchanged()` e `render()` compartilham, para o digest e o desenho verem o mesmo `unread`.
- [ ] **Step 4:** Step 2 de novo → PASS; afetados → PASS. Rodar a sequência da Tarefa 6 (o arquivo recriado localmente, sem commitar) e
  gravar no ledger o `R` novo.
- [ ] **Step 5:** `DESIGN.md`: a Fila compara um digest dos dados visíveis e pula Blade e rede quando nada visível mudou. A
  presença fica fora do digest, porque vive no navegador.
- [ ] **Step 6:** commit `perf: Fila pula o redesenho quando nada visível mudou (digest)`.

---

### Task 8: portão 7 (controlador)

- [ ] Rodar, lendo o código de saída de cada um, sem `| tail` no meio:
  - `vendor/bin/pint --parallel --test --cache-file=.pint.cache`;
  - `vendor/bin/phpstan analyse --no-progress`;
  - `vendor/bin/phpmd analyze app --format text --ruleset phpmd.xml`;
  - `node --test tests/js`;
  - `npm run build`;
  - a suíte com Redis do `CLAUDE.md` (subir `redis-test`; `CACHE_STORE=redis QUEUE_CONNECTION=redis SESSION_DRIVER=redis REDIS_CLIENT=predis REDIS_HOST=127.0.0.1 REDIS_PORT=6379 php artisan test --parallel`;
    remover o contêiner no fim).
- [ ] Falha: `superpowers:systematic-debugging` antes de corrigir. A correção é feita por implementador, com RED antes.
- [ ] Revisão do branch inteiro pelo `revisor-final` (opus, medium), no molde `code-reviewer.md`, antes da Tarefa 9.

---

### Task 9: medição local, conferência visual e relatório ao dono (controlador + `conferente-visual`)

Ambiente: preparo local do Apêndice A de `docs/superpowers/plans/2026-12-04-navegador-leve.md`, com `AmbienteDeTesteSeeder` (Fila de ~205
cartões, conversa longa), Reverb, worker da fila `realtime` e o servidor de `public/` na 8123. O `INSTALAR` desse apêndice vai como
`initScript`. Os morphs da Fila são os de `component.name === 'inbox.queue'` em `__medir.morphs`.

Mensagem do cliente injetada por `php artisan tinker --execute`, como na parte 3:
- uma `Message::factory()` de entrada, com os campos de `FilaDe150ComConversaLonga::linha`;
- `$ticket->recordInbound(now())`;
- `MessageCreated::dispatch($m)` e `TicketUpdated::dispatch($ticket)`.

- [ ] **Medidas** (`conferente-visual`, sonnet, medium; chrome-devtools; mediana de 3 a 5 amostras; base: tabela da spec e números das
  partes anteriores no ledger):
  - Logado como **atendente** de um setor. Admin e supervisor veem todo ticket aberto, então a regra de ticket invisível (Tarefa 1) não
    poupa nada para eles.
  - As medidas 2 e 4 são repetidas como admin, e o relatório diz qual usuário deu cada número.
  1. **Carga:** abrir `/inbox` (1º byte e HTML) e o trace de abrir a conversa longa e uma curta com CPU 6x (tarefa mais longa, total e
     elementos).
  2. **Mensagem com a conversa aberta:** POSTs em `/livewire/update` e morphs da Fila por mensagem do cliente com a conversa aberta pelo
     responsável, com pelo menos 5 mensagens espaçadas. Esperado: 1 morph da Fila; 2 indica a ordem B. Gravar a distribuição (ex.:
     4×1, 1×2), que pode vir misturada.
  3. **Mensagem sem a conversa aberta:** o mesmo para mensagem em outro ticket (1 morph) e para envio pelo painel (1 morph na hora,
     mais 1 quando o `ticket.updated` do `OutboundStatus::sent` chega; com o digest, anotar se esse segundo pulou). Um terceiro, do
     eco `fromMe` (`PanelEcho::adopt`), só aparece quando o eco chega antes da resposta do WAHA: anotar se apareceu.
  4. **Evento que redesenha:** bytes (`kbHtml`) e duração do POST de um `ticket.updated` que redesenha a Fila, contra ~1 MB e ~0,4 s.
  5. **Evento que pula:** bytes e duração de um evento que pula (nota, se a Tarefa 7 entrou; senão, `ticket.seen` de card sem selo).
- [ ] **Conferência visual e de morph da Fila** (`conferente-visual`) em 720p, 1080p, 2K, 390x844 e 360x800:
  - avatar com foto, sem foto e com foto quebrada (trocar a `avatar_url` de um contato para uma URL que dá 404): as iniciais aparecem;
  - Compacto e Confortável;
  - hover e destaque do cartão aberto (`aria-current`) no claro e no escuro;
  - Tab pelos cartões com o foco visível;
  - "digitando…" no cartão;
  - trocar de aba, filtrar por etiqueta e buscar;
  - cartão que muda de seção com a animação;
  - grupo "Na automação" aberto que continua aberto depois de um redesenho;
  - nenhum cartão trocando de lugar nem herdando estado de outro;
  - console sem erro e sem violação de CSP.
- [ ] **Ledger:** números, prints e o `Desvio:` do digest, se houver.
- [ ] **Relatório ao dono** (no chat, em português):
  - a tabela antes e depois;
  - a contagem de redesenhos por mensagem (e qual ordem apareceu);
  - o que o digest poupou ou por que ficou fora;
  - a decisão que é dele: a Fila precisa de arquitetura nova? B (componente por cartão), C ("Mostrar mais", que revê o anti-objetivo)
    ou D (`wire:stream`), com os custos da tabela "Abordagens consideradas" da spec ao lado do número medido agora;
  - o lembrete de que a medição no staging vem depois do merge e da rc, pelo dono.
