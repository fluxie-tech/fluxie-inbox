# CLAUDE.md

Fluxie Inbox: central de atendimento por WhatsApp (Laravel 13, Livewire 4, Flux, PostgreSQL, Redis). O produto e quem usa estão em `PRODUCT.md`.

Responda e escreva commits, PRs e documentação em português: o dono e a equipe leem em português.

## CodeGraph

O projeto é indexado pelo CodeGraph: use-o antes de grep ou de ler arquivo inteiro. As instruções de uso ficam em `.claude/CLAUDE.md`, escritas e
atualizadas pelo próprio `codegraph` (`codegraph upgrade` as reescreve); não copie o bloco para cá.

## agent-skills

O plugin agent-skills traz skills para cada fase (spec, plano, implementação, testes, revisão, entrega). Use a que couber ao trabalho. Spec e plano
valem quando a mudança é grande, ambígua ou mexe em dado de produção; pedido pequeno e claro vai direto, com teste.

## Entrega

- A `main` só recebe por PR com o CI verde, porque é dela que sai a imagem de release.
- Release estável (`vX.Y.Z`) e atualização da produção só com pedido do dono: a produção atende clientes reais.
- Pré-release (`vX.Y.Z-rc.N`) e staging não precisam de pedido; o staging se atualiza pela tela Configuração → Sistema (`docs/deploy.md`).

## Onde está cada coisa

- Telas, componentes e movimento: `DESIGN.md`.
- Régua de qualidade: leia o `CONSTRAINTS.md` antes de escrever código e não o enfraqueça para uma mudança passar; `composer check:task`
  no fim da tarefa. Nenhuma área é intocável: código e teste saem com prova (`REVIEW.md`), e teste não se escreve pelo número.
- Deploy, staging, produção e recuperação: `docs/deploy.md`.
