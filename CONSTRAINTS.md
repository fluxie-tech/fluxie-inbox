# Constraints

Última revisão: 2026-12-13, Jessé Pasqualin

Régua de qualidade do projeto. Todo agente lê este arquivo antes de escrever código e **não o enfraquece para uma mudança passar**. Mudar a régua é decisão do dono, num PR próprio.

## Piso (sempre vale, sem configuração)

- Nenhuma supressão nova de PHPStan (`@phpstan-ignore`, `ignoreErrors` no `phpstan.neon`, baseline que cresce) nem de PHPMD (`@SuppressWarnings`, regra afrouxada no `phpmd.xml`).
- Nenhum teste pulado (`skip`, `markTestSkipped`) nem apagado sem motivo na mensagem do commit.
- Nenhum assert removido ou trocado por um mais fraco para o teste passar.
- Nenhum stub não implementado nem `catch` vazio.
- Nenhum segredo no código (repositório público). `.env` e `.env.coolify.local` nunca são lidos nem impressos.
- Nenhum limite reduzido (cobertura, nível do PHPStan, alvo de toque).
- Este arquivo não é enfraquecido para uma mudança passar.

## Régua aplicada

| Dimensão | Regra | Conferido por | Roda em |
|---|---|---|---|
| Estilo PHP | Pint sem diferença | `vendor/bin/pint --test` (CI: `composer lint:check`) | hook `quality-gate` (arquivos PHP alterados), CI |
| Tipos PHP | PHPStan nível `max` na configuração inteira (`app/`, `bootstrap/app.php`, `config/`, `database/`, `routes/`, `tests/Architecture/`), com Larastan e as regras de camada (PHPat) | `vendor/bin/phpstan analyse` (CI: `composer types:check`) | hook `quality-gate` (a análise é da config inteira, não só do diff), CI |
| Complexidade | PHPMD em `app/` com `phpmd.xml` | `composer complexity` | antes de cada commit que mexe em `app/` (`implementador`, pelo `.claude/agents/implementador.md`), hook `quality-gate` (só em agent teams), CI |
| Testes PHP | Suíte toda verde | `php artisan test --parallel` | fim da tarefa (os afetados), CI (todos) |
| Cobertura | Mínimo de 80 % do projeto | `composer coverage` (`php artisan test --parallel --coverage --min=80`) | CI |
| Testes JS | Verdes | `node --test tests/js` | CI |
| Build | Compila sem erro | `npm run build` | quando mexe em CSS/JS, CI (imagem) |
| Dependências | Nada com aviso conhecido | `composer security:audit` (`composer audit --locked` e audit do npm) | CI (job `audit`) |
| Migrations | Nenhuma destrutiva nova (apagar, renomear, mudar tipo de coluna) | `node .github/scripts/migration-guard.mjs` | CI (PR) |
| Acessibilidade | WCAG 2.2 AA: foco visível, nome acessível, estado nunca só por cor, texto ≥ 12 px, alvo de **24 px no mouse e 44 px no toque** | skill `accessibility-engineering` e `conferente-visual` (`/acessibilidade`); regras em `DESIGN.md` e `docs/ui-botoes.md` | UI alterada: antes do PR |

## Testes novos

- Um teste por comportamento; variações do mesmo caso viram cenários (data provider), não testes separados.
- Confira estado, banco ou evento, não marcação: nada de `assertSeeHtml`, regex com classe CSS, `wire:` ou `data-`.
- Não teste detalhe interno (quantas vezes renderiza, método privado), estilo (`app.css`) nem ferramenta de dev (seeders).
- Não escreva teste só para subir a cobertura.
- A meta do dono é ter menos testes e menos frágeis, sem perder prova de regra de negócio.

## O que conta como baixar a régua

Quem implementa não faz, e o `revisor` e o `/regua guard` apontam como Important:

- Supressão nova de PHPStan, `ignoreErrors` novo ou nível abaixo de `max`.
- Supressão nova de PHPMD (`@SuppressWarnings`) ou parâmetro/código inventado só para calar uma regra.
- Teste pulado, apagado ou com asserção removida/enfraquecida sem substituto que prove a mesma regra.
- Troca de asserção por texto que aparece mais de uma vez na página.
- `--min=80` reduzido, ou arquivo/pasta excluído da cobertura ou do PHPStan só para passar.
- Alvo de toque abaixo de 44 px, texto abaixo de 12 px ou estado só por cor, para encaixar um layout.
- Regra de Pint, PHPMD ou de camada (PHPat) afrouxada, ou checagem do CI removida ou marcada como `continue-on-error`.

## Medido, ainda não imposto

| Métrica | Hoje | Direção |
|---|---|---|
| Cobertura do projeto | não medida neste arquivo; o CI barra abaixo de 80 % | não pode cair |

## Exceções

| ID | Regra | Caminho | Motivo | Dono | Validade |
|---|---|---|---|---|---|
| (nenhuma) | | | | | |
