# CLAUDE.md

<!-- CODEGRAPH_START -->
## CodeGraph

In repositories indexed by CodeGraph (a `.codegraph/` directory exists at the repo root), reach for it BEFORE grep/find or reading files when you need to understand or locate code:

- **MCP tool** (when available): `codegraph_explore` answers most code questions in one call — the relevant symbols' verbatim source plus the call paths between them, including dynamic-dispatch hops grep can't follow. Name a file or symbol in the query to read its current line-numbered source. If it's listed but deferred, load it by name via tool search.
- **Shell** (always works): `codegraph explore "<symbol names or question>"` prints the same output.

If there is no `.codegraph/` directory, skip CodeGraph entirely — indexing is the user's decision.
<!-- CODEGRAPH_END -->

## Testes novos

- Um teste por comportamento; variações do mesmo caso viram cenários (data provider), não testes separados.
- Confira estado, banco ou evento, não marcação: nada de `assertSeeHtml`/regex com classe CSS, `wire:` ou `data-`.
- Não teste detalhe interno (quantas vezes renderiza, método privado), estilo (`app.css`) nem ferramenta de dev (seeders).
- Não escreva teste só para subir a cobertura.

## Skills (agent-skills)

- Toda tarefa começa pela skill `using-agent-skills` (`.claude/skills/`), que indica a skill da fase; siga os passos dela até a verificação.
- Redesenho (especificação em `docs/redesenho/`): `planning-and-task-breakdown` antes de cada fase; em cada PR, `incremental-implementation` + `frontend-ui-engineering` + `test-driven-development`; conferir com `browser-testing-with-devtools` e `accessibility-engineering`; `code-review-and-quality` antes do merge.
- Mudança em ticket, mensagem ou dado de produção (ex.: desfazer, reabrir): também `doubt-driven-development`.

## Quem implementa (custo)

- Todo agente (sessão principal e subagentes) localiza código pelo CodeGraph antes de ler arquivo inteiro ou rodar grep: `codegraph explore "<símbolos>"` primeiro; ler arquivo só para o que ele não cobriu. Todo pedido a subagente repete essa regra, e o relatório lista as consultas feitas.

- Skills do agent-skills rodam nos subagentes, não na sessão principal: cada agente de `.claude/agents/` já começa com as skills do seu papel (`implementador`: incremental/TDD/frontend; `planejador`: planning; `revisor`: code-review/acessibilidade; `conferente-visual`: browser/acessibilidade; `revisor-de-testes`: TDD). `doubt-driven-development` vai no pedido ao `revisor`. Na sessão principal fica só o que exige falar com o dono (entender o pedido, `interview-me`, decisões por AskUserQuestion) e a escolha da skill/agente pelo roteiro de `using-agent-skills` deste arquivo, sem carregar a skill inteira.

- A sessão principal (Opus) só planeja, pergunta ao dono, delega e revisa. Código de implementação vai para o subagente `implementador` (`.claude/agents/`, Sonnet, esforço medium), uma tarefa do `tasks/todo.md` por chamada, em sequência quando mexem no mesmo arquivo.
- Pesquisa pontual só leitura: subagente `pesquisador` (Haiku). Tarefa mecânica já decidida (copiar, trocar texto, rodar comando): `auxiliar` (Haiku). Varredura grande só leitura: `Explore`. Sem `model`, todo subagente usa Sonnet (`CLAUDE_CODE_SUBAGENT_MODEL` em `.claude/settings.json`).
- Plano de cada fase: `planejador` (Opus), que grava em `tasks/`.
- Revisão independente do diff antes de cada PR: `revisor` (Opus). Conferência no Chrome nos checkpoints: `conferente-visual` (Sonnet). Testes afetados por mudança de comportamento: `revisor-de-testes` (Sonnet). Todos só relatam, em arquivo de relatório.
- Agent teams só para frentes independentes que rodam juntas (ex.: telas diferentes), com `isolation: worktree`, 3 a 5 colegas e "use Sonnet" no pedido. Cada colega é uma sessão inteira: custa mais que subagente. Com teams ligado, não dê `name` a um subagente comum (ele vira colega).
