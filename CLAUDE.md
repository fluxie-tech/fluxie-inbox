# CLAUDE.md

<!-- CODEGRAPH_START -->
## CodeGraph

In repositories indexed by CodeGraph (a `.codegraph/` directory exists at the repo root), reach for it BEFORE grep/find or reading files when you need to understand or locate code:

- **MCP tool** (when available): `codegraph_explore` answers most code questions in one call — the relevant symbols' verbatim source plus the call paths between them, including dynamic-dispatch hops grep can't follow. Name a file or symbol in the query to read its current line-numbered source. If it's listed but deferred, load it by name via tool search.
- **Shell** (always works): `codegraph explore "<symbol names or question>"` prints the same output.

If there is no `.codegraph/` directory, skip CodeGraph entirely — indexing is the user's decision.
<!-- CODEGRAPH_END -->

## Régua de qualidade

Leia `CONSTRAINTS.md` antes de escrever código e nunca o enfraqueça para uma mudança passar. As regras de testes novos estão lá.

## Fluxo de trabalho (qualquer processo)

O Claude Code já ativa as skills de `.claude/skills/` pela descrição de cada uma; o fluxo abaixo diz a ordem e quem faz cada passo.

**Todo pedido que muda código começa em Especificar**, também bug pequeno com causa óbvia: diagnóstico e perguntas ao dono são parte do `/especificar`, não licença para pular. A sessão principal não chama o `implementador` sem `SPEC.md` (ou spec delta) confirmado e `tasks/todo.md` do `planejador`. Os comandos só o dono digita (`disable-model-invocation`); se ele pediu a mudança sem o comando, a sessão segue o roteiro de `.claude/commands/especificar.md` e depois o de `planejar.md`. A "autonomia até o staging" abaixo vale da fase Construir em diante.

| Fase | Comando | Skill | Agente |
|---|---|---|---|
| Especificar | `/especificar` | spec-driven-development (`interview-me` se o pedido estiver vago) | sessão principal pergunta; `auxiliar` confere as skills com o GitHub |
| Planejar | `/planejar` | planning-and-task-breakdown | `planejador` |
| Construir | `/construir` (`auto` = plano inteiro) | incremental-implementation, test-driven-development, frontend-ui-engineering | `implementador`, uma tarefa por chamada |
| Testar | `/testar` | test-driven-development | `implementador`; `revisor-de-testes` quando o comportamento muda |
| Revisar | `/revisar` | code-review-and-quality | `revisor` |
| Entregar | `/entregar` | shipping-and-launch | `revisor`, `revisor-de-testes`, `auditor-seguranca` e `auditor-desempenho` em paralelo; a sessão principal junta num go/no-go |

Avulsos: `/regua` (CONSTRAINTS.md), `/acessibilidade` (`conferente-visual`), `/desempenho` (`auditor-desempenho`), `/simplificar` (`implementador`, revisão do `revisor`).

- Em tela: o `conferente-visual` confere no Chrome (browser-testing-with-devtools, accessibility-engineering) nos checkpoints.
- Mudança em ticket, mensagem ou dado de produção (ex.: desfazer, reabrir): o pedido ao `revisor` inclui `doubt-driven-development`.
- Autonomia "até o staging" (decisão do dono, 12/12): em cada PR o fluxo segue sozinho: `implementador` → `revisor` (Opus) → PR → merge com o CI verde → pré-release `vX.Y.Z-rc.N` → atualizar o staging pela tela Configuração → Sistema → `conferente-visual` no staging. Tarefas pequenas do mesmo assunto vão juntas numa PR. Para só em falha ou decisão nova. Release estável e produção só com pedido do dono; a produção também se atualiza pela tela Sistema (`docs/deploy.md`).
- Ao terminar um processo, `SPEC.md` e `tasks/` vão para arquivo (como em `docs/redesenho/arquivo/`, com um README do que ficou de fora). O próximo processo começa do zero, então antes de arquivar a regra de processo aprendida no caminho (ex.: como medir, falso positivo recorrente) sobe para o agente em `.claude/agents/`, o `DESIGN.md` ou o `CONSTRAINTS.md`; no arquivo ela se perde. Capturas de tela não entram no git (repositório público).
- Achado de subagente só vai ao dono depois de a sessão principal conferir que não é conteúdo do ambiente nem falso positivo já registrado (busque em `docs/**/arquivo/`).

## Quem implementa (custo)

- Todo agente (sessão principal e subagentes) localiza código pelo CodeGraph antes de ler arquivo inteiro ou rodar grep: `codegraph explore "<símbolos>"` primeiro; ler arquivo só para o que ele não cobriu. Todo pedido a subagente repete essa regra, e o relatório lista as consultas feitas.

- Skills do agent-skills rodam nos subagentes, não na sessão principal: cada agente de `.claude/agents/` já começa com as skills do seu papel (`implementador`: incremental/TDD/frontend; `planejador`: planning; `revisor`: code-review/acessibilidade; `conferente-visual`: browser/acessibilidade; `revisor-de-testes`: TDD; `auditor-seguranca`: security; `auditor-desempenho`: performance/browser). `doubt-driven-development` vai no pedido ao `revisor`. Na sessão principal fica só o que exige falar com o dono (entender o pedido, `interview-me`, decisões por AskUserQuestion) e a escolha do comando/agente pela tabela do fluxo acima, sem carregar a skill inteira.

- A sessão principal (Opus) só planeja, pergunta ao dono, delega e revisa. Código de implementação vai para o subagente `implementador` (`.claude/agents/`, Sonnet, esforço medium), uma tarefa do `tasks/todo.md` por chamada, em sequência quando mexem no mesmo arquivo. A ferramenta Agent devolve na hora: o subagente roda em segundo plano e avisa por notificação quando termina. Para tarefas em sequência, dispare **uma** chamada do `implementador` por vez e só dispare a próxima depois da notificação de término da anterior; nunca duas chamadas no mesmo script ou na mesma resposta. Em paralelo, só agentes que só leem (ex.: os quatro do `/entregar`).
- Pesquisa pontual só leitura: subagente `pesquisador` (Haiku). Tarefa mecânica já decidida (copiar, trocar texto, rodar comando): `auxiliar` (Haiku). Varredura grande só leitura: `Explore`. Sem `model`, todo subagente usa Sonnet (`CLAUDE_CODE_SUBAGENT_MODEL` em `.claude/settings.json`).
- Plano de cada processo: `planejador` (Opus), que grava em `tasks/`.
- Revisão independente do diff antes de cada PR: `revisor` (Opus). Segurança (`auditor-seguranca`, Opus) e desempenho (`auditor-desempenho`, Sonnet) no `/entregar`. Conferência no Chrome nos checkpoints: `conferente-visual` (Sonnet). Testes afetados por mudança de comportamento: `revisor-de-testes` (Sonnet). Todos só relatam, em arquivo de relatório (nunca leem `.env` nem `.env.coolify.local`).
- Agent teams só para frentes independentes que rodam juntas (ex.: telas diferentes), com `isolation: worktree`, 3 a 5 colegas e "use Sonnet" no pedido. Cada colega é uma sessão inteira: custa mais que subagente. Com teams ligado, não dê `name` a um subagente comum (ele vira colega).
