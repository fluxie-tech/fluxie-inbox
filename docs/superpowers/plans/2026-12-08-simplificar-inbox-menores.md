# Simplificar a Inbox 1f (menores antes do PR) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Fechar os menores da Inbox escolhidos pelo dono (upload, voz sem envio em dobro, offline, travas, seed, "digitando…", ícones, registro do M2) antes do PR único.

**Architecture:** Mudanças pequenas nos arquivos atuais; nenhum arquivo novo de produção além do cenário do seed. Cada bug com RED antes do código, no teste JS (`node --test`, arnês de fábrica capturada de `window.Alpine.data`) ou PHP do próprio módulo.

**Tech Stack:** Laravel 13, Livewire 4.4 (`$wire.$upload(nome, arquivo, ok, erro, progresso, cancelado)`, `$wire.$cancelUpload(nome)`), Alpine CSP, Flux 2 (`<flux:icon.* variant="micro|mini">`), PHPUnit com PostgreSQL 18.

**Spec:** `docs/superpowers/specs/2026-12-08-simplificar-inbox-menores-design.md` (levantamento em `.superpowers/sdd/2026-12-08-simplificar-inbox-menores/levantamento.md`).

## Global Constraints

- Nada de afrouxar phpstan, phpmd, pint, CI; nada de `@phpstan-ignore`/`@SuppressWarnings`.
- Nenhum nome público renomeado; parâmetro novo opcional no fim pode.
- Alpine no build CSP: atributo novo passa no `tests/Unit/AlpineCspSubsetTest.php` (uma instrução por `x-on`).
- Textos exatos: `` `Não foi possível enviar ${file.name}.` `` (bandeja), `Não foi possível enviar o áudio. Tente de novo.` (gravador),
  `Essa mensagem já tinha saído.`, `O envio anterior ainda não terminou. Tente de novo em instantes.`
- Um commit por tarefa, em português, prefixo `fix:`/`refactor:`/`test:`/`docs:`, rodapé `Co-Authored-By: <modelo> <noreply@anthropic.com>`.
- O item que a tarefa resolve sai de `docs/superpowers/menores-pendentes.md` no mesmo commit.
- Testes JS restauram no `after` todo global que trocam (`navigator` é getter no Node: `Object.defineProperty`).

## Review Focus

1. Rede volta depois do cancelamento offline: o próximo upload do mesmo nome tem de começar (a fila do Livewire não pode ficar com item preso). Teste na Tarefa 3.
2. "Tente de novo" do áudio depois de um envio que saiu mas cuja resposta se perdeu: a prévia some com "Essa mensagem já tinha saído." e nada é reenviado. Teste na Tarefa 2.
3. Cliente volta a digitar logo depois do "parou": o "digitando…" novo, vindo ao vivo, aparece mesmo dentro dos 25 s. Teste na Tarefa 6.
4. Anexo e áudio ao mesmo tempo quando a rede cai: os dois soltam o estado (bandeja e gravador ouvem o mesmo evento). Teste nas Tarefas 3 (um por arquivo de teste).
5. Seed rodado duas vezes: continua com 2 canais e um ticket do cenário. Teste na Tarefa 5.

---

### Task 1: Bandeja — `commitUpload` que rejeita avisa e segue

**Files:**
- Modify: `resources/js/attach-tray.js` (~39-48)
- Test: `tests/js/attach-tray.test.mjs`
- Modify: `docs/superpowers/menores-pendentes.md` (sai o item do `commitUpload`, seção 1e)

- [ ] **Step 1: RED** — `test('commitUpload que rejeita avisa e segue para o próximo arquivo')`: `commitUpload` rejeita no 1º arquivo e resolve no 2º; `addFiles([a.png, b.png])` ⇒ `notice === 'Não foi possível enviar a.png.'`, `$upload` chamado 2 vezes, `attachments-changed` despachado, `uploading === 0`.
- [ ] **Step 2:** `node --test tests/js/attach-tray.test.mjs` → FAIL.
- [ ] **Step 3:** `catch` entre o `try` e o `finally` existentes, com o aviso.
- [ ] **Step 4:** `node --test tests/js/attach-tray.test.mjs` → PASS.
- [ ] **Step 5: Commit** `fix: a confirmação de um anexo que falha avisa e não para os outros`

### Task 2: Voz — código por gravação no `SendOnce`

**Files:**
- Modify: `resources/js/draft-store.js` (novo export), `resources/js/composer-mode.js:574`, `resources/js/voice-recorder.js` (`finish`, `discard`, `send`)
- Modify: `app/Livewire/Inbox/Concerns/ComposesMessages.php` (`sendVoice` + um método privado)
- Test: `tests/js/draft-store.test.mjs`, `tests/js/voice-recorder.test.mjs`, `tests/Feature/Livewire/InboxVoiceTest.php`
- Modify: `docs/superpowers/menores-pendentes.md` (sai o item do áudio em dobro)

**Interfaces:**
- Produces: `export function newSendKey(): string` em `draft-store.js` (UUID por `crypto.randomUUID`, com o mesmo fallback de hoje em `composer-mode.js:574`; casa com `^[A-Za-z0-9-]{1,64}$`).
- Produces: `sendVoice(int $ticketId, ?int $anchorId = null, bool $confirmed = false, ?string $sendKey = null): bool`.
- Produces: estado `voiceKey: null` no `voiceRecorder` (gerado em `finish()` junto da prévia, zerado em `discard()`); as duas chamadas de `sendVoice` passam `this.voiceKey` como 4º argumento.

- [ ] **Step 1: RED PHP** em `InboxVoiceTest` (padrão de `SendOnceTest` ~165-200):
  - `test_voz_com_a_mesma_chave_sai_uma_vez`: dois `sendVoice(id, null, false, 'k1')`, cada um com novo `upload('voice')` ⇒ 1 mensagem de mídia, a 2ª `assertReturned(fn ($r) => $r === true)`, `voice` nulo, `notice === 'Essa mensagem já tinha saído.'`.
  - `test_voz_com_chave_em_andamento_espera`: `SendOnce::first` pré-anotado sem `confirm` ⇒ retorno `false`, `assertHasErrors('voice')` com `O envio anterior ainda não terminou. Tente de novo em instantes.`, 0 mensagens, `voice` mantido.
  - `test_voz_que_falha_libera_a_chave`: arquivo inválido com `'k2'` ⇒ erro; depois arquivo válido com `'k2'` ⇒ envia.
  - `test_pergunta_concorrente_nao_gasta_a_chave`: `confirmed=false` com pergunta feita, depois `confirmed=true` com a mesma chave ⇒ envia.
- [ ] **Step 2:** `php artisan test --filter=InboxVoiceTest` → FAIL.
- [ ] **Step 3: PHP** — consumir a chave depois do `mustConfirmSend` e antes do `claimedVoice`; repetida ⇒ método privado com os dois ramos da spec; `release` quando perde o assumir, deixa erro em `voice` ou lança (e relança); `confirm` quando sai. Sem chave, igual a hoje.
- [ ] **Step 4: RED JS** — `draft-store.test.mjs`: `newSendKey()` casa com a regex e duas chamadas diferem. `voice-recorder.test.mjs` (arnês `emPrevia`): `sendVoice` rejeita e `send()` de novo ⇒ o 4º argumento é igual nas duas chamadas; `rerecord()` até nova prévia ⇒ diferente; `discard()` ⇒ `voiceKey === null`.
- [ ] **Step 5:** `node --test tests/js/draft-store.test.mjs tests/js/voice-recorder.test.mjs` → FAIL; implementar (o `composer-mode.js` passa a usar `newSendKey` no `nextSendKey`); → PASS.
- [ ] **Step 6:** `php artisan test --filter='InboxVoiceTest|SendOnceTest|ClaimOnReplyTest|InboxConcurrentReplyTest'`, `node --test tests/js`, pint, phpstan → verdes.
- [ ] **Step 7: Commit** `fix: o Tente de novo do áudio não envia a gravação duas vezes`

### Task 3: Rede caída — bandeja e gravador cancelam o upload preso

**Files:**
- Modify: `resources/js/attach-tray.js`, `resources/js/voice-recorder.js` (`send`)
- Modify: `resources/views/livewire/inbox/partials/composer.blade.php` (`x-data="attachTray"` ~46 e `x-data="voiceRecorder"` ~77)
- Test: `tests/js/attach-tray.test.mjs`, `tests/js/voice-recorder.test.mjs`, `tests/Unit/AlpineCspSubsetTest.php` (só rodar)
- Modify: `docs/superpowers/menores-pendentes.md` (sai o item do upload offline)

**Interfaces:**
- Consumes: `voiceKey` da Tarefa 2 (não muda no cancelamento).
- Produces: método `dropUploads()` nos dois componentes, ligado por `x-on:offline.window="dropUploads()"`.

- [ ] **Step 1: RED bandeja** — `$upload` mudo (guarda os callbacks, não chama nenhum) e `$cancelUpload(nome)` falso que chama o 6º callback guardado mais antigo:
  - `test('offline cancela o upload preso e avisa')`: `addFiles([a.png])` sem aguardar, `dropUploads()` ⇒ `uploading === 0`, `notice === 'Não foi possível enviar a.png.'`, `$cancelUpload` chamado com `'upload'`, `attachments-changed` despachado.
  - `test('offline com dois uploads na fila solta os dois')` (Review Focus 1): dois `addFiles` concorrentes, `dropUploads()` ⇒ `$cancelUpload('upload')` chamado 2 vezes, `uploading === 0`.
  - `test('sem rede nem chama o upload')`: `navigator.onLine = false` ⇒ `addFiles` dá o aviso e `$upload` não é chamado.
- [ ] **Step 2: RED gravador** — prévia, `send()` com `$upload` mudo, `dropUploads()` ⇒ `sending === false`, `error === 'Não foi possível enviar o áudio. Tente de novo.'`, `phase === 'preview'`, `$cancelUpload('voice')` chamado, `voiceKey` igual ao de antes; `navigator.onLine = false` ⇒ `send()` dá o mesmo erro sem `$upload`.
- [ ] **Step 3:** `node --test tests/js/attach-tray.test.mjs tests/js/voice-recorder.test.mjs` → FAIL.
- [ ] **Step 4:** implementar: 6º argumento nos dois `$upload` (solta o estado e avisa; na bandeja `resolve()`), `dropUploads()` (bandeja: `$cancelUpload('upload')` `uploading` vezes; gravador: uma vez) e a checagem de `navigator.onLine === false` antes de subir; os dois `x-on:offline.window` no Blade.
- [ ] **Step 5:** os testes do Step 3, `node --test tests/js` e `php artisan test --filter=AlpineCspSubsetTest` → PASS.
- [ ] **Step 6: Commit** `fix: com a rede caída a bandeja e o gravador soltam o envio preso e avisam`

### Task 4: Transferir e entregar só travam a sessão do bot com o ticket pendente

**Files:**
- Modify: `app/Actions/Inbox/TransferTicket.php` (~31-33), `app/Actions/Inbox/HandOverTicket.php` (~36)
- Test: `tests/Feature/Inbox/RoutingActionsTest.php` (~222), `tests/Feature/Inbox/HandOverTicketTest.php` (~175)
- Modify: `docs/superpowers/menores-pendentes.md` (sai o item da seção 1b)

- [ ] **Step 1: RED** — nos dois arquivos, no padrão dos testes de ordem de travas (`DB::enableQueryLog`, filtro por `for update`): `test_ticket_aguardando_nao_trava_a_sessao_do_bot` ⇒ nenhuma query com `from "bot_sessions"` e `for update`.
- [ ] **Step 2:** `php artisan test --filter='RoutingActionsTest|HandOverTicketTest'` → os dois novos FAIL.
- [ ] **Step 3:** o `lockForUpdate` da `BotSession` só com `$ticket->status === TicketStatus::PENDENTE`; comentário de uma linha do porquê (nada devolve um ticket a pendente).
- [ ] **Step 4:** `php artisan test --filter='RoutingActionsTest|HandOverTicketTest|TransferDeadlockRetryTest|BotLockOrderTest'`, phpstan, phpmd → verdes.
- [ ] **Step 5: Commit** `refactor: transferir e entregar só travam a sessão do bot quando o ticket está pendente`

### Task 5: Cenário do seed com canal, "+N" e sino mudo

**Files:**
- Create: `database/seeders/Cenarios/CartoesComDetalhes.php`
- Modify: `database/seeders/AmbienteDeTesteSeeder.php` (chamada logo depois de `TicketsComSla`)
- Test: `tests/Feature/Seeders/AmbienteDeTesteSeederTest.php`
- Modify: `docs/superpowers/menores-pendentes.md` (sai o item do seed, seção 1d)

- [ ] **Step 1: RED** — `test_cobre_cartoes_com_canal_mais_etiquetas_e_sino_mudo`: `Once::flush()`; `Channel::showsNumberInHeader()` verdadeiro; existe ticket aberto com `contact->tags->count() + tags->count() >= 7`; existe ticket aberto com `isSlaAlarmMuted()`. O `test_rodar_duas_vezes_nao_duplica_usuarios_nem_canal` passa a esperar `2` canais e um ticket do cenário só (Review Focus 5).
- [ ] **Step 2:** `php artisan test --filter=AmbienteDeTesteSeederTest` → FAIL.
- [ ] **Step 3:** a classe no padrão das vizinhas (`SoRodaEmAmbienteDeTeste`, `exigirAmbienteDeTeste()`): canal `updateOrCreate(['waha_session' => 'comercial'], ['name' => 'Comercial', ...ativo])`; ticket AGUARDANDO nesse canal, idempotente (achado pelo contato do cenário), com 4 etiquetas de contato e 3 de conversa das `DefaultTags`, `sla_due_at` no passado e `sla_alarm_muted_at = now()`. O docblock diz o efeito global (linha do canal em todos os cartões, cabeçalho e Histórico).
- [ ] **Step 4:** o filtro do Step 2 → PASS; `php artisan test tests/Feature/Seeders` → PASS.
- [ ] **Step 5: Commit** `test: o seed tem cartão com canal, etiquetas além do limite e sino mudo`

### Task 6: "Digitando…" velho não volta depois do "parou"

**Files:**
- Modify: `resources/js/client-presence.js` (`seed`, `set`)
- Test: `tests/js/client-presence.test.mjs`
- Modify: `docs/superpowers/menores-pendentes.md` (sai o item do `seed`, seção 1d)

**Interfaces:**
- Produces: estado `stoppedAt: {}` no store `clientPresence`.

- [ ] **Step 1: RED** (relógio falso com `mock.timers` do `node:test`, ou `Date.now` trocado):
  - `test('seed não repõe digitando depois do parou')`: `set(1,'digitando')`, `set(1,'parou')`, `seed({1:'digitando'}, 25)` ⇒ `label(1) === ''`.
  - `test('depois do TTL o seed volta a valer')`: o mesmo, avançar 26 s, `seed` ⇒ `label(1) === 'digitando…'`.
  - `test('digitando ao vivo depois do parou aparece')` (Review Focus 3): `set(1,'parou')`, `set(1,'digitando')` ⇒ `label(1) === 'digitando…'`.
- [ ] **Step 2:** `node --test tests/js/client-presence.test.mjs` → os dois primeiros FAIL.
- [ ] **Step 3:** `set` com estado sem rótulo grava `stoppedAt[id] = Date.now()`; com rótulo apaga `stoppedAt[id]`; `seed` pula o id com `Date.now() - stoppedAt[id] < this.ttlMs`. Atualizar o `shortcut:` do comentário do `seed` (a parte do redesenho lido antes do `clear` fica resolvida).
- [ ] **Step 4:** `node --test tests/js` → PASS.
- [ ] **Step 5: Commit** `fix: o digitando do cliente não volta depois do parou num redesenho atrasado`

### Task 7: Ícones do Flux no menu da bolha e da seleção

**Files:**
- Modify: `resources/views/livewire/inbox/transcript.blade.php` (42, 53-56, 63-64)
- Test: o teste de Blade do menu (achar com Grep por `Dados da mensagem` em `tests/Feature`)

- [ ] **Step 1: RED** — `test_menu_usa_os_icones_do_flux`: o HTML do transcript não contém `viewBox="0 0 20 20" fill="currentColor"` dentro dos itens `role="menuitem"` e contém um `data-flux-icon` por item (Copiar duas vezes, Responder, Notas, Dados, Editar, Apagar).
- [ ] **Step 2:** rodar o teste → FAIL.
- [ ] **Step 3:** `<flux:icon.document-duplicate>`, `.arrow-uturn-left`, `.chat-bubble-bottom-center-text`, `.information-circle`, `.pencil-square`, `.trash`; variante (`micro` ou `mini`) e classes que dão o mesmo tamanho de hoje (`size-4`, `text-ink-3`; o Apagar herda `text-danger`). Conferir no `vendor/livewire/flux/stubs/resources/views/flux/icon/` que o componente põe `aria-hidden`.
- [ ] **Step 4:** o teste e `php artisan test --filter='InboxTranscriptTest|AlpineCspSubsetTest'` → PASS.
- [ ] **Step 5: Commit** `refactor: o menu da conversa usa os ícones do Flux`

### Task 8: Registro do M2

**Files:**
- Modify: `docs/superpowers/menores-pendentes.md`

- [ ] **Step 1:** tirar o M2 (seção "arestas da inbox", `HandleWahaEvent`/`IncomingMessage`) e acrescentar, na seção da 1e, um item com o quadro da spec (item 7): staging sem filha HD nem "Ack descartado" com a foto HD enviada pelo celular; production 08/12, 46 avisos em 32 ids, nenhum filha HD, 7 reações, 6 mensagens ignoradas na entrada (5 enviadas pela API com 110 caracteres sem linha em `messages`, 1 mídia do app), 19 nunca vistas; pergunta aberta: os ticks das 5 mensagens da API. Decisão: dono.
- [ ] **Step 2: Commit** `docs: o M2 não é a filha HD; os acks órfãos da production ficam anotados`

### Task 9: Conferência visual (sem commit, salvo achado)

- [ ] `conferente-visual` (sonnet, medium), servidor local 8123 com `dimetal_local` recarregado pelo seed (`migrate:fresh --seed --seeder=AmbienteDeTesteSeeder`), cinco resoluções, claro e escuro:
  - ícones do menu da bolha e da seleção: tamanho e cor iguais aos de antes (comparar com o print da Tarefa 15 da 1d, se houver) e Apagar em vermelho;
  - Fila com 2 canais: linha do canal em todos os cartões, altura medida, "+1" e sino mudo no cartão do cenário, cabeçalho e Histórico com o canal;
  - offline pelo DevTools durante um upload da bandeja: aviso e "Enviando arquivo…" some; rede de volta e novo anexo sobe (Review Focus 1);
  - console sem erro novo.
