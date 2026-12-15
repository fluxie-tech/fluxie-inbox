# Spec: cobertura de 100 % com portas nas bordas — V1

Status: decisões respondidas em 15/12/2026; nenhuma etapa começa sem pedido do dono.
Origem: pedido de 15/12/2026 ("levantar a cobertura a 100 % usando Clean Architecture e técnicas complementares"). Decisões tomadas
na mesma data, por pergunta com opções:

- **Meta:** 100 % literal de linhas em `app/`, gate `--min=100`, sem lista de exclusão.
- **Arquitetura:** portas (interface + adaptador real + fake) só nas bordas de IO. Nada de reorganizar o app em Domain/Application/Infrastructure.
- **Técnicas complementares:** mutation testing, teste de contrato dos eventos, cobertura local, cobertura de ramos.

## Premissas (corrija agora ou sigo com elas)

1. Trabalho em branches próprias a partir da `origin/main`, uma PR por fatia do plano; esta spec e o plano entram numa PR de docs.
2. Os módulos do mutation testing são os que o `REVIEW.md` protege (lista abaixo). Confirmado pelo dono.
3. Infection e cobertura de ramos rodam em CI semanal (segunda, junto do Lighthouse) e manual. Confirmado pelo dono.
4. Limite de lentidão: o job `tests` não fica mais de 10 % mais lento. Confirmado pelo dono.
5. Nada disto muda comportamento em produção. Bug achado por teste novo vira PR própria.

## Comandos

- Suíte com cobertura (CI; aqui não mede, sem pcov): `composer coverage` (`php artisan test --parallel --coverage --min=<catraca> --coverage-cobertura=storage/logs/cobertura.xml`)
- Testes de um arquivo: `php vendor/bin/phpunit tests/Feature/Backup/RunBackupTest.php`
- Fim de cada fatia: `composer check:task` (Pint, gitleaks, guarda do piso, PHPStan max, testes afetados)
- Guarda do piso isolada: `node .github/scripts/floor-guard.mjs`
- Linhas descobertas de um run do CI: log do job `tests` (`gh run view <id> --log --job <job>`), linhas com `..` e `%` abaixo de 100

## Estrutura

- Código: `app/` (o único diretório medido, `phpunit.xml` → `<source>`).
- Testes: `tests/Unit` (regra pura, dataset) e `tests/Feature/<Área>` (tela, job, comando, com Postgres). Caso novo entra no teste que já
  cobre o comportamento; arquivo novo só quando não há.
- Regras de camada: `tests/Architecture/LayerRules.php` (PHPat, lido pelo PHPStan).
- Spec e plano: `docs/specs/cobertura-100.md` e `docs/specs/cobertura-100-plano.md`.

## Estilo de código

O dos testes que já existem: nome em português no formato `test_<comportamento>`, cenários em dataset (`#[DataProvider]`) quando o
comportamento é o mesmo, asserção sobre estado, banco, evento ou mensagem. Referência: `tests/Unit/QueueOverviewTest.php` (dataset nomeado por
cenário) e `tests/Feature/Backup/RunBackupTest.php` (falha de disco com disco Mockery parcial).

## Estratégia de testes

- Unit para regra pura (Bot, SLA, versões, telefones); Feature para tela, job, comando e borda de IO.
- Falha externa com o fake do Laravel ou o seam que já existe (ver "Portas nas bordas").
- Cobertura: catraca no `--min` até 100; linhas alteradas 100 % no fim (diff-cover).
- Qualidade além da linha: Infection (MSI) e cobertura de ramos, medidos e não impostos.

## Limites

- **Sempre:** seguir a ordem da seção "Como 100 % literal convive com a régua"; rodar `composer check:task` antes de cada commit; uma fatia por
  commit; ler o `CONSTRAINTS.md` e o `REVIEW.md`.
- **Perguntar antes:** apagar algo fora da lista das decisões; criar porta (interface) nova; nova dependência (Infection é a única prevista);
  mudar workflow do CI além dos jobs semanais da fase 5; mexer no `REVIEW.md`; afrouxar qualquer número do `CONSTRAINTS.md`.
- **Nunca:** `@codeCoverageIgnore` ou exclusão no `phpunit.xml`; teste pulado; asserção removida; teste que confere marcação HTML; mudar comportamento de produção sem PR própria.
  Pular o render é comportamento de desempenho declarado: evento que não muda o que a tela mostra pode ser conferido só com
  `assertRenderSkipped()`. Nunca se confere que a tela redesenhou nem quantas vezes: isso se prova pelo estado visível.

## Ponto de partida (medido)

- 97,3 % de linhas (job `tests` dos PRs #248, #250 e #252, três branches de docs com o mesmo `app/`). A lista de linhas descobertas
  saiu **idêntica** nos três runs: a cobertura é determinística, então um gate de 100 % não deve ficar intermitente.
- 128 arquivos abaixo de 100 %, quase todos com 1 a 5 linhas descobertas. Lista com as linhas: run 49575895119 (job `tests`).
- Esta máquina não mede cobertura (sem pcov nem Xdebug); as imagens Docker também não têm pcov. Hoje cada medição custa um CI.

## Como 100 % literal convive com a régua

O `REVIEW.md` barra "teste novo que só existe para subir a cobertura" e o `CONSTRAINTS.md` proíbe `@codeCoverageIgnore`. Os dois
continuam valendo. A regra deste trabalho, para cada linha descoberta, nesta ordem:

1. **Não tem comportamento?** Apagar (código morto) ou reestruturar (ramo impossível que só existe para o PHPStan). Nunca teste.
2. **Tem comportamento observável?** Teste que confere estado, banco, evento, resposta ou log. Mensagem de erro mostrada ao usuário, arquivo
   órfão apagado, `report()` chamado e corrida resolvida contam como comportamento.
3. **O comportamento depende de falha do mundo externo** (disco, bucket, processo, rede, relógio)? Primeiro o fake do Laravel
   (`Http::fake`, `Process::fake`, `Storage::fake`, `Sleep::fake`, `Cache`, `Queue`/`Event`/`Bus`). Só quando ele não consegue
   provocar a falha, uma porta.

Um teste que não passa no item 2 é achado de revisão, mesmo que suba a cobertura.

Linha sem comportamento que não dá para apagar: reescrever o código (decisão 3).

## Portas nas bordas (a parte de Clean Architecture)

Padrão da casa, já usado em `App\Services\Bot\Effects`: a interface fica ao lado do serviço que a usa (`BotEffects`), com um adaptador real
(`LiveEffects`) e um de teste (`SimulatedEffects`). Sem pasta `Contracts`, sem camada nova. Ligação no container (`AppServiceProvider`).

Candidatas, a confirmar uma a uma na fatia (o fake do Laravel tem prioridade):

| Borda | Onde está a linha descoberta | Por que o fake do Laravel talvez não baste |
|---|---|---|
| Arquivos locais do restore (`File::`, `fopen`, `filemtime`) | `Restore/RestoreSource`, `DumpInspector`, `BackupReview` | falha de leitura/gravação e arquivo órfão antigo |
| Banco de administração e troca de banco | `Restore/AdminDatabase`, `RestoreGate`, `RestoreDatabase` | conexão recusada e falha no meio do rename |
| Modo manutenção (`Artisan::call('down'/'up')`) | `Restore/Maintenance` | efeito global no processo de teste |
| Bucket S3 (gravação) | `RunBackup`, `RestoreSource`, `SendTicketMedia`, `ResolveMessageMediaJob` | `Storage::fake` não falha ao gravar |
| Leitura binária de mídia | `Inbox/Mp4Size`, `Inbox/ProtoMedia`, `Media/AvatarImage` | dá para cobrir com arquivo de fixture; porta só se não der |
| GHCR, Coolify, Google, WAHA | `Update/*`, `Google/*`, `Waha/*` | `Http::fake` com `ConnectionException` deve bastar |

**Resultado da fatia 4.0 (desenho por Opus, 15/12/2026): nenhuma porta nova.** Em todas as bordas, o fake do Laravel ou um seam que já
existe alcança as linhas descobertas: disco Mockery parcial (`Storage::set`, como em `RunBackupTest`), `Storage::build` com `root` num arquivo,
`DB::extend('pgsql_admin')` ou mock de `AdminDatabase`, `Artisan down/up` reais com driver de cache, `Http::fake` com `ConnectionException`,
`Process::fake`, `Sleep::fake`, `Exceptions::fake`, bytes com `pack()` para mídia. Risco anotado: em `RestoreSource` (linhas 59-61 e 71-74) o
warning do `fopen` pode virar `ErrorException` antes do `=== false`; se for assim, reescrever (decisão 3), preservando a mensagem ao admin.
A "Clean Architecture" deste trabalho fica, então, na regra de dependência que o PHPat já cobra; porta só se uma fatia provar que o fake não alcança.

Se alguma porta for criada: regra nova no `tests/Architecture/LayerRules.php` (PHPat), para cada porta criada, só o adaptador real depende da fachada ou função que ele
embrulha. Apertar regra é livre; não precisa de decisão de régua.

## Técnicas complementares

- **Contrato dos eventos de broadcast:** um teste com dataset para todos os `App\Events\*` que fazem broadcast, conferindo canal e nome
  (`broadcastOn`, `broadcastAs`, `broadcastWith`). É o contrato com o JS (`resources/js`); cobre 7 arquivos.
- **Cobertura local:** pcov no laço local (imagem de teste ou extensão na máquina), para medir uma fatia sem esperar o CI.
- **Mutation testing (Infection):** nos módulos que o `REVIEW.md` protege (motor do Bot e validação de fluxo, SLA, backup e restauração,
  permissões, envio de mensagem). Conferido na documentação: aceita pcov, tem `--git-diff-lines` (só as linhas do PR), `--min-msi` e
  `--min-covered-msi`, e em paralelo passa `TEST_TOKEN` por worker. **A conferir na fatia 5.1:** o banco por worker do Laravel também exige
  `LARAVEL_PARALLEL_TESTING` (`ParallelTesting::inParallel()`, no vendor), que o Infection não passa; e se a versão atual aceita o PHPUnit 12.5. Entra **medido, não imposto**: MSI na tabela
  "Medido, ainda não imposto" do `CONSTRAINTS.md`; o dono decide depois se vira gate.
- **Cobertura de ramos:** `--path-coverage` exige Xdebug (pcov só mede linha). Job semanal separado, também medido e não imposto. A conferir
  na fatia 5.2 se funciona com `--parallel` (paratest); se não, roda serial.

## Fora do escopo

- Reorganizar o app em camadas, repositórios para Eloquent, use cases para cada ação.
- Cobertura de `resources/`, `routes/`, `config/`, `database/` (o `phpunit.xml` mede só `app/`; continua assim).
- Testes JS além do que já existe.
- Apagar testes existentes (a meta de suíte menor é de outro trabalho; aqui só se junta teste novo com antigo quando forem do mesmo comportamento).

## Decisões do dono (15/12/2026)

1. **Código morto, apagar na fase 1:** `Actions/Fortify/ResetUserPassword` e o registro no `FortifyServiceProvider` (a feature
   `resetPasswords` está desligada no `config/fortify.php`); `Livewire/Actions/Logout` (nenhuma referência à classe; as outras ocorrências de
   "Logout" são o enum de auditoria, o evento do Laravel e o middleware `LogoutInactiveUser`); `QueueSort::label()` e os rótulos de
   `NodeType::label()` sem chamada, conferidos na fatia antes de apagar.
2. **Relações de model** (`AuditLog::actor`, `MessageEdit::message`, `MessageReaction::message`, `WorkflowVersion::workflow`): apagar as que
   o app não usa; as usadas ganham teste pela tela que as usa.
3. **Linha sem comportamento que não sai:** reescrever o código para a linha sumir, mesmo quando a reescrita só serve ao medidor (ex.: ouvinte
   vazio `refreshList(): void {}` vira o `$refresh` do Livewire, a conferir na documentação do Livewire 4; `usleep` vira `Sleep` do Laravel,
   que tem fake). O `REVIEW.md` não muda: teste sem regra continua sendo achado.
4. **`DevCommandsServiceProvider`:** teste que liga o ambiente local e confere que o comando `queue` registrado inclui a fila `realtime`.
5. **Premissas 2 a 4 confirmadas:** Infection e cobertura de ramos em CI semanal e manual, medidos e não impostos; mutation testing só nos
   módulos protegidos; limite de 10 % de lentidão no job `tests`.

## Critérios de aceite

- `composer coverage` com `--min=100` verde no CI, e o `CONSTRAINTS.md` atualizado (regra "Cobertura do projeto" = 100 %; "Cobertura do que
  mudou" = 100 % quando sair do aviso).
- Nenhum `@codeCoverageIgnore`, nenhuma exclusão nova no `phpunit.xml`, guarda do piso verde em todas as PRs.
- Todo teste novo confere comportamento (regra do item 2 acima); revisão de cada PR aponta os que não conferem.
- Cada porta nova tem regra PHPat e fake usado em pelo menos um teste de falha.
- Infection e cobertura de ramos rodando em CI semanal, com os números na tabela "Medido, ainda não imposto".
- Suíte não fica mais lenta que hoje em mais de 10 % (tempo do job `tests`).

## Perguntas em aberto

- Nenhuma bloqueando. A conferir na execução: o warning do `fopen` no `RestoreSource` (fatia 4.1) e o `LARAVEL_PARALLEL_TESTING` para o
  Infection (fatia 5.1).

## Riscos

- **Gate de 100 % em toda PR:** qualquer linha nova sem teste reprova. É o que o dono pediu; o custo aparece em PR pequena. O diff-cover
  (linhas alteradas) mostra o buraco direto no PR, então o diagnóstico é rápido.
- **Teste de falha frágil:** simular falha com mock de fachada (`Storage::shouldReceive`) quebra a cada refatoração. Por isso a porta:
  o fake é do domínio, não da biblioteca.
- **Guarda do piso e o `CONSTRAINTS.md`:** subir um mínimo passa calado, mas a guarda acusa qualquer número sem direção que mude (o 97,3 % da
  tabela "Medido" é um) e pareia linhas pela primeira célula (a tabela de regras e a "Medido" têm as duas "Cobertura do projeto"). As PRs que
  mexem no `CONSTRAINTS.md` podem precisar do rótulo `regua-aprovada` mesmo apertando: rodar `node .github/scripts/floor-guard.mjs` antes de
  abrir.
- **Asserção removida não tem rótulo que libere:** a guarda barra apagar teste ou tirar `assert…` de teste que ficou, e o `regua-aprovada`
  não cobre isso. Reescrever teste antigo (de mock de fachada para fake) só acrescentando; apagar código morto que tenha teste exige decisão.
- **Ramos de corrida** (`UniqueConstraintViolationException` em `SaveCloseReason` e `StoreInbound`, `CloseUpdate` "já fechada"):
  provocar a corrida de verdade (linha inserida antes do insert) e não por mock.
