# Tarefas: Fila sem clique perdido e erro do setor que some (SPEC.md, aprovado em 13/12/2026)

Plano, decisões, riscos e perguntas em `tasks/plan.md`. Uma PR só, `v0.12.0-rc.7`. Skills: `incremental-implementation` + `frontend-ui-engineering` + `test-driven-development`; conferir com `browser-testing-with-devtools` e `accessibility-engineering`; `code-review-and-quality` antes da PR. **[testes]**: chamar o `revisor-de-testes` antes de implementar. **[doubt]**: `doubt-driven-development` (vai no pedido ao `revisor`).

Regras para todas as tarefas: design idêntico (cor, espaço, tipografia, layout); anima só `transform` e `opacity`, com `--duration-fast` e `--ease-out` (`fastMotion()` de `motion.js`); nada trava clique, tecla ou rolagem; reduced-motion e aba escondida não animam, e o estado final, o foco e o texto ficam. Sem biblioteca nova, sem mexer no vendor. Alpine no build CSP. Teste de comportamento com data provider, nunca de CSS ou marcação (`CONSTRAINTS.md`). Teste removido só com o motivo na mensagem do commit. Não mexer no slide da conversa, no tema nem no arraste das folhas (perguntar antes).

---

## Tarefa 1: Erro do setor e do canal some ao escolher [doubt] [testes]

**Descrição:** na Nova conversa, `wire:model.live` nos selects de canal e de setor (`new-conversation.blade.php`, linhas 68 e 77) e, nos `updatedChannelId`/`updatedSectorId` que já existem em `NewConversation`, `$this->resetValidation('channelId')` / `('sectorId')` depois de normalizar o id. Só o erro do campo escolhido some; o `submit` continua validando e mostrando o erro com o campo vazio.

**Critérios de aceite:**
- [x] Depois de "Escolha o setor." (ou "Escolha o canal."), escolher a opção tira o erro daquele campo na hora; o erro do outro campo, se houver, fica
- [x] Uma requisição por escolha no select; nenhuma por tecla no telefone, no nome ou na mensagem
- [x] Enviar com o campo vazio ainda mostra o erro, uma vez só

**Verificação:**
- [x] `php artisan test --filter "NewConversationModal|SelectPlaceholders"`
- [x] Chrome (aba Network): erro no envio, escolher o setor, o erro some; uma requisição por escolha; digitar no telefone não manda nada; o foco fica no select; o aviso do telefone e o texto digitado continuam

**Testes que mudam:** `NewConversationModalTest` ganha um teste com data provider (`setor`, `canal`): `submit` vazio → erro; `set` do campo → sem erro nele e com o erro do outro. Nenhum teste sai.
**Depende de:** nada
**Arquivos:** `app/Livewire/Inbox/NewConversation.php`, `resources/views/livewire/inbox/new-conversation.blade.php`, `tests/Feature/Livewire/NewConversationModalTest.php`
**Tamanho:** S

## Tarefa 2: Módulo FLIP genérico extraído do keep-row-focus

**Descrição:** criar `resources/js/flip.js` com o que o `keep-row-focus.js` faz hoje, em funções puras: medir o topo de cada linha (lendo todos os retângulos antes de escrever), deslizar do topo antigo ao novo cancelando a animação em curso (retarget: parte da posição visual já medida) e devolver as animações. Mover `isNear` do `view-transition-guard.js` para o `flip.js` (o guarda passa a importá-lo de lá até a T6). O `keep-row-focus.js` passa a usar o módulo, sem mudar a regra de quando anima. Refatoração: nada muda na tela.

**Critérios de aceite:**
- [x] `keep-row-focus.js` sem lógica de FLIP própria (só a regra: clique de mover, sem reduced-motion)
- [x] Setores e Motivos sobem e descem como antes, com retarget e foco no botão

**Verificação:**
- [x] `node --test tests/js`: `keep-row-focus.test.mjs` verde **sem mudar** (é a prova da extração)
- [x] Chrome: Setores, Descer com Enter várias vezes rápido

**Testes que mudam:** `tests/js/flip.test.mjs` (novo) recebe os 6 cenários de `isNear` de `view-transition-guard.test.mjs` (movidos, não apagados). Nada mais.
**Depende de:** nada
**Arquivos:** `resources/js/flip.js` (novo), `resources/js/keep-row-focus.js`, `resources/js/view-transition-guard.js`, `tests/js/flip.test.mjs` (novo), `tests/js/view-transition-guard.test.mjs`
**Tamanho:** M

### Checkpoint A (tarefas 1 e 2)
- [ ] `php artisan test --parallel` verde; `node --test tests/js` verde
- [ ] `vendor/bin/phpstan analyse`, `vendor/bin/pint --test` e `composer.bat complexity` sem diferença
- [ ] `npm run build` sem erro (Vite dev desligado)

## Tarefa 3: Sinal do servidor: `Queue::$animate` [doubt] [testes]

**Descrição:** `Queue` ganha `#[Locked] public bool $animate = false`, gravada no `render` com a regra de hoje (`false` no primeiro desenho, com 0 e com mais de 20 mudanças de `ListChange::count`; `true` de 1 a 20). Por enquanto o `skipTransition()` continua (sai na T4, junto com o `wire:transition` dos cards). Nenhuma consulta nova.

**Critérios de aceite:**
- [x] Chegada em tempo real, Encerrar, trocar de aba, buscar e exatamente 20 mudanças: `animate` ligado; primeiro desenho, re-render sem mudança e 21 mudanças: desligado
- [x] `QueueRenderCountTest` e `InboxQueryCountTest` verdes (nenhuma consulta a mais)

**Verificação:**
- [x] `php artisan test --filter "InboxMotion|Queue|ListChange"`, depois a suíte inteira

**Testes que mudam:** `InboxMotionTest::test_a_fila_anima_de_1_a_20_mudancas` passa a conferir `$fila->get('animate')` (o primeiro desenho e cada cenário do provider `acoesDaFila`), no lugar de `effects['transition']['skip']`. Mesmos cenários; os testes da conversa e do Inbox não mudam.
**Depende de:** nada
**Arquivos:** `app/Livewire/Inbox/Queue.php`, `tests/Feature/Livewire/InboxMotionTest.php`
**Tamanho:** S

## Tarefa 4: Fila desliza por FLIP, sem View Transition [doubt] [testes]

**Descrição:** `resources/js/queue-flip.js` (novo, importado no `app.js`): hooks globais do Livewire filtrados por `component.name === 'inbox.queue'`. Primeiro passo: conferir no console que, no hook `morph`, `component.$wire.animate` já traz o valor da resposta nova (se não trouxer, plano B do `plan.md`: manter o `skipTransition()` e ler `component.effects.transition.skip`). No `morph`: se `component.$wire.animate`, sem reduced-motion e sem `document.hidden`, mede (`flip.js`) os cards a até 160 px da área visível da lista (`isNear`). Card = `.queue-card:not([data-card="closed"])` (os da aba Encerrados nunca animam, como hoje); o divisor "Já respondidos" (`<h2>` da lista) desliza junto. No `morphed`: desliza quem mudou de lugar (retarget como no `keep-row-focus`). Tirar `wire:transition` do card (`queue-card.blade.php:20`; ficam `wire:key` e `data-seen-on-open`) e o `skipTransition()` do `Queue::render` (fica `animate`). Nesta tarefa o card que entra e o que sai ainda trocam secos (T5).

**Critérios de aceite:**
- [ ] Encerrar, Transferir, Reabrir, chegada em tempo real e Desfazer: os vizinhos deslizam como hoje; mudança de ordem com mais de 20 mudanças não anima
- [ ] Clique num card que está deslizando abre a conversa na primeira vez
- [ ] Uma mudança no meio da animação parte da posição visual; reduced-motion e aba escondida não animam; cards longe da área trocam secos

**Verificação:**
- [ ] `node --test tests/js`; `php artisan test --filter "InboxMotion|InboxQueue|Queue"`
- [ ] `grep -rn "wire:transition" resources/views/livewire/inbox/queue*.blade.php` vazio
- [ ] Chrome (Network "Slow 4G" ou mais lento, CPU 4x): Encerrar e, durante o deslize, clicar no card vizinho; `document.elementFromPoint` no meio da animação devolve o `<button>` do card (não o `<html>`)

**Testes que mudam:** `tests/js/queue-flip.test.mjs` (novo, data provider): decisão de animar (`animate` × reduced-motion × aba escondida), só os perto da área, delta do deslize, retarget no meio. Nenhum teste PHP além da T3.
**Depende de:** 2, 3
**Arquivos:** `resources/js/queue-flip.js` (novo), `resources/js/app.js`, `resources/views/livewire/inbox/queue-card.blade.php`, `app/Livewire/Inbox/Queue.php`, `tests/js/queue-flip.test.mjs` (novo)
**Tamanho:** M

## Tarefa 5: Card que sai e card que entra [doubt] [testes]

**Descrição:** no `queue-flip.js`: (a) **saída**: no `morph.removing` de um card medido (perto da área), clonar o card para uma camada `<div wire:ignore x-ignore aria-hidden="true">`, último filho da `.queue-list` (`queue.blade.php`), no lugar antigo (somando o `scrollTop`), `inert` e `pointer-events: none`. O clone perde todo atributo `wire:*` e `x-*`, `id` e `aria-*` e troca a classe `queue-card` por `queue-card-ghost` (no `app.css`, o seletor das regras de desenho do `.queue-card` passa a incluir `.queue-card-ghost`), para `open-ticket.js`, `queue-keys.js`, `queue-focus.js` e `ticket-details.js` nunca o acharem; anima opacidade 1 → 0 e `scaleY(1) → scaleY(.6)` (o `vt-card-sai` de hoje) e se remove no `finish` e no `cancel`. Hooks ignoram nós da camada. (b) **entrada** (chegada, Desfazer, Reabrir, troca de aba com até 20): card sem posição anterior e perto da área faz o inverso (`vt-card-volta`). O vazio continua com o `@starting-style` do `x-empty-state` (atrasado por `--duration-fast`).

**Critérios de aceite:**
- [ ] Encerrar: o card encolhe e esmaece no lugar e os vizinhos sobem; Desfazer: ele volta ao mesmo lugar com o movimento inverso; o último card sai e o vazio sobe
- [ ] O fantasma não recebe clique, foco nem leitor de tela, não é achado por `.queue-card` nem por `[wire:key^="ticket-"]`, e some no fim (ou numa mudança no meio); nenhum fantasma sobra depois de várias ações seguidas
- [ ] Clique durante a saída cai no card de baixo que desliza para o lugar (não se perde)

**Verificação:**
- [ ] `node --test tests/js`; `npm run build`
- [ ] `grep -rn "queue-card\|ticket-" resources/js`: todo uso confere que o fantasma fica de fora
- [ ] Chrome (rede lenta, CPU 4x): Encerrar, Desfazer, Transferir, Reabrir; Encerrar dois cards em sequência rápida; `document.querySelectorAll` na camada vazia depois; árvore de acessibilidade sem o fantasma; 390 px e 1280 px

**Testes que mudam:** `tests/js/queue-flip.test.mjs` ganha os cenários de saída (fantasma criado só para card medido, removido no `finish` e no `cancel`, `inert`) e de entrada (só card novo perto da área).
**Depende de:** 4
**Arquivos:** `resources/js/queue-flip.js`, `resources/views/livewire/inbox/queue.blade.php`, `resources/css/app.css` (só o seletor `.queue-card-ghost`), `tests/js/queue-flip.test.mjs`, `resources/js/flip.js` (só se os quadros-chave forem para o módulo)
**Tamanho:** M

### Checkpoint B (tarefas 3 a 5)
- [ ] `php artisan test --parallel` verde; `node --test tests/js` verde
- [ ] `vendor/bin/phpstan analyse`, `vendor/bin/pint --test` e `composer.bat complexity` sem diferença; `npm run build` sem erro (Vite dev desligado)
- [ ] Chrome com rede lenta e CPU 4x, na Fila com ~190 cards: clique durante a animação abre na primeira vez (Encerrar, Transferir, Desfazer, Reabrir, chegada com duas abas); mudança de ordem não anima; reduced-motion; aba escondida durante uma chegada (conferência manual do dono, se o MCP não reproduzir); console sem erro
- [ ] Clique humano: apertar o mouse num card no início do deslize, esperar ~100 ms e soltar (DevTools: `Input.dispatchMouseEvent` com pausa, ou à mão). Se o `click` se perder (o card saiu de baixo do ponteiro), parar e levar ao dono como pergunta; não remendar
- [ ] Medir quando abre o toast de Encerrar (com e sem chips de etiqueta à vista): na hora, no máximo a tolerância de ~100 ms

## Tarefa 6: Limpeza: guarda do toast só para nota e etiqueta, CSS da Fila [testes]

**Descrição:** (recomendação da Pergunta em aberto 1) no `view-transition-guard.js` sai a parte dos cards: `nameNodes`, `clearNames`, `queueCards`, `nameOnlyVisible` e o `wrap` do update; fica o envoltório do `startViewTransition` só para contar `state.active`, o `countRequest`, o `closeActedToast`, o `hasVisibleTarget` e a espera do toast (nota e etiqueta). Atualizar o comentário do topo. No `app.css` sai: `.vt-queue-list`, o `queue-list` do `::view-transition-group-children`, `.queue-card { view-transition-class }`, as regras `*.queue-card` e os `@keyframes vt-card-sai/volta`, as linhas `*.queue-card` do `@supports not` e o `.vt-queue-list` do seletor `:is(...)` do slide da conversa (linha ~763). Ficam `:root { view-transition-name: none }`, `::view-transition { pointer-events: none }`, `::view-transition-group(*)`, `::view-transition-new(*):only-child` e `.vt-talk-list`. Tirar a classe `vt-queue-list` do `queue.blade.php` (de bônus, a Fila deixa de virar foto durante a transição da nota e do chip).

**Critérios de aceite:**
- [ ] Nenhum `vt-queue-list`, `queue-list` de View Transition, `vt-card-` nem `view-transition-class: queue-card` em `resources/`
- [ ] Apagar nota e remover etiqueta (e os Desfazer): saem e voltam com movimento e o toast abre depois, como hoje
- [ ] Slide da conversa no celular, tema e cor do sistema iguais a antes

**Verificação:**
- [ ] `node --test tests/js`; `npm run build`
- [ ] Chrome: apagar nota e Desfazer; remover etiqueta (conversa e contato) e Desfazer; abrir e voltar da conversa a 390 px; trocar o tema

**Testes que mudam:** `tests/js/view-transition-guard.test.mjs`: saem `nameNodes: lê todos os retângulos antes de escrever qualquer nome`, `nameNodes: card que o Livewire não nomeou...` e `clearNames: depois da transição nenhum card guarda nome` (motivo no commit: a Fila não usa mais View Transition e o guarda não nomeia cards). O cenário `hasVisibleTarget: cards da Fila escondidos` troca o card por um chip escondido (mesma regra: alvo invisível não segura o toast). Ficam `countRequest`, `closeActedToast`, os `whenSettled` e os outros `hasVisibleTarget`. O `revisor-de-testes` confirma.
**Depende de:** 5
**Arquivos:** `resources/js/view-transition-guard.js`, `tests/js/view-transition-guard.test.mjs`, `resources/css/app.css`, `resources/views/livewire/inbox/queue.blade.php`
**Tamanho:** M

## Tarefa 7: DESIGN.md › Motion

**Descrição:** atualizar a seção Motion: Fila por FLIP (`queue-flip.js` + `flip.js`, regra do servidor `Queue::$animate` com `ListChange`, só os perto da área, fantasma da saída, reduced-motion e aba escondida); "Listas (View Transitions)" passa a listar só o que ainda usa (bolha, nota, chips, conversa no celular); `view-transition-guard.js` só com a espera do toast de nota e etiqueta; sai o "Limite aceito" do clique perdido; tokens: `--duration-fast` sem "todas as View Transitions de lista"; "Onde cada padrão vive": `flip.js` como o módulo a reaproveitar; a Fila anima também no Safari e no Firefox (recomendação da Pergunta 2).

**Critérios de aceite:**
- [ ] Nenhuma menção a View Transition na Fila nem ao limite do clique; o texto bate com o código

**Verificação:**
- [ ] `grep -n "vt-card\|queue-list\|Limite aceito" DESIGN.md` vazio

**Testes que mudam:** nenhum.
**Depende de:** 6
**Arquivos:** `DESIGN.md`
**Tamanho:** S

### Checkpoint final (tarefas 6 e 7; fecha a PR)
- [ ] `php artisan test --parallel` verde; `node --test tests/js` verde
- [ ] `vendor/bin/phpstan analyse`, `vendor/bin/pint --test` e `composer.bat complexity` sem diferença
- [ ] `npm run build` sem erro (Vite dev desligado)
- [ ] `revisor` (Opus) com `doubt-driven-development` nas tarefas 1, 3, 4 e 5
- [ ] `auditor-desempenho` na Fila com ~190 cards: custo da medição e do deslize (nenhuma long task acima de 50 ms causada pela animação), FPS na rolagem durante a animação, chegada em tempo real; relatório em arquivo
- [ ] PR → merge com o CI verde → `git fetch --tags` (as tags locais param em rc.5; o staging está na rc.6) → pré-release `v0.12.0-rc.7` → staging pela tela Configuração › Sistema
- [ ] `conferente-visual` no staging (claro e escuro, 390 e 1280 px, teclado, reduced-motion, rede lenta + CPU 4x com clique durante a animação; Nova conversa com o erro que some)
