# Bolhas como o WhatsApp Web — Plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** As bolhas da conversa (Inbox e Histórico) se leem como as do WhatsApp Web nas cores neutras do app, e o áudio mostra a onda do
WhatsApp desde o primeiro quadro.

**Architecture:** O servidor passa a guardar a onda e a duração que vêm no proto do áudio (`ProtoMedia`, `IncomingMedia`, `InboundRow`).
O player usa essa onda quando ela existe. Quando não existe, calcula pelo método do WhatsApp.

Do lado visual, a forma da bolha vira uma moldura de 3 px. O conteúdo de texto ganha o próprio respiro, e a mídia, a citação e o cartão
ficam colados na moldura. Dois tokens novos: `talk` (fundo da conversa) e `quote` (nome da citação).

**Tech Stack:** Laravel 13, Livewire 4 (Alpine CSP), Blade, Tailwind 4, PostgreSQL, `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-03-bolhas-como-whatsapp-design.md`. Os itens 1 a 13 da seção Design estão citados abaixo como "spec 1", "spec 13" etc.

## Global Constraints

- Cores neutras. Sem verde. A regra "pelo tom, nunca por cor de marca" do `DESIGN.md` continua.
- Posição das bolhas, largura máxima (`max-w-[min(75%,68ch)]`) e agrupamento (`TranscriptTimeline`, 5 min) não mudam.
- **Caixas reservadas da parte 1:** ficam idênticas. São elas:
  - foto `w-72`, `aspect-ratio`, `max-h-80` / `min-h-20`, ou `h-80` sem medida;
  - figurinha `size-40`;
  - vídeo `aspect-[9/16] w-44` ou `aspect-video w-72`;
  - áudio `w-72`.
- **Texto secundário dentro de bolha:** `ink-2`, nunca `ink-3`. A única exceção é o ícone do microfone "não ouvido".
- **Envio do áudio ao cliente não muda:** `sendVoice` fica como está. A onda calculada no navegador só desenha a bolha.
- **Teclado:** nenhum atalho novo.
- **`DESIGN.md`:** a seção "Conversa (signature)" é reescrita no mesmo commit de cada tarefa que muda o que ela descreve.
- **Testes:** os testes Blade que hoje fixam a aparência antiga (classe ou texto) passam a fixar a nova. A asserção é reescrita para o
  valor do spec, nunca apagada sem substituta.
- **Ambiente dos testes:** Postgres de teste na porta 5433. Os comandos levam `DB_PORT=5433`. JS com `node --test tests/js/<arquivo>`.
- **Commits:** em português, com prefixo, terminando em `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Decisões do plano (não estão no spec)

- **Colunas:** `media_waveform` (`json`, nullable, cast `array`, lista de 64 inteiros 0–100) e `media_seconds` (`unsignedInteger`,
  nullable). O prefixo `media_` segue `media_width`.
- **Token `talk`:** fundo da conversa, `#f4f4f5` no claro e `#18181b` no escuro. Não é `muted`, porque o `muted` do escuro é `#303036`
  e o spec manda o escuro ficar no `canvas`.
- **Token `quote`:** `#4338ca` no claro e `#a5b4fc` no escuro (spec 8).
- **Respiro:** a bolha tem `p-[3px]`. Cada pedaço de texto dentro dela fica num bloco `px-1.5 py-[3px]`. O total é 9 px dos lados e 6 px
  em cima e embaixo (spec 3: de 8 a 10 e 6).
- **Hora no fim do texto:** flutua no fim da última linha com `float-end ms-2.5 mt-[3px] leading-4`. O `mt-[3px]` alinha a linha de base
  do texto de 12 px num `leading-4` com a do texto de 14 px num `leading-5`. Sai o `mt-2`, que causava o "desalinhado".
- **Figurinha sem bolha:** precisa também que a linha não traga nome (`$row->author` nulo). Figurinha da equipe no início do grupo
  fica na bolha, para o nome do atendente não sumir. Isso é um caso de "nos outros casos fica a bolha normal" do spec 6.
- **Fundo da citação e do cartão:** `bg-black/6 dark:bg-black/22`.

## Review Focus

1. **Onda do proto malformada:** não é base64, tem 63 bytes, valor 101, toda zerada ou toda igual. Tem de virar nula sem derrubar a
   ingestão, e o player decodifica no navegador (Tarefa 1).
2. **Onda velha no navegador:** uma onda do método antigo guardada no `localStorage` é ignorada e refeita pelo método novo. A chave
   antiga não fica ocupando espaço (Tarefa 2).
3. **Figurinha da equipe no início do grupo, citando outra mensagem ou apagada:** fica dentro da bolha, com nome ou aviso (Tarefa 5).
4. **Citação longa:** a da bolha mostra até 2 linhas. A da barra "Respondendo a…" do campo continua numa linha com reticências (Tarefa 4).
5. **Mensagem apagada e separador de dia:** não usam `ink-3`. O teste de contraste passa a olhar esses dois trechos do
   `transcript.blade.php` (Tarefa 3).

---

### Tarefa 1: Onda e duração do áudio vindas do proto

**Files:**
- Create: `database/migrations/2026_12_04_000001_add_audio_waveform_to_messages_table.php`
- Modify: `app/Services/Inbox/ProtoMedia.php`, `app/Services/Inbox/IncomingMedia.php`, `app/Services/Inbox/IncomingMessage.php` (método `media()`), `app/Services/Inbox/InboundRow.php`, `app/Models/Message.php` (fillable, cast, `@property`), `DESIGN.md`
- Test: `tests/Feature/Inbox/AudioWaveformTest.php` (novo; o `ingest()` copia o de `tests/Feature/Inbox/MediaDimensionsTest.php` com `mimetype` `audio/ogg; codecs=opus`)

**Interfaces:**
- Produces:
  - `ProtoMedia::audio(mixed $message): array{?list<int>, ?int}`, que devolve `[onda, segundos]`;
  - `IncomingMedia` ganha `public ?array $waveform = null` e `public ?int $seconds = null`;
  - colunas `messages.media_waveform` (cast `array`) e `messages.media_seconds`.

- [ ] **Passo 1: Escrever os testes que falham**

```php
// helper: $onda = base64_encode(implode('', array_map('chr', $bytes)))
public function test_audio_recebido_grava_a_onda_e_a_duracao_do_proto(): void
{
    $bytes = range(0, 63); // 0..63, todos <= 100 e não constantes
    $msg = $this->ingest(['audioMessage' => ['waveform' => base64_encode(implode('', array_map('chr', $bytes))), 'seconds' => 36]]);
    $this->assertSame($bytes, $msg->fresh()->media_waveform);
    $this->assertSame(36, $msg->fresh()->media_seconds);
}

public function test_aceita_as_chaves_em_pascal_case(): void
// ['AudioMessage' => ['Waveform' => ..., 'Seconds' => 12]] -> onda gravada, 12

/** @return iterable<string, array{mixed}> */
public static function ondasInvalidas(): iterable
{
    yield 'não é base64' => ['%%%'];
    yield '63 bytes' => [base64_encode(str_repeat(chr(5), 62).chr(6))];
    yield 'valor 101' => [base64_encode(str_repeat(chr(5), 63).chr(101))];
    yield 'toda zerada' => [base64_encode(str_repeat(chr(0), 64))];
    yield 'toda igual' => [base64_encode(str_repeat(chr(40), 64))];
    yield 'lista em vez de texto' => [range(0, 63)];
}

#[DataProvider('ondasInvalidas')]
public function test_onda_invalida_vira_nula_e_a_mensagem_e_gravada(mixed $onda): void
// media_waveform null; a mensagem existe

public function test_duracao_ausente_zero_ou_negativa_vira_nula(): void
// 'seconds' => 0 e 'seconds' => -3 e sem a chave -> media_seconds null

public function test_foto_nao_ganha_onda(): void
// ['imageMessage' => ['width' => 10, 'height' => 10]] -> media_waveform e media_seconds null
```

- [ ] **Passo 2: Rodar e ver falhar**

Rodar: `DB_PORT=5433 php artisan test --filter AudioWaveformTest`. Esperado: FAIL (coluna `media_waveform` não existe).

- [ ] **Passo 3: Implementar**
  - **Migration:** `json('media_waveform')->nullable()` e `unsignedInteger('media_seconds')->nullable()`. O `down()` apaga as duas.
  - **`ProtoMedia::audio`:** lê `audioMessage` / `AudioMessage` pelo `key()` que já existe.
    - Onda: `string`, `base64_decode($s, true)`, exatamente 64 bytes, cada um de 0 a 100 e não todos iguais. Qualquer falha devolve nula.
    - Segundos: numérico e maior que 0, senão nulo.
  - **`IncomingMessage::media()`:** passa os dois ao `IncomingMedia`.
  - **`InboundRow`:** grava `media_waveform` e `media_seconds`. A importação do histórico passa pelo mesmo `IncomingMessage::fromEvent`,
    não precisa de nada a mais.
  - **`DESIGN.md`:** bullet novo "Onda do áudio" na seção Conversa, com o texto do spec 13 (só a parte do servidor).

- [ ] **Passo 4: Rodar e ver passar**

Rodar: `DB_PORT=5433 php artisan test --filter "AudioWaveformTest|MediaDimensionsTest"`. Esperado: PASS.

- [ ] **Passo 5: Commit** — `feat: guarda a onda e a duração do áudio vindas do WhatsApp`

---

### Tarefa 2: Player de áudio no estilo do WhatsApp

**Files:**
- Modify:
  - `resources/js/audio-wave.js`
  - `resources/js/audio-memory.js`
  - `resources/js/audio-player.js`
  - `resources/views/livewire/inbox/audio-player.blade.php`
  - `resources/views/livewire/inbox/media.blade.php`: o `@include` do player passa a onda e os segundos
  - `DESIGN.md`: bullet "Áudio"
- Test:
  - `tests/js/audio-wave.test.mjs`, `tests/js/audio-memory.test.mjs`, `tests/js/audio-player.test.mjs`
  - `tests/Feature/Livewire/InboxMediaTest.php`

**Interfaces:**
- Consumes: `Message::$media_waveform` (`?list<int>`), `Message::$media_seconds` (`?int`) (Tarefa 1).
- Produces:
  - `waveform(samples: Float32Array|number[], points = 64): number[]`: método do WhatsApp, inteiros 0–100;
  - `bars(wave: number[], count: number): number[]`: alturas 0–1, sem renormalizar;
  - `BAR_WIDTH = 2`, `BAR_GAP = 1.4`;
  - atributos `data-wave` (JSON da lista) e `data-seconds` no `[data-audio-player]`.

- [ ] **Passo 1: Escrever os testes que falham**

```js
// audio-wave.test.mjs (substitui os testes de envelope/compact/RMS, que saem com o código)
test('waveform é a média do valor absoluto de 64 blocos, normalizada pelo maior e levada a 0–100', () => {
    const samples = [...Array(64)].flatMap((_, i) => [i / 63, -i / 63]); // bloco i = média |x| = i/63
    const w = waveform(samples);
    assert.equal(w.length, 64);
    assert.equal(w[63], 100);
    assert.equal(w[0], 0);
    assert.equal(w[21], Math.round((21 / 63) * 100));
});
test('waveform de silêncio devolve 64 zeros', () => assert.deepEqual(waveform(new Array(640).fill(0)), new Array(64).fill(0)));
test('bars não renormaliza: onda com pico 50 dá barra de 0,5', () => assert.equal(Math.max(...bars(new Array(64).fill(50), 10)), 0.5));
test('bars aplica o mínimo', () => assert.ok(bars(new Array(64).fill(0), 8).every((b) => b === MIN_BAR)));
test('barCount cabe barras de 2 px com vão de 1,4 px', () => assert.equal(barCount(2 * 10 + 1.4 * 9), 10));

// audio-memory.test.mjs
test('onda gravada pela versão antiga (fluxie-wave:) não é lida', () => { /* storage com 'fluxie-wave:7' válido -> recallWave(storage, '7') === null */ });
test('rememberWave apaga as chaves da versão antiga e o índice antigo', () => { /* depois de gravar, 'fluxie-wave:7' e 'fluxie-wave-index' somem */ });

// audio-player.test.mjs
test('com data-wave o player usa a onda do servidor e a duração, e não busca o arquivo ao aparecer', () => {
    // $el.dataset = { src: '/m/1', messageId: '1', wave: JSON.stringify(range 0..63), seconds: '36' };
    // depois de init(): player.wave deep-equal à onda, player.duration === 36, e o IntersectionObserver não foi criado
});
test('dotStyle põe a bolinha na fração tocada', () => { /* duration 40, current 10 -> 'left:25%' */ });
```

```php
// InboxMediaTest
public function test_player_recebe_a_onda_e_a_duracao_do_servidor(): void
// áudio com media_waveform = range(0,63) e media_seconds = 36 -> HTML contém data-wave="[0,1,2," e data-seconds="36"
public function test_player_sem_onda_nao_tem_data_wave(): void
public function test_play_sem_circulo_e_velocidade_reservada_escondida(): void
// assertDontSee('rounded-full bg-muted'), assertSee("playing ? '' : 'invisible'", false), assertSee('w-[2px]', false)
```

- [ ] **Passo 2: Rodar e ver falhar**

Rodar: `node --test tests/js/audio-wave.test.mjs tests/js/audio-memory.test.mjs tests/js/audio-player.test.mjs` e
`DB_PORT=5433 php artisan test --filter InboxMediaTest`. Esperado: FAIL.

- [ ] **Passo 3: Implementar**

**`audio-wave.js`:**
- `waveform()` substitui `envelope` e `compact`. O `rms` sai se ficar sem uso.
- `bars()` reagrupa a onda de 64 em `count` pela média e divide por 100, com o mínimo `MIN_BAR`.

**`audio-memory.js`:**
- Prefixo `fluxie-wave2:` e índice `fluxie-wave2-index`.
- `rememberWave` remove, uma vez, as chaves listadas em `fluxie-wave-index` e o próprio índice antigo.

**`audio-player.js`:**
- **`init`:** com `dataset.wave` válido (64 números), usa a onda do servidor e `dataset.seconds`. Não lê a onda guardada e não cria o
  `IntersectionObserver`. Sem `dataset.wave`, segue o caminho de hoje: lê a guardada e, quando o player aparece, chama `prepare()`.
- **`prepare()`:**
  - com a onda do servidor, só `audio.src = this.src`;
  - sem ela, decodifica e passa a `waveform(audio.getChannelData(0))`.
- **Getter `dotStyle`:** devolve `` `left:${this.progressPercent}%` ``.

**Blade do player:**
- **Botão de play:** sem círculo nem fundo nem anel; ícone `size-[22px]`.
- **Barras:** `w-[2px]` e `gap-[1.4px]`.
- **Contêiner da onda:** `relative`. Dentro dele, a bolinha:
  `<span aria-hidden="true" data-testid="audio-dot" class="pointer-events-none absolute top-1/2 size-[11px] -translate-x-1/2 -translate-y-1/2 rounded-full bg-read" x-bind:style="dotStyle"></span>`
- **Velocidade:** `x-bind:class="playing ? '' : 'invisible'"`.
- **Atributos:** `data-wave` e `data-seconds` só quando há onda.

**`media.blade.php`:** passa `'wave' => $message->media_waveform` e `'seconds' => $message->media_seconds`.

**`DESIGN.md`:** reescreve o bullet "Áudio" com o spec 12 e o resto do spec 13.

- [ ] **Passo 4: Rodar e ver passar**

Rodar os mesmos comandos do passo 2 e `node --test tests/js`. Esperado: PASS.

- [ ] **Passo 5: Commit** — `feat: player de áudio no estilo do WhatsApp, com a onda do servidor`

---

### Tarefa 3: Moldura, cauda, nome, separador de dia, reação e avisos

**Files:**
- Create: `resources/views/livewire/inbox/bubble-tail.blade.php`
- Modify:
  - `resources/css/app.css`: token `--color-talk` nos dois temas
  - `resources/views/livewire/inbox/transcript.blade.php`
  - `resources/views/livewire/inbox/media.blade.php`: respiro nos ramos de texto
  - `resources/views/livewire/inbox/inbox.blade.php:347` e `resources/views/livewire/history/index.blade.php:149`: `bg-talk`
  - `app/Services/Inbox/TranscriptTimeline.php`: `author()` devolve nulo para direção IN
  - `DESIGN.md`
- Test:
  - `tests/Unit/ThemeTokensTest.php`
  - `tests/Feature/Livewire/BubbleColorsTest.php`, `tests/Feature/Livewire/InboxTranscriptTest.php`
  - `tests/Feature/Inbox/TranscriptTimelineTest.php`, `tests/Feature/History/HistoryPageTest.php`

**Interfaces:**
- Produces:
  - variável `--bubble-bg` em toda bolha (já existe);
  - partial `livewire.inbox.bubble-tail` com o parâmetro `$out` (bool);
  - `TimelineRow::$author`, que passa a ser nulo para mensagem do cliente.

- [ ] **Passo 1: Escrever os testes que falham**

```php
// ThemeTokensTest: 'talk' entra em TOKENS
public function test_texto_secundario_passa_sobre_o_fundo_da_conversa(): void
// ink-2 sobre talk >= 4.5 nos dois temas; e talk do escuro === canvas do escuro
public function test_aviso_de_apagada_e_separador_de_dia_nao_usam_ink_3(): void
// nas linhas do transcript.blade.php com data-testid="revoked-notice" ou "day-separator": nenhuma contém 'text-ink-3'

// TranscriptTimelineTest (reescreve test_mensagens_seguidas_do_mesmo_autor_formam_grupo e test_cliente_sem_nome_usa_o_telefone)
public function test_mensagem_do_cliente_nao_leva_nome(): void   // author === null; o agrupamento (continues) segue igual

// BubbleColorsTest (reescreve test_cliente_branca_com_borda_e_nossa_neutra_suave)
public function test_bolha_do_cliente_e_cheia_sem_borda_nos_dois_temas(): void
// a bolha IN tem [--bubble-bg:var(--color-surface)], não tem 'border-line' nem 'dark:[--bubble-bg:var(--color-canvas)]'

// InboxTranscriptTest
public function test_primeira_bolha_do_grupo_tem_cauda_e_canto_reto_do_lado_do_autor(): void
// 1ª bolha IN: data-testid="bubble-tail" e 'rounded-ss-none'; 2ª do grupo (data-continues): sem cauda, 'rounded-lg', sem 'rounded-ss-'
public function test_bolha_enviada_pelo_celular_nao_tem_cauda(): void
public function test_nome_do_atendente_fica_dentro_da_bolha_e_o_cliente_nao_tem_nome(): void
// data-testid="author-line" dentro do elemento da bolha OUT (aparece depois de 'data-message-menu' ou dentro de 'message-<id>');
// conversa só com mensagens IN não tem 'author-line'
public function test_separador_de_dia_e_texto_entre_linhas(): void
// day-separator contém duas 'h-px flex-1 bg-line' e não tem 'rounded-full'
public function test_reacao_e_pilula_sem_borda_com_contorno_do_fundo(): void   // 'border-2 border-talk bg-surface', sem 'border-line'
public function test_avisos_sem_caixa_alta_mono(): void
// apagada: data-testid="revoked-notice", 'italic', 'text-ink-2', ícone no-symbol; celular: 'Enviada pelo celular'; nenhum dos dois com 'font-mono'
public function test_conversa_tem_o_fundo_talk(): void   // a página do Inbox contém 'vt-talk-list' junto de 'bg-talk'
// HistoryPageTest: a área rolável da conversa tem 'bg-talk'
```

- [ ] **Passo 2: Rodar e ver falhar**

Rodar: `DB_PORT=5433 php artisan test --filter "ThemeTokensTest|BubbleColorsTest|InboxTranscriptTest|TranscriptTimelineTest|HistoryPageTest"`.
Esperado: FAIL.

- [ ] **Passo 3: Implementar**

**Bolha (spec 1):**
- `rounded-lg p-[3px] shadow-[0_1px_0.5px_rgb(0_0_0/0.13)]`.
- Cliente: `[--bubble-bg:var(--color-surface)]`, sem borda e sem a variante escura.
- Equipe e automação: como hoje.
- Celular: tracejada como hoje, sempre `rounded-lg`.
- Primeira bolha do grupo, fora a tracejada: `rounded-ss-none` (cliente) ou `rounded-se-none` (equipe). As seguintes ficam `rounded-lg`.
  Sai o `rounded-ss-sm` / `rounded-se-sm`.

**Cauda (spec 2):** o partial tem
`<svg data-testid="bubble-tail" aria-hidden="true" viewBox="0 0 8 13" class="absolute top-0 h-[13px] w-2 text-(--bubble-bg) {{ $out ? '-end-2 -scale-x-100' : '-start-2' }}"><path d="M8 0H2.6C.9 0 .2 1.4 1.3 2.9L8 12z" fill="currentColor"/></svg>`.
Entra só na primeira bolha do grupo que não é tracejada.

**Respiro:** cada pedaço de texto fica num `<div class="px-1.5 py-[3px]">`. São eles:
- rótulo da automação e aviso do celular;
- aviso de apagada;
- corpo e edição;
- histórico de edição;
- falha, "aguardando" e reenviar;
- hora `below`.

Citação e `media` ficam fora desse bloco. No `media.blade.php`, os ramos `view_once`, `location`, `contact`, expirado, carregando/indisponível
e a caixa `audio-bubble` ganham `px-1.5 py-[3px]`.

**Nome (spec 4):**
- Sai o `<p data-testid="author-line">` de fora da bolha.
- Dentro da bolha, primeiro: `<p data-testid="author-line" class="px-1.5 pt-[3px] text-xs font-semibold text-ink">`.
- Na linha da mensagem, o `mt-1` que vinha de `$row->author` passa a valer para a primeira do grupo (`! $row->continues`).

**Separador de dia (spec 11):** `flex items-center gap-2.5 py-1 text-xs text-ink-2`, com `<span class="h-px flex-1 bg-line"></span>`
antes e depois do rótulo.

**Reação (spec 9):** `rounded-full border-2 border-talk bg-surface px-1.5 py-0.5`, sem a `shadow-sm`.

**Avisos (spec 10):**
- Apagada: `<p data-testid="revoked-notice" class="flex items-center gap-1 text-[13px] text-ink-2 italic">` com `<flux:icon.no-symbol class="size-4" />` e o mesmo texto de hoje.
- Celular: `<flux:icon.device-phone-mobile class="size-3.5" />Enviada pelo celular` em `text-xs text-ink-2`.
- Automação: igual a hoje.

**Fundo:** `bg-talk` nas duas áreas roláveis.

**`DESIGN.md`:** reescreve os bullets Cliente, Enviada pelo celular, Separador de dia e Agrupamento, e a linha de respiro do fim da
seção. Acrescenta a cauda, o nome, a reação, os avisos e o fundo `talk`.

- [ ] **Passo 4: Rodar e ver passar**

Rodar o comando do passo 2 e `DB_PORT=5433 php artisan test --filter "InboxMediaTest|InboxTest|InboxEditRevokeTest|MessageChangesTest|PopoverTest"`. Esperado: PASS.

- [ ] **Passo 5: Commit** — `feat: bolhas cheias com cauda, nome do atendente dentro e dia entre linhas`

---

### Tarefa 4: Hora na linha do texto e citação

**Files:**
- Modify:
  - `resources/views/livewire/inbox/message-time.blade.php`: modo `inline`
  - `resources/views/livewire/inbox/transcript.blade.php`: botão da citação
  - `resources/views/livewire/inbox/quote-preview.blade.php`: parâmetro `$variant`
  - `resources/css/app.css`: token `--color-quote`
  - `DESIGN.md`
- Test: `tests/Unit/ThemeTokensTest.php`, `tests/Feature/Livewire/InboxTranscriptTest.php`, `tests/Feature/Livewire/BubbleColorsTest.php`

**Interfaces:**
- Consumes: o respiro `px-1.5 py-[3px]` da Tarefa 3.
- Produces: `@include('livewire.inbox.quote-preview', ['quote' => …, 'variant' => 'bubble'])`. Sem `variant`, a aparência é a da barra do
  campo (`inbox.blade.php:383`), que não muda.

- [ ] **Passo 1: Escrever os testes que falham**

```php
// ThemeTokensTest: 'quote' entra em TOKENS
public function test_nome_da_citacao_tem_contraste_sobre_a_caixa_da_citacao(): void
// para ground em [surface, bubble-out]: quote sobre mix(#000000, ground, 0.06 no claro | 0.22 no escuro) >= 4.5;
// ink-2 sobre a mesma caixa >= 4.5

// InboxTranscriptTest
public function test_hora_do_texto_fica_na_linha_de_base(): void
// message-time data-time-mode="inline" tem 'float-end ms-2.5 mt-[3px] leading-4' e não tem 'mt-2'
public function test_citacao_na_bolha_tem_barra_e_nome_na_cor_da_citacao_e_ate_duas_linhas(): void
// botão data-quote-target: 'border-s-[3px] border-quote', 'bg-black/6'; nome 'text-quote'; trecho 'line-clamp-2'
public function test_barra_respondendo_a_do_campo_continua_igual(): void
// com reply aberto no composer: o trecho da barra tem 'truncate' e o título 'text-accent-content'
// (reescreve test_trecho_citado_encolhe_e_trunca, se ele olhar a bolha)
```

- [ ] **Passo 2: Rodar e ver falhar**

Rodar: `DB_PORT=5433 php artisan test --filter "ThemeTokensTest|InboxTranscriptTest|BubbleColorsTest"`. Esperado: FAIL.

- [ ] **Passo 3: Implementar**
  - **`message-time`:** no modo `inline`, `float-end ms-2.5 mt-[3px] leading-4 inline-flex text-ink-2`.
  - **Citação (spec 8):** botão `block w-full rounded-md border-s-[3px] border-quote bg-black/6 dark:bg-black/22 ps-2 pe-1.5 py-1 text-start text-xs`,
    colado na moldura, fora do bloco de respiro. Com `variant` `bubble`, o título fica `text-quote` e o trecho `line-clamp-2` no lugar
    do `truncate`.
  - **`app.css`:** `--color-quote`, com os valores das Decisões do plano.
  - **`DESIGN.md`:** frase da hora no fim do texto e bullet "Citação" novo.

- [ ] **Passo 4: Rodar e ver passar.** Mesmo comando. Esperado: PASS.

- [ ] **Passo 5: Commit** — `fix: hora na linha do texto e citação como no WhatsApp`

---

### Tarefa 5: Foto, vídeo, figurinha e arquivo

**Files:**
- Modify:
  - `resources/views/livewire/inbox/media.blade.php`
  - `resources/views/livewire/inbox/transcript.blade.php`: ramo da figurinha sem bolha e `$timeMode` `card`
  - `resources/views/livewire/inbox/message-time.blade.php`: modos `pill` e `card`
  - `DESIGN.md`
- Test: `tests/Feature/Livewire/InboxMediaTest.php`

**Interfaces:**
- Consumes: moldura `p-[3px]`, `--bubble-bg`, cauda e respiro (Tarefa 3).
- Produces: `message-time` aceita os modos `pill` (figurinha sem bolha) e `card` (dentro do cartão de arquivo).

- [ ] **Passo 1: Escrever os testes que falham**

```php
public function test_foto_e_video_ficam_na_moldura_com_cantos_de_6_px_e_a_caixa_reservada_igual(): void
// data-photo-box mantém 'w-72' e 'aspect-ratio: 600 / 800' e passa a 'rounded-md'; <video> mantém 'aspect-[9/16] w-44' e é 'rounded-md'
public function test_figurinha_do_cliente_fica_sem_bolha_com_a_hora_em_pilula_12_px_abaixo(): void
// sem 'rounded-lg p-[3px]' na linha; data-testid="sticker-standalone" com 'gap-3' e 'items-start';
// message-time data-time-mode="pill" com 'px-2 py-0.5' e 'bg-(--bubble-bg)'
public function test_figurinha_da_equipe_sem_nome_fica_a_direita_com_tiques(): void   // 'items-end' e o tique
public function test_figurinha_citando_apagada_ou_do_celular_fica_na_bolha(): void
// três casos (quoted_snapshot, revoked_at, origin FORA_DO_PAINEL) -> sem 'sticker-standalone', com a moldura
public function test_figurinha_da_equipe_no_inicio_do_grupo_fica_na_bolha_com_o_nome(): void
public function test_figurinha_sem_bolha_com_reacao_ancora_a_pilula_embaixo(): void   // data-testid="reactions" dentro de sticker-standalone
public function test_cartao_de_arquivo_sem_borda_com_hora_dentro(): void
// data-document-card sem 'border-line', com 'bg-black/6'; selo 'size-[34px]'; nome 'line-clamp-2';
// message-time data-time-mode="card" dentro do cartão
public function test_pdf_tem_abrir_e_baixar_lado_a_lado_e_outro_tipo_so_baixar(): void
// PDF: data-pdf-open e um <a download> com 'Baixar' fora do diálogo; .docx: só 'Baixar'
```

- [ ] **Passo 2: Rodar e ver falhar**

Rodar: `DB_PORT=5433 php artisan test --filter InboxMediaTest`. Esperado: FAIL.

- [ ] **Passo 3: Implementar**

**Foto e vídeo (spec 5):**
- Caixa da foto e `<video>` passam de `rounded-lg` a `rounded-md`. O resto das classes fica igual.
- A legenda vem no bloco de respiro da Tarefa 3. O overlay do vídeo continua no topo.

**Figurinha sem bolha (spec 6):** vale quando todas as condições abaixo valem.
- `media_mime === 'image/webp'`, com arquivo (`media_ref` ou `media_path`);
- sem `quoted_snapshot` e sem `revoked_at`;
- origem diferente de `FORA_DO_PAINEL` e de `BOT`;
- `$row->author` nulo.

Nesse caso a linha não tem a moldura. Leva:
`<div data-testid="sticker-standalone" class="group relative flex flex-col gap-3 {{ $out ? 'items-end [--bubble-bg:var(--color-bubble-out)]' : 'items-start [--bubble-bg:var(--color-surface)]' }}" data-message-menu…>`
- Dentro dele: a imagem `size-40`, como hoje, e o `message-time` no modo `pill`. O pill é
  `inline-flex rounded-lg px-2 py-0.5 text-xs text-ink-2 bg-(--bubble-bg) shadow-[0_1px_0.5px_rgb(0_0_0/0.13)]`.
- As reações ficam ali mesmo, com o mesmo bloco da Tarefa 3, ancoradas no fundo.
- O menu vira o círculo flutuante (`$menuOverMedia`).

**Arquivo (spec 7):**
- Cartão `rounded-md bg-black/6 dark:bg-black/22`, sem borda.
- Selo `size-[34px]`. Nome `line-clamp-2` em vez de `truncate`.
- Hora no modo `card`, embaixo à direita, dentro do cartão. O `$timeMode` vira `card` para documento sem legenda.
- Embaixo, uma linha de botões, já fora do cartão:
  - PDF: `Abrir` e `<a href download>Baixar</a>` lado a lado (`grid grid-cols-2`);
  - os outros tipos: só `Baixar`.
- Sai o filete `border-t border-line`.

**`DESIGN.md`:** atualiza o bullet "Medida da mídia" (cantos de 6 px na moldura) e o bullet "PDF". Acrescenta os bullets "Figurinha" e
"Arquivo".

- [ ] **Passo 4: Rodar e ver passar**

Rodar: `DB_PORT=5433 php artisan test --filter "InboxMediaTest|InboxTranscriptTest|AmbienteDeTesteSeederTest"`. Esperado: PASS.

- [ ] **Passo 5: Commit** — `feat: mídia na moldura, figurinha solta e cartão de arquivo como no WhatsApp`

---

## Depois das tarefas (controlador)

1. **Revisão do branch inteiro:** `revisor-final`, com opus e medium.
2. **Portão 7:**
   - `vendor/bin/pint --parallel --test --cache-file=.pint.cache`
   - `vendor/bin/phpstan analyse --no-progress`
   - `vendor/bin/phpmd analyze app --format text --ruleset phpmd.xml`
   - `node --test tests/js`
   - `npm run build`
   - a suíte inteira com Redis
3. **Conferência visual:** `conferente-visual`, com sonnet e medium, no `dimetal_local` (cenário `MidiasDaConversa`). Três resoluções,
   claro e escuro, comparando com as maquetes 04 a 08.
   - a hora fica na linha de base;
   - a cauda encosta na bolha, sem emenda;
   - a caixa da mídia não pula;
   - nenhuma emenda do fundo `talk` com o cabeçalho e o campo de digitar;
   - URL longa sem espaço não estoura a bolha com a hora.
