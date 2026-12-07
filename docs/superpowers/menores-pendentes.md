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

Branch `feat/impeccable-inbox` (PR #182).

Nenhum pendente. R2 (Esc fechando o painel junto), R5 (testes da ordem da fila, das seções e do file-picker) e R7b (troca direta
de painel sem recriar o form) fechados na rodada de debug de 01/12 (branch `fix/rodada-debug-01-12`).

## Menores adiados de "trazer o cadastro do Google para a ficha" (02/12/2026)

Branch `fix/rodada-debug-01-12` (PR #184).

Nenhum pendente. `ContactToPerson::names` fechado sem código (dono, 02/12: só o nome, sem sobrenome); `PullFromGoogleJob`
corrigido em `feat/fora-do-horario-e-ordem-da-fila` (erro permanente por item vira `null` e é marcado).

## Menores adiados da revisão final de "tempo real e presença", PR 2 (03/12/2026)

Branch `feat/presenca-equipe`. Linhas aproximadas onde não indicadas; localizar pelo símbolo.

- T2, `tests/Feature/Inbox/AgentTypingTest.php`: o teste de limite usa a chave do rate limit escrita à mão (`presence:{id}`); se a chave mudar, o teste passa sem provar nada.
- T9, `app/Services/Inbox/NoteMentions.php:39` e `app/Support/NoteBody.php`: homônimos escolhidos e depois trocados notificam os dois; dois homônimos em `@` diferentes (o segundo perde o id); o teste de consultas depende de não haver mensagens; nome com `*`, `_` ou `~` perde o destaque (WhatsAppText); `notify` depois do create (mesmo padrão do `TicketAssigned`).
- Revisão final M-4, `resources/js/voice-recorder.js` ~188-201: a gravação de voz é descartada no JS quando outro assume antes.

## Menores adiados da revisão final de "foco e congelamento" (03/12/2026)

Branch `fix/foco-e-congelamento`.

F1 (envio repetido saindo em dobro após resposta cortada) corrigido em `fix/envio-repetido` (03/12): código por envio, conferido no servidor.


## Menores adiados da revisão final de "arestas da inbox" (03/12/2026)

Branch `fix/arestas-inbox`.

- M2, `app/Jobs/HandleWahaEvent.php` (tentativas do ack) com `app/Services/Inbox/IncomingMessage.php` (filha HD ignorada): se o WAHA
  mandar `message.ack` com o id da filha HD enviada pelo celular, o ack não acha linha, tenta 6 vezes e grava um `Log::warning`
  ("Ack descartado"). Até 3 avisos por foto ou vídeo HD. Não confirmado se o ack vem com o id da filha. Saída: guardar o id da filha
  num cache curto e tratar o ack como feito.

## Carga preguiçosa (N+1) que a suíte não alcança

2026-12-06, branch `perf/navegador-leve-2-menores`. O aviso `Carga preguiçosa (N+1)` só dispara com mais de um modelo na coleção (o Laravel
ignora modelo único), e só onde a suíte passa. A suíte inteira deu 4 relações e todas foram corrigidas na tarefa 9; nada passou do teto.
Daqui em diante, ler o log de uma sessão real (`grep -o '"model":"[^"]*","relation":"[^"]*"' storage/logs/laravel.log | sort | uniq -c`)
e tratar o que aparecer.

## Pendências maiores já combinadas (não são menores de revisão)

- Modernizar o `phpmd.xml` com o PHPMD mais recente.
- Futuro app/parte mobile separado (auditoria em `docs/ux-audit/2026-11-15-ux-audit-mobile.md`, branch local `docs/ux-audit-mobile`).

## Achados de 06/12 (navegador leve 2, parte 1b)

- 06/12, perf/navegador-leve-2-limpezas (achado na conferência visual, anterior à fatia): `resources/views/components/conversation-header-line.blade.php:13` — no Histórico com a ficha aberta em 360x800 a página rola 25 px na horizontal (`scrollWidth` 385 > 360); a linha do cabeçalho com `basis-full` não encolhe. Em 390 não ocorre.
- 06/12, perf/navegador-leve-2-limpezas (observação, anterior à fatia): `resources/views/livewire/inbox/composer.blade.php:33` — com o canal fora, o compositor ainda mostra o aviso amarelo "O WhatsApp deste canal está desconectado..." além da faixa do topo. Decidir se fica (é contextual ao envio) ou sai pela regra da faixa.

## Achados de 06/12 (navegador leve 2, parte 2)

- 06/12, perf/navegador-leve-2-bolha: `resources/js/conversation-context-menu.js:97` (`track`) — depois de Tab no botão mínimo e blur, o flutuante do menu não volta enquanto o mouse segue na mesma bolha (mesmo `hoverId`); só ao trocar de bolha. Corrigir pede decidir quando religar o flutuante sem piscar com o botão focado.
- 06/12, perf/navegador-leve-2-bolha: `resources/views/livewire/inbox/transcript.blade.php:208-212` (Reenviar) — sem o `data-flux-loading` do `flux:button`, um segundo clique rápido não reenvia (trava atômica no `ResendTicketMessage`), mas mostra o aviso "Esta mensagem não pode ser reenviada" (`Inbox.php:281`). Silenciar o aviso quando a mensagem acabou de sair do estado de falha, ou travar o botão no cliente.
- 06/12, perf/navegador-leve-2-bolha (anterior à fatia): depois de Cancelar a edição o foco cai no body (`resources/js/conversation-context-menu.js:506`, `cancelEdit()` não chama `focusBubble`). (A pausa do áudio no "Ver anteriores" foi resolvida pela parte 3, #200.)
- 06/12, perf/navegador-leve-2-bolha (anterior à fatia, mesma posição `end-1 top-1` da main): `resources/css/app.css:335` (`.bubble-menu`) — no toque o botão mínimo da bolha mede 32x24, abaixo do alvo de 44 px; e em 360x800 o círculo dele cobre o rótulo "Você" acima da figurinha da equipe.
- 06/12, perf/navegador-leve-2-bolha (anterior à fatia): `resources/views/livewire/settings/auto-close.blade.php:14-16` — o erro de `idleMinutes` aparece duas vezes: no `flux:error` do campo (div role=alert) e no `<p class="text-danger">` do `@error` manual. Tirar um dos dois.

## Achados de 07/12 (navegador leve 2, parte 3)

- 07/12, perf/navegador-leve-2-paginas (#200): `resources/views/livewire/inbox/transcript.blade.php:105` (laço de páginas) e
  `app/Livewire/Inbox/TranscriptPage.php` (`.lead`).
  - No staging rc.8, depois de "Ver anteriores", a bolha que abria a página antiga subiu 30 px (de 183 para 153).
  - Provável causa: a página que era a mais antiga ganha o `lead` e perde o separador de dia e o nome do autor da primeira linha, no
    POST `.lead`, que chega depois do `loadOlder`.
  - Conferir se a rolagem pode compensar, ou se o `lead` deve vir no mesmo render.
  - O "Ver anteriores" já pausava o áudio antes, o que a parte 3 resolveu.
- 07/12, perf/navegador-leve-2-paginas (#200): na conferência local, um menu aberto numa bolha fecha quando outra bolha da mesma página é
  redesenhada (reação). O menu não pula para outra bolha. Antes acontecia o mesmo, porque a conversa inteira era redesenhada.

## Achados de 07/12 (navegador leve 2, parte 4)

- 07/12, perf/navegador-leve-2-fila (#201), conferência local: o anel de foco do cartão da Fila (Tab) mostra só as linhas de cima e
  de baixo. Os lados parecem cortados pelo contêiner (`resources/css/app.css`, `.queue-card`).
- 07/12, #201, staging rc.9: o hover e o cartão aberto têm a mesma cor (`--color-muted`), então com o mouse sobre um cartão não dá
  para distinguir o aberto. É igual à main. **Decisão:** dono (escolha de design, vai ao relatório final).
- 07/12, #201, revisão da Tarefa 3: um cartão que entra na lista num redesenho, com o cliente já digitando, só mostra
  "digitando…" no próximo evento pelo Echo. O seed da store só roda na carga. Antes da parte 4 já era assim.
