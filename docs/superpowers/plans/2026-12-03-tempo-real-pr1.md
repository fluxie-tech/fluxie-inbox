# Tempo real — PR 1 (correções) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A aba com JS velho se recompõe sozinha; contato salvo atualiza o nome em todas as telas; Histórico e Contatos ao vivo; teste do PurgeOldDatabases estável.

**Architecture:** Versão = hash do manifesto do Vite + versões do Livewire e do Flux, publicada numa meta tag e num cabeçalho de toda resposta web; o navegador compara no `onResponse` do `Livewire.interceptRequest` e recarrega antes do morph. Contato: evento `ContactUpdated` (só `contact_id`) disparado pelo próprio model quando muda coluna visível; as telas escutam `echo-private:inbox,.contact.updated`.

**Tech Stack:** Laravel 13, Livewire 4.4, Reverb/Echo, node --test.

**Spec:** `docs/superpowers/specs/2026-12-03-tempo-real-e-presenca-design.md` (partes 1 a 4 e "Respostas do builder check", calls 5 e 6).

## Global Constraints

- Nenhum pacote novo.
- Eventos de websocket levam só ids; fila `realtime`; `ShouldDispatchAfterCommit`; canal privado `inbox` (padrão `ChannelStatusChanged`).
- Recarregar no máximo uma vez a cada 60 s por aba (marca no `sessionStorage`).
- Sem manifesto do Vite (`Vite::manifestHash()` nulo: teste/local sem build) a verificação fica desligada: sem meta, sem cabeçalho, sem reload.
- CSP: nada de inline/eval novo. Sem atalhos de teclado.
- `DESIGN.md` muda no mesmo commit se o comportamento descrito lá mudar.
- Testes do Postgres na porta 5433 neste PC (`DB_PORT=5433`).

## Review Focus

1. Sem build (local/CI) → nenhuma meta/cabeçalho e nenhum reload (Task 1 e 2 testam).
2. Versão nova servida mas o navegador ainda recebe a velha (cache/CDN) → recarrega uma vez e não entra em laço (Task 2 testa os 60 s).
3. Sincronização do Google ou checagem de foto que só mexe em colunas de controle → nenhum evento (rajada na importação) (Task 3 testa).
4. Ficha em edição quando outro usuário salva o mesmo contato → o formulário aberto não é sobrescrito (Task 4 testa).
5. Contatos com busca, etiqueta e página escolhidas quando chega o evento → tudo mantido (Task 5 testa).

---

### Task 1: Versão dos assets no servidor

**Files:**
- Create: `app/Support/AssetVersion.php`, `app/Http/Middleware/AddAssetVersionHeader.php`
- Modify: `bootstrap/app.php` (append no grupo `web`), `resources/views/partials/head.blade.php` (meta `app-version` junto das `reverb-*`)
- Test: `tests/Feature/Layout/AssetVersionTest.php`

**Interfaces:**
- Produces: `AssetVersion::current(): ?string` (12 caracteres hex, ou `null` sem manifesto); cabeçalho `X-App-Version`; `<meta name="app-version" content="…">` só quando não nulo.

- [ ] **Step 1: Testes que falham**
  - `test_sem_manifesto_nao_ha_versao_nem_meta_nem_cabecalho`: `public_path` apontando para pasta sem `build/manifest.json` → `AssetVersion::current()` é `null`; `GET` de uma página logada não tem `X-App-Version` nem `name="app-version"`.
  - `test_com_manifesto_a_pagina_e_a_resposta_levam_a_mesma_versao`: manifesto falso em `public/build/manifest.json` de uma pasta temporária (`app()->usePublicPath(...)`) → `current()` casa `/^[0-9a-f]{12}$/`; a resposta tem `X-App-Version` igual ao `content` da meta.
  - `test_versao_muda_quando_o_manifesto_muda`: dois conteúdos de manifesto → versões diferentes.
  - `test_rota_de_update_do_livewire_passa_pelo_grupo_web`: a rota de update do Livewire (nome que o Livewire 4.4 registra; conferir em `vendor/livewire/livewire/src/Mechanisms/HandleRequests`) tem `web` no `gatherMiddleware()`.
- [ ] **Step 2:** `php artisan test --filter=AssetVersionTest` → FAIL (classe não existe).
- [ ] **Step 3:** `AssetVersion::current()`: `null` se `Vite::manifestHash()` for nulo; senão `substr(sha1(manifestHash.'|'.InstalledVersions::getPrettyVersion('livewire/livewire').'|'.InstalledVersions::getPrettyVersion('livewire/flux')), 0, 12)`. Middleware põe o cabeçalho quando não nulo. Meta no `head.blade.php` com `@if`.
- [ ] **Step 4:** mesmo comando → PASS.
- [ ] **Step 5:** commit `feat: versão dos assets na página e nas respostas`.

### Task 2: Versão dos assets no navegador

**Files:**
- Create: `resources/js/asset-version.js`
- Modify: `resources/js/app.js` (import)
- Test: `tests/js/asset-version.test.mjs`

**Interfaces:**
- Consumes: meta `app-version`, cabeçalho `X-App-Version` (Task 1).
- Produces: `export function decideReload({ pageVersion, serverVersion, lastReloadAt, now }): boolean`; constante `RELOAD_COOLDOWN_MS = 60000`.

- [ ] **Step 1: Testes que falham** (`node --test tests/js/asset-version.test.mjs`)
  - `pageVersion` ou `serverVersion` vazio/nulo → `false`.
  - iguais → `false`.
  - diferentes e `lastReloadAt` nulo → `true`.
  - diferentes e `now - lastReloadAt < 60000` → `false`; `>= 60000` → `true`.
- [ ] **Step 2:** rodar → FAIL (módulo não existe).
- [ ] **Step 3:** `decideReload` puro. Fiação no mesmo arquivo (fora do que o teste importa, no padrão de `system-update.js`): lê a meta **uma vez** no carregamento; em `livewire:init`, `window.Livewire.interceptRequest(({ request, onResponse }) => onResponse(({ response }) => …))`: se `decideReload` → cancela o request (conferir o nome do método em `vendor/livewire/livewire/dist/livewire.esm.js`, perto de `isCancelled`, para o morph não acontecer), grava `Date.now()` em `sessionStorage['fluxie-asset-reload']` (com `try`, armazenamento pode estar bloqueado) e `location.reload()`. Fazer o mesmo nas respostas do `wire:navigate` (gancho de request do navigate no mesmo `dist`). Antes do `reload`, conferir se o rascunho do campo de resposta sobrevive (o `wire:model="draft"` é do servidor; `resources/js/draft-store.js` guarda no `localStorage`): se não houver gravação síncrona a cada digitação, chamar a gravação existente antes do `reload`; se não existir gravação nenhuma, parar e relatar ao controlador.
- [ ] **Step 4:** rodar → PASS; `npm run build` sem erro.
- [ ] **Step 5:** commit `feat: aba com assets velhos recarrega antes de aplicar a resposta`.

### Task 3: Evento `ContactUpdated`

**Files:**
- Create: `app/Events/ContactUpdated.php`
- Modify: `app/Models/Contact.php` (`booted`: `saved`)
- Test: `tests/Feature/Contacts/ContactUpdatedTest.php`

**Interfaces:**
- Produces: `ContactUpdated(int $contactId)`, `broadcastOn` = `[new PrivateChannel('inbox')]`, `broadcastAs` = `'contact.updated'`, `broadcastWith` = `['contact_id' => $contactId]`, `broadcastQueue` = `'realtime'`.

- [ ] **Step 1: Testes que falham** (`Event::fake([ContactUpdated::class])`)
  - `test_salvar_pela_ficha_avisa_as_telas`: `(new SaveContact)($contact, ['name' => 'Novo'])` → dispatched 1× com `contactId` do contato.
  - `test_contato_novo_avisa_as_telas`: `Contact::factory()->create()` → dispatched.
  - `test_so_colunas_de_controle_nao_avisam`: `forceFill(['google_synced_at' => now(), 'avatar_checked_at' => now()])->save()` → not dispatched.
  - `test_foto_nova_avisa`: mudar `avatar_url` → dispatched.
  - `test_payload_so_tem_o_id`: canal `private-inbox`, nome `contact.updated`, `broadcastWith() === ['contact_id' => id]`, fila `realtime`.
- [ ] **Step 2:** `php artisan test --filter=ContactUpdatedTest` → FAIL.
- [ ] **Step 3:** evento no padrão de `ChannelStatusChanged`. No `Contact::booted`, `static::saved`: dispara se `wasRecentlyCreated` ou se `array_keys($contact->getChanges())` sem `updated_at`, `avatar_checked_at` e as que começam por `google_` não for vazio.
- [ ] **Step 4:** mesmo comando → PASS; rodar também `tests/Feature/Google` e `tests/Feature/Contacts` (o evento não pode quebrar nada).
- [ ] **Step 5:** commit `feat: contato salvo avisa as telas pelo websocket`.

### Task 4: Fila, cabeçalho e ficha ouvem o contato

**Files:**
- Modify: `app/Livewire/Inbox/Inbox.php` (`refresh`), `app/Livewire/Contacts/ContactCard.php`
- Test: `tests/Feature/Livewire/ContactLiveTest.php`

**Interfaces:**
- Consumes: `contact.updated` (Task 3); `contact-saved` (já disparado por `ContactCard::save` e `confirmGoogle`).
- Produces: `ContactCard::contactUpdated(array $payload = []): void`.

- [ ] **Step 1: Testes que falham**
  - `test_fila_troca_o_nome_quando_a_ficha_salva`: Inbox com o ticket aberto mostrando "Antigo"; atualizar o nome no banco; `->dispatch('contact-saved', contactId: id)` → `assertSee('Novo')` (lista e cabeçalho).
  - `test_fila_troca_o_nome_pelo_websocket`: idem com `->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => id])`.
  - `test_ficha_fechada_relê_o_contato`: `ContactCard` (não editando) do contato; mudar nome no banco; dispatch `contact.updated` com o id → `assertSee('Novo')` e `form.name` = 'Novo'.
  - `test_ficha_em_edicao_nao_e_sobrescrita`: `toggleEdit()`, `set('form.name', 'Digitando')`; outro salva no banco; dispatch → `form.name` continua 'Digitando'.
  - `test_evento_de_outro_contato_nao_renderiza`: dispatch com outro id → sem render (`assertNotSee` do nome novo do outro / `skipRender`).
- [ ] **Step 2:** `php artisan test --filter=ContactLiveTest` → FAIL.
- [ ] **Step 3:** `Inbox::refresh` ganha `#[On('echo-private:inbox,.contact.updated')]` e `#[On('contact-saved')]`. `ContactCard::contactUpdated` com `#[On('echo-private:inbox,.contact.updated')]`: id diferente ou `editing` → `skipRender()`; senão `form->fillFrom($this->contact())`.
- [ ] **Step 4:** mesmo comando → PASS; `tests/Feature/Livewire/ContactCard*` verdes.
- [ ] **Step 5:** commit `fix: nome editado do contato aparece na hora na Fila, no cabeçalho e na ficha`.

### Task 5: Histórico e Contatos ao vivo

**Files:**
- Modify: `app/Livewire/History/Index.php`, `app/Livewire/Contacts/Index.php`
- Test: `tests/Feature/History/HistoryLiveTest.php`, `tests/Feature/Contacts/ContactsLiveTest.php`

**Interfaces:**
- Consumes: `ticket.updated`, `contact.updated`, `realtime-reconnected`.
- Produces: `History\Index::refresh(): void`, `Contacts\Index::refresh(): void`.

- [ ] **Step 1: Testes que falham**
  - Histórico: ticket encerrado depois de a tela montar → `dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => id])` → aparece na lista; filtros (`q` e um `#[Url]` de filtro) continuam com o valor de antes.
  - Histórico: contato renomeado → `contact.updated` → nome novo na lista.
  - Contatos: contato criado depois de montar → `contact.updated` → aparece; com `search`, `tagId` e página 2 escolhidos, os três seguem iguais depois do evento.
  - Contatos: `realtime-reconnected` também re-renderiza.
- [ ] **Step 2:** `php artisan test --filter='HistoryLiveTest|ContactsLiveTest'` → FAIL.
- [ ] **Step 3:** `refresh()` vazio com os `#[On]` acima (Histórico: `ticket.updated`, `contact.updated`, `realtime-reconnected`; Contatos: `contact.updated`, `realtime-reconnected`). O estado da ficha aberta (`ContactCard`, componente filho) não é tocado pelo render do pai.
- [ ] **Step 4:** mesmo comando → PASS; `tests/Feature/History` e `tests/Feature/Contacts` verdes.
- [ ] **Step 5:** commit `feat: Histórico e Contatos se atualizam sozinhos`.

### Task 6: Teste instável do PurgeOldDatabases

**Files:**
- Modify: `tests/Feature/Console/PurgeOldDatabasesCommandTest.php` (e o código, se a causa estiver nele)

- [ ] **Step 1:** `superpowers:systematic-debugging`. Falha do CI (#188, run 46941229931): `Output does not contain "2"` na linha 50, única em 3882 testes. O comando imprime `Bancos guardados apagados: N`; falhar significa N ≠ 2. Hipóteses: sobra de `<ativo>_antes_*` antiga de outro teste do mesmo processo (procurar quem cria bancos `_antes_` em `tests/` e se apaga); fronteira de minuto/fuso no `archiveName` (`YmdHi` em `app.display_timezone`) x `StoredDatabase::fromRow`. Reproduzir antes de corrigir (ex.: criar a sobra e ver o teste falhar).
- [ ] **Step 2:** teste RED que prova a causa.
- [ ] **Step 3:** corrigir a causa; trocar `expectsOutputToContain('2')` por `expectsOutputToContain('Bancos guardados apagados: 2')`.
- [ ] **Step 4:** `php artisan test --filter=PurgeOldDatabasesCommandTest` 5× seguidas e a pasta `tests/Feature/Backup` → PASS.
- [ ] **Step 5:** commit `test: PurgeOldDatabases sem depender de sobra de outro teste` (ou `fix:` se a causa for do código). Tirar a nota de `docs/superpowers/menores-pendentes.md` se houver.
