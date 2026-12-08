# Simplificar a Inbox 1e (JS do composer, menu e áudio) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Corrigir os bugs aprovados do gravador, da bandeja, do seletor de emoji, do menu, do player, da transferência e do SLA, e simplificar o JS do composer, do menu e do áudio sem mudar o observável.

**Architecture:** Mudanças dentro dos arquivos atuais (abordagem 1). Os módulos sem teste JS (`voice-recorder.js`, `attachTray`, `emojiPicker`) ganham primeiro um teste de caracterização no padrão de `tests/js/audio-player.test.mjs` (fábrica capturada de `window.Alpine.data`, `$wire`/`$nextTick`/navegador falsos); os REDs dos bugs vêm depois, no mesmo arquivo de teste.

**Tech Stack:** Laravel 13, Livewire 4.4 (`$wire.metodo()` resolve com o valor devolvido pelo PHP), Alpine no build CSP, `node --test`, PHPUnit com PostgreSQL 18.

**Spec:** `docs/superpowers/specs/2026-12-08-simplificar-inbox-js-design.md` (levantamentos em `.superpowers/sdd/2026-12-08-simplificar-inbox-js/levantamento-*.md`).

## Global Constraints

- Mesmo HTML, eventos, payload do Livewire, HTTP e banco fora dos itens marcados "muda comportamento: sim" na spec.
- Nunca afrouxar phpstan, phpmd, pint, CI; nada de `@phpstan-ignore`/`@SuppressWarnings`.
- Alpine no build CSP: toda expressão de atributo nova passa por `tests/Unit/AlpineCspSubsetTest.php` (uma instrução por `x-on`).
- Nenhum nome público renomeado (método chamado por Blade/JS, evento, propriedade lida no Blade).
- Preservar os comentários de porquê; apagar só comentário falso ou que repete o código.
- Um commit por tarefa, em português, prefixo `fix:`/`refactor:`/`test:`/`docs:`, rodapé `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` (ou o modelo que fez o commit).
- Textos exatos: `Não foi possível enviar o áudio. Tente de novo.` (já existe em `voice-recorder.js`), `` `Não foi possível enviar ${file.name}.` `` (C-1).
- Testes: `node --test tests/js/<arquivo>.test.mjs`; PHP: `php artisan test --filter=<Classe>` (nunca dois `php artisan test` ao mesmo tempo; `pg-test` na 5432).
- O item que a tarefa resolve sai de `docs/superpowers/menores-pendentes.md` no mesmo commit.

## Review Focus

1. Envio de voz com a pergunta "Enviar mesmo assim?" pendente: o retorno `false` de `sendVoice` não pode derrubar o diálogo (o JS olha `confirmSendQuestion` antes do retorno). Teste na Tarefa 1.
2. Envio de voz que assume e dá certo: a resposta troca a chave do rodapé e o Alpine chama `destroy()` → `discard()` logo depois do `true`; nada pode lançar nem reenviar. Teste na Tarefa 1 (`destroy` depois do envio é inofensivo).
3. Colar **texto** no modo Nota continua normal (sem `preventDefault`), só arquivo é ignorado. Teste na Tarefa 3.
4. Transação repetida não duplica efeito: um `transferred`, um `bot_ended_by_team`, um `TicketQueued`/aviso. Teste na Tarefa 10.
5. SLA: conversa sem SLA (encerrada ou sem prazo) mantém o invólucro vazio e a chave muda com o ticket. Teste na Tarefa 11.

---

### Task 1: Gravador — arnês de teste, `sendVoice` devolve `bool` (M-4/A-1) e falha de rede no envio (A-3)

**Files:**
- Create: `tests/js/voice-recorder.test.mjs`
- Modify: `resources/js/voice-recorder.js:169-205` (`send`)
- Modify: `app/Livewire/Inbox/Concerns/ComposesMessages.php:281-323` (`sendVoice`)
- Modify: `tests/Feature/Inbox/ClaimOnReplyTest.php` (perto das linhas 120-156 e 273-285, que já cobrem a corrida e o erro)
- Modify: `DESIGN.md:350`; `docs/superpowers/menores-pendentes.md` (sai a linha "Revisão final M-4")

**Interfaces:**
- Produces: `public function sendVoice(int $ticketId, ?int $anchorId = null, bool $confirmed = false): bool` — `true` = nada mais a fazer (saiu; ticket ilegível; sem arquivo; gravação de outra conversa); `false` = a gravação ficou à espera (pergunta de resposta concorrente feita, assumir perdido, erro em `voice`: arquivo inválido ou teto de envios).
- Produces: `tests/js/voice-recorder.test.mjs` com um construtor `novo({ wire })` que monta o objeto `voiceRecorder` com `$wire` falso (`$upload(name, file, ok, err, progress)` chama `ok()`; `sendVoice` e `dismissSendQuestion` configuráveis; `recording` registra chamadas) e globais falsos de `navigator.mediaDevices`, `MediaRecorder`, `URL.createObjectURL/revokeObjectURL`, `File`, `Blob`. A Tarefa 2 reusa este arnês.

- [ ] **Step 1: Caracterização (verde por desenho)** — testes do comportamento atual que não muda: `start()` sem `getUserMedia` dá `error = 'Este navegador não grava áudio.'`; `send()` com `sendVoice` que resolve e `confirmSendQuestion` nulo chama `discard()` (`phase === 'idle'`, `blob === null`); `destroy()` em `idle` não chama `$wire.recording`. Rodar: `node --test tests/js/voice-recorder.test.mjs` → PASS. Anotar no ledger que nasceu verde.
- [ ] **Step 2: RED JS** — `test('envio recusado pelo servidor mantém a prévia')`: `sendVoice` resolve `false`, `confirmSendQuestion` nulo → depois do `send()`, `phase === 'preview'`, `blob !== null`, `sending === false`. E `test('falha de rede no sendVoice destrava a prévia')`: `sendVoice` rejeita → `sending === false`, `error === 'Não foi possível enviar o áudio. Tente de novo.'`, `phase === 'preview'`. E `test('com a pergunta pendente o retorno falso não pula o diálogo')` (Review Focus 1): `sendVoice` resolve `false` e `confirmSendQuestion = 'x'`; `askConfirm` não é importável sem DOM, então o teste confere só que `discard` não foi chamado e que o fluxo chegou ao ramo da pergunta (stub do módulo `confirm-dialog.js` pelo mesmo truque de import do arnês, ou testar via `dismissSendQuestion` chamado quando `askConfirm` devolve `false`; o implementador escolhe a forma mais simples que prove o ramo). E `test('destroy depois de um envio que deu certo é inofensivo')` (Review Focus 2).
- [ ] **Step 3: Rodar** `node --test tests/js/voice-recorder.test.mjs` → os dois primeiros FAIL (hoje descarta e trava).
- [ ] **Step 4: RED PHP** em `ClaimOnReplyTest`: `sendVoice` devolve `false` na corrida perdida do assumir e no erro de arquivo/teto; `true` no envio que sai. Rodar `php artisan test --filter=ClaimOnReplyTest` → FAIL (hoje `void` devolve `null`).
- [ ] **Step 5: Implementar** — `sendVoice(): bool` com os retornos do contrato acima (o `claimedVoice` já distingue a corrida; o erro em `voice` precisa devolver `false` também: o `claimedVoice` pode passar a devolver se houve erro, ou o `sendVoice` lê `$this->getErrorBag()->has('voice')`; escolha do implementador, sem mudar o que é gravado). No JS: `send()` guarda o retorno; após a pergunta (mesma ordem de hoje), só chama `discard()` com `true`; com `false`, `sending = false` e prévia mantida; `try/catch` em volta das chamadas de `$wire` dentro do callback de sucesso, com o texto exato do A-3.
- [ ] **Step 6: DESIGN.md:350** — trocar "e o rascunho, os anexos e a gravação ficam como estavam" por texto que diga: o rascunho e os anexos ficam; a gravação fica quando o envio é recusado, e some quando alguém assume a conversa durante a gravação (colega ou o próprio atendente). Tirar a linha do M-4 do `menores-pendentes.md`.
- [ ] **Step 7: Rodar** `node --test tests/js/voice-recorder.test.mjs` e `php artisan test --filter='ClaimOnReplyTest|InboxConcurrentReplyTest'` → PASS.
- [ ] **Step 8: Commit** `fix: a gravação recusada pelo servidor fica na prévia e a falha de rede não trava o envio`

### Task 2: Gravador — início duplo e destruição durante o pedido do microfone (A-2)

**Files:**
- Modify: `resources/js/voice-recorder.js:46-100` (`start`), `:225-227` (`destroy`)
- Test: `tests/js/voice-recorder.test.mjs`

**Interfaces:**
- Consumes: o arnês `novo({ wire })` da Tarefa 1, com `getUserMedia` falso controlável (promessa resolvida à mão).
- Produces: propriedades novas declaradas no objeto: `starting: false`, `destroyed: false`.

- [ ] **Step 1: RED** — `test('dois cliques no microfone abrem um só stream')`: chamar `start()` duas vezes antes de resolver o `getUserMedia` → `getUserMedia` chamado 1 vez, um `MediaRecorder` criado. `test('destruído durante o pedido de permissão não grava nem avisa')`: `start()`, `destroy()`, resolver o `getUserMedia` → as faixas do stream recebem `stop()`, nenhum `MediaRecorder`, `$wire.recording` nunca chamado com `true`, `timer` e `beat` nulos.
- [ ] **Step 2: Rodar** `node --test tests/js/voice-recorder.test.mjs` → FAIL.
- [ ] **Step 3: Implementar** — `starting = true` antes do `await getUserMedia`; o guarda do começo sai se `phase !== 'idle' || starting`; depois do `await`, `starting = false` e, se `destroyed` ou `phase !== 'idle'`, liberar o stream e sair; `destroy()` liga `destroyed = true` antes do `discard()`. Os caminhos de erro (`catch` e navegador sem MIME) também desligam `starting`.
- [ ] **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `fix: o gravador não abre dois microfones nem avisa "gravando" depois de sair da tela`

### Task 3: Bandeja de anexos — arnês, erro de upload (C-1) e nota sem anexo (C-2)

**Files:**
- Create: `tests/js/attach-tray.test.mjs`
- Modify: `resources/js/attach-tray.js:30-70`
- Read first: `resources/views/livewire/inbox/partials/composer.blade.php:40-60` (confirmar que o `x-data="attachTray"` está dentro do escopo do `composerMode`, de onde vem `mode`)

**Interfaces:**
- Consumes: `mode` do escopo pai (`composerMode`: `'reply' | 'note'`).
- Produces: nada novo para outras tarefas.

- [ ] **Step 0: Conferir C-2 no navegador** (servidor local na 8123 com `AmbienteDeTesteSeeder`, ou o controlador confere): no modo Nota, colar uma imagem põe arquivo na bandeja? Registrar o resultado no relatório. A tarefa segue de qualquer forma (o código não lê `mode`).
- [ ] **Step 1: Caracterização** — `addFiles` com arquivo acima de 16 MB dá `notice = 'O arquivo x.bin passa de 16 MB.'` e não chama `$upload`; arquivo aceito chama `commitUpload(ticketId)` e despacha `attachments-changed`. PASS (verde por desenho).
- [ ] **Step 2: RED** — `test('falha no upload avisa o nome do arquivo')`: `$upload` chama o callback de erro → `notice === 'Não foi possível enviar foto.png.'`, `uploading === 0`. `test('no modo Nota colar arquivo é ignorado')`: `mode = 'note'`, `paste` com `clipboardData.files` de 1 arquivo → `$upload` não chamado e `preventDefault` não chamado. `test('no modo Nota arrastar arquivo é ignorado')`: `drop` → `dragging === false`, `$upload` não chamado. `test('no modo Nota colar texto segue normal')` (Review Focus 3): `clipboardData.files` vazio → `preventDefault` não chamado.
- [ ] **Step 3: Rodar** `node --test tests/js/attach-tray.test.mjs` → os três primeiros REDs FAIL.
- [ ] **Step 4: Implementar** — callback de erro do `$upload`: `this.notice = \`Não foi possível enviar ${file.name}.\`` e `resolve()`; `paste` e `drop` saem cedo com `this.mode === 'note'` (o `drop` ainda zera `dragging`). O `notice` com mais de um erro mostra o último (igual ao de 16 MB).
- [ ] **Step 5: Rodar** → PASS.
- [ ] **Step 6: Commit** `fix: upload que falha avisa e a nota não recebe anexo colado nem arrastado`

### Task 4: Seletor de emoji — duas aberturas na primeira carga (C-3)

**Files:**
- Create: `tests/js/emoji-picker.test.mjs`
- Modify: `resources/js/emoji-picker.js:26-31`

**Interfaces:**
- Produces: propriedade declarada `loading: null` (a promessa da carga).

- [ ] **Step 1: Caracterização + RED** — o `import('emoji-picker-element')` não roda em `node --test`: o teste troca o carregador. Extrair a carga para um método do objeto (`load()`, que devolve `{ Picker, i18n }`) e substituí-lo no teste. Caracterização: `pick('')` não fecha; `pick('😀')` fecha e despacha `emoji-insert`. RED: `test('dois show() durante a carga criam um seletor só')`: `load` pendente, chamar `show()` duas vezes, resolver → um `Picker` criado e um `appendChild`.
- [ ] **Step 2: Rodar** `node --test tests/js/emoji-picker.test.mjs` → o RED FAIL.
- [ ] **Step 3: Implementar** — `this.loading ??= this.load()`; `show()` aguarda `this.loading` e só cria o `Picker` se `this.picker === null`.
- [ ] **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `fix: o seletor de emoji não aparece em dobro na primeira abertura lenta`

### Task 5: Menu de contexto — fechamento na janela da abertura (MN-1), área de rolagem (MN-2) e parâmetros sem uso (MN-3)

**Files:**
- Modify: `resources/js/conversation-context-menu.js:150, 305-350, 417-423, 561-568`
- Modify: `resources/js/menu-placement.js:11, 30, 44`
- Test: `tests/js/conversation-menu-state.test.mjs` (já monta o componente Alpine; usar o mesmo padrão), `tests/js/menu-placement.test.mjs`

**Interfaces:**
- Produces: método `scrollArea()` no componente: devolve `this.$root.closest('.overflow-y-auto')?.getBoundingClientRect() ?? null`.
- Produces: `placeMenu({ button, menuWidth, menuHeight, area, viewportWidth, viewportHeight })`, `placeBar({ button, barWidth, barHeight, out, viewportWidth })`, `placeFloaters({ bubble, out, round, area, viewportWidth })` — sem os parâmetros posicionais `margin`, `gap`, `size`, `inset` (usam as constantes do módulo).

- [ ] **Step 1: RED MN-1** — em `conversation-menu-state.test.mjs`: `test('fechar logo depois de abrir não deixa o menu aberto invisível')`: `openActions(...)`, `closeActions()` antes do 1º `$nextTick` resolver, deixar resolver → `actionsOpen === false`.
- [ ] **Step 2: Rodar** `node --test tests/js/conversation-menu-state.test.mjs` → FAIL.
- [ ] **Step 3: Implementar MN-1** — depois do 1º `await this.$nextTick()`, `if (seq !== this.openSeq) return;` antes de `this.actionsOpen = true`.
- [ ] **Step 4: MN-2 e MN-3** — `scrollArea()` nos quatro pontos; tirar os parâmetros posicionais de `menu-placement.js` (confirmar antes que nenhuma chamada em `resources/js` nem em `tests/js` passa o 2º argumento).
- [ ] **Step 5: Rodar** `node --test tests/js/conversation-menu-state.test.mjs tests/js/conversation-context-menu.test.mjs tests/js/menu-placement.test.mjs tests/js/context-menu-rule.test.mjs` → PASS.
- [ ] **Step 6: Commit** `fix: o menu da bolha não fica aberto invisível; a área de rolagem é lida num lugar só`

### Task 6: Player de áudio — blob depois de sair da tela (A-8) e `seekKey` pelo `seekTo` (A-7)

**Files:**
- Modify: `resources/js/audio-player.js:156-168` (`destroy`), `:184-220` (`prepare`), `:323-337` (`seekKey`)
- Test: `tests/js/audio-player.test.mjs`

**Interfaces:**
- Produces: propriedade declarada `gone: false`.

- [ ] **Step 1: RED A-8** — `test('destruído durante o download não cria o blob')`: `fetch` falso pendente, `prepare()`, `destroy()`, resolver o `arrayBuffer` → `URL.createObjectURL` não chamado e nada decodificado.
- [ ] **Step 2: Rodar** `node --test tests/js/audio-player.test.mjs` → FAIL.
- [ ] **Step 3: Implementar** — `destroy()` liga `gone = true`; `prepare()` sai depois do `await` se `gone`. `seekKey` passa a chamar `this.seekTo((this.current + step) / this.duration)` dentro do mesmo guarda; os testes de `seekKey` existentes (linhas ~138-175) ficam como estão.
- [ ] **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `fix: o player que sai da tela no meio do download não guarda o arquivo; a tecla usa o mesmo seek do clique`

### Task 7: Conversor WebM→OGG — `channels` morto (A-6) e comentários falsos (A-5)

**Files:**
- Modify: `resources/js/webm-to-ogg.js:3, 12, 91-92, 123`
- Modify: `resources/js/voice-recorder.js:5-6`
- Test: `tests/js/webm-to-ogg.test.mjs:85, 106, 173`

- [ ] **Step 1: Ajustar o teste de estéreo** — o sintético deixa de pôr `0x9f` no `TrackEntry`; o caso estéreo passa a ter `OpusHead` com o byte 9 = 2. Rodar `node --test tests/js/webm-to-ogg.test.mjs` → PASS ainda com o código atual (o `OpusHead` já recusa).
- [ ] **Step 2: Apagar** `channels` do `ID`, o ramo das linhas 91-92 e o `(track.channels ?? 1) !== 1` da linha 123.
- [ ] **Step 3: Comentários** — `webm-to-ogg.js:3` e `voice-recorder.js:5-6`: o que não vira OGG é descartado e o atendente vê "Não foi possível preparar a gravação. Grave de novo." (o WebM não segue ao servidor).
- [ ] **Step 4: Rodar** `node --test tests/js/webm-to-ogg.test.mjs tests/js/voice-config.test.mjs tests/js/voice-recorder.test.mjs` → PASS.
- [ ] **Step 5: Commit** `refactor: o conversor de voz perde a leitura de canais que nunca acontecia e os comentários dizem o fluxo real`

### Task 8: Composer — `quickSlash` morto (C-5), escrita num método só (C-6), ids ativos derivados (C-7)

**Files:**
- Modify: `resources/js/composer-mode.js:77, 84, 90, 106-107, 210-245, 296-350, 357-440, 515-530`
- Test: `tests/js/composer-focus.test.mjs`, `tests/js/composer-quick-replies.test.mjs`, `tests/js/composer-insert.test.mjs`

**Interfaces:**
- Produces: método privado (por convenção, sem uso no Blade) `write(value, caret = null)`: põe `value` no campo, dispara `input` sintético com `bubbles: true`, `save(this.mode, value)`, `sync()`; com `caret` numérico, `setSelectionRange(caret, caret)` e `focus()`.
- Produces: `get quickActiveId()` = `this.quickItems[this.quickActive]?.domId ?? null` quando `quickOpen`, senão `null`; `get mentionActiveId()` análogo. Os nomes que o Blade usa não mudam (`listActiveId` continua).

- [ ] **Step 1: Verde antes** — `node --test tests/js/composer-focus.test.mjs tests/js/composer-quick-replies.test.mjs tests/js/composer-insert.test.mjs` → PASS (anotar contagem).
- [ ] **Step 2: C-5** — remover `quickSlash` (declaração e as duas escritas) e ajustar o comentário que o cita.
- [ ] **Step 3: C-6** — `insert`, `pickQuickReply`, `pickMention` e `addToNote` passam por `write()`; cada um só decide o texto e o caret.
- [ ] **Step 4: C-7** — trocar `mentionActiveId`/`quickActiveId` por getters e apagar as oito atribuições. Conferir em `resources/views` que nenhum Blade lê os dois nomes diretamente (só `listActiveId`).
- [ ] **Step 5: Rodar** os mesmos testes do Step 1 → PASS com a mesma contagem; `php artisan test --filter=AlpineCspSubsetTest` → PASS.
- [ ] **Step 6: Commit** `refactor: o composer escreve no campo por um caminho só e deriva os ids ativos das listas`

### Task 9: `dismissSendQuestion` sem render (C-4)

**Files:**
- Modify: `app/Livewire/Inbox/Concerns/ComposesMessages.php:357-361`
- Test: `tests/Feature/Inbox/InboxConcurrentReplyTest.php` (perto da linha 109)

- [ ] **Step 1: RED** — `test_cancelar_a_pergunta_nao_redesenha`: o método tem `#[Renderless]` (mesmo jeito que outro teste do projeto confere `#[Renderless]`, por reflexão do atributo ou pelo efeito: a resposta Livewire sem `html`; seguir o padrão já usado no repositório) e `confirmSendQuestion` volta a `null`.
- [ ] **Step 2: Rodar** `php artisan test --filter=InboxConcurrentReplyTest` → FAIL.
- [ ] **Step 3: Implementar** — `#[Renderless]` no método. Conferir em `resources/js/composer-mode.js` (`afterSend`) e `voice-recorder.js` que nada lê da resposta além de `$wire.confirmSendQuestion`.
- [ ] **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `refactor: cancelar a pergunta de envio não redesenha a Inbox`

### Task 10: Transferência e entrega repetem a transação no deadlock (M1)

**Files:**
- Modify: `app/Actions/Inbox/TransferTicket.php:29`, `app/Actions/Inbox/HandOverTicket.php:34`
- Create: `tests/Feature/Inbox/TransferDeadlockRetryTest.php`
- Modify: `docs/superpowers/menores-pendentes.md` (sai o primeiro item da seção 1b; o irmão "FOR UPDATE fora do pendente" fica)

**Interfaces:**
- Produces: nada novo; assinaturas iguais.

- [ ] **Step 1: RED** — `TransferDeadlockRetryTest` com `DatabaseTruncation` (a repetição só age na transação mais externa; `RefreshDatabase` a esconderia — ver `ClaimConcurrencyTest`). Cenário: ticket `pendente` com `BotSession` ativa. Antes da ação, `DB::beforeExecuting` que, na **primeira** query `update "bot_sessions"` (o `abandonByTeam`, ponto real do deadlock), lança `new QueryException('pgsql', $sql, $bindings, new PDOException('SQLSTATE[40P01]: Deadlock detected: 7 ERROR:  deadlock detected'))` (confirmar que `DetectsConcurrencyErrors::causedByConcurrencyError` reconhece a mensagem; ajustar o texto para o que ele reconhece). Casos: `test_transferir_repete_a_transacao_no_deadlock` (TransferTicket devolve `true`; um `ticket_events` `transferred`; um `bot_ended_by_team`; `Event::fake([TicketQueued::class])` despachado uma vez) e `test_entregar_repete_a_transacao_no_deadlock` (HandOverTicket; `Notification::fake()`, `TicketAssigned` enviado uma vez ao novo responsável; um `transferred`/`reassigned`).
- [ ] **Step 2: Rodar** `php artisan test --filter=TransferDeadlockRetryTest` → FAIL (a exceção sobe).
- [ ] **Step 3: Implementar** — `DB::transaction(function () ..., attempts: 3)` nos dois. Comentário curto do porquê (ordem de travas com o bot; o retry só age fora de transação).
- [ ] **Step 4: Rodar** `php artisan test --filter='TransferDeadlockRetryTest|HandOverTicketTest|RoutingActionsTest|ExpireSessionsTest'` → PASS.
- [ ] **Step 5: Commit** `fix: transferir e entregar repetem a transação quando o Postgres aborta por deadlock`

### Task 11: SLA do cabeçalho numa região viva por conversa (M7)

**Files:**
- Modify: `resources/views/livewire/inbox/partials/header.blade.php:18-31`
- Modify: `tests/Feature/Livewire/InboxHeaderTest.php:188-198` (`test_sla_vai_para_a_linha_de_baixo`)
- Modify: `docs/superpowers/menores-pendentes.md` (sai o item do SLA)

- [ ] **Step 1: RED** — novo `test_sla_fica_numa_regiao_viva_com_chave_da_conversa`: o pai do `[data-testid="header-sla"]` tem `role="status"`, `aria-live="polite"` e `wire:key="header-sla-{id}"`; e `test_regiao_do_sla_existe_sem_sla` (Review Focus 5): ticket encerrado ou sem `sla_due_at` → o invólucro existe, vazio. Ajustar `test_sla_vai_para_a_linha_de_baixo`: o XPath passa a `//*[@data-testid="header-line"]/preceding-sibling::*[@role="status"]/*[@data-testid="header-sla"]` e a asserção de `role` passa ao invólucro.
- [ ] **Step 2: Rodar** `php artisan test --filter=InboxHeaderTest` → FAIL.
- [ ] **Step 3: Implementar** — `<div wire:key="header-sla-{{ $ticket->id }}" role="status" aria-live="polite" class="contents">` em volta do `@if` do SLA; o `span` perde o `role="status"`. Comentário do porquê no padrão dos espectadores (`header.blade.php:48`): região sempre no DOM, chave por conversa para não anunciar a troca.
- [ ] **Step 4: Rodar** `php artisan test --filter='InboxHeaderTest|AlpineCspSubsetTest'` → PASS.
- [ ] **Step 5: Commit** `fix: o SLA do cabeçalho é anunciado ao mudar, sem anunciar a troca de conversa`

### Task 12: Teste de menções com mensagens na conversa (M4/T9c) e limpeza do T2/T9

**Files:**
- Modify: `tests/Feature/Inbox/NoteMentionTest.php:259-276`
- Modify: `docs/superpowers/menores-pendentes.md` (sai o T2 — resolvido no `5e8429ea`; o T9 fica reduzido ao residual M3 e ao destaque com `*`/`_`/`~`, ambos com `shortcut:`)

- [ ] **Step 1** — criar 2-3 mensagens com remetente no cenário do teste de "uma consulta". Rodar `php artisan test --filter=NoteMentionTest`. Se continuar `<= 2`, fica assim; se subir, a asserção passa a contar só a consulta de nomes (`where ... in` em `users` vinda do `NoteMentions`), não todo `from "users"`.
- [ ] **Step 2: Rodar** → PASS.
- [ ] **Step 3: Commit** `test: a contagem de consultas das menções vale com mensagens na conversa`

### Task 13: Barras da onda no "Ver anteriores" — documentar (A-4)

**Files:**
- Modify: `DESIGN.md` (seção da conversa/áudio, uma linha); `docs/superpowers/menores-pendentes.md` (o item das barras sai, com a causa registrada no DESIGN)

- [ ] **Step 1** — conferir no navegador (pode ficar para a Tarefa 14): tocar um áudio da página mais antiga e clicar "Ver anteriores"; o áudio para? As barras piscam?
- [ ] **Step 2** — uma linha no DESIGN.md: o "Ver anteriores" remonta a página que deixa de ser a primeira (chave `-l`, decisão C13), então os players dela se refazem (barras redesenhadas; o áudio que tocava ali para, se confirmado). Tirar o item do `menores-pendentes.md`.
- [ ] **Step 3: Commit** `docs: o remonte da página no Ver anteriores refaz os players dela`

### Task 14: Conferência visual (sem commit, salvo achado)

- [ ] Agente `conferente-visual` (sonnet, medium), servidor local na 8123 (`dimetal_local`, `AmbienteDeTesteSeeder`), resoluções 720p, 1080p, 2K, 390x844 e 360x800, tema claro e escuro onde houver cor:
  - gravador: clique duplo no microfone; prévia mantida quando o envio falha (forçar com rede offline no DevTools); sem "gravando" depois de trocar de conversa;
  - bandeja: upload que falha avisa; modo Nota ignora colar imagem e arrastar arquivo, e colar texto segue;
  - emoji abre uma vez; menu da bolha abre e fecha rápido sem ficar preso;
  - SLA: `role="status"`/`aria-live` no invólucro, chave muda ao trocar de conversa (sem anúncio na troca);
  - áudio no "Ver anteriores" (Tarefa 13).
- [ ] Achado vira correção com RED na tarefa dona, ou Ruling no ledger.
