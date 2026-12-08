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
