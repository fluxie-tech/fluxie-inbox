# CLAUDE.md

Fluxie Inbox: central de atendimento por WhatsApp (Laravel 13, Livewire 4, Flux, PostgreSQL, Redis). O produto e quem usa estão em `PRODUCT.md`.

Responda e escreva commits, PRs e documentação em português: o dono e a equipe leem em português.

<!-- CODEGRAPH_START -->
## CodeGraph

In repositories indexed by CodeGraph (a `.codegraph/` directory exists at the repo root), reach for it BEFORE grep/find or reading files when you need to understand or locate code:

- **MCP tool** (when available): `codegraph_explore` answers most code questions in one call — the relevant symbols' verbatim source plus the call paths between them, including dynamic-dispatch hops grep can't follow. Name a file or symbol in the query to read its current line-numbered source. If it's listed but deferred, load it by name via tool search.
- **Shell** (always works): `codegraph explore "<symbol names or question>"` prints the same output.

If there is no `.codegraph/` directory, skip CodeGraph entirely — indexing is the user's decision.
<!-- CODEGRAPH_END -->

## agent-skills

O plugin agent-skills traz skills para cada fase (spec, plano, implementação, testes, revisão, entrega). Use a que couber ao trabalho. Spec e plano
valem quando a mudança é grande, ambígua ou mexe em dado de produção; pedido pequeno e claro vai direto, com teste.

## Entrega

- A `main` só recebe por PR com o CI verde, porque é dela que sai a imagem de release.
- Release estável (`vX.Y.Z`) e atualização da produção só com pedido do dono: a produção atende clientes reais.
- Pré-release (`vX.Y.Z-rc.N`) e staging não precisam de pedido; o staging se atualiza pela tela Configuração → Sistema (`docs/deploy.md`).

## Onde está cada coisa

- Telas, componentes e movimento: `DESIGN.md`.
- Régua de qualidade (o que o CI cobra): `CONSTRAINTS.md`.
- Deploy, staging, produção e recuperação: `docs/deploy.md`.
