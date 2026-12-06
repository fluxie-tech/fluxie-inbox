# Navegador leve, 2ª leva, parte 2: bolha leve — Plano de implementação

> **Para agentes:** SUB-SKILL OBRIGATÓRIA: `superpowers:subagent-driven-development` (recomendada) ou `superpowers:executing-plans`,
> tarefa por tarefa. Os passos usam caixas (`- [ ]`) para o acompanhamento.

**Objetivo:** cortar o HTML e os elementos de cada bolha da conversa (meta: o ticket longo do seed, com 50 bolhas, de cerca de 320 KB
para **≤ 140 KB**, e os elementos caindo **pelo menos 29%**) sem mudar o que o atendente vê nem perder teclado, toque e tempo real.

**Arquitetura:**
- A bolha e a linha passam a usar classes nomeadas no CSS, e a cauda vira pseudo-elemento.
- Saem o chevron e a carinha de cada bolha. A conversa ganha um par de botões flutuantes para o mouse, e cada bolha fica com um único
  `<button>` nativo mínimo para teclado, leitor de tela e toque.
- Os `flux:button` da bolha viram botões próprios.
- Os pontos de risco de morph ganham `wire:key`. Por último, em commit próprio, os marcadores de morph saem do app todo
  (`inject_morph_markers => false`).
- O `content-visibility` nas linhas só entra se o trace da Tarefa 1 mandar.

**Stack:** Laravel 13, Livewire 4.4.10, Flux 2, Alpine (build CSP), Tailwind 4, PHPUnit, `node --test`, Postgres 18 e Redis 8 nos
testes.

**Spec:** `docs/superpowers/specs/2026-12-06-navegador-leve-2-design.md` (seção "Parte 2: bolha leve", "Como medir" e os
anti-objetivos).

**Branch:** `perf/navegador-leve-2-bolha`, saindo da `main` depois do merge da parte 1b (#198).
Ledger: `.superpowers/sdd/2026-12-06-navegador-leve-2-parte-2-bolha/progress.md`.

## O que esta parte herda das partes 1a e 1b

Ancorar sempre por símbolo ou por conteúdo. Os números de linha deste plano são da `main` em 06/12 e vão mudar.

- **1a, Tarefa 2:**
  - `conversationContextMenu.closeAll()` em `resources/js/conversation-context-menu.js` ganha o guarda
    `if (!this.open && !this.actionsOpen && !this.barOpen) return;`.
  - A raiz de `transcript.blade.php` passa a ter `x-on:scroll.window.capture.passive="closeAll()"`.
  - A Tarefa 3 deste plano amplia esse guarda para os flutuantes. Sem isso, a rolagem nunca os esconde.
- **1a, B1:** o `<span wire:key="ticket-channel-{{ $ticketId }}" x-data="ticketChannel(...)">` na raiz de `transcript.blade.php`,
  antes da raiz do menu. Esta parte não mexe nele.
- **1a, item 1:** `wire:key` em `<livewire:inbox.new-conversation>` (chave `new-conversation`), em `settings.holidays` e em
  `settings.auto-close`.
- **1b, Tarefa 1:** o `div data-channel-poll wire:key="channel-poll-{{ $channel->id }}"` condicional em
  `settings/channel-card.blade.php`, que já nasce com chave.
- **1b, Tarefa 6:** a ficha do contato em `contacts/contact-card.blade.php` (raiz e cadeia `@if/@elseif/@else`), com os corpos em
  `contact-card-compact.blade.php` e `contact-card-full.blade.php`. A Tarefa 6 deste plano põe as chaves na cadeia que sobrou na
  raiz.
- **1b, Tarefa 3:** saem as duas linhas `@source` de `flux-pro` e de `flux/stubs` de `resources/css/app.css`. O CSS novo desta parte
  vai no fim do arquivo e não depende delas.

## Global Constraints

- Livewire nativo, lendo o vendor instalado (v4.4.10). Nada de React nem de renderizador JS paralelo. Os flutuantes são estado do
  componente Alpine `conversationContextMenu`, que já existe.
- Sem atalhos de teclado novos e sem lógica de foco própria. Continua o caminho de hoje: Tab, Menu ou Shift+F10 na bolha
  (`onKeydown`).
- Build CSP do Alpine: só as expressões que o arquivo já usa.
  - `x-show` com propriedade (`floatMenu`).
    (Depois da conferência, 81c529f4: os flutuantes saíram do `x-show`, porque o `x-bind:style` em string apagava o `display:none`;
    a visibilidade mora nos getters `floatMenuStyle`/`floatReactStyle`.)
  - `x-bind` com propriedade ou ternário simples (`floatRound ? '...' : '...'`).
  - Eventos com chamada de método (`track($event)`).
  - Nada de método dentro do atributo.
- Não pode acontecer: perder presença, "digitando", tempo real, rascunho, onda do áudio, reações, citar, editar, apagar, reenviar,
  notas com @menção ou a animação da bolha nova. Também não pode haver bloco trocado de lugar nem estado misturado entre bolhas, e
  nada pode ficar mais lento na máquina rápida.
- O que o atendente vê não muda: cores, cantos, cauda, sombra, folgas e a posição do menu e da reação continuam os do `DESIGN.md`
  (seção "Conversa").
- Implementadores um por vez. Testes no Postgres e no Redis do `CLAUDE.md`. Teste com Redis nunca usa `travel()`.
- Mudança só em Blade ou CSS dá zero no `codegraph affected`, por isso cada tarefa nomeia os testes que roda.
- Correção ou teste que muda o que o `DESIGN.md` descreve atualiza o `DESIGN.md` no mesmo commit.
- Editar com a ferramenta `Edit`. PHP e JS indexados se leem com `codegraph_explore`; Blade, CSS, vendor e docs com `Read`/`Grep`.
- Commits em português com prefixo (`perf:`, `feat:`, `fix:`, `test:`, `docs:`, `refactor:`), terminando com a linha
  `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`, como na parte 1a.
- Production nunca. Staging só no fim da leva, pelo dono.

## Review Focus

1. **Mensagem nova com o mouse parado sobre uma bolha.** Na lista `flex-col-reverse`, as bolhas se deslocam sem evento de rolagem,
   e o flutuante pode ficar fora do lugar até o próximo movimento do mouse. O clique nele age na bolha do `hoverId`, achada pelo id.
   Se a bolha sumiu, ele esconde os flutuantes e não abre nada. Se a bolha se deslocou desde o último posicionamento (`hoverRect`),
   o flutuante estaria sobre outra bolha: o clique só reposiciona, e o segundo abre. Testes node na Tarefa 3.
2. **Teclado e leitor de tela.**
   - Uma parada de Tab por bolha com menu: o botão mínimo.
   - Os flutuantes não são focáveis (`span` com `aria-hidden`).
   - O menu traz as reações, e Esc devolve o foco ao botão mínimo, nunca a um flutuante.
   - Testes PHP e node na Tarefa 3.
3. **Reação chegando pelo tempo real com o foco no botão mínimo.** Sem os marcadores, um bloco novo na bolha (a pastilha de reação)
   deslocaria os irmãos. O botão mínimo é o primeiro filho da bolha e tem chave (`mb-{id}`), então nada se insere antes dele e o foco
   e o `aria-expanded` ficam. A raiz da mídia também tem chave (`media-{id}`). Testes PHP nas Tarefas 3 e 6, e conferência na
   Tarefa 8.
4. **Toque (`hover: none`).** O botão mínimo fica visível, os flutuantes nunca aparecem (CSS), e reagir continua com dois toques:
   botão, depois emoji no menu. Teste de CSS na Tarefa 3 e conferência no celular na Tarefa 8.
5. **Bolha sem menu.** Apagada, Histórico (somente leitura) e quem vê mas não responde ficam sem botão mínimo e sem flutuantes. A
   figurinha solta e a bolha com mídia ou citação levam `data-over-media`, e o flutuante vira o círculo. Testes PHP na Tarefa 3.

---

### Task 0: Pré-voo (controlador, só leitura)

O plano foi escrito antes das partes 1a e 1b existirem. Antes de despachar a Tarefa 1, o controlador confere o branch e corrige o
plano onde ele divergir, no próprio arquivo e sem código.

- [ ] **Passo 1:** confirmar que as partes 1a e 1b estão completas, com os ledgers fechados, e que `perf/navegador-leve-2-limpezas`
  tem os commits delas. Conferir também que a árvore está limpa, fora os arquivos de plano ainda não versionados
  (`git status --porcelain`).
- [ ] **Passo 2:** rodar `codegraph_explore` com
  `conversationContextMenu closeAll closeOthers onClick toggleActions openActions toggleBar outsideActions outsideBar fresh focusBubble placeBar placeMenu MessageView menuOverMedia Transcript render`.
  Conferir:
  - o guarda da 1a no `closeAll`;
  - que `openActions(bubble, point)` ainda lê `bubble.querySelector('[data-menu-button]')`;
  - que `toggleBar(button)` ainda lê `button.dataset.reactButton`;
  - que `MessageView` ainda tem `hasMenu`, `menuOverMedia`, `tail`, `sticker`, `outside`, `canReact` e `resend`.
- [ ] **Passo 3:** conferir por `Grep`/`Read` que os trechos citados existem como descritos.
  - Em `resources/views/livewire/inbox/transcript.blade.php`:
    - a linha `wire:key="message-{{ $message->id }}"` com `group/row`;
    - o `div data-bubble` com o `match (true)` do `--bubble-bg`;
    - o `@include('livewire.inbox.bubble-tail'`;
    - o `data-testid="message-menu-button"`;
    - o `flux:button` com `data-testid="quick-react"`;
    - os dois `Reenviar` e os `flux:button` Cancelar/Salvar da edição.
  - Em `resources/views/livewire/inbox/inbox.blade.php`: os irmãos do `<section data-testid="conversation-column">`.
  - Em `config/livewire.php`: `'inject_morph_markers' => true`.
  - O que este plano supõe da 1b (no pré-voo de 06/12 o arquivo do plano 1b não estava em disco, e nada disto foi conferido):
    `contacts/contact-card-compact.blade.php` e `contact-card-full.blade.php` existem e a cadeia `@if/@elseif/@else` ficou na raiz
    de `contact-card.blade.php`; o `div data-channel-poll` de `settings/channel-card.blade.php` tem
    `wire:key="channel-poll-{{ $channel->id }}"`; as linhas `@source` de `flux-pro` e de `flux/stubs` saíram de
    `resources/css/app.css`. O que divergir se corrige nas Tarefas 2 e 6 antes de despachar.
- [ ] **Passo 4:** conferir que os testes citados existem com estes nomes:
  - `InboxTranscriptTest`:
    - `test_menu_da_bolha_e_um_chevron_sem_linha_propria`
    - `test_bolha_tem_folga_igual_dos_dois_lados`
    - `test_fundo_da_bolha_e_do_botao_vem_da_mesma_variavel`
    - `test_chevron_aparece_no_hover_e_no_foco`
    - `test_chevron_oculto_nao_captura_clique`
    - `test_setinha_sobre_midia_ou_citacao_flutua_sem_degrade`
    - `test_carinha_de_reacao_aparece_com_permissao_e_traz_os_emojis_da_barra`
    - `test_carinha_de_reacao_nao_aparece_sem_id_do_whatsapp_apagada_ou_em_modo_leitura`
    - o bloco da cauda, que usa `data-testid="bubble-tail"`, `rounded-ss-none` e `rounded-se-none`
  - `TranscriptContextMenuTest`:
    - `test_chevron_ignora_o_morph_para_nao_perder_o_aria_expanded_com_mensagem_nova`
    - `test_um_menu_e_uma_barra_para_a_conversa_inteira`
    - `test_chevron_aberto_fica_visivel_mesmo_sem_o_ponteiro_na_bolha`
    - `test_cada_mensagem_custa_pouco_html`
  - `ViewConventionsTest::test_alvos_de_clique_pequenos_tem_ao_menos_24px`
  - `BubbleColorsTest`
  - `InboxMediaTest`, nas asserções de `sticker-standalone`
  - `OutboxResendTest::test_tela_mostra_reenviar_com_confirmacao_so_para_o_que_pode_ter_saido`
  - os testes node `tests/js/conversation-context-menu.test.mjs`, `conversation-menu-state.test.mjs` (`swapRig`) e
    `menu-placement.test.mjs`
- [ ] **Passo 5:** ler no vendor dois pontos e anotar o resultado no ledger.
  - **Morph.** `patchChildren` em `vendor/livewire/livewire/dist/livewire.esm.js` (o ramo `toKey && !fromKey`). Na leitura de
    06/12, um bloco novo **com** chave diante de um irmão **sem** chave faz o morph "patchear" o irmão no bloco, ou seja, troca. A
    Tarefa 6 por isso dá chave também ao irmão com estado.
  - **Precompilador.** `SupportMorphAwareBladeCompilation`: os marcadores são gravados nas views compiladas. Trocar a config não
    recompila o Blade em cache, então a Tarefa 7 roda `php artisan view:clear`. Os testes usam o mesmo
    `storage/framework/views`: não há `VIEW_COMPILED_PATH` no `phpunit.xml`. Confirmar.
- [ ] **Passo 6:** conferir no `public/build` atual (ou depois de um `npm run build`) que as variáveis de tema que o CSS desta parte
  usa cruas existem no CSS gerado: `--color-zinc-400`, `--color-zinc-500`, `--color-zinc-800`, `--shadow-sm`, `--radius-md`,
  `--radius-lg`, `--text-sm`, `--text-sm--line-height`, `--text-xs`, `--duration-base`, `--ease-out`. O Tailwind 4 só emite a
  variável usada. A que faltar vira valor literal no plano.
- [ ] **Passo 7:** conferir a porta do `pg-test` com `docker ps` (o `phpunit.xml` usa 5432) e anotar no ledger.
- [ ] **Passo 8:** anotar no ledger o resultado do pré-voo: o que confere e o que foi ajustado no plano.

Depois do pré-voo, fora dele, porque escreve no git: criar o branch e gravar o plano, para o hook `require-plan.js` não perguntar a
cada edição.

```bash
git switch -c perf/navegador-leve-2-bolha
git add docs/superpowers/plans/2026-12-06-navegador-leve-2-parte-2-bolha.md
git commit -m "docs: plano da parte 2 do navegador leve 2 (bolha leve)

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 1: Trace e linha de base da bolha (controlador com o `conferente-visual`)

Agente: `conferente-visual`, `sonnet`, `medium`, com chrome-devtools. Só lê e mede; não edita.

O ambiente:
- servidor local com o `AmbienteDeTesteSeeder` (`php artisan migrate:fresh --seed --seeder=AmbienteDeTesteSeeder`, banco
  `dimetal_local`, porta 8123);
- conversa longa: contato "Cliente da Conversa Longa", 200 mensagens, das quais a página abre 50;
- sem a suíte rodando ao mesmo tempo.

- [ ] **Passo 1:** abrir a conversa longa e uma curta com CPU 6x, 3 vezes cada. Anotar:
  - a tarefa mais longa;
  - o tempo total;
  - Layout + Pre-Paint + Paint + Layerize/Commit **dentro da tarefa mais longa**, em ms e em % dela;
  - o número de elementos (`document.querySelectorAll('*').length`) e os elementos dentro de `[data-testid="reading-column"]`;
  - os bytes da resposta de `/inbox?ticket=ID` da conversa longa e os **bytes do HTML do elemento raiz do `Transcript`** nessa
    resposta: o `outerHTML` do elemento com o `wire:id` do `Transcript`, sem o atributo `wire:snapshot`.
  - a altura das linhas `message-N` da conversa longa em 1080p (a moda, em px), para o `contain-intrinsic-size` da Tarefa 5.
- [ ] **Passo 2: decisão do item 5.** O `content-visibility` (Tarefa 5) entra **se** Layout + Pre-Paint + Paint + Layerize/Commit
  somar **≥ 25% da tarefa mais longa e ≥ 100 ms** na mediana da conversa longa. Se não, a Tarefa 5 é pulada. Gravar no ledger o
  número e a decisão. O critério numérico é deste plano: a spec só diz "se layout e pintura pesarem".
- [ ] **Passo 3:** gravar a linha de base no ledger. Os critérios da Tarefa 9 comparam contra ela: bytes ≤ 140 KB e elementos −29%
  na conversa longa.

---

### Task 2: Classes nomeadas para a linha e a bolha, cauda em CSS (item 1)

Implementador: `sonnet`, `medium` (Blade, CSS, `DESIGN.md` e quatro arquivos de teste).

**Files:**
- Modify: `resources/css/app.css` (no fim, num `@layer components { ... }`)
- Modify: `resources/views/livewire/inbox/transcript.blade.php` (o `div` da linha `message-{id}` e o `div data-bubble`)
- Delete: `resources/views/livewire/inbox/bubble-tail.blade.php`
- Modify: `DESIGN.md` (seção "Conversa", item **Cauda**)
- Test: `tests/Feature/Livewire/BubbleColorsTest.php`, `tests/Feature/Livewire/InboxTranscriptTest.php`,
  `tests/Feature/Livewire/InboxMediaTest.php`, `tests/Unit/ThemeTokensTest.php`

**Interfaces:**
- Consumes: `MessageView` sem mudança (`out`, `outside`, `sticker`, `tail`, `hasMenu`) e `TimelineRow::continues`.
- Produces (usadas pelas Tarefas 3 a 6):
  - **Linha:** `.msg-row`, com os modificadores `--out`, `--react`, `--cont` e `--first`.
  - **Bolha:** `.bubble`, com os modificadores `--out`, `--bot`, `--outside`, `--sticker`, `--tail` e `--menu`. `--out` é o
    **lado** (cauda, canto reto e alinhamento da figurinha) e vai em toda bolha com `$v->out`; `--bot` e `--outside` só trocam a
    cor e somam-se a ele.
  - **Atributos da bolha:** `data-bubble` continua o **primeiro** atributo (os regex de `InboxMediaTest` dependem disso). A bolha com
    cauda leva `data-tail`. `data-testid="sticker-standalone"` e `data-continues` ficam como estão.
  - **Variável:** `--bubble-bg` definida pelas classes, não mais por utilitário.

O que vira classe:

| Hoje (utilitários) | Classe | CSS |
|---|---|---|
| linha: `group/row flex items-center gap-1 justify-start` | `.msg-row` | `display:flex; align-items:center; gap:.25rem; justify-content:flex-start; margin-top:.5rem` |
| `justify-end` | `.msg-row--out` | `justify-content:flex-end` |
| `mb-3` (reação, fora a figurinha) | `.msg-row--react` | `margin-bottom:.75rem` |
| `mt-0.5` (continua o grupo) | `.msg-row--cont` | `margin-top:.125rem` |
| sem margem (`$loop->first`) | `.msg-row--first` | `margin-top:0` |
| bolha: `group relative max-w-[min(75%,68ch)] text-sm text-ink rounded-lg shadow-[...] p-[3px] bg-(--bubble-bg)` | `.bubble` | `position:relative; max-width:min(75%,68ch); font-size:var(--text-sm); line-height:var(--text-sm--line-height); color:var(--color-ink); border-radius:var(--radius-lg); box-shadow:0 1px .5px rgb(0 0 0/.13); padding:3px; background:var(--bubble-bg); --bubble-bg:var(--color-surface)` |
| `[--bubble-bg:var(--color-bubble-out)]` | `.bubble--out` | `--bubble-bg:var(--color-bubble-out)` |
| `[--bubble-bg:color-mix(in_oklab,var(--color-bot)_15%,var(--color-canvas))]` | `.bubble--bot` | `--bubble-bg:color-mix(in oklab, var(--color-bot) 15%, var(--color-canvas))` |
| `border border-dashed border-ink-3 p-[2px]` + fundo da equipe | `.bubble--outside` | `padding:2px; border:1px dashed var(--color-ink-3); --bubble-bg:var(--color-bubble-out)` |
| figurinha: `flex flex-col gap-3 items-start`, sem fundo | `.bubble--sticker` | `display:flex; flex-direction:column; gap:.75rem; align-items:flex-start; padding:0; background:none; box-shadow:none; border-radius:0` (com `--out`: `align-items:flex-end`) |
| `rounded-ss-none` / `rounded-se-none` + SVG | `.bubble--tail` + `::before` | `border-start-start-radius:0`; com `--out`: `border-start-start-radius:var(--radius-lg); border-start-end-radius:0`. `::before`: `content:""; position:absolute; top:0; inset-inline-start:-8px; width:8px; height:13px; background:var(--bubble-bg); mask:url("data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 8 13'><path d='M8 0H2.6C.9 0 .2 1.4 1.3 2.9L8 12z'/></svg>") no-repeat; mask-size:100% 100%` (o SVG só tem `viewBox`; sem o `mask-size` a máscara não estica aos 8 × 13 px); com `--out`: `inset-inline-start:auto; inset-inline-end:-8px; transform:scaleX(-1)` |
| `[@media(hover:none)]:pe-9` | `.bubble--menu` | `@media (hover:none) { .bubble--menu { padding-inline-end:2.25rem } }` |

Regras de uso:
- Lado e cor são separados. `bubble--out` se e somente se `$v->out`: sem ele, `.bubble--tail.bubble--out` não casa e a cauda do
  bot (direção OUT, com cauda quando abre o grupo) cairia do lado do cliente. A cor segue o `match` de hoje: figurinha →
  `--sticker`; celular → `--outside`; bot → `--bot`; saída → só o `--out`; o resto fica com o padrão.
- Exemplos: bot `bubble bubble--out bubble--bot`; celular `bubble bubble--out bubble--outside`; figurinha da equipe
  `bubble bubble--sticker bubble--out`.
- No CSS, `.bubble--bot` e `.bubble--outside` vêm **depois** de `.bubble--out`: com a mesma especificidade, a ordem é o que faz a cor
  deles vencer o `--bubble-bg` do `--out`.
- `--tail` só quando `$v->tail`. `--menu` só quando `$v->hasMenu && ! $v->sticker`.
- O `@media (hover:none)` fica fora do `@layer`, para valer sobre o padding da bolha.
- O `data:` no `mask` passa na CSP (`img-src 'self' data: blob:` em `SecurityHeaders`).

- [ ] **Passo 1: reescrever os testes para falhar**
  - `BubbleColorsTest`:
    - o helper `bubble()` devolve as classes; as asserções passam a exigir `bubble` e o modificador de cor certo (`bubble--bot`,
      `bubble--outside`, nenhum na equipe e no cliente) e a ausência dos **outros modificadores de cor**. `bubble--out` é lado, não
      cor: exigido em toda bolha de saída (equipe, bot, celular) e ausente na do cliente;
    - um teste novo, `test_cores_da_bolha_vem_das_classes_no_css`, lê `resource_path('css/app.css')` e exige
      `.bubble--out { --bubble-bg: var(--color-bubble-out)`, a `color-mix` do bot e o `--bubble-bg: var(--color-surface)` em
      `.bubble`, e que `strpos` de `.bubble--bot {` e de `.bubble--outside {` seja **maior** que o de `.bubble--out {` (a ordem é
      o que faz a cor vencer).
  - `InboxTranscriptTest` (conferido no pré-voo; os números de linha são da `main` em 06/12):
    - `test_bolha_da_equipe_usa_o_token_e_a_do_cliente_e_cheia_nos_dois_temas` (~62-72): `[--bubble-bg:var(--color-bubble-out)]`
      e `max-w-[min(75%,68ch)]` dão lugar a `bubble--out` e `bubble` (a largura passa ao CSS: o teste de CSS da
      `test_cores_da_bolha_...` também exige `max-width: min(75%, 68ch)` em `.bubble`);
    - `test_primeira_bolha_do_grupo_tem_cauda_e_canto_reto_do_lado_do_autor` (~91-109): `data-testid="bubble-tail"` dá lugar a
      `data-tail`; `rounded-ss-none` e `-start-2` a `bubble--tail` sem `bubble--out`; `rounded-se-none` e `-end-2 -scale-x-100` a
      `bubble--tail bubble--out`; a que continua o grupo fica sem `data-tail` e sem `bubble--tail` (no lugar de `rounded-lg` e
      `rounded-ss-`);
    - um teste novo, `test_bolha_do_bot_que_abre_o_grupo_tem_cauda_do_lado_da_equipe`: bolha `origin=BOT` sozinha tem `data-tail`,
      `bubble--tail`, `bubble--out` e `bubble--bot`;
    - `test_bolha_enviada_pelo_celular_nao_tem_cauda` (~111-125): sem `data-tail` nem `bubble--tail`; `border-dashed`,
      `border-ink-3`, `[--bubble-bg:...]`, `rounded-lg` e `p-[2px]` dão lugar a `bubble--outside` e `bubble--out`, sem
      `bubble--bot`;
    - o teste das folgas entre linhas (~242-261): o `assertStringNotContainsString('mt-0.5!')` fica (passa vazio, mas é barato);
      `mt-2` da linha vira a ausência de `msg-row--cont` e de `msg-row--first`, e `mt-0.5` vira `msg-row--cont`. Os separadores de
      dia continuam com `mt-2` (não mudam);
    - `test_bolha_do_digitando_segue_as_bolhas_novas` (~128-141) fica como está: a bolha do "digitando" é de `inbox.blade.php` e
      mantém os utilitários;
    - um teste novo, `test_linha_e_bolha_sem_utilitarios_de_layout`, exige que a tag da linha `message-{id}` não tenha
      `group/row`, `items-center` nem `justify-` e que a do `data-bubble` não tenha `max-w-[`, `shadow-[`, `p-[3px]` nem
      `bg-(--bubble-bg)`.
  - `InboxMediaTest`:
    - nas asserções da figurinha (~460, ~470, ~516): `gap-3`/`items-start`/`items-end` dão lugar a `bubble--sticker` (+ `bubble--out`
      na da equipe). O XPath de `gap-1` (o bloco interno nome+imagem) não muda;
    - ~459 e ~518 (`assertStringNotContainsString('rounded-lg p-[3px]')`) passariam vazios: trocar pela ausência de `bubble--sticker`
      na bolha comum e de `p-[3px]` em qualquer `data-bubble`;
    - ~484 (`assertStringContainsString('rounded-lg')`, figurinha que volta para a bolha) passa a exigir `class="bubble` sem
      `bubble--sticker`;
    - ~564 (`assertNotContains('mb-3', ...)` da linha da figurinha com reação) passaria vazio: trocar por `msg-row--react`.
  - `ThemeTokensTest`: um caso novo exige no `app.css` o `::before` de `.bubble--tail` com `width: 8px`, `height: 13px` e
    `background: var(--bubble-bg)`.
- [ ] **Passo 2: rodar e ver falhar**
  Run: `php artisan test tests/Feature/Livewire/BubbleColorsTest.php tests/Feature/Livewire/InboxTranscriptTest.php tests/Feature/Livewire/InboxMediaTest.php tests/Unit/ThemeTokensTest.php`
  Expected: FAIL nas asserções novas (classes e `data-tail` ausentes).
- [ ] **Passo 3: implementar.**
  - Escrever o CSS da tabela.
  - Trocar os utilitários da linha e do `data-bubble` por `@class([...])` com as classes acima.
  - Pôr `data-tail` na bolha quando `$v->tail`.
  - Tirar o `@include('livewire.inbox.bubble-tail', ...)` e apagar o partial.
  - O `match` das cores sai do Blade; o comentário dele vai para o CSS.
  - O chevron e a carinha ficam como estão: a Tarefa 3 os troca.
  - No `DESIGN.md`, item **Cauda**: a cauda passa a ser "um pseudo-elemento da bolha (`.bubble--tail::before`), com máscara da
    mesma curva de 8 × 13 px na cor da bolha", e o canto reto passa a ser "`border-start-start-radius`/`border-start-end-radius: 0`".
    O resto do item continua. No item **Figurinha**, o "12 px abaixo (`gap-3`, ...)" passa a citar `.bubble--sticker` (`gap: .75rem`);
    o `rounded-lg` dali é o da pílula da hora e fica.
- [ ] **Passo 4: rodar e ver passar**
  Run: `php artisan test tests/Feature/Livewire tests/Feature/History tests/Feature/Inbox tests/Unit/ThemeTokensTest.php tests/Unit/ViewConventionsTest.php`, depois `npm run build`
  Expected: PASS, e o build sem erro.
- [ ] **Passo 5: commit**

```bash
git add resources/css/app.css resources/views/livewire/inbox/transcript.blade.php resources/views/livewire/inbox/bubble-tail.blade.php DESIGN.md tests/Feature/Livewire/BubbleColorsTest.php tests/Feature/Livewire/InboxTranscriptTest.php tests/Feature/Livewire/InboxMediaTest.php tests/Unit/ThemeTokensTest.php
git commit -m "perf: linha e bolha da conversa com classes nomeadas e cauda em CSS

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 3: Um botão nativo mínimo por bolha e flutuantes por conversa (item 2)

Implementador: `sonnet`, `medium` (Blade, dois arquivos JS, CSS, `DESIGN.md` e testes PHP e node).

**Files:**
- Modify: `resources/views/livewire/inbox/transcript.blade.php`: a raiz do `conversationContextMenu`, o bloco `@if ($anyMenu)`, o
  chevron (`@if ($v->hasMenu)` com o `div.absolute end-1 top-1`) e a carinha (`@if ($v->canReact)` com o `flux:button`).
- Modify: `resources/js/conversation-context-menu.js`
- Modify: `resources/js/menu-placement.js`
- Modify: `resources/css/app.css`
- Modify: `DESIGN.md`, seção "Conversa": um item novo, **Menu e reação da bolha**.
- Test:
  - JS: `tests/js/menu-placement.test.mjs`, `tests/js/conversation-context-menu.test.mjs`,
    `tests/js/conversation-menu-state.test.mjs`
  - PHP: `tests/Feature/Livewire/InboxTranscriptTest.php`, `tests/Feature/Livewire/TranscriptContextMenuTest.php`,
    `tests/Unit/ViewConventionsTest.php`

**Interfaces:**
- Consumes:
  - da Tarefa 2: `.bubble--menu` e `data-bubble`;
  - da 1a: o guarda do `closeAll()`;
  - sem mudança: `messageTarget(dataset)` (`context-menu-helpers.js`), `placeMenu` e `placeBar`.
- Produces:
  - **Botão mínimo:** o **primeiro filho** de cada bolha com menu:
    `<button type="button" wire:key="mb-{{ $message->id }}" wire:ignore.self data-menu-button class="bubble-menu" aria-haspopup="menu" aria-label="Ações da mensagem"></button>`.
    - Não leva `data-testid`.
    - Também não leva `aria-expanded` no HTML. O JS grava `true`/`false` ao abrir e fechar, e o padrão de botão de menu (APG)
      aceita o atributo ausente quando fechado.
    - O ícone vem por CSS (máscara do chevron em `::after`, em `currentColor`).
  - **Bolha sobre mídia:** quando `$v->menuOverMedia`, a bolha com menu leva `data-over-media`.
  - **Flutuantes:** dois por conversa, dentro do `@if ($anyMenu)`, depois da barra de reações:
    - `<span wire:key="float-menu" wire:ignore.self data-float="menu" aria-hidden="true" x-cloak x-show="floatMenu" x-bind:style="floatMenuStyle" x-bind:class="floatRound ? 'float-btn float-btn--round' : 'float-btn'"></span>`
    - `<span wire:key="float-react" wire:ignore.self data-float="react" aria-hidden="true" x-cloak x-show="floatReact" x-bind:style="floatReactStyle" class="float-btn float-btn--react"></span>`
    - São `span` porque o mouse não deve levar foco a um elemento `aria-hidden`.
  - **Raiz:** ganha `x-on:mouseover="track($event)"`, `x-on:focusin="track($event)"` e `x-on:mouseleave="untrack()"`.
  - **`menu-placement.js`:**
    `export function placeFloaters({ bubble, out, round, area, viewportWidth }, size = 24, inset = 4, gap = GAP, margin = MARGIN)`,
    que devolve `{ menu: { top, left, visible }, react: { top, left, visible } }`.
    - `area` é o retângulo da área rolável (`{top, bottom}` ou `null`), como no `placeMenu`. Os flutuantes são `fixed z-40`, e o
      chevron antigo ficava recortado pelo `overflow` da área; sem o corte, o flutuante de uma bolha meio escondida passaria por
      cima do cabeçalho ou do compositor. Por isso cada flutuante tem `visible = area === null || (top >= area.top && top + size <= area.bottom)`.
    - O menu tem a largura do chevron de hoje: **32 px** com degradê (`ps-3` + ícone de 16 px + `pe-1`) e **24 px** redondo
      (`round`, sobre mídia). Fica no canto de cima, do lado do fim, por dentro da bolha: `top = bubble.top + inset`,
      `left = bubble.right - inset - (round ? 24 : 32)`.
    - A reação fica centrada na altura da bolha: `top = bubble.top + (bubble.bottom - bubble.top - size) / 2`.
    - Ela vai do lado de dentro da conversa: `left = out ? bubble.left - gap - size : bubble.right + gap`, preso entre `margin` e
      `viewportWidth - size - margin`.
  - **Estado novo do `conversationContextMenu`:** `hoverId: null`, `hoverRect: null` (o retângulo da bolha usado no último
    posicionamento: `{top, left}`), `floatMenu: false`, `floatReact: false`, `floatRound: false`, `floatMenuStyle: ''` e
    `floatReactStyle: ''`.
  - **Métodos novos e mudados:**
    - `track(event)`:
      - acha a linha (`.msg-row`) e a bolha dela com `[data-message-menu]`;
      - com o mesmo `hoverId`, não faz nada;
      - lê `out = 'out' in bubble.dataset` (`data-out`, que a bolha já tem) e `round = 'overMedia' in bubble.dataset`
        (`data-over-media`);
      - chama `placeFloaters` com `bubble.getBoundingClientRect()`, `area: this.$root.closest('.overflow-y-auto')?.getBoundingClientRect() ?? null`
        e `viewportWidth: window.innerWidth`; grava `hoverRect`; `floatMenu`/`floatReact` só ficam `true` com o `visible` do
        flutuante;
      - com `actionsOpen` ou `barOpen`, não move nada;
      - alvo dentro de `[data-float]` mantém os flutuantes;
      - alvo fora de linha com menu e fora de flutuante esconde;
      - no `focusin` cujo alvo é `[data-menu-button]`, mostra só a reação (`floatMenu = false`), porque o botão mínimo já está
        visível;
      - o estilo do menu leva `--bubble-bg` lido da bolha (`getComputedStyle(bubble).getPropertyValue('--bubble-bg')`, o
        `getComputedStyle` global, sem `window.`, para o harness node trocar), para o degradê;
      - `floatRound` vem de `data-over-media`, e `floatReact` de `data-react`.
    - `untrack()`: esconde, salvo com `actionsOpen` ou `barOpen`.
    - `hideFloaters()`: `floatMenu = floatReact = false` **e `hoverId = hoverRect = null`**. Sem zerar o `hoverId`, depois da
      rolagem, do Esc ou do resize (`closeAll`) o mouse que volta à mesma bolha cai no "mesmo `hoverId`, não faz nada" e os
      flutuantes não voltam.
    - `closeAll()`: o guarda passa a considerar também `floatMenu || floatReact`, e no fim chama `hideFloaters()`.
    - `onClick(event)`:
      - `[data-menu-button]` → `toggleActions(bolha do botão, botão)`;
      - `[data-float="menu"]` → `toggleActions(this.bubbleOf(this.hoverId), flutuante)`;
      - `[data-float="react"]` → `toggleBar(this.bubbleOf(this.hoverId), flutuante)`;
      - com a bolha do `hoverId` sumida, chama `hideFloaters()` e não abre nada;
      - antes de abrir pelo flutuante, compara `top`/`left` de `bubble.getBoundingClientRect()` com o `hoverRect`. Se mudou (mensagem
        nova em `flex-col-reverse` desloca as bolhas sem evento de rolagem, e o flutuante parado fica sobre outra bolha),
        reposiciona os flutuantes na bolha do `hoverId` e não abre nada; o segundo clique abre.
    - `toggleActions(bubble, anchor = bubble.querySelector('[data-menu-button]'))` e
      `openActions(bubble, point, anchor = bubble.querySelector('[data-menu-button]'))`. O `returnTo` vira a **bolha** quando a
      âncora é um flutuante, e `document.activeElement` nos outros casos.
    - `toggleBar(bubble, button)`: o id vem de `bubble.dataset.messageMenu`, não mais de `button.dataset.reactButton`. Sem
      bolha, não faz nada.
    - `outsideActions` e `outsideBar` passam a ignorar `[data-menu-button], [data-float]`.
    - `onKeydown`, `fresh`, `react`, `reply`, `revoke`, `copy`, `noteFrom` e a edição ficam como estão.

CSS desta tarefa (no `@layer components` da Tarefa 2, menos as mídias):
- **`.bubble-menu`:**
  - `position:absolute; inset-inline-end:.25rem; top:.25rem; z-index:1; min-width:1.5rem; min-height:1.5rem;
    border-radius:var(--radius-md); padding-inline:.75rem .25rem; color:var(--color-ink-3);
    background:linear-gradient(to right, transparent, var(--bubble-bg) 40%); opacity:0; pointer-events:none;
    transition:opacity var(--duration-base) var(--ease-out)`;
  - `::after`: `content:""; display:block; width:1rem; height:1rem; background:currentColor;
    mask:url("data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20'><path fill-rule='evenodd' d='M5.22 7.22a.75.75 0 0 1 1.06 0L10 10.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 8.28a.75.75 0 0 1 0-1.06Z'/></svg>") no-repeat; mask-size:100% 100%`
    (o path é o do `<svg>` do chevron de hoje no `transcript.blade.php`, que a Tarefa 3 apaga);
  - `:hover` leva `color:var(--color-ink)`, como o `hover:text-ink` do chevron de hoje;
  - `:focus-visible` e `[aria-expanded="true"]` levam `opacity:1; pointer-events:auto`;
  - `.bubble[data-over-media] > .bubble-menu` fica `border-radius:9999px; background:var(--color-surface); box-shadow:var(--shadow-sm); padding:0`.
- **`.float-btn`:** igual ao `.bubble-menu` visível (`position:fixed; z-index:40; min-width:1.5rem; min-height:1.5rem;
  opacity:1; pointer-events:auto; cursor:pointer; user-select:none`), com o mesmo `::after` e o mesmo `:hover`
  (`color:var(--color-ink)`), e `.float-btn--round` igual ao `data-over-media` (`width:1.5rem; height:1.5rem`).
- **`.float-btn--react`:** `width:1.5rem; height:1.5rem; border-radius:var(--radius-md)`, `color:var(--color-ink-3)` e o `::after`
  com a máscara do `face-smile` na variante `micro` (a do `flux:button size="xs"`; `viewBox='0 0 16 16'`), copiada do `case ('micro')`
  de `vendor/livewire/flux/stubs/resources/views/flux/icon/face-smile.blade.php`:
  `M15 8A7 7 0 1 1 1 8a7 7 0 0 1 14 0ZM6 8c.552 0 1-.672 1-1.5S6.552 5 6 5s-1 .672-1 1.5S5.448 8 6 8Zm5-1.5c0 .828-.448 1.5-1 1.5s-1-.672-1-1.5S9.448 5 10 5s1 .672 1 1.5Zm.005 4.245a.75.75 0 0 0-1.06 0 2.75 2.75 0 0 1-3.89 0 .75.75 0 0 0-1.06 1.06 4.25 4.25 0 0 0 6.01 0 .75.75 0 0 0 0-1.06Z`
  (`fill-rule='evenodd'`); no `:hover`, `color:var(--color-ink)` e `background` `zinc-800/5` no claro e `white/15` no escuro, como o
  `flux:button` subtle de hoje.
- **Movimento reduzido:** `@media (prefers-reduced-motion: reduce)` já zera a transição (regra global).
- **Toque:** `@media (hover: none) { .bubble-menu { opacity:1; pointer-events:auto } [data-float] { display:none !important } }`.

- [ ] **Passo 1: escrever os testes que falham.**
  - `tests/js/menu-placement.test.mjs`:
    - `placeFloaters: bolha do cliente põe a reação à direita, centrada, e o menu no canto de dentro`, com bolha
      `{top:100,bottom:140,left:20,right:300}`, `out:false`, `round:false` e `viewportWidth:1000`. Espera
      `menu {top:104,left:264}` e `react {top:108,left:304}`.
    - `placeFloaters: sobre mídia o menu redondo tem 24 px`: a mesma bolha com `round:true`. Espera `menu.left === 272`.
    - `placeFloaters: bolha da equipe põe a reação à esquerda`, com `left:600,right:900` e `out:true`. Espera
      `react.left === 572`.
    - `placeFloaters: a reação não sai da tela`, com `out:false`, `right:990` e `viewportWidth:1000`. Espera
      `react.left === 1000 - 24 - 8`.
    - Os quatro acima passam `area: null` e esperam `visible: true` nos dois.
    - `placeFloaters: flutuante fora da área rolável fica invisível`: a bolha do primeiro caso com `area: {top:120, bottom:500}`.
      Espera `menu.visible === false` (104 < 120) e `react.visible === false` (108 < 120). Com `area: {top:0, bottom:130}`, espera
      `menu.visible === true` (104 + 24 ≤ 130) e `react.visible === false` (108 + 24 > 130).
  - `tests/js/conversation-context-menu.test.mjs`, no harness `component()` (a bolha falsa ganha `getBoundingClientRect`,
    `closest` e `dataset`; `globalThis.getComputedStyle` devolve `{ getPropertyValue: () => '#fff' }` e é restaurado no fim, como
    o `requestAnimationFrame`; `globalThis.window.innerWidth = 1000`, como o teste que já o define):
    - `track mostra os dois flutuantes na bolha com reação e não recalcula na mesma bolha`: com dois `track` seguidos na mesma
      linha, `getBoundingClientRect` é chamado uma vez.
    - `track sem data-react mostra só o menu; com data-over-media o menu fica redondo`.
    - `track com o menu aberto não move os flutuantes`.
    - `track no foco do botão mínimo mostra só a reação`.
    - `track fora das linhas esconde; sobre um flutuante mantém`.
    - `clique no flutuante do menu abre a bolha do hoverId, pelo id`: o `$root.querySelector` devolve a bolha 7, e
      `target.id === 7`. O `returnTo` é a bolha.
    - `clique no flutuante com a bolha sumida esconde e não abre`: `actionsOpen` continua `false` e `floatMenu === false`.
    - `closeAll com só os flutuantes visíveis os esconde`.
    - `depois do closeAll, track na mesma bolha mostra os flutuantes de novo`: `track` na bolha 7, `closeAll()`, `track` na bolha 7;
      espera `floatMenu === true` e `hoverId === 7`.
    - `clique no flutuante com a bolha deslocada reposiciona e não abre`: `track` na bolha 7; o `getBoundingClientRect` dela passa a
      devolver `top` 40 px abaixo; clique em `[data-float="menu"]`. Espera `actionsOpen === false` e o `floatMenuStyle` com o `top`
      novo; um segundo clique abre (`actionsOpen === true`).
    - `track com a bolha fora da área rolável não mostra o flutuante`: o `$root.closest('.overflow-y-auto')` devolve uma área que
      começa abaixo do topo da bolha; espera `floatMenu === false`.
    - `untrack com a barra aberta mantém os flutuantes`.
  - `tests/js/conversation-menu-state.test.mjs`: o `swapRig` segue com `querySelector` devolvendo o botão. Conferir que os testes
    de troca de bolha passam pela assinatura nova (`openActions(bubble, null)` usa a âncora padrão).
  - `InboxTranscriptTest`:
    - substituir os testes de chevron e carinha listados no pré-voo por:
      - `test_cada_bolha_com_menu_tem_um_so_botao_nativo`: a bolha de texto simples do cliente tem exatamente 1 `<button` na
        linha; em todas as bolhas com menu (texto, citação, foto), exatamente 1 com `data-menu-button` (citação, edição e Reenviar
        têm `<button` próprios). Ele é o primeiro filho do `data-bubble`, com `data-menu-button`, `wire:key="mb-{id}"`,
        `wire:ignore.self`, `aria-haspopup="menu"`, `aria-label="Ações da mensagem"` e `class="bubble-menu"`. A linha não tem
        `data-react-button` nem `data-testid="quick-react"`.
      - `test_bolha_sobre_midia_ou_citacao_marca_data_over_media`: o mesmo cenário de `test_setinha_sobre_midia...`. O texto
        simples fica sem `data-over-media`, e citação e foto levam o atributo.
      - `test_bolha_sem_menu_nao_tem_botao_nem_flutuantes`: apagada, `readonly` (render da view) e quem vê mas não responde
        ficam sem `data-menu-button` e sem `data-float`.
      - `test_carinha_de_reacao_aparece_...` vira `test_flutuante_de_reacao_existe_com_menu_e_traz_os_emojis_da_barra`: com uma
        bolha que pode reagir, 1 `data-float="react"`, a bolha com `data-react`, e `count(ReactToMessage::EMOJIS)`
        `data-testid="quick-react-emoji"` (a contagem dos emojis fica).
      - `test_carinha_de_reacao_nao_aparece_...` vira `test_bolha_sem_reacao_fica_sem_data_react`: a sem `wa_message_id` tem menu
        mas não `data-react`; a apagada não tem menu; no `readonly` não há `data-float`. `data-float="react"` só existe quando
        `$anyMenu`.
    - os testes de CSS que cobrem o que os três testes de chevron cobriam (`test_chevron_aparece_no_hover_e_no_foco`,
      `test_chevron_oculto_nao_captura_clique` e `test_fundo_da_bolha_e_do_botao_vem_da_mesma_variavel`, que saem), lendo
      `resource_path('css/app.css')`:
      - `test_botao_minimo_fica_oculto_e_sem_clique_em_repouso`: `.bubble-menu` com `opacity: 0` e `pointer-events: none`;
      - `test_botao_minimo_aparece_no_foco_do_teclado`: `.bubble-menu:focus-visible` com `opacity: 1` e `pointer-events: auto`;
      - `test_degrade_do_botao_vem_da_cor_da_bolha`: o `background` de `.bubble-menu` com `var(--bubble-bg)`, e o
        `floatMenuStyle` levando `--bubble-bg` (coberto no teste node do `track`).
    - `test_bolha_tem_folga_igual_dos_dois_lados` passa a contar `bubble--menu`, só na bolha com menu.
    - um teste novo, `test_cinquenta_bolhas_de_texto_cabem_no_teto`:
      - 25 mensagens do cliente e 25 do painel do próprio atendente, todas com `wa_message_id` e corpo `"Mensagem de teste {n}"`;
      - `sent_at` uma hora atrás, fora da janela de 15 min de edição, para o bloco de edição não entrar na conta;
      - `strlen(Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html())` abaixo de **170_000**;
      - o comentário diz o medido;
      - **170_000 é estimativa**, não medida: os 5.240 B por bolha de hoje (cerca de 265 KB para 50), menos o chevron e a
        carinha, ainda com os marcadores ligados.
      - Se o medido passar do teto, **parar e chamar o controlador**. O teto não sobe sem ele.
  - `TranscriptContextMenuTest`:
    - `test_chevron_ignora_o_morph_...` passa a procurar `wire:ignore.self` no `<button ... data-menu-button>`;
    - `test_um_menu_e_uma_barra_para_a_conversa_inteira`:
      - exige 3 `data-menu-button` e 0 `data-testid="quick-react"`;
      - exige 1 `data-float="menu"` e 1 `data-float="react"`, ambos `aria-hidden="true"`;
      - exige na raiz `x-on:mouseover="track($event)"`, `x-on:focusin="track($event)"` e `x-on:mouseleave="untrack()"`;
    - `test_chevron_aberto_fica_visivel_...` passa a ler o `app.css` e exigir `.bubble-menu[aria-expanded="true"]` com
      `opacity: 1`.
  - `ViewConventionsTest::test_alvos_de_clique_pequenos_tem_ao_menos_24px`: a asserção do `message-menu-button` no Blade dá lugar a
    uma no `app.css`. `.bubble-menu` e `.float-btn` têm `min-width: 1.5rem` e `min-height: 1.5rem`, e `.float-btn--react` tem
    `width: 1.5rem` e `height: 1.5rem`.
  - Um teste de CSS em `TranscriptContextMenuTest`, `test_toque_mostra_o_botao_minimo_e_esconde_os_flutuantes`: o `app.css` tem o
    bloco `@media (hover: none)` com `.bubble-menu` em `opacity: 1` e `[data-float]` em `display: none !important`.
- [ ] **Passo 2: rodar e ver falhar**
  Run: `node --test tests/js/menu-placement.test.mjs tests/js/conversation-context-menu.test.mjs tests/js/conversation-menu-state.test.mjs`
  e `php artisan test tests/Feature/Livewire/InboxTranscriptTest.php tests/Feature/Livewire/TranscriptContextMenuTest.php tests/Unit/ViewConventionsTest.php`
  Expected: FAIL (`placeFloaters` e `track` não existem; botão mínimo, flutuantes e CSS ausentes; 50 bolhas acima de 170 KB).
- [ ] **Passo 3: implementar** conforme as Interfaces.
  - O chevron (`div.absolute end-1 top-1` e o `button`) e a carinha (`flux:button` da linha) saem.
  - O botão mínimo entra como o primeiro filho do `data-bubble`, só com `$v->hasMenu`.
  - Os flutuantes entram no `@if ($anyMenu)`.
  - `DESIGN.md`, item novo **Menu e reação da bolha**: "Um botão de menu e um de reação por conversa, que seguem o mouse sobre a
    bolha (o menu no canto de cima, do lado do fim, com degradê da cor da bolha ou em círculo sobre mídia e citação; a reação ao
    lado da bolha, do lado de dentro da conversa). Cada bolha com menu tem um único botão nativo, invisível até ganhar foco e sempre
    visível no toque, que abre o menu com as reações; a rolagem esconde os flutuantes, e o flutuante de bolha meio escondida sob o
    cabeçalho ou o campo de resposta não aparece."
- [ ] **Passo 4: rodar e ver passar**
  Run:
  - `node --test tests/js`
  - `php artisan test tests/Feature/Livewire tests/Feature/History tests/Feature/Inbox tests/Unit`
  - `npm run build`

  Expected: PASS. Anotar no ledger o tamanho medido das 50 bolhas.
- [ ] **Passo 5: commit**

```bash
git add resources/views/livewire/inbox/transcript.blade.php resources/js/conversation-context-menu.js resources/js/menu-placement.js resources/css/app.css DESIGN.md tests/js/menu-placement.test.mjs tests/js/conversation-context-menu.test.mjs tests/js/conversation-menu-state.test.mjs tests/Feature/Livewire/InboxTranscriptTest.php tests/Feature/Livewire/TranscriptContextMenuTest.php tests/Unit/ViewConventionsTest.php
git commit -m "perf: um botão nativo por bolha e menu e reação flutuantes por conversa

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 4: Botões próprios no lugar dos `flux:button` da bolha (item 3)

Implementador: `sonnet`, `medium` (Blade, CSS sem o texto completo, `docs/ui-botoes.md` e três arquivos de teste: passa do limite de
1 a 2 arquivos que o `CLAUDE.md` dá ao `haiku`).

**Files:**
- Modify: `resources/views/livewire/inbox/transcript.blade.php`: os dois `Reenviar` (`$v->resend === 'safe'` e `'confirm'`) e os
  `flux:button` Cancelar/Salvar da edição.
- Modify: `resources/css/app.css`
- Modify: `docs/ui-botoes.md` (seção "Regras", bullets **Carregamento** e "`<button>` cru só para gatilho interno")
- Test: `tests/Feature/Inbox/OutboxResendTest.php`, `tests/Feature/Livewire/TranscriptContextMenuTest.php`,
  `tests/Unit/ViewConventionsTest.php`

**Interfaces:**
- Consumes: `Inbox::resend(int $messageId, bool $confirmed = false)` via `$parent.resend(...)`, e `cancelEdit()`/`saveEdit()` do
  `conversationContextMenu`, sem mudança.
- Produces: `.bubble-action` (o xs subtle do Flux) e `.bubble-action--primary` (o xs primary).

Fora desta tarefa: os `flux:button` "Adicionar"/"Conversar" do cartão de contato (`contact.blade.php`) ficam. O tipo é raro e chama
métodos do próprio componente, onde o estado de carregamento do Flux ajuda.

- [ ] **Passo 1: escrever os testes que falham.**
  - `OutboxResendTest::test_tela_mostra_reenviar_com_confirmacao_so_para_o_que_pode_ter_saido` ganha:

```php
$dom = new \DOMDocument;
@$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
$xpath = new \DOMXPath($dom);
$this->assertSame(0, $xpath->query('//*[@data-bubble]//*[@data-flux-button]')->length, 'a bolha não usa flux:button');
$this->assertSame(2, $xpath->query('//*[@data-bubble]//button[@type="button"][contains(concat(" ", @class, " "), " bubble-action ")][normalize-space()="Reenviar"]')->length);
```

    As contagens de `wire:click="$parent.resend(` (2) e de `data-confirm="Esta mensagem pode já ter sido enviada` (1) ficam.
  - `TranscriptContextMenuTest::test_editor_so_na_bolha_editavel_e_ligado_pelo_navegador` ganha a exigência de
    `<button type="button" class="bubble-action" x-on:click="cancelEdit()">Cancelar</button>` e de
    `<button type="button" class="bubble-action bubble-action--primary" x-on:click="saveEdit()">Salvar</button>`, e a de nenhum
    `data-flux-button` no HTML.
  - `ViewConventionsTest::botoesCrusAprovados()`: `livewire/inbox/transcript.blade.php` passa de 11 para **15** (hoje 11; a Tarefa 3
    troca o chevron pelo botão mínimo e mantém 11; esta tarefa soma os dois Reenviar, Cancelar e Salvar), com o comentário
    "botão mínimo da bolha, citação, itens do menu, emojis, Reenviar e edição (peso do HTML por bolha, decisão do dono 06/12)".
    Sem a mudança, `test_botoes_crus_restantes_sao_os_aprovados` quebra.
- [ ] **Passo 2: rodar e ver falhar**
  Run: `php artisan test tests/Feature/Inbox/OutboxResendTest.php tests/Feature/Livewire/TranscriptContextMenuTest.php tests/Unit/ViewConventionsTest.php`
  Expected: FAIL (o `flux:button` ainda renderiza `data-flux-button`; a contagem de `<button` cru é 11, não 15).
- [ ] **Passo 3: implementar.**
  - O Reenviar seguro:
    `<button type="button" class="bubble-action" wire:click="$parent.resend({{ $message->id }}, true)">Reenviar</button>`.
  - O Reenviar com confirmação: igual, mais os três `data-confirm*` de hoje, copiados sem mudança.
  - Cancelar e Salvar: como no teste. O `div` deles (`flex justify-end gap-2 text-xs`) fica.
  - CSS no `@layer components`:
    - `.bubble-action`: `display:inline-flex; align-items:center; height:1.5rem; padding-inline:.5rem;
      border-radius:var(--radius-md); font-size:var(--text-xs); font-weight:500; color:var(--color-zinc-500); cursor:pointer`;
    - `:hover`: `background:rgb(39 39 42/.05); color:var(--color-zinc-800)`;
    - `.dark` e `:hover`: `color:var(--color-zinc-400)`, e no hover `background:rgb(255 255 255/.15); color:#fff`;
    - `--primary`: `background:var(--color-accent); color:var(--color-accent-foreground)`, e no hover
      `background:color-mix(in oklab, var(--color-accent), transparent 10%)`.
  - Sem `wire:loading`. O `flux:button` punha `wire:loading.attr="data-flux-loading"` e `wire:target` com a própria chamada
    `$parent.resend(...)`; não foi conferido se isso chegava a marcar o botão, já que a requisição é do `Inbox`. A proteção contra
    o toque em dobro é a do servidor: `ResendTicketMessage::__invoke` trava por `updated_at`, e dois toques enviam uma vez
    (conferido no pré-voo).
  - `docs/ui-botoes.md`, seção "Regras":
    - no bullet **Carregamento**, acrescentar: "Exceção: o Reenviar e os Cancelar/Salvar da edição na bolha são `<button>` crus
      (`.bubble-action`), pelo peso do HTML por bolha (decisão do dono, 06/12); o Reenviar perde o spinner, e o toque em dobro é
      barrado no servidor pela trava por `updated_at` de `ResendTicketMessage`.";
    - no bullet do "`<button>` cru só para gatilho interno", acrescentar que a bolha da conversa é a outra exceção aprovada (botão
      mínimo do menu, Reenviar e edição), contada em `ViewConventionsTest`.
- [ ] **Passo 4: rodar e ver passar**
  Run: `php artisan test tests/Feature/Inbox/OutboxResendTest.php tests/Feature/Livewire tests/Feature/History tests/Unit/ViewConventionsTest.php`, depois `npm run build`
  Expected: PASS.
- [ ] **Passo 5: commit**

```bash
git add resources/views/livewire/inbox/transcript.blade.php resources/css/app.css docs/ui-botoes.md tests/Feature/Inbox/OutboxResendTest.php tests/Feature/Livewire/TranscriptContextMenuTest.php tests/Unit/ViewConventionsTest.php
git commit -m "perf: Reenviar e edição da bolha com botões próprios no lugar do flux:button

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 5: `content-visibility` nas linhas da conversa (item 5, só se a Tarefa 1 mandar)

Se o ledger da Tarefa 1 diz "não entra", esta tarefa é pulada. A linha do ledger registra o motivo com o número medido; não é
desvio.

Implementador: `sonnet`, `medium`.

**Files:**
- Modify: `resources/css/app.css` (`.msg-row`, `.msg-row--react`)
- Test: `tests/Feature/Livewire/InboxTranscriptTest.php`

**Interfaces:**
- Consumes: `.msg-row` e `.msg-row--react` (Tarefa 2); a pastilha `reactions.blade.php` (`absolute -bottom-3`); a cauda
  `.bubble--tail::before` (`inset-inline-start:-8px`). A cauda fica **fora** da caixa da linha: a bolha do cliente começa na borda
  esquerda da `.msg-row` e a da equipe termina na direita, e a cauda cai 8 px para fora, no `px-4` da área rolável.
- Produces: `.msg-row { content-visibility:auto; contain-intrinsic-size:auto <N>px; padding-inline:.5rem; margin-inline:-.5rem }`.
  - N é a moda da altura das linhas medida pelo `conferente-visual` em 1080p na conversa longa, anotada no ledger da Tarefa 1; a
    fila fez o mesmo com o `.queue-card`.
  - `content-visibility:auto` liga `contain: paint`, que recorta tudo na borda da caixa da linha. O `padding-inline` dá à cauda os
    8 px de que ela precisa dentro da caixa, e o `margin-inline` negativo devolve a largura: a área de conteúdo da linha fica igual
    à de hoje, e o `max-width:min(75%,68ch)` da bolha não muda.
  - Hoje as linhas ficam num pai de bloco (a raiz do `conversationContextMenu` só é `flex` quando vazia), e as margens verticais
    entre irmãos colapsam: depois de uma linha com reação a folga é 12 px (o maior entre o `mb-3` e o `mt-2`/`mt-0.5` da seguinte).
    Com a folga da reação em padding, ela somaria com o `margin-top` da seguinte (12 + 8). Para manter os 12 px:
    `.msg-row--react + * { margin-top: 0 }`, **fora** do `@layer`, para vencer o `mt-2` utilitário do separador de dia e da nota.
  - Vertical: a sombra da bolha (1,5 px abaixo) e o anel de foco da bolha (`outline` 2 px + `offset` 2 px, quando ela recebe foco)
    também passam da caixa da linha e serão recortados. A Tarefa 8 confere; se o corte aparecer, a mesma técnica vale no eixo
    vertical (`padding-block` com `margin-block` negativo igual), com RED antes.

- [ ] **Passo 1: teste que falha.** `test_linhas_da_conversa_nao_desenham_fora_da_tela`, lendo o `app.css`:
  - `.msg-row` com `content-visibility: auto`, `contain-intrinsic-size: auto <N>px`, `padding-inline: .5rem` e
    `margin-inline: -.5rem` (a cauda não é cortada);
  - `.msg-row--react` usa `padding-bottom: .75rem`, e não `margin-bottom`: com `content-visibility`, a pintura fica contida na caixa
    da linha, e a pastilha (`-bottom-3`) precisa caber dentro dela;
  - `.msg-row--react + * { margin-top: 0 }` existe e vem depois do fim do `@layer components` (a folga depois da reação continua
    12 px).
- [ ] **Passo 2:** `php artisan test tests/Feature/Livewire/InboxTranscriptTest.php --filter=test_linhas_da_conversa_nao_desenham_fora_da_tela`.
  Esperado: FAIL.
- [ ] **Passo 3: implementar** o CSS. A margem vertical entre linhas (`margin-top`) fica; só a folga da reação vira padding, com o
  `margin-top: 0` no irmão seguinte.
- [ ] **Passo 4:** `php artisan test tests/Feature/Livewire tests/Unit` e `npm run build`. Esperado: PASS.
- [ ] **Passo 5:** commit `perf: linhas da conversa fora da tela não são desenhadas`, com a linha `Co-Authored-By` do Global
  Constraints.

A conferência da Tarefa 8 cobre três pontos:
- a rolagem até a citação (`data-quote-target`) e o "Ver anteriores" caem na mensagem certa;
- a pastilha e a cauda não são cortadas, nem a sombra e o anel de foco da bolha;
- a folga depois de uma linha com reação continua 12 px;
- a animação da bolha nova continua.

---

### Task 6: `wire:key` nos pontos de risco de morph (antes de desligar os marcadores)

Implementador: `sonnet`, `medium` (varredura das views Livewire, um teste novo).

**Regra** (lida no `patchChildren` do `livewire.esm.js` 4.4.10, sem os marcadores):
- O morph pareia os irmãos por chave (`wire:id`, `wire:key`, `id`) e, sem chave, pela posição.
- Um bloco condicional que aparece ou some **antes** de um irmão com estado, no mesmo pai, desloca esse irmão:
  - o irmão é "patcheado" no bloco;
  - ou é recriado, e perde o Alpine, o valor digitado, o foco ou o áudio.
- Bloco que aparece **depois** do último irmão com estado não desloca nada.
- A correção barata: dar `wire:key` fixo e único na view ao irmão com estado e à raiz do bloco condicional. Com chave dos dois
  lados, o morph acha o par certo.
- "Com estado" quer dizer: `x-data`, campo (`input`, `textarea`, `select`, `flux:input`, `flux:select`, `flux:textarea`,
  `flux:switch`, `x-file-picker`), `wire:model`, `<audio>`/`<video>`, modal, filho `<livewire:...>`, `wire:ignore` e elemento que
  pode ter o foco.
- A chave precisa cair no elemento que, no HTML renderizado, é o filho direto do pai em comum.
  - Componente Flux ou `x-` que não leva o atributo à raiz ganha um invólucro `<div wire:key="..." class="contents">`.
- Os filhos da raiz do `conversationContextMenu` no `Transcript` foram avaliados no pré-voo e ficam como estão:
  - o menu da seleção (`data-selection-menu`) não tem chave, mas é sempre o primeiro filho e nada condicional vem antes dele;
  - `message-actions`, `quick-react-bar` e os flutuantes da Tarefa 3 já têm chave;
  - o estado vazio (`x-empty-state`) e os separadores de dia não têm chave e não têm estado: parear um deles por posição só troca
    o texto. As linhas (`message-{id}`, `note-{id}`) têm chave.
  - O único caso de troca no mesmo pai é o ticket vazio recebendo a primeira mensagem (sai o estado vazio, entram o bloco
    `@if ($anyMenu)` e a linha); a Tarefa 8 o confere.

**Files:**
- Modify: `resources/views/livewire/inbox/inbox.blade.php` (os filhos do `<section data-testid="conversation-column">`)
- Modify: `resources/views/livewire/inbox/partials/header.blade.php` (raiz `<header>`)
- Modify: `resources/views/livewire/inbox/partials/summary.blade.php` (raiz)
- Modify: `resources/views/livewire/inbox/transcript.blade.php`: na bolha, a raiz do bloco de mídia. O botão mínimo já tem
  `mb-{id}`, da Tarefa 3.
- Modify: `resources/views/livewire/contacts/contact-card.blade.php`, `settings/channel-card.blade.php`,
  `history/index.blade.php`, `settings/holidays.blade.php`, `settings/auto-close.blade.php` e as outras views que a varredura
  achar.
- Create: `tests/Feature/Livewire/MorphKeysTest.php`

**Interfaces:**
- Consumes: `panel-transfer` e `panel-close` (já existem nos `<form>` dos partials), `footer-{ticket}-{reply|read}` (composer),
  `message-{id}` e `note-{id}` (linhas), `mb-{id}` (Tarefa 3), `new-conversation` (1a) e `channel-poll-{id}` (1b).
- Produces, com estes nomes fixos:
  - **Filhos do `<section>` da conversa:** `conversation-header` (o `<header>` do partial), `conversation-pending` (aviso
    PENDENTE), `conversation-previous` ("Voltar ao ticket anterior"), `conversation-notice` (`$notice`), `conversation-talk` (o
    `div.vt-talk-list`) e `conversation-summary` (raiz do `summary`).
  - **Bolha:** `media-{{ $message->id }}`, no `div` que envolve o `@include('livewire.inbox.media', ...)`.
  - **Ficha:** os três ramos da cadeia na raiz de `contact-card.blade.php`: `contact-card-compact`, `contact-card-full` e
    `contact-card-form`.
  - **Demais views:** chaves no formato `<view>-<nome>` (por exemplo `history-search`), uma por bloco ou irmão achado. A lista
    completa vai ao ledger, com `arquivo`, o bloco condicional e o irmão com estado.

- [ ] **Passo 1: varredura** (só leitura).
  - Aplicar a regra a todas as views de `resources/views/livewire/**` e `resources/views/pages/**` que renderizam dentro de
    componente Livewire, e aos componentes `x-` e partials que elas incluem.
  - Começar pelos arquivos da spec: `contact-card`, `channel-card`, `history/index` (o `@if ($filteredContact)` antes do campo de
    busca com `wire:model.live`; o `@if ($agents !== null)` entre os `flux:select`), `holidays` (os `@error` e `@if` entre os campos
    e o `x-file-picker`) e `auto-close` (os `@error` entre os grupos de campos).
  - Gravar a lista no ledger antes de escrever o teste.
- [ ] **Passo 2: escrever os testes que falham** em `MorphKeysTest`:
  - `test_filhos_da_conversa_tem_chave`:
    - **Cenário 1:** ticket PENDENTE visível ao atendente, `->call('select', $id)->call('openPanel', 'transfer')`.
    - **Cenário 2:** abrir um ticket EM_ATENDIMENTO e depois `select` de um ENCERRADO, que deixa o `$previous`, mais
      `->set('notice', 'Aviso')`.
    - **Cenário 3:** sem ticket.
    - Em cada um, todo filho elemento de `//section[@data-testid="conversation-column"]` tem chave, e as chaves batem com a lista
      de Produces. No `DOMXPath`, `@wire:key` dá erro de prefixo de namespace; usar o formato do repositório
      (`SystemLogPageTest`, `AuditPageTest`): `//section[@data-testid="conversation-column"]/*[not(@*[name()="wire:key"]) and not(@*[name()="wire:id"])]`
      com `->length === 0`.
  - `test_midia_da_bolha_tem_chave`: uma foto do cliente com `wa_message_id`. O `data-bubble` tem como primeiro filho o botão
    `mb-{id}`, e o bloco da mídia tem `wire:key="media-{id}"`.
  - `test_ramos_da_ficha_tem_chave`: o `ContactCard` compacto, o completo e em edição. Cada ramo traz a sua chave.
  - Um teste por view da varredura, `test_<view>_tem_chave_nos_irmaos_com_estado`. Ele renderiza o componente
    (`Livewire::test(...)`) no estado que mostra o bloco condicional e exige cada chave da lista, no filho direto do pai em comum
    (XPath `//*[@*[name()="wire:key"]="<chave>"]/..` igual ao pai esperado; nunca `@wire:key`, que o `DOMXPath` recusa).
- [ ] **Passo 3: rodar e ver falhar**
  Run: `php artisan test tests/Feature/Livewire/MorphKeysTest.php`
  Expected: FAIL (as chaves ainda não existem).
- [ ] **Passo 4: implementar:** só `wire:key`, ou o invólucro `contents` onde a regra pede. Nenhuma outra mudança de markup.
- [ ] **Passo 5: rodar e ver passar**
  Run: `php artisan test tests/Feature/Livewire tests/Feature/History tests/Feature/Inbox tests/Feature/Contacts tests/Feature/Settings`
  Expected: PASS. Se a pasta `tests/Feature/Settings` não existir, rodar as pastas dos testes das views tocadas, conferindo com
  `codegraph_explore` pelo nome do componente.
- [ ] **Passo 6: commit**

```bash
git add resources/views tests/Feature/Livewire/MorphKeysTest.php
git commit -m "fix: chaves de morph nos blocos condicionais e nos irmãos com estado

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 7: Marcadores de morph desligados no app todo (item 4, commit próprio)

> **Desvio (06/12, decisão registrada no ledger):** a Tarefa 7 ficou fora desta parte. A revisão da Tarefa 6 leu no vendor que,
> sem os marcadores, um bloco que entra antes de irmãos com chave os desanexa e reanexa (rolagem, áudio, cursor do rascunho), e
> listou telas que pedem invólucros permanentes, não só chaves. Fica para uma fatia própria. As Tarefas 8 e 9 rodam com os
> marcadores ligados.

Implementador: `sonnet`, `medium`. A config é uma linha, mas o passo 4 roda a suíte inteira e corrige os testes que quebrarem, o
que é aberto; o `CLAUDE.md` só dá `haiku` a tarefa com o código completo no plano.

Este commit é o único que desliga os marcadores. Ele pode ser revertido sozinho (`git revert`), e o teste do teto reverte junto,
voltando ao da Tarefa 3. Depois do revert, rodar `php artisan view:clear` e `php artisan config:clear` (e reiniciar o servidor
local): o Blade compilado em cache continua sem os marcadores até ser recompilado.

**Files:**
- Modify: `config/livewire.php` (`'inject_morph_markers' => true` → `false`, com o comentário do porquê)
- Test: `tests/Feature/Livewire/TranscriptContextMenuTest.php`, `tests/Feature/Livewire/InboxTranscriptTest.php`

**Interfaces:**
- Consumes: as chaves das Tarefas 3 e 6.
- Produces: HTML dos componentes Livewire sem `<!--[if BLOCK]><![endif]-->` nem `<!--[if ENDBLOCK]><![endif]-->`.
  `smart_wire_keys` continua `true`.

- [ ] **Passo 1: escrever os testes que falham.**
  - `TranscriptContextMenuTest::test_conversa_sai_sem_marcadores_de_morph`:
    - monta `Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html()` com 3 mensagens, uma delas com
      reação;
    - monta também `Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id)->html()`;
    - exige que nenhum dos dois contenha `[if BLOCK]` nem `[if ENDBLOCK]`.
    - Os marcadores só saem em render de componente Livewire; o `view(...)->render()` direto nunca os teve.
  - `InboxTranscriptTest::test_cinquenta_bolhas_de_texto_cabem_no_teto`: o teto cai de 170_000 para **120_000**. O comentário diz
    o medido na Tarefa 3, a estimativa sem marcadores (cerca de 115 KB) e a data. **120_000 também é estimativa.**
- [ ] **Passo 2: rodar e ver falhar**
  Run: `php artisan test tests/Feature/Livewire/TranscriptContextMenuTest.php --filter=test_conversa_sai_sem_marcadores_de_morph` e `php artisan test tests/Feature/Livewire/InboxTranscriptTest.php --filter=test_cinquenta_bolhas_de_texto_cabem_no_teto`
  Expected: FAIL (os marcadores estão no HTML; acima de 120 KB).
- [ ] **Passo 3: implementar.**
  - `config/livewire.php`: `'inject_morph_markers' => false`.
  - Acima da linha, um comentário: "Desligado para pesar menos por bolha (navegador leve 2). Sem os marcadores, o morph pareia por
    `wire:key`; bloco condicional antes de irmão com estado precisa de chave."
  - Depois: `php artisan view:clear` e `php artisan config:clear`. O precompilador grava os marcadores no Blade compilado, e sem
    limpar o teste ainda vê o HTML antigo.
- [ ] **Passo 4: rodar e ver passar**
  Run: os dois filtros do passo 2, depois a suíte inteira (`php artisan test --parallel`, porque a mudança vale para todo componente
  Livewire), e `npm run build`.
  Expected: PASS.
  - Se o medido passar de 120_000, **parar e chamar o controlador**. O teto não sobe sem ele.
  - Se outro teste quebrar por HTML (regex que contava com o comentário), corrigir o teste, nunca a config.
- [ ] **Passo 5: commit:** só a config e testes. Entram os testes acima e os que o passo 4 precisou corrigir; nenhum arquivo de
  `app/` nem de `resources/`.

```bash
git add config/livewire.php tests/Feature/Livewire/TranscriptContextMenuTest.php tests/Feature/Livewire/InboxTranscriptTest.php <testes corrigidos no passo 4>
git commit -m "perf: marcadores de morph do Livewire desligados no app todo

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 8: Conferência de morph e visual (controlador com o `conferente-visual`)

Agente: `conferente-visual`, `sonnet`, `medium`, Claude in Chrome e chrome-devtools. Ambiente:
- servidor local com o `AmbienteDeTesteSeeder`;
- **antes**, `php artisan view:clear && php artisan config:clear` e o servidor reiniciado;
- Reverb e a fila no ar, para os eventos de tempo real;
- sem a suíte rodando.

O agente só lê. Correção que ele achar volta como tarefa nova, com RED.

- [ ] **Passo 1: conferência de morph em todas as telas Livewire da spec.** A tela inteira não pode trocar bloco de lugar nem
  misturar estado. Em cada uma, disparar as atualizações que mostram ou escondem blocos, e conferir que o que tinha estado ficou
  igual: o texto digitado, o foco, o Alpine aberto e o áudio tocando.
  - **Fila:**
    - mensagem nova de outro ticket;
    - trocar de aba;
    - filtro de etiqueta;
    - ticket assumido por outro.
  - **Conversa:**
    - mensagem nova do cliente, com o mouse parado numa bolha e com o foco no botão mínimo;
    - ticket sem mensagens recebendo a primeira (o estado vazio sem chave sai e o bloco `@if ($anyMenu)`, com chave, entra no
      mesmo pai: o menu e a barra têm de abrir na primeira bolha);
    - reação chegando com o menu aberto e com um áudio tocando;
    - editar, apagar, Reenviar, citar e nota com @menção;
    - abrir e fechar Transferir e Encerrar com texto digitado no compositor;
    - aviso PENDENTE;
    - "Voltar ao ticket anterior";
    - um `$notice`;
    - "Ver anteriores".
  - **Ficha:** editar e cancelar, nos modos compacto e completo.
  - **Faixa e sino:** o canal cai e volta; um alerta novo com o sino aberto.
  - **Contatos:** busca digitando; abrir a gaveta.
  - **Histórico:** filtro de contato aparecendo com o foco na busca; filtros do popover; abrir um ticket.
  - **Configurações:**
    - Canais: o cartão sai de `WORKING` e volta;
    - feriados: o `@error` aparece entre campos digitados; prévia de importação;
    - encerramento automático: o `@error` entre os grupos;
    - setores, etiquetas, respostas rápidas e usuários.
  - **Automação:** criar de modelo; abrir e fechar um fluxo.
  - **Relatórios:** trocar o período.
- [ ] **Passo 2: o portão.**
  - **Se aparecer bloco trocado:**
    - Se dar chave resolve, vira tarefa nova (RED em `MorphKeysTest`, a chave, GREEN) e a conferência se repete na tela.
    - Se dar chave não resolve, **a execução PARA e chama o dono** (decisão dele). O controlador não implementa sozinho a
      alternativa (religar os marcadores e agrupar `hasTop`/`hasBottom` no `MessageView`). Ela só é descrita ao dono, com o que foi
      visto, e o commit da Tarefa 7 fica pronto para `git revert` (seguido de `php artisan view:clear` e
      `php artisan config:clear`, senão o Blade compilado segue sem os marcadores).
- [ ] **Passo 3: conferência visual da bolha** em 720p, 1080p e 2K, e no celular 390x844 e 360x800, nos temas claro e escuro.
  - **Mouse:**
    - os flutuantes aparecem na bolha sob o mouse, na posição do chevron e da carinha de antes;
    - passar da bolha ao flutuante de reação não o esconde;
    - rolar esconde. Depois, com o mouse parado na mesma bolha, anotar quando os flutuantes voltam: o `mouseover` não dispara de
      novo enquanto o ponteiro fica no mesmo elemento, e o reset do `hoverId` só age no próximo movimento sobre outro elemento.
      Se não voltarem com um movimento pequeno dentro da bolha, vira tarefa nova (ouvir `mousemove` só na linha com o `hoverId`
      nulo, por exemplo), com RED;
    - bolha meio escondida sob o cabeçalho ou o campo de resposta: o flutuante não aparece por cima deles;
    - mensagem nova com o mouse parado sobre um flutuante: o clique não abre o menu da bolha errada.
  - **Teclado:**
    - Tab para uma vez por bolha (no botão mínimo, visível no foco). Ele agora vem **antes** do botão da citação e dos links da
      mídia na ordem de Tab; conferir que a ordem faz sentido e anotar;
    - Enter abre o menu com as reações;
    - Esc devolve o foco ao botão;
    - Menu e Shift+F10 na bolha continuam;
    - nenhum foco cai num flutuante.
  - **Toque** (emulação mobile): o botão mínimo sempre visível, sem flutuantes; reagir em dois toques.
  - **Bolhas:**
    - cores, cantos e cauda iguais aos de antes nas cinco formas: cliente, equipe, bot, celular e figurinha;
    - o círculo sobre mídia e citação;
    - o Reenviar e a edição com a mesma cara.
  - **Tarefa 5, se entrou:** a citação rola até a original, o "Ver anteriores" mantém a posição, a pastilha, a cauda, a sombra e
    o anel de foco da bolha não são cortados, e a folga depois de uma linha com reação continua 12 px.
  - **Console e CSP:** sem erro em todas as telas.
- [ ] **Passo 4:** achados e decisões no ledger.

---

### Task 9: Medição local da parte (controlador com o `conferente-visual`)

Mesmo ambiente da Tarefa 1, com `view:clear` antes. Comparar com a linha de base da Tarefa 1.

- [ ] **Passo 1:** o trace de abrir a conversa longa e uma curta, com CPU 6x, 3 amostras cada: tarefa mais longa, tempo total e
  número de elementos (total e no `reading-column`).
  - **Critério:** os elementos do `reading-column` caem **≥ 29%**.
  - A meta de 500 ms de tarefa longa é da leva inteira. Aqui só se anota.
- [ ] **Passo 2:** o HTML da conversa longa (50 bolhas) e o 1º byte, com 3 a 5 amostras, medidos como na Tarefa 1.
  **Critério:** os bytes do HTML do elemento raiz do `Transcript` na resposta de `/inbox?ticket=ID`, sem o `wire:snapshot`, ficam
  em **≤ 140 KB**.
- [ ] **Passo 3:** a rede depois de abrir: quantos `__lazyLoad` e `__dispatch` saem e quais componentes acordam. Também os bytes de
  uma mensagem nova e de uma reação na conversa longa.
- [ ] **Passo 4:** a máquina rápida, sem CPU 6x: abrir a conversa longa não fica mais lento que na linha de base (anti-objetivo).
- [ ] **Passo 5:** os números no ledger, no formato da tabela da spec, para o PR.
  - Critério não atingido não reverte nada: vai ao dono com os números.
  - Se a Tarefa 1 pulou a 5 e o trace agora mostrar layout e pintura acima do critério, anotar para o dono.

---

### Task 10: Portão 7 (controlador)

Ler o código de saída de cada comando, sem `| tail` no meio (ou com `set -o pipefail`).

- [ ] **Passo 1:** `vendor/bin/pint --parallel --test --cache-file=.pint.cache` → saída 0.
- [ ] **Passo 2:** `vendor/bin/phpstan analyse --no-progress` → saída 0.
- [ ] **Passo 3:** `vendor/bin/phpmd analyze app --format text --ruleset phpmd.xml` → saída 0.
- [ ] **Passo 4:** `node --test tests/js` → saída 0.
- [ ] **Passo 5:** `npm run build` → saída 0.
- [ ] **Passo 6:** a suíte com Redis.
  - Antes: Postgres e Redis de teste no ar, conferidos com `docker ps`, e `php artisan view:clear`.
  - Comando:
    `CACHE_STORE=redis QUEUE_CONNECTION=redis SESSION_DRIVER=redis REDIS_CLIENT=predis REDIS_HOST=127.0.0.1 REDIS_PORT=6379 php artisan test --parallel`
    → saída 0.
- [ ] **Passo 7:** ledger com as saídas.
  - A revisão do branch inteiro (portão 6, agente `revisor-final`, `opus` `medium`) roda antes deste portão. Correção que vier dela
    repete os passos 1 a 6.
  - Depois vem o portão 8 (`finishing-a-development-branch`). O PR desta parte só abre contra a `main` depois que o da 1b entrar, e o
    merge é do dono.
