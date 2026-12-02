# Google Contatos: trazer o cadastro para a ficha Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Quando o cliente já existe no Google Contatos, trazer o nome (por cima do push name/agenda) e preencher os campos vazios da ficha; passada única nos já ligados; botão "Atualizar do Google" com confirmação.

**Architecture:** `GooglePerson` passa a carregar os valores da fonte CONTACT; uma classe `GoogleToContact` aplica os dois modos (automático e botão) com a validação da ficha; o envio (`SyncContactToGoogle`) aplica ao ligar; um job em lote (`people:batchGet`) cobre os já ligados; a ficha ganha o botão com modal Flux.

**Tech Stack:** Laravel 13, Livewire 4.4, Flux 2 free, `Http::fake`, `Sleep::fake`, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-02-google-contatos-trazer-design.md` (decisões do dono 1–8 e de construção 1–10). Base: a spec `2026-12-01-google-contatos-auto-design.md`, já implementada neste branch.

## Global Constraints

- Nunca chamar o Google nos testes: `Http::fake`; esperas via `Illuminate\Support\Sleep` (`Sleep::fake()`).
- Testes PHP sempre com `DB_PORT=5433` (pg-test na 5433). Migração aditiva: `contacts.google_pulled_at` timestamp nulo.
- `name_source` novo valor exato: `'google'` (coluna `string(10)`).
- Textos exatos: rótulo da chave **"Ligar os novos clientes ao Google Contatos"**; descrição **"Quem chegar pelo WhatsApp com nome e celular entra na agenda do Google. Se o número já estiver lá, o app traz o nome salvo no Google e preenche os campos vazios da ficha."**; contagem **"N trazidos do Google"**; botão **"Atualizar do Google"**; avisos **"Já está igual ao Google."**, **"Este contato não está mais no Google."**; status da ficha do automático sem nome **"Será procurado no Google"**.
- Validação na fronteira: todo valor vindo do Google passa pelas regras de `App\Livewire\Forms\ContactForm::rules()` (nome cortado em 120; os demais inválidos/longos ignorados).
- Leitura e escrita no Google pela fila `google` (um processo), exceto a leitura síncrona do botão.
- Botões no padrão `docs/ui-botoes.md`; Flux free (`flux:modal` existe na instalada). Sem atalhos de teclado.
- Commits em português com prefixo e a linha `Co-Authored-By:` do modelo que fez.

## Review Focus

1. Contato editado e com envio pendente recebendo dados do Google (passada ou botão): a pendência continua e a edição chega ao Google (T2).
2. Contato que o app criou no Google (automático com hash) não é relido nem ganha `name_source = 'google'` (T4).
3. Push name novo e `FillContactName` depois do nome do Google: o nome do Google fica (T2).
4. Valor do Google com caractere de controle, e-mail inválido, site `javascript:`, aniversário sem ano, nome de 300 caracteres: ignorado/cortado, o resto aplicado (T2).
5. Cliente sem nome não achado no Google: nada criado, sai da fila, não volta (T3).
6. Contato ligado com 2 e-mails, 2 endereços e aniversário sem ano no Google → trazido → editado só o nome no app: a máscara do PATCH não leva nenhum campo intocado (T3, spec construção 11).

---

### Task 1: O que se lê do Google

**Files:** `app/Services/Google/PeopleClient.php` (`READ_FIELDS` = `names,phoneNumbers,emailAddresses,organizations,addresses,biographies,birthdays,urls,metadata`; método novo `batchGet(list<string> $resourceNames): array<string, ?GooglePerson>` — GET `/people:batchGet` com `resourceNames` repetido na query **sem colchetes** e `personFields`; chave = o `requestedResourceName` de cada item (não o `person.resourceName`, que muda em contato mesclado); `null` para item com `httpStatusCode` 404; item com outro status ≠ 200 fica **fora** do array; no máximo 200 nomes, cada um validado como em `assertResourceName`); `app/Services/Google/GooglePerson.php` (propriedades novas, só de itens com `metadata.source.type === 'CONTACT'`, preferindo `metadata.primary`, senão o primeiro: `?string $name` (`displayName`, senão `unstructuredName`), `?string $email`, `?string $company`, `?string $jobTitle`, `?string $address` (`formattedValue`) e `list<string> $addresses` (todos os `formattedValue` da fonte CONTACT), `?string $notes` (`biographies`), `?array{year:int,month:int,day:int} $birthday` (só com os três), `list<string> $urls`; os campos atuais `phones`/`emails`/`phoneEntries` não mudam). Tests: `tests/Feature/Google/PeopleClientTest.php`, novo `tests/Unit/GooglePersonTest.php`.

- [ ] RED: `fromApi` com nome principal e secundário → o principal; nome só da fonte PROFILE → `name` nulo; aniversário sem ano → nulo; organização com nome e cargo; `batchGet` monta a URL `resourceNames=people/c1&resourceNames=people/c2` e devolve `people/c1 => GooglePerson`, `people/c2 => null` (404) e omite um item 500; `searchContacts`/`getContact` pedem o `READ_FIELDS` novo. → FAIL → implementar → PASS.
- [ ] Commit `feat: leitura do Google traz nome, empresa, endereço, aniversário, observações e sites da agenda`

### Task 2: `GoogleToContact` — as regras de aplicação

**Files:** Create `app/Services/Google/GoogleToContact.php` com `apply(Contact $contact, GooglePerson $person, bool $overwrite): array<string, array{0: mixed, 1: mixed}>` (devolve as mudanças aplicadas, campo => [antes, depois]) e `diff(Contact $contact, GooglePerson $person, bool $overwrite): array<string, array{0: mixed, 1: mixed}>` (o mesmo cálculo sem gravar, para o modal). Regras: modo automático (`$overwrite = false`) — nome só sem `edited_at`; demais (`phone2`, `email`, `company`, `job_title`, `address`, `notes`, `birthday`, `urls`) só onde o app está vazio; `phone2` = o primeiro `phoneEntries[].value` cujo número não está em `PhoneFormat::variants($contact->wa_id)`. Modo botão (`true`) — todo valor não nulo do Google substitui. Nome aplicado → `name_source = 'google'`. Valida cada valor com `ContactForm::rules()` (via `Validator`; nome cortado em 120 com `mb_substr`; inválido → ignorado). Grava dentro de `DB::transaction` com o contato relido `lockForUpdate` e `edited_at` reconferido; sempre grava `google_pulled_at = now()`; se o contato estava em dia (`google_synced_at !== null && updated_at <= google_synced_at`), grava `google_synced_at` e `updated_at` com o mesmo instante, senão não toca em `google_synced_at` (spec, construção 1). Migration `add_google_pulled_at_to_contacts`; `Contact` cast + `@property`. Modify `app/Services/Inbox/ResolveContact.php:39` e `app/Services/Inbox/FillContactName.php` (`__invoke` e `queueFor`) para tratar `'google'` como `'agenda'` (nome protegido; no `__invoke` a checagem fica dentro do job). Tests: novo `tests/Feature/Google/GoogleToContactTest.php`, `tests/Feature/Inbox/FillContactNameTest.php`, teste do `ResolveContact` existente.

- [ ] RED (Review Focus 1, 3, 4): automático troca push name e nome de agenda e marca `google`; não troca nome com `edited_at`; preenche só vazios; `phone2` pula o número do WhatsApp; modo botão troca tudo, inclusive editado, e valor nulo do Google não apaga; valores inválidos ignorados e nome longo cortado; contato em dia continua em dia (`pendingGoogle` não o inclui); contato editado pendente continua pendente; push name novo depois não troca nome `google`; `FillContactName` com agenda não troca nome `google`. → FAIL → implementar → PASS (+ `php artisan migrate` no pg-test com `DB_PORT=5433`).
- [ ] Commit `feat: regras para trazer o cadastro do Google para a ficha, com o nome do Google protegido`

### Task 3: Ao ligar — o envio traz o cadastro; cliente sem nome é procurado

**Files:** `app/Services/Google/SyncContactToGoogle.php` (ao ligar — "só liga" do automático e adoção do editado — relê o achado com `getContact` (spec, construção 13) e aplica o que veio dessa leitura; depois de `GoogleToContact::apply` (que grava numa instância relida com trava) faz `$contact->refresh()` antes de remapear ou de `settle`; `push`: no "só liga" do automático, `GoogleToContact::apply($contact, $lido, false)` depois de ligar, com a chave ligada; na adoção do editado (`$existing` e não automático) com a chave ligada, aplica antes do PATCH, remapeia o contato e grava o hash do que foi enviado (spec, construção 6); "created" grava `google_pulled_at`; automático **sem nome na hora do envio** não achado → resultado `not_found`: limpa `google_auto_at`, grava `google_attempted_at`, nada é criado; com nome na hora do envio (mesmo que tenha chegado depois da marca) segue o caminho de hoje e cria — spec, construção 12); `app/Services/Google/ContactToPerson.php` (`isEligible` aceita o automático sem nome; nunca devolve `names` vazio para criação; `fieldsToSend(array $person, ?string $lastHash, ?GooglePerson $current = null)` tira da máscara os campos cujo valor do app já é o do Google — spec, construção 11: e-mail entre `$current->emails`, cada site entre `$current->urls`, endereço entre `$current->addresses`, empresa/cargo, observações, aniversário e nome iguais; `phoneNumbers` fica (é somado por `GooglePhones::merge`); a chamada em `SyncContactToGoogle::push` passa o `$known`/`$existing`); `app/Models/Contact.php` (`scopePendingGoogle` acompanha; o filtro `wa_id like '%@c.us'` já cobre); `app/Services/Inbox/IngestMessage.php` (`markForGoogle` marca todo cliente novo ao vivo `@c.us`, com ou sem nome); `app/Services/Google/ContactSyncStatus.php` (texto "Será procurado no Google" para automático sem nome pendente). Tests: `tests/Feature/Google/SyncContactToGoogleTest.php`, `GoogleSyncTriggersTest.php`, `ContactSyncStatusTest.php`, `tests/Unit/ContactToPersonTest.php`.

- [ ] RED (Review Focus 5 e 6): Google com 2 e-mails, 2 endereços e aniversário sem ano → ligado e trazido → só o nome editado no app → o PATCH tem `updatePersonFields` só com `names` (e `phoneNumbers`, se for o caso), sem `emailAddresses`/`addresses`/`birthdays`/`urls`/`organizations`/`biographies`; nome preenchido entre a marca e o job (contato marcado sem nome, nome gravado antes do envio) → cria no Google com esse nome; automático com nome achado → liga, zero PATCH, nome do Google aplicado, `google_pulled_at`; automático sem nome achado → liga e ganha o nome; sem nome não achado → nenhum POST, `google_auto_at` nulo, fora de `pendingGoogle`; com a chave desligada o "só liga" não aplica nada; adoção de editado → PATCH leva os campos que vieram do Google e o hash gravado é o do enviado; criado → `google_pulled_at` e nome intacto; `markForGoogle` marca sem nome (e continua não marcando `@lid`, IMPORTED/RECOVERED, contato existente, chave desligada). → FAIL → implementar → PASS.
- [ ] Commit `feat: ao ligar o cliente ao Google o app traz o cadastro de lá, e o cliente sem nome também é procurado`

### Task 4: Passada nos já ligados, chave com texto novo

**Files:** Create `app/Jobs/PullFromGoogleJob.php` (fila `google`, `ShouldBeUnique` com id fixo, `tries`/`timeout` como `SyncContactToGoogleJob`; pega até 200 contatos com `google_resource_name` não nulo, `google_pulled_at` nulo, ordem `id`; os automáticos criados pelo app (`google_auto_at` e `google_payload_hash` não nulos) ganham só `google_pulled_at`, sem leitura; os demais → `PeopleClient::batchGet`; 200 → `GoogleToContact::apply(..., false)`; 404 → só `google_pulled_at`; ausentes e erro de rede/token/429 → sem marca; token via `GoogleAccount::accessToken()`, sem conta → sai); `app/Actions/Contacts/SyncPendingContacts.php` (com conta conectada, chave ligada e algum contato a ler, despacha um `PullFromGoogleJob`; o número devolvido continua sendo só os de envio); `app/Services/Google/GoogleAccount.php` (`connect`, ao trocar de conta, zera também `google_pulled_at`); `app/Livewire/Settings/GoogleContacts.php` + `resources/views/livewire/settings/google-contacts.blade.php` (rótulo e descrição novos; contagem "N trazidos do Google" = `google_pulled_at` não nulo e `name_source = 'google'`). Tests: novo `tests/Feature/Google/PullFromGoogleJobTest.php`, `GoogleSyncTriggersTest.php`, `GoogleConnectionTest.php`, `GoogleAutoCreateSettingTest.php`.

- [ ] RED (Review Focus 2): 3 ligados (um automático criado pelo app, um ligado, um editado) → um GET batchGet só com os dois últimos; o ligado ganha nome `google`, o editado só campos vazios, o criado só `google_pulled_at`; 404 marca; item 500 e falha de rede não marcam; 250 pendentes → 200 numa rodada; chave desligada ou sem conta → varredura não despacha; troca de conta zera `google_pulled_at`; tela mostra rótulo, descrição e contagem novos. → FAIL → implementar → PASS.
- [ ] Commit `feat: passada única traz o cadastro do Google para os contatos já ligados, e a chave explica o que faz`

### Task 5: Botão "Atualizar do Google" na ficha

**Files:** Create `app/Actions/Contacts/PullContactFromGoogle.php` (`preview(Contact): array{status: 'diff'|'same'|'gone'|'error', changes: array<string, array{0: mixed, 1: mixed}>}` e `confirm(Contact): array{status: 'done'|'same'|'gone'|'error', changes: ...}`: conta conectada e contato ligado; token via `GoogleAccount::accessToken()`; `PeopleClient::getContact` com prazo de 15 s (`new PeopleClient($token, $email, now()->addSeconds(15))`, spec construção 14); `diff`/`apply` do `GoogleToContact` com `$overwrite = true`; `confirm` relê o Google, não usa valores guardados); `app/Livewire/Contacts/ContactCard.php` (ações `previewGoogle()` e `confirmGoogle()`, ambas com `abort_if($this->readonly, 403)`; guardam só as mudanças para exibir; depois de confirmar, `fillFrom` do formulário e `dispatch('contact-saved', ...)`; avisos por `Flux::toast` com os textos exatos); `app/Services/Contacts/ContactCardData.php` (flag `canPullGoogle`: conta conectada, `google_resource_name` não nulo); `resources/views/livewire/contacts/contact-card.blade.php` (botão `flux:button` "Atualizar do Google" na linha do status do Google nas três variantes — linhas ~71, ~162, ~223 — e um `flux:modal` com a lista "Campo: antes → depois", "Cancelar" e "Confirmar"; rótulos dos campos em português como no formulário). Tests: novo `tests/Feature/Contacts/PullContactFromGoogleTest.php`, `tests/Feature/Livewire/ContactCard*Test.php`.

- [ ] RED: preview com nome diferente lista "Nome"; sem diferença → "Já está igual ao Google." e modal não abre; 404 → "Este contato não está mais no Google."; confirmar relê o Google (dois GETs) e aplica por cima de contato editado sem marcar `edited_at`; formulário em edição é repreenchido; no Histórico (`readonly`) as duas ações dão 403 e o botão não aparece; sem conta ou sem ligação o botão não aparece. → FAIL → implementar → PASS.
- [ ] Commit `feat: botão Atualizar do Google na ficha mostra o que muda e aplica o cadastro de lá`

---

### Depois das tarefas (controladora)

- Atualizar o DESIGN.md se algo descrito lá mudar (hoje ele não descreve a página Google Contatos).
- `conferente-visual` no servidor local: ficha com o botão e o modal (inbox e Contatos) e a página Google Contatos, em 720p/1080p/2K, claro e escuro.
- Portões 6 e 7 do `CLAUDE.md` sobre o branch inteiro; push no PR #184 (sem merge); atualizar a descrição do PR.
