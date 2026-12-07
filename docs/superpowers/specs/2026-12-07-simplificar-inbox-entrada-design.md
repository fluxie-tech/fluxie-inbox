# Simplificar a Inbox, subfatia 1a: Entrada (design)

Data: 07/12/2026. Branch `refactor/simplificar-inbox-entrada`, a partir da main b7c3511d (v0.7.1).
Origem: prompt de revisão e simplificação (`docs/prompt-revisao0712.md`), fatia 1 (Inbox). A fatia passa de 11 mil linhas, então o
dono a dividiu em 1a Entrada → 1b Saída e ações → 1c Leitura e tela → 1d Blade e JS, começando pela 1a (07/12).

## Intenção

Revisar e simplificar o caminho WAHA → banco sem mudar comportamento observável (HTML, eventos broadcast, payload do Livewire,
respostas HTTP, banco). Correção e segurança antes de elegância; menos código antes de código esperto. Bug achado na revisão vira
tarefa própria, com RED, e só entra se aprovado aqui.

**Lentidão na troca de conversa (production, relato do dono em 07/12):** não mora na 1a. Este caminho não toca na tela. Ela entra
como achado de Performance no portão 1 da 1c, partindo de `.superpowers/sdd/navegador-leve-2/medicao-final-staging.md` (pista: a
resposta `queue __dispatch` de 754 KB ao abrir uma conversa com não lidas). O dono ligou `LOG_LEVEL=debug` na production em 07/12
para ter dados.

## Escopo (30 arquivos, 2.789 linhas PHP; sem Blade nem JS)

- `app/Jobs/HandleWahaEvent.php`
- `app/Services/Inbox/`: `CallReplyEcho`, `IngestMessage`, `IncomingMessage`, `StoreInbound`, `InboundRow`, `InboundTicket`,
  `AnnounceInbound`, `IngestMode`, `SpecialContent`, `LastInboundMark`, `ApplyAck`, `ApplyMessageChange`, `ProtoMedia`,
  `ProtoAudio`, `OggOpus`, `IncomingMedia`, `MergeLidContact`, `ResolveContact`, `ResolveLidPhone`, `WhatsAppNumber`,
  `FillContactName`, `SyncContactPhoto`, `ImportHistory`, `ImportedTicket`, `RecoverMessages`, `RecoveryResult`,
  `AfterHoursReply`, `BusinessHours`, `OfflineSchedule`.
- Fora da lista, só caller que quebraria: `app/Events/MessageCreated.php`, `app/Models/Message.php` (um scope, achado E6).
- `TranscriptSync` ficou fora: é da tela (1c, `Livewire\Inbox\Transcript`).

## Retrato inicial

| Medida | Valor |
|---|---|
| Linhas PHP / Blade / JS | 2.789 / 0 / 0 |
| PHPMD (`phpmd.xml`, só os 30 arquivos) | 0 avisos (nenhum método acima do limite de complexidade) |
| PHPStan (level max, só os 30 arquivos) | 0 erros |
| Testes afetados (`codegraph affected -d 2`) | 80 arquivos; 963 testes verdes (2.911 asserções, 225 s, em série) |

O código já está limpo pelas ferramentas. O ganho desta subfatia é modesto: algumas consultas a menos por mensagem e regras
repetidas que viram uma.

Sem teste direto (o que for tocado ali ganha caracterização antes): `SpecialContent::classify`, `isViewOnce` e `location`;
`ProtoMedia::dimensions` e o EXIF; `ProtoAudio`; `IncomingMedia::safeRef`; `OfflineSchedule`; a contagem de `TicketUpdated` na
recuperação.

## Achados

Levantados por quatro leitores (ingestão; acks e mídia; contato; histórico e horário) e conferidos no código pelo controlador. Cada
`arquivo:linha` é da main b7c3511d.

### Recomendados: mesmo comportamento

| ID | Tipo | Sev. | arquivo:linha | Problema | Efeito concreto | Proposta | Muda comportamento? | Custo |
|---|---|---|---|---|---|---|---|---|
| E1 | Consistência | Baixo | `HandleWahaEvent.php:26,31,95` | `ACK_MAX_ATTEMPTS = 6` repete `$tries = 6` | Se um muda sem o outro, o descarte do ack acontece cedo ou nunca (o job falha antes) | Usar `$this->tries` e apagar a constante | Não | S |
| E2 | Simplificação | Baixo | `HandleWahaEvent.php:53,74-86,129-133` | Ramo `channel === null` morto: já descartado na linha 53 | Ruído só para o PHPStan | `channelFor` devolve `?Channel` (o `handle` fica com o canal já tipado) e `applyStatus(WahaEvent, Channel)` o recebe; RED pelos testes de webhook e do job | Não | S |
| E3 | Simplificação | Baixo | `HandleWahaEvent.php:64`, `RecoverMessages.php:72` | A guarda `CallReplyEcho::matches` está repetida em cada caller do `IngestMessage` | Um terceiro caller esquece a guarda | Mover a guarda para o início de `IngestMessage::__invoke` | Não (os dois callers já descartam o retorno nulo) | S |
| E4 | Performance | Baixo | `app/Events/MessageCreated.php:13` (de `AnnounceInbound.php:42`) | O evento lê `$message->ticket` sem a relação carregada, com o ticket já em mãos | 1 SELECT a mais por mensagem ao vivo, dentro da transação | `$message->setRelation('ticket', $ticket)` antes do dispatch | Não | S |
| E5 | Simplificação | Baixo | `IngestMessage.php:35-40`, `IncomingMessage.php:53-59` | Ternário com nulo e a mesma checagem logo depois | Leitura | Retornos antecipados | Não | S |
| E6 | Simplificação | Baixo | `IngestMessage.php:110`, `StoreInbound.php:28`, `RecoverMessages.php:56,62`, `ApplyAck.php:41-43`, `ApplyMessageChange.php:182` | A busca por `(channel_id, wa_message_id)` em 5 lugares da fatia; `waKey` calculado 2× em `RecoverMessages` | Cinco fontes para a identidade da mensagem | Um scope em `Message` que recebe `int $channelId` (o `ApplyAck` só tem `$event->channel_id`) e a chave já normalizada (`waKey` é idempotente); uma variável local. No `ApplyAck` só a 1ª consulta vira scope (a 2ª, pelo `MessageEdit`, fica). `Quote.php:52` é da 1c e fica | Não | S |
| E7 | Simplificação | Baixo | `ProtoMedia.php:41,44` | `dimensions()` reimplementa o `key()` da linha 28 | A regra camel/Pascal em 2 lugares | Usar `self::key` | Não | S |
| E8 | Performance | Baixo | `ApplyMessageChange.php:83,93,99-100,106` | `edited()` lê a mesma linha 3× (`find`, `findOrFail` com trava, `refresh`) e chama `now()` 2× | 2 SELECTs a mais por edição; `edited_at` da edição e da mensagem diferem em microssegundos | Ler uma vez, com trava, dentro da transação; um `$now`. O `MessageStatusChanged` herda de `InboxEvent`: se ele não for `ShouldDispatchAfterCommit`, o dispatch fica fora do closure, como hoje | Não | S |
| E9 | Performance | Baixo | `ResolveContact.php:34-35,62,70` | Para contato novo com lid, `claimLid` repete a consulta de lid que `findExisting` acabou de fazer | 1 SELECT a mais por contato novo, no caminho do webhook | Contato novo só recebe o `lid`; `claimLid` fica para o existente | Não | S |
| E10 | Performance | Baixo | `AfterHoursReply.php:41-88,124-133` | Cada mensagem fora do horário lê faixas e feriados até 5× (`isOpen`, 2× `businessSecondsBetween`, `summary`, `nextOpeningLabel`), parte sob `lockForUpdate` do ticket | ~8 consultas a mais por mensagem fora do horário, com o ticket travado | Um `snapshot()` por chamada, criado **depois** dos guardas baratos do `applies()` (direção, origem, chave ligada, frescor), para a mensagem que hoje não consulta horário continuar sem consultar; passado adiante. O ganho é só fora do horário. `render(?string, CarbonInterface)` público fica com a mesma assinatura para a tela; o caminho do aviso usa um privado com o snapshot (decisão do controlador) | Não | S |
| E11 | Simplificação | Baixo | `BusinessHours.php:56,85,148,197,268` | "Feriado fecha o dia, senão as faixas do dia da semana" em 4 métodos (3 com `in_array`, 1 com `array_flip`); `holidays()` hidrata todos os modelos de todos os anos para ler a data | Quatro cópias; memória à toa | Um `windowsOn(dia)` privado com o conjunto de feriados; `holidays()` com `pluck('date')` e `->map(toDateString)` (o Eloquent aplica o cast `date` no `pluck`, conferido em `Eloquent\Builder::pluck`, e devolve Carbon) | Não | S |
| E12 | Simplificação | Baixo | `ImportHistory.php:72,76,126` | `&&` usado como instrução; `foreach` por referência sem `unset` | Leitura; referência pendurada | `if` explícito e `unset($items)` | Não | S |
| E13 | Simplificação | Baixo | `ImportedTicket.php:37,50-55` | `shift()` seguido de `foreach`; `LastInboundMark::forget` do mesmo id repetido no laço | Chamada redundante por ticket fundido | Um `forget` depois do laço, só quando houve fusão (`$near` com outros tickets), como hoje | Não | S |
| E14 | Consistência | Baixo | `LastInboundMark.php:62` | Literal `'in'` onde o resto usa `MessageDirection::IN` | Leitura | O enum | Não | S |

### Opcionais: mesmo comportamento, mais troca de assinatura (abordagem B)

| ID | Tipo | Sev. | arquivo:linha | Problema | Proposta | Custo |
|---|---|---|---|---|---|---|
| O1 | Simplificação | Médio | `IngestMessage.php:66`, `StoreInbound.php:22,32`, `InboundTicket.php:19,42`, `AnnounceInbound.php:19,32` | `mode`, `freshAt` e `arrivedAt` passam juntos por 6 assinaturas de 6 parâmetros (risco de trocar os dois Carbon) | Um objeto `readonly` pequeno com os três | M |
| O2 | Simplificação | Baixo | `ImportHistory.php:31-37,59,74,90` | Estado público mutável (`open`, `complete`, `truncated`) lido pelo job logo depois da chamada | Os três vão para o `RecoveryResult` (23 usos, a maioria em teste) | M |
| O3 | Performance | Médio | `RecoverMessages.php:56-70` (no laço de `ImportHistory.php:67`) | Por mensagem: 1 `exists()` e 1 `firstOrCreate` de `WahaEvent` antes do `IngestMessage` | Pré-carregar os `wa_message_id` já gravados da janela numa consulta e pular antes | M |
| O4 | Consistência | Baixo | `InboundTicket.php:22,26,64,74`, `IngestMessage.php:81,101,104`, `ResolveContact.php:71`, `ResolveLidPhone.php:32` | `app(X::class)` em classes que já recebem dependências pelo construtor | Injetar no construtor (toca testes que fazem `new ResolveContact`) | M |
| O5 | Simplificação | Baixo | `SpecialContent.php:81-85,103-107`, `InboundRow.php:25-32` | `foreach` com flag onde cabe `array_any`; 8 leituras `$incoming->media?->x` | `array_any` e as colunas de mídia num método de `IncomingMedia` (com caracterização antes: `SpecialContent` não tem teste direto) | S |

### Mudam comportamento: só com aprovação, cada um com RED

| ID | Tipo | Sev. | arquivo:linha | Problema | Proposta | Custo |
|---|---|---|---|---|---|---|
| M2 | Bug (não confirmado) | Baixo | `HandleWahaEvent.php:65,89-102`, `IncomingMessage.php:97` (`ProtoMedia::isHdChild`, `ProtoMedia.php:17-25`) | Menor pendente. A filha HD de foto ou vídeo é ignorada na entrada. Se o WAHA mandar `message.ack` com o id dela, o ack tenta 6× e grava "Ack descartado" (até 3 avisos por mídia). Nenhum teste, fixture ou spec mostra esse ack | Primeiro a evidência. Depois: guardar o id da filha num cache curto (`waha:hd-filha:{canal}:{id}`, 10 min) no ramo que a ignora; `ApplyAck` trata esse id como feito. Ack que chega antes da filha segue como hoje | S |
| R1 | Realtime | Médio | `AnnounceInbound.php:47` (pelo laço de `RecoverMessages.php:32-39`) | Na recuperação, 1 `TicketUpdated` por mensagem, cada um na sua transação: N avisos do mesmo ticket pela fila `realtime` e pelo Reverb (a Fila já ignora os repetidos pelo digest) | Na recuperação, um aviso por ticket no fim da rodada. Atinge também a importação (`ImportHistory.php:64-67` chama `ingest` em modo `RECOVERED` nos chats abertos): pede uma marca nova no caminho de 6 assinaturas e um ponto de despacho em cada laço | L |

**Aprovação do dono (07/12):** abordagem 1 (E1–E14). R1 fica de fora. M2: busca de evidência autorizada no staging e na
production, só leitura.

**Resultado da busca do M2 (07/12):** consulta em `waha_events` (filha = `messageAssociation.associationType` 5 ou 10; ack casado
pelo trecho final do id, por canal). Staging: 3 filhas HD, todas recebidas, cada uma com ack e com linha em `messages`; production:
1 filha, sem ack. Nenhum ack sem linha, nenhum "Ack descartado" nos logs disponíveis. O caso do item (HD enviado pelo celular) não
aparece em nenhum dos dois: **M2 não entra**, volta para `menores-pendentes` com a nota de como confirmar.

**Como a evidência foi buscada:** procurar "Ack descartado" no log e, em `waha_events`, um `message.ack` cujo id é de um `message`/`message.any`
ignorado como filha HD (mandar foto e vídeo HD pelo celular no staging). Ler logs ou o banco do staging ou da production precisa do
OK do dono. Sem evidência, o M2 volta para `menores-pendentes` com esta nota.

## Fica de fora, e por quê

- **Corridas A2 (`session.status` sem trava, `HandleWahaEvent.php:137-157`) e A12 (eco do painel fora da transação,
  `IngestMessage.php:58-62`):** a fila `inbound` tem um worker só (`docker/worker.sh:19`), então os jobs não se cruzam. Vira risco
  se um dia houver mais de um worker `inbound`; fica anotado aqui.
- **`PanelEcho` (eco da mensagem do painel):** é do lado da saída; vai à 1b com o A12.\n- **Reentrega duplicada em `ApplyMessageChange.php:47-52,132-134`:** o WAHA não reenvia um webhook aceito (`HandleWahaEvent.php:25`).
- **`LastInboundMark::forget` antes do commit da fusão (`MergeLidContact.php:109`):** janela estreita, sem caso visto; não vale a
  mudança.
- **Para outras fatias:** a regra "nome protegido" e o `updated_at` do preenchimento de nome contra o Google
  (`ResolveContact.php:39`, `FillContactName.php:24-39`) vão à fatia 4 (Contatos e Google). `new WahaContacts(new WahaClient(...))`
  4× e a extração de dígitos do telefone repetida (`ResolveLidPhone.php:28`, `WahaContacts`, `PhoneFormat`) vão à fatia 3
  (`Services/Waha`). As chaves `after_hours_*` e os nomes de dia repetidos na tela (`BusinessHoursPage.php`) também vão à fatia 3.
  O `snapshot()` que falta no `SlaClock.php:120-121`, o TTL fixo do `OfflineSchedule.php:23-24` e o `Cache::get` sem `try` no
  `LastInboundMark::newerThan` (usado só pela presença) vão à 1b.
- **Cursor na importação (`ImportHistory.php:57-60,105`):** cada rodada relê a janela inteira. Não confirmado (contar as rodadas de
  uma importação grande) e custo L.
- **Curto-circuito no `businessSecondsBetween`:** só pesa em ticket com aviso de meses atrás; pede método novo.
- **Duplicação em 2 lugares** (mime em `IncomingMessage.php:172` e `SpecialContent.php:28`) e as mensagens de descarte do
  `HandleWahaEvent.php:65-68`: abaixo da regra de 3 lugares.
- **Não mexer:** `lockForUpdate` e transação do `ApplyAck`; `retryUnlessDone` e `release(5)`; `pg_advisory_xact_lock` e o `catch`
  de unique; as duas travas consultivas separadas e ordenadas do `ResolveContact`; a ordem de travas do `MergeLidContact`
  (`LiveEffects::exclusive`); `LastInboundMark::note` dentro da transação (spec de 06/12); `DB::afterCommit` das respostas
  automáticas; `MAX_MESSAGES`, o modo `IMPORTED` sem broadcast e a janela de 48 h; o EXIF manual (a imagem não tem a extensão
  `exif`); os `shortcut:` documentados do `BusinessHours`; `#[Tries]` e `#[Backoff]` (não tiram código).

## Abordagens

1. **Simplificar dentro dos arquivos atuais (recomendada):** E1–E14. Tarefas pequenas, uma por arquivo ou grupo, sem assinatura
   pública nova além do scope de `Message`. Testes afetados verdes antes e depois. Ganho: ~4 consultas a menos por mensagem ao vivo
   ou editada, ~8 por mensagem fora do horário, e uma regra de horário em vez de quatro. Risco baixo.
2. **Extrair e fundir:** a 1 mais O1–O5. Mais limpo no fim (objeto de chegada, resultado sem estado, injeção uniforme, importação
   sem N+1), mas troca assinaturas em 6 classes e mexe em dezenas de testes. É o maior risco de regressão para um ganho que o
   usuário não sente.
3. **Não mexer:** PHPMD e PHPStan já dão zero. Só o M2, se houver evidência. Nenhum risco, nenhum ganho.

**Recomendação:** a abordagem 1. O M2 entra se o dono autorizar buscar a evidência e ela aparecer. O R1 entra só com OK do dono:
é o item "broadcast dentro de laço" do checklist, mas muda o momento do aviso. A opcional O3 é a única de B com ganho medível
(importação e varredura diária). Vale só se o dono quiser.

## Restrições

- `CLAUDE.md` é lei: portões, hooks, CodeGraph, agentes com `model` e `effort`.
- Nada de afrouxar PHPStan, PHPMD, Pint ou CI, nem `@phpstan-ignore` ou `@SuppressWarnings` novos.
- Eventos `InboxEvent` só com ids e tipo; `ShouldDispatchAfterCommit`; fila `realtime`; comentários de porquê em português.
- Nenhum nome público muda (rota, evento, canal, método usado por Blade ou JS, config, tabela).
- Um commit por tarefa: `refactor:`, `test:` (caracterização, nasce verde por desenho, registrado no ledger) ou `fix:`.

## Para o builder

- Ordem sugerida: HandleWahaEvent (E1–E3), ingestão (E4–E6, E14), mídia e mudanças (E7, E8), contato (E9), horário (E10, E11),
  histórico (E12, E13).
- E8: conferir nos testes de edição se o `find` fora da transação servia a algum caso (mensagem inexistente sai sem trava). Se
  servir, manter o retorno antecipado e cortar só o `refresh`.
- E3: conferir que nenhum teste chama o `IngestMessage` com eco de ligação esperando linha gravada.
