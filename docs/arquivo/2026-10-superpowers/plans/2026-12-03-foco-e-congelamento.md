# Foco do compositor e congelamento do Livewire — plano curto

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:subagent-driven-development. Steps use checkbox (`- [ ]`) syntax.

**Goal:** três defeitos achados no staging v0.5.0-rc.1, corrigidos antes da Release v0.5.0.

**Architecture:** correção de um bug em `composer-mode.js` (o `$root` errado no escopo mesclado do Alpine), um foco que faltava no caminho da nota e uma
proteção global de `fetch` para os pedidos de update do Livewire.

**Tech Stack:** Alpine CSP (Livewire 4.4.10), `node --test`.

**Spec:** sem spec própria (correção de defeito); origem em `.superpowers/sdd/2026-12-03-tempo-real-pr2/staging-report.md` (segunda rodada) e na
spec `docs/superpowers/specs/2026-12-03-tempo-real-e-presenca-design.md` (assumir ao responder devolve o campo pronto para a próxima mensagem).

## Causas (fase 1 do systematic-debugging, com evidência no staging)

1. **Foco depois da 1ª resposta que assume:** `field()` faz `this.$root.querySelector('textarea')`. No `submit` chamado do Enter, `this` é o
   escopo mesclado do textarea e `$root` resolve para o `x-data` mais próximo dele (a div `typingPresence`), que fica dentro do bloco
   `composer-{id}-claim`. O assumir troca esse bloco (`claim` → `reply`); o `focusField()` do `afterSend` acha o textarea antigo, já fora da
   página (registro: `focusField TEXTAREA(detached) composer-11-claim`), e o foco fica no BODY.
2. **Foco depois de "Salvar nota" com o mouse:** o caminho da nota nunca chama `focusField()`; o clique deixa o foco no botão.
3. **Congelamento:** em `sendRequest` do Livewire, só o `fetch()` está no `try`; `await response.text()` fica fora. Corpo que falha depois do
   200 lança rejeição sem dono, `handlers.finish()` nunca roda e o componente fica com mensagem pendente para sempre (chamadas seguintes não
   saem). Igual no upstream (v4.4.11 e `main`); nenhum gancho do Livewire roda nesse caminho.

## Global Constraints

- Build CSP do Alpine: nada de expressão nova em atributo que o `AlpineCspSubsetTest` recuse; lógica nova em JS.
- Sem atalhos de teclado novos.
- `node --test tests/js` verde; `npm run build` verde.

## Review Focus

- Resposta em stream (`X-Livewire-Stream`) não pode ser lida inteira pelo embrulho (quebraria o `wire:stream`).
- Pedido que não é do Livewire (Echo `broadcasting/auth`, `wire:navigate`, uploads) passa sem mudança.
- `fetch` que já rejeita (rede caiu antes do status) continua rejeitando igual.
- Nota que falha (validação) não move o foco à força.

---

### Task 1: foco do compositor (assumir e nota)

**Files:**
- Modify: `resources/js/composer-mode.js` (`init`, `field`, `submit`, comentário do `afterSend`)
- Test: `tests/js/composer-focus.test.mjs` (novo; carrega a fábrica `composerMode` como `tests/js/storage-blocked.test.mjs`)

- [ ] **Step 1: testes que falham**
  - `field() acha o textarea do footer mesmo com $root apontando para um bloco trocado`: fábrica com `$el` = footer falso (cujo
    `querySelector('textarea')` devolve `novo`), `$nextTick` no-op, `init()`; depois `composer.$root` = raiz falsa que devolve `velho`;
    `assert.equal(composer.field(), novo)`.
  - `nota salva devolve o foco ao campo`: `mode = 'note'`, `$wire = { saveNote: () => Promise.resolve(), draft: '' }`, campo falso com
    `value: 'nota'` e `focus()` que conta chamadas, `$nextTick = (fn) => fn()`; `submit()`, aguardar as promessas; foco chamado 1 vez.
  - `nota recusada não move o foco`: `saveNote` rejeita; foco chamado 0 vezes.
- [ ] **Step 2:** `node --test tests/js/composer-focus.test.mjs` → FAIL (o `field()` devolve `velho`; a nota não foca).
- [ ] **Step 3:** guardar o footer numa variável da fábrica no `init()` (`this.$el` ali é o footer, que não é trocado no assumir) e `field()` busca
  nele; no `then` do `submit`, nota salva com rascunho vazio → `this.$nextTick(() => this.focusField())`. Comentário de uma linha dizendo por que
  não `$root`.
- [ ] **Step 4:** `node --test tests/js` → PASS.
- [ ] **Step 5:** commit `fix: foco volta ao campo depois de assumir respondendo e de salvar nota`.

### Task 2: proteção contra o congelamento do Livewire

**Files:**
- Create: `resources/js/livewire-fetch.js` — `export function guardLivewireFetch(fetchImpl)` devolve um `fetch` que, para pedido com cabeçalho
  `X-Livewire` (lido com `new Headers(init?.headers)`) e resposta sem `X-Livewire-Stream`, lê o corpo dentro do próprio `fetch` e devolve
  `new Response(text, { status, statusText, headers })`; falha na leitura vira rejeição do `fetch` (o `catch` do Livewire chama `failure` e
  `finish`, e o `$wire.send` rejeita: o `restore(true)` do compositor devolve o rascunho). No fim do arquivo, fora de teste:
  `if (typeof window !== 'undefined' && window.fetch) window.fetch = guardLivewireFetch(window.fetch.bind(window))`.
- Modify: `resources/js/app.js` (import `./livewire-fetch`)
- Test: `tests/js/livewire-fetch.test.mjs`

- [ ] **Step 1: testes que falham**
  - `corpo cortado de update do Livewire vira rejeição`: `fetchImpl` devolve objeto com `ok/status/headers` (Headers sem stream) e `text()` que
    rejeita; `await assert.rejects(guarded(url, { headers: { 'X-Livewire': '1' } }))`.
  - `corpo lido chega igual`: `text()` resolve `'{"a":1}'`; resposta devolvida tem `status` 200 e `await r.text() === '{"a":1}'`.
  - `stream não é lido`: resposta com `X-Livewire-Stream`; a mesma resposta volta (`assert.equal(r, original)`) e `text` não foi chamado.
  - `pedido que não é do Livewire passa direto`: sem o cabeçalho → mesma resposta, `text` não chamado.
  - `fetch que rejeita continua rejeitando`.
  - `redirect do update continua visível`: resposta original com `redirected: true` e `url: 'https://x/login'`; a devolvida tem os mesmos
    `redirected` e `url` (o `sendRequest` usa os dois; `new Response` os zera, então definir como propriedade própria da resposta nova).
  - `status sem corpo (204) não lança`: devolve resposta com status 204 sem passar corpo ao `new Response`.
- [ ] **Step 2:** `node --test tests/js/livewire-fetch.test.mjs` → FAIL (módulo não existe).
- [ ] **Step 3:** implementar `guardLivewireFetch`; comentário curto apontando o `sendRequest` do Livewire (`response.text()` fora do `try`)
  e `shortcut:` dizendo quando tirar (quando o Livewire puser a leitura no `try`).
- [ ] **Step 4:** `node --test tests/js` e `npm run build` → PASS.
- [ ] **Step 5:** commit `fix: falha no corpo da resposta do Livewire devolve o rascunho em vez de congelar a conversa`.
