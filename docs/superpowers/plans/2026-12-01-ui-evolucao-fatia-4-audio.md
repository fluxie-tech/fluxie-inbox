# Evolução da interface, fatia 4: áudio

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** O player de áudio desenha a onda pela média de volume, com barras de largura fixa e progresso contínuo, play mais leve,
e marca o áudio recebido como ouvido e retoma do ponto em que parou, mesmo depois de trocar de conversa.

**Architecture:** A matemática da onda e a memória do áudio viram dois módulos puros em `resources/js` (testados com
`node --test`), consumidos pelo `audio-player.js` (Alpine). A view `audio-player.blade.php` muda o play, a onda e a linha da
duração; `media.blade.php` passa o id da mensagem e se ela veio do cliente.

**Tech Stack:** Alpine (build CSP do Livewire 4.4), Web Audio API (`decodeAudioData`), `localStorage`, Tailwind 4, PHPUnit 12,
`node --test`.

**Spec:** `docs/superpowers/specs/2026-11-30-ui-evolucao-design.md` (seção "Fatia 4: áudio"). Referência visual aprovada: artefato de
evolução `https://claude.ai/artifact/2EWoFnnEmTJiqC4uFBgBhL` (seção "Áudio").

## Global Constraints

- Branch `feat/ui-evolucao`; commits em português com prefixo e a linha `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Nenhum menor fica para trás: todo achado de revisão, inclusive Minor, é corrigido na própria tarefa, com RED antes.
- Correção ou teste que muda o que o `DESIGN.md` descreve atualiza o `DESIGN.md` no mesmo commit; linhas de até ~130 caracteres.
- Nada abaixo de 12 px; alvo de clique ≥ 24 px; claro e escuro só com tokens de `resources/css/app.css`.
- Alpine em build CSP: lógica em `resources/js`, nunca expressão complexa em atributo (`tests/Unit/AlpineCspSubsetTest.php`).
- Sem biblioteca nova de áudio (não-objetivo da spec).
- Mantém (anti-objetivo da spec): um áudio por vez, carregar só quando aparece, velocidade 1×/1,5×/2×, slider acessível, hora e
  tiques fora do `wire:ignore`.
- Postgres de teste na porta 5433 (`DB_PORT=5433`); uma rodada de testes por vez.
- Blade lido pelas ferramentas vem condensado: recuperar o original com `caveman_retrieve` e o handle `ccr_...` antes de editar.
- Testes do player (`AudioPlayerLayoutTest`, `InboxMediaTest`, `ViewConventionsTest`, `ThemeTokensTest`) ajustados, nunca apagados.

## Review Focus

1. `localStorage` bloqueado (modo privado) ou com lixo no valor: o player toca como hoje, sem erro no console (Tarefa 2).
2. Áudio de duração desconhecida (`Infinity`/`NaN`, comum em ogg sem metadado) com posição guardada: não salta para posição
   inválida e não grava `NaN` (Tarefas 2 e 3).
3. Largura da onda muda (painel de detalhes abre e fecha, 720p ↔ 2K): a quantidade de barras é refeita sem perder o progresso
   e sem refazer o download (Tarefa 3).
4. Arquivo grande (> 3 MB) ou que falha ao decodificar: a onda do fallback usa a mesma geometria (3 px + 2 px) (Tarefas 1 e 3).
5. Áudio enviado pela equipe nunca ganha o ícone de ouvido nem "continua em" (Tarefa 3).

---

### Task 1: Matemática da onda

**Files:**
- Create: `resources/js/audio-wave.js`
- Test: `tests/js/audio-wave.test.mjs`

**Interfaces:**
- Produces:
  - `BAR_WIDTH = 3`, `BAR_GAP = 2`, `MIN_BAR = 0.12`, `ENVELOPE_POINTS = 512`.
  - `envelope(samples: Float32Array|number[], points = ENVELOPE_POINTS): number[]` — RMS de cada trecho (`sqrt(média dos
    quadrados)`), `points` valores (menos, se houver menos amostras), sem normalizar.
  - `barCount(width: number): number` — `max(1, floor((width + BAR_GAP) / (BAR_WIDTH + BAR_GAP)))`; largura inválida ou ≤ 0 → 1.
  - `bars(env: number[], count: number): number[]` — reagrupa o envelope em `count` barras (RMS do grupo), normaliza pelo maior,
    mínimo `MIN_BAR`; envelope vazio ou todo zero → `count` barras de `MIN_BAR`.
  - `fallbackBars(count: number): number[]` — o desenho fixo de hoje (`0.3 + 0.2 * |sin(i * 1.7)|`) com `count` barras.
  - `fill(index: number, count: number, progress: number): number` — quanto da barra `index` está tocado, 0..1 (1 inteira,
    0 nada, fração na barra em andamento); `progress` fora de 0..1 é limitado.

- [ ] **Step 1: Testes que falham:** `envelope` de `[1,-1,1,-1]` com 2 pontos → `[1, 1]`; 400 amostras constantes `0.3` em 4 pontos →
  quatro `0.3` (tolerância 1e-9); 99 amostras `0.3` e um estalo `1` num ponto só → ≈ `0.3148` (tolerância 1e-4; RMS, não o pico `1`); `barCount(0)` → 1,
  `barCount(4)` → 1, `barCount(8)` → 2, `barCount(238)` → 48, `barCount(NaN)` → 1; `bars` com envelope `[0.1, 0.2, 0.4]` e
  `count = 3` → `[0.25, 0.5, 1]`; `bars([], 5)` → cinco `0.12`; `bars([0,0], 2)` → dois `0.12`; um valor abaixo de 0.12 sobe para 0.12;
  `fallbackBars(4).length === 4`; `fill(0, 4, 0.5) === 1`, `fill(3, 4, 0.5) === 0`, `fill(2, 4, 0.625) === 0.5`,
  `fill(0, 4, -1) === 0`, `fill(3, 4, 2) === 1`.
- [ ] **Step 2: Rodar e ver falhar:** `node --test tests/js/audio-wave.test.mjs`.
- [ ] **Step 3: Implementar** `resources/js/audio-wave.js` (funções puras, sem DOM).
- [ ] **Step 4: Rodar e ver passar:** `node --test tests/js`.
- [ ] **Step 5: Commit** — `feat: matemática da onda do áudio pela média de volume`

---

### Task 2: Memória do áudio (ouvido e posição)

**Files:**
- Create: `resources/js/audio-memory.js`
- Test: `tests/js/audio-memory.test.mjs`

**Interfaces:**
- Produces (todas recebem o `storage` como parâmetro, para o teste; o player passa `window.localStorage` dentro de `try`):
  - `KEY_PREFIX = 'fluxie-audio:'`; a chave é `fluxie-audio:<id da mensagem>`; o valor é JSON `{ heard: boolean, at: number }`.
  - `recall(storage, id): { heard: boolean, at: number }` — `{ heard: false, at: 0 }` se não houver, se o JSON for inválido, se o
    `storage` lançar ou for nulo, ou se `at` não for número finito ≥ 0.
  - `remember(storage, id, at: number): void` — guarda a posição (mantém `heard`); `at` inválido, `≤ 1` s ou `storage` que lança:
    não grava nada (e não lança).
  - `heard(storage, id): void` — marca ouvido e zera a posição (`{ heard: true, at: 0 }`); `storage` que lança: não lança.
  - `resumeLabel(at: number): string` — `"continua em m:ss"` (mesmo `formatTime` de hoje) ou `''` quando `at ≤ 1`.

- [ ] **Step 1: Testes que falham** com um `storage` falso (Map) e um que lança em `getItem`/`setItem`: `recall` sem nada → `{heard:false,
  at:0}`; com `'{lixo'` → o padrão; com `{"heard":false,"at":"x"}` → `at: 0`; `remember(s, 7, 12.4)` e `recall(s, 7).at === 12.4`;
  `remember(s, 7, NaN)` e `remember(s, 7, 0.5)` não gravam; `heard(s, 7)` → `{heard:true, at:0}` e um `remember` depois mantém
  `heard: true`; o `storage` que lança nunca propaga erro e `recall` devolve o padrão; `resumeLabel(72) === 'continua em 1:12'`,
  `resumeLabel(1) === ''`.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** `resources/js/audio-memory.js` (puro; o `formatTime` pode sair do `audio-player.js` para cá ou para
  `audio-wave.js` e ser importado pelos dois — uma definição só).
- [ ] **Step 4: Rodar e ver passar:** `node --test tests/js`.
- [ ] **Step 5: Commit** — `feat: memória do áudio ouvido e da posição no navegador`

---

### Task 3: Player novo

**Files:**
- Modify: `resources/js/audio-player.js`, `resources/views/livewire/inbox/audio-player.blade.php`,
  `resources/views/livewire/inbox/media.blade.php` (passa `$message->id` e se é do cliente ao include do player)
- Modify: `DESIGN.md` (player de áudio)
- Test: `tests/Feature/Livewire/AudioPlayerLayoutTest.php`, `tests/Feature/Livewire/InboxMediaTest.php`

**Interfaces:**
- Consumes: `envelope`, `barCount`, `bars`, `fallbackBars`, `fill`, `BAR_WIDTH`, `BAR_GAP` (Tarefa 1); `recall`, `remember`, `heard`,
  `resumeLabel` (Tarefa 2).
- Produces: no elemento do player, `data-message-id="<id>"` e `data-inbound="1"` (só áudio do cliente, `direction` IN).

Comportamento:
- **Onda:** no decode, guarda só o `envelope` (não as amostras); um `ResizeObserver` na onda recalcula `barCount(largura)` e
  `bars(envelope, n)` (ou `fallbackBars(n)` sem envelope) sem novo download. Barras `w-[3px]` com `gap-[2px]`, sem `flex-1`.
- **Progresso contínuo:** cada barra pinta `fill(i, n, progress)`: tocada em `ink`, não tocada em `ink-3` com 55% de opacidade, a em
  andamento com gradiente na fração (`linear-gradient(90deg, var(--color-ink) X%, <não tocada> X%)`), por estilo calculado no JS
  (o CSP permite `style` inline: `style-src 'self' 'unsafe-inline'`).
- **Play:** 36 px (`size-9`), fundo `muted`, contorno `line` (`ring-1 ring-line`), ícone `ink`; o ícone continua 20 px.
- **Ouvido e retomar** (só com `data-inbound="1"`): no `ended`, `heard()` e o ícone de microfone (12–16 px) na linha da duração fica
  na cor `read`; no `pause` com o áudio no meio (não no fim), `remember(id, currentTime)` e a linha da duração mostra
  `resumeLabel(...)`; ao tocar de novo (inclusive depois de trocar de conversa e voltar), começa em `recall(id).at` quando a duração
  é finita e `at < duração`. O microfone fica cinza (`ink-3`) antes de ouvir; com `aria-label` "Áudio ouvido" / "Áudio não ouvido"
  num `sr-only`, sem roubar o foco.
- Sem `localStorage` (lança): o player funciona como hoje (sem ouvido, sem retomar).

- [ ] **Step 1: Testes que falham** (PHP, sobre o HTML renderizado): áudio do cliente tem `data-inbound="1"` e `data-message-id`;
  áudio da equipe não tem `data-inbound`; o play tem `size-9`, `bg-muted`, `ring-line` e não tem `bg-accent`; a onda não tem
  `flex-1` nas barras e tem `gap-[2px]`; o ícone de microfone existe só no áudio do cliente; os testes de layout atuais (play e onda
  na mesma linha, duração na linha de baixo, velocidade depois da onda) continuam passando; o `ViewConventionsTest` e o
  `AlpineCspSubsetTest` passam.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** JS, Blade e `DESIGN.md`.
- [ ] **Step 4: Rodar e ver passar**, mais `node --test tests/js`, `npm run build` e os afetados.
- [ ] **Step 5: Commit** — `feat: player de áudio com onda pela média, progresso contínuo, ouvido e retomada`

---

### Task 4: Cenário de áudio para a conferência

Acrescentada pela controladora em 01/12 (revisão do advisor): o seed não tem nenhum áudio, então a conferência visual não teria
como tocar o player.

**Files:**
- Create: `database/seeders/Cenarios/AudiosDaConversa.php` (chamado pelo agregador `AmbienteDeTesteSeeder`)
- Test: `tests/Feature/Seeders/AmbienteDeTesteSeederTest.php` (ou onde o teste do agregador estiver; achar com `codegraph_explore`)

**Interfaces:**
- Produces: num ticket aberto do seed, duas mensagens de áudio com arquivo real no disco de mídia (`Message::mediaDisk()`):
  uma do cliente (`direction` IN) e uma da equipe (OUT), `type = 'media'`, `media_mime = 'audio/wav'`, `media_path` gravado,
  `media_size` certo.

O arquivo é gerado pelo próprio cenário (sem binário no repositório): WAV PCM 16 bits, mono, 8 kHz, ~6 s, com trechos de "fala"
(senoides com envelope) e um estalo curto de amplitude máxima perto dos 4 s — o mesmo caso do artefato aprovado, em que a onda pelo
pico achata o resto e a onda pela média não. Idempotente como os outros cenários.

- [ ] **Step 1: Teste que falha:** depois do seed, existem as duas mensagens de áudio, o arquivo do cliente existe no disco de mídia,
  começa com `RIFF`/`WAVE`, tem tamanho igual a `media_size` e mais de 40 KB.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** o cenário e chamá-lo no agregador.
- [ ] **Step 4: Rodar e ver passar.**
- [ ] **Step 5: Commit** — `test: cenário de áudios recebido e enviado para a conferência visual`

---

## Fim da fatia

Portão 7 (Pint, Larastan, PHPMD, `node --test tests/js`, `npm run build`, suíte com Redis) e conferência do `conferente-visual` em
1280×720, 1920×1080 e 2560×1440, claro e escuro: onda com barras fixas, progresso parcial, play leve, ouvido depois de ouvir até o
fim, "continua em" depois de pausar no meio, retomada ao trocar de conversa e voltar, só um áudio por vez, console sem erro.
