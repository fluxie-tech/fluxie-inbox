# Simplificar a Inbox, subfatia 1e: JS do composer, do menu de contexto e do áudio

Data: 08/12/2026. Branch `refactor/simplificar-inbox` (local; base da 1e: `508eb66b`, fim da 1d). Prompt da série:
`docs/prompt-revisao0712.md` (não versionado). Levantamento completo, com a tabela de cada área:
`.superpowers/sdd/2026-12-08-simplificar-inbox-js/levantamento-*.md` (composer, menu, audio, menores-php).

## Intenção

A 1a–1d revisaram o PHP e o Blade da Inbox e o JS da conversa e da Fila. A 1e fecha a Inbox: o JS que o atendente usa para
escrever e agir (composer, menu de contexto da bolha, player de áudio e gravador de voz) e os pontos de contato dele no Blade
e no PHP. Entram também os menores que o dono escolheu no portão 1: M-4 (gravação perdida), o SLA sem região viva, a fragilidade
do teste de menções (resto do T9) e o deadlock raro da transferência.

Objetivos, nesta ordem:
1. Corrigir os bugs aprovados, cada um com RED visto falhando.
2. Simplificar dentro dos arquivos atuais, sem mudar o observável.

Não-objetivos: extrair ou fundir componentes JS (C-8), renomear métodos que o Blade chama (C-9), reduzir o número de testes
(passada futura), mudar o remonte das páginas da conversa (decisão C13 da 1c).

Anti-objetivos (falha mesmo funcionando): perder uma gravação que o servidor recusou; o cliente ver "gravando áudio" sem ninguém
gravando; anexo sumir ou ficar preso sem aviso; o leitor de tela anunciar o SLA a cada troca de conversa; a transferência
repetida mandar aviso ou evento em dobro.

## Restrições (do prompt e do CLAUDE.md)

- Mesmo HTML, eventos, payload do Livewire, HTTP e banco fora dos itens marcados "muda comportamento: sim".
- Nunca afrouxar phpstan, phpmd, pint, CI; nada de `@phpstan-ignore`/`@SuppressWarnings`.
- Alpine no build CSP: toda expressão de atributo passa por `tests/Unit/AlpineCspSubsetTest.php` (uma instrução por `x-on`).
- Preservar os comentários de porquê; nenhum nome público renomeado.
- JS testado com `node --test tests/js` (sem DOM real: `$wire`, `$nextTick`, `navigator.mediaDevices` falsos, como nos testes atuais).
- Um commit por tarefa, em português (`fix:`, `refactor:`, `test:`, `docs:`).

## Retrato inicial (base `508eb66b`)

- JS da fatia: 17 arquivos, 2.686 linhas. Pontos de contato: `ComposesMessages` (444), `ActsOnMessages` (114), `NoteMentions` (68),
  `NoteBody` (40), `TransferTicket` (97), `HandOverTicket` (132), `LiveSessions` (66), `partials/composer.blade.php` (192),
  `partials/header.blade.php` (113), `audio-player.blade.php` (65).
- PHPMD sem avisos nesses PHP; PHPStan 0 erros. Suíte com Redis (fim da 1d): 4.641 testes, 0 falhas. `node --test`: 451.
- Sem teste JS: `voice-recorder.js`, `attachTray` (`attach-tray.js`) e `emojiPicker` (`emoji-picker.js`).

## Achados que entram

| ID | Tipo | Sev. | arquivo:linha | Problema | Proposta | Muda? | Custo |
|----|------|------|---------------|----------|----------|-------|-------|
| A-1 (M-4) | Bug | Médio | `voice-recorder.js:188-202`; `ComposesMessages.php:282-352` | `sendVoice` devolve `void`; o JS só olha `confirmSendQuestion` e chama `discard()` mesmo quando o servidor recusou (assumir perdido, erro do arquivo, teto de envios). | `sendVoice(...): bool` (verdadeiro = saiu ou nada a fazer; falso = ficou à espera). O JS só descarta no verdadeiro; no falso volta `sending=false` e mantém a prévia. `DESIGN.md:350` passa a dizer que a gravação some quando alguém assume a conversa durante a gravação (colega, ou o próprio atendente). | Sim | M (com o arnês) |
| A-2 | Bug | Médio | `voice-recorder.js:46-65, 89-90, 225-227` | `start()` só muda a fase depois do `await getUserMedia`: clique duplo abre dois microfones; `destroy()` durante o pedido de permissão deixa o heartbeat "gravando áudio" seguir até 5 min num componente morto. | Marcar "iniciando" antes do `await` (o guarda também olha isso) e, depois do `await`, liberar o stream e sair se o componente foi destruído ou já não está ocioso. | Sim | S |
| A-3 | Bug | Baixo | `voice-recorder.js:187-203` | `await $wire.sendVoice` sem `try/catch`: falha de rede/419/500 deixa `sending=true` e os botões da prévia desabilitados. | Capturar a falha: `error` = "Não foi possível enviar o áudio. Tente de novo.", `sending=false`, prévia mantida. | Sim | S |
| C-1 | Bug | Médio | `attach-tray.js:41` | Erro do `$wire.$upload` (rede, 429, 413) resolve calado: "Enviando arquivo…" some e o arquivo não aparece. | No erro, `notice` = `` `Não foi possível enviar ${file.name}.` `` antes do `resolve()` (o `notice` já tem `role="alert"`). | Sim | S |
| C-2 | Bug (suspeita) | Médio | `attach-tray.js:30`; `partials/composer.blade.php:46-52` | No modo Nota o clipe some, mas colar imagem e arrastar arquivo ainda sobem anexo; a nota é salva sem ele. | Dono: nota não aceita anexo. Em `paste`/`drop`, sair sem fazer nada quando `mode === 'note'` (colar texto segue normal: sem `preventDefault`). Confirmar no navegador antes; se não reproduzir, a tarefa fecha só com o teste. | Sim | S |
| C-3 | Bug | Baixo | `emoji-picker.js:26-31` | `show()` testa `picker === null` antes do `await import()`: dois cliques na primeira abertura lenta criam dois seletores empilhados. | Guardar a promessa de carga e reusá-la. | Sim | S |
| MN-1 | Bug (suspeita) | Baixo | `conversation-context-menu.js:325-331` | `openActions` liga `actionsOpen` sem conferir `seq` depois do 1º `await $nextTick()`: um fechamento nessa janela deixa o menu "aberto" e invisível. | Conferir `seq !== this.openSeq` logo depois do 1º `await`. | Sim | S |
| A-8 | Bug (suspeita) | Baixo | `audio-player.js:184-220` | `prepare()` cria o blob depois de um `destroy()` que rodou no meio do download: até 3 MB sem liberar. | Marca de destruído conferida depois do `await`: não cria blob nem decodifica. | Não (só memória) | S |
| M1 | Bug | Médio | `TransferTicket.php:29`; `HandOverTicket.php:34` | Deadlock raro com o bot (sessão inserida e ainda não comitada não é travada; ver o desenho no levantamento). O Postgres aborta um dos dois. | Dono: `DB::transaction(..., attempts: 3)` nos dois. | Não para o usuário (só deixa de dar erro) | S |
| M7 | Consistência | Baixo | `partials/header.blade.php:20-31` | SLA com `role="status"` sem `aria-live`, criado já com o texto pelo `@if`: a mudança não é anunciada. | Invólucro permanente `role="status" aria-live="polite" class="contents"` **com `wire:key` pelo id do ticket** em volta do `@if`; o `span` perde o `role`. O cabeçalho tem chave fixa (`conversation-header`): sem a chave por ticket, abrir outra conversa trocaria o texto numa região viva e seria anunciado a cada troca. | Sim (DOM) | S |
| M4 (T9c) | Consistência | Baixo | `tests/Feature/Inbox/NoteMentionTest.php:259-276` | O teste de "uma consulta" só passa porque o transcript não tem mensagens. | Criar mensagens com remetente no teste; se o `<= 2` cair, contar só a consulta de nomes. | Não | S |
| C-4 | Performance | Baixo | `ComposesMessages.php:358` | `dismissSendQuestion` só zera uma propriedade que nenhum Blade lê e re-renderiza a Inbox. | `#[Renderless]`. | Sim (payload perde o `html`; tela igual) | S |
| C-5 | Simplificação | Baixo | `composer-mode.js:84, 307, 325` | `quickSlash` escrito e nunca lido. | Remover. | Não | S |
| C-6 | Simplificação | Baixo | `composer-mode.js:222, 343, 418, 521` | Quatro caminhos repetem "escreve, `input` sintético, `save(mode)`, `sync()`". | Um método privado de escrita usado pelos quatro. | Não | S |
| C-7 | Simplificação | Baixo | `composer-mode.js:77, 90, 317, 328, 380, 389, 404, 415` | `mentionActiveId`/`quickActiveId` duplicam o que `*Items[*Active]` já dá. | Getters (`?.domId ?? null`). | Não | S |
| MN-2 | Simplificação | Baixo | `conversation-context-menu.js:150, 339-346, 417-423, 561-568` | 4 cópias da busca da área de rolagem. | Um método que devolve o rect ou `null`. | Não | S |
| MN-3 | Simplificação | Baixo | `menu-placement.js:11, 30, 44` | Parâmetros com padrão que ninguém passa. | Usar as constantes direto. | Não | S |
| A-5 | Consistência | Baixo | `voice-recorder.js:5-6`; `webm-to-ogg.js:3` | Comentários dizem que o que não vira OGG "segue como veio"; hoje o `finish()` descarta e pede para gravar de novo. | Corrigir os dois comentários. | Não | S |
| A-6 | Simplificação | Baixo | `webm-to-ogg.js:12, 91-92, 123`; `tests/js/webm-to-ogg.test.mjs:85, 106, 173` | `channels` nunca é lido (mora dentro do elemento `Audio`, que o parser pula); o teste sintético o põe no lugar errado. O mono já é garantido pelo `OpusHead`. | Apagar `channels`; o teste de estéreo passa a usar `OpusHead` com 2 canais. | Não | S |
| A-7 | Simplificação | Baixo | `audio-player.js:286-293, 323-337` | `seekKey` repete `seekTo`. | `seekKey` chama `seekTo`. | Não | S |
| A-4 | Doc | Baixo | `transcript.blade.php:99`; `audio-player.js:156-168` | As barras da onda se refazem porque o "Ver anteriores" remonta a página que deixa de ser a primeira (chave `-l`, C13 da 1c), não pelo morph; o `destroy()` pausa o áudio que tocava ali (suspeita). | Sem código. Conferir no navegador se o áudio para; registrar no DESIGN.md (uma linha) e corrigir a causa no `menores-pendentes.md`. | Não | S |

Limpeza do `docs/superpowers/menores-pendentes.md` no commit que resolve cada item: M-4, T2 (já resolvido no `5e8429ea`, o teste
usa `AgentRateLimits`), T9 (fica só o residual M3 abaixo), o deadlock da transferência (o irmão "FOR UPDATE fora do pendente"
continua), o SLA e as barras do áudio.

## Approaches

1. **Simplificar dentro dos arquivos atuais (escolhida pelo dono, 08/12).** Os bugs acima com RED e as simplificações locais;
   arnês de teste JS novo para o gravador, a bandeja e o seletor de emoji antes de mexer neles. Mantém todo nome que o Blade usa.
2. **Extrair e fundir.** Tudo da 1, mais um objeto `listbox` único para as listas do `/` e do `@` (C-8) e a renomeação dos
   `close*`/`mentionKey` (C-9). Ganha ~70 linhas, mas renomeia métodos chamados pelo Blade e reescreve testes; são só 2 cópias,
   abaixo do limite de 3 do prompt.
3. **Não mexer.** Só M-4, nota sem anexo, deadlock, SLA e o teste de menções. Deixa o microfone aberto com "gravando áudio" falso,
   o upload que falha calado e a prévia que trava.

## Decisões do dono (08/12)

- Entram: barras do áudio (vira doc: a causa é a C13), SLA sem aria-live, T2, T9, deadlock, M-4. Ficam: corrida do `seed`,
  cenário do seed sem canal/+N/sino.
- M-4: a gravação sobrevive só ao envio que falha. Ela continua sumindo quando um colega assume e quando o próprio atendente
  assume (cabeçalho ou composer) durante a gravação: as duas trocam a chave do invólucro do composer
  (`composer-{id}-claim|reply`, `composer.blade.php:44`) e o Alpine destrói o gravador. O dono escolheu isso contra a opção
  "também no próprio Assumir". O DESIGN.md:350 passa a dizer exatamente esses dois casos (não "só leitura", que seria falso para
  o próprio Assumir). Sem aviso novo no `destroy()` (decisão do controlador: o componente já morreu, o aviso pediria `$wire`).
- Deadlock: repetir a transação (`attempts: 3`), sem mudar quem encerra a sessão do bot.
- Nota não aceita anexo colado nem arrastado: o dono escolheu "não fazem nada" contra "avisar". Colar ou arrastar arquivo no
  modo Nota é ignorado sem mensagem. A bandeja com arquivos postos antes no Responder continua visível na Nota, como hoje (eles
  seguem esperando a resposta). Se o navegador não reproduzir o C-2, o teste JS basta: o código não lê o `mode`.
- Abordagem 1.

## Notas para quem planeja

- **Retry da transação (M1).** O Laravel só repete na transação mais externa (`ManagesTransactions::handleTransactionException`:
  aninhada, lança `DeadlockException`). Logo: (a) dentro do bot (`LiveQueue` → `TransferTicket(endBot: false)`, já dentro do
  `exclusive()`) o `attempts` não age, o que é aceitável; (b) sob `RefreshDatabase` também não age, então a prova precisa de um
  teste fora da transação de teste (padrão `DatabaseTruncation` de `ClaimConcurrencyTest`) que force uma `QueryException`
  com SQLSTATE `40P01` na primeira tentativa e veja a ação concluir uma vez só; (c) a closure já relê o ticket travado, mas
  conferir que uma tentativa desfeita não deixa efeito fora do banco: `TicketUpdated` (after commit) é descartado no rollback;
  conferir `TicketAlerts::assigned` (`$to->notify(new TicketAssigned)`) e `queued` (`TicketQueued`) — se algum sair antes do
  commit, ele sai em dobro na repetição. O modelo `$ticket` recebido pode ter ficado sujo de uma tentativa desfeita: só é lido
  por id, e `refresh()` roda dentro.
- **Arnês JS.** `voice-recorder.js`, `attachTray` e `emojiPicker` ganham teste em `tests/js` no mesmo estilo dos atuais (objeto
  Alpine chamado direto, com `$wire`, `$nextTick`, `navigator.mediaDevices`, `MediaRecorder` e `import()` falsos). O primeiro
  teste de cada um caracteriza o comportamento atual (verde por desenho, registrado no ledger); os REDs dos bugs vêm depois.
- **SLA.** O texto muda por morph do Livewire (`slaState()` no render, sem JS). Ajustar `InboxHeaderTest:192-198` (o `span` deixa
  de ser irmão direto do `header-line` e perde o `role`) no mesmo commit; o teste novo pede `aria-live="polite"` no invólucro e a
  chave por ticket.
- **C-4** muda o payload: conferir que o JS (`composer-mode.js:afterSend`) não lê nada da resposta além de `$wire.confirmSendQuestion`.
- **C-2** é suspeita: o primeiro passo é ver no navegador (servidor local, seed `AmbienteDeTesteSeeder`) se colar imagem no modo
  Nota sobe anexo.
- Conferência visual no fim (agente `conferente-visual`, cinco resoluções): gravador (clique duplo, falha de envio com a prévia
  mantida), bandeja (erro de upload; nota sem anexo), emoji, menu, SLA com leitor de tela (região viva por ticket) e o áudio no
  "Ver anteriores" (A-4).

## Fica de fora

- C-8 (objeto `listbox` único) e C-9 (renomear `close*`/`mentionKey`): abordagem 2.
- MN-4 (cópia sem `navigator.clipboard`): a production é HTTPS.
- MN-5 (`skipRender` nas ações do menu): não medido, e falta saber se a tela de quem age se atualiza pela resposta ou pelo broadcast.
- M3 (homônimo residual ao apagar o 2º `@Nome`), M5 (destaque com `*`, `_`, `~`): já têm `shortcut:`. M6 (aviso de menção em
  fila): escolha documentada.
- M2 (`FOR UPDATE` fora do pendente): segue no `menores-pendentes.md`.
- A-4 em código: só se desfaz desfazendo a C13 da 1c.
- Manter a gravação quando o próprio atendente assume (chave do composer) e aviso "A gravação foi descartada" no `destroy()`.
- Corrida do `seed` da presença e cenário do seed sem canal/+N/sino: o dono deixou de fora.

## Prova esperada por item (o builder escolhe a forma)

- Bugs JS (A-1, A-2, A-3, C-1, C-2, C-3, MN-1, A-8): teste em `tests/js` que falha antes e passa depois.
- A-1 também em PHP: `sendVoice` devolve falso na corrida perdida e no erro, verdadeiro no envio (`ClaimOnReplyTest`).
- M1: teste fora do `RefreshDatabase` com `40P01` forçado na primeira tentativa.
- M7: teste de render com `aria-live` no invólucro e chave por ticket.
- C-4: teste que confere o `#[Renderless]` (padrão dos outros métodos de dados).
- Simplificações: os testes atuais verdes antes e depois; A-6 ajusta o sintético do teste de estéreo.
- Portão 7 completo; a suíte com Redis em série por pastas (o `--parallel` esgota a memória desta máquina).
