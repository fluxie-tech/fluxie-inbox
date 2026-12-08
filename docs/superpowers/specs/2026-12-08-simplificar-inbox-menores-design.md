# Simplificar a Inbox 1f: menores antes do PR — design

Data: 08/12/2026. Branch local `refactor/simplificar-inbox` (base `9f6d55bb`). Última subfatia da Inbox antes do PR único.
Levantamento: `.superpowers/sdd/2026-12-08-simplificar-inbox-menores/levantamento.md` (ignorado pelo git).

## Por quê

O dono quer fechar a parte 1 (Inbox) sem deixar para trás os menores que ela mesma gerou ou que dormiam no
`docs/superpowers/menores-pendentes.md`. Escolha do dono (08/12): os quatro baratos, três dos caros e a troca dos ícones.

## Objetivos

| # | Item | Muda comportamento? |
|---|------|---------------------|
| 1 | `commitUpload` que rejeita deixa de calar: aviso do C-1 e o laço segue para os outros arquivos | sim |
| 2 | Voz sem envio em dobro no "Tente de novo": código por gravação no mesmo `SendOnce` do texto | sim |
| 3 | `TransferTicket`/`HandOverTicket` só travam `bot_sessions` com o ticket pendente | não para o usuário |
| 4 | Cenário novo no seed: cartão com canal (`card-meta`), "+N" e sino mudo | só no `dimetal_local` |
| 5 | "Digitando…" velho não volta depois do "parou" | sim |
| 6 | Rede toda offline: a bandeja e o gravador cancelam o upload preso e avisam | sim |
| 7 | M2: resultado da investigação registrado; nenhum código | não |
| 8 | Menu da bolha e da seleção com os ícones do Flux no lugar dos 7 SVGs à mão | sim (desenho) |

## Não objetivos

- Tempo-limite por inatividade no upload (o dono escolheu só o aviso do navegador; "wifi sem internet" e servidor fora seguem
  presos, anotado).
- Corrigir os acks órfãos da production (item 7): só registro.
- Mudar o texto, a ordem ou o comportamento dos itens do menu (só o ícone muda).

## Anti-objetivos

- Aviso falso de falha com a rede só lenta.
- Um áudio, texto ou anexo perdido sem aviso, ou enviado duas vezes.
- O seed deixar a Fila do `dimetal_local` irreconhecível para as conferências que já existem.

## Restrições

As mesmas da série: nada de afrouxar phpstan, phpmd, pint, CI; nada de `@phpstan-ignore`/`@SuppressWarnings`; nenhum nome
público renomeado (parâmetro novo opcional no fim pode); Alpine no build CSP (uma instrução por `x-on`, `AlpineCspSubsetTest`);
um commit por tarefa com `Co-Authored-By`; bug vira tarefa com RED.

## Abordagens

Para cada item com escolha real, as opções e a escolhida:

- **Item 2 (chave da voz):** (A) chave por gravação gerada no JS e consumida no servidor pelo `SendOnce` já existente —
  **escolhida**, reusa o mecanismo do texto; (B) apagar o temporário ao começar o envio para o reenvio não ter o que mandar —
  descartada, perde a gravação justo no caso de rede.
- **Item 5 ("digitando…" velho):** (A) o store do navegador guarda a hora do último "parou" por ticket e o `seed` ignora o
  "digitando" até o TTL depois dela — **escolhida**, ~5 linhas de JS; (B) carimbo de tempo vindo do servidor — descartada, mexe no
  formato de `data-client-presence`, no evento e no `QueueDigest`.
- **Item 6 (offline):** (A) `x-on:offline.window` chama `$wire.$cancelUpload(nome)` e o 6º argumento de `$upload` (cancelado)
  solta o estado e avisa; checagem de `navigator.onLine` antes de subir — **escolhida pelo dono**; (B) A + tempo-limite de
  inatividade — descartada pelo dono (risco de aviso falso e de mais um número a calibrar).
- **Item 3:** (A) travar a sessão do bot só com `$ticket->status === PENDENTE` — **escolhida pelo dono**; (B) fechar o achado sem
  código.
- **Item 4:** (A) classe nova no agregador do seed — **escolhida**, padrão do projeto; (B) seeder separado, fora do agregador —
  descartada, o menor pede o cenário no seed.
- **Item 8:** (A) trocar pelos ícones do Flux — **escolhida pelo dono**; (B) manter os SVGs.

## Como, decidido

**1. `commitUpload` (`resources/js/attach-tray.js` ~39-48).** Um `catch` entre o `try` e o `finally` que já existem: põe
`` notice = `Não foi possível enviar ${file.name}.` `` (o mesmo texto do C-1) e segue o laço; o `attachments-changed` sai no fim
como hoje.

**2. Voz com `SendOnce`.**
- JS: estado `voiceKey` no `voiceRecorder`, gerado quando a prévia nasce (`finish()`) e zerado em `discard()`; regravar muda a
  chave, "Tente de novo" mantém. O gerador sai de `composer-mode.js` (lambda com `crypto.randomUUID()`) para uma função
  `newSendKey()` em `resources/js/draft-store.js`, usada pelos dois. As duas chamadas de `sendVoice` passam `this.voiceKey`.
- PHP: `sendVoice(int $ticketId, ?int $anchorId = null, bool $confirmed = false, ?string $sendKey = null): bool`. A chave é
  consumida depois do `mustConfirmSend` e antes do `claimedVoice` (a pergunta não pode gastar a chave). Repetida e já saiu:
  apaga o temporário, `voice = null`, `notice = 'Essa mensagem já tinha saído.'`, `transcript-refresh`, devolve `true`. Repetida e
  em andamento: mantém `voice`, `addError('voice', 'O envio anterior ainda não terminou. Tente de novo em instantes.')`, devolve
  `false`. Primeira vez: segue; `release` quando perde o assumir, quando fica erro em `voice` ou quando lança (e relança); `confirm`
  quando sai. Sem chave: igual a hoje.

**3. Travas (`TransferTicket.php` ~31-33, `HandOverTicket.php` ~36).** O `lockForUpdate` da `BotSession` só roda quando
`$ticket->status === TicketStatus::PENDENTE`. Seguro porque nenhum caminho devolve um ticket a pendente: se o modelo está velho e
o banco já não está pendente, a trava a mais é inofensiva; o contrário não acontece.

**4. Seed (`database/seeders/Cenarios/CartoesComDetalhes.php`, chamado depois de `TicketsComSla`).** Segundo canal idempotente
(`updateOrCreate` por `waha_session = 'comercial'`, ativo), e um ticket AGUARDANDO nesse canal com 7 etiquetas somadas (4 de
contato e 3 de conversa, das `DefaultTags`) e o sino mudo (`sla_due_at` no passado, `sla_alarm_muted_at = now()`). Efeito
colateral aceito: com 2 canais ativos, todos os cartões do `dimetal_local` mostram o canal (docblock da classe diz isso).
`AmbienteDeTesteSeederTest`: o teste de idempotência passa a esperar 2 canais; teste novo dos três detalhes.
O dono confirmou (08/12) que o cenário entra no seed padrão sabendo do alcance: a linha do canal aparece em todos os cartões,
no cabeçalho da conversa e no Histórico do `dimetal_local`. A conferência visual final mede a altura dos cartões com 2 canais.

**5. "Digitando…" (`resources/js/client-presence.js`).** O `set(id, 'parou')` guarda `stoppedAt[id] = Date.now()`; o `seed` não
repõe "digitando"/"gravando" de um id cujo `stoppedAt` é mais novo que o TTL do servidor (25 s). O evento ao vivo ("digitando"
novo) segue valendo sempre.

**6. Offline.** `x-on:offline.window` no `attachTray` e no `voiceRecorder` (Blade do composer) chama um método novo que faz
`$wire.$cancelUpload('upload')` / `('voice')` (sem item na fila do Livewire, não faz nada). Na bandeja, uma chamada por
upload em curso (`uploading` vezes): o `$cancelUpload` do Livewire 4.4 tira só o primeiro da fila e não inicia o próximo, e colar
durante um seletor deixa dois na fila (decisão do controlador, do builder check). O gravador só tem um upload. O 6º argumento dos dois `$upload`
(hoje ausente) solta o estado: na bandeja `notice` com o texto do C-1 e `resolve()`; no gravador `sending = false`,
`error = 'Não foi possível enviar o áudio. Tente de novo.'` e a prévia fica (a `voiceKey` não muda: o upload não chegou ao
servidor). Antes de subir, `navigator.onLine === false` dá o mesmo aviso e nem chama `$upload`.

**7. M2 (registro).** Staging: a foto HD enviada pelo celular do número de teste gerou um evento só, sem filha HD e sem
"Ack descartado". Production (só leitura, 08/12): 46 avisos em 32 ids; nenhum é filha HD; 7 são reações (o ack vem com o id da
reação), 6 tiveram evento de mensagem que a entrada ignorou (5 enviadas pela API com 110 caracteres, 1 mídia do app), 19 nunca
apareceram. O item do M2 sai do `menores-pendentes`; entra um item novo com esse quadro e a pergunta aberta: as 5 mensagens
enviadas pela API sem linha em `messages` (ticks de lido podem não andar nelas).

**8. Ícones (`resources/views/livewire/inbox/transcript.blade.php` 42, 53-56, 63-64).** `<flux:icon.document-duplicate>` (os
dois Copiar), `arrow-uturn-left` (Responder), `chat-bubble-bottom-center-text` (Notas), `information-circle` (Dados),
`pencil-square` (Editar), `trash` (Apagar), variante `micro` ou `mini` com as mesmas classes de tamanho e cor de hoje
(`size-4 text-ink-3`; o Apagar herda `text-danger`) e `aria-hidden`.

## Testes que provam

- 1: `attach-tray.test.mjs`, dois arquivos com `commitUpload` rejeitando no primeiro ⇒ aviso, o segundo sobe, `attachments-changed`.
- 2: `InboxVoiceTest` — mesma chave duas vezes ⇒ uma mensagem, a 2ª devolve `true` e `voice` nulo; chave pendente ⇒ `false`,
  erro em `voice`, nada enviado; falha de arquivo libera a chave; a pergunta não gasta a chave. `voice-recorder.test.mjs` — a chave
  é a mesma no "Tente de novo" e muda ao regravar; `draft-store` ganha o caso do `newSendKey`.
- 3: `RoutingActionsTest` e `HandOverTicketTest` — ticket AGUARDANDO transferido sem `for update` em `bot_sessions`; os testes de
  ordem com PENDENTE seguem verdes.
- 4: `AmbienteDeTesteSeederTest` (2 canais; ticket com 7 ou mais etiquetas; ticket com sino mudo; `showsNumberInHeader()`).
- 5: `client-presence` em `node --test` — `set('digitando')`, `set('parou')`, `seed({id:'digitando'})` ⇒ vazio; depois do TTL
  (relógio falso) o `seed` volta a valer.
- 6: `attach-tray.test.mjs` e `voice-recorder.test.mjs` com `$upload` mudo e o evento offline ⇒ estado solto, aviso,
  `$cancelUpload` chamado; `navigator.onLine === false` nem chama `$upload`. Dois `addFiles` concorrentes e offline ⇒ `uploading === 0`.
- 8: o teste confere a ausência da marcação antiga (`viewBox="0 0 20 20" fill="currentColor"` no menu), não a de `<svg>`
  (o ícone do Flux também é `<svg>`).
- 8: conferência visual nas cinco resoluções.

## Para o builder

- A ordem: 1 antes de 6 (mesmo arquivo e mesmo aviso); 2 antes de 6 (`send()` do gravador).
- A variante do ícone do Flux (`micro` 16 px contra `mini` 20 px reduzido) fica com quem implementa, pelo que bate com o tamanho
  de hoje; o conferente visual confirma.
- O texto do novo item do `menores-pendentes` (item 7) fica com quem implementa, dentro do que está acima.
