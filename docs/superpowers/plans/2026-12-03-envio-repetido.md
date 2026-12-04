# Envio repetido não sai em dobro — plano

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:subagent-driven-development. Steps use checkbox (`- [ ]`) syntax.

**Goal:** o mesmo envio repetido depois de uma falha não manda a mensagem duas vezes ao cliente.

**Architecture:** o compositor manda um código por envio (reaproveitado só na repetição do mesmo envio); o servidor anota o código no cache
com `Cache::add` logo antes de enviar e ignora a segunda chegada, limpando o campo e avisando.

**Tech Stack:** Laravel 13, Livewire 4.4, Alpine CSP, cache Redis, `node --test`, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-03-envio-repetido-design.md`

## Global Constraints

- Texto do aviso, exato: `Essa mensagem já tinha saído.`
- Validade do código no cache: 10 minutos (600 s). Chave: `send-key:{userId}:{sendKey}`.
- Código aceito: até 64 caracteres, só `[A-Za-z0-9-]`; fora disso vale como sem código (comportamento de hoje).
- Fora do escopo: `saveNote`, `sendVoice`, o aviso genérico "A ação não terminou. Tente de novo.".
- Testes com cache: nunca `travel()`; expiração simulada com `Cache::forget`.
- Build CSP do Alpine: nada de expressão nova em atributo que o `AlpineCspSubsetTest` recuse.
- Sem atalhos de teclado novos.

## Review Focus

- Repetição chega depois de a pessoa ter sido promovida a responsável pelo 1º envio (assumir ao responder): não pode assumir de novo nem
  pedir confirmação; deve cair no "já tinha saído".
- Envio recusado (limite de envios, texto longo com assinatura): o código não pode ficar preso, senão o reenvio legítimo é engolido.
- Repetição com anexos: os temporários da bandeja são apagados e a bandeja zera.
- Código malformado ou ausente (aba antiga): envia como hoje.
- Dois usuários com o mesmo código não se bloqueiam (a chave inclui o usuário).

---

### Task 1: servidor ignora o envio repetido

**Files:**
- Create: `app/Services/Inbox/SendOnce.php`
- Modify: `app/Livewire/Inbox/Concerns/ComposesMessages.php` (`send`)
- Test: `tests/Feature/Inbox/SendOnceTest.php` (molde: `tests/Feature/Inbox/ClaimOnReplyTest.php`, que chama `send` pelo `Livewire::test`)

**Interfaces:**
- Produces: `ComposesMessages::send(?int $anchorId = null, bool $confirmed = false, ?string $sendKey = null): void`.
- Produces: `final class SendOnce { public function first(User $user, ?string $key): bool; public function release(User $user, ?string $key): void; }`
  — `first` devolve `true` para código nulo/inválido ou primeira vez (e anota com `Cache::add`, 600 s); `false` se já anotado.
  `release` faz `Cache::forget` (nada com código nulo/inválido).

- [ ] **Step 1: testes que falham** (`SendOnceTest`, com `Queue::fake()` e contando `Message` de saída do ticket):
  - `test_mesmo_codigo_duas_vezes_envia_uma_so`: 2º `send(null, false, 'k-1')` com o mesmo texto → 1 mensagem; `draft` `''`;
    `notice` `'Essa mensagem já tinha saído.'`; `transcript-refresh` despachado.
  - `test_codigos_diferentes_enviam_duas`: `'k-1'` e `'k-2'` → 2 mensagens; `notice` nulo.
  - `test_sem_codigo_envia_como_hoje`: duas chamadas sem código → 2 mensagens.
  - `test_codigo_invalido_vale_como_sem_codigo`: código com 65 caracteres, ou com `:` → 2 mensagens.
  - `test_envio_recusado_libera_o_codigo`: 1º envio recusado pelo limite (esgotar o teto do `AgentRateLimits` como os testes de limite já
    fazem), depois `Cache`/limite liberados → 2º com o mesmo código envia 1 mensagem.
  - `test_repeticao_de_quem_assumiu_ao_responder_nao_assume_de_novo_nem_envia`: atendente sem dono envia com `'k-1'` (assume), repete →
    1 mensagem, 1 evento de assumir, sem `confirmSendQuestion`.
  - `test_repeticao_com_anexo_zera_a_bandeja`: `attachments` com um `UploadedFile::fake()` (como os testes de anexo existentes) → repetição
    não cria mensagem e deixa `attachments` vazio.
  - `test_mesmo_codigo_de_usuarios_diferentes_nao_se_bloqueia`.
- [ ] **Step 2:** `DB_PORT=5433 php artisan test tests/Feature/Inbox/SendOnceTest.php` → FAIL.
- [ ] **Step 3:** `SendOnce` e, em `send`, logo depois do `claimedToSend` e antes de `SendComposedMessage`: `first()` falso → descarta os
  anexos (`discardAttachments`), `reset('draft')`, `cancelReply()`, `notice` com o texto exato, `dispatch('transcript-refresh')`, `return`.
  `$result['error'] !== null` → `release()` antes do `addError`. Comentário de uma linha com o porquê (resposta cortada depois do envio).
- [ ] **Step 4:** o teste novo, `ClaimOnReplyTest`, `ConcurrentReplyTest` e os testes de envio afetados
  (`git status --porcelain | cut -c4- | codegraph affected --stdin -d 2 --quiet`) → PASS; `vendor/bin/pint --dirty`, PHPStan, PHPMD.
- [ ] **Step 5:** commit `fix: envio repetido com o mesmo código não sai em dobro`.

### Task 2: compositor manda o código

**Files:**
- Modify: `resources/js/draft-store.js` (função pura nova), `resources/js/composer-mode.js` (`submit`, `reanchor` ou novo handler do
  `attachments-changed`)
- Test: `tests/js/draft-store.test.mjs` (se não existir, criar; molde de outros testes de `tests/js`), `tests/js/composer-focus.test.mjs`
  (fábrica `composerMode` em node)

**Interfaces:**
- Consumes: `send(anchor, confirmed, sendKey)` da Task 1.
- Produces: `export function nextSendKey(previous, text, makeKey)` em `draft-store.js`: `previous` é `{ key, text }` ou `null`; devolve
  `previous` quando `previous?.text === text`, senão `{ key: makeKey(), text }`.

- [ ] **Step 1: testes que falham**
  - `nextSendKey`: nulo → código novo; mesmo texto → mesmo objeto; texto diferente → código novo.
  - `composerMode` (fábrica em node, `$wire.send` falso que registra os argumentos): 1º `submit()` com `send` rejeitando, 2º `submit()` com o
    mesmo texto → o 3º argumento é igual nas duas chamadas; depois de um `send` que resolve, o próximo `submit()` leva código novo;
    `attachments-changed` (o método que o Blade chama) zera o código; `submit(true)` depois da pergunta usa o mesmo código.
- [ ] **Step 2:** `node --test tests/js` → FAIL.
- [ ] **Step 3:** `composerMode` guarda `sendKey: null`; `submit` no modo Responder calcula `this.sendKey = nextSendKey(this.sendKey, text,
  () => crypto.randomUUID())` e chama `$wire.send(this.anchor, confirmed, this.sendKey.key)`; envio resolvido com rascunho vazio →
  `this.sendKey = null`; rejeitado → mantém. `attachments-changed` → `this.sendKey = null`. Nota não muda.
- [ ] **Step 4:** `node --test tests/js`, `npm run build`, `DB_PORT=5433 php artisan test tests/Unit/AlpineCspSubsetTest.php` → PASS.
- [ ] **Step 5:** commit `fix: compositor manda o código do envio e o repete só na repetição`.
