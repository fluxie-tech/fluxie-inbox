# Arestas da inbox (parte 1) — plano

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:subagent-driven-development. Steps use checkbox (`- [ ]`) syntax.

**Goal:** a conversa não pula com mídia carregando, o campo fica pronto para digitar ao abrir a conversa e ao clicar em Responder,
reação do atendente conta como resposta no SLA, o PDF abre por cima do app e a onda do áudio não salta ao carregar.

**Architecture:** medida da imagem gravada junto da cópia local (colunas novas em `messages`) e usada para reservar a caixa na bolha;
caixa fixa quando não há medida. Foco pelo `composerMode`. SLA pelo `recordOutbound` já existente, chamado na confirmação da reação.
Prévia de PDF no mesmo padrão da prévia de foto.

**Tech Stack:** Laravel 13, Livewire 4.4, Alpine CSP, Tailwind, PHPUnit, `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-03-arestas-inbox-design.md`

## Global Constraints

- Caixa da foto: largura 288 px (`w-72`, `max-w-full`), altura até 320 px; com medida, `aspect-ratio: {w} / {h}` inline e `object-cover`;
  sem medida, 288 × 320 com `object-cover`. Figurinha: com medida, proporção dentro de 160 px; sem medida, 160 × 160 com `object-contain`.
  Vídeo: 288 px de largura em 16:9 (`aspect-video`), `object-contain`, fundo escuro.
- Medidas inválidas (zero, negativas, acima de 20000) valem como sem medida.
- Reação conta como resposta só quando: `fromMe`, emoji não vazio, a mensagem alvo é do cliente (`direction` IN) e o ticket não está
  encerrado. Instante: o da reação. Reação do cliente e reação retirada não mudam o ticket.
- Foco ao abrir a conversa: só se o campo existe e `document.activeElement` não é um campo de texto (`input`, `textarea`, `select`,
  `[contenteditable]`) fora do footer do compositor.
- Prévia do PDF: Esc, clique fora ou o X fecham; tem "Baixar"; sem atalho de teclado novo.
- Build CSP do Alpine: nada de expressão nova em atributo que o `AlpineCspSubsetTest` recuse.
- `DESIGN.md` atualizado no mesmo commit que muda o comportamento descrito (bolha de mídia, foco, SLA, prévia).
- Testes: `DB_PORT=5433`; nunca `travel()` com cache.

## Review Focus

- Foto recebida em HD acima de 5 MB (o temporário vai para o disco): a medida ainda sai.
- Arquivo que não é imagem de verdade com mime de imagem: medida nula, sem exceção, cópia continua.
- Reação do celular (eco `fromMe` sem passar pelo painel) também conta; reação a mensagem nossa não conta.
- Abrir a conversa com a busca da Fila focada não rouba o foco; modo leitura e "Assuma o ticket" não focam nada.
- PDF de conversa encerrada (Histórico) também abre a prévia; mídia expirada não mostra o botão.

## Ordem e conferências do controlador

- Task 0 primeiro. Antes da Task 2, `conferente-visual` abre a conversa "Cliente com Mídias" com o cache do navegador desligado e a rede
  em "Fast 4G", lê ~15 bolhas acima do fim e mede o salto (`scrollTop` antes e depois das fotos carregarem). Sem salto, a causa não está
  confirmada na página real: parar e contar ao dono antes de seguir com a Task 2.
- Antes da Task 3: na mesma conversa, abrir `/midia/{id do PDF}` num `iframe` da própria origem (Chrome; Firefox se houver) e ler o
  console. Se o leitor de PDF não abrir no quadro (CSP da resposta), a Task 3 ganha o ajuste do cabeçalho da rota `midia` só para PDF.
- Depois da Task 2: o mesmo roteiro mede salto zero. Depois da Task 4: abrir A e digitar, abrir B e digitar; Responder pelo menu da
  bolha e digitar (o foco não volta ao botão do menu).

---

### Task 0: cenário de conferência com mídias

**Files:**
- Create: `database/seeders/Cenarios/MidiasDaConversa.php` (molde: `AudiosDaConversa`)
- Modify: `database/seeders/AmbienteDeTesteSeeder.php` (chamar o cenário), `tests/Feature/AmbienteDeTesteSeederTest.php` (assert)

- [ ] **Step 1:** teste que falha no `AmbienteDeTesteSeederTest`: existe o contato "Cliente com Mídias" com um ticket em atendimento do
  admin e, nele, ≥ 40 mensagens, entre elas foto em pé (600×800), foto deitada (800×450), foto sem medida, figurinha, PDF e áudio,
  todas com `media_path` existente no disco de mídia.
- [ ] **Step 2:** FAIL. **Step 3:** o cenário gera as fotos com GD em PNG e a figurinha em WEBP 512×512 (`imagewebp`; o Blade chama de
  figurinha toda imagem `image/webp`), um PDF mínimo de 1 página escrito à mão (texto fixo), reaproveita o WAV do `AudiosDaConversa`, e
  intercala ~35 textos para a conversa ser longa. Medidas (`media_width`/`media_height`) ficam nulas aqui; a Task 1 preenche as que
  tiverem. Vídeo fica fora (não há como gerar MP4 sem ferramenta externa).
- [ ] **Step 4:** teste → PASS; `php artisan migrate:fresh --seed --seeder=AmbienteDeTesteSeeder` no `dimetal_local` sem erro.
- [ ] **Step 5:** commit `test: cenário de conferência com fotos, figurinha, PDF e áudio`.

### Task 1: medida da mídia gravada (vinda do WhatsApp)

Decisão do dono (03/12, depois das medições): caixa reservada antes de carregar, com vídeo em 16:9 (deitado) e 9:16 (em pé). A medida
vem do próprio WhatsApp (o proto traz `width`/`height` em `imageMessage`, `videoMessage` e `stickerMessage`), sem ler o arquivo nem EXIF.

**Files:**
- Create: migration `add_media_dimensions_to_messages_table` (`media_width`, `media_height`: `unsignedInteger` nulos)
- Modify: `app/Models/Message.php` (casts/fillable conforme o modelo), o ponto onde a mensagem recebida (e a `fromMe` do celular) vira
  linha com mídia (achar pelo `codegraph_explore`, perto de `IncomingMessage`/`StoreInbound`), `app/Services/Inbox/SendTicketMedia.php`
  (foto enviada pelo painel: `getimagesize` sobre o arquivo enviado; vídeo do painel fica sem medida), `DESIGN.md`
- Test: `tests/Feature/Inbox/MediaDimensionsTest.php`

**Interfaces:**
- Produces: `Message::$media_width`, `Message::$media_height` (`?int`).

- [ ] **Step 1: testes que falham**: payload com `_data.Message.videoMessage.width = 720`, `height = 1280` grava 720 × 1280; `imageMessage`
  1600 × 1200 grava; `stickerMessage` 512 × 512 grava; sem os campos → nulos; valor fora de 1..20000 ou não numérico → nulos; foto PNG
  600 × 800 enviada pelo painel grava 600 × 800; vídeo enviado pelo painel → nulos.
- [ ] **Step 2:** FAIL. **Step 3:** implementar (uma função pequena que lê `width`/`height` do primeiro dos três tipos presente).
- [ ] **Step 4:** testes novos e afetados → PASS; Pint, PHPStan, PHPMD.
- [ ] **Step 5:** commit `feat: guarda a medida da foto, do vídeo e da figurinha`.

### Task 2: bolha de mídia com espaço reservado

**Files:**
- Modify: `resources/views/livewire/inbox/media.blade.php` (foto, figurinha, vídeo), `DESIGN.md`
- Test: o teste que já cobre `media.blade.php` (procurar `data-photo-box`/`Figurinha recebida` em `tests/`)

**Interfaces:** consumes `media_width`/`media_height` da Task 1.

Regras (dono, 03/12): a caixa existe com o tamanho final antes de a mídia carregar.
- Foto com medida: caixa `w-72` com `aspect-ratio: W / H` inline e `max-h-80`; imagem `size-full object-cover` (a alta demais é cortada,
  como hoje). Sem medida: caixa fixa 288 × 320 (`w-72 h-80`) com `object-cover`.
- Figurinha: caixa fixa `size-40` (160 × 160) com `object-contain`, com ou sem medida.
- Vídeo: em pé (altura > largura) → caixa 9:16 (`aspect-[9/16] w-44`); deitado ou sem medida → 16:9 (`aspect-video w-72`); o vídeo
  ocupa a caixa com `object-contain` sobre fundo escuro.

- [ ] **Step 1: testes que falham**: foto 600 × 800 → `aspect-ratio: 600 / 800`; foto sem medida → `h-80`; figurinha → `size-40` e
  `object-contain`; vídeo 720 × 1280 → `aspect-[9/16]`; vídeo 1280 × 720 e sem medida → `aspect-video`.
- [ ] **Step 2:** FAIL. **Step 3:** ajustar o markup, mantendo `loading="lazy"`, a hora em overlay, o `photoPreview` e o link da figurinha.
- [ ] **Step 4:** testes → PASS; `npm run build`; `AlpineCspSubsetTest`.
- [ ] **Step 5:** commit `fix: bolha de mídia reserva o espaço e a conversa não pula ao carregar`.

### Task 3: prévia do PDF na mesma janela

**Files:**
- Modify: `resources/views/livewire/inbox/media.blade.php` (ramo `application/pdf`, ~linha 90), JS da prévia (reusar `photoPreview` se
  servir sem mudar o comportamento da foto; senão um `pdfPreview` irmão no mesmo arquivo), `DESIGN.md`
- Test: Blade (o cartão do PDF abre a prévia com `iframe` apontando para `route('midia', id)` e tem "Baixar" com `download`); node se
  houver JS novo

- [ ] **Step 1:** testes que falham: o HTML da bolha do PDF **não** tem `iframe` (o quadro só existe com a prévia aberta, senão todo PDF
  baixaria ao carregar a conversa); tem o botão que abre a prévia e o link "Baixar" com `download`; o `iframe` aparece dentro de um
  `template` (`x-if`) com o `src` da rota `midia`; mídia expirada não tem o botão.
- [ ] **Step 2:** FAIL. **Step 3:** implementar (o cartão vira botão; a prévia teleportada ao `body` com o
  quadro ocupando a tela com margem, título com o nome do arquivo, X e "Baixar"; aplicar o ajuste de cabeçalho se a conferência do
  controlador pediu). **Step 4:** testes, build, `AlpineCspSubsetTest` → PASS.
- [ ] **Step 5:** commit `feat: PDF abre por cima do app, sem nova aba`.

### Task 4: foco no campo ao abrir a conversa e depois de Responder

**Files:**
- Modify: `resources/js/composer-mode.js` (`init`), `app/Livewire/Inbox/Concerns/ActsOnMessages.php` (`reply` despacha o evento de
  navegador `composer-focus` depois de gravar `replyToId`), `resources/views/livewire/inbox/inbox.blade.php:368` (o ouvinte passa a
  `x-on:composer-focus.window`, que também recebe o evento do seletor de emoji), `DESIGN.md`
- Test: `tests/js/composer-focus.test.mjs`; teste Livewire do `reply` (`assertDispatched('composer-focus')`; mensagem sem id do WhatsApp
  não despacha)

Nota: o footer tem `wire:key="footer-{ticket}-…"`, então trocar de conversa recria o `composerMode` e o `init` roda de novo.

- [ ] **Step 1: testes que falham**: `init` com campo e foco no `body` → foca o campo; `init` com foco num `input` fora do footer → não
  foca; `init` sem campo (modo leitura/assumir) → não lança e não foca; o evento de foco vindo do transcript foca o campo.
- [ ] **Step 2:** FAIL. **Step 3:** implementar (o evento sai do servidor, então chega depois do morph, com a barra "Respondendo a…" já
  desenhada; o seletor de emoji continua devolvendo o foco).
- [ ] **Step 4:** `node --test tests/js`, build, `AlpineCspSubsetTest` → PASS.
- [ ] **Step 5:** commit `fix: campo pronto para digitar ao abrir a conversa e depois de Responder`.

### Task 5: reação do atendente conta como resposta no SLA

**Files:**
- Modify: `app/Services/Inbox/ApplyMessageChange.php` (`reaction`), `app/Models/MessageReaction.php` (comentário da regra), `DESIGN.md`
- Test: `tests/Feature/Inbox/MessageChangesTest.php` (ou um `ReactionSlaTest` novo no mesmo molde)

- [ ] **Step 1: testes que falham**: ticket esperando resposta; evento de reação `fromMe` a mensagem do cliente → `waiting_since` e
  `sla_due_at` nulos, `first_human_reply_at` preenchido, `TicketUpdated` despachado; reação do cliente → nada muda; reação retirada
  (`text` vazio) → nada muda; reação `fromMe` a mensagem nossa → nada muda; ticket encerrado → nada muda; reação com `timestamp` anterior
  ao `waiting_since` (reentrega tardia) → a espera continua; reação sem `timestamp` → a espera continua (o `time()` cairia em `now()`).
- [ ] **Step 2:** FAIL. **Step 3:** chamar `recordOutbound` no instante da reação nas condições das Global Constraints, só com `timestamp`
  válido no evento, e despachar `TicketUpdated` como o `PanelEcho::adopt` (é o que atualiza o selo de SLA na Fila). O `recordOutbound` já
  ignora resposta de antes da espera aberta; o encerramento automático lê mensagens (`LastCountingMessage`), não `last_outbound_at`.
- [ ] **Step 4:** testes de SLA (`tests/Feature/Sla`) e de mudanças de mensagem → PASS; Pint, PHPStan, PHPMD.
- [ ] **Step 5:** commit `feat: reação do atendente conta como resposta no SLA`.

### Task 6: onda do áudio sem salto ao carregar

**Files:**
- Modify: `resources/js/audio-wave.js` (versão curta da onda; barras de espera), `resources/js/audio-memory.js` (guardar/ler a onda por
  mensagem, com teto), `resources/js/audio-player.js` (`init`, `prepare`, `layout`), o Blade do player (transição de altura), `DESIGN.md`
- Test: `tests/js/audio-wave.test.mjs`, `tests/js/audio-memory.test.mjs`

**Interfaces:**
- Produces: em `audio-wave.js`, `export function compact(env, points = 64): number[]` (inteiros 0–99, RMS por trecho, normalizado pelo
  maior) e `export function idleBars(count): number[]` (todas na mesma altura baixa, `0.3`); `bars()` passa a receber a versão curta.
- Produces: em `audio-memory.js`, `rememberWave(store, id, { wave, duration })` e `recallWave(store, id): { wave, duration } | null`
  (a duração também, para o rótulo não pular de `0:00` para o tempo real), com no máximo 300 ondas
  guardadas (a mais antiga sai); valor inválido no storage vale `null`; `store` nulo não lança.

- [ ] **Step 1: testes que falham**: `compact` devolve 64 inteiros 0–99 com o pico em 99; envelope todo zero → 64 zeros; `bars(compact(x), n)`
  é igual chamado duas vezes (mesma entrada, mesma saída); `idleBars(5)` → 5 alturas iguais; `rememberWave`/`recallWave` ida e volta, teto de
  300 (a 301ª tira a mais antiga), JSON quebrado → `null`, `store` nulo → `null` sem lançar.
- [ ] **Step 2:** `node --test tests/js` → FAIL.
- [ ] **Step 3:** no player: `init` lê `recallWave` e, se houver, usa como `envelope` e `duration` desde o início; sem onda, `layout` usa `idleBars`;
  `prepare` guarda `compact(envelope)` com `rememberWave` e desenha a partir dela. O Blade dá às barras `transition: height 150ms` com
  `motion-reduce:transition-none`. `fallbackBars` sai se ficar sem uso.
- [ ] **Step 4:** `node --test tests/js`, `npm run build`, `AlpineCspSubsetTest` → PASS.
- [ ] **Step 5:** commit `fix: onda do áudio aparece certa ao recarregar e sem salto na primeira vez`.

### Task 7: vídeo e foto HD numa bolha só (fica a normal)

**Files:**
- Modify: o ponto de ingestão de mensagem (`app/Services/Inbox/IngestMessage.php` ou onde o evento `message`/`message.any` vira linha;
  achar pelo `codegraph_explore`), `DESIGN.md`
- Test: `tests/Feature/Inbox/HdMediaTest.php` (novo; molde dos testes de ingestão com `WahaEvent` e `HandleWahaEvent`)

Constantes: `associationType` de HD = `5` (vídeo, evento 366 do staging) e `10` (foto, evento 371 do staging); nenhum outro tipo muda
de comportamento.

- [ ] **Step 1: testes que falham** (payload no formato do evento 366: `_data.Message.associatedChildMessage.message.videoMessage` e
  `_data.Message.messageContextInfo.messageAssociation = {associationType: 5, parentMessageKey: {ID}}`): filha HD (5 com `videoMessage`, 10 com `imageMessage`) → nenhuma linha nova
  e nenhum job de mídia, o evento conta como tratado; a mensagem normal antes dela segue gravada como hoje; `associationType` 1 (álbum)
  → grava como hoje; filha `fromMe` (enviada pelo celular, `message.any`) também é ignorada.
- [ ] **Step 2:** FAIL. **Step 3:** implementar (um teste de "é filha HD" antes de gravar, com comentário de uma linha do porquê).
- [ ] **Step 4:** os testes novos e os de ingestão afetados (`codegraph affected`) → PASS; Pint, PHPStan, PHPMD.
- [ ] **Step 5:** commit `fix: vídeo e foto HD ficam numa bolha só, com a versão normal`.
