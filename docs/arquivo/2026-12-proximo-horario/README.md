# {{proximo_horario}} em recesso longo (14/12/2026)

Pedido do dono: com feriados cadastrados até o ano que vem, a chave `{{proximo_horario}}` não acompanhava. A especificação, o plano, a revisão e a conferência estão nesta pasta.

## Entregue (v0.12.2, produção em 14/12)

| PR | O que fez |
|---|---|
| #244 | `BusinessHours::whenLabel` mostra dia/mês a 7 dias ou mais (futuro e passado): "terça-feira, 5/1, às 8h"; `LOOKAHEAD_DAYS` de 60 para 366, também no `addBusinessSeconds`. Junto: arquivamento da saúde do PostgreSQL e a regra "todo pedido começa em Especificar" no CLAUDE.md |

## Ficou de fora

- Ano no rótulo: a data perto de 1 ano à frente repete dia/mês de hoje (SPEC: perguntar antes).
- Texto reserva ("em breve") quando não há abertura em 366 dias.
- Recesso por intervalo de datas (hoje é um feriado por data).
- Prazo vencido há 1 a 6 dias mostra só o dia da semana, sem "ontem" (já era assim).
- Nenhum teste prova o teto de 366 no `addBusinessSeconds` (Nit do revisor).
- Na tela não deu para ver o "5/1" exato nem o "Responder até …" futuro: o staging não tem horário cadastrado nem chamado com SLA a vencer. Cobertos só pelos testes.
- O encerramento automático com "só horário de atendimento" e inatividade alta passou a esperar o prazo inteiro (antes era cortado em 60 dias): acompanhar em produção.

## Lições promovidas

- Todo pedido de código começa em Especificar (CLAUDE.md).
- Conferência de alvo de toque com toque emulado, medindo a área e não a caixa; conteúdo do ambiente separado dos problemas (`.claude/agents/conferente-visual.md`). O "42 px" das abas do compositor era falso positivo já registrado em `docs/redesenho/arquivo/plan.md`.
- Antes de arquivar, regra aprendida sobe para agente/DESIGN/CONSTRAINTS; achado de subagente é conferido antes de ir ao dono (CLAUDE.md).
- Pré-release só depois do `release-image` da `main` (imagem `sha-*`) terminar, como manda `docs/deploy.md`.
