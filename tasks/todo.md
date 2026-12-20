# Tarefas: ramos e mutação a 100 %

Plano: `tasks/plan.md` · Spec: `docs/specs/ramos-e-mutacao-100.md` · Base: `docs/specs/ramos-e-mutacao-100-base.txt`

**Skills, em ordem:**
- Em toda tarefa: `incremental-implementation` + `test-driven-development`.
- No workflow do CI: `ci-cd-and-automation`.
- Na regra do Pint: `source-driven-development` (doc pelo Context7).
- Na reescrita de equivalente e no `strict_types`: `doubt-driven-development`.
- Antes de cada PR: `code-review-and-quality`.
- Nas decisões novas: `documentation-and-adrs`.
- No fim de cada fase: `git-workflow-and-versioning`.

**Execução:** `build auto`, parando nos checkpoints, em dúvida da spec ou em mudança de risco.

## Fase 0: régua e ferramenta (branch `ci/qualidade-fase-0`)
- [x] 0.1 `merge-coverage.php` grava `ramos-descobertos.txt`
- [x] 0.2 Filtro `arquivos` no `workflow_dispatch` do `qualidade-semanal`
- [x] 0.3 `CONSTRAINTS.md` "Medido" com 93,51 % e 97,89 % (run 50136614454)
- [x] Checkpoint 0: rodada filtrada em minutos; artefatos com as listas; `check:task` verde; PR mesclada · **parar e mostrar ao dono**

## Fase 1: ramos fantasmas
- [x] 1.1 `use function` no `app/` inteiro (Pint), sem `JMP_FRAMELESS` no dump de opcodes
- [x] 1.2 `match` exaustivo sobre enum sem o ramo do `UnhandledMatchError` (`BackupKind`, `NodeFactory`)
- [x] 1.3 Nova base (rodada semanal completa) e fase 2 reescrita por arquivo
- [x] 1.4 Ordem fixa de carga das classes no job `ramos` (o merge das fatias inventava ramos descobertos)
- [x] Checkpoint 1: ramos 98,75 %, MSI 97,97 % (run 50414321421) · **parar e mostrar ao dono**

## Fase 2: módulos protegidos (uma PR por fatia, um commit por tarefa; detalhe na tabela do plano)
- [x] 2.1a Answers: Cpf, Cnpj, Data
- [x] 2.1b Nodes: ChoiceNode, MenuNode, MenuSetoresNode, PerguntaNode
- [x] 2.1c Nodes: CondicaoNode, SalvarContatoNode, NotaNode
- [x] 2.2 Flow: FlowValidator, NodeData, WaitBudget (mais os erros e o timeout a provar)
- [x] 2.3a BotEngine, BotSimulator, Step, ChoiceReply, SimulatedEffects
- [x] 2.3b Vars, LiveEffects, EditorConfig, FlowGraphShape, WorkflowCards
- [x] 2.3c WorkflowPublisher, WorkflowTemplates
- [x] 2.4 BackupCatalog, DatabaseDumper, RunBackup
- [x] 2.5a AdminDatabase, SideDatabase, StoredDatabase (depois da 2.4)
- [x] 2.5b BackupReview, DumpInspector, PrepareRestore, RestoreProgress
- [x] 2.6 ApplyMessageChange, EditTicketMessage, RevokeTicketMessage, SlaClock
- [x] Checkpoint 2 (run 50438376143, 19/12/2026): rodada completa com `Branches: 100.00%`, `escapedCount: 0` e `notCoveredCount: 0` · **parar e mostrar ao dono**

## Fase 3: gate semanal
- [x] 3.0 Testes intermitentes conhecidos resolvidos (ver Pendências)
- [x] 3.1 `merge-coverage.php` e `merge-infection.php` falham abaixo de 100
- [x] 3.2 `CONSTRAINTS.md`: ramos e mutação dos protegidos viram regra
- [x] Checkpoint 3 (run 50484138959, 19/12/2026): gate verde na `main` · **parar e mostrar ao dono**

## Fase 4: `app/` inteiro
- [x] 4.0 `match` exaustivo nos enums fora dos protegidos (27 funções com `MATCH_ERROR` em `app/Enums`, `AuditLogText`, `UpdateWatchCommand`): mesmo padrão do 1.2
- [x] 4.1 Medir (`arquivos=app`): run 50490712690, 19/12/2026, ramos 97,79 % e MSI 85,08 %
- [x] 4.2 Plano próprio, aprovado pelo dono em 19/12/2026 com as decisões D1 a D3: `docs/specs/ramos-e-mutacao-100-app-plano.md`
- [x] Onda 0: T1 pulados e mortos por tempo · T2 ramos fantasmas do `metodo(...)` · P1 permissões (piloto)
- [x] Checkpoint 4.A (19/12/2026): 199 ramos e 2.881 vivos a fechar · **parar e mostrar ao dono**
- [x] Onda 1: S1 (#299), S2 (#300), S3 (#301), métodos estáticos fora dos modelos (#302 e #303)
- [x] Checkpoint 4.B (19/12/2026): run 50530850653 verde; faltam 161 ramos e 2.451 vivos · **parar e mostrar ao dono**
- [x] Onda 2: I1, I2, I3, I4, I5, I6, A1 (#305 a #311)
- [x] Checkpoint 4.C (20/12/2026): sem parar, por autorização do dono; resultados no plano
- [x] Onda 3: J1, J2, G1, G2, W1, M1 (#312, #313, #314, #316, #317)
- [x] Checkpoint 4.D (20/12/2026): sem parar, por autorização do dono; resultados no plano
- [x] Onda 4: U1, R1, L3, L4, L5 (#315, #318, #320, #321, #322)
- [x] Checkpoint 4.E (20/12/2026): sem parar, por autorização do dono; resultados no plano
- [x] Onda 5: L1, L2, L6, L7, L8 (#323 a #327)
- [x] Checkpoint 4.F (20/12/2026): sem parar, por autorização do dono; resultados no plano
- [x] 4.3 Gate estendido ao `app/` inteiro (run 50615441670, 20/12/2026)

## Fase 5: README
- [x] 5.1 Linha 216: "100 % de linhas, ramos e mutação", com a data e o run

## Pendências de outros trabalhos (vindas de `docs/arquivo/2026-12-cobertura-100-e-lid/todo.md`)
- [x] Tirar a exceção W1 do `CONSTRAINTS.md` (contagem do `AuditAction`, vence em 31/12/2026). PR própria, rótulo `regua-aprovada`.
- [ ] T7 do LID no staging: nova conversa com número antigo digitado com o 9 envia; contato antigo com o 9 errado volta a receber.
  Precisa de um número que o WhatsApp registre sem o 9. O inverso (digitado sem o 9, registrado com ele) passou em 20/12/2026, na
  Nova conversa e na correção pela ficha. Produção só com pedido do dono.
- [x] Testes intermitentes (19/12/2026):
  - `LiveEffectsTest::test_midia_so_envia_arquivo_da_pasta_bot` e `TranscriptTest::test_modo_leitura_so_com_evento_de_sistema_mostra_o_estado_vazio`: já estavam corrigidos (#253).
  - `EngineExtraNodesTest` e `TicketTimelineTest`: só falham com duas execuções ao mesmo tempo no mesmo checkout, que dividem o banco
    `fluxie_test`. Não é defeito do teste: rode uma de cada vez ou use worktree com banco próprio.
  - `SystemUpdateConcurrencyTest`: não reproduziu com cobertura (sozinho, na suíte inteira e 8 vezes com a CPU ocupada).
  - Achados na varredura da suíte com o relógio em horários e datas críticos: `TranscriptSyncTest` (falhava perto da meia-noite),
    `AuditPageTest` (falharia a partir de 01/01/2027) e `HistoryPageTest` (falharia quando as datas do provedor saíssem dos 30 dias).
