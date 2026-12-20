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

- T9, `resources/js/mention-search.js:49` e `app/Support/NoteBody.php:33`: (a) apagar o 2º `@Nome` de um par de homônimos ainda notifica o último escolhido; (b) nome com `*`, `_` ou `~` nas pontas perde o destaque (WhatsAppText). Ambos com `shortcut:` no código.

## Menores adiados da revisão final de "foco e congelamento" (03/12/2026)

Branch `fix/foco-e-congelamento`.

F1 (envio repetido saindo em dobro após resposta cortada) corrigido em `fix/envio-repetido` (03/12): código por envio, conferido no servidor.


## Carga preguiçosa (N+1) que a suíte não alcança

2026-12-06, branch `perf/navegador-leve-2-menores`. O aviso `Carga preguiçosa (N+1)` só dispara com mais de um modelo na coleção (o Laravel
ignora modelo único), e só onde a suíte passa. A suíte inteira deu 4 relações e todas foram corrigidas na tarefa 9; nada passou do teto.
Daqui em diante, ler o log de uma sessão real (`grep -o '"model":"[^"]*","relation":"[^"]*"' storage/logs/laravel.log | sort | uniq -c`)
e tratar o que aparecer.

## Achados adiados da simplificação da Inbox 1e/1f (08/12/2026, refactor/simplificar-inbox)

- M2, `app/Jobs/HandleWahaEvent.php` (tentativas do ack) com `app/Services/Inbox/IncomingMessage.php` (filha HD ignorada): se o
  WAHA mandar `message.ack` com o id da filha HD enviada pelo celular, o ack não acha linha, tenta 6 vezes e grava um
  `Log::warning` ("Ack descartado"). Quadro de 08/12:
  - staging: sem filha HD e sem "Ack descartado" com a foto HD enviada pelo celular.
  - production: 46 avisos em 32 ids, nenhuma filha HD, 7 reações, 6 mensagens ignoradas na entrada (5 enviadas pela API com
    110 caracteres sem linha em `messages`, 1 mídia do app) e 19 nunca vistas.
  - Pergunta aberta: os ticks das 5 mensagens enviadas pela API.
  - Decisão: dono.
- Upload cancelado, `vendor/livewire/livewire/dist/livewire.csp.esm.js` (~12199), 08/12: depois do cancelamento por rede caída,
  se a resposta atrasada do `_startUpload` do Livewire chegar quando a rede voltar, o `handleSignedUrl` lê uma fila vazia e
  lança `TypeError` no console. Se o atendente já tiver começado outro upload com o mesmo nome, esse upload pode subir duas
  vezes. É raro e é limite do Livewire; resolve-se observando no console. Decisão: dono.
- Offline que a spec deixou de fora, 08/12: com "wifi sem internet" ou servidor fora e `navigator.onLine === true`, nenhum
  evento `offline` dispara, então a bandeja e o gravador continuam presos. O mesmo vale para o gravador quando a rede cai durante
  o `sendVoice` (`$cancelUpload('voice')` não acha nada na fila).
  - Ideia: tempo-limite de inatividade (opção B da spec, que o dono não quis por ora).
  - Mais um caso: o reenvio de voz depois de uma falha de fila. O `SendTicketMedia` grava a linha e lança no dispatch; a chave da
    voz é liberada; então um "Tente de novo" imediato grava outra linha.
  - Decisão: dono.

## Pendências maiores já combinadas (não são menores de revisão)

- ~~Modernizar o `phpmd.xml` com o PHPMD mais recente.~~ Feito: PHPMD 3 em 25/11 (#159), sem os limites por classe em 17/12 (#271) e o
  ajuste de 20/12/2026 (regras de código esquecido, limites de tamanho e guarda do arquivo).
- Futuro app/parte mobile separado (auditoria em `docs/ux-audit/2026-11-15-ux-audit-mobile.md`, branch local `docs/ux-audit-mobile`).
