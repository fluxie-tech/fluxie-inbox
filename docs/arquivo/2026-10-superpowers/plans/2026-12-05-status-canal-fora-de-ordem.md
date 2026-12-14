# Status do canal fora de ordem: plano de correção

**Goal:** um `session.status` do WAHA entregue atrasado (repetição do webhook) não sobrescreve um status mais novo. Hoje, depois
de Atualizar, o canal fica "Iniciando" e os envios ficam presos até alguém abrir Canais.

**Branch:** `fix/status-canal-fora-de-ordem`, a partir da `main` (`39d470b6`).

## Causa (systematic-debugging, 05/12)

- `HandleWahaEvent::applyStatus` (`app/Jobs/HandleWahaEvent.php:99-131`) grava o status do último webhook que chega.
- O WAHA repete o webhook com política `exponential` e 20% de jitter (`WahaClient::sessionConfig`, `:63`). Com o app fora do ar
  no reinício, as repetições chegam em qualquer ordem.
- Log do WAHA no staging (04/12): STARTING `evt_01m918gm81…` foi gerado às 16:29:19,617 e WORKING `evt_01m918gna5…` às
  16:29:20,709, mas as entregas foram às 16:29:39,201 (WORKING) e 16:29:39,843 (STARTING). O `event.id` é o mesmo em todas as
  tentativas, então o corpo, e com ele o `timestamp` do envelope, é montado uma vez só. O `timestamp` (ms) é o momento em que o
  evento foi gerado (doc do WAHA, "Event Payload").
- `last_event_at` não serve de chave de ordem: o Eloquent grava só até o segundo (`Grammar::getDateFormat`), e
  `ChannelLink::setStatus` usa o relógio do app (um WORKING gerado durante o `start()` ficaria para trás).

## Correção

Coluna nova `channels.status_event_ms` (bigint, nula): o `timestamp` do envelope do último `session.status` aplicado. Só o
`applyStatus` escreve nela (relógio do WAHA contra relógio do WAHA).

- Evento com `timestamp` **menor** que o guardado: descartado antes de qualquer efeito (status, `last_event_at`, telefone,
  apagar sessão de canal inativo).
- `timestamp` igual, ausente ou canal sem valor guardado: aplica como hoje.
- `inbound` tem um processo só (`docker/worker.sh:19`): sem trava.
- `last_event_at` e o "Último evento" da tela de Canais ficam como estão.

Fora desta correção (oferecer ao dono depois): reconsultar a sessão pelo scheduler ou no boot, para o caso de um webhook que
esgota as repetições e nunca chega. É outra falha, não a ordem.

Limite conhecido: se a tela de Canais consultar o WAHA (`ChannelLink::refresh`, relógio do app) entre duas entregas fora de ordem,
o atrasado ainda pode passar; a próxima consulta da tela corrige. Aceito.

## Task 1: descartar `session.status` mais velho que o último aplicado

**Files:**
- Create: `database/migrations/2026_12_05_000001_add_status_event_ms_to_channels_table.php`
- Modify: `app/Jobs/HandleWahaEvent.php` (`applyStatus`)
- Modify: `app/Models/Channel.php` (só o `@property int|null $status_event_ms` do docblock)
- Test: `tests/Feature/Jobs/HandleWahaEventTest.php`

- [ ] **Step 1 (RED):** em `HandleWahaEventTest`, um helper que cria o `session.status` com `timestamp` no envelope
  (`'payload' => ['timestamp' => $ms, 'payload' => ['status' => $status]]`) e roda o job. Testes:
  1. WORKING (ts 1_796_412_560_709) e depois STARTING (ts 1_796_412_559_617): termina WORKING e `status_event_ms` = o do WORKING.
  2. O mesmo par a menos de 1 s (WORKING 1_796_412_560_900, STARTING 1_796_412_560_100): termina WORKING.
  3. Em ordem (STARTING e depois WORKING): termina WORKING.
  4. Evento sem `timestamp` num canal com `status_event_ms` guardado: aplica (compatível com os testes atuais).
  5. Canal inativo recebendo um WORKING mais velho que o guardado: não chama o WAHA (`Http::assertNothingSent()`).
  Rodar e ver falhar (a coluna não existe / o STARTING sobrescreve).
- [ ] **Step 2:** migration:

```php
Schema::table('channels', function (Blueprint $table) {
    // `timestamp` (ms, relógio do WAHA) do último `session.status` aplicado: o webhook repetido chega fora de ordem.
    $table->unsignedBigInteger('status_event_ms')->nullable();
});
```
  com `down()` que derruba a coluna.
- [ ] **Step 3:** em `applyStatus`, depois do `$channel->refresh()` e antes do ramo do canal inativo:

```php
$at = data_get($event->payload, 'timestamp');
$at = is_int($at) ? $at : null;

// O WAHA repete o webhook com atraso aleatório: um status gerado antes do último aplicado já é passado.
if ($at !== null && $channel->status_event_ms !== null && $at < $channel->status_event_ms) {
    return;
}
```
  e, junto do `status`/`last_event_at`, `if ($at !== null) { $channel->status_event_ms = $at; }`. Se o PHPStan pedir, o JSON
  pode trazer o número como float: aceitar `is_int || is_float` e converter com `(int)`.
- [ ] **Step 4 (GREEN):** os testes do Step 1 e o arquivo inteiro passam; `OutboxDrainTest` e `OutboxTriggerTest` também.
- [ ] **Step 5:** Pint, PHPStan, commit `fix: status do canal não volta atrás com webhook do WAHA fora de ordem`.

## Verificação

Portão 7 completo. No staging, depois do merge e da rc pelo botão: Atualizar e conferir que o canal volta a "Conectado" sem abrir
Canais (o log do WAHA mostra a ordem das entregas).
