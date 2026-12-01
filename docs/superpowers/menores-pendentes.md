# Menores pendentes

Achados menores adiados a pedido do dono, para fechar depois. O portão 1 de todo trabalho novo lê este arquivo e pergunta quais
incluir; o item sai no commit que o corrige. **Decisão:** quem precisa responder (dono ou advisor) antes de corrigir.

## Menores de revisão

Nenhum pendente. Os menores do sino (S1 a S4, `fix/ux-sino-alertas`) foram descartados pelo dono em 16/11/2026; o S4 foi
conferido no beta (ticket do histórico abre e mostra o protocolo). Os menores da série "UX simplificação" fecharam em 14/11/2026
(plano `docs/superpowers/plans/2026-11-14-ux-menores.md`).

## Menores adiados do Atendimento padrão (16/11/2026)

Branch `feat/modelo-distribuidora`, revisão final.

Nenhum pendente. A1 corrigido no branch do primeiro acesso (`in:` das chaves de `WorkflowTemplates::all()`).

## Achados do teste de UI no beta (16/11/2026)

| # | Onde | O quê | Decisão |
|---|------|-------|---------|

## Menores de UX antigos a reconferir (06/11 a 11/11)

Adiados nas fatias do redesenho (#73, #74, #83, #87, #88, #100). Podem ter sido resolvidos pelas fatias seguintes: conferir antes de corrigir.

Nenhum pendente. U2 fechado (conferido no navegador em 16/11 em 360 px: a página não rola de lado e a faixa rola por dentro); U6 fechado (prefixo `history-*` é só nome, sem conflito).

## Menores adiados da leva de menores baratos (16/11/2026)

Branch `chore/claude-md`, revisão final.

Nenhum pendente. L8 e L9 corrigidos (SLA sem quebra de linha; `title` na linha de metadados).

## Menores adiados da leva 2 (16/11/2026)

Branch `fix/menores-leva-2`, revisão final e conferência visual.

Nenhum pendente.

## Menores adiados do primeiro acesso (17/11/2026)

Branch `feat/assistente-primeiro-acesso`, revisão final.

Nenhum pendente. P1, P3 e P5 corrigidos no branch (transação, tela limpa com Sair, `id` e `name` na busca).

## Menores adiados da atualização pelo app (17/11/2026, `feat/atualizacao-pelo-app`)

Nenhum pendente. Os três foram fechados na leva 4 (`fix/menores-leva-4`, 22/11).

## Menores adiados do encerramento, parte 1 (26/11/2026)

Branch `feat/encerramento-atendimento`.

Nenhum pendente.

## Menores adiados do encerramento, parte 3 (26/11/2026)

Branch `feat/encerramento-automatico`.

Nenhum pendente. O chamado encerrado e depois reaberto saiu sem código: um chamado encerrado não volta a aberto no código atual, então o caminho que atrasava o aviso não existe.

## Menores adiados da revisão final do impeccable na inbox (01/12/2026)

Branch `feat/impeccable-inbox` (PR #182). Os baratos foram corrigidos no branch; estes pedem navegador ou mais testes.

| # | Onde | O quê | Decisão |
|---|------|-------|---------|
| R2 | `resources/views/livewire/inbox/inbox.blade.php` (painéis, `x-on:keydown.escape.window`) | Esc na busca da fila, nas respostas rápidas ou no sino também fecha o painel aberto: esses handlers não chamam `preventDefault` e o `escape` do painel só respeita `defaultPrevented`. | dono |
| R5 | `app/Services/Inbox/TicketQueueQuery.php:78`, `resources/js/inbox-panel.js` | Sem teste: ordem da fila por `coalesce(waiting_since, last_inbound_at, opened_at)`, ordem das seções, `inboxPanel` (`init`/`close`/foco de volta), `queue-reveal` e render do `x-file-picker`. | dono |
| R7b | `inbox.blade.php` (`<form x-data="inboxPanel">`) | Trocar de painel direto (Transferir aberto → Encerrar) pode reaproveitar o form no morph sem rodar o `init()`: foco não vai ao primeiro campo e o `opener` fica velho. Confirmar no navegador. | dono |

## Pendências maiores já combinadas (não são menores de revisão)

- Modernizar o `phpmd.xml` com o PHPMD mais recente.
- Futuro app/parte mobile separado (auditoria em `docs/ux-audit/2026-11-15-ux-audit-mobile.md`, branch local `docs/ux-audit-mobile`).
