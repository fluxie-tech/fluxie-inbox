# Simplificar a Inbox 1c (leitura e tela): plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Cortar o redesenho da Fila inteira ao abrir conversa com não lidas e as leituras e redesenhos repetidos da tela da Inbox, com
as quatro mudanças visíveis aprovadas pelo dono e nenhuma outra.

**Architecture:** Abordagem 1 da spec: cada achado muda no arquivo onde mora, com métodos privados no máximo. A conversa continua
casco (`Transcript`) + páginas filhas (`TranscriptPage`); a Fila continua com digest (`QueueDigest`). Uma caracterização de consultas
nasce primeiro e cada tarefa de desempenho baixa o número fixado nela antes de mexer no código (o RED dessas tarefas).

**Tech Stack:** Laravel 13, Livewire 4.4, Flux 2, Alpine (do Livewire), Reverb/Echo, PostgreSQL 18, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-07-simplificar-inbox-leitura-design.md`

## Global Constraints

- Mesmo comportamento observável (HTML, eventos de broadcast, payload do Livewire, HTTP, banco), exceto D-P1, D-L9, D-L6, D-L12 e C13
  da spec. Bug novo achado no caminho vira tarefa própria com RED, e só com aprovação do dono (parar e perguntar).
- Nunca afrouxar PHPStan, PHPMD, Pint ou CI. Nunca `@phpstan-ignore` nem `@SuppressWarnings`. PHPMD: acoplamento ≤ 13,
  complexidade ≤ 10, sem atribuição dentro de `if`.
- Preservar: `InboxEvent` só com ids; `ShouldDispatchAfterCommit`; a fila `realtime`; `routes/channels.php`; os comentários de "por quê".
- Nenhum nome público fora da spec é renomeado. Assinaturas que a spec manda mudar: as de `TranscriptQuery`, `TranscriptSync::run`,
  `TranscriptTimeline::build` (parâmetro novo no fim) e `TicketLookup::handoff`.
- Nada de migration, dependência nova nem arquivo apagado.
- Um commit por tarefa, prefixo `refactor:`, `fix:` ou `test:`, em português, terminando com
  `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Textos fixos: aviso do Assumir perdido = `"<Primeiro nome> assumiu esta conversa antes de você."` ou
  `"Outra pessoa assumiu esta conversa antes de você."` (os do `ReplyClaim`). Teto da busca = 100 caracteres.
- Testes precisam do Postgres de teste (`pg-test` na 5432, já migrado). Rodar um arquivo: `php artisan test <arquivo>`. Nunca `travel()`
  em teste de TTL; simular expiração com `Cache::forget`.
- Código indexado se lê com `codegraph_explore` (o hook nega `Grep`/`Glob` em `app/`, `routes/`, `database/`, `tests/`). Blade e CSS
  com `Grep`/`Read`.

## Review Focus

1. Abrir A (com não lidas), depois B, depois voltar à lista no celular: o selo de A não volta; mensagem nova em A depois de sair faz o
   número voltar. (Tarefa 2: teste de render + conferência visual.)
2. Supervisor que só espia um ticket de outro atendente com não lidas: o selo continua com o número real ao abrir. (Tarefa 2.)
3. "Ver anteriores" duas vezes seguidas, e com a página antiga contendo imagem: a página remontada continua o dia e o grupo e nenhuma
   bolha muda de lugar além do separador. (Tarefa 4: teste + conferência visual.)
4. Ticket que some do que o usuário lê no meio da conversa aberta (transferido para setor alheio): o casco esvazia como hoje, sem 404 nem
   erro, depois de o ticket passar a ser lido uma vez só. (Tarefa 6: teste `test_ticket_ilegivel_esvazia_o_casco` segue verde.)
5. Busca colada com 5.000 caracteres na Fila e na Nova conversa: corta em 100, sem erro de validação nem 500. (Tarefa 13.)

---

### Task 1: Caracterização de consultas e medida da abertura

**Files:**
- Create: `tests/Feature/Livewire/InboxQueryCountTest.php`
- Relatório (não commitar): medida de tamanho no relatório da tarefa

**Interfaces:**
- Produces: `InboxQueryCountTest` com um teste por caminho e o número de consultas de hoje fixado com `assertSame`. As tarefas 5, 6, 12, 16 e 17
  baixam esses números.

- [ ] **Step 1: Escrever o teste**

Um cenário só (`setUp`): atendente com setor, ticket `EM_ATENDIMENTO` dele com 60 mensagens (para haver "Ver anteriores") e 3 não lidas,
mais 5 tickets abertos na Fila. Contar com `DB::listen` (ou `DB::enableQueryLog()`/`getQueryLog()`), zerando antes da chamada medida:

```php
public function test_select_conta_consultas(): void            // Livewire::test(Inbox::class)->call('select', $id)
public function test_abrir_por_link_conta_consultas(): void     // Livewire::withQueryParams(['ticket' => $id])->test(Inbox::class)
public function test_abrir_a_conversa_conta_consultas(): void   // Livewire::test(Transcript::class, ['ticketId' => $id])
public function test_ver_anteriores_conta_consultas(): void     // ->call('loadOlder') no Transcript já montado
public function test_mensagem_nova_conta_consultas(): void      // ->dispatch('echo-private:ticket.'.$id.',.message.created', ['ticket_id' => $id, 'direction' => 'in'])
public function test_fila_conta_consultas(): void               // Livewire::test(Queue::class) e um ->call('$refresh')
public function test_etiquetas_contam_consultas(): void         // Livewire::test(TicketTags::class, ['ticketId' => $id]) e um ticket.updated
```

Cada um termina com `$this->assertSame(<N medido>, $count)` e um comentário de uma linha com o que a contagem cobre.

- [ ] **Step 2: Rodar e fixar**

Run: `php artisan test tests/Feature/Livewire/InboxQueryCountTest.php` — ajustar cada `<N>` ao valor de hoje; rodar 3 vezes e confirmar
que é estável. Expected: PASS nas 3 rodadas.

- [ ] **Step 3: Medir (só relatório)**

Num teste temporário (não commitado): `strlen` do `->html()` do `Inbox` com o ticket de 2 mensagens e o de 50, e o HTML renderizado
separado de `partials/header`, `partials/composer` e `x-ticket-details` com os mesmos dados. Escrever no relatório a divisão "piso x
bolhas" dos 249 KB. Apagar o teste temporário.

- [ ] **Step 4: Commit**

```bash
git add tests/Feature/Livewire/InboxQueryCountTest.php
git commit -m "test: contagem de consultas da tela da Inbox"
```

### Task 2: O selo some na hora (P1 + P2, D-P1)

**Files:**
- Modify: `app/Events/TicketSeen.php`
- Modify: `resources/views/livewire/inbox/queue-card.blade.php:5-13,67,100`
- Modify: `resources/css/app.css` (perto da linha 294, regras do `.queue-card`)
- Test: `tests/Feature/Inbox/BroadcastTest.php`, `tests/Feature/Livewire/InboxQueueCardTest.php`

**Interfaces:**
- Produces: atributo `data-seen-on-open` no `<button class="queue-card">` quando o selo é do usuário zerar; atributo `data-read` posto
  pelo navegador no clique.

- [ ] **Step 1: Testes que falham**

```php
// BroadcastTest
public function test_ticket_seen_nao_volta_para_a_aba_que_abriu(): void
{
    request()->headers->set('X-Socket-ID', '1234.5678');
    $this->assertSame('1234.5678', (new TicketSeen(1))->socket);
}

// InboxQueueCardTest
public function test_cartao_com_nao_lidas_do_usuario_marca_o_selo_que_o_visto_zera(): void
// cartão do próprio atendente e cartão sem responsável, ambos com unread > 0: HTML da Queue contém data-seen-on-open nos dois
public function test_cartao_de_outro_atendente_nao_marca_o_selo(): void
// supervisor vendo o ticket de outro atendente com unread > 0: sem data-seen-on-open
public function test_cartao_sem_nao_lidas_nao_marca_o_selo(): void
```

Seguir o padrão de `BellTest::test_aviso_de_leitura_nao_volta_para_a_aba_que_marcou` para o cabeçalho.

- [ ] **Step 2: Rodar e ver falhar**

Run: `php artisan test tests/Feature/Inbox/BroadcastTest.php` e `php artisan test tests/Feature/Livewire/InboxQueueCardTest.php`.
Expected: FAIL (`socket` nulo; atributo ausente).

- [ ] **Step 3: Implementar**

- `TicketSeen`: `use InteractsWithSockets;` e `$this->dontBroadcastToCurrentUser();` no construtor, com o comentário do `AlertsRead`
  (a aba que abriu já escondeu o selo; o `X-Socket-ID` do Livewire a exclui). Só este evento.
- Cartão (só o não encerrado): `data-seen-on-open` quando `$unread > 0 && $item->isMineOrUnassigned(auth()->user())`. No `x-on:click`,
  junto do `$store.openTicket.set(...)`: `$el.hasAttribute('data-seen-on-open') && $el.setAttribute('data-read', '')`. Imperativo, nunca
  `x-bind`: o atributo não está no HTML do servidor e o próximo morph da Fila o apaga.
- CSS: `.queue-card[data-seen-on-open][data-read] [data-testid="card-unread"] { display: none; }` com um comentário de uma linha do porquê.

- [ ] **Step 4: Rodar e ver passar**

Run: os dois arquivos acima e `php artisan test tests/Feature/Inbox/AgentSeenTest.php`. Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git commit -m "fix: o selo de não lidas some no clique e o visto não volta à aba que abriu"
```

A conferência no navegador (Review Focus 1 e 2) é do portão 7.

### Task 3: Digest da Fila sem o id do ticket aberto (P3)

**Files:**
- Modify: `app/Livewire/Inbox/Queue.php` (`digestOf`), `app/Support/QueueDigest.php:22` (tipo do `$view`)
- Test: `tests/Unit/QueueDigestTest.php`, `tests/Feature/Livewire/QueueRenderCountTest.php`

**Interfaces:**
- Produces: o `$view` do `QueueDigest::of` troca `openTicketId: ?int` por `openInPending: bool` (o aberto está na seção "Na
  automação", único uso visível do id em `queue.blade.php:101`).

- [ ] **Step 1: Teste que falha**

```php
// QueueRenderCountTest
public function test_trocar_de_conversa_sem_nao_lidas_nao_redesenha_no_proximo_evento(): void
// Queue com dois tickets sem não lidas; $set('openTicketId', $b, false); dispatch de um ticket.updated de A sem mudança:
// $this->assertArrayNotHasKey('html', $component->effects)
```

- [ ] **Step 2: Rodar e ver falhar.** Run: `php artisan test tests/Feature/Livewire/QueueRenderCountTest.php`. Expected: FAIL (redesenha).
- [ ] **Step 3: Implementar.** `digestOf` passa `'openInPending' => $data['pending']->contains('id', $this->openTicketId)`. Ajustar
  `QueueDigestTest` para a chave nova.
- [ ] **Step 4: Rodar.** Os dois arquivos e `tests/Feature/Livewire/InboxRenderRulesTest.php`. Expected: PASS.
- [ ] **Step 5: Commit.** `refactor: o digest da Fila não muda só por trocar de conversa`

### Task 4: "Ver anteriores" chega numa resposta só (C13)

**Files:**
- Modify: `resources/views/livewire/inbox/transcript.blade.php:105`, `app/Livewire/Inbox/Transcript.php` (`loadOlder`),
  `app/Livewire/Inbox/TranscriptPage.php` (`gainLead`), `docs/superpowers/menores-pendentes.md` (tirar o item do "Ver anteriores")
- Test: `tests/Feature/Livewire/TranscriptShellTest.php:84`, `tests/Feature/Livewire/TranscriptShellEventsTest.php:109`,
  `tests/Feature/Livewire/TranscriptPageTest.php:102-104`

- [ ] **Step 1: Teste que falha.** Em `TranscriptShellTest`, trocar o `assertDispatched('...lead')` por:

```php
public function test_ver_anteriores_remonta_a_pagina_antiga_com_o_lead_na_mesma_resposta(): void
// depois de loadOlder: assertNotDispatched(...'.lead'); a chave da página que era a primeira mudou (o HTML do casco tem
// wire:key/`page-{id}-s-l`, ou o snapshot do filho novo tem oldest=false)
```

Tirar `.lead` da lista de ouvintes em `TranscriptShellEventsTest:109`; apagar o teste do evento `.lead` em `TranscriptPageTest:102-104`
(o de `oldest=false` em `:99-100` fica).

- [ ] **Step 2: Rodar e ver falhar.** Expected: FAIL (o `.lead` ainda é despachado).
- [ ] **Step 3: Implementar.**
  - Chave: `'page-'.$page['id'].($page['to'] === null ? '' : '-s').($loop->first ? '' : '-l')`.
  - `loadOlder`: apagar o `dispatch(...'.lead')` e o comentário; `$this->liveBase = null` (a viva remontada não anima de novo a última
    bolha). `event()` continua, usado pelo `sync()`.
  - `TranscriptPage`: apagar `gainLead()`; o docblock de `$oldest` diz que é só de montagem.
  - `menores-pendentes.md`: tirar o item "Achados de 07/12 (navegador leve 2, parte 3)".
- [ ] **Step 4: Rodar.** Os três arquivos de teste e `tests/Feature/Livewire/InboxTranscriptTest.php`. Expected: PASS.
- [ ] **Step 5: Commit.** `fix: "Ver anteriores" traz o lead da página antiga na mesma resposta`

A medida do desvio (com e sem imagem na página antiga) é do portão 7.

### Task 5: A página não carrega o ticket em cada mensagem (C1)

**Files:**
- Modify: `app/Services/Inbox/TranscriptQuery.php` (`WITH`, `range`), `app/Services/Inbox/TranscriptTimeline.php` (`build`, `replies`),
  `app/Livewire/Inbox/TranscriptPage.php` (`render`)
- Test: `tests/Feature/Livewire/InboxQueryCountTest.php`, `tests/Feature/Inbox/TranscriptTimelineTest.php`

**Interfaces:**
- Produces: `range()` devolve também `'ticket' => ?Ticket` (lido com `with('channel')`); `build(..., ?array $lead = null, ?Ticket $ticket = null)`.
  `replies()` usa `$ticket ?? $messages->first()?->ticket` (o caminho somente leitura e os testes continuam sem passar o ticket).

- [ ] **Step 1: RED.** Baixar em `InboxQueryCountTest` o número de `test_abrir_a_conversa_conta_consultas` e de
  `test_ver_anteriores_conta_consultas` para o alvo (sem a consulta de `tickets` e de `channels` por página). Rodar: FAIL.
- [ ] **Step 2: Implementar.** `WITH = ['reactions', 'edits', 'author']`; `TranscriptPage::render` passa `$data['ticket']` ao `build`.
- [ ] **Step 3: Rodar.** `InboxQueryCountTest`, `TranscriptTimelineTest`, `TranscriptPageTest`, `MessageViewTest`. Expected: PASS, sem
  aviso de carga preguiçosa.
- [ ] **Step 4: Commit.** `refactor: a página da conversa não carrega o ticket em cada mensagem`

### Task 6: O casco lê o ticket uma vez (C2, C3)

**Files:**
- Modify: `app/Services/Inbox/TranscriptQuery.php`, `app/Services/Inbox/TranscriptSync.php`, `app/Livewire/Inbox/Transcript.php`
- Test: `tests/Feature/Livewire/InboxQueryCountTest.php`, `tests/Feature/Inbox/TranscriptSyncTest.php` (e os que chamarem as
  assinaturas antigas: `codegraph_explore` nos nomes abaixo mostra os chamadores)

**Interfaces:**
- Produces (assinaturas novas; o ticket já vem lido com `readableBy`, a autorização não muda):
  - `TranscriptQuery::opening(Ticket $ticket): array`
  - `TranscriptQuery::more(Ticket $ticket, ?array $from): array`
  - `TranscriptQuery::older(Ticket $ticket, array $from, int $page = self::PAGE): ?array`
  - `TranscriptQuery::noteSignatures(?Ticket $ticket, array $pages): array` (nulo = todas `"0:0"`, como hoje)
  - `TranscriptSync::run(User $viewer, ?Ticket $ticket, array $state, array $payload, bool $all = false, bool $liveListens = false): array`
    (nulo = o ramo "ticket ilegível" de hoje); o `TranscriptSync` deixa de receber `TicketLookup`.
- `range()` continua com `(User, int, ...)`: cada página é componente próprio e lê o seu ticket.

- [ ] **Step 1: RED.** Baixar os números de abrir, "Ver anteriores" e mensagem nova em `InboxQueryCountTest` para o alvo (uma leitura de
  ticket no casco por requisição; uma chamada de `more` no `loadOlder`). Rodar: FAIL.
- [ ] **Step 2: Implementar.** No `Transcript`, cada ação lê `TicketLookup::readable` uma vez e passa o ticket adiante (`open`,
  `loadOlder`, `handleEvent` → `markSeenByAgent` e `sync`, `render`). No `loadOlder`, guardar o `more` calculado numa propriedade privada
  que o `render` da mesma requisição reaproveita (C3). Ticket nulo segue os ramos de hoje (casco vazio, sem 404).
- [ ] **Step 3: Rodar.** `InboxQueryCountTest`, `TranscriptSyncTest`, `TranscriptShellTest`, `TranscriptShellEventsTest`,
  `InboxTranscriptTest`. Expected: PASS, incluindo `test_ticket_ilegivel_esvazia_o_casco`.
- [ ] **Step 4: Commit.** `refactor: o casco da conversa lê o ticket uma vez por requisição`

### Task 7: A abertura da conversa mora no TranscriptSync (C7, C8, C9, C4, C5)

**Files:**
- Modify: `app/Services/Inbox/TranscriptSync.php`, `app/Livewire/Inbox/Transcript.php`, `app/Livewire/Inbox/TranscriptPage.php` (C9)
- Test: `tests/Feature/Inbox/TranscriptSyncTest.php`

**Interfaces:**
- Consumes: as assinaturas da Tarefa 6.
- Produces: `TranscriptSync::open(User $viewer, ?Ticket $ticket): array{state: State, newestNoteId: int}`. A constante `TS` fica só no
  `TranscriptSync`. No `Transcript`: `private function state(): array` (lê as 8 chaves) e `private function apply(array $state): void`
  (grava), e `private function user(): User` (como `Inbox::user`).

- [ ] **Step 1: Caracterização (nasce verde).** Em `TranscriptSyncTest`:

```php
public function test_abrir_devolve_o_estado_que_o_casco_montava(): void
// ticket com 60 mensagens e 1 nota; o estado de open() tem: 2 páginas (from/to iguais aos de hoje), nextPage 3, newestId = maior id,
// seenUpdates = [], canReply true, day = hoje no fuso de exibição, empty false, newestNoteId = id da nota
public function test_abrir_ticket_ilegivel_devolve_estado_vazio(): void
```

Escrever o primeiro contra o código de hoje (montar o `Transcript` e ler as propriedades) e só então trocar para `open()`.

- [ ] **Step 2: Implementar.** Mover o corpo de `Transcript::open` para `TranscriptSync::open`; `seenUpdates` com
  `get(['id', 'updated_at'])` (C4); `status()` com `select(['id', 'sent_at', 'updated_at'])` (C5). O `Transcript` só aplica.
- [ ] **Step 3: Rodar.** `TranscriptSyncTest`, `TranscriptShellTest`, `TranscriptShellEventsTest`, `TranscriptPageTest`,
  `InboxQueryCountTest`. Expected: PASS.
- [ ] **Step 4: Commit.** `refactor: a abertura da conversa mora no TranscriptSync`

### Task 8: O Desfazer da nota lê o ticket uma vez (N1)

**Files:**
- Modify: `app/Services/Inbox/TicketNoteTrash.php`, `docs/superpowers/menores-pendentes.md` (tirar o item do `find` duplicado)
- Test: `tests/Feature/Inbox/TicketNoteTrashTest.php` (ou o arquivo que tiver `test_desfazer_sem_token_salvo_nao_le_o_ticket`)

- [ ] **Step 1: RED.** `test_desfazer_le_o_ticket_uma_vez`: contar as consultas a `tickets` no `restore` com token válido; esperado 1. FAIL (2).
- [ ] **Step 2: Implementar.** `touchTicket(Ticket $ticket): void`; o `restore` passa o que leu; o `delete` lê uma vez e passa.
- [ ] **Step 3: Rodar o arquivo.** Expected: PASS.
- [ ] **Step 4: Commit.** `refactor: o Desfazer da nota lê o ticket uma vez`

### Task 9: Apagar nota exige ler o ticket (C10, D-L12)

**Files:**
- Modify: `app/Livewire/Inbox/TranscriptPage.php` (`deleteNote`)
- Test: `tests/Feature/Livewire/TranscriptPageTest.php`

- [ ] **Step 1: Teste que falha.** `test_autor_que_nao_le_mais_o_ticket_nao_apaga_a_nota`: atendente autor da nota, ticket transferido para
  setor que ele não cobre e não é dele; `call('deleteNote', $noteId)`: a nota continua no banco e nenhum toast.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.** Antes do `find`: `if (! app(TicketLookup::class)->canSee($this->user(), $this->ticketId)) { return; }`.
- [ ] **Step 4: Rodar o arquivo.** Expected: PASS.
- [ ] **Step 5: Commit.** `fix: apagar nota exige que o autor ainda leia o ticket`

### Task 10: Gravar áudio não redesenha a conversa (L1)

**Files:**
- Modify: `app/Livewire/Inbox/Concerns/ComposesMessages.php:235`
- Test: `tests/Feature/Inbox/InboxVoiceTest.php`

- [ ] **Step 1: RED.** `test_aviso_de_gravacao_nao_redesenha`: `call('recording', true, $id)` e
  `$this->assertArrayNotHasKey('html', $component->effects)` (padrão de `ContactCardTagsTest:127`). FAIL.
- [ ] **Step 2: Implementar.** `#[Renderless]` no `recording`, como no `typing`.
- [ ] **Step 3: Rodar** `InboxVoiceTest` e `AgentTypingTest`. Expected: PASS.
- [ ] **Step 4: Commit.** `refactor: o aviso de gravação não redesenha a conversa`

### Task 11: Mudança de etiqueta só redesenha o que mudou (L2, L3)

**Files:**
- Modify: `app/Livewire/Inbox/Queue.php`, `app/Livewire/Inbox/NewConversation.php` (`tagsChanged`)
- Test: `tests/Feature/Livewire/QueueRenderCountTest.php`, `tests/Feature/Livewire/ContactTagsEverywhereTest.php`

- [ ] **Step 1: Testes que falham.**
  - `test_tags_changed_sem_mudanca_visivel_nao_redesenha_a_fila`: Queue desenhada; `dispatch('echo-private:inbox,.tags.changed')` sem
    nada mudar: sem `html` nos efeitos.
  - `test_tags_changed_com_etiqueta_renomeada_redesenha_a_fila`: renomear uma etiqueta de um cartão e despachar: com `html`.
  - `test_tags_changed_sem_lista_de_contatos_nao_redesenha_a_nova_conversa`: `NewConversation` com busca vazia e sem contato: sem `html`.
- [ ] **Step 2: Rodar e ver falhar** (os dois "sem `html`").
- [ ] **Step 3: Implementar.**
  - `Queue::tagsChanged()` (sobrepõe o do trait, com o mesmo `#[On('echo-private:inbox,.tags.changed')]`): `forgetMissingTag()` e, se
    `unchanged()`, `skipRender()`. O digest já tem `tagId` e as duas listas de etiquetas.
  - `NewConversation::tagsChanged()`: `skipRender()` quando `$this->contactId === null && mb_strlen(trim($this->search)) < 2` (a janela
    não desenha nenhum contato).
- [ ] **Step 4: Rodar** os dois arquivos e `tests/Feature/Livewire/ContactLiveTest.php`. Expected: PASS.
- [ ] **Step 5: Commit.** `refactor: mudança de etiqueta só redesenha a Fila e a Nova conversa quando algo visível muda`

### Task 12: Etiquetas da conversa sem leitura e redesenho a mais (L4, L5)

**Files:**
- Modify: `app/Livewire/Inbox/TicketTags.php`
- Test: `tests/Feature/Livewire/TicketTagsTest.php`, `tests/Feature/Livewire/InboxQueryCountTest.php`

**Interfaces:**
- Produces: `#[Locked] public string $signature = ''` (sha1 dos ids aplicados, dos disponíveis e do `editable`); os dados da view lidos
  uma vez por requisição numa propriedade privada (como `Queue::read`).

- [ ] **Step 1: RED.**
  - `test_ticket_updated_sem_mudanca_nas_etiquetas_nao_redesenha`: sem `html` nos efeitos.
  - `test_ticket_updated_com_etiqueta_nova_redesenha`: com `html`.
  - Baixar `test_etiquetas_contam_consultas` em uma consulta (o `mount` sem leitura).
- [ ] **Step 2: Implementar.** `mount` não lê o ticket (o 404 sai do `render` da mesma requisição; conferir que o teste de 404 existente
  segue verde). `refresh` com payload do próprio ticket compara a assinatura e pula; reconexão e `tags.changed` também passam pela
  assinatura.
- [ ] **Step 3: Rodar** `TicketTagsTest`, `TicketDetailsBlocksTest`, `RenderIfAnyCallRendersTest`, `InboxQueryCountTest`. Expected: PASS.
- [ ] **Step 4: Commit.** `refactor: as etiquetas da conversa só redesenham quando mudam`

### Task 13: Teto de 100 caracteres na busca (L12, D-L12)

**Files:**
- Modify: `app/Livewire/Inbox/Queue.php`, `app/Livewire/Inbox/NewConversation.php`
- Test: `tests/Feature/Livewire/InboxQueueSearchTest.php` (ou o arquivo da busca da Fila que existir), `tests/Feature/Livewire/NewConversationModalTest.php`

- [ ] **Step 1: Testes que falham.** `test_busca_corta_em_100_caracteres` nos dois: `set('search', str_repeat('a', 5000))` →
  `assertSame(100, mb_strlen($component->get('search')))` e status 200.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.** `updatedSearch(): void { $this->search = mb_substr($this->search, 0, 100); }` nos dois, com a constante
  `private const SEARCH_MAX = 100` em cada componente.
- [ ] **Step 4: Rodar.** Expected: PASS.
- [ ] **Step 5: Commit.** `fix: a busca da Fila e da Nova conversa corta em 100 caracteres`

### Task 14: Painel de Transferir/Encerrar travado (L6, D-L6)

**Files:**
- Modify: `app/Livewire/Inbox/Inbox.php:47`
- Test: `tests/Feature/Livewire/InboxPanelSelectsTest.php`

- [ ] **Step 1: Teste que falha.** `test_painel_forjado_pelo_navegador_e_recusado`: `set('panel', 'close')` →
  `expectException(CannotUpdateLockedPropertyException::class)` (conferir o nome da exceção em `vendor/livewire/livewire/src/Features/SupportLockedProperties`).
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.** `#[Locked]` em `$panel`.
- [ ] **Step 4: Rodar** o arquivo, `InboxHeaderTest`, `CloseWithSummaryTest`. Expected: PASS (`openPanel`/`closePanel` escrevem no servidor).
- [ ] **Step 5: Commit.** `fix: o painel de Transferir e Encerrar não abre por valor forjado`

### Task 15: Um texto só ao perder o Assumir (L9, D-L9)

**Files:**
- Modify: `app/Services/Inbox/ReplyClaim.php`, `app/Livewire/Inbox/Inbox.php` (`claim`)
- Test: `tests/Feature/Livewire/InboxPendingTest.php` (ou onde o Assumir é testado), `tests/Feature/Inbox/ClaimOnReplyTest.php`

**Interfaces:**
- Produces: `ReplyClaim::lost(Ticket $ticket): string` (o texto de hoje do `claim`, a partir de `$ticket->assignee`); `claim()` o usa.

- [ ] **Step 1: Teste que falha.** `test_quem_perde_o_assumir_ve_o_nome_de_quem_ficou`: Maria assume; o outro atendente chama `claim` →
  `assertSet('notice', 'Maria assumiu esta conversa antes de você.')`. E `test_assumir_recusado_sem_responsavel_avisa_outra_pessoa`:
  ticket devolvido ao bot (pendente) → `'Outra pessoa assumiu esta conversa antes de você.'`.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.** `Inbox::claim`: o `can('claim')` fica; `notice = can ? app(ReplyClaim::class)->claim($user, $ticket) : app(ReplyClaim::class)->lost($ticket)`;
  `queue-reveal` só quando `notice === null`.
- [ ] **Step 4: Rodar** os dois arquivos e `InboxClosedTabTest`. Expected: PASS.
- [ ] **Step 5: Commit.** `fix: perder o Assumir mostra o mesmo aviso do envio`

### Task 16: Leituras e guardas repetidos do Inbox (S1/S9, L7, L8)

**Files:**
- Modify: `app/Livewire/Inbox/Inbox.php`, `app/Livewire/Inbox/Concerns/ComposesMessages.php` (`readableTicket`),
  `app/Services/Inbox/TicketLookup.php` (`handoff`)
- Test: `tests/Feature/Livewire/InboxQueryCountTest.php`

**Interfaces:**
- Produces: `TicketLookup::handoff(User $user, Ticket $ticket): array{notice: ?string, draft: ?string}`; no `Inbox`,
  `private function open(Ticket $ticket): void` (o corpo do `select` depois do `authorize`), chamado por `select`, `mount` e `goBack`.

- [ ] **Step 1: RED.** Baixar `test_abrir_por_link_conta_consultas` em 3 (`canSee`, `findOrFail` e `authorize` do `select`, `findOrFail` do
  `handoff` viram uma leitura `readable`). FAIL.
- [ ] **Step 2: Implementar.**
  - `mount` e `goBack`: `readable()` uma vez; nulo não abre (como hoje); senão `open($ticket)`; o `mount` passa o mesmo ticket ao `handoff`.
  - `select` mantém `findOrFail` + `authorize('view')` (403 continua 403) e chama `open`.
  - L7: `readableTicket()` usa `$this->lookup()->readable(...)`, mantendo o `findOrFail` do 404 e o aviso.
  - L8: `private function closedNotice(Ticket $ticket): bool` (põe `ALREADY_CLOSED` e devolve verdadeiro) nos três lugares;
    `toggleAutoClosePause` e `toggleSlaAlarm` chamam um privado comum com o setter e o texto de conflito.
- [ ] **Step 3: Rodar** `InboxQueryCountTest`, `InboxHeaderTest`, `NewConversationModalTest`, `CloseWithSummaryTest`, `ClaimOnReplyTest`.
  Expected: PASS.
- [ ] **Step 4: Commit.** `refactor: o Inbox lê o ticket uma vez ao abrir e junta os guardas repetidos`

### Task 17: Consultas da Fila e da Nova conversa (S3, S5, S7, S8)

**Files:**
- Modify: `app/Services/Inbox/TicketQueueQuery.php:50-51`, `app/Services/Inbox/NewConversationChoices.php` (`defaults`),
  `app/Services/Inbox/TicketPanel.php` (`receivingStatuses`), `app/Models/Sector.php` (`scopeReceivingTickets`), `app/Enums/SectorStatus.php`,
  `app/Services/Inbox/TicketLookup.php` (`closedAmong`)
- Test: `tests/Feature/Livewire/InboxQueryCountTest.php`, `tests/Feature/Livewire/NewConversationModalTest.php`

**Interfaces:**
- Produces: `SectorStatus::receiving(): list<string>` (os valores com `receivesTickets()`), usado pelo `scopeReceivingTickets` e pela
  regra de `transferRules`; `TicketPanel::receivingStatuses()` sai.

- [ ] **Step 1: RED.** Baixar `test_fila_conta_consultas` em 1 (as duas listas de etiquetas numa consulta). FAIL.
- [ ] **Step 2: Implementar.**
  - S3: `Tag::query()->get()` uma vez; `contactTags`/`ticketTags` por `where('scope', ...)` em memória, cada uma com `sortedByName`.
  - S5: `latest('opened_at')->value('channel_id')`; canais ativos com `get(['id'])`.
  - S7: `SectorStatus::receiving()` como fonte das três.
  - S8: `closedAmong` direto (`get(['id'])->map(...)->values()->all()`, a forma que o Larastan aceita).
- [ ] **Step 3: Rodar** `InboxQueryCountTest`, `NewConversationModalTest`, `TicketQueueQueryCountsTest`, `InboxQueuePreviewTest`,
  `QueueDigestTest` e os testes de Transferir (`codegraph_explore transferRules` mostra quais). Expected: PASS.
- [ ] **Step 4: Commit.** `refactor: menos consultas nas listas da Fila e da Nova conversa`

---

## Depois das tarefas (portões 6 e 7)

- Revisão do branch da 1c (`54df9604..HEAD`) pelo `revisor-final`.
- Portão 7: Pint, PHPStan, PHPMD, `node --test tests/js`, `npm run build`, a suíte com Redis.
- `conferente-visual` no servidor local (dimetal_local, porta 8123), 720p, 1080p, 2K e celular 390x844 e 360x800: Review Focus 1, 2 e 3;
  o selo de quem espia; o painel; o desvio do "Ver anteriores" com e sem imagem.
