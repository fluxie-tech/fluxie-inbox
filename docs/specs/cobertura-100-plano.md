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
| 0.1 pcov local | **feita** (pcov 1.0.12 no PHP 8.5 da máquina, liberado pelo dono em 15/12) |
| 0.2 catraca 97 | **feita** (commit 61c02788, `--min=97`) |
| 4.0 desenho das portas | **feita** (nenhuma porta) |
| 1.1, 1.2, 1.3 | **feitas** (commit da fase 1; `usleep` ficou para a 4.1c) |
| 1.4 | DevCommands em andamento |
| Demais | pendentes |

## Fase 0: medir

### 0.1 pcov no laço local — feita

**Descrição:** Medir cobertura na máquina sem esperar o CI.

**Critérios de aceite:**
- [ ] `composer coverage` local dá o mesmo total do CI

**Verificação:** `composer coverage`

**Dependências:** nenhuma · **Arquivos prováveis:** `compose.yaml` ou extensão PHP · **Tamanho:** S · **Quem:** Sonnet

### 0.2 Catraca em 97 — feita (61c02788)

**Descrição:** `--min=97` no `composer.json` e catraca no `CONSTRAINTS.md`.

**Critérios de aceite:**
- [ ] CI verde com `--min=97`

**Verificação:** `node .github/scripts/floor-guard.mjs`; CI

**Dependências:** nenhuma · **Arquivos prováveis:** `composer.json`, `CONSTRAINTS.md` · **Tamanho:** XS · **Quem:** Haiku

### Checkpoint fase 0
- [x] CI verde, `--min=97`

## Fase 1: apagar e reestruturar (decisões 1 a 4)

### 1.1 Apagar código morto aprovado — em andamento

**Descrição:** `ResetUserPassword` e registro no `FortifyServiceProvider`, `Livewire/Actions/Logout`, `QueueSort::label()` e `NodeType::label()` sem chamada (conferir antes).

**Critérios de aceite:**
- [ ] busca sem referência aos símbolos apagados
- [ ] nenhum teste existente perde asserção

**Verificação:** `php vendor/bin/phpunit tests/Unit tests/Feature/Auth`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `Actions/Fortify/ResetUserPassword.php`, `Providers/FortifyServiceProvider.php`, `Livewire/Actions/Logout.php`, `Enums/QueueSort.php`, `Services/Bot/Flow/NodeType.php` · **Tamanho:** M · **Quem:** Haiku

### 1.2 `default => null` em `match` — em andamento

**Descrição:** `UpdateWatchCommand`: status do enum nomeados, `default` sai. `HandleWahaEvent` e `ProtoMedia::tiffOrientation` (entrada de fora) ganham caso.

**Critérios de aceite:**
- [ ] PHPStan max verde sem ignore novo
- [ ] casos do evento WAHA desconhecido e TIFF inválido

**Verificação:** `php vendor/bin/phpunit tests/Feature/Update tests/Feature/Waha tests/Unit`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `Console/Commands/UpdateWatchCommand.php`, `Jobs/HandleWahaEvent.php`, `Services/Inbox/ProtoMedia.php` · **Tamanho:** S · **Quem:** Sonnet

### 1.3 Relações de model e linhas sem comportamento — em andamento

**Descrição:** Decisão 2 (relações sem uso saem; usadas testadas pela tela) e decisão 3 (`refreshList`/`refresh` vazios viram `$refresh` do Livewire, conferido no Context7).

**Critérios de aceite:**
- [ ] relações sem uso apagadas
- [ ] ouvintes vazios sumiram, evento continua recarregando a tela

**Verificação:** `php vendor/bin/phpunit tests/Feature/Settings tests/Feature/Team`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `Models/AuditLog.php`, `MessageEdit.php`, `MessageReaction.php`, `WorkflowVersion.php`, `Livewire/Settings/Channels.php`, `Livewire/Team/Index.php` · **Tamanho:** M (6 arquivos de uma linha) · **Quem:** Sonnet

### 1.4 `usleep` vira `Sleep` e `DevCommandsServiceProvider` — pendente

**Descrição:** Decisão 3 em `AdminDatabase` (`Sleep::fake` passa a valer) e decisão 4 (ambiente local registra `queue` com a fila `realtime`).

**Critérios de aceite:**
- [ ] nenhum `usleep` em `app/`
- [ ] teste do provider confere a fila `realtime`

**Verificação:** `php vendor/bin/phpunit tests/Feature/Backup tests/Feature/Providers`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `Services/Backup/Restore/AdminDatabase.php`, `Providers/DevCommandsServiceProvider.php` · **Tamanho:** S · **Quem:** Sonnet

### Checkpoint fase 1
- [ ] Suíte verde no CI · total medido · `--min` subido · revisão Opus

## Fase 2: regras puras e contratos

### 2.1 Contrato dos eventos de broadcast — pendente

**Descrição:** Um teste com dataset para todos os `App\Events\*` com broadcast: canal, `broadcastAs`, payload que o JS lê.

**Critérios de aceite:**
- [ ] nomes batem com `resources/js`
- [ ] 7+ eventos no dataset

**Verificação:** `php vendor/bin/phpunit tests/Unit/BroadcastContractTest.php`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `app/Events/*` (só leitura), teste novo · **Tamanho:** S · **Quem:** Sonnet

### 2.2a Regras do Bot — pendente

**Descrição:** `CondicaoNode` (diferente, preenchida), `Node::answer`, `FlowValidator` (ligação para bloco inexistente).

**Critérios de aceite:**
- [ ] casos novos no dataset do teste existente

**Verificação:** `php vendor/bin/phpunit tests/Unit/Bot`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `Services/Bot/Nodes/CondicaoNode.php`, `Node.php`, `Flow/FlowValidator.php` · **Tamanho:** S · **Quem:** Sonnet

### 2.2b Regras do Google — pendente

**Descrição:** `GooglePhones`, `GoogleContactFinder`, `GoogleFieldMatch`, `GoogleBatch:23` (`continue`; se não ficar verde, reescrever, decisão 3), `ContactToPerson`.

**Critérios de aceite:**
- [ ] casos no dataset existente
- [ ] `GoogleBatch:23` verde ou reescrito

**Verificação:** `php vendor/bin/phpunit tests/Unit/Google`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `Services/Google/GooglePhones.php`, `GoogleContactFinder.php`, `GoogleFieldMatch.php`, `GoogleBatch.php`, `ContactToPerson.php` · **Tamanho:** M · **Quem:** Sonnet

### 2.2c Tempo e relatório — pendente

**Descrição:** `BusinessHours`, `SlaClock` (`continue` da 130), `AttendanceReport` (`continue` da 255), `WaitLabel`, `Version`.

**Critérios de aceite:**
- [ ] casos no dataset existente
- [ ] os dois `continue` verdes ou reescritos

**Verificação:** `php vendor/bin/phpunit tests/Unit`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `Services/Inbox/BusinessHours.php`, `SlaClock`, `AttendanceReport`, `WaitLabel`, `Version` · **Tamanho:** M · **Quem:** Sonnet

### 2.2d Regras de inbox — pendente

**Descrição:** `TicketTimeline`, `ContactFieldRules`, `AttachmentRules`, `Quote`, `QueueOverview`.

**Critérios de aceite:**
- [ ] casos no dataset existente

**Verificação:** `php vendor/bin/phpunit tests/Unit`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** `Services/Inbox/*` citados · **Tamanho:** M · **Quem:** Sonnet

### 2.3 Motor do Bot — pendente

**Descrição:** `BotEngine`, `BotEntry`, `Effects/LiveEffects`, `LiveMessages`, `LiveQueue`, `SimulatedEffects`: ramos de erro e saída.

**Critérios de aceite:**
- [ ] fluxo simulado (`BotSimulator`) quando der
- [ ] log de falha conferido em `LiveMessages:57`

**Verificação:** `php vendor/bin/phpunit tests/Feature/Bot`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** 2.2a · **Arquivos prováveis:** `Services/Bot/BotEngine.php`, `BotEntry.php`, `Effects/*` (4) · **Tamanho:** M (6, dois de uma linha) · **Quem:** Sonnet

### Checkpoint fase 2
- [ ] Suíte verde no CI · total medido · `--min` subido · revisão Opus

## Fase 3: telas e corridas

### 3.1a Guardas da caixa de entrada — pendente

**Descrição:** `Inbox` (transferência recusada, ticket já encerrado), `Queue`, `Transcript`, `SkipsUnseenTicketEvents`: evento de outro ticket, autorização.

**Critérios de aceite:**
- [ ] estado e erro conferidos, nunca contagem de render

**Verificação:** `php vendor/bin/phpunit tests/Feature/Inbox`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** fase 1 · **Arquivos prováveis:** `Livewire/Inbox/Inbox.php`, `Queue.php`, `Transcript.php`, `Concerns/SkipsUnseenTicketEvents.php` · **Tamanho:** M · **Quem:** Sonnet

### 3.1b Guardas do compositor — pendente

**Descrição:** `ComposesMessages` (limite de envio, anexo inválido), `TakesNotes` (rápido demais), `NewConversation`, `TicketTags`.

**Critérios de aceite:**
- [ ] mensagem de erro conferida
- [ ] nada de `assertSeeHtml` com marcação

**Verificação:** `php vendor/bin/phpunit tests/Feature/Inbox`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** fase 1 · **Arquivos prováveis:** `Livewire/Inbox/Concerns/ComposesMessages.php`, `TakesNotes.php`, `NewConversation.php`, `TicketTags.php` · **Tamanho:** M · **Quem:** Sonnet

### 3.1c Guardas de alertas, editor e contato — pendente

**Descrição:** `Alerts/Bell`, `Automation/Editor`, `Contacts/ContactCard`, `Concerns/MovesRows`, `Hooks/RenderIfAnyCallRenders`.

**Critérios de aceite:**
- [ ] estado e erro conferidos

**Verificação:** `php vendor/bin/phpunit tests/Feature`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** fase 1 · **Arquivos prováveis:** os 5 citados · **Tamanho:** M · **Quem:** Sonnet

### 3.2a Telas de configuração — pendente

**Descrição:** Erros de validação em `BusinessHoursPage`, `Holidays`, `QuickReplies`, `Tags`, `Users`.

**Critérios de aceite:**
- [ ] erro de validação conferido por campo

**Verificação:** `php vendor/bin/phpunit tests/Feature/Settings`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** fase 1 · **Arquivos prováveis:** `Livewire/Settings/*` (5) · **Tamanho:** M · **Quem:** Sonnet

### 3.2b Sistema e primeiros passos — pendente

**Descrição:** `Settings/System`, `Setup/FirstSteps` (logo, segmento inválido), `Setup/Install`, `Settings/Concerns/RecoversHistory`.

**Critérios de aceite:**
- [ ] estado gravado e erro conferidos

**Verificação:** `php vendor/bin/phpunit tests/Feature/Settings tests/Feature/Setup`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** fase 1 · **Arquivos prováveis:** os 4 citados · **Tamanho:** M · **Quem:** Sonnet

### 3.3 Corridas reais — pendente

**Descrição:** `SaveCloseReason`, `StoreInbound`, `CloseUpdate`, `PanelPresence`, release do `SendOnce` em `ComposesMessages`.

**Critérios de aceite:**
- [ ] corrida provocada no banco (linha inserida antes), sem mock

**Verificação:** `php vendor/bin/phpunit tests/Feature`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** 3.1b · **Arquivos prováveis:** os 5 citados · **Tamanho:** M · **Quem:** Sonnet

### Checkpoint fase 3
- [ ] Suíte verde no CI · total medido · `--min` subido · revisão Opus

## Fase 4: bordas de IO com fakes do Laravel (área protegida primeiro)

### 4.0 Desenho das portas — feita

**Descrição:** Para cada borda: fake do Laravel ou porta.

**Critérios de aceite:**
- [ ] lista aprovada: nenhuma porta

**Verificação:** spec atualizada

**Dependências:** nenhuma · **Arquivos prováveis:** spec · **Tamanho:** XS · **Quem:** Opus

### 4.1a Restore: origem do arquivo — pendente

**Descrição:** `RestoreSource` (29, 50, 60, 72-74, 132, 145-146), `Livewire/Settings/Backups` (88-90, 94-95, 133-135), `BackupStatus:88-89`, `CheckBackupHealthCommand:54-55`. Risco: warning do `fopen` vira `ErrorException`; se virar, reescrever preservando a mensagem.

**Critérios de aceite:**
- [ ] mensagem que o admin vê conferida
- [ ] temporário/órfão apagado conferido

**Verificação:** `php vendor/bin/phpunit tests/Feature/Backup`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** fase 1 · **Arquivos prováveis:** os 4 citados · **Tamanho:** M · **Quem:** Sonnet + Opus revisa

### 4.1b Restore: inspeção e portão — pendente

**Descrição:** `DumpInspector` (`Process::fake` com timeout e TOC lixo), `BackupReview:80-81`, `RestoreGate:62-65` (mock de `AdminDatabase`).

**Critérios de aceite:**
- [ ] mensagem dos 2 minutos e do banco `postgres` conferidas

**Verificação:** `php vendor/bin/phpunit tests/Feature/Backup`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** os 3 citados · **Tamanho:** S · **Quem:** Sonnet + Opus revisa

### 4.1c Restore: troca de banco e manutenção — pendente

**Descrição:** `AdminDatabase` (retry com `Sleep::assertSleptTimes`, undo dos renames, `report`), `RestoreDatabase:112-113`, `Maintenance` (down/up reais).

**Critérios de aceite:**
- [ ] `SwapFailed` e `assertReported` conferidos
- [ ] lock liberado

**Verificação:** `php vendor/bin/phpunit tests/Feature/Backup`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** 1.4 · **Arquivos prováveis:** os 3 citados · **Tamanho:** S · **Quem:** Sonnet + Opus revisa

### 4.2a Bucket — pendente

**Descrição:** `RunBackup:78`, `SendTicketMedia` (órfão apagado), `ResolveMessageMediaJob` (59, 102, 118-119), `AvatarStorage`, `ContactPhotoProxy`.

**Critérios de aceite:**
- [ ] arquivo órfão apagado na falha
- [ ] exceção com a mensagem do disco

**Verificação:** `php vendor/bin/phpunit tests/Feature`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** os 5 citados · **Tamanho:** M · **Quem:** Sonnet

### 4.2b Leitura binária de mídia — pendente

**Descrição:** `Mp4Size`, `ProtoMedia`, `AvatarImage` com bytes de `pack()`; `PrepareMediaCommand` com bucket vazio.

**Critérios de aceite:**
- [ ] medida nula/0 conferida por caso
- [ ] exit 1 e mensagem do comando

**Verificação:** `php vendor/bin/phpunit tests/Unit tests/Feature/Media`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** 1.2 · **Arquivos prováveis:** os 4 citados · **Tamanho:** M · **Quem:** Sonnet

### 4.3a Atualização — pendente

**Descrição:** `ReleaseRegistry`, `ApplyUpdate` (Coolify 500), `Preflight` (YAML inválido), `UpdateSettings`, `UpdateWatchCommand` restante.

**Critérios de aceite:**
- [ ] mensagem ao usuário e estado gravado

**Verificação:** `php vendor/bin/phpunit tests/Feature/Update`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** 1.2 · **Arquivos prováveis:** os 5 citados · **Tamanho:** M · **Quem:** Sonnet

### 4.3b WAHA — pendente

**Descrição:** `ChannelCard` (catches), `SendsTestMessage`, `WahaClient`, `WahaQr`, `WahaWebhookController`.

**Critérios de aceite:**
- [ ] mensagem do `fail()` conferida; QR limpo em 278

**Verificação:** `php vendor/bin/phpunit tests/Feature/Waha tests/Feature/Settings`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** os 5 citados · **Tamanho:** M · **Quem:** Sonnet

### 4.3c Google — pendente

**Descrição:** `GoogleAccount` (sem refresh token, token URL falha), `GoogleConnectionController:41-42`, `SyncContactToGoogle`.

**Critérios de aceite:**
- [ ] `needs_reauth` gravado; mensagem de reconexão

**Verificação:** `php vendor/bin/phpunit tests/Feature/Google`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** 2.2b · **Arquivos prováveis:** os 3 citados · **Tamanho:** S · **Quem:** Sonnet

### 4.4a Jobs e comandos — pendente

**Descrição:** `ImportHistoryJob`/`RecoverMessagesJob` (`middleware()`), `DrainOutboxJob`, `FillContactNameJob`, `PgStatStatementsCommand`.

**Critérios de aceite:**
- [ ] chave `history:<id>` conferida
- [ ] saída "não ativada"

**Verificação:** `php vendor/bin/phpunit tests/Feature`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** nenhuma · **Arquivos prováveis:** os 5 citados · **Tamanho:** M · **Quem:** Sonnet

### 4.4b Providers e serviços soltos — pendente

**Descrição:** `FortifyServiceProvider` (11º POST do passkey = 429), `FluxAppearanceHash` (extrair `fromHtml`, decisão 3), `SessionPurger`, `CspReports`, `ExpireBotSessionsCommand`.

**Critérios de aceite:**
- [ ] 429 conferido
- [ ] `RuntimeException` com HTML sem hash

**Verificação:** `php vendor/bin/phpunit tests/Feature tests/Unit`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** 1.1 · **Arquivos prováveis:** os 5 citados · **Tamanho:** M · **Quem:** Sonnet

### 4.4c Fechar em 100 % — pendente

**Descrição:** Sobras (`DefaultSectors`, `DefaultTags`, o que o CI ainda listar); `--min=100`; `CONSTRAINTS.md` (projeto 100 %; o que mudou 100 % a partir de 28/12/2026).

**Critérios de aceite:**
- [ ] CI verde com `--min=100`
- [ ] guarda do piso verde (ou `regua-aprovada` pedido)

**Verificação:** `php vendor/bin/phpunit <arquivos tocados>`; `composer check:task`; total no log do job `tests` do CI; `node .github/scripts/floor-guard.mjs`

**Dependências:** 4.1a–4.4b · **Arquivos prováveis:** `composer.json`, `CONSTRAINTS.md`, sobras · **Tamanho:** S · **Quem:** Sonnet; Haiku lista as sobras do log

### Checkpoint fase 4
- [ ] CI verde com `--min=100` · revisão Opus · dono aprova o `CONSTRAINTS.md`

## Fase 5: qualidade além da linha (paralela à fase 4)

### 5.1 Infection medido — pendente

**Descrição:** Conferir PHPUnit 12.5 e `LARAVEL_PARALLEL_TESTING` por worker antes de instalar; `infection.json5` nos módulos protegidos; workflow semanal + manual com pcov.

**Critérios de aceite:**
- [ ] relatório como artefato
- [ ] MSI na tabela "Medido" do `CONSTRAINTS.md`

**Verificação:** workflow manual no CI; `node .github/scripts/floor-guard.mjs`

**Dependências:** fase 1 · **Arquivos prováveis:** `composer.json`, `infection.json5`, workflow, `CONSTRAINTS.md` · **Tamanho:** M · **Quem:** Haiku confere versões; Sonnet instala

### 5.2 Cobertura de ramos medida — pendente

**Descrição:** Job semanal com Xdebug e `--path-coverage`, sem `--min`; serial se `--parallel` não funcionar.

**Critérios de aceite:**
- [ ] número na tabela "Medido"

**Verificação:** workflow manual no CI; `node .github/scripts/floor-guard.mjs`

**Dependências:** nenhuma · **Arquivos prováveis:** workflow, `CONSTRAINTS.md` · **Tamanho:** S · **Quem:** Sonnet

### 5.3 Mutantes sobreviventes — pendente

**Descrição:** Virar caso de teste onde há regra, nos módulos protegidos.

**Critérios de aceite:**
- [ ] MSI sobe
- [ ] todo teste novo confere comportamento

**Verificação:** `php vendor/bin/phpunit <testes tocados>`; `composer check:task`; total no log do job `tests` do CI

**Dependências:** 5.1 · **Arquivos prováveis:** testes dos módulos protegidos · **Tamanho:** M · **Quem:** Sonnet

### Checkpoint fase 5
- [ ] MSI e ramos gravados · dono decide se viram gate

## Bugs achados (viram PR própria, fora desta)

- `Mp4Size::boxHeader`: MP4 que termina num cabeçalho de caixa com tamanho 1 e menos de 8 bytes depois faz `unpack('J', ...)` lançar `ErrorException` não capturada (achado na 4.2b).
- `RestoreSource`: antes, falha de `fopen`/cópia subia como `ErrorException` (500, temporário no disco); a 4.1a passou a dar a mensagem ao admin e limpar. Mudança prevista pela decisão 3; citada na PR #253.

- `SaveCloseReason::delete`: na corrida (motivo usado entre a conferência e o delete) o Postgres devolve `23001` (restrict_violation), não `23503`; vira `QueryException` em vez de "já foi usado". A linha 69 só fica coberta com a correção (aceitar `23001`) — achado na 3.3.
- `AttachmentRules::inspect`: temporário do Livewire sumido faz o `finfo` lançar `ErrorException` (só visto em teste, não confirmado em uso real).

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

## Perguntas em aberto

- Infection aceita o PHPUnit 12.5 e o banco por worker? (conferir na 5.1)
- Merge: uma PR grande ao fim (#253, em rascunho) ou fatiar a branch por fase para o dono revisar?

## Revisão e entrega

- Cada commit: `composer check:task`; revisão Opus (`agent-skills:code-reviewer`) contra o `REVIEW.md` por fase; merge pelo dono.
- Nada vai para a produção por este trabalho. Bug achado por teste novo vira PR própria, citada aqui.
