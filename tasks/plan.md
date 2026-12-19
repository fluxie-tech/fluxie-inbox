# Plano: ramos e mutação a 100 %

Source spec: docs/specs/ramos-e-mutacao-100.md

**Spec de origem:** `docs/specs/ramos-e-mutacao-100.md` (aprovada em 18/12/2026, com as decisões do dono). Plano aprovado em 18/12/2026.
**Lista de tarefas:** `tasks/todo.md`. Execução com `build auto`: para só nos checkpoints, em dúvida da spec ou em mudança de risco.
**Base:** `ramos-e-mutacao-100-base.txt` (ramos) e o artefato `infection-50136614454` (mutantes), do run 50136614454.

## Visão geral

O trabalho tem quatro passos:
1. Dar ao CI a lista exata do que falta e um jeito barato de medir uma fatia.
2. Tirar de uma vez os ramos fantasmas do PHP 8.4+.
3. Fechar os módulos protegidos, um por PR.
4. Ligar o gate semanal e repetir no `app/` inteiro.

## Decisões de arquitetura

| Decisão | Por quê |
|---|---|
| Fase 1 antes de qualquer teste | uma parte grande dos 143 ramos são desvios `JMP_FRAMELESS`; corrigi-los no código evita escrever teste para ramo que não existe |
| Uma PR por módulo, medida com o filtro `arquivos` do `workflow_dispatch` | a morte de mutante só vale no CI; o filtro corta a rodada para os arquivos da fatia |
| Equivalente reescrito, nunca suprimido; prova no corpo da PR | decisão do dono |
| `strict_types` arquivo por arquivo | decisão do dono: uma quebra fica num lugar só |
| Quem executa | Opus planeja e revisa; Sonnet codifica cada fatia em worktree e banco próprios (memória "testes concorrentes"); Haiku pesquisa |

## Fase 0: régua e ferramenta (1 PR, `ci(qualidade)`)

- [ ] **0.1 Lista de ramos descobertos no artefato**
  - Aceite: o `merge-coverage.php` grava `ramos-descobertos.txt` (`arquivo:linha_inicial-linha_final função`, caminho a partir de
    `app/`) junto do `ramos.txt`. A lógica é a do script que gerou a base.
  - Verificar: rodada manual; a lista bate com a base.
  - Arquivos: `.github/scripts/merge-coverage.php`
  - Depende de: nada. Tamanho: XS.
- [ ] **0.2 Filtro `arquivos` no `workflow_dispatch`**
  - Aceite:
    - Com o input preenchido (caminhos de `app/` separados por espaço), o `mutacao` usa essa lista no lugar da lista dos protegidos
      e o `ramos` troca o `<source>` pelos mesmos arquivos.
    - A rodada agendada não muda.
    - O número de fatias continua 12/24; uma fatia sem arquivo sai limpa.
  - Verificar: `gh workflow run qualidade-semanal.yml -f arquivos="app/Services/Bot/Answers/Cnpj.php"`, depois o artefato.
  - Arquivos: `.github/workflows/qualidade-semanal.yml`, talvez `.github/scripts/fatia.sh` e os dois `merge-*.php` (fatia vazia)
  - Depende de: 0.1. Tamanho: M.
- [ ] **0.3 `CONSTRAINTS.md` com os números de hoje**
  - Aceite: a tabela "Medido" mostra ramos a 93,51 % (2059/2202) e MSI a 97,89 % (3323 mutantes, 70 escapados), run 50136614454.
  - Verificar: `node .github/scripts/floor-guard.mjs`; o rótulo `regua-aprovada` se a guarda pedir.
  - Arquivos: `CONSTRAINTS.md`

**Checkpoint 0
  - Depende de: nada. Tamanho: XS.:** a rodada filtrada roda em minutos, não em horas, e os dois artefatos trazem as listas.

## Fase 1: ramos fantasmas (1 PR mecânica, `style`)

- [ ] **1.1 `use function` no `app/` inteiro**
  - Aceite:
    - O `pint.json` liga a importação de funções nativas.
    - **A conferir no Context7 (PHP-CS-Fixer):** o `global_namespace_import` só converte chamada já qualificada (`\trim`). Talvez
      precise de `native_function_invocation` (`@all`) junto, ou em duas passadas.
    - Nenhum `JMP_FRAMELESS` sobra no `app/`, conferido com o dump de opcodes (`opcache.opt_debug_level=0x10000`) em todos os arquivos.
  - Verificar: `vendor/bin/pint`, a suíte inteira, PHPStan e o script do dump.
  - Arquivos: `pint.json` e o `app/` (mudança gerada)
  - Depende de: Checkpoint 0. Tamanho: mecânica (muitos arquivos, gerada; revisão por amostra e pelo dump).
- [ ] **1.2 `match` exaustivo sobre enum**
  - Aceite:
    - `BackupKind::label` e `NodeFactory::make` (e outros que a nova medição mostrar) sem o ramo do `UnhandledMatchError`.
    - O PHPStan continua acusando caso de enum faltando.
    - A forma fica decidida e provada nos dois arquivos.
  - Verificar: os testes dos dois arquivos e o PHPStan.
  - Arquivos: `app/Services/Backup/BackupKind.php`, `app/Services/Bot/Nodes/NodeFactory.php`
  - Depende de: 1.1. Tamanho: S.
- [ ] **1.3 Nova base**
  - Aceite: rodada semanal manual completa depois do merge; a base `.txt` da spec é atualizada e os números por módulo abaixo
    são recontados.
  - Arquivos: `docs/specs/ramos-e-mutacao-100-base.txt`, `tasks/plan.md` e `tasks/todo.md`
  - Depende de: 1.1 e 1.2 mescladas. Tamanho: XS.

**Checkpoint 1 (parar e mostrar ao dono):**
- [ ] A base nova só mostra ramos com condição de verdade.
- [ ] A suíte inteira, o PHPStan e o PHPMD estão verdes.
- [ ] As fatias da fase 2 estão reescritas neste plano com as tarefas por arquivo (aceite, verificação e tamanho) a partir da base nova.

## Fase 2: módulos protegidos (uma PR por fatia, um commit por tarefa)

Base nova (run 50414321421, 18/12/2026): ramos a 98,75 % (26 na lista) e MSI a 97,97 % (67 vivos), em 39 arquivos. Os números de linha
estão em `docs/specs/ramos-e-mutacao-100-base.txt`. As Policies e o LiveSessions, o BotEntry e o WaitBudget (ramos) já estão em 100 %.

A coluna "Caminho" é a hipótese de partida. As marcadas com ✓ já passaram no PHPStan max num protótipo. Nenhuma é trocar o cast por
um disfarce dele (`"{$x}"`, `strval`): isso só esconde o mutante.

| Tarefa | Arquivo | Ramos | Mutantes | Caminho |
|---|---|---|---|---|
| 2.1a Respostas (S) | `Answers/Cpf`, `Answers/Cnpj` | 0 | 3 | `Str::numbers` e `Str::of()->replaceMatches()->upper()` ✓; dígitos por `array_map(intval(...))` |
| | `Answers/Data` | 0 | 5 | `[, $dia, $mes, $ano] = array_map(intval(...), $m)` ✓ |
| 2.1b Blocos de escolha (M) | `ChoiceNode` | 2 | 1 | teste: resposta com a sessão sem `_choices`/`_menu`; número nulo sem `?? 0` |
| | `MenuNode` | 1 | 1 | opção que não é texto: teste pelo menu mostrado |
| | `MenuSetoresNode` | 0 | 1 | tirar o `array_values` e afrouxar o tipo do retorno (a ordem já vem certa) |
| | `PerguntaNode` | 1 | 0 | teste: pergunta sem variável |
| 2.1c Blocos de valor (S) | `CondicaoNode` | 1 | 2 | teste com variável ausente, com espaços e com número; `strict_types` |
| | `SalvarContatoNode` | 0 | 2 | `strict_types` e teste com valor numérico |
| | `NotaNode` | 0 | 1 | `Str::of()->replaceMatches()` |
| 2.2 Fluxo (M) | `FlowValidator` | 1 | 3 | teste: etiqueta não escolhida (`?`); visita com conjuntos no lugar dos estados 0/1/2 |
| | `NodeData` | 0 | 1 | `strict_types` e teste com número |
| | `WaitBudget` | 0 | 3 | reescrever o acúmulo sem o piso `0` artificial; provar o timeout e os erros |
| 2.3a Motor (M) | `BotEngine`, `BotSimulator` | 1 | 2 | teste: sessão sem bloco atual; um ponto de saída |
| | `Step`, `ChoiceReply` | 0 | 4 | tirar o padrão de `minutes`; lista única no lugar do mapa de `true` |
| | `SimulatedEffects` | 1 | 0 | teste: mídia com e sem legenda |
| 2.3b Textos e formato (M) | `Vars`, `LiveEffects`, `EditorConfig` | 0 | 5 | tipo na origem; tirar `array_values` |
| | `FlowGraphShape`, `WorkflowCards` | 2 | 1 | teste: grafo sem `nodes`; `JSON_THROW_ON_ERROR` no lugar do cast |
| 2.3c Publicação (S) | `WorkflowPublisher`, `WorkflowTemplates` | 1 | 6 | tipo `array<int, int>` no validador (só usa `in_array`); número da versão pela última versão |
| 2.4 Backup (M) | `BackupCatalog`, `DatabaseDumper`, `RunBackup` | 4 | 4 | conexão lida num lugar só: `DatabaseDumper` e `AdminDatabase` têm a mesma função; `getConfig('chave')` |
| 2.5a Bancos (M) | `AdminDatabase`, `SideDatabase`, `StoredDatabase` | 7 | 9 | depende da 2.4; nomes por `array_filter(is_string(...))` ✓ |
| 2.5b Arquivo e progresso (M) | `BackupReview`, `DumpInspector`, `PrepareRestore`, `RestoreProgress` | 2 | 3 | teste: upload sem caminho real e estado corrompido |
| 2.6 Inbox (M) | `ApplyMessageChange` | 2 | 0 | teste: evento sem canal e sem `payload` |
| | `EditTicketMessage`, `RevokeTicketMessage` | 0 | 4 | tipo na origem (`chatId()` e `fullWaId()`) |
| | `SlaClock` | 0 | 6 | aviso em conta inteira (`intdiv`) ✓; consulta e datas sem `clone`/`?->` |

Aceite de toda tarefa: 0 ramo descoberto e 0 mutante vivo nos arquivos dela, na rodada avulsa. Dependência: só a 2.5a (da 2.4).

Roteiro de cada fatia, nesta ordem:

1. **Ramo real descoberto:** caso novo no teste que já cobre o comportamento (dataset quando o comportamento for o mesmo), conferindo
   estado, banco, evento, resposta ou log. Ramo sem comportamento: apagar ou reescrever, nunca teste.
2. **Mutante escapado:**
   - Reescrever até ele sumir ou um teste de comportamento matá-lo.
   - Candidatas por família:
     - Cast: tipar na origem ou `strict_types` no arquivo.
     - `array_values`: lista construída direto.
     - Padrão ou estado numérico: tirar o padrão, ou trocar por enum ou constante.
     - `return` antecipado: um ponto de saída.
   - A prova vai no corpo da PR.
   - A entrada em `mutacao-equivalentes.md` vira "reescrito em #N".
3. **Timeout ou erro:** uma linha de prova (o laço que não termina e por quê).
4. **Testes do arquivo:**
   - Cada teste confere comportamento.
   - Cenários iguais ficam juntos num dataset.
   - Teste duplicado sai.
   - O rótulo `testes-aprovados`, quando o floor-guard pedir.
5. **Verificar:**
   - `composer check:task`.
   - Suíte inteira em paralelo.
   - `gh workflow run qualidade-semanal.yml -f arquivos="<arquivos da fatia>"`.
   - **Aceite:** 0 ramo descoberto e 0 mutante escapado ou sem cobertura nesses arquivos.

**Checkpoint 2 (parar e mostrar ao dono):** a rodada semanal completa, sem filtro, mostra `Branches: 100.00%`, `escapedCount: 0` e `notCoveredCount: 0`.

## Fase 3: gate semanal (1 PR)

- [ ] **3.1 Os scripts das fatias falham abaixo de 100**
  - Aceite:
    - O `merge-coverage.php` sai com código 1 quando algum ramo fica descoberto e imprime a lista.
    - O `merge-infection.php` sai com código 1 quando `escaped + notCovered > 0` e imprime os mutantes.
    - A rodada filtrada também aplica o gate, só aos arquivos dela.
  - Arquivos: os dois `merge-*.php`
- [ ] **3.2 `CONSTRAINTS.md`**
  - Aceite: ramos e mutação dos protegidos saem da tabela "Medido" e entram na de regras ("100 %", gate semanal).
  - Rótulo `regua-aprovada` se a guarda pedir.
  - Arquivos: `CONSTRAINTS.md`

## Fase 4: `app/` inteiro

- [ ] **4.1 Medir**
  - Aceite: rodada manual com `arquivos=app`, com número de fatias e timeouts ajustados se não couber.
  - Resultado: ramos e mutantes por pasta.
- [ ] **4.2 Plano próprio**
  - Aceite: as fatias por área, no mesmo roteiro da fase 2, num `ramos-e-mutacao-100-app-plano.md`, revisado pelo dono antes de começar.
- [ ] **4.3 Gate estendido**
  - Aceite: a rodada agendada mede o `app/` inteiro, e o `CONSTRAINTS.md` também.

## Fase 5: README

- [ ] **5.1** A linha 216 do README diz "Cobertura | 100 % de linhas, ramos e mutação", com a data e o run.

## Riscos e mitigação

| Risco | Impacto | Mitigação |
|---|---|---|
| A regra do Pint não converte chamada sem `\` | alto (a fase 1 não tira os fantasmas) | conferir no Context7 antes; se preciso, `native_function_invocation` e depois `global_namespace_import` |
| `strict_types` quebra conversão usada em produção | médio | arquivo por arquivo, suíte inteira, e só nos arquivos com mutante de cast |
| Família de mutante sem reescrita que passe no PHPStan max e no PHPMD | médio | volta ao dono como pergunta; sem supressão |
| Teste intermitente derruba o gate semanal | médio | resolver os instáveis conhecidos (EngineExtraNodes, TicketTimeline) antes da fase 3 |
| Custo de CI do `app/` inteiro | médio | a 4.1 mede antes de prometer prazo |

## Status

| Tarefa | Status |
|---|---|
| Spec | aprovada (18/12) |
| Fases 0 a 3 | concluídas (19/12; detalhe em `tasks/todo.md`) |
| Fase 4 | medida (4.1); plano próprio em `docs/specs/ramos-e-mutacao-100-app-plano.md`, aguardando o dono |
| Fase 5 | pendente |
