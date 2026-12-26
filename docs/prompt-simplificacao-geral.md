# Simplificação geral (app/ e testes): pesquisa e prompt

Data: 17/12/2026. Substitui o spec da Fase 8 (mutação e ramos), descartado pelo dono: a simplificação vem antes, e mutação e ramos
voltam a ser medidos depois, sobre o código já simplificado.

## Decisões do dono (17/12)

- Alcance: `app/` e `tests/`.
- Ferramentas novas entram como dependência de dev, só para gerar candidatos (relatório, sem gate); o código muda à mão, item a item.
- Gate de mutação e ramos: quando voltar, semanal vermelha (decisão mantida para a fase seguinte).

## Pesquisa

### O projeto hoje

| Medida | Valor |
|---|---|
| `app/` | 501 arquivos, 39 013 linhas; maiores: `Services/Inbox` 7,2 mil, `Livewire` 8,1 mil, `Services/Bot` 3,3 mil |
| Maiores arquivos | `ComposesMessages` 501, `Ticket` 440, `Inbox` 384, `Transcript` 328, `AttendanceReport` 323, `Queue` 323 |
| `tests/` | 471 arquivos de teste, 73 883 linhas, 4133 métodos `test_` (quase 2 linhas de teste por linha de app) |
| Padrões que geram mutante equivalente | 234 casts, 65 `array_values(`, 483 `??`; 0 arquivos com `strict_types` |
| PHP | 8.5 (Docker e CI); `composer.json` ainda declara `^8.3` |
| Mutação (run 50069658790, antes da #269) | 3332 mutantes, 114 escapados, Covered MSI 96,58 % |
| Ramos (mesmo run) | 93,62 % (140 sem teste em 48 classes), caminhos 26,64 % |

Lições das ondas de mutação (`docs/specs/cobertura-100-plano.md`, `docs/arquivo/2026-12-ramos-e-mutacao/mutacao-equivalentes.md`): boa parte dos "equivalentes" sumiu
apagando campo morto, valor padrão nunca usado, cast e `array_values` redundantes; uma simplificação errada (o `trim` da resposta do
cliente no `BotEngine`) passou na suíte e voltou na revisão. Regra: simplificar exige prova para toda entrada, não só para a dos testes.
Casts e `array_values` que o PHPStan max exige não saem sem trocar a forma do código (ver `strict_types` abaixo).

### Ferramentas (só relatório)

| Ferramenta | O que dá | Cuidado |
|---|---|---|
| `shipmonk/dead-code-detector` 1.6 (extensão do PHPStan 2) | métodos, constantes e propriedades mortas; entende rotas, eventos, listeners, policies, jobs, middleware do Laravel | não conhece Livewire (método público chamado pela view parece morto); a doc sugere `@phpstan-ignore`/`ignoreErrors`, proibidos aqui: rodar num `phpstan` à parte, fora do `composer types:check` |
| `rector/rector` 2.x com `--dry-run` | sets `deadCode` e `codeQuality` (o antigo `earlyReturn` foi absorvido); `SafeDeclareStrictTypesRector` põe `declare(strict_types=1)` só onde é seguro | só lista; cada diff é candidato, não ordem |
| `driftingly/rector-laravel` 2.7 | regras de Laravel e Livewire (`withComposerBased(laravel: true, livewire: true)`) | suporte ao Laravel 13 não confirmado |
| `jscpd` 5 (via `npx`, sem instalar) | blocos duplicados em PHP e Blade | só aponta; extrair helper só se o trecho tem o mesmo motivo para mudar |
| PHPMD e CodeGraph (já no projeto) | complexidade; chamadores e impacto de cada símbolo | — |

Descartados: `tomasvotruba/unused-public` (arquivado) e `phpcpd` (arquivado). Não há ferramenta para método ou propriedade pública
de Livewire sem uso na view: é `grep` de `wire:` e `$wire` nas views. Todo método público de Livewire pode ser chamado pelo cliente,
então o que a view não usa deve ficar `protected`/`private` ou sair (ganho de segurança, não só de limpeza).

`strict_types`: com ele, tirar um cast vira `TypeError` em vez de conversão silenciosa, o que elimina a maior família de mutantes
equivalentes. Muda o comportamento em tipo inesperado (erro em vez de conversão), por isso é decisão do dono, arquivo a arquivo ou por área.

Não confirmado: PHP 8.5 no shipmonk e no rector-laravel (o requisito é só mínimo); suporte a Livewire 4 no rector-laravel.

### Testes

A régua trava a simplificação de testes: o `floor-guard` acusa teste apagado (`test-deleted`) e asserção removida
(`assertion-removed`). Juntar testes em dataset ou apagar teste redundante só passa com uma exceção `Wn` no `CONSTRAINTS.md`
(arquivo:linha, motivo, dono, validade), numa PR com `regua-aprovada`. Teste de código apagado vai junto com o código (a exceção
cita o código apagado como motivo).

## Prompt

Para colar numa sessão nova do Claude Code, na raiz do projeto, depois de `/agent-skills:code-simplify` (ou como argumento dele).

````text
Simplificação geral do Fluxie Inbox: app/ e tests/. Esta sessão faz SÓ a Fase 0 (inventário) e para.

## Contexto (decisões já tomadas, não reabrir)
- Leia antes: CLAUDE.md, CONSTRAINTS.md, REVIEW.md, docs/prompt-simplificacao-geral.md (pesquisa, números de partida e decisões do dono).
- Alcance: app/ (501 arquivos, 39 mil linhas) e tests/ (471 arquivos, 4133 testes). Objetivo: código e suíte que se entendem e mudam
  mais rápido, com menos teste frágil. Linha a menos não é meta; entender mais rápido é.
- Comportamento de produto NÃO muda. Toda entrada possível (não só a dos testes) produz a mesma saída, o mesmo erro e os mesmos efeitos,
  na mesma ordem. Já houve simplificação que passou na suíte e estava errada (trim da resposta do cliente no BotEngine): prove para toda
  entrada, com o chamador real (CodeGraph), antes de propor.
- Ferramentas de dev aprovadas, só para gerar candidatos: shipmonk/dead-code-detector, rector/rector, driftingly/rector-laravel;
  jscpd via npx. Nenhuma vira gate. O shipmonk roda num phpstan.neon separado (ex.: phpstan-morto.neon), fora do composer types:check.
- Busca de código: CodeGraph (codegraph_explore) antes de grep ou de ler arquivo inteiro.
- Subagentes: Haiku para levantamento mecânico (grep de wire: nas views, contagens), Sonnet para análise por área, Opus revisa o inventário.
- Português em tudo.

## Tarefa (Fase 0)
1. Numa branch nova a partir da origin/main (git switch -c chore/simplificacao-inventario origin/main), instale as três ferramentas como
   require-dev e rode em modo relatório: shipmonk (phpstan à parte), rector --dry-run com deadCode, codeQuality, rector-laravel
   (laravel e livewire) e SafeDeclareStrictTypesRector, jscpd em app/ e resources/views, composer complexity.
2. Livewire: liste método e propriedade pública que nenhuma view usa (wire:, $wire, @entangle, chamadas de outros componentes).
3. Testes: liste candidatos a juntar em dataset (mesmo comportamento, só a entrada muda), testes redundantes (o mesmo comportamento já
   afirmado em outro teste: cite os dois) e testes frágeis (conferem marcação, ordem, contagem de render, detalhe de implementação).
4. Para cada candidato, confirme com CodeGraph (chamadores, blast radius) e classifique:
   - apagar (morto de fato; prova: zero chamadores, inclusive dinâmicos, views, rotas, config, jobs e eventos);
   - simplificar (antes e depois em 1–3 linhas, por que preserva o comportamento para toda entrada);
   - strict_types (arquivo, o que muda em tipo inesperado);
   - teste (juntar, apagar ou reescrever; qual exceção Wn no CONSTRAINTS.md isso exige);
   - falso positivo (por quê; nunca vira ignore).
5. Escreva docs/specs/simplificacao-inventario.md: resumo com números (linhas, testes, candidatos por tipo e por área), depois uma
   seção por área (Inbox, Livewire, Bot, Backup, Google, Waha, Models, Support, Jobs, resto, testes), itens ordenados por ganho/risco,
   e no fim uma proposta de ondas (uma PR por onda, por área, ~300 linhas de diff no máximo cada, refatoração separada de qualquer correção).
6. Rode composer check:task (deve passar: só composer.json/composer.lock, phpstan-morto.neon, rector.php e o inventário mudaram) e
   faça commit. NÃO abra PR.

## Proibido
- Mudar qualquer arquivo de app/, tests/, resources/, config/, routes/, database/ nesta fase.
- Supressão de qualquer tipo (@phpstan-ignore, ignoreErrors, baseline, @SuppressWarnings, @codeCoverageIgnore, @infection-ignore) —
  inclusive na config separada do shipmonk: falso positivo vai para o inventário, não para ignore.
- Rodar rector sem --dry-run. Mexer no CONSTRAINTS.md, phpstan.neon, phpmd.xml ou workflows.
- Propor abstração nova, helper "para depois", interface ou camada. Simplificar é apagar, juntar ou tornar direto.
- Propor tirar cast ou array_values que o PHPStan max exige sem dizer o que o substitui (strict_types, tipo na borda, forma tipada).

## Pare e pergunte antes de
- Instalar qualquer pacote além dos três listados.
- Qualquer item que mude o que a pessoa atendente ou o cliente vê, migration, rota, config, fila ou evento público.

## Pare quando
- O inventário estiver escrito e commitado: mostre o resumo (números e top 10 por ganho), as decisões que precisam do dono
  (strict_types por área, exceções Wn de teste, itens de risco) com AskUserQuestion e opções, e encerre. As ondas só começam com pedido.
- Uma ferramenta não instalar ou não rodar no PHP 8.5: registre no inventário, siga com as outras e avise no resumo.

Feito quando: docs/specs/simplificacao-inventario.md existe, cobre app/ e tests/, cada item tem classificação e prova de uma linha,
nenhum arquivo de código mudou, composer check:task verde, commit na branch chore/simplificacao-inventario.
````

Depois do inventário, as ondas seguem o lifecycle de sempre (spec curto se o dono pedir, plano, build com Sonnet, revisão com Opus,
PR por onda com CI verde e merge delegado). Ao fim das ondas, uma rodada do `qualidade-semanal` mede mutação e ramos de novo, e a
Fase 8 (mutação e ramos com gate na semanal) é reescrita sobre o código novo.
