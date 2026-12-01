# Google Contatos: cadastro automático e revisão Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Cadastrar no Google Contatos, com a chave ligada, cada cliente novo que chega ao vivo com nome e celular (só criar ou só ligar), e corrigir os defeitos da integração achados na revisão.

**Architecture:** Marca `contacts.google_auto_at` posta pelo `IngestMessage` (só LIVE); `ContactToPerson`/`scopePendingGoogle` aceitam o automático ainda não espelhado com a chave ligada; `SyncContactToGoogle` tem o caminho "automático" (cria ou só liga) e soma telefones em todo update; `PeopleClient`/`GoogleAccount`/callback ganham warmup com espera, busca robusta, revogação, troca de conta e checagem de escopo.

**Tech Stack:** Laravel 13, Livewire 4.4, Flux 2 free, Socialite, `Http::fake`, `Sleep::fake`, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-01-google-contatos-auto-design.md` (inclui as 8 "Decisões de construção").

## Global Constraints

- Nunca chamar o Google nos testes: `Http::fake`; esperas via `Illuminate\Support\Sleep` (`Sleep::fake()` nos testes).
- Configuração: `Setting` `google.auto_create` (bool, padrão **false**) e `google.last_account_email` (string), lidos por uma classe `App\Settings\GoogleSettings` no padrão de `AutoCloseSettings`.
- Textos exatos: rótulo da chave **"Cadastrar automaticamente os novos clientes"**; descrição **"Quem chegar pelo WhatsApp com nome e celular entra na agenda do Google. Se o número já estiver lá, nada muda."**; aviso de escopo **"Autorize o acesso aos Contatos do Google para conectar."**
- Migração aditiva: `contacts.google_auto_at` timestamp nulo (sem default, sem NOT NULL; a trava de migração do CI tem de passar).
- Escrita no Google sequencial (fila `google`, um processo) — não mudar isso. Testes PHP com `DB_PORT=5433`.
- Commits em português com prefixo e a linha `Co-Authored-By:` do modelo que fez.

## Review Focus

1. Importar histórico / recuperar mensagens / pós-restauração com a chave ligada: **nenhum** contato marcado (T8).
2. Contato existente no Google com outro nome e mais telefones: o automático só liga (zero PATCH); a primeira edição manual depois soma telefones e não apaga nenhum (T9, T10).
3. Telefone salvo no Google sem 55 ou sem o 9: é achado; telefone de outro DDD com o mesmo final: NÃO é ligado (T11).
4. Chave desligada com automáticos pendentes: a varredura não os envia; religar envia (T9).
5. Conta caída (NEEDS_REAUTH) quando o cliente chega: fica marcado e vai quando reconectar (T8 + T12).

---

### Task 7: Chave, configuração e coluna

**Files:** Create `app/Settings/GoogleSettings.php` (`autoCreate(): bool`, `setAutoCreate(bool $on): void`, `lastAccountEmail(): ?string`, `rememberAccount(string $email): void`); migration `add_google_auto_at_to_contacts`; `app/Models/Contact.php` (cast datetime + `@property`); `app/Enums/AuditAction.php` (case `GoogleAutoCreateChanged`, rótulo no padrão do enum); `app/Livewire/Settings/GoogleContacts.php` (`public bool $autoCreate` no mount; `updatedAutoCreate(bool $value)` autoriza `admin`, grava, audita com "ligado"/"desligado"; contagem `autoCreated` = contatos com `google_auto_at` e `google_resource_name` não nulos); view `livewire/settings/google-contacts.blade.php` (`flux:switch` com o rótulo e a descrição exatos, e "N cadastrados automaticamente"). Tests: `tests/Feature/Google/GoogleConnectionTest.php` (ou novo `GoogleAutoCreateSettingTest.php`), `tests/Unit` do `GoogleSettings`.

- [ ] RED: padrão desligado; admin liga e desliga (grava `Setting` e audita); não-admin recebe 403; a tela mostra o rótulo e a contagem. → FAIL → implementar → PASS (+ `php artisan migrate` no pg-test com `DB_PORT=5433`).
- [ ] Commit `feat: chave para cadastrar automaticamente os novos clientes no Google Contatos`

### Task 8: Marca dos clientes novos ao vivo

**Files:** `app/Services/Inbox/IngestMessage.php` (logo depois de resolver o contato e o modo: se `$mode === IngestMode::LIVE`, `$contact->wasRecentlyCreated`, `wa_id` termina em `@c.us`, nome limpo não vazio e `GoogleSettings::autoCreate()` → `google_auto_at = now()` e `SyncContactToGoogleJob::dispatchWhenConnected`); Tests `tests/Feature/Google/GoogleSyncTriggersTest.php`.

- [ ] RED: com a chave ligada, cliente novo ao vivo com push name e `@c.us` → marcado e job enfileirado (`Queue::fake`); sem nome → não marca; `@lid` sem telefone → não marca; contato que já existia → não marca; modo IMPORTED/RECOVERED → não marca; chave desligada → não marca (o teste atual `test_contato_que_entra_por_mensagem_sem_edicao_nao_enfileira_nada` continua valendo com a chave desligada); chave ligada e conta NEEDS_REAUTH → marca, sem job.
- [ ] Commit `feat: cliente novo que chega ao vivo com nome e celular fica marcado para o Google`

### Task 9: Elegibilidade e envio automático (só cria ou só liga)

**Files:** `app/Services/Google/ContactToPerson.php` (`isEligible`: editado, como hoje, **ou** `google_auto_at` não nulo, sem `google_resource_name` e `GoogleSettings::autoCreate()`; método `isAuto(Contact): bool` para "automático ainda não espelhado"); `app/Models/Contact.php` (`scopePendingGoogle` com a mesma regra; com a chave desligada os automáticos ficam fora); `app/Services/Google/SyncContactToGoogle.php` (contato automático sem `edited_at`: `findExisting` → achou: grava `google_resource_name`, `google_etag`, `google_synced_at`, `google_payload_hash = null`, **sem update**, resultado `linked`; não achou: `createContact` só com `names` + `phoneNumbers`, grava espelho e hash; contato com `edited_at` segue o caminho de hoje). Tests `tests/Feature/Google/SyncContactToGoogleTest.php`, `tests/Unit/ContactToPersonTest.php`, teste do escopo.

- [ ] RED: automático novo → um POST createContact com só nome+telefone; automático com telefone já no Google → nenhum PATCH, espelho gravado, hash nulo; chave desligada → `skipped` e fora do escopo; automático já espelhado e sem edição → fora do escopo (push name novo não reenvia); depois de ligado, uma edição manual é enviada (hash nulo não vira `unchanged`).
- [ ] Commit `feat: envio automático ao Google só cria o contato ou só o liga ao que já existe`

### Task 10: Telefones somados em todo update

**Files:** `app/Services/Google/SyncContactToGoogle.php` (`update`: quando `phoneNumbers` está na máscara, o valor enviado = telefones atuais do `GooglePerson` + os do app, sem repetir por dígitos normalizados, mantendo a ordem: os do Google primeiro); `app/Services/Google/GooglePerson.php` se precisar expor os telefones com tipo. Test `SyncContactToGoogleTest`.

- [ ] RED: adoção de contato com 2 telefones no Google + 1 do app → PATCH leva os 3; o do app que já existe (com/sem 55, com/sem 9) não duplica; contato já espelhado editado no app → mesmos telefones somados; nome continua indo como hoje.
- [ ] Commit `fix: o envio ao Google soma telefones em vez de apagar os que já estavam lá`

### Task 11: Busca sem duplicar e sem ligar a pessoa errada

**Files:** `app/Services/Google/PeopleClient.php` (warmup uma vez por conta a cada 10 min — `Cache` com a chave `google:warmup:<email>` — e, quando aquece, `Sleep::for(3)->seconds()` antes de buscar; o client recebe o e-mail da conta); `app/Services/Google/SyncContactToGoogle.php` (`findExisting` busca por `+<dígitos>`, pelos dígitos nacionais sem 55 e pelos últimos 8 dígitos; aceita só candidato com telefone cujo número normalizado está em `PhoneFormat::variants($contact->wa_id)`); `app/Services/Google/ContactToPerson.php` (`text()` remove marcas de direção — U+200E/F, U+202A–E, U+2066–9 — em vez de descartar o nome; caractere de controle continua descartando). Tests `tests/Feature/Google/PeopleClientTest.php`, `SyncContactToGoogleTest`, `ContactToPersonTest`.

- [ ] RED: dois envios seguidos fazem UM warmup e um `Sleep`; telefone salvo no Google como "(16) 9xxxx-xxxx" sem 55 é achado e ligado; telefone de outro DDD com os mesmos 8 finais NÃO é ligado (cria novo); nome com marca bidi vai limpo.
- [ ] Commit `fix: busca no Google aquece uma vez com espera e acha o telefone salvo sem 55 ou sem o 9, sem ligar outro DDD`

### Task 12: Ciclo da conta e varredura limitada

**Files:** `app/Services/Google/GoogleAccount.php` (`disconnect`: POST `https://oauth2.googleapis.com/revoke` com o refresh token, falha tolerada e registrada no log, depois apaga a linha; `connect`: se `GoogleSettings::lastAccountEmail()` existe e é diferente do e-mail novo, zera em todos os contatos `google_resource_name`, `google_etag`, `google_payload_hash`, `google_synced_at`, `google_error` e `google_auto_at`; sempre `rememberAccount`); `app/Http/Controllers/GoogleConnectionController.php` (callback: se o escopo `https://www.googleapis.com/auth/contacts` não está entre os concedidos (`approvedScopes`/`scope` do token), volta com o aviso exato e não conecta); `app/Actions/Contacts/SyncPendingContacts.php` (no máximo 100 por rodada, ordem por `id`). Tests `tests/Feature/Google/GoogleConnectionTest.php`, `SyncPendingContactsTest` (achar o existente).

- [ ] RED: desconectar chama o revoke e apaga mesmo se o revoke falhar; reconectar a mesma conta não zera nada; conectar outra conta zera as colunas (incl. `google_auto_at`); callback sem o escopo de contatos não conecta e mostra o aviso; varredura com 150 pendentes enfileira 100.
- [ ] Commit `fix: desconectar revoga no Google, trocar de conta recomeça o espelho, escopo conferido e varredura em lotes`

---

### Depois das tarefas (controladora)

- Atualizar o `DESIGN.md` se a página Google Contatos estiver descrita lá (no commit da Task 7).
- A conferência visual da rodada inclui a página Google Contatos (chave, texto e contagem) em 720p/1080p/2K, claro e escuro.
- Portões 6 e 7 do `CLAUDE.md` sobre o branch inteiro (debug + Google), depois o PR (sem merge).
