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
  - 07/12, `refactor/simplificar-inbox-entrada` (com OK do dono, só leitura): em `waha_events` desde 30/11, o staging tem 3 eventos de
    filha HD (todas recebidas, `fromMe` falso), cada uma com ack e com linha gravada; a production tem 1, sem ack. Nenhum ack sem linha
    nos dois, e nenhum "Ack descartado" nos logs dos contêineres (só cobrem desde o reinício de 07/12; o worker não grava arquivo em
    `storage/logs`). Falta o caso do item: foto ou vídeo HD **enviado pelo celular**. Para confirmar: enviar um pelo celular do
    número de teste do staging e repetir a consulta (consulta descrita na spec da 1a, `docs/superpowers/specs/2026-12-07-simplificar-inbox-entrada-design.md`).
  - 07/12, levantamento da 1c (production, só leitura, das 14:38 às 19:37 UTC): **21 "Ack descartado: mensagem nunca apareceu"**
    no log do worker. A causa (filha HD ou outra) não foi conferida: cruzar os `wa_message_id` desses avisos com `waha_events`.

## Carga preguiçosa (N+1) que a suíte não alcança

2026-12-06, branch `perf/navegador-leve-2-menores`. O aviso `Carga preguiçosa (N+1)` só dispara com mais de um modelo na coleção (o Laravel
ignora modelo único), e só onde a suíte passa. A suíte inteira deu 4 relações e todas foram corrigidas na tarefa 9; nada passou do teto.
Daqui em diante, ler o log de uma sessão real (`grep -o '"model":"[^"]*","relation":"[^"]*"' storage/logs/laravel.log | sort | uniq -c`)
e tratar o que aparecer.

## Pendências maiores já combinadas (não são menores de revisão)

- Modernizar o `phpmd.xml` com o PHPMD mais recente.
- Futuro app/parte mobile separado (auditoria em `docs/ux-audit/2026-11-15-ux-audit-mobile.md`, branch local `docs/ux-audit-mobile`).

## Achados adiados da simplificação da Inbox 1d (07/12/2026, refactor/simplificar-inbox)

- 07/12, `resources/views/livewire/inbox/partials/header.blade.php`: o SLA do cabeçalho tem `role="status"` sem `aria-live` e nasce
  junto com o texto, então o leitor de tela pode não anunciar a mudança. Fora do escopo da 1d (Ruling da Tarefa 14). Candidato à 1e.
- 07/12, áudio da conversa: a cada "Ver anteriores" o morph tira as 54 barras da onda dos players que já estavam na tela e o JS as
  redesenha (trabalho jogado fora, medido na Tarefa 1). Candidato à 1e (JS do áudio).
- 07/12, `resources/js/client-presence.js` (`seed`): um redesenho da Fila lido antes do `clear` e respondido depois do `parou` repõe
  o "digitando…" por até um TTL (25 s). Desde a Tarefa 14 esse aviso velho também é anunciado ao leitor de tela (região viva). Raro;
  há `shortcut:` no código.
- 07/12, `database/seeders/Cenarios/`: o seed não tem cartão com `card-meta` (canal), "+N" nem sino mudo (`sla-alarm-muted`), então
  a cor `ink-2` desses três no hover e no aberto não foi medida no navegador (a regra `.queue-card .text-ink-3` cobre os três).

## Menores adiados da simplificação da Inbox 1b (07/12/2026, refactor/simplificar-inbox)

- 07/12, `app/Actions/Inbox/TransferTicket.php:32` e `app/Actions/Inbox/HandOverTicket.php:36`: o `FOR UPDATE` em `bot_sessions`
  não trava a sessão que o `LiveSessions::start` ainda não gravou, o que inverte a ordem de travas com o `exclusive()` e dá um
  deadlock raro, que o Postgres aborta, sem dado errado. **Ideia:** travar de novo depois do ticket, ou deixar o abandono da
  sessão para o `exclusive()`.
- 07/12, `TransferTicket`: o `FOR UPDATE` em `bot_sessions` fora do pendente custa uma consulta a mais.
