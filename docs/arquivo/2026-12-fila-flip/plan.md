Source spec: SPEC.md

# Plano: Fila sem clique perdido e erro do setor que some

SPEC aprovado pelo dono em 13/12/2026. **7 tarefas, 1 PR** (`tasks/todo.md`), pré-release `v0.12.0-rc.7` no staging. Skills por tarefa: `incremental-implementation` + `frontend-ui-engineering` + `test-driven-development`; conferir com `browser-testing-with-devtools` e `accessibility-engineering`; `doubt-driven-development` nas tarefas [doubt] (vai no pedido ao `revisor`); `code-review-and-quality` antes da PR.

Marcas: **[testes]** = muda comportamento coberto por teste: chamar o `revisor-de-testes` antes de implementar. **[doubt]** = o servidor muda, ou regra, concorrência ou DOM do Livewire delicado.

## Consultas feitas no planejamento

CodeGraph (`codegraph explore`):
- `resources/js/keep-row-focus.js resources/js/view-transition-guard.js`: o FLIP de hoje (medir no hook `morph`, animar no `MutationObserver`, cancelar a animação em curso = retarget) e as duas regras do guarda (nome só nos cards à vista; toast espera a transição).
- `Queue render ListChange skipTransition drawnIds`: `Queue::render` (linhas 304–308: `skipTransition()` fora de 1–20 mudanças, primeiro desenho), `ListChange` e os testes que cobrem (`ListChangeTest`, `InboxMotionTest`, `QueueRenderCountTest`).
- `NewConversation updatedSectorId updatedChannelId submit`: os dois `updated*` já existem (só normalizam o id); `submit` faz `resetErrorBag()` e `validate()` inline; testes em `NewConversationModalTest` e `SelectPlaceholdersTest`.

Grep e leitura, só para o que o CodeGraph não indexa: `wire:transition`/`view-transition` em `resources/` (cards da Fila, notas, chips do ticket e do contato, bolha, coluna `#conversa`, Primeiros passos), `app.css` 700–767, `queue.blade.php` (lista `.vt-queue-list`, linha 98), `queue-card.blade.php` (linha 20), `new-conversation.blade.php` (selects nas linhas 68 e 77), `motion.js`, `open-ticket.js`, `tests/js/view-transition-guard.test.mjs`, `tests/js/keep-row-focus.test.mjs`, `InboxMotionTest`. Vendor (Livewire 4.4.11, `livewire.esm.js`): `transitionDomMutation` (~15152: sem `[wire:transition]` no componente não há View Transition), `mergeNewSnapshot` antes de `processEffects` (~12881/12885: no hook `morph` o snapshot e os efeitos novos já estão no componente), hooks `morph`, `morphed`, `morph.removing` (~16276–16393). Toasts com Desfazer: `UndoesTicketChange::toast` (Encerrar/Transferir), `TranscriptPage` (nota), `TicketTags` e `ContactCard` (etiqueta). Arquivo da rodada anterior: tarefas 7 a 12 de `docs/arquivo/2026-12-microinteracoes/todo.md`.

## O que o código já tem (conferido)

- **Fila:** cada card tem `wire:transition="card-ID"` e a lista tem `view-transition-name: queue-list` (`.vt-queue-list`, com `view-transition-group: contain`). O servidor decide: `Queue::render` chama `skipTransition()` no primeiro desenho, com 0 ou com mais de 20 mudanças (`ListChange::count` entre `$drawnIds` e a lista nova). O `InboxMotionTest` lê `effects['transition']['skip']`.
- **Guarda (`view-transition-guard.js`):** envolve `document.startViewTransition`; (1) nomeia só os cards a até 160 px da área visível (`isNear`, `nameNodes`, `clearNames`); (2) segura o `toast-show` enquanto há requisição em voo ou transição ativa e há alvo de transição à vista (`hasVisibleTarget`, `whenSettled`); fecha o toast no clique da ação (`closeActedToast`).
- **O guarda do toast também serve a nota e etiqueta.** `note.blade.php`, `ticket-tags.blade.php` e `contacts/tags.blade.php` continuam com `wire:transition`, e as tarefas 10 e 11 da rodada anterior dependem da espera do toast ("Nota apagada." e "Etiqueta removida." abrem toast com Desfazer). Sem a espera, o popover abre e o Livewire pula a saída e a volta da nota e do chip (Pergunta em aberto 1).
- **FLIP de hoje (`keep-row-focus.js`):** mede o topo das linhas no hook `morph` (só se houve clique de mover e sem reduced-motion), deixa o morph reordenar, e no `MutationObserver` cancela a animação em curso e anima `translateY(delta) → 0` com `fastMotion()`. Não cobre linha que sai (o morph a remove) nem linha que entra.
- **Hit test:** elementos com `view-transition-name` (e o contêiner `queue-list`, que é de todos os cards) viram foto por ~200 ms e não recebem clique (especificação, nível 1 §4.2 e §7.1.1). Com Web Animations o card é o elemento real: o clique vai a ele, na posição que se vê (o hit test respeita `transform`).
- **`.queue-card` tem `content-visibility: auto`:** o retângulo dos cards fora da tela vem do `contain-intrinsic-size`; ler todos os retângulos antes de escrever qualquer estilo (um layout só).
- **Safari e Firefox:** o `@supports not (view-transition-group: contain)` desliga hoje a animação dos cards neles (Pergunta em aberto 2).
- **Nova conversa:** os selects são `wire:model` adiado; o erro "Escolha o setor." só some no próximo `submit` (que faz `resetErrorBag`).

## Decisões de arquitetura

1. **Sinal do servidor sem View Transition: propriedade `#[Locked] public bool $animate` em `Queue`**, gravada no `render` com a mesma regra de hoje (primeiro desenho, 0 ou mais de 20 → `false`). O cliente a lê no hook `morph` do Livewire (`component.$wire.animate`), que roda depois do `mergeNewSnapshot` e antes de o DOM mudar, exatamente quando o FLIP precisa medir. O teste PHP confere o estado (`$fila->get('animate')`), sem marcação. Alternativa descartada: manter `skipTransition()` e ler `component.effects.transition.skip` (menor diff e testes intactos, mas acopla a um nome de efeito interno do vendor e deixa um `skipTransition` que parece código morto numa Fila sem View Transition). Outras descartadas: `dispatch` (chega depois do morph) e `data-` no HTML (não testável pela régua).
2. **Um módulo FLIP só (`resources/js/flip.js`)**, com funções puras extraídas do `keep-row-focus.js`: medir topos (lendo tudo antes de escrever), deslizar do topo antigo ao novo com retarget (cancela o que corre e parte da posição visual medida), e `isNear` (movido do guarda). Setores/Motivos (`keep-row-focus.js`) e a Fila (`queue-flip.js`) usam o mesmo módulo; cada um mantém só a regra de quando animar.
3. **Fila por FLIP (`resources/js/queue-flip.js`)**, hooks globais do Livewire filtrados por `component.name === 'inbox.queue'` (sem `Alpine.data`): no `morph`, se `$wire.animate` e não reduced-motion e não `document.hidden`, mede os cards perto da área visível (`isNear`, 160 px); no `morphed`, desliza quem mudou de lugar (cards `.queue-card:not([data-card="closed"])` e o divisor "Já respondidos" `<h2>`, que se desloca junto; os cards da aba Encerrados nunca animam, como hoje), faz entrar quem é novo (o inverso do `vt-card-sai`: opacidade 0 e `scaleY(.6)` → 1) e faz sair quem foi removido. Cards fora da margem trocam secos. Só `transform` e `opacity`, `--duration-fast` e `--ease-out` por `fastMotion()`.
4. **Card que sai: clone fantasma numa camada `wire:ignore x-ignore`.** No `morph.removing` de um card à vista, clonar o card (com o retângulo medido) para uma camada `<div wire:ignore x-ignore aria-hidden="true">`, último filho da `.queue-list` (que é `relative` e rola: o corte vem do `overflow` da própria lista, em todo navegador). `wire:ignore` só segura o morph; o `x-ignore` impede o Alpine de inicializar o clone (o card tem `x-on:click`, `x-bind:aria-current`, `x-show`/`x-text` internos). O clone perde todo atributo `wire:*` e `x-*`, `id` e `aria-*`, e troca a classe `queue-card` por `queue-card-ghost` (o `app.css` dá a ela o mesmo desenho do `.queue-card`): assim `open-ticket.js`, `queue-keys.js`, `queue-focus.js` e `ticket-details.js`, que procuram `.queue-card` e `[wire:key="ticket-ID"]`, nunca acham o fantasma (no Desfazer o card real volta com o fantasma ainda vivo). O fantasma é `inert`, `pointer-events: none`, posicionado absoluto no lugar antigo (somando o `scrollTop`), anima `scaleY`/opacidade e se remove no `finish`/`cancel`. O card real sai do DOM na hora, como hoje: nada clicável que já saiu.
5. **Fica com View Transition:** slide da conversa no celular (`open-ticket.js`, Inbox), tema/cor, Primeiros passos, bolha nova, nota e chips. O guarda perde só a parte dos cards (nomes); a espera do toast fica para nota e etiqueta (recomendação da Pergunta 1).
6. **Erro do setor e do canal:** `wire:model.live` nos dois selects e `$this->resetValidation('sectorId')` / `('channelId')` nos `updated*` que já existem. Select só dispara ao mudar: uma requisição por escolha; os outros campos seguem adiados (vão junto nessa requisição, sem validar).

## Ordem e dependências

```
T1 erro do setor/canal (independente)
T2 flip.js (refatoração) ──┐
T3 Queue::$animate ────────┼─ T4 Fila desliza (sem View Transition) ─ T5 sai e entra ─ T6 limpeza (guarda e CSS) ─ T7 DESIGN.md
```
Checkpoint A depois de T1–T2; Checkpoint B (Chrome com rede lenta e CPU 4x, clique durante a animação) depois de T3–T5; Checkpoint final depois de T6–T7.

## Testes: o que muda

- `NewConversationModalTest`: um teste novo com data provider (setor, canal): depois do erro do envio, escolher a opção tira o erro daquele campo e deixa o do outro. Os testes do erro no envio não mudam.
- `InboxMotionTest`: o `test_a_fila_anima_de_1_a_20_mudancas` passa a ler `animate` em vez de `effects['transition']['skip']` (mesmos cenários, mesmo provider). Conversa e Inbox não mudam.
- `tests/js/keep-row-focus.test.mjs`: não muda (é a prova de que a extração da T2 não mudou nada).
- `tests/js/flip.test.mjs` (novo): os casos de `isNear` saem do teste do guarda e vêm para cá (movidos, não apagados).
- `tests/js/queue-flip.test.mjs` (novo, data provider): decisão de animar (`animate` × reduced-motion × aba escondida), só os perto da área, entra/sai/desliza, retarget, fantasma sem clique e removido no fim.
- `tests/js/view-transition-guard.test.mjs`: saem os 2 testes de `nameNodes` e o de `clearNames` (motivo no commit: a Fila não usa mais View Transition e o guarda não nomeia cards). O cenário "cards da Fila escondidos" do `hasVisibleTarget` troca o card por um chip escondido (mesma regra). `countRequest`, `closeActedToast` e `whenSettled` ficam.

## Riscos e mitigações

| Risco | Impacto | Mitigação |
|---|---|---|
| `morph.removing` dispara para o fantasma ou o próximo morph o apaga no meio | Médio | Camada `wire:ignore`; ignorar nós da camada nos hooks; teste JS do fantasma |
| Medir ~190 cards a cada render da Fila | Médio | Só mede com `animate` ligado (1–20 mudanças); lê todos os retângulos antes de escrever; `auditor-desempenho` com ~190 cards no checkpoint final |
| Clone carrega estado Alpine/Livewire do card ou é achado pelos scripts da Fila | Médio | Camada `x-ignore`; clone sem `wire:*`/`x-*`/`id`/`aria-*` e com a classe `queue-card-ghost`; grep de `queue-card` e `ticket-` em `resources/js` na T5; Chrome: o fantasma não é focável nem lido |
| Clique humano (50 a 150 ms entre apertar e soltar) num card que desliza: se o card sai de baixo do ponteiro entre o `pointerdown` e o `pointerup`, o `click` vai ao ancestral comum e se perde | Médio | Passo próprio no Checkpoint B (apertar, esperar ~100 ms, soltar, no início do deslize). Se falhar, vira pergunta ao dono (o SPEC diz "nunca clique perdido"); o plano não inventa a solução |
| O `$wire.animate` no hook `morph` ainda não traz o valor novo (a ordem `mergeNewSnapshot` → `processEffects` foi lida no vendor, não executada) | Médio | Primeiro passo da T4: conferir no console; plano B: manter o `skipTransition()` e ler `component.effects.transition.skip` |
| `wire:model.live` no select redesenha a janela e mexe no foco ou no aviso do telefone | Baixo | Chrome: foco fica no select; aviso do telefone e o texto digitado intactos; uma requisição por escolha |
| A Fila passa a animar no Safari/Firefox (hoje não) | Baixo | Pergunta 2; o dono confere no iPhone |
| Toast de Encerrar com chips à vista ainda espera a tolerância (~100 ms) se a requisição estiver em voo | Baixo | O guarda só segura com requisição em voo ou transição ativa; medir no Checkpoint B |

## Perguntas em aberto

1. **O guarda do toast sai inteiro (como o SPEC diz) ou só a parte dos cards?** O SPEC o dá como sem uso, mas ele também segura o toast da nota apagada e da etiqueta removida, que continuam com View Transition.
   - *Sai inteiro:* ao apagar uma nota, o toast "Nota apagada." abre na hora, o Livewire pula a transição e a nota some seca; o mesmo ao remover uma etiqueta e no Desfazer delas (perde o movimento das tarefas 10 e 11 da rodada anterior). Na Fila nada muda.
   - *Sai só a parte dos cards (recomendado):* nota e etiqueta seguem saindo e voltando com movimento; o toast de Encerrar/Transferir/Desfazer da Fila abre na hora, porque não há mais transição na Fila (com chips à vista, no máximo a tolerância de ~100 ms se a requisição ainda estiver em voo).
   - Tarefas escritas para a recomendada (T6).
2. **A Fila passa a animar também no Safari e no Firefox?** Hoje o movimento dos cards fica desligado neles (faltava o corte do contêiner na View Transition). Com FLIP o corte vem da rolagem da própria lista.
   - *Animar em todos (recomendado):* no iPhone o card que sai encolhe e os outros deslizam, como no Chrome e como Setores/Motivos já fazem.
   - *Manter só no Chromium:* no iPhone os cards continuam trocando secos; custa uma checagem a mais no `queue-flip.js`.
   - Tarefas escritas para a recomendada (T4 e T5).

## Respostas do dono (13/12/2026)
Plano aprovado com /construir auto. Pergunta 1: só a Fila deixa de esperar o toast; nota e etiqueta mantêm a espera curta. Pergunta 2: animar em todos os navegadores.
