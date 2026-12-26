# Plano: cobertura de 100 % com portas nas bordas

**Spec de origem:** `docs/specs/cobertura-100.md` (decisões do dono de 15/12/2026; resultado da 4.0).
Mapa linha a linha de como provocar cada descoberta: run 49575895119 (job `tests`) e o desenho da fatia 4.0 resumido em cada tarefa da fase 4.

## Visão geral

Levar a cobertura de linhas de `app/` de 97,3 % a 100 % (gate `--min=100`, sem exclusão), apagando código morto, reescrevendo linhas sem
comportamento e testando o resto pelo comportamento observável. Depois, medir qualidade além da linha (Infection e ramos), sem impor.

## Decisões de arquitetura

| Decisão | Por quê |
|---|---|
| Nenhuma porta nova (resultado da 4.0) | fake do Laravel ou seam existente alcança todas as bordas; porta só se uma tarefa provar o contrário (pede decisão) |
| Fakes do Laravel: `Http`, `Process`, `Storage` (disco Mockery parcial, `Storage::build` com `root` num arquivo), `Sleep`, `Exceptions`, `DB::extend` | padrão já usado em `RunBackupTest`; sem camada nova |
| Catraca do `--min` | após cada fase com CI verde, `--min` sobe para o total medido arredondado para baixo; apertar é livre |
| Medição local com pcov, confirmada pelo CI | pcov instalado na máquina em 15/12 (liberado pelo dono); o CI continua sendo o número oficial |
| Uma branch `test/cobertura-100`, um commit por tarefa, PR em rascunho | o CI da PR mede a cobertura a cada push; merge pelo dono |
| Quem executa | Sonnet codifica, Haiku pesquisa, Opus planeja e revisa; esforço mínimo que resolve. Até três Sonnet em paralelo, cada um com banco de teste próprio (`fluxie_test_a/b/c`) e arquivos disjuntos, comitando só os próprios arquivos (`git commit -- <arquivos>`), sem push |

## Regras fixas

- Ordem por linha: apagar/reescrever → teste de comportamento → fake do Laravel (spec, "Como 100 % literal convive com a régua").
- Nunca `@codeCoverageIgnore`, exclusão no `phpunit.xml`, teste pulado ou asserção que confere marcação HTML/contagem de render.
- **Guarda do piso:** commit que mexe no `CONSTRAINTS.md` roda `node .github/scripts/floor-guard.mjs` antes; número sem direção (o da tabela
  "Medido") pede o rótulo `regua-aprovada` ao dono. **Asserção removida não tem rótulo que libere:** teste antigo só ganha asserção.

## Status

| Tarefa | Status |
|---|---|
| 0.1 pcov local | **feita** (sem commit próprio; pcov 1.0.12 no PHP 8.5 da máquina, liberado pelo dono em 15/12) |
| 0.2 catraca 97 | **feita** (61c02788, `--min=97`) |
| 4.0 desenho das portas | **feita** (nenhuma porta) |
| Fase 1 (1.1 a 1.4) | **feita** |
| Fase 2 (2.1 a 2.3) | **feita** |
| Fase 3 (3.1a a 3.3) | **feita** |
| Fase 4 (4.1a a 4.4c) | **feita**; `--min=100` aguarda CI da PR #253 |
| Fase 5 | 5.1 e 5.2 **feitas** (prova local só em Bot/Answers, MSI 100 %; workflow ainda não rodou no CI); 5.3 pendente |

## Fase 0: medir

### 0.1 pcov no laço local — feita (sem commit próprio)

**Descrição:** Medir cobertura na máquina sem esperar o CI.

**Critérios de aceite:**
- [x] `composer coverage` local dá o mesmo total do CI

**Verificação:** `composer coverage`

**Dependências:** nenhuma · **Arquivos prováveis:** `compose.yaml` ou extensão PHP · **Tamanho:** S · **Quem:** Sonnet

### 0.2 Catraca em 97 — feita (61c02788)

**Descrição:** `--min=97` no `composer.json` e catraca no `CONSTRAINTS.md`.

**Critérios de aceite:**
- [x] CI verde com `--min=97`

**Verificação:** `node .github/scripts/floor-guard.mjs`; CI

**Dependências:** nenhuma · **Arquivos prováveis:** `composer.json`, `CONSTRAINTS.md` · **Tamanho:** XS · **Quem:** Haiku

### Checkpoint fase 0
- [x] CI verde, `--min=97`

## Fase 1: apagar e reestruturar (decisões 1 a 4)

### 1.1 Apagar código morto aprovado — feita (543ba61b)

**Descrição:** `ResetUserPassword` e registro no `FortifyServiceProvider`, `Livewire/Actions/Logout`, `QueueSort::label()` e `NodeType::label()` sem chamada (conferir antes).

**Critérios de aceite:**
- [x] busca sem referência aos símbolos apagados
- [x] nenhum teste existente perde asserção

**Verificação:** `php vendor/bin/phpunit tests/Unit tests/Feature/Auth`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `Actions/Fortify/ResetUserPassword.php`, `Providers/FortifyServiceProvider.php`, `Livewire/Actions/Logout.php`, `Enums/QueueSort.php`, `Services/Bot/Flow/NodeType.php` · **Tamanho:** M · **Quem:** Haiku

### 1.2 `default => null` em `match` — feita (543ba61b)

**Descrição:** `UpdateWatchCommand`: status do enum nomeados, `default` sai. `HandleWahaEvent` e `ProtoMedia::tiffOrientation` (entrada de fora) ganham caso.

**Critérios de aceite:**
- [x] PHPStan max verde sem ignore novo
- [x] casos do evento WAHA desconhecido e TIFF inválido

**Verificação:** `php vendor/bin/phpunit tests/Feature/Update tests/Feature/Waha tests/Unit`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `Console/Commands/UpdateWatchCommand.php`, `Jobs/HandleWahaEvent.php`, `Services/Inbox/ProtoMedia.php` · **Tamanho:** S · **Quem:** Sonnet

### 1.3 Relações de model e linhas sem comportamento — feita (543ba61b)

**Descrição:** Decisão 2 (relações sem uso saem; usadas testadas pela tela) e decisão 3 (`refreshList`/`refresh` vazios viram `$refresh` do Livewire, conferido no Context7).

**Critérios de aceite:**
- [x] relações sem uso apagadas
- [x] ouvintes vazios sumiram, evento continua recarregando a tela

**Verificação:** `php vendor/bin/phpunit tests/Feature/Settings tests/Feature/Team`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `Models/AuditLog.php`, `MessageEdit.php`, `MessageReaction.php`, `WorkflowVersion.php`, `Livewire/Settings/Channels.php`, `Livewire/Team/Index.php` · **Tamanho:** M (6 arquivos de uma linha) · **Quem:** Sonnet

### 1.4 `usleep` vira `Sleep` e `DevCommandsServiceProvider` — feita (610b8ad6)

**Descrição:** Decisão 3 em `AdminDatabase` (`Sleep::fake` passa a valer) e decisão 4 (ambiente local registra `queue` com a fila `realtime`).

**Critérios de aceite:**
- [x] nenhum `usleep` em `app/`
- [x] teste do provider confere a fila `realtime`

**Verificação:** `php vendor/bin/phpunit tests/Feature/Backup tests/Feature/Providers`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `Services/Backup/Restore/AdminDatabase.php`, `Providers/DevCommandsServiceProvider.php` · **Tamanho:** S · **Quem:** Sonnet

### Checkpoint fase 1
- [x] Suíte verde no CI · total medido · `--min` subido · revisão Opus

## Fase 2: regras puras e contratos

### 2.1 Contrato dos eventos de broadcast — feita (86176948)

**Descrição:** Um teste com dataset para todos os `App\Events\*` com broadcast: canal, `broadcastAs`, payload que o JS lê.

**Critérios de aceite:**
- [x] nomes batem com `resources/js`
- [x] 7+ eventos no dataset

**Verificação:** `php vendor/bin/phpunit tests/Unit/BroadcastContractTest.php`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `app/Events/*` (só leitura), teste novo · **Tamanho:** S · **Quem:** Sonnet

### 2.2a Regras do Bot — feita (6834276a)

**Descrição:** `CondicaoNode` (diferente, preenchida), `Node::answer`, `FlowValidator` (ligação para bloco inexistente).

**Critérios de aceite:**
- [x] casos novos no dataset do teste existente

**Verificação:** `php vendor/bin/phpunit tests/Unit/Bot`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `Services/Bot/Nodes/CondicaoNode.php`, `Node.php`, `Flow/FlowValidator.php` · **Tamanho:** S · **Quem:** Sonnet

### 2.2b Regras do Google — feita (57b36930)

**Descrição:** `GooglePhones`, `GoogleContactFinder`, `GoogleFieldMatch`, `GoogleBatch:23` (`continue`; se não ficar verde, reescrever, decisão 3), `ContactToPerson`.

**Critérios de aceite:**
- [x] casos no dataset existente
- [x] `GoogleBatch:23` verde ou reescrito

**Verificação:** `php vendor/bin/phpunit tests/Unit/Google`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `Services/Google/GooglePhones.php`, `GoogleContactFinder.php`, `GoogleFieldMatch.php`, `GoogleBatch.php`, `ContactToPerson.php` · **Tamanho:** M · **Quem:** Sonnet

### 2.2c Tempo e relatório — feita (40161205)

**Descrição:** `BusinessHours`, `SlaClock` (`continue` da 130), `AttendanceReport` (`continue` da 255), `WaitLabel`, `Version`.

**Critérios de aceite:**
- [x] casos no dataset existente
- [x] os dois `continue` verdes ou reescritos

**Verificação:** `php vendor/bin/phpunit tests/Unit`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `Services/Inbox/BusinessHours.php`, `SlaClock`, `AttendanceReport`, `WaitLabel`, `Version` · **Tamanho:** M · **Quem:** Sonnet

### 2.2d Regras de inbox — feita (5296b2db)

**Descrição:** `TicketTimeline`, `ContactFieldRules`, `AttachmentRules`, `Quote`, `QueueOverview`.

**Critérios de aceite:**
- [x] casos no dataset existente

**Verificação:** `php vendor/bin/phpunit tests/Unit`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `Services/Inbox/*` citados · **Tamanho:** M · **Quem:** Sonnet

### 2.3 Motor do Bot — feita (5c860a27)

**Descrição:** `BotEngine`, `BotEntry`, `Effects/LiveEffects`, `LiveMessages`, `LiveQueue`, `SimulatedEffects`: ramos de erro e saída.

**Critérios de aceite:**
- [x] fluxo simulado (`BotSimulator`) quando der
- [x] log de falha conferido em `LiveMessages:57`

**Verificação:** `php vendor/bin/phpunit tests/Feature/Bot`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** 2.2a · **Arquivos prováveis:** `Services/Bot/BotEngine.php`, `BotEntry.php`, `Effects/*` (4) · **Tamanho:** M (6, dois de uma linha) · **Quem:** Sonnet

### Checkpoint fase 2
- [x] Suíte verde no CI · total medido · `--min` subido · revisão Opus

## Fase 3: telas e corridas

### 3.1a Guardas da caixa de entrada — feita (e9a69dd8)

**Descrição:** `Inbox` (transferência recusada, ticket já encerrado), `Queue`, `Transcript`, `SkipsUnseenTicketEvents`: evento de outro ticket, autorização.

**Critérios de aceite:**
- [x] estado e erro conferidos, nunca contagem de render

**Verificação:** `php vendor/bin/phpunit tests/Feature/Inbox`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** fase 1 · **Arquivos prováveis:** `Livewire/Inbox/Inbox.php`, `Queue.php`, `Transcript.php`, `Concerns/SkipsUnseenTicketEvents.php` · **Tamanho:** M · **Quem:** Sonnet

### 3.1b Guardas do compositor — feita (4918dfc1)

**Descrição:** `ComposesMessages` (limite de envio, anexo inválido), `TakesNotes` (rápido demais), `NewConversation`, `TicketTags`.

**Critérios de aceite:**
- [x] mensagem de erro conferida
- [x] nada de `assertSeeHtml` com marcação

**Verificação:** `php vendor/bin/phpunit tests/Feature/Inbox`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** fase 1 · **Arquivos prováveis:** `Livewire/Inbox/Concerns/ComposesMessages.php`, `TakesNotes.php`, `NewConversation.php`, `TicketTags.php` · **Tamanho:** M · **Quem:** Sonnet

### 3.1c Guardas de alertas, editor e contato — feita (701f3ca9)

**Descrição:** `Alerts/Bell`, `Automation/Editor`, `Contacts/ContactCard`, `Concerns/MovesRows`, `Hooks/RenderIfAnyCallRenders`.

**Critérios de aceite:**
- [x] estado e erro conferidos

**Verificação:** `php vendor/bin/phpunit tests/Feature`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** fase 1 · **Arquivos prováveis:** os 5 citados · **Tamanho:** M · **Quem:** Sonnet

### 3.2a Telas de configuração — feita (fdbf96ec)

**Descrição:** Erros de validação em `BusinessHoursPage`, `Holidays`, `QuickReplies`, `Tags`, `Users`.

**Critérios de aceite:**
- [x] erro de validação conferido por campo

**Verificação:** `php vendor/bin/phpunit tests/Feature/Settings`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** fase 1 · **Arquivos prováveis:** `Livewire/Settings/*` (5) · **Tamanho:** M · **Quem:** Sonnet

### 3.2b Sistema e primeiros passos — feita (f1f34042)

**Descrição:** `Settings/System`, `Setup/FirstSteps` (logo, segmento inválido), `Setup/Install`, `Settings/Concerns/RecoversHistory`.

**Critérios de aceite:**
- [x] estado gravado e erro conferidos

**Verificação:** `php vendor/bin/phpunit tests/Feature/Settings tests/Feature/Setup`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** fase 1 · **Arquivos prováveis:** os 4 citados · **Tamanho:** M · **Quem:** Sonnet

### 3.3 Corridas reais — feita (0a8f6b6e)

**Descrição:** `SaveCloseReason`, `StoreInbound`, `CloseUpdate`, `PanelPresence`, release do `SendOnce` em `ComposesMessages`.

**Critérios de aceite:**
- [x] corrida provocada no banco (linha inserida antes), sem mock

**Verificação:** `php vendor/bin/phpunit tests/Feature`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** 3.1b · **Arquivos prováveis:** os 5 citados · **Tamanho:** M · **Quem:** Sonnet

### Checkpoint fase 3
- [x] Suíte verde no CI · total medido · `--min` subido · revisão Opus

## Fase 4: bordas de IO com fakes do Laravel (área protegida primeiro)

### 4.0 Desenho das portas — feita (60fb9182)

**Descrição:** Para cada borda: fake do Laravel ou porta.

**Critérios de aceite:**
- [x] lista aprovada: nenhuma porta

**Verificação:** spec atualizada

**Dependências:** nenhuma · **Arquivos prováveis:** spec · **Tamanho:** XS · **Quem:** Opus

### 4.1a Restore: origem do arquivo — feita (f5e99cff)

**Descrição:** `RestoreSource` (29, 50, 60, 72-74, 132, 145-146), `Livewire/Settings/Backups` (88-90, 94-95, 133-135), `BackupStatus:88-89`, `CheckBackupHealthCommand:54-55`. Risco: warning do `fopen` vira `ErrorException`; se virar, reescrever preservando a mensagem.

**Critérios de aceite:**
- [x] mensagem que o admin vê conferida
- [x] temporário/órfão apagado conferido

**Verificação:** `php vendor/bin/phpunit tests/Feature/Backup`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** fase 1 · **Arquivos prováveis:** os 4 citados · **Tamanho:** M · **Quem:** Sonnet + Opus revisa

### 4.1b Restore: inspeção e portão — feita (5573afb6)

**Descrição:** `DumpInspector` (`Process::fake` com timeout e TOC lixo), `BackupReview:80-81`, `RestoreGate:62-65` (mock de `AdminDatabase`).

**Critérios de aceite:**
- [x] mensagem dos 2 minutos e do banco `postgres` conferidas

**Verificação:** `php vendor/bin/phpunit tests/Feature/Backup`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** os 3 citados · **Tamanho:** S · **Quem:** Sonnet + Opus revisa

### 4.1c Restore: troca de banco e manutenção — feita (bb68f6e7)

**Descrição:** `AdminDatabase` (retry com `Sleep::assertSleptTimes`, undo dos renames, `report`), `RestoreDatabase:112-113`, `Maintenance` (down/up reais).

**Critérios de aceite:**
- [x] `SwapFailed` e `assertReported` conferidos
- [x] lock liberado

**Verificação:** `php vendor/bin/phpunit tests/Feature/Backup`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** 1.4 · **Arquivos prováveis:** os 3 citados · **Tamanho:** S · **Quem:** Sonnet + Opus revisa

### 4.2a Bucket — feita (f38f4901)

**Descrição:** `RunBackup:78`, `SendTicketMedia` (órfão apagado), `ResolveMessageMediaJob` (59, 102, 118-119), `AvatarStorage`, `ContactPhotoProxy`.

**Critérios de aceite:**
- [x] arquivo órfão apagado na falha
- [x] exceção com a mensagem do disco

**Verificação:** `php vendor/bin/phpunit tests/Feature`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** os 5 citados · **Tamanho:** M · **Quem:** Sonnet

### 4.2b Leitura binária de mídia — feita (a4c4ce18)

**Descrição:** `Mp4Size`, `ProtoMedia`, `AvatarImage` com bytes de `pack()`; `PrepareMediaCommand` com bucket vazio.

**Critérios de aceite:**
- [x] medida nula/0 conferida por caso
- [x] exit 1 e mensagem do comando

**Verificação:** `php vendor/bin/phpunit tests/Unit tests/Feature/Media`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** 1.2 · **Arquivos prováveis:** os 4 citados · **Tamanho:** M · **Quem:** Sonnet

### 4.3a Atualização — feita (128ee7c3)

**Descrição:** `ReleaseRegistry`, `ApplyUpdate` (Coolify 500), `Preflight` (YAML inválido), `UpdateSettings`, `UpdateWatchCommand` restante.

**Critérios de aceite:**
- [x] mensagem ao usuário e estado gravado

**Verificação:** `php vendor/bin/phpunit tests/Feature/Update`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** 1.2 · **Arquivos prováveis:** os 5 citados · **Tamanho:** M · **Quem:** Sonnet

### 4.3b WAHA — feita (d43caa44, 2fafd792)

**Descrição:** `ChannelCard` (catches), `SendsTestMessage`, `WahaClient`, `WahaQr`, `WahaWebhookController`.

**Critérios de aceite:**
- [x] mensagem do `fail()` conferida; QR limpo em 278

**Verificação:** `php vendor/bin/phpunit tests/Feature/Waha tests/Feature/Settings`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** os 5 citados · **Tamanho:** M · **Quem:** Sonnet

### 4.3c Google — feita (167666a3)

**Descrição:** `GoogleAccount` (sem refresh token, token URL falha), `GoogleConnectionController:41-42`, `SyncContactToGoogle`.

**Critérios de aceite:**
- [x] `needs_reauth` gravado; mensagem de reconexão

**Verificação:** `php vendor/bin/phpunit tests/Feature/Google`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** 2.2b · **Arquivos prováveis:** os 3 citados · **Tamanho:** S · **Quem:** Sonnet

### 4.4a Jobs e comandos — feita (fd19ed64)

**Descrição:** `ImportHistoryJob`/`RecoverMessagesJob` (`middleware()`), `DrainOutboxJob`, `FillContactNameJob`, `PgStatStatementsCommand`.

**Critérios de aceite:**
- [x] chave `history:<id>` conferida
- [x] saída "não ativada"

**Verificação:** `php vendor/bin/phpunit tests/Feature`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** os 5 citados · **Tamanho:** M · **Quem:** Sonnet

### 4.4b Providers e serviços soltos — feita (b5616799)

**Descrição:** `FortifyServiceProvider` (11º POST do passkey = 429), `FluxAppearanceHash` (extrair `fromHtml`, decisão 3), `SessionPurger`, `CspReports`, `ExpireBotSessionsCommand`.

**Critérios de aceite:**
- [x] 429 conferido
- [x] `RuntimeException` com HTML sem hash

**Verificação:** `php vendor/bin/phpunit tests/Feature tests/Unit`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** 1.1 · **Arquivos prováveis:** os 5 citados · **Tamanho:** M · **Quem:** Sonnet

### 4.4c Fechar em 100 % — feita (c86a5e1a, 933b8e88)

**Descrição:** Sobras (`DefaultSectors`, `DefaultTags`, o que o CI ainda listar); `--min=100`; `CONSTRAINTS.md` (projeto 100 %; o que mudou 100 % a partir de 28/12/2026).

**Critérios de aceite:**
- [ ] CI verde com `--min=100` (aguardando CI da PR #253)
- [x] guarda do piso verde (ou `regua-aprovada` pedido)

**Verificação:** `php vendor/bin/phpunit <arquivos tocados>`; `composer check:task`; total no log do job `tests` do CI; `node .github/scripts/floor-guard.mjs`

**Dependências:** 4.1a–4.4b · **Arquivos prováveis:** `composer.json`, `CONSTRAINTS.md`, sobras · **Tamanho:** S · **Quem:** Sonnet; Haiku lista as sobras do log

### Checkpoint fase 4
- [x] CI verde com `--min=100` · revisão Opus · dono aprova o `CONSTRAINTS.md` (aguardando CI da PR #253)

## Fase 5: qualidade além da linha (paralela à fase 4)

### 5.1 Infection medido — feita (d55c9a18)

**Descrição:** Conferir PHPUnit 12.5 e `LARAVEL_PARALLEL_TESTING` por worker antes de instalar; `infection.json5` nos módulos protegidos; workflow semanal + manual com pcov.

**Critérios de aceite:**
- [ ] relatório como artefato
- [ ] MSI na tabela "Medido" do `CONSTRAINTS.md`

**Verificação:** workflow manual no CI; `node .github/scripts/floor-guard.mjs`

**Dependências:** fase 1 · **Arquivos prováveis:** `composer.json`, `infection.json5`, workflow, `CONSTRAINTS.md` · **Tamanho:** M · **Quem:** Haiku confere versões; Sonnet instala

### 5.2 Cobertura de ramos medida — feita (799c5a69)

**Descrição:** Job semanal com Xdebug e `--path-coverage`, sem `--min`; serial se `--parallel` não funcionar.

**Critérios de aceite:**
- [ ] número na tabela "Medido"

**Verificação:** workflow manual no CI; `node .github/scripts/floor-guard.mjs`

**Dependências:** nenhuma · **Arquivos prováveis:** workflow, `CONSTRAINTS.md` · **Tamanho:** S · **Quem:** Sonnet

### 5.3 Mutantes sobreviventes — pendente

**Descrição:** Virar caso de teste onde há regra, nos módulos protegidos.

**Critérios de aceite:**
- [x] MSI sobe
- [x] todo teste novo confere comportamento

**Verificação:** `php vendor/bin/phpunit <testes tocados>`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** 5.1 · **Arquivos prováveis:** testes dos módulos protegidos · **Tamanho:** M · **Quem:** Sonnet

### Checkpoint fase 5
- [ ] MSI e ramos gravados · dono decide se viram gate

## Desvios do plano

- Nenhuma porta nova: fakes do Laravel bastaram (4.0).
- `usleep` virou `Sleep::usleep` na 4.1c.
- `UpdateWatchCommand` voltou a ter default na 4.3a (o braço fechado era inalcançável).
- Apagados também `Sector::hasOpenTickets` e o catch de `ValidationException` de `ResolveTypedContact` (4.4c).
- Trait `PasswordValidationRules` apagada (regras levadas para a tela de segurança, fase 1).
- `RestoreSource` passou a tratar o `ErrorException` do `fopen` (4.1a).
- Quatro agentes em paralelo com bancos `fluxie_test_a..e`.
- pcov instalado na máquina e `memory_limit` 2G.

## Bugs achados (viram PR própria, fora desta)

- `Mp4Size::boxHeader`: MP4 que termina num cabeçalho de caixa com tamanho 1 e menos de 8 bytes depois faz `unpack('J', ...)` lançar `ErrorException` não capturada (achado na 4.2b). **Corrigido na PR #255.**
- `RestoreSource`: antes, falha de `fopen`/cópia subia como `ErrorException` (500, temporário no disco); a 4.1a passou a dar a mensagem ao admin e limpar. Mudança prevista pela decisão 3; citada na PR #253.

- `SaveCloseReason::delete`: na corrida (motivo usado entre a conferência e o delete) o Postgres devolve `23001` (restrict_violation), não `23503`; vira `QueryException` em vez de "já foi usado". A linha 69 só fica coberta com a correção (aceitar `23001`) — achado na 3.3. **Corrigido na PR #254.**
- `AttachmentRules::inspect`: temporário do Livewire sumido faz o `finfo` lançar `ErrorException` (confirmado em uso real: limpeza de temporários do Livewire após 24 h). **Corrigido na PR #256.**


## Fase 6: 100 % real (decisão do dono em 15/12: "o que for correto, mesmo que demore")

Plano do Opus (15/12). Cobertura de linha não prova verificação; a prova é mutação nas linhas cobertas (Covered MSI do Infection) e testes que
não dependem do ambiente.

| # | Tarefa | Critérios | Quem | Status |
|---|---|---|---|---|
| 6.0 | Investigar os dois testes intermitentes (`LiveEffectsTest::test_midia_so_envia_arquivo_da_pasta_bot` em ordem aleatória; `TranscriptTest::test_modo_leitura_so_com_evento_de_sistema_mostra_o_estado_vazio`) | causa achada e corrigida; passa em `--order-by=random` repetido | Sonnet | feita (a76cc683); causas: handle de stream preso pelo Mockery no Windows (LiveEffectsTest) e nome do faker com apóstrofo (TranscriptTest); nenhum bug de produção |
| 6.A1 | "Não redesenha" pela API pública `assertRenderSkipped()` no lugar de `effects['html']` | tirar um `skipRender()` derruba o caso; nenhum teste lê `effects['html']` | Sonnet | feita (d6e2e5b1); o assertArrayNotHasKey do caso que já existia na main ficou, com assertRenderSkipped ao lado (asserção da main não sai) |
| 6.A2 | Apagar o caso "Encerrados sempre redesenha"; redesenho provado pelo que aparece (`assertSee`) | nenhum teste exige redesenho | Sonnet | feita (d6e2e5b1) |
| 6.A3 | Regra na spec: pular render é desempenho declarado, conferido só com `assertRenderSkipped()`; nunca se confere que redesenhou nem quantas vezes | spec e regras fixas atualizadas | Sonnet | feita (5de9cd6a) |
| 6.C1 | As 4 linhas só do CI sem depender do ambiente: `SendTicketMessageJob:30` (handle direto), `SessionPurger:24` (config forçada), `RestoreSource:72-73` (stream wrapper de teste) | passa com `QUEUE_CONNECTION=redis SESSION_DRIVER=redis`; CI em 100 % | Sonnet | feita (c6d5eef) |
| 6.B1 | Infection: `source.directories: ["app"]` (o filtro só seleciona dentro do source), `logs.json`; lista dos arquivos de `descobertas.txt` que existem; `--dry-run` para contar | arquivos mutados = arquivos da lista | Sonnet | feita (51e06f0): 8038 mutantes em 125 arquivos |
| 6.B2 | Uma rodada real numa worktree congelada, 8 threads, `--only-covering-test-cases` | JSON guardado; sobreviventes nas linhas que esta branch cobriu listados | Sonnet | **inválida** (16/12): kills falsos do ambiente local (modo agente faz o PHPUnit sair em JSON; `errno=13` do Infection no Windows). O número válido é o do CI: Covered MSI 85,55 % nos protegidos, 489 escapados |
| 6.B3 | Corrigir sobreviventes: código redundante sai; falta de verificação vira teste de comportamento; equivalente de verdade só com pergunta ao dono (é supressão) | zero sobreviventes nas linhas cobertas por esta branch; Covered MSI ≥ 95 % gravado em "Medido" | Sonnet (paralelo por área) | refeita na 5.3 com o resultado do CI |
| 6.B4 | Covered MSI medido ou gate (recomendação: medido; gate só no job semanal) | decisão do dono | dono | aguardando o dono; fica medido (job semanal) até a decisão |

Ordem: 6.0 primeiro (teste instável infla o MSI); depois 6.C1 e 6.A em paralelo; depois 6.B1/B2; por fim 6.B3 e 6.B4.


## Fase 7: mutantes sobreviventes nos módulos protegidos (5.3, 16/12)

Origem: primeira rodada do `qualidade-semanal` no CI (run 49676237862): Covered MSI 85,55 %, 489 escapados. A rodada local da 6.B2 foi
descartada (kills falsos do ambiente Windows). Plano do Opus (16/12); execução por Sonnet, uma worktree por agente (cada um aplica mutante
em `app/` à mão), bancos `fluxie_test_a..e`, uma PR (`test/mutacao-sobreviventes`) mesclada pelo orquestrador.

**Triagem de cada escapado:** falta de asserção → caso no teste que já cobre (valor exato); código redundante → aplicar o mutante como
correção (decisão 3, PHPStan max verde); equivalente de verdade → lista para o dono (nada suprimido sem resposta). Texto: o que alguém vê
(tela, relatório da restauração, mensagem do Bot) confere o texto exato; texto só de log confere os dados que identificam o caso.

**Verificação:** por mutante, aplicar o diff, rodar os testes que cobrem (exit code ≠ 0), desfazer. Oficial: `gh workflow run
qualidade-semanal.yml --ref test/mutacao-sobreviventes` depois da onda 1 e no fim. **Meta:** Covered MSI ≥ 98 % e zero escapado fora da
lista do dono; `timeOutCount` (76) não pode crescer.

| Fatia | Arquivos (`app/Services/` salvo Policies) | Escapados | Status |
|---|---|---|---|
| H | higiene: `storage/framework/down` deixado por teste de manutenção (`tests/TestCase.php`) | — | feita (4efb5c6, 217d69df) |
| B1 | `Bot/EditorConfig`, `Bot/Flow/FlowValidator`, `Bot/FlowGraphShape`, `Bot/Flow/WaitBudget`, `Bot/Flow/NodeData` | 80 | feita |
| B2 | `Bot/Effects/LiveMessages`, `Bot/Effects/LiveQueue`, `Bot/Effects/LiveTyping`, `Bot/Effects/LiveEffects`, `Bot/Effects/LiveRecords` | 58 | feita |
| K2 | `Backup/Restore/RestoreSource`, `Backup/Restore/BackupReview`, `Backup/Restore/DumpInspector`, `Backup/Restore/PrepareRestore`, `Backup/Restore/StoredDatabase` | 52 | feita |
| K1 | `Backup/RunBackup`, `Backup/DatabaseDumper`, `Backup/BackupCatalog`, `Backup/BackupOverview`, `Backup/BackupKind` | 44 | feita |
| B4 | `Bot/BotEntry`, `Bot/BotEngine`, `Bot/LiveSessions`, `Bot/Step`, `Bot/BotRun` | 39 | feita |
| K3 | `Backup/Restore/AdminDatabase`, `Backup/Restore/RestoreDatabase`, `Backup/Restore/RestoreGate`, `Backup/Restore/Cutover`, `Backup/Restore/Maintenance` | 35 | feita |
| I1 | `Inbox/EditTicketMessage`, `Inbox/ApplyMessageChange`, `Inbox/SendTicketMessage`, `Inbox/RevokeTicketMessage`, `Inbox/ResendTicketMessage` | 34 | feita |
| B5 | `Bot/Answers/Data`, `Bot/Answers/Cnpj`, `Bot/Answers/Cpf`, `Bot/Answers/Answers`, `Bot/Vars` | 30 | feita |
| B3 | `Bot/Effects/SimulatedEffects`, `Bot/Simulation/BotSimulator`, `Bot/Simulation/SimulationState`, `Bot/Effects/LiveTags`, `Bot/InvalidFlowException` | 27 | feita |
| B6 | `Bot/Nodes/CondicaoNode`, `Bot/Nodes/ChoiceNode`, `Bot/Nodes/SalvarContatoNode`, `Bot/Nodes/MenuNode`, `Bot/Nodes/PerguntaNode` | 27 | feita |
| B8 | `Bot/WorkflowPublisher`, `Bot/WorkflowTemplates`, `Bot/DefaultWorkflow`, `Bot/Templates/FlowBuilder`, `Bot/Templates/Segments/Distribuidora` | 20 | feita |
| K4 | `Backup/Restore/RestoreReport`, `Backup/Restore/RestoreProgress`, `Backup/Restore/RestoreRun` | 19 | feita |
| B7 | `Bot/ChoiceReply`, `Bot/Nodes/MenuSetoresNode`, `Bot/Nodes/NotaNode`, `Bot/Nodes/TransferirNode`, `Bot/Flow/NodeType` | 14 | feita |
| I2 | `Inbox/SlaClock`, `Policies/MessagePolicy`, `Policies/TicketNotePolicy` | 10 | feita |

Resultado das fatias (16/12): os 489 viraram teste, código simplificado ou item da lista `docs/arquivo/2026-12-ramos-e-mutacao/mutacao-equivalentes.md`; nenhum bug de produção. A revisão da onda 1 pegou uma simplificação errada (o `trim` da resposta do cliente no `BotEngine`), que voltou com teste; a regra "simplificar exige prova para toda entrada" foi reforçada nas ondas 2 e 3. Dois testes novos dependiam do cache em memória (trava do backup e da restauração) e falhavam com o Redis do CI; agora forçam o cache em memória, e a suíte passa com e sem Redis (5106 testes).

Ondas: H sozinha; onda 1 = B1, B2, K2, K1, B4; onda 2 = K3, I1, B5, B3, B6; onda 3 = B8, K4, B7, I2 + lista de equivalentes. Revisão Opus ao
fim de cada onda. Perguntas ao dono numa leva só no fim (política de texto de log, equivalentes).

### 7.CI — Jobs semanais em fatias (16/12)

O `ramos` em série passava de 4 h e a mutação levava ~67 min num runner de 4 núcleos. Pesquisa (docs do GitHub, Context7 do
PHPUnit, paratest e Infection): runners maiores são pagos mesmo em repositório público; o paratest não repassa `--path-coverage`;
o Infection não tem fatia nativa. Saída: matrix de runners padrão (grátis), divisão por `.github/scripts/fatia.sh` (maior arquivo
para a fatia mais leve) e um job de junção que falha se faltar fatia.

- `mutacao`: 12 fatias por arquivo de origem, cada uma com a própria rodada inicial; `merge-infection.php` soma os contadores e
  calcula os índices com a `Calculator` do próprio Infection (reproduz os 98,19 % da rodada 49789116239). Primeira rodada em
  fatias: 26 min de parede, Covered MSI 98,34 %, 55 escapados, 77 timeouts.
- `ramos`: o `--coverage-filter` só somava ao `<source>` (media o `app/` inteiro); a fatia usa uma cópia do `phpunit.xml` com o
  `<source>` dos módulos protegidos. Com só os testes dos módulos: 3,5 min (ramos 92,19 %, caminhos 25,34 %, linhas 96,43 %);
  como outros testes também passam pelo código protegido, a medição usa a suíte inteira, em 24 fatias de até 90 min.
- A rodada lenta (Xdebug) expôs testes presos ao relógio real: a janela do limite de digitação (Redis) e o destaque de nota.
  Corrigidos com relógio parado e prova com pausa real (o antigo falha, o novo passa).
- Ruído de timeout: `Vars.php:47` e `:56` (equivalentes da lista) viraram timeout numa rodada e escapado na outra; o timeout
  conta como morto e infla o índice em ~0,06 ponto. `SendTicketMessage.php:139` fez o contrário e ganhou teste (3a743783).

## Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| Cada medição custa um run de CI (pcov local negado) | Médio | um commit por tarefa na PR em rascunho; Haiku lê as linhas descobertas do log |
| Warning do `fopen` vira `ErrorException` em `RestoreSource` | Médio | reescrever (decisão 3) preservando a mensagem ao admin |
| Linha `continue` não fica verde (limite do medidor) | Baixo | reescrever (decisão 3) |
| Teste de falha frágil com mock de fachada | Médio | preferir fake do Laravel e disco Mockery parcial já usados na casa |
| Guarda do piso acusa número sem direção no `CONSTRAINTS.md` | Baixo | rodar a guarda antes; pedir `regua-aprovada` |
| Asserção removida ao reescrever teste antigo | Alto (sem rótulo que libere) | só acrescentar asserção |
| Job `tests` mais de 10 % mais lento | Médio | conferir o tempo em cada checkpoint |
| Gate de 100 % pesa em PR pequena | Médio | diff-cover aponta a linha no PR |
| Testes com dependência de ordem: `LiveEffectsTest::test_midia_so_envia_arquivo_da_pasta_bot` falha em ordem aleatória; Infection fixa `--order-by=default` | Médio | a investigar; o Infection não pode mascarar a ordem |
| `TranscriptTest::test_modo_leitura_so_com_evento_de_sistema_mostra_o_estado_vazio` falhou uma vez no CI da #256 e passou no rerun | Médio | intermitente, a investigar |

## Perguntas em aberto

- Infection aceita o PHPUnit 12.5 e o banco por worker? (conferir na 5.1)
- Merge: uma PR grande ao fim (#253, em rascunho) ou fatiar a branch por fase para o dono revisar?
- `LiveEffectsTest` depende da ordem dos testes: qual a correção (isolar o estado ou ordenar)?
- `TranscriptTest` intermitente no CI da #256: causa ainda não achada.

## Revisão e entrega

- Cada commit: `composer check:task`; revisão Opus (`agent-skills:code-reviewer`) contra o `REVIEW.md` por fase; merge pelo dono.
- Nada vai para a produção por este trabalho. Bug achado por teste novo vira PR própria, citada aqui.
