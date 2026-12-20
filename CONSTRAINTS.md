# Constraints

Última revisão: 2026-12-14, Jessé Pasqualin (entrevista `/constraints` do agent-skills). Em 20/12/2026, ramos e mutação passaram dos módulos
protegidos para o `app/` inteiro. A régua anterior está em `docs/arquivo/2026-12-regua-antiga/`.

Régua de qualidade do projeto. Leia antes de escrever código e não a enfraqueça para uma mudança passar: mudar a régua é decisão do dono,
num commit próprio. Afrouxar é barulhento (a guarda do piso aponta); apertar é livre.

## Piso (bloqueia sempre)

- Nenhuma supressão nova: `@phpstan-ignore`, `ignoreErrors` ou baseline que cresce no `phpstan.neon`, `@SuppressWarnings` ou regra afrouxada no
  `phpmd.xml`, `@codeCoverageIgnore`, `phpcs:ignore`, `gitleaks:allow`.
- Nenhum teste pulado (`markTestSkipped`, `markTestIncomplete`, `#[Skip]`) nem apagado, e nenhuma asserção removida de teste que ficou.
- Nenhum stub não implementado nem `catch` vazio.
- Nenhum segredo no código: o repositório é público.
- Este arquivo não é enfraquecido para uma mudança passar.

Conferido por `node .github/scripts/floor-guard.mjs` (diff contra `origin/main`; sai 1 com violação, 2 se não conseguiu rodar; no CI, a mudança
deste arquivo, ou a que afrouxa o `phpmd.xml`, só avisa se a PR tiver o rótulo `regua-aprovada`, e teste ou asserção que sai só avisa com
`testes-aprovados`, os dois postos pelo dono) e pelo `gitleaks` (sempre com `--redact`, para o valor do segredo não aparecer no log).

## Regras com número

| Dimensão | Regra | Por quê | Conferido por | Roda em |
|---|---|---|---|---|
| Estilo PHP | Pint sem diferença | Diff limpo na revisão | `vendor/bin/pint --test` (`--dirty` no laço rápido) | edição, CI |
| Tipos PHP | PHPStan nível `max` com Larastan e as regras de camada (PHPat) em `app/`, `bootstrap/app.php`, `config/`, `database/`, `routes/`, `tests/Architecture/` | Erro de tipo e camada violada aparecem antes do teste | `composer types:check` | fim da tarefa, CI |
| Complexidade | PHPMD em `app/` com o `phpmd.xml` | Método grande demais é onde o bug se esconde; depuração esquecida e `catch` vazio não chegam à produção | `composer complexity` | fim da tarefa, CI |
| Testes PHP | Suíte toda verde | Regra de negócio provada | `php artisan test --parallel`; no fim da tarefa só os testes ligados ao que mudou | fim da tarefa (afetados), CI (todos) |
| Cobertura do projeto | No mínimo 100 % | Toda linha de `app/` testada pelo comportamento ou apagada (`docs/specs/cobertura-100.md`) | `composer coverage` (`--min=100`) | CI |
| Ramos do `app/` inteiro | 100 %, sem ramo descoberto | Linha coberta não prova os dois lados de um "se" (`docs/specs/ramos-e-mutacao-100.md`) | `qualidade-semanal`, job `ramos-relatorio` (`merge-coverage.php`) | CI semanal (segunda) e manual |
| Mutação do `app/` inteiro | 100 %, sem mutante vivo, sem cobertura, pulado ou ignorado. Mutante equivalente se resolve reescrevendo o código, nunca suprimindo | Teste que passa com o código errado não prova nada | `qualidade-semanal`, job `mutacao-relatorio` (`merge-infection.php`). Rodada local no Windows não vale: dá kills falsos | CI semanal (segunda) e manual |
| Testes JS | Verdes | Funções puras do front provadas | `node --test tests/js` | CI |
| Segredos | Nenhum achado | Repositório público | `gitleaks git --redact` no histórico | edição (commits do branch e o não commitado), CI (histórico todo) |
| Dependências | Nada com aviso conhecido; dependency-review barra alta ou crítica no PR | Fonte externa: banco de vulnerabilidades | `composer security:audit`, `actions/dependency-review-action` | CI |
| Imagem | Nada crítico ou alto com correção publicada | Fonte externa: Trivy | `aquasecurity/trivy-action` em `security-scan.yml` | CI |
| Migrations | Nenhuma destrutiva nova (apagar, renomear, mudar tipo) | A produção atende clientes reais | `node .github/scripts/migration-guard.mjs` | CI (PR) |

## Novas, só avisam até 2026-12-28

Decisão do dono em 14/12: avisam por duas semanas para mostrar se dão falso alarme; em 28/12/2026 passam a bloquear, se não deram. Quem
mudar a data registra o motivo aqui.

| Dimensão | Regra | Por quê | Conferido por | Roda em |
|---|---|---|---|---|
| Cobertura do que mudou | Linhas alteradas no mínimo 100 % cobertas | O número que a mudança consegue mover; o projeto inteiro já está em 100 % | `diff-cover` sobre o Cobertura que a suíte do CI já gera (sem rodar duas vezes) | CI (PR) |
| Desempenho da página de login | LCP até 2500 ms, CLS até 0.1 | Limites "bom" do Core Web Vitals; o login é a única página sem sessão | Lighthouse contra `https://staging.inbox.fluxie.com.br/login` | CI semanal (segunda) e manual, contra o staging |

Cobertura do que mudou roda no laço local só com pcov (instalado na máquina do dono em 15/12/2026).

## Medido, ainda não imposto

| Métrica | Hoje | Direção | Fonte |
|---|---|---|---|
| Cobertura do projeto | 100 % de linhas (CI da PR #253, 15/12/2026) | não pode cair | log do job `tests` |
| LCP e CLS do login no staging | a gravar na primeira rodada do Lighthouse no CI | não podem crescer | job `dynamic` do `security-scan.yml` |
| Ramos do `app/` inteiro | 100 % (9.601 de 9.601, `qualidade-semanal`, run 50615441670, 20/12/2026) | não pode cair | job `ramos-relatorio` |
| Mutação do `app/` inteiro | 100 % (17.456 mutantes, nenhum vivo, 11 encerrados por tempo, mesma rodada) | não pode cair | job `mutacao-relatorio` |
| Cobertura de caminhos do `app/` inteiro | 38,28 % (mesma rodada) | só informa: fica fora da meta (`docs/specs/ramos-e-mutacao-100.md`) | artefato `ramos-*` do job `ramos-relatorio` |

## Onde cada checagem roda (orçamento)

| Momento | Comando | O que roda | Orçamento |
|---|---|---|---|
| Edição | `composer check:fast` | Pint nos arquivos alterados, gitleaks, guarda do piso | segundos |
| Fim da tarefa | `composer check:task` | `check:fast`, PHPStan (~70 s nesta máquina), PHPMD, testes ligados ao que mudou (`codegraph affected -d 1`) | até ~90 s |
| CI | `composer check:full` e os workflows | tudo acima, suíte inteira com cobertura, testes JS, audit, migration-guard, Trivy, diff-cover, Lighthouse | sem limite |

As regras de teste novo (um por comportamento, conferir estado e não marcação) estão no `REVIEW.md`.

## Exceções

| ID | Regra | Caminho | Motivo | Dono | Validade |
|---|---|---|---|---|---|
