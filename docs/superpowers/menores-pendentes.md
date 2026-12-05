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

## Menores adiados da revisão final de "tempo real e presença", PR 1 (03/12/2026)

Branch `feat/tempo-real-e-presenca`.

- `app/Livewire/Inbox/Inbox.php:297`, `app/Livewire/History/Index.php:118`, `app/Livewire/Contacts/Index.php:109`: Fila, Histórico e
  Contatos re-renderizam em todo `contact.updated`, mesmo de contato fora da tela (a spec, parte 2, pedia "só se o contato está
  na tela"). Rajada real: `PullFromGoogleJob` (até 200 por rodada). Saída se pesar: debounce no cliente.
- `resources/js/composer-mode.js:44`: o rascunho de nota some da vista depois do reload (o `init` só carrega o de `reply`). Já
  existia; agora a aba recarrega sozinha. Saída: lembrar o modo no `sessionStorage`.
- Sete arquivos de teste (commit 4e17ddb4): `Queue::assertNotPushed(Job)` no lugar de `assertNothingPushed()` é mais frouxo, outro
  job indevido passaria. Saída: closure que exclui só `BroadcastEvent`.
- `tests/Feature/Livewire/ContactLiveTest.php`, `test_evento_de_outro_contato_nao_renderiza`: prova o estado, não o `skipRender`.

## Menores adiados da revisão final de "tempo real e presença", PR 2 (03/12/2026)

Branch `feat/presenca-equipe`. Linhas aproximadas onde não indicadas; localizar pelo símbolo.

- T2, `tests/Feature/Inbox/AgentTypingTest.php`: o teste de limite usa a chave do rate limit escrita à mão (`presence:{id}`); se a chave mudar, o teste passa sem provar nada.
- T3, `resources/js/presence-state.js` (`needsRequest`, `typingLabel:78`): `needsRequest` ignora membros; faltam testes de borda em 30 e 45 s; `typingLabel` com nome vazio; entradas vencidas ficam sem poda.
- T4, `resources/js/ticket-presence.js`: `selfId` NaN sem a meta `alert-user`; `tick` incrementa `version` sem mudança (custo com N cards; medir no staging); o store não tem teste automatizado; `resources/js/echo.js:22-36` perde o status HTTP do erro do authorizer e captura o `socketId` antes do atraso; sem tratamento de pagehide/bfcache.
- T5, `app/Livewire/Inbox/Concerns/ComposesMessages.php` e `app/Services/Inbox/ConcurrentReply.php:33`: voz cancelada e reenviada sobe outra cópia; `author_user_id <>` ignora autor apagado (nulo).
- T6, `app/Livewire/Inbox/Concerns/ComposesMessages.php`: claim sem envio só em falha de disco ou arquivos todos recusados; falta teste node do texto "também está aqui" (`ticket-presence.js`, `colleagueLabel`).
- T7, `resources/views/livewire/inbox/inbox.blade.php:197` e `queue-card.blade.php:36`: `data-presence-viewers` repetido no cabeçalho e no card; os testes só olham o markup.
- T8, `app/Livewire/Team/Index.php` e `resources/js/team-presence.js`: refresh da Equipe sem debounce e lista sem limite; o `where` varre o DOM a cada segundo; o supervisor sempre aparece "na Fila" na própria linha.
- T9, `app/Services/Inbox/NoteMentions.php:39` e `app/Support/NoteBody.php`: homônimos escolhidos e depois trocados notificam os dois; dois homônimos em `@` diferentes (o segundo perde o id); o teste de consultas depende de não haver mensagens; nome com `*`, `_` ou `~` perde o destaque (WhatsAppText); `notify` depois do create (mesmo padrão do `TicketAssigned`).
- Revisão final M-4, `resources/js/voice-recorder.js` ~188-201: a gravação de voz é descartada no JS quando outro assume antes.
- Revisão final M-5, `app/Livewire/Inbox/Inbox.php:38`: `send`/`sendVoice` sem filtro de visibilidade e `$ticketId` sem `#[Locked]` (pré-existente); com `ticketId` adulterado, o atendente vê o primeiro nome de quem respondeu numa EM_ATENDIMENTO sem setor; nada é enviado.

## Menores adiados da revisão final de "foco e congelamento" (03/12/2026)

Branch `fix/foco-e-congelamento`.

F1 (envio repetido saindo em dobro após resposta cortada) corrigido em `fix/envio-repetido` (03/12): código por envio, conferido no servidor.

- F2, `app/Livewire/Inbox/Concerns/ComposesMessages.php` (`send`, `compose`): um erro fatal (tempo máximo, memória) ou um processo morto entre o `Cache::add` do `SendOnce` e o envio deixa o código preso por 600 s. O reenvio então diz "já tinha saído", limpa o campo e a mensagem não saiu. É raro: o envio só grava e enfileira. Saída possível: anotar o código só depois de gravar, dentro da transação.

## Menores adiados da revisão final de "arestas da inbox" (03/12/2026)

Branch `fix/arestas-inbox`.

- M2, `app/Jobs/HandleWahaEvent.php` (tentativas do ack) com `app/Services/Inbox/IncomingMessage.php` (filha HD ignorada): se o WAHA
  mandar `message.ack` com o id da filha HD enviada pelo celular, o ack não acha linha, tenta 6 vezes e grava um `Log::warning`
  ("Ack descartado"). Até 3 avisos por foto ou vídeo HD. Não confirmado se o ack vem com o id da filha. Saída: guardar o id da filha
  num cache curto e tratar o ack como feito.

## Segunda leva do "navegador leve" (04/12/2026)

Branch `perf/conversa-leve`, spec `docs/superpowers/specs/2026-12-04-navegador-leve-design.md`. Ficaram fora das 4 partes; o
dono decide quais entram depois da medição no staging.

- `resources/js/alerts.js:228-231` e `resources/js/alert-dismiss.js:88-94`: dois MutationObservers no documento inteiro e um
  `setInterval` de 5 s em toda página. Saída: rodar `sync`/`apply` no fim de cada requisição Livewire.
- `resources/js/alerts.js:294-299`: voltar à aba sempre recarrega 5 a 6 componentes (uma requisição). Saída: só depois de ~60 s
  fora ou se o websocket caiu.
- `<livewire:inbox.new-conversation>` (Fila, Histórico, Contatos) e `<livewire:search.palette>` montados em toda carga mesmo
  fechados. Saída: `lazy`.
- `resources/js/voice-config.js:7` (`webm-to-ogg`) e `resources/js/flow-editor.js:4-7` no bundle de toda página. Saída: `import()`.
- `resources/views/layouts/app/sidebar.blade.php:58-114`: cabeçalho de celular duplicado com um segundo `QueueDensity`. Celular
  está fora desde 23/11; só com o dono.
- Conversa aberta ouve o canal da empresa e descarta os outros tickets (`app/Livewire/Inbox/Transcript.php:44-55`). Saída: canal
  por ticket.
- Trocar de conversa enquanto chega `ticket.updated` do próprio ticket que se deixa (medido aos 300 ms, CPU 6x): ~13 "Undefined
  variable" no console por troca. O cartão do contato e as etiquetas ainda são os certos quando a requisição sai, e o Livewire
  morfa a resposta num componente já removido. Só ruído, a tela fica certa. O evento de outro ticket já não causa isso (Task 7b).
  Saída: não aplicar resposta a componente desligado (gancho do Livewire no cliente), ou cair junto com a Fila separada (parte 3).

## Parte 1 do "navegador leve", menores adiados (04/12/2026)

Branch `perf/conversa-leve`, da revisão final.

- Task 5 M3: o foco fica em botão escondido depois de reagir, escolher um item ou salvar. Já era assim antes.
- Task 5 M4: corrida com cliques rápidos entre bolhas. Refazer a conferência depois do D1 (troca sem `actionsOpen=false`).
- Task 5: `saveEdit` (`resources/js/conversation-context-menu.js`) descarta o texto em silêncio quando a bolha deixou de ser
  editável (prazo de 15 min).
- Task 6: a lista de respostas rápidas carrega uma vez por compositor; resposta nova da Configuração só aparece ao trocar de ticket.
- Task 7b: etiqueta renomeada ou apagada em Configurações, ou ticket encerrado, não redesenha o cartão até a reconexão ou a
  próxima interação.
- M-D `app/Livewire/Inbox/Transcript.php:94`: `shown` é uma quantidade; mensagem nova empurra para fora a mais antiga carregada.
  Já era assim com o limite de 200. Saída: guardar o id da mais antiga.
- D4: uma vez (720p), na primeira abertura do menu de uma bolha de saída, o menu saiu 8,8 px da tela (l=1079, r=1288,8). Não se
  repetiu. Hipótese: largura medida antes da hora em `placeMenu` (`resources/js/menu-placement.js`).
- Task 4 M1 (`loadOlder` sem teto; o `max_calls` 50 limita) e M2 (nota anterior à primeira mensagem): podem esperar.

## Menores adiados do "status do canal fora de ordem" (05/12/2026)

Branch `fix/status-canal-fora-de-ordem`, revisão final.

- `app/Services/Waha/ChannelLink.php:17-23` (pré-existente): `start()` grava STARTING com o relógio do app depois de o WAHA já ter
  iniciado a sessão; um WORKING processado nesse meio tempo é sobrescrito. Só roda pela tela de Canais, que consulta o status
  sozinha e corrige. Mesmo tipo de limite do `refresh` anotado no plano.
- Webhook `session.status` que esgota as repetições e nunca chega (app fora do ar por mais de ~13 min): o canal fica no último
  status até abrir Canais. Saída: reconsultar a sessão pelo scheduler ou no boot. Oferecer ao dono.

## Testes instáveis (04/12/2026)

- `PurgeOldDatabasesCommandTest` e `AdminDatabaseTest::test_stored_lista_so_os_antes_do_banco_ativo_com_data_e_tamanho`: falharam
  juntos na suíte local `--parallel` do branch `perf/conversa-leve` (04/12; antes, 1 falha do primeiro no CI do PR #188, 02/12).
  Depois da suíte não sobra nenhum `*_antes_*` no Postgres de teste: os bancos são criados e apagados por outro processo
  paralelo enquanto um teste lista os bancos guardados. Saída: investigar com `superpowers:systematic-debugging` (isolar os
  bancos guardados por processo ou rodar esses testes em série).

## Pendências maiores já combinadas (não são menores de revisão)

- Modernizar o `phpmd.xml` com o PHPMD mais recente.
- Futuro app/parte mobile separado (auditoria em `docs/ux-audit/2026-11-15-ux-audit-mobile.md`, branch local `docs/ux-audit-mobile`).
