# Spec delta: ramos e mutação a 100 % — V1

**Meta revogada pelo dono em 26/12/2026.** Ela gerou teste e código que só existiam para o número. Só as linhas do `app/` seguem a 100 %;
ramos e mutação são medidos toda semana, sem reprovar (`CONSTRAINTS.md`). O texto abaixo fica como histórico.

Status: implementada em 20/12/2026 (aprovada em 18/12/2026). O plano fica em `tasks/plan.md`, e as tarefas em `tasks/todo.md`.
Origem: `docs/specs/cobertura-100.md` (linhas a 100 %, implementada). Herda dela os comandos, a estrutura, o estilo, a ordem
"apagar/reescrever → teste de comportamento → fake do Laravel" e a lista **Nunca**. Aqui só o que muda.

Decisões do dono (18/12/2026, por pergunta com opções):

- **Meta:** ramos a 100 % e mutação a 100 %, aperfeiçoando os testes existentes do código que for mexido. O README passa a dizer
  "cobertura 100 %" quando a meta for alcançada.
- **Escopo:** primeiro os módulos protegidos (Bot, Backup, Policies e o envio/SLA do Inbox, os mesmos do `qualidade-semanal.yml`),
  depois o `app/` inteiro.
- **Mutante equivalente:** reescrever o código até o mutante sumir. Nada de supressão.
- **Gate:** semanal. A PR não é barrada por ramos ou mutação.

## Decisões anteriores que esta spec muda

| Antes (`cobertura-100.md`) | Agora |
|---|---|
| Infection e ramos "medidos, não impostos" | gate na rodada semanal |
| Mutação só nos módulos protegidos | protegidos e depois `app/` |
| Equivalentes listados em `mutacao-equivalentes.md` para o dono decidir | reescritos; o arquivo vira histórico |

## Objetivo

Os testes provarem o comportamento, e não só passarem pela linha. Ramo a 100 % garante que cada lado de cada decisão rodou. Mutação
a 100 % garante que um teste falha quando a decisão muda. Os dois juntos acham o que a cobertura de linhas não acha: asserção fraca e
código que não faz diferença.

## Ponto de partida (medido, run 50136614454 do `qualidade-semanal`, 17/12/2026)

| Métrica (módulos protegidos) | Hoje |
|---|---|
| Linhas | 100 % (1965/1965) |
| Ramos | 93,51 % (2059/2202): 143 descobertos em 48 classes; a lista com as linhas está em `ramos-e-mutacao-100-base.txt` |
| Caminhos | 26,71 % (896/3354), fora da meta |
| Mutação | MSI 97,89 %: 3323 mutantes, 70 escapados, 0 sem cobertura, 22 erros, 7 timeouts e 1 erro de sintaxe |

O `CONSTRAINTS.md` ainda mostra o MSI de 85,55 % e os ramos "a gravar". A fase 0 corrige.

## O que a pesquisa achou

1. **Ramos fantasmas das funções nativas (PHP 8.4+).** Numa classe com namespace, uma chamada sem `\` a função nativa "frameless"
   (`trim`, `substr`, `in_array`, `preg_replace`, `str_starts_with`, `implode`, `max`, `min`, `array_key_exists`…) compila para
   `JMP_FRAMELESS`: um desvio que confere em tempo de execução se existe uma função de mesmo nome no namespace. Esse lado nunca roda,
   e o Xdebug conta cada um como ramo descoberto.
   - **Prova** (dump de opcodes do `Cnpj.php`): 7 `JMP_FRAMELESS` com o código como está e 0 com `use function substr; use function
     preg_replace;`. O comportamento não muda.
   - **Quanto pesa:** 56 dos ramos da lista estão em linha sem nenhuma condição. A maioria é desse tipo; os outros são os dois casos do
     item 2 e os `return` antecipados.
   - **Correção mecânica para o `app/` inteiro:** a regra do Pint `global_namespace_import` (`import_functions: true`) ou
     `native_function_invocation`.
   - **Segundo fantasma, achado na fase 1:** o PHP troca a constante de outra classe pelo valor quando a classe já está carregada, e
     os opcodes mudam de número. Cada fatia do `ramos` carregava as classes numa ordem, e o merge somava formatos diferentes da mesma
     função. O `tests/xdebug-filtro.php` passou a carregar as classes medidas em ordem fixa.
2. **`match` exaustivo sobre enum, sem `default`.** O Xdebug conta o ramo do `UnhandledMatchError`, que nenhuma entrada alcança
   (`BackupKind::label`, `NodeFactory::make`). A reescrita escolhida não pode perder a checagem de caso faltando que o PHPStan faz hoje.
3. **Os 70 mutantes escapados.**
   - **Já provados equivalentes:** 66 estão em `mutacao-equivalentes.md`.
   - **Sem prova ainda:** 4 (`LiveQueue.php:28` Concat e ConcatOperandRemoval, `LiveTags.php:23` ReturnRemoval, `CondicaoNode.php:41` UnwrapTrim).
   - **Famílias e reescrita candidata.** Cada uma é uma hipótese a provar na fatia, passando no PHPStan max e no PHPMD sem ignore:
     - **CastString e CastInt** (~32): o cast que o PHPStan max exige porque os arquivos não declaram `strict_types`. Candidatas:
       - tipar na origem, com os acessores tipados que o Laravel já tem e com o `NodeData` da casa;
       - ligar `declare(strict_types=1)` no arquivo: o cast passa a ser necessário, e tirá-lo vira `TypeError`.
     - **UnwrapArrayValues** (6): `array_values` sobre o que já é lista, só pelo tipo `list<>`. Candidata: `->values()->all()` ou
       construir a lista direto.
     - **Increment e Decrement** (~12): valor padrão nunca lido (`Step`), estados numéricos (`FlowValidator`) e pisos que não importam
       (`WaitBudget`, `SideDatabase`, `BackupCatalog`). Candidatas: tirar o padrão, estado como enum ou constante comparada por
       identidade, e o piso que o domínio exige.
     - **ReturnRemoval com a regra sem `else` do PHPMD** (3): reestruturar o método para um único ponto de saída (`match` ou expressão).
     - **Outros:** MBString, PregQuote, CloneRemoval, NullSafeMethodCall, SpreadOneItem, LogicalOr, RoundingFamily, UnwrapStrReplace,
       TrueValue. Cada um tem a sua reescrita no próprio arquivo.
4. **Erros e timeouts.**
   - **Erros:** os 22 estão em `FlowValidator` e `WaitBudget`. O mutante causa recursão infinita, e o processo morre com a suíte vermelha.
   - **Timeouts:** os 7 são laços que não terminam.
   - **Como contam:** o Infection conta os dois como mortos, e esta spec segue a mesma regra. Cada timeout ganha uma linha de prova na
     fatia, porque o `infection.json5` registra que um timeout já escondeu um equivalente.
5. **O ciclo de verificação é caro.** A morte de mutante só vale no CI: no Windows o Infection dá kills falsos. O workflow semanal não
   aceita filtro, então cada fatia custa uma rodada inteira (mutação em 12 fatias com até 60 min cada, ramos em 24 fatias com até 80 min
   cada). Um filtro de arquivos no `workflow_dispatch` cortaria isso.

## Critérios de sucesso

- **Protegidos:**
  - O relatório juntado do `ramos` mostra `Branches: 100.00%`.
  - O `summary.json` juntado do `mutacao` mostra `escapedCount: 0` e `notCoveredCount: 0`.
  - As duas coisas valem na mesma rodada semanal.
- **Sem atalho:** nenhum `@infection-ignore-all`, `ignoreSourceCodeByRegex`, `ignore` por mutator, mutator desligado,
  arquivo tirado do `source` ou das fatias, `@codeCoverageIgnore` ou ignore novo no PHPStan ou no PHPMD.
- **Gate:** o `qualidade-semanal` falha quando os ramos ficam abaixo de 100 % ou quando sobra mutante escapado ou sem cobertura.
  - Quem confere são os scripts que juntam as fatias.
  - O `CONSTRAINTS.md` move as duas linhas da tabela "Medido" para a tabela de regras.
- **`app/` inteiro:** os mesmos números, com o mesmo gate, medidos sobre todo o `app/`.
- **README:** a linha 216 diz "100 % de linhas, ramos e mutação", com a data e o run que provam.
- **Comportamento e tempo:** nenhum comportamento de produção muda; a suíte inteira continua verde. O job `tests` da PR não fica mais de
  10 % mais lento.
- **Testes do arquivo mexido:**
  - Cada teste confere estado, banco, evento, resposta ou log.
  - Cenários do mesmo comportamento ficam juntos num dataset.
  - Teste duplicado sai (com o rótulo `testes-aprovados`).

## Fases (ordem de construção)

| Fase | O que entrega | Depende de |
|---|---|---|
| 0. Régua e ferramenta | o `merge-coverage.php` grava a lista de ramos descobertos (arquivo:linha) no artefato; o `CONSTRAINTS.md` passa a mostrar 93,51 % e 97,89 %; filtro de arquivos no `workflow_dispatch` | — |
| 1. Ramos fantasmas | regra `global_namespace_import` do Pint aplicada ao `app/` inteiro numa PR mecânica; `match` exaustivo reescrito; nova medição | 0 |
| 2. Protegidos | uma PR por módulo (Bot/Answers e Nodes → Bot/Flow → núcleo do Bot e Effects → Backup → Restore → Inbox → Policies): ramos reais testados pelo comportamento, mutantes reescritos e testes do arquivo revisados | 1 |
| 3. Gate semanal | scripts das fatias falham abaixo de 100; `CONSTRAINTS.md` | 2 |
| 4. `app/` inteiro | medir primeiro (o tamanho e o custo de CI ainda não são conhecidos); depois área por área, com o mesmo método; gate estendido | 3 |
| 5. README | linha 216 | 4 |

A fase 4 ganha um plano próprio depois da medição: hoje não se sabe quantos mutantes e ramos o `app/` inteiro tem.

## Limites (só o que muda em relação à spec de origem)

- **Sempre:**
  - Uma PR por fatia.
  - O `composer check:task` antes de cada commit e o CodeGraph antes de grep.
  - Teste em banco e worktree próprios quando houver outra execução rodando.
  - A prova de cada equivalente reescrito vai no corpo da PR.
- **Perguntar antes:**
  - Mudança de workflow além do filtro e do gate desta spec.
  - Dependência nova.
  - Xdebug na máquina local.
  - Apagar código com comportamento.
- **Nunca:**
  - Suprimir mutante ou ramo, de qualquer forma.
  - Teste que só existe para matar mutante, sem comportamento (regra do `REVIEW.md`).
  - Reescrita que mude o que o usuário vê ou o que é gravado.

## Fora do escopo

- **Caminhos a 100 %:** 26,71 % hoje; as combinações crescem exponencialmente e o dono não incluiu.
- **Testes JS e cobertura de `resources/`, `routes/`, `config/` e `database/`.**
- **Gate de ramos ou mutação na PR:** o dono escolheu o semanal.

## Decisões do dono sobre as perguntas (18/12/2026)

1. **PR #280:** volta a conferir as posições exatas do `DefaultWorkflow` e fica só com os textos de log.
2. **Funções nativas:** `use function` (regra `global_namespace_import` do Pint), aplicada ao `app/` inteiro numa PR mecânica.
3. **`declare(strict_types=1)`:** liberado, ligado arquivo por arquivo, na fatia que trata o arquivo e com a suíte inteira rodando.
4. **Filtro de arquivos no `workflow_dispatch` do `qualidade-semanal`:** liberado.
5. **Rótulos:** Claude põe o `testes-aprovados` e o `regua-aprovada` quando a PR deste trabalho precisar.

## Riscos

- **Reescrita que muda comportamento por engano.** Mitigação: a suíte inteira a 100 % de linhas, uma PR pequena por módulo e a prova
  do equivalente no corpo da PR.
- **Gate semanal instável.** Um teste intermitente vira falso alarme. A suíte precisa estar estável antes da fase 3; ver a memória
  sobre testes concorrentes e o histórico do `RestoreGateTest`.
- **Custo de CI.** As rodadas semanais já passam de 1 h; no `app/` inteiro, mais. É grátis em repositório público, mas cada fatia
  espera o resultado.
- **Mutante que só a reescrita mata e que piora o código.** Se para uma família nenhuma reescrita passar no PHPStan max e no PHPMD sem
  ignore, ela volta ao dono como pergunta, sem supressão.
