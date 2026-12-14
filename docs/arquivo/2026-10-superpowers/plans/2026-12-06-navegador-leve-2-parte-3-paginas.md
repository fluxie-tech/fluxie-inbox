# Navegador leve, 2ª leva, parte 3: conversa por página — plano de execução

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** a conversa aberta vira um casco (`Inbox\Transcript`) com um filho Livewire por página (`Inbox\TranscriptPage`), para que
um evento de tempo real redesenhe só a página que mudou, e não as até 1.000 mensagens carregadas.

**Architecture:**
- O casco guarda o menu único, a barra de reação, o "Ver anteriores", o estado vazio e a lista `pages`, e só redesenha quando a lista
  muda (abrir, "Ver anteriores", selar, reconstruir) ou quando a conversa deixa de ser vazia.
- Cada página recebe tudo `#[Locked]` na montagem, consulta só o seu intervalo e calcula `lead`, `canReply` e o dia a cada render.
- O casco avisa a página certa por evento com nome próprio (`transcript-page.{ticketId}.{pageId}`). Não há `#[Reactive]` nem
  `#[Modelable]`.
- A Tarefa 1 é um spike com portão: reprovado, a parte 3 é pulada.

**Tech Stack:** Laravel 13, Livewire 4.4.10 (build CSP), Alpine CSP, Flux 2, Reverb + laravel-echo, PostgreSQL 18, Redis 8.

**Spec:** `docs/superpowers/specs/2026-12-06-navegador-leve-2-design.md`, seção "Parte 3: conversa por página" e "Como medir".

**Branch:** `perf/navegador-leve-2-paginas`, saindo da `main` depois do merge da parte 2 (#199, 954abeaf). Pilha 1a → 1b → 2 → 3 → 4. As âncoras
são por símbolo e arquivo; números de linha são só orientação, porque as partes anteriores mudam os arquivos.

**Ledger:** `.superpowers/sdd/2026-12-06-navegador-leve-2-parte-3-paginas/progress.md`.

> **Correções de 06/12 (pré-voo, decisões do advisor no ledger):**
> - **Os marcadores de morph continuam LIGADOS.** A Tarefa 7 da parte 2 foi segurada: num experimento, desligá-los jogou a rolagem da
>   conversa para o fim ao abrir Transferir. Onde este plano diz que a parte 2 deixou `inject_morph_markers => false`, vale `true`.
> - **A regra muda.** Uma chave nos dois lados não impede o morph de desanexar e reanexar os irmãos. Um invólucro permanente com chave
>   impede. Por isso todo bloco condicional novo do casco que fica antes das páginas ("Ver anteriores", aviso de teto, estado vazio)
>   vai dentro de um invólucro permanente com `wire:key` (`class="contents"` onde o layout depende). Assim a fatia futura que desliga
>   os marcadores não reabre esta parte.
> - **O teto de 50 bolhas** em `InboxTranscriptTest::test_cinquenta_bolhas_de_texto_cabem_no_teto` é `170_000` na `main`, não
>   `120_000`. A Tarefa 4 usa o número da `main`.
> - **O par `LIVE = 15` / `SEAL = 30` foi aceito** (advisor, no lugar do dono). Fica `Desvio:` no ledger com o custo abaixo. O spike
>   mede o POST de um evento com a viva perto de `LIVE` e com ela em `SEAL`.
> - **O spike anota (sem portão)** se um áudio tocando pausa ao clicar "Ver anteriores". Hoje pausa; o resultado vai para a fatia dos
>   menores.
> - **Linha de base e spike usam a mesma fila** (`sync`, como o ambiente local das partes anteriores).
>
> **Decisão pendente do dono (trava a Tarefa 1), resolvida acima:** o par `LIVE = 15` / `SEAL = 30`. A spec diz "a viva com cerca de 15" e "quando a
> viva passa de cerca de 15, o casco redesenha" ("a cada ~15 mensagens"). Este plano lê a viva abrindo com 15 e selando acima de 30
> (motivo em "Global Constraints"), o que deixa a viva chegar a 30 mensagens, o dobro do que o dono imaginou, e sela a cada ~30.
> - O controlador pergunta ao dono antes de despachar a Tarefa 1 e grava a resposta no ledger. Se o dono aceitar 15/30, grava como
>   `Desvio: SEAL = 30 (spec diz ~15). Custo se errado: cada evento da viva redesenha até 30 bolhas em vez de ~15, e cada selar remonta
>   até 30; corrigir depois é trocar as duas constantes e refazer a medição do spike.`
> - Invariante: `LIVE < SEAL`. Todos os testes e critérios deste plano estão escritos em termos de `TranscriptQuery::LIVE` e
>   `TranscriptQuery::SEAL`; trocar o par muda só as duas constantes e os números medidos no spike (Tarefa 1, Steps 4 e 5).

## O que esta parte usa das anteriores (por símbolo)

- Parte 1a: o `<span x-data="ticketChannel(...)">` e o `x-on:scroll.window.capture.passive="closeAll()"` na raiz de
  `resources/views/livewire/inbox/transcript.blade.php`; `TicketSeen` e `MarkTicketSeenByAgent::__invoke(Ticket, User, bool $announce = true)`;
  `TicketUpdated::broadcastWith()` com `contact_id`; `MessageStatusChanged` só em `ticket.N`; `Inbox::$ticketId` `#[Locked]` e os testes
  de `Inbox` abrindo ticket com `->call('select', $id)`.
- Parte 2: as classes nomeadas da bolha (`.bubble` e variantes), o `<button>` mínimo por bolha, os botões flutuantes de menu e reação na
  raiz do `conversationContextMenu` (delegação por `mouseover`/`focusin`), `inject_morph_markers => false` em `config/livewire.php` e os
  `wire:key` dados aos irmãos do `<section>` de `inbox.blade.php`. O teste de teto de HTML de 50 bolhas da parte 2 continua valendo.
- O que fica na raiz do casco (não vai para o partial): o `ticketChannel`, o `transcriptVisibility`, a raiz `conversationContextMenu`
  com o menu de seleção, o menu de ações, a barra de reação e os botões flutuantes da parte 2.

## Global Constraints

- Livewire nativo, lendo o vendor instalado (v4.4.10). Nada de React nem de renderizador JS paralelo. Sem atalho de teclado novo; o
  acesso por Tab continua.
- Nenhum `#[Reactive]` nem `#[Modelable]` em `app/Livewire` (teste de arquitetura da Tarefa 3).
- O parâmetro de um evento vindo do navegador só serve como seletor, nunca como limite. Toda página confere `Ticket::readableBy` no
  render, mesmo com o snapshot adulterado.
- Perder nada do que a 1ª leva protegeu: presença, "digitando", tempo real, rascunho, onda do áudio, reações, citar, editar, apagar,
  reenviar, notas com @menção, animação da bolha nova. O teto de 1.000 mensagens (`TranscriptQuery::MAX`) e as 50 por "Ver anteriores"
  (`TranscriptQuery::PAGE`) seguem.
- Página viva: abre com as `LIVE` mais novas (`TranscriptQuery::LIVE = 15`); as outras das 50 formam uma página selada. Ela sela quando
  passa de `TranscriptQuery::SEAL = 30` mensagens: a selada fica com as `SEAL` primeiras e a nova viva começa na (`SEAL`+1)ª (a "primeira
  excedente"). A viva oscila entre 1 e `SEAL`, com ~15 em média. É a leitura deste plano para o "cerca de 15" da spec: selar já em 16
  faria a primeira mensagem depois de abrir sempre selar. Selada e viva nunca se sobrepõem. **Par pendente do dono** (ver o aviso no
  topo); invariante `LIVE < SEAL`.
- Marcadores de morph estão desligados desde a parte 2: todo bloco condicional novo, irmão de elemento com estado, leva `wire:key`.
- Testes no Postgres de teste do `CLAUDE.md`. Recorte dos afetados:
  `git status --porcelain | cut -c4- | codegraph affected --stdin -d 2 --quiet | xargs -r php artisan test`. Mudança só em Blade: rodar
  os testes do componente.
- Commits em português com prefixo e a linha final `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Arquivos em LF. Sem
  `@SuppressWarnings` novo.
- O `DESIGN.md` muda no mesmo commit do comportamento que ele descreve (parágrafos da conversa paginada e de quem redesenha em qual
  evento).
- Implementadores um por vez. O modelo vem no cabeçalho de cada tarefa.

## Definições (usadas por todas as tarefas)

- **Cursor:** `array{sent_at: string, id: int}`, no formato de `TranscriptQuery::cursor()` (`Y-m-d H:i:s`).
- **Página no casco:** `array{id: int, from: ?Cursor, to: ?Cursor, notes: string}`. A última da lista é a viva (`to === null`).
  `notes` é a assinatura `"{quantidade}:{maior id}"` das notas da página.
- **Mensagem pertence à página** quando `(from === null || (sent_at, id) >= from) && (to === null || (sent_at, id) < to)`.
- **Nota pertence à página** quando `(from === null || created_at >= from.sent_at) && (to === null || created_at < to.sent_at)`. No
  empate de segundo, a nota vai para a página do cursor, como na linha do tempo de hoje (mensagens antes de notas).
- **`from === null`** só na página mais antiga, e só quando não há mensagem antes dela. Nesse caso as notas não têm limite inferior,
  como em `TranscriptQueryTest::test_nota_anterior_a_primeira_mensagem_aparece_sem_mais_anteriores`.
- **Lead:** `array{at: CarbonInterface, message: ?Message}|null`, o último item antes de `from` (mensagem ou nota; `message` nulo quando
  é nota). A página mais antiga carregada não usa o lead, para o separador de dia e o nome do autor do topo continuarem aparecendo.
- **Chaves:** `page-{id}` na viva e `page-{id}-s` na selada. Evento da página: `transcript-page.{ticketId}.{pageId}`. Aviso de que
  deixou de ser a mais antiga: `transcript-page.{ticketId}.{pageId}.lead`.

## Review Focus

1. Topo da conversa depois de abrir e de "Ver anteriores": o separador de dia e o nome do autor da primeira bolha aparecem; a página que
   deixou de ser a mais antiga passa a continuar o grupo e o dia da de cima. Testes nas Tarefas 3 e 4.
2. Fronteira entre páginas com empate de `sent_at` no mesmo segundo, e nota no mesmo segundo do cursor: cada mensagem e cada nota aparece
   exatamente uma vez, na ordem de hoje. Testes na Tarefa 2 e no `TranscriptShellEventsTest` (Tarefa 5).
3. Uma mensagem do cliente gera `message.created`, `ticket.updated` e, no envio próprio, `transcript-refresh`: só o primeiro avisa a
   viva; os outros não avisam ninguém e não redesenham o casco. Teste na Tarefa 5.
4. Sem marcadores de morph: o "Ver anteriores", o aviso de teto, o estado vazio e as páginas nunca trocam de lugar nem misturam estado;
   um áudio tocando numa página antiga não para com mensagem nova. Chaves na Tarefa 4, conferência no navegador na Tarefa 7.
5. Ações dentro de uma página (selada ou viva): apagar nota e o "Desfazer", "Adicionar aos contatos", "Conversar", "Reenviar" (com a
   confirmação), editar na bolha, reagir, responder e apagar pelo menu. Testes nas Tarefas 3 e 4, clique no navegador nas Tarefas 1 e 7.

---

### Task 0: pré-voo (controlador, só leitura)

O plano foi escrito antes das partes 1a, 1b e 2 existirem. Antes de despachar a Tarefa 1, o controlador confere o plano contra
`perf/navegador-leve-2-bolha` e anota no ledger o que mudou. Nenhum arquivo é editado.

- [ ] Símbolos: `Transcript::refreshForEvent/seen/markSeenByAgent/loadOlder/refresh/deleteNote/restoreNote/addContact/chatWith/render`,
  `TranscriptQuery::for/older/cursor/window` e `PAGE`/`MAX`, `TranscriptTimeline::build` (assinatura atual, com `bool $readonly`),
  `MessageView`, `TicketNoteTrash::delete/restore`, `ContactFromCard`, `Inbox::resend`, `ComposesMessages::finishSend/sendVoice`,
  `TakesNotes::saveNote` (os `dispatch('transcript-refresh')`).
- [ ] O que as partes 1a e 2 deixaram em `transcript.blade.php`, `messages.blade.php` e `conversation-context-menu.js`: o `ticketChannel`, a
  raiz `conversationContextMenu` e o "Reenviar". Nomes esperados (do plano da parte 2): botão mínimo
  `<button wire:key="mb-{id}" data-menu-button class="bubble-menu">`, primeiro filho do `data-bubble`; flutuantes `span` com
  `data-float="menu"`/`data-float="react"` e `wire:key="float-menu"`/`"float-react"`, dentro do `@if ($anyMenu)` na raiz do
  `conversationContextMenu`; "Reenviar" `<button class="bubble-action" wire:click="$parent.resend(...)">`, com `data-confirm*` no caso
  `confirm`; teste de teto `InboxTranscriptTest::test_cinquenta_bolhas_de_texto_cabem_no_teto` com teto `120_000`. O separador de dia
  não ganha `wire:key` na parte 2 (a Tarefa 3 dá). Anotar no ledger só o que divergir disso.
- [ ] Testes citados existem com o nome do plano: `TranscriptQueryTest` (os 8 métodos citados na Tarefa 4, Step 3),
  `TranscriptContextMenuTest::test_quem_ve_mas_nao_responde_nao_tem_menu_nem_barra` e `::test_historico_nao_tem_menu_nem_barra_da_mensagem`,
  `RenderIfAnyCallRendersTest::test_chamada_renderless_com_chamada_que_renderiza_redesenha`, e os 14 arquivos que usam `Transcript::class`
  (contagem de hoje: 88 usos). Recontar com `grep -rc "Transcript::class" tests`.
- [ ] Vendor 4.4.10: `SupportEvents::replaceDynamicPlaceholders` resolve `{ticketId}` e `{pageId}`; `SupportNestingComponents` renderiza
  inteiro o filho novo e devolve stub do filho que já existia; o `$parent` encadeia em `wire:click` no build CSP (o `$parent` do
  `$wire` é `findComponentByEl(component.el.parentElement)`). O `AlpineCspSubsetTest` ainda não tem amostra disso: a Tarefa 3 acrescenta.
- [ ] Ambiente local para o spike: `AmbienteDeTesteSeeder` com a conversa longa (`FilaDe150ComConversaLonga`, 200 mensagens, áudios em
  `i % 25 === 12`, isto é, com `LIVE = 15`, o `i = 162` na página selada e o `i = 187` na viva ao abrir; outro `LIVE` muda quais), Reverb, worker da fila `realtime` e o servidor de `public/` na 8123
  (Apêndice A de `docs/superpowers/plans/2026-12-04-navegador-leve.md`). Confirmar como injetar uma mensagem do cliente e uma reação
  por `php artisan tinker --execute` (campos da `Message::factory()` de entrada, como `FilaDe150ComConversaLonga::linha`, depois
  `MessageCreated::dispatch($m)` e `TicketUpdated::dispatch($t)`; reação com `MessageReaction` e `MessageStatusChanged::dispatch($m)`).
- [ ] `docker ps`: `pg-test` de pé; nenhum servidor local usando o `fluxie_test`.
- [ ] Par `LIVE`/`SEAL` decidido pelo dono e gravado no ledger (aviso do topo). Sem isso, a Tarefa 1 não é despachada.

---

### Task 1: spike e portão da parte 3

Modelo: `implementador` sonnet, medium, para o protótipo; `conferente-visual` sonnet, medium, para o navegador (despachado pelo
controlador). Correção nas rodadas 4 e 5 com esforço `high`.

**Onde:** branch descartável `spike/navegador-leve-2-paginas`, criado de `perf/navegador-leve-2-paginas` depois do commit deste plano
(o hook `require-plan` vê o plano no diff contra a `main`). O spike nunca é mergeado; fica até o fim da parte como referência.

**Files (no branch do spike):**
- Create: `tests/Feature/Livewire/TranscriptShellEventsTest.php` (os critérios PHP; é o arquivo que a Tarefa 5 traz para o branch real)
- Create/Modify: o protótipo seguindo as Interfaces das Tarefas 2 a 5 (`TranscriptQuery`, `TranscriptTimeline`, `TranscriptPage`,
  `Transcript`, as views). Sem polimento e sem migrar os testes antigos. A lógica do `sync` pode ficar no próprio `Transcript` (sem a
  `TranscriptSync` da Tarefa 5).
- Escopo do protótipo: casco e páginas, eventos por nome, selar, reconstruir, `$parent.$parent.resend` e a conferência de permissão. O
  spike **pula** `lead`, `quoted` e o espaçamento da primeira linha; o casco do spike **não detecta** mudança de notas, de `canReply` nem
  de `day`: evento sem mensagem no delta não avisa ninguém (senão o `ticket.updated` da mensagem nova geraria a 3ª requisição que o
  Step 4 proíbe), e o `restoreNote` avisa todas as páginas. Nenhum critério do portão depende do que foi pulado (apagar nota roda na
  própria página; o "Desfazer" avisa todas).

**Interfaces:**
- Produces: o relatório do spike no ledger e a decisão do portão; `TranscriptShellEventsTest` com os nomes abaixo.

- [ ] **Step 1: linha de base de latência (controlador, antes do protótipo).** `conferente-visual` no servidor local em
  `perf/navegador-leve-2-bolha`, conversa longa aberta, CPU 6x, 5 amostras, mediana:
  - **latência** = do `listen('.message.created')` de um ouvinte extra em `window.Echo.private('ticket.{id}')` até dois
    `requestAnimationFrame` depois de `#message-{message_id}` entrar no DOM (`MutationObserver`);
  - **ida e volta** = mediana da duração dos POSTs de `typing()` em `/livewire/update` (o observador de recursos do Apêndice A);
  - bytes e duração do POST de uma mensagem nova e de uma reação, com 50 e com 200 mensagens carregadas ("Ver anteriores" três vezes).
- [ ] **Step 2: critérios PHP primeiro (RED).** Em `TranscriptShellEventsTest`, cada um lido em `effects['html']`, `effects['dispatches']`,
  `effects['listeners']`, `snapshot['memo']['children']` e `get('pages')`. Quantidades sempre em termos de `TranscriptQuery::LIVE` e
  `TranscriptQuery::SEAL`, nunca com o número escrito:
  - `test_pagina_ouve_so_o_proprio_nome`: abrir com `LIVE + 5` mensagens (selada `page-1-s` e viva `page-2`); na montagem, os `listeners`
    da **selada** (página 1) são só `transcript-page.{t}.1` e `transcript-page.{t}.1.lead`; o evento dela renderiza a página. (A selada,
    porque a viva passa a ouvir também o Echo se a Tarefa 6 executar.)
  - `test_mensagem_nova_abaixo_do_limite_nao_redesenha_o_casco`: abrir com `LIVE + 5` mensagens, criar 1 de entrada e mandar
    `message.created` ao casco: sem `html`, um despacho só, `transcript-page.{t}.{id da viva}`.
  - `test_selar_remonta_a_viva_e_monta_a_nova`: viva com `SEAL` mensagens, chega a (`SEAL`+1)ª: o casco renderiza; `children` tem
    `page-{v}-s` e `page-{v+1}`, e não `page-{v}`; `pages[v].to == pages[v+1].from`; cada `id="message-N"` aparece uma vez no HTML.
  - `test_reacao_e_edicao_avisam_so_a_pagina_dona`: `message.status` com o `message_id` de uma mensagem da selada: sem `html`, despacho só para
    a selada; de mensagem não carregada (antes da mais antiga): nenhum despacho.
  - `test_mensagem_recuperada_reconstroi_sem_duplicar_nem_perder`: mensagem nova com `sent_at` dentro da selada e só `ticket.updated`: todas
    as chaves de `children` mudam e cada mensagem aparece uma vez, a recuperada inclusive.
  - `test_usuario_sem_permissao_recebe_pagina_vazia`: `TranscriptPage` montada para quem não lê o ticket: nenhuma bolha nem nota no HTML.
  - `test_nenhuma_propriedade_reativa_ou_modelavel` (o teste de arquitetura da Tarefa 3, aqui só como critério).
  Rodar: `php artisan test tests/Feature/Livewire/TranscriptShellEventsTest.php`. Esperado: FAIL (classe `TranscriptPage` não existe).
- [ ] **Step 3: protótipo** até o Step 2 passar. Rodar o mesmo comando. Esperado: PASS.
- [ ] **Step 4: critérios no navegador (controlador → `conferente-visual`)**, servidor local no branch do spike, conversa longa, CPU 6x,
  contando os POSTs em `/livewire/update` (Apêndice A) e os componentes de cada um (`components[].snapshot` do corpo):
  - o `typing()` do `Inbox` leva 1 componente e nenhum HTML de página;
  - mensagem nova do cliente: a requisição 1 é o casco, sem HTML de página; a requisição 2 leva 1 componente (a viva); nenhuma 3ª;
  - um `<audio>` tocando na página selada (o áudio `i = 162`) continua tocando depois de uma mensagem nova;
  - latência: medir e comparar com linha de base + 1 ida e volta + 100 ms (os dois números do Step 1). Acima do limite **não reprova**:
    aciona a Tarefa 6 (Step 5);
  - bytes e duração do POST de um evento (mensagem nova e reação) iguais, ±10%, com 50 e com 200 mensagens carregadas;
  - o "Reenviar" de uma bolha com falha numa página chama o `Inbox` (`$parent.$parent.resend`) e a confirmação abre; menu de ações (reagir,
    responder, editar na bolha, apagar) a partir de uma bolha da selada e de uma da viva; apagar nota e "Desfazer"; console e CSP limpos.
- [ ] **Step 5: portão.** O controlador escreve no ledger cada critério com o número medido e a decisão.
  - **Aprovado** (todos os critérios PHP e de navegador, com a latência no limite ou acima dele): segue para a Tarefa 2. Se a latência
    passou do limite, a Tarefa 6 fica marcada para executar.
  - **Reprovado** (qualquer outro critério): a execução **pula a parte 3**. O controlador acrescenta ao fim deste plano uma seção
    "Resultado do spike" com o que viu, faz commit dela em `perf/navegador-leve-2-paginas` (`docs: spike da conversa por página reprovado`)
    e a parte 4 sai desse branch. A parte 3 volta ao dono depois. Decisão do dono na spec.
- [ ] **Step 6:** commit do spike no próprio branch (`chore: spike da conversa por página`). Nada dele vai ao branch real por cherry-pick:
  as Tarefas 2 a 5 refazem com RED antes, podendo consultar `git diff perf/navegador-leve-2-paginas spike/navegador-leve-2-paginas`.
  O protótipo não passa pelo PHPMD; a Tarefa 5 separa a decisão do `sync` na `TranscriptSync`.

---

### Task 2: consultas por intervalo e linha do tempo com lead

Modelo: `implementador` sonnet, medium.

**Files:**
- Modify: `app/Services/Inbox/TranscriptQuery.php`
- Modify: `app/Services/Inbox/TranscriptTimeline.php` (`build`)
- Test: `tests/Feature/Inbox/TranscriptQueryTest.php`, `tests/Feature/Inbox/TranscriptTimelineTest.php`

**Interfaces:**
- Produces:
  - `TranscriptQuery::LIVE = 15` e `TranscriptQuery::SEAL = 30` (ou o par que o dono decidir; ver o aviso no topo).
  - `TranscriptQuery::opening(User $user, int $ticketId): array{from: ?Cursor, live: ?Cursor}`. `from`: cursor da mais antiga das últimas
    `PAGE`, ou `null` sem mensagem antes dela (ou sem mensagem). `live`: cursor da primeira das últimas `LIVE`, ou `null` com até `LIVE`
    mensagens. Ticket ilegível: os dois `null`.
  - `TranscriptQuery::range(User $user, int $ticketId, ?array $from, ?array $to): array{messages: Collection<int, Message>, notes: Collection<int, TicketNote>, lead: ?array, quoted: array<string, int>}`.
    Mensagens e notas pelas regras de "Definições", com os mesmos `with()` e o mesmo `mentionedNames` de hoje; `lead` só com `from`
    não nulo; `quoted`: `wa_message_id => id` das originais citadas pelas mensagens do intervalo que existem no ticket, numa consulta só.
    Ticket ilegível: tudo vazio e `lead` nulo.
  - `TranscriptQuery::more(User $user, int $ticketId, ?array $from): array{hasMore: bool, capped: bool}`, com o significado de hoje
    (`capped`: há anteriores, mas a tela já tem `MAX`). `from` nulo: os dois falsos.
  - `TranscriptQuery::older(...)` sem mudança.
  - `TranscriptTimeline::build(Collection $messages, Collection $notes, string $tz, CarbonInterface $now, ?User $viewer, bool $readonly = false, ?array $lead = null): array`.
    O lead semeia o dia (`$day`) e o grupo (`$previous`; nota no lead deixa `$previous` nulo).
- `for()` continua até a Tarefa 4, que o remove.

- [ ] **Step 1: testes que falham.**
  - `TranscriptQueryTest::test_abertura_separa_a_viva_das_mais_novas`: `PAGE` mensagens e mais antigas: `from` é a `PAGE`ª de trás para
    frente, `live` a `LIVE`ª. Com `LIVE - 5` mensagens: `from` e `live` nulos. Com exatamente `PAGE` e nada antes: `from` nulo.
  - `::test_intervalo_nao_sobrepoe_nem_perde_no_empate_de_segundo`: três mensagens no mesmo `sent_at` (ids 1, 2, 3) e `to = (t, 2)`: a
    página de cima tem só a 1, a de baixo a 2 e a 3.
  - `::test_nota_no_segundo_do_cursor_vai_para_a_pagina_do_cursor`: nota com `created_at = to.sent_at` só aparece na página de baixo.
  - `::test_lead_e_o_ultimo_item_antes_do_from`: com mensagem antes: `lead.message` é ela; com nota depois dela e antes do `from`:
    `lead.message` nulo e `lead.at` da nota; `from` nulo: `lead` nulo.
  - `::test_citada_ganha_ancora_quando_a_original_existe_no_ticket`: citação de uma original fora do intervalo: `quoted` traz o id dela;
    de outro ticket ou inexistente: fora.
  - `::test_intervalo_de_ticket_invisivel_nao_devolve_nada`.
  - `TranscriptTimelineTest::test_lead_continua_o_grupo_e_o_dia`: lead do mesmo autor e dia, 1 min antes: a primeira linha é `message`
    com `continues = true`, sem `day` antes; lead de ontem: abre com `day`; lead nota: sem `continues`.
- [ ] **Step 2:** `php artisan test tests/Feature/Inbox/TranscriptQueryTest.php tests/Feature/Inbox/TranscriptTimelineTest.php`. Esperado:
  FAIL (métodos inexistentes).
- [ ] **Step 3:** implementar as quatro assinaturas acima. `range` reaproveita o `with()` de `window()` e a montagem de `mentionedNames`
  de `for()`; o lead é uma consulta por tipo (`limit 1`), e a nota vence o empate de horário com a mensagem.
- [ ] **Step 4:** rodar os dois arquivos. Esperado: PASS, inclusive os testes antigos de `for()`.
- [ ] **Step 5:** commit `perf: consulta da conversa por intervalo, com lead e âncora das citações`.

---

### Task 3: componente `TranscriptPage` e o laço da conversa num partial

Modelo: `implementador` sonnet, medium.

**Files:**
- Create: `app/Livewire/Inbox/TranscriptPage.php`
- Create: `resources/views/livewire/inbox/transcript-page.blade.php`
- Create: `resources/views/livewire/inbox/timeline.blade.php` (só o `@foreach ($timeline as $row)` que hoje está em
  `transcript.blade.php`; quem inclui monta o `$timeline`)
- Modify: `resources/views/livewire/inbox/transcript.blade.php` (o laço sai para o partial; o `@php` que monta `$timeline`, o `$anyMenu`, a
  classe de centralizar da raiz, o estado vazio, os menus e os `span` ficam)
- Test: `tests/Feature/Livewire/TranscriptPageTest.php`, `tests/Unit/NoReactivePropsTest.php`, `tests/Unit/AlpineCspSubsetTest.php`
  (amostra nova), `tests/Unit/ViewConventionsTest.php` (só rodar)

**Interfaces:**
- Consumes: `TranscriptQuery::range`, `TranscriptTimeline::build(..., ?array $lead)` (Tarefa 2).
- Produces:
  - `TranscriptPage` com propriedades `#[Locked]`: `int $ticketId`, `int $pageId`, `?array $from`, `?array $to`, `int $highlightNotesAfter`,
    `bool $oldest`, `?int $newestId = null` (só a viva usa, para animar) e `int $anchorFloor = 0` (só a viva usa: o maior id de mensagem
    do ticket que o casco já conhecia ao montá-la).
  - `#[On('transcript-page.{ticketId}.{pageId}')] refreshPage(): void` (corpo vazio: só renderiza).
  - `#[On('transcript-page.{ticketId}.{pageId}.lead')] gainLead(): void`: `oldest = false` (servidor; `#[Locked]` só barra o navegador).
  - `deleteNote(int $noteId, TicketNoteTrash $trash)`, `addContact(int $messageId, int $index, ContactFromCard $fromCard)` e
    `chatWith(...)`: os mesmos corpos de hoje em `Transcript`, que continuam lá até a Tarefa 4.
  - Partial `livewire.inbox.timeline` com as variáveis `timeline` (já montado por quem inclui), `hasLead`, `quoted`, `readonly`,
    `animate`, `recentIds`, `tz`, `highlightNotesAfter`, `highlightNotesSince`. A página monta o `timeline` no `render()` (com o `lead`
    quando `! $oldest`) e passa à view; `transcript.blade.php` continua montando o dele (Histórico e, até a Tarefa 4, o `Transcript`).
- `render(TranscriptQuery $query)`: `range` do intervalo; `lead` só quando `! $oldest`; na viva (`to === null`), a lógica de animação de
  hoje (`skipTransition` salvo quando o maior id cresce de um valor conhecido) e `animate = true`; na selada, `skipTransition()` sempre e
  `animate = false`. A raiz da viva leva `data-newest-message-id` com `max(maior id da viva, anchorFloor)` (vazio quando dá 0); a selada
  não. O piso existe porque uma mensagem recuperada (id alto, `sent_at` antigo) cai numa selada: sem ele a âncora do envio ficaria
  abaixo dela e o `ConcurrentReply` daria o aviso falso "Chegou uma resposta pelo celular".

- [ ] **Step 1: testes que falham.** Em `TranscriptPageTest`, montando a página direto com `Livewire::actingAs(...)->test(TranscriptPage::class, [...])`:
  - `test_mostra_so_o_proprio_intervalo`: com `from`/`to` do meio, só as mensagens e notas do intervalo.
  - `test_so_a_viva_leva_a_ancora_do_envio`: `data-newest-message-id` na viva, ausente na selada; viva com `anchorFloor` maior que o
    maior id dela: o atributo traz o `anchorFloor`; viva sem mensagem e `anchorFloor = 0`: atributo vazio.
  - `test_pagina_mais_antiga_abre_com_dia_e_autor_e_a_de_baixo_continua`: com `oldest = true` o HTML começa com `day-separator` e
    `author-line`, mesmo havendo mensagem antes do `from`; com `oldest = false` e lead do mesmo grupo, a primeira bolha tem
    `data-continues` e não tem `day-separator` antes; despachar o `.lead` numa página `oldest = true` faz a mesma troca.
  - `test_primeira_linha_com_lead_mantem_o_espacamento`: a primeira bolha de página com lead tem o `mt-2` (ou `mt-0.5` se continua),
    como no meio da conversa.
  - `test_citada_fora_da_pagina_tem_ancora`: `data-quote-target` com o id da original que está em outra página.
  - `test_so_a_viva_anima_a_mensagem_nova`: a viva, depois de `refreshPage` com mensagem nova, tem `wire:transition`; a selada nunca.
  - `test_apagar_nota_adicionar_e_conversar_funcionam_na_pagina`: `deleteNote` (só o autor; outro recebe 403), `addContact` e
    `chatWith` (despacha `start-conversation`) chamados na página.
  - `test_usuario_sem_permissao_recebe_pagina_vazia` (o mesmo critério do spike).
  - `NoReactivePropsTest::test_nenhuma_propriedade_reativa_ou_modelavel`: nenhum arquivo de `app/Livewire` contém `Attributes\Reactive`,
    `Attributes\Modelable`, `#[Reactive` ou `#[Modelable`.
  - O Histórico não muda: `TranscriptContextMenuTest::test_historico_nao_tem_menu_nem_barra_da_mensagem` continua passando sem edição.
  - `AlpineCspSubsetTest::amostras()` ganha `'ok: $parent encadeado em wire:click' => ['<button wire:click="$parent.$parent.resend(1, true)">', []]`.
- [ ] **Step 2:** `php artisan test tests/Feature/Livewire/TranscriptPageTest.php tests/Unit/NoReactivePropsTest.php tests/Unit/AlpineCspSubsetTest.php`.
  Esperado: FAIL (classe inexistente). O teste de arquitetura e a amostra nova podem já passar; anotar.
- [ ] **Step 3:** extrair o partial e criar a página e a view. `transcript.blade.php` passa a incluir `livewire.inbox.timeline` (com
  `quoted` montado a partir de `$messages`, como o `$localIds` de hoje, e `hasLead` falso), para o `Transcript` atual e o Histórico. No
  partial, a primeira linha usa o espaçamento de linha do meio quando há `lead`. O separador de dia ganha `wire:key="day-{{ $row->dayLabel }}"`
  (a parte 2 não deu chave a ele).
- [ ] **Step 4:** rodar os dois arquivos, `tests/Unit/AlpineCspSubsetTest.php`, `tests/Unit/ViewConventionsTest.php` (varrem as views
  novas; mudança só em Blade dá zero afetados no `codegraph`) e os 14 arquivos que usam `Transcript::class` (o partial é o mesmo laço).
  Esperado: PASS.
- [ ] **Step 5:** commit `perf: página da conversa como componente próprio`.

---

### Task 4: o `Transcript` vira casco

Modelo: `implementador` sonnet, medium. Tarefa grande por causa da migração dos testes; o controlador pode dividir a revisão em duas
rodadas (casco e testes).

**Files:**
- Modify: `app/Livewire/Inbox/Transcript.php`
- Modify: `resources/views/livewire/inbox/messages.blade.php` (o casco), `resources/views/livewire/inbox/transcript.blade.php`,
  `resources/views/livewire/inbox/timeline.blade.php` (`$parent.$parent.resend`), `resources/views/livewire/inbox/note.blade.php` e
  `contact.blade.php` só se a chamada mudar de alvo
- Modify: `app/Services/Inbox/TranscriptQuery.php` (sai `for()`; entra `noteSignatures`)
- Modify: `DESIGN.md` (parágrafo "A conversa do Inbox abre com as 50 mensagens mais recentes...")
- Test: os arquivos que usam `Transcript::class` (lista na Tarefa 0), `tests/Feature/Inbox/TranscriptQueryTest.php`, novo trait
  `tests/Concerns/MountsTranscriptPage.php`, `tests/Unit/AlpineCspSubsetTest.php` e `tests/Unit/ViewConventionsTest.php` (só rodar)

**Interfaces:**
- Consumes: `TranscriptPage` e o partial (Tarefa 3); `opening`, `more`, `older` (Tarefa 2).
- Produces:
  - `TranscriptQuery::noteSignatures(User $user, int $ticketId, array $pages): array<int, string>`: `pageId => "{quantidade}:{maior id}"`
    das notas de cada página (regra "Nota pertence à página"), numa consulta de agregação só (contagem e `max(id)` agrupados pelo
    intervalo); página sem nota: `"0:0"`; ticket ilegível: todas `"0:0"`. A `TranscriptSync` da Tarefa 5 reaproveita.
  - `Transcript` com `#[Locked] array $pages` (lista de Página, ver "Definições"), `#[Locked] int $nextPage`, `#[Locked] int $newestId`
    (maior id de mensagem já distribuído), `#[Locked] string $syncedAt`, `#[Locked] array $seenUpdates` (`id => updated_at` do último
    delta), `#[Locked] int $newestNoteId` (base do destaque), `#[Locked] bool $canReply`, `#[Locked] string $day`, `#[Locked] bool $empty`,
    e `bool $visible` como hoje. Sai `$from`.
  - `mount()`, nesta ordem:
    1. `$now` (`Y-m-d H:i:s`) tirado **antes** de qualquer consulta; vira `syncedAt`.
    2. `pages` com `opening` (uma página se `live` for nulo; senão a selada `{from, to: live}` e a viva `{from: live, to: null}`), com o
       `notes` de cada uma vindo de `noteSignatures`.
    3. `newestId` = maior id de mensagem do ticket (0 sem mensagem); `seenUpdates` = `id => updated_at` das mensagens do ticket com
       `updated_at >= $now`; `newestNoteId` = maior id de nota (0 sem nota); `canReply` pelo `reply` do Gate; `day` = hoje em
       `app.display_timezone`.
    4. `empty` = `newestId === 0` e todas as assinaturas `"0:0"` (sem mensagem e sem nota). Vale nos dois sentidos: a conversa vazia que
       recebe a primeira mensagem ou nota deixa de ser vazia, e a que perde a única nota volta a ser.
  - `loadOlder(TranscriptQuery $query)`: `older` a partir do `from` da mais antiga; acrescenta no início `{id: nextPage++, from: c ou null,
    to: from da antiga}` (`null` quando `more(c)` diz que não há anterior nem teto) e despacha `transcript-page.{t}.{antiga}.lead`.
  - `#[On('undo-note-delete')] restoreNote` fica no casco (um ouvinte só, não N páginas). `deleteNote`, `addContact` e `chatWith` saem
    do casco (ficam na página, Tarefa 3).
  - Provisório até a Tarefa 5: `refreshForEvent` e `refresh` mantêm o visto de hoje e despacham o evento para **todas** as páginas. O
    casco renderiza quando `empty` muda (conversa vazia recebe a primeira mensagem ou nota) e dá `skipRender()` nos demais casos.
  - Trait de teste `MountsTranscriptPage::transcriptPage(User $user, Ticket $ticket, array $props = []): Testable` (página inteira:
    `pageId 1`, `from`/`to` nulos, `oldest true`, `highlightNotesAfter 0`, sobrescritos por `$props`).
- View do casco: a raiz e os menus de `transcript.blade.php` sempre renderizados no `Inbox`: sai o `$anyMenu`, e o bloco do menu de
  ações, da barra de reação e dos flutuantes passa a `@if (! $readonly)` (o Histórico continua sem eles); o "Ver anteriores" com
  `wire:key="load-older"`, o aviso do teto com `wire:key="load-older-capped"`, o estado vazio com `wire:key="transcript-empty"`, e o laço
  `<livewire:inbox.transcript-page ... :key="$page['to'] === null ? 'page-'.$page['id'] : 'page-'.$page['id'].'-s'" />`, com `oldest`
  verdadeiro só na primeira e `:anchor-floor="$newestId"` só na viva. O `ticketChannel` e o `transcriptVisibility` aparecem uma vez, no
  casco.
  `transcript.blade.php` tem dois modos, decididos por `isset($pages)`: com `$pages` (casco), o vazio e a classe de centralizar vêm de
  `$empty` e o corpo é o laço de páginas; sem `$pages` (Histórico, que chama a view sem `$pages` nem `$notes`), monta o `$timeline` de
  `$messages` como hoje, com o vazio e a classe tirados dele, e inclui o partial.
  `messages.blade.php` (o casco) perde o `data-newest-message-id="{{ $messages->max('id') }}"` da raiz e todo uso de `$messages` (que não
  existe mais no casco); a âncora fica só na viva (Tarefa 3).

- [ ] **Step 1: testes que falham.** Em `InboxTranscriptTest` (ou num arquivo novo `TranscriptShellTest`):
  - `test_abrir_monta_uma_selada_e_a_viva`: `PAGE` mensagens: `children` com `page-1-s` e `page-2`; `LIVE - 5` mensagens: só `page-1`;
    vazia: só `page-1` e o estado vazio.
  - `test_ver_anteriores_monta_a_pagina_nova_e_avisa_a_antiga`: depois de `loadOlder`, a página nova está no HTML (montada inteira),
    `assertDispatched('transcript-page.{t}.1.lead')`, e o `capped` e o `load-older` seguem a regra de hoje (`test_ver_anteriores_para_no_teto`).
  - `TranscriptContextMenuTest::test_quem_ve_mas_nao_responde_nao_tem_menu_nem_barra` é **renomeado** para
    `test_menu_e_barra_existem_mesmo_sem_bolha_com_menu` (é o mesmo cenário, não um teste novo): ticket encerrado, quem só vê:
    `data-message-actions`, `quick-react-bar` e `data-selection-menu` no HTML; `Bom dia` aparece; o `foreach` de ausentes fica só com
    `data-message-menu=` (as strings `data-message-actions`, `quick-react-bar` e `Adicionar texto às notas` saem dele, porque são do menu
    do casco, que agora sempre existe no `Inbox`).
  - `test_reenviar_chama_o_inbox_pela_pagina`: o HTML do "Reenviar" leva `$parent.$parent.resend(`.
  - `TranscriptQueryTest::test_assinatura_das_notas_por_pagina`: duas páginas com fronteira `to = (t, id)`, uma nota antes, uma no
    segundo do cursor e uma depois: `noteSignatures` dá `"1:{id}"` à de cima e `"2:{maior id}"` à de baixo; página sem nota: `"0:0"`;
    ticket ilegível: todas `"0:0"`.
  Rodar: `php artisan test --filter='abrir_monta|ver_anteriores_monta|menu_e_barra_existem|reenviar_chama|assinatura_das_notas'`. Esperado: FAIL.
- [ ] **Step 2: casco.** Implementar as Interfaces acima e remover `TranscriptQuery::for()`. O `render` do casco usa `more()` para o
  "Ver anteriores" e o teto.
- [ ] **Step 3: migrar os testes que quebram**, por esta regra:
  - asserção sobre o HTML da primeira renderização do `Transcript` (bolhas, notas, menus): fica (o filho novo é renderizado inteiro);
  - ação seguida de asserção sobre bolha ou nota (`refreshForEvent`, `__dispatch` de evento, `deleteNote`, `addContact`, `chatWith`,
    reação ou edição e depois `assertSee`): passa a usar `transcriptPage(...)` e `refreshPage` ou a ação na página;
  - leitura de `from` ou `newestId` do casco: passa a ler `pages` ou a página;
  - `loadOlder` seguido de `assertSee` sobre a página nova: fica (a página nova vem inteira; as que já existiam vêm como stub);
  - contagem ou presença de bolha em várias páginas depois de uma ação: passa a contar pelas páginas, somando
    `TranscriptQuery::range` de cada item de `get('pages')`;
  - os nomeados abaixo, um por um:
    - `InboxTranscriptTest::test_ver_anteriores_para_no_teto`: depois dos 25 `loadOlder`, `assertDontSeeHtml('data-testid="load-older"')`
      e o texto do teto ficam (são do casco); `m{$total};` e a ausência de `m10;` e a contagem `=== MAX` passam a ser lidas pela soma de
      `range` das `pages`.
    - `InboxTranscriptTest::test_mensagem_nova_nao_tira_a_mais_antiga_da_tela`: depois do `message.created`, a soma de `range` das `pages`
      tem 53 mensagens, com `msg-1;` na selada e `nova-3;` na viva; o casco não muda a `from` da primeira página.
    - `InboxTranscriptTest::test_from_e_travado` vira `test_pages_e_travado`: `->set('pages', [...])` lança
      `CannotUpdateLockedPropertyException`.
    - `InboxTranscriptTest::test_digitar_barra_nao_consulta_o_transcript`: o filtro `'limit '.(PAGE+1)` deixa de casar com qualquer coisa
      depois da troca por `opening`/`range` (o teste passaria sempre). Novo filtro: as consultas de `range` e `opening` (`from "messages"`
      com `"sent_at"` no `order by`, e `from "ticket_notes"`). **Controle positivo** no mesmo teste: o mesmo filtro casa pelo menos uma
      consulta durante o `->call('select', $ticket->id)`; depois, `->set('draft', '/')` não casa nenhuma. Se o render do `Inbox`
      consultar `ticket_notes` por outro motivo, estreitar o filtro à forma de `range` (com `order by` em `"created_at"`) em vez de
      afrouxar a afirmação.
    - `InboxTranscriptTest::test_transcript_refresh_atualiza` (`dispatch('transcript-refresh')->assertSee('nova;')`) e
      `RealtimeRefreshTest::test_conversa_se_atualiza_quando_o_websocket_volta` (`dispatch('realtime-reconnected')->assertSee(...)`):
      o casco passa a `assertDispatched('transcript-page.{t}.{id da viva}')`, e a bolha é lida na página (`transcriptPage(...)` e
      `refreshPage`).
  - os testes de `TranscriptQuery::for()` passam a `opening`/`range`/`more`, com o mesmo nome e a mesma afirmação:
    `test_traz_as_50_mais_recentes_e_avisa_que_ha_mais`, `test_has_more_e_falso_com_exatamente_50`,
    `test_nota_nova_nao_some_com_mais_de_200_notas`, `test_nota_anterior_a_mais_antiga_carregada_so_vem_com_ver_anteriores`,
    `test_nota_anterior_a_primeira_mensagem_aparece_sem_mais_anteriores`, `test_cursor_considera_sent_at_e_nao_so_o_id`,
    `test_ver_anteriores_nao_passa_do_teto`, `test_ticket_invisivel_nao_devolve_nada`.
  Mudanças de expectativa, cada uma anotada no ledger com o motivo:
  - `TranscriptContextMenuTest::test_quem_ve_mas_nao_responde_nao_tem_menu_nem_barra`: renomeado e reescrito no Step 1 (o menu e a barra
    agora existem no casco).
  - `test_bolha_sem_menu_nao_tem_botao_nem_flutuantes` (parte 2): no caso "quem vê mas não responde" pelo `Transcript`, continua sem
    `data-menu-button`, mas os dois `data-float` passam a existir (moram no casco, fora do antigo `$anyMenu`); os casos "apagada" e
    `readonly` (render da view) não mudam.
  - `RenderIfAnyCallRendersTest::test_chamada_renderless_com_chamada_que_renderiza_redesenha`: o evento do próprio ticket sem mudança de
    estrutura já não redesenha o casco; o teste troca o exemplo por um evento que muda a lista (primeira mensagem num ticket vazio).
  - `InboxMotionTest` (o uso de `Transcript::class`) e `NoteHighlightTest`: a animação e o destaque passam a ser lidos na página viva.
- [ ] **Step 4:** rodar os 14 arquivos, `TranscriptQueryTest`, `TranscriptPageTest`, `tests/Unit/AlpineCspSubsetTest.php`,
  `tests/Unit/ViewConventionsTest.php` e os afetados (`codegraph affected`). Esperado: PASS. Rodar também
  `php artisan test --filter=test_cinquenta_bolhas_de_texto_cabem_no_teto`: o `html()` do casco passa a incluir um `wire:snapshot` por
  página; se passar de `120_000`, **parar e chamar o controlador** (regra da parte 2; o teto não sobe sem ele).
- [ ] **Step 5:** `DESIGN.md`: o parágrafo da conversa paginada passa a dizer que a conversa é feita de páginas (a viva com as ~15 mais
  novas), que "Ver anteriores" acrescenta uma página de 50 e que a citação ganha âncora sempre que a original existe no ticket (o
  salto só acontece quando a página dela está carregada; `quote-jump.js` ignora âncora sem elemento).
- [ ] **Step 6:** commit `perf: conversa em casco com uma página por filho`.

---

### Task 5: o casco avisa só a página que mudou, e sela a viva

Modelo: `implementador` sonnet, medium.

**Files:**
- Create: `app/Services/Inbox/TranscriptSync.php`
- Modify: `app/Livewire/Inbox/Transcript.php`
- Modify: `DESIGN.md` (parágrafo de quem redesenha em qual evento: "A conversa aberta (`Transcript`: ...")
- Test: `tests/Feature/Livewire/TranscriptShellEventsTest.php` (trazido do spike, Tarefa 1), `tests/Feature/Livewire/RealtimeRefreshTest.php`,
  `tests/Feature/Inbox/TranscriptSyncTest.php`

**Interfaces:**
- Consumes: a estrutura do casco e `TranscriptQuery::noteSignatures` (Tarefa 4).
- Produces:
  - `App\Services\Inbox\TranscriptSync::run(User $viewer, int $ticketId, array $state, array $payload, bool $all = false): array{state: array, notify: list<int>, render: bool}`.
    `$state` são as propriedades `#[Locked]` do casco (`pages`, `nextPage`, `newestId`, `syncedAt`, `seenUpdates`, `canReply`, `day`,
    `empty`); devolve o estado novo, os `pageId` a avisar e se o casco renderiza. Não conhece Livewire. Um método privado pequeno por passo
    da ordem abaixo (`delta`, `notesChanged`, `seal`, `rebuild`...), para a complexidade não ir do `Transcript` para cá (`phpmd.xml` usa
    os limites padrão: `CyclomaticComplexity`, `NPathComplexity`, `ExcessiveClassComplexity`, `CouplingBetweenObjects`).
  - `private function sync(array $payload, bool $all = false): void` no `Transcript`, só aplicando a decisão: grava o `state`, despacha
    `transcript-page.{t}.{id}` para cada `notify` e chama `skipRender()` quando `render` é falso. Chamada por `refreshForEvent` (depois do
    visto de hoje), `refresh()` (`#[On('transcript-refresh')]`), `reconnected()` (`#[On('realtime-reconnected')]`, com `$all = true`) e
    `restoreNote`.
  Ordem da `TranscriptSync::run`, numa requisição:
  1. Ticket ilegível para o usuário: `render` falso, nenhum aviso, estado sem mudança, e nada mais.
  2. `message.status` com `message_id`: avisa a página dona da mensagem; mensagem fora das páginas carregadas: ninguém.
  3. `$now` (`Y-m-d H:i:s`) tirado **antes** da consulta do delta. Delta: mensagens do ticket com `id > newestId` ou `updated_at >= syncedAt`, menos as de `id <= newestId` que estão em
     `seenUpdates` com o mesmo `updated_at` (o mesmo evento repetido não avisa de novo). Mensagem nova (`id > newestId`) antes do `from` da viva e dentro das
     páginas: **reconstrói** (todas as páginas ganham id novo, mesmas fronteiras). Senão, avisa a dona.
  4. Notas: `TranscriptQuery::noteSignatures` das páginas; página com assinatura `notes` diferente é avisada, e a seguinte também (o
     lead dela pode ter mudado).
  5. `canReply` (o `reply` do Gate, o mesmo critério de `TranscriptTimeline`) ou `day` (data de hoje em `app.display_timezone`) mudaram,
     ou `$all`: avisa todas.
  6. Selar: a viva com mais de `SEAL` mensagens vira `{to: cursor da (SEAL+1)ª}` e entra a nova viva `{id: nextPage++, from: esse cursor}`.
     Sela no máximo uma vez por requisição. Página remontada ou montada nesta resposta não recebe o aviso.
  7. `empty` mudou (nos dois sentidos, pela regra da Tarefa 4), selou ou reconstruiu: `render` verdadeiro; senão, falso.
  8. Atualiza `newestId` = `max(newestId anterior, maior id do delta)` (sem nova consulta; o delta pode ter só mensagens antigas com
     `updated_at` novo, e o valor nunca recua), `syncedAt` = o `$now` do
     passo 3 (não um "agora" tirado depois da consulta: uma atualização entre os dois ficaria com `updated_at < syncedAt` e sumiria) e
     `seenUpdates` (`id => updated_at` das mensagens do delta com `updated_at >= $now`, avisadas ou não), e devolve os avisos.
  O `mount()` semeia do mesmo jeito (Tarefa 4: `$now` antes das consultas). Assim, nos testes, as mensagens da factory criadas no mesmo
  segundo da montagem não contam como mudança.

- [ ] **Step 1: testes que falham.** Copiar `TranscriptShellEventsTest` do spike (`git show spike/navegador-leve-2-paginas:tests/Feature/Livewire/TranscriptShellEventsTest.php`)
  (menos `test_nenhuma_propriedade_reativa_ou_modelavel` e `test_usuario_sem_permissao_recebe_pagina_vazia`, que já estão nos testes
  da Tarefa 3) e acrescentar:
  - `test_mesma_mensagem_por_tres_eventos_avisa_a_viva_uma_vez`: `message.created`, depois `ticket.updated`, depois `transcript-refresh`
    da mesma mensagem, no mesmo segundo: o primeiro despacha para a viva; os outros dois sem `html` e sem `dispatches`.
  - `test_nota_criada_avisa_a_pagina_dona_e_a_seguinte`: nota com `created_at` dentro da selada: despacho para a selada e para a viva.
  - `test_assumir_avisa_todas_as_paginas`: `canReply` passa de falso a verdadeiro: despacho para todas, sem `html`.
  - `test_reconectar_avisa_todas_as_paginas` (em `RealtimeRefreshTest`).
  - `test_varias_mensagens_de_uma_vez_selam_uma_vez`: 3 mensagens novas com a viva em `SEAL - 1`: sela uma vez; a nova viva tem as 2
    excedentes.
  - `test_evento_de_outro_ticket_nao_avisa_ninguem` (o `skipRender` de hoje continua).
  Em `TranscriptSyncTest` (a classe direto, sem Livewire; `$state` montado à mão com duas páginas):
  - `test_ticket_ilegivel_nao_muda_nada`: `render` falso, `notify` vazio, `state` igual ao de entrada.
  - `test_status_de_mensagem_avisa_so_a_dona`: `message_id` da selada → `notify` = [selada]; de mensagem antes da mais antiga → vazio.
  - `test_delta_vazio_mantem_newest_id_e_avanca_synced_at`: sem mensagem nova, `newestId` igual e `syncedAt` = o `$now` de antes da
    consulta (com `Carbon::setTestNow`).
  - `test_newest_id_vem_do_delta`: 2 mensagens novas → `newestId` = o maior id delas; delta só com uma mensagem antiga de `updated_at`
    novo → `newestId` igual ao anterior.
  - `test_mensagem_anterior_a_viva_reconstroi`: `id > newestId` com `sent_at` dentro da selada → todas as páginas com id novo, mesmas
    fronteiras, `render` verdadeiro, `notify` vazio.
- [ ] **Step 2:** `php artisan test tests/Feature/Livewire/TranscriptShellEventsTest.php tests/Feature/Livewire/RealtimeRefreshTest.php tests/Feature/Inbox/TranscriptSyncTest.php`.
  Esperado: FAIL (o casco provisório avisa todas; a classe `TranscriptSync` não existe).
- [ ] **Step 3:** implementar `TranscriptSync::run` na ordem acima e o `Transcript::sync` que aplica a decisão, trocando o aviso
  provisório da Tarefa 4.
- [ ] **Step 4:** rodar os três arquivos, os 14 de `Transcript::class` e os afetados. Esperado: PASS. Depois,
  `vendor/bin/phpmd analyze app --format text --ruleset phpmd.xml`: código de saída 0 (sem `@SuppressWarnings` novo; se `Transcript` ou
  `TranscriptSync` estourar, quebrar o método, não silenciar).
- [ ] **Step 5:** `DESIGN.md`: a conversa aberta é um casco que ouve `message.created`, `message.status` e `ticket.updated` do próprio ticket
  e avisa só a página dona; o casco redesenha só quando as páginas mudam.
- [ ] **Step 6:** commit `perf: evento da conversa redesenha só a página dona`.

---

### Tarefa 6 (condicional): a página viva ouve o Echo

Só executa se o Step 5 da Tarefa 1 marcou a latência acima de **linha de base + 1 ida e volta + 100 ms**. Senão, o controlador anota
"não executada" no ledger com os números.

Modelo: `implementador` sonnet, medium.

**Files:**
- Modify: `app/Livewire/Inbox/TranscriptPage.php`, `app/Livewire/Inbox/Transcript.php`, `app/Services/Inbox/TranscriptSync.php`
- Test: `tests/Feature/Livewire/TranscriptShellEventsTest.php`, `tests/Feature/Inbox/TranscriptSyncTest.php`

**Interfaces:**
- Produces:
  - `TranscriptPage::getListeners(): array` acrescenta `echo-private:ticket.{ticketId},.message.created => 'refreshPage'` só quando
    `to === null`. As outras páginas não ouvem o Echo.
  - Hoje os três eventos do Echo caem no mesmo `Transcript::refreshForEvent` com payload parecido (`ticket_id`), então o casco não sabe
    qual chegou. O `getListeners` do casco passa a mandar `.message.created` para um método próprio,
    `messageCreated(array $payload): void`, que faz o mesmo que `refreshForEvent` (visto incluído) e chama `sync($payload, liveListens: true)`;
    `.message.status` e `.ticket.updated` seguem em `refreshForEvent`.
  - `TranscriptSync::run(..., bool $all = false, bool $liveListens = false)`: com `$liveListens`, a viva não entra em `notify` (ela já
    ouve); selar e reconstruir continuam iguais.

- [ ] **Step 1: testes que falham.**
  - `test_viva_ouve_message_created_e_a_selada_nao` (os `listeners` da montagem; a selada continua só com os dois nomes próprios de
    `test_pagina_ouve_so_o_proprio_nome`, que testa a selada e não muda);
  - `test_message_created_nao_despacha_para_a_viva` (o casco, sem `dispatches` para ela, sem `html`);
  - `test_selar_com_a_viva_ouvindo_o_echo`: viva com `SEAL` mensagens, chega a (`SEAL`+1)ª por `message.created`: o casco sela e
    renderiza (`page-{v}-s` e `page-{v+1}` nos `children`), sem despacho para a viva antiga; a viva antiga, que disparou a própria
    requisição pelo Echo, ainda renderiza sem erro quando chamada com `refreshPage` (a resposta de um filho removido é conferida no
    navegador na Tarefa 7);
  - em `TranscriptSyncTest`, `test_live_listens_nao_avisa_a_viva`: com `liveListens: true` e mensagem nova abaixo de `SEAL`, `notify`
    vazio; com `liveListens: true` e (`SEAL`+1)ª, sela igual.
- [ ] **Step 2:** rodar `TranscriptShellEventsTest` e `TranscriptSyncTest`. Esperado: FAIL.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** rodar `TranscriptShellEventsTest`, `TranscriptSyncTest` e os afetados. Esperado: PASS. O controlador repete a medida de
  latência da Tarefa 1 no navegador: o casco e a viva no mesmo POST, e a latência dentro do limite.
- [ ] **Step 5:** commit `perf: página viva ouve a mensagem nova direto`.

---

### Task 7: conferência no navegador (controlador)

O controlador despacha o `conferente-visual` (sonnet, medium), com chrome-devtools e Claude in Chrome, no servidor local deste branch,
com o `AmbienteDeTesteSeeder`, em 720p, 1080p e 2K e no celular 390x844 e 360x800.

- [ ] Os critérios de navegador da Tarefa 1, Step 4, de novo no branch real (com a Tarefa 6, se executada).
- [ ] Conferência de morph da conversa (marcadores desligados desde a parte 2): abrir, "Ver anteriores" até o teto e o aviso, mensagem
  nova até selar, reação e edição numa selada, nota criada, apagada e desfeita, Assumir e Transferir, conversa vazia que recebe a primeira
  mensagem, troca de conversa. Em cada passo, nenhum bloco troca de lugar e nenhum estado passa de uma bolha a outra.
- [ ] Topo da conversa: separador de dia e nome do autor na primeira bolha, antes e depois de "Ver anteriores"; na fronteira entre páginas,
  o grupo e o dia continuam sem separador repetido.
- [ ] Teclado e leitor de tela: Tab chega ao botão mínimo de bolhas da selada e da viva, Menu/Shift+F10 abre o menu; o toque mostra o botão.
- [ ] Rascunho e envio: `data-newest-message-id` uma vez só na página (a viva); enviar com uma resposta concorrente ainda pede confirmação
  (`ConcurrentReply`).
- [ ] Se a Tarefa 6 executou: selar com a viva ouvindo o Echo; a requisição da viva antiga, que volta depois de o casco removê-la, não
  dá erro no console nem pinta nada fora do lugar.
- [ ] Console sem erro e sem violação de CSP. Achados vão ao ledger; os baratos voltam a um implementador com RED antes.

---

### Task 8: portão 7 (controlador)

Antes desta tarefa, o portão 6: o agente `revisor-final` (opus, medium) revisa o branch inteiro. Os achados baratos se corrigem com RED
antes.

- [ ] `vendor/bin/pint --parallel --test --cache-file=.pint.cache`. Código de saída 0.
- [ ] `vendor/bin/phpstan analyse --no-progress`. Código de saída 0.
- [ ] `vendor/bin/phpmd analyze app --format text --ruleset phpmd.xml`. Código de saída 0.
- [ ] `node --test tests/js`. Código de saída 0.
- [ ] `npm run build`. Código de saída 0.
- [ ] Suíte com Redis: `MSYS_NO_PATHCONV=1 docker run -d --name redis-test -p 6379:6379 redis:8-alpine redis-server --databases 32`, depois
  `CACHE_STORE=redis QUEUE_CONNECTION=redis SESSION_DRIVER=redis REDIS_CLIENT=predis REDIS_HOST=127.0.0.1 REDIS_PORT=6379 php artisan test --parallel`.
  Código de saída 0. Depois, `docker rm -f redis-test`.
- [ ] Cada código de saída lido sem `| tail` no meio (ou com `set -o pipefail`) e anotado no ledger.

### Task 9: medição local da parte (controlador)

O controlador despacha o `conferente-visual` (sonnet, medium), com chrome-devtools, no servidor local deste branch, com o
`AmbienteDeTesteSeeder`, pelo roteiro do Apêndice A de `docs/superpowers/plans/2026-12-04-navegador-leve.md` (INSTALAR e COLETA), CPU 6x,
mediana de 3 a 5 amostras:

- [ ] Trace de abrir a conversa longa e uma curta: tarefa mais longa, tempo total e número de elementos. Meta da leva: ≤ 500 ms de tarefa
  longa ao abrir.
- [ ] HTML da resposta e tempo até o 1º byte ao abrir as duas conversas.
- [ ] Rede depois de abrir: quantos `__lazyLoad` e `__dispatch` saem e quais componentes acordam.
- [ ] Bytes e tempo de um evento (mensagem nova e reação), com 50 e com 200 mensagens carregadas, e a latência da mensagem nova, contra a
  linha de base da Tarefa 1.
- [ ] Os números vão ao ledger e, no fim da leva, ao PR, ao lado da linha de base da parte 1a e dos números das partes 1b e 2.
