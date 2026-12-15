# Plano: cobertura de 100 % com portas nas bordas

Spec: `docs/specs/cobertura-100.md` (decisões de 15/12/2026). Execução por subagentes: Haiku em fatia mecânica, Sonnet (medium/high) no que
pede julgamento, Opus na revisão de cada PR e no desenho das portas. Os subagentes não fazem commit; o orquestrador comita cada fatia.
Cada PR sai da `origin/main` numa branch própria, passa pelo CI verde e é revisada contra a regra "teste confere comportamento".

Tamanho de fatia: até ~8 arquivos de `app/`, porque até a fase 0 terminar cada medição é um run de CI.

## Catraca do gate

Depois de cada PR com o CI verde, o `--min` do `composer coverage` sobe para o total medido arredondado para baixo (apertar é livre). Começa
em 97 na fase 0 e termina em 100 na fase 4. Não há meta por fase: as linhas por fase não foram contadas.

Toda PR que mexe no `CONSTRAINTS.md` (0.2, fechamento da fase 4, 5.1, 5.2) roda a guarda do piso antes de abrir; se ela acusar número sem
direção (o valor da tabela "Medido"), pedir o rótulo `regua-aprovada` ao dono.

## Fase 0: medir (1 PR)

| # | Fatia | Quem | Verificação |
|---|---|---|---|
| 0.1 | pcov no laço local: extensão na máquina (Windows, PHP do projeto) ou alvo de teste no `compose.yaml` com pcov; escolher o que roda a suíte em paralelo contra o Postgres de teste | Sonnet high | `composer coverage` local dá o mesmo total do CI |
| 0.15 | Três ramos descobertos são um `continue;` sozinho em arquivo quase todo coberto (`GoogleBatch:23`, `SlaClock:130`, `AttendanceReport:255`). Com o pcov local, escrever o caso que passa pelo `continue` e conferir que a linha fica verde. Se não ficar, é limite do medidor e cai na decisão 3 da spec (reescrever) | Sonnet medium | relatório antes e depois |
| 0.2 | `--min=97` no `composer.json`; `CONSTRAINTS.md` com a catraca | Haiku | CI verde |

## Fase 1: apagar e reestruturar (1 PR; decisões 1 a 4 da spec)

| # | Fatia | Quem | Verificação |
|---|---|---|---|
| 1.1 | Apagar o código morto aprovado (`ResetUserPassword` + registro, `Logout`, `label()` sem chamada) | Haiku | busca sem referência, PHPStan, suíte |
| 1.2 | `default => null` em `match`: em `UpdateWatchCommand` o `match` é sobre `UpdateStatus` (enum), então os status restantes entram nomeados e o `default` sai; em `HandleWahaEvent` (evento WAHA desconhecido) e `ProtoMedia::tiffOrientation` (cabeçalho TIFF inválido) é entrada de fora: fica e ganha caso de teste | Sonnet medium | PHPStan max verde sem ignore |
| 1.3 | Relações de model (decisão 2) e linhas sem comportamento reescritas (decisão 3: ouvintes vazios, `usleep`) | Sonnet medium | idem |

## Fase 2: regras puras e contratos (2 PRs)

| # | Fatia | Quem | Verificação |
|---|---|---|---|
| 2.1 | Contrato dos eventos de broadcast (um teste, dataset com os 7+ eventos; canal, nome e payload que o JS lê) | Sonnet medium | nomes batem com `resources/js` |
| 2.2 | Regras de domínio sem caso: `CondicaoNode` (diferente, preenchida), `Version`, `GooglePhones`, `GoogleContactFinder`, `GoogleFieldMatch`, `FlowValidator` (ligação para bloco inexistente), `BusinessHours`, `SlaClock`, `AttendanceReport`, `TicketTimeline`, `WaitLabel`, `ContactFieldRules`, `AttachmentRules`, `Node::answer` | Sonnet medium | casos novos no dataset do teste que já existe, não teste novo |
| 2.3 | Motor do Bot: `BotEngine`, `BotEntry`, `Effects/*` (ramos de erro e de saída) | Sonnet high | fluxo simulado (`BotSimulator`) quando der |

## Fase 3: telas e corridas (2 PRs)

| # | Fatia | Quem | Verificação |
|---|---|---|---|
| 3.1 | Guardas das telas Livewire (Inbox, Queue, Transcript, ComposesMessages, TakesNotes, NewConversation, TicketTags, Bell, Editor, ContactCard): limite de envio, autorização, ticket já encerrado, evento de outro ticket. Conferir estado e erro, nunca contagem de render | Sonnet high | revisão: nada de `assertSeeHtml` com marcação |
| 3.2 | Telas de configuração (Settings/*, Setup/*, Team): erros de validação e ouvintes vazios (`refreshList`, `refresh`) testados pelo evento que os dispara | Sonnet medium | idem |
| 3.3 | Corridas reais: `SaveCloseReason` (nome duplicado entre conferência e insert; motivo em uso), `StoreInbound` (mesma mensagem duas vezes), `CloseUpdate`, `PanelPresence`, release do `SendOnce` em `ComposesMessages` | Sonnet high | corrida provocada no banco, sem mock |

## Fase 4: portas nas bordas (3 a 4 PRs, uma por borda)

Ordem pelo risco para o cliente: backup e restauração primeiro (área protegida no `REVIEW.md`). Teste antigo que usa mock de fachada e
passa a usar o fake da porta: só acrescentar; a guarda do piso barra asserção removida e não há rótulo que libere.

| # | Fatia | Quem | Verificação |
|---|---|---|---|
| 4.0 | Desenho das portas: para cada borda da tabela da spec, decidir fake do Laravel ou porta; assinatura mínima; nome em português como o resto | Opus | lista curta aprovada pelo dono |
| 4.1 | Restore: `RestoreSource`, `DumpInspector`, `BackupReview`, `AdminDatabase`, `RestoreGate`, `RestoreDatabase`, `Maintenance` (+ `Sleep::fake` no lugar do `usleep`); `Livewire/Settings/Backups`, `BackupStatus`, `CheckBackupHealthCommand` | Sonnet high + Opus revisa | regra PHPat por porta; teste de falha com a mensagem que o admin vê |
| 4.2 | Backup e mídia no bucket: `RunBackup`, `SendTicketMedia`, `ResolveMessageMediaJob`, `AvatarStorage`, `ContactPhotoProxy`, `PrepareMediaCommand`; leitura binária (`Mp4Size`, `ProtoMedia`, `AvatarImage`) com fixtures | Sonnet high | arquivo órfão apagado na falha |
| 4.3 | Rede: `Update/*` (GHCR, Coolify, Preflight), `Google/*`, `GoogleConnectionController`, `Waha/*`, `ChannelCard`, `SendsTestMessage` com `Http::fake` e `ConnectionException` | Sonnet medium | mensagem ao usuário e estado gravado |
| 4.4 | Resto: jobs (`middleware()` de `ImportHistoryJob`/`RecoverMessagesJob`, retornos cedo), `PgStatStatementsCommand`, `ExpireBotSessionsCommand`, `FortifyServiceProvider` (limite do passkey), `DevCommandsServiceProvider`, `FluxAppearanceHash`, `SessionPurger`, `CspReports`, `Default*` | Sonnet medium | `--min=100` verde |

Fecha a fase: `--min=100`, `CONSTRAINTS.md` atualizado (cobertura do projeto 100 %; cobertura do que mudou 100 % a partir de 28/12/2026,
quando sai do aviso).

## Fase 5: qualidade além da linha (1 PR, pode rodar em paralelo à fase 4)

| # | Fatia | Quem | Verificação |
|---|---|---|---|
| 5.1 | Antes de instalar: conferir que a versão atual do Infection aceita PHPUnit 12.5 e que o banco por worker sobe (o Laravel exige `LARAVEL_PARALLEL_TESTING` além do `TEST_TOKEN`). Depois: Infection em `require-dev`, `infection.json5` com `source` nos módulos protegidos, `threads`; workflow semanal + manual com pcov; relatório como artefato | Sonnet high | primeiro MSI gravado no `CONSTRAINTS.md` (medido, não imposto) |
| 5.2 | Cobertura de ramos: job semanal com Xdebug e `--path-coverage` só no relatório (sem `--min`); conferir se roda com `--parallel`, senão serial | Sonnet medium | número gravado no `CONSTRAINTS.md` |
| 5.3 | Mutantes sobreviventes do primeiro relatório nos módulos protegidos: virar casos de teste onde há regra | Sonnet high | MSI sobe; nenhum teste sem asserção de comportamento |

## Revisão e entrega

- Cada PR: `composer check:task`, revisão por Opus (`agent-skills:code-reviewer`) contra o `REVIEW.md`, CI verde, merge pelo dono.
- Nada vai para a produção por este trabalho: só código de teste, portas e remoção de código morto. Mudança de comportamento real (ex.: um
  bug achado por um teste novo) vira PR própria, citada aqui.
