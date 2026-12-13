# Tarefas: Microinterações (SPEC.md, aprovado em 13/12/2026)

Plano, decisões, riscos e perguntas em `tasks/plan.md`. Skills: `incremental-implementation` + `frontend-ui-engineering` + `test-driven-development`; conferir com `browser-testing-with-devtools` e `accessibility-engineering`; `code-review-and-quality` antes de cada PR. **[testes]**: chamar o `revisor-de-testes` antes de implementar. **[doubt]**: `doubt-driven-development` (vai no pedido ao `revisor`).

Regras para todas as tarefas: o design fica idêntico (cor, espaço, tipografia, layout); anima só `transform` e `opacity` (o `clip-path` do tema é a exceção); duração e easing só por token; nada trava clique, tecla ou rolagem; com reduced-motion o movimento some e o retorno funcional fica. Sem biblioteca nova. Alpine no build CSP: uma instrução por expressão de evento, lógica em `Alpine.data`. Teste de comportamento com data provider, nunca de CSS ou de marcação (`CONSTRAINTS.md`).

---

# PR 1: Fundação (M0, M1, M2, M4), `v0.12.0-rc.1`

## Tarefa 1: Tokens de movimento e botão pressionado [testes]

**Descrição:** (M0 + item 01; fatia vertical: o token nasce já usado pelo botão) no `@theme` do `app.css`, deixar `--duration-fast: 200ms`, `--duration-medium: 320ms`, `--ease-out` (o atual) e `--ease-spring` (CSS `linear()` com leve sobra). Tirar `--duration-base` e `--duration-slow` e trocar os usos pela tabela "de → para" do `plan.md` (linhas ~105, 330–333, 354, 911 e os 200 ms soltos das View Transitions em ~681/683). O `[data-flux-button]:active` passa de `translateY(1px)` a `scale(.96)` e volta com `--ease-spring`. Confirmar no Chrome se `:active` acende no Enter (no Espaço acende); se não acender, um ouvinte delegado único (`resources/js/press-feedback.js`, registrado no `app.js`) marca o botão por `--duration-fast` no `keydown` de Enter e Espaço. Atualizar só os números da lista de tokens no `DESIGN.md` › Motion; o texto completo é da tarefa 23.

**Critérios de aceite:**
- [x] Nenhum `var(--duration-base|slow)` sobra no `resources/`; no máximo 2 easings definidos
- [x] Todo botão encolhe e volta no clique, no toque e no Enter/Espaço; clique rápido repetido não acumula escala; botão desabilitado não reage
- [x] Com reduced-motion o botão não escala e continua funcionando; folhas e Histórico entram no mesmo tempo de antes (320 ms)

**Verificação:**
- [x] `php artisan test --filter ThemeTokens`; `npm run build`
- [x] Chrome: botão primário, secundário e ícone, com mouse, toque emulado e teclado; clique duplo rápido

**Testes que mudam:** `tests/Unit/ThemeTokensTest.php::test_movimento_reduzido_zera_transicoes` confere o texto `--duration-base: 200ms`. O `revisor-de-testes` decide; a recomendação é trocar a asserção pelo token novo (`--duration-fast: 200ms`), sem apagar: remover asserção é mexer na régua (`CONSTRAINTS.md`), decisão do dono. Sem teste novo: o movimento se confere no Chrome.
**Depende de:** nada
**Arquivos:** `resources/css/app.css`, `resources/js/press-feedback.js` (só se o Enter precisar), `resources/js/app.js`, `tests/Unit/ThemeTokensTest.php`, `DESIGN.md`
**Tamanho:** M

## Tarefa 2: Chevrons no mesmo token

**Descrição:** (item 07) o chevron do `x-disclosure` e do `x-chart-table` (hoje `duration-200`) e o do grupo do menu lateral (navlist do Flux: confirmar no Chrome se já gira; se não, a regra fica no `app.css`) giram com `--duration-fast` e `--ease-spring`. Só `transform: rotate`.

**Critérios de aceite:**
- [x] Os chevrons giram no mesmo tempo e na mesma curva, com mouse e com teclado (Enter/Espaço no `summary` ou no botão do grupo). O menu lateral não tem grupo expansível em uso (só títulos fixos), então ficaram dois chevrons: `x-disclosure` e `x-chart-table`
- [x] Abrir e fechar rápido termina no estado certo; reduced-motion gira sem animação

**Verificação:**
- [x] Chrome: Relatórios (tabela do gráfico, mesmo componente de classes do disclosure); menu lateral sem grupo expansível
- [x] `grep -rn "duration-200" resources/views/components` sem os dois casos

**Testes que mudam:** nenhum.
**Depende de:** 1
**Arquivos:** `resources/views/components/disclosure.blade.php`, `resources/views/components/chart-table.blade.php`, `resources/css/app.css`
**Tamanho:** S

## Tarefa 3: Durações e curvas soltas passam ao token

**Descrição:** (critério do M0: "nenhum componente usa duração ou easing soltos") trocar pelos tokens o que sobrou fora das tarefas 1, 2 e 6, conforme o grep de 13/12: popover do sino (`alerts/bell.blade.php:28`, `duration-150` com `cubic-bezier` próprio), menu de respostas do compositor (`inbox/partials/composer.blade.php:147`), menus da conversa (`inbox/transcript.blade.php:42, 48, 69`), barras do áudio (`inbox/audio-player.blade.php:36`), barra da restauração (`restore/progress.blade.php:49` e `resources/js/restore-progress.js:37`) e `components/settings-page.blade.php:30` (conferir se é duração). Tailwind: `duration-(--duration-fast)` e `ease-(--ease-out)`. Ficam de fora, como exceções escritas para a recomendação da pergunta em aberto 5: as folhas (`ease-out` em `app.css` ~330–354 e `sheet-drag.js`), o `x-collapse.duration.200ms` do compositor (modificador do Alpine, que não lê variável CSS) e os laços infinitos (brilho do esqueleto, `flow-pulse` do canvas, o truque de 1 ms do `.pending-skeleton`).

**Critérios de aceite:**
- [x] O grep `duration-[0-9]+|cubic-bezier|[0-9]+ms` em `resources/` (sem `debounce`, `throttle`, `delay` e timers) só acha as exceções listadas
- [x] Os popovers e menus abrem no mesmo tempo e na mesma curva de antes, a olho (150 → 200 ms é a única diferença)

**Verificação:**
- [x] O grep acima; Chrome: sino, respostas rápidas, menu da mensagem, reação rápida, player de áudio
- [ ] `npm run build` (não rodado: Vite dev ligado; fica para o Checkpoint A)

**Testes que mudam:** nenhum.
**Depende de:** 1
**Arquivos:** `resources/views/livewire/alerts/bell.blade.php`, `resources/views/livewire/inbox/partials/composer.blade.php`, `resources/views/livewire/inbox/transcript.blade.php`, `resources/views/livewire/inbox/audio-player.blade.php`, `resources/views/restore/progress.blade.php` + `resources/js/restore-progress.js` (mesma classe)
**Tamanho:** M (troca mecânica, um padrão só)

### Checkpoint A (tarefas 1 a 3)
- [ ] `php artisan test --parallel` verde; `node --test tests/js` verde
- [ ] `vendor/bin/phpstan analyse` e `vendor/bin/pint --test` sem diferença
- [ ] `npm run build` sem erro (com o Vite dev desligado)
- [ ] `conferente-visual` (claro e escuro) em cada item tocado, nas 6 situações do SPEC: normal; reduced-motion; lista longa; 390 px e 1280 px; só teclado; interromper no meio (clicar de novo, trocar de tela, chegar evento). Console sem erro

## Tarefa 4: Indicador de aba: diretiva e Fila [doubt]

**Descrição:** (item 02) criar `resources/js/tab-indicator.js` (`Alpine.data`), registrado no `app.js`: um elemento do Blade (`aria-hidden`, `wire:ignore`) sobre o trilho do `flux:radio.group variant="segmented"`, com o desenho exato da pílula de hoje (`surface`, `shadow-1`, `radius-sm`). Move-se por `transform` (translateX e scaleX, com `--duration-fast` e `--ease-spring`) até o item marcado; no fim da animação, a largura exata é aplicada sem transição. Ouve `change` (mouse, toque e setas) e o morph do Livewire (a aba que vem do servidor, como em "Fora do SLA" → Todos). A pílula do Flux só fica transparente com o indicador ativo (classe no trilho posta pelo JS); sem JS, nada muda. Usar primeiro na Fila (`queue.blade.php:83`). (revisão: ease-out na pílula, a mola tirava a pílula do trilho)

**Critérios de aceite:**
- [x] O indicador desliza entre as abas sem saltar; 3 cliques em 300 ms terminam na última aba sem tremer
- [x] Com teclado, as setas movem o indicador junto com a seleção; o foco visível continua o do item
- [x] Um evento em tempo real que redesenha a Fila no meio da animação não duplica nem perde o indicador; visual parado idêntico ao de hoje nos dois temas

**Verificação:**
- [x] Chrome a 390 e 1280 px; "Fora do SLA" no resumo (troca de aba pelo servidor); redimensionar a janela com a aba marcada
- [x] `php artisan test --filter Queue` (nada muda no servidor)

**Testes que mudam:** nenhum (a posição é geometria de tela, conferida no Chrome).
**Depende de:** 1
**Arquivos:** `resources/js/tab-indicator.js`, `resources/js/app.js`, `resources/css/app.css`, `resources/views/livewire/inbox/queue.blade.php`
**Tamanho:** M

## Tarefa 5: Indicador em Relatórios e Densidade

**Descrição:** (item 02) reaproveitar a diretiva da tarefa 4, sem lógica nova, no período de Relatórios (`reports/index.blade.php:6`) e na Densidade (`account/queue-density.blade.php:3`, na tela Aparência). As abas da Auditoria são links e ficam fora.

**Critérios de aceite:**
- [x] As duas telas têm o mesmo deslize da Fila, com mouse, toque e setas
- [x] Trocar o período com a resposta do servidor lenta (throttling no DevTools) não deixa o indicador em lugar errado

**Verificação:**
- [x] Chrome: Relatórios e Configurações › Aparência, nas 6 situações

**Testes que mudam:** nenhum.
**Depende de:** 4
**Arquivos:** `resources/views/livewire/reports/index.blade.php`, `resources/views/livewire/account/queue-density.blade.php`
**Tamanho:** S

## Tarefa 6: Esqueleto → conteúdo com fade

**Descrição:** (item 16) o conteúdo que chega substitui o esqueleto com um fade de opacidade (`--duration-fast`, `--ease-out`), no mesmo tamanho: `x-loading-region` (o esqueleto entra e sai pelo `wire:loading`; usar `@starting-style` e `transition-behavior: allow-discrete` para o display), `x-conversation-skeleton` com o `[data-pending]` da conversa e dos detalhes (`app.css` ~640–644) e o invólucro do esqueleto do canvas da Automação (localizar com `grep -n skeleton resources/views/livewire/automation`). **No canvas, só o invólucro**: o JS do editor não muda ("perguntar antes"). Trocar os `duration-*` soltos dessas telas pelo token.

**Critérios de aceite:**
- [x] Contatos, Histórico, Auditoria, conversa e Automação: o esqueleto some com fade para o conteúdo nos mesmos limites
- [x] CLS 0 medido no Chrome (Performance) ao filtrar e ao abrir uma conversa
- [x] Reduced-motion: troca seca; o `role="status"` continua anunciando "Carregando…"

**Verificação:**
- [ ] Chrome com throttling "Slow 4G" (para o esqueleto aparecer, depois de 1 s): filtrar Contatos e Histórico, abrir conversa, abrir a Automação
- [ ] `php artisan test --filter "Contacts|History|Audit"` (nada muda no servidor)

**Testes que mudam:** nenhum.
**Depende de:** 1
**Arquivos:** `resources/views/components/loading-region.blade.php`, `resources/views/components/conversation-skeleton.blade.php`, `resources/css/app.css`, `resources/views/livewire/automation/editor.blade.php` (ou o arquivo do invólucro)
**Tamanho:** M

### Checkpoint B (tarefas 4 a 6; fecha a PR 1)
- [ ] `php artisan test --parallel` verde; `node --test tests/js` verde
- [ ] `vendor/bin/phpstan analyse` e `vendor/bin/pint --test` sem diferença
- [ ] `npm run build` sem erro (com o Vite dev desligado)
- [ ] `conferente-visual` (claro e escuro) em cada item tocado, nas 6 situações do SPEC: normal; reduced-motion; lista longa; 390 px e 1280 px; só teclado; interromper no meio (clicar de novo, trocar de tela, chegar evento). Console sem erro
- [ ] Fecha a PR 1: `revisor` (Opus, com `doubt-driven-development` nas tarefas [doubt]) → PR → merge com o CI verde → pré-release `v0.12.0-rc.1` → staging pela tela Configuração › Sistema → `conferente-visual` no staging

---

# PR 2: Listas (M5), `v0.12.0-rc.2`

## Tarefa 7: Prova das View Transitions com toast, modal, aba escondida e 200 cards [doubt]

**Descrição:** (risco do M5, primeiro para falhar cedo) provar no Chrome, numa branch de prova, sem código para o merge, o que o `transitionDomMutation` do Livewire 4.4.11 faz em quatro casos: (a) Encerrar e Transferir, porque o morph chega com o modal ainda aberto ou já fechado?; (b) Desfazer clicado no toast (`ui-toast popover="manual"`), porque o toast fecha antes do morph?; (c) aba do navegador escondida, que deve pular sem erro no console (especificação de View Transitions); (e) **o toast que nasce da própria ação** (Encerrar, Transferir, apagar nota, remover etiqueta abrem um toast de 6 a 8 s): ele já está `:popover-open` quando a Fila, a página da conversa e os chips redesenham? Se estiver, nem a saída anima, e um toast qualquer aberto (outra ação, alerta) bloqueia toda animação de lista; (d) o custo de 150 a 200 cards com nome de transição (`FilaDe150ComConversaLonga` mais factory). Para cada um, liberar a transição só de passagem (`skipTransition` desligado localmente).

**Critérios de aceite:**
- [x] Os cinco casos respondidos, com o que se viu no Chrome, numa seção "Resultado da prova (tarefa 7)" acrescentada ao `tasks/plan.md`
- [x] Se (a), (b) ou (e) não animarem: as saídas possíveis (sem remendar o vendor) vão à sessão principal, que pergunta ao dono antes das tarefas 9 a 11. As tarefas 8, 10 e 11 seguem de qualquer jeito: o estado final fica certo sem animação
- [x] Nenhuma mudança da prova entra na `main`

**Verificação:** gravação de desempenho do DevTools para (d); console limpo em (c).
**Testes que mudam:** nenhum.
**Depende de:** PR 1
**Arquivos:** nenhum na entrega (`tasks/plan.md` recebe o resultado)
**Tamanho:** S

## Tarefa 8: Regra do servidor: a Fila anima de 1 a 20 mudanças [doubt] [testes]

**Descrição:** (item 10, regra liberada pelo dono) uma classe pura em `app/Support` conta as mudanças entre a lista desenhada antes (`Queue::$drawnIds`, `#[Locked]`, gravada no `render` na ordem de `$data['list']`; os encerrados recentes não entram e não têm nome de transição) e a nova: cards que entraram, que saíram e que trocaram de posição (fora da maior subsequência que manteve a ordem, LIS). `Queue::render` só deixa a transição correr com **1 a 20 mudanças**. Pula no primeiro desenho, sem mudança (abrir ticket, selo que zera) e com mais de 20. Vale para tudo: tempo real, Encerrar, Transferir, Desfazer, Reabrir, aba, busca, etiqueta e ordem. Tirar `$animate` e `$arriving` do `SkipsUnseenTicketEvents` se a regra nova cobrir os mesmos casos. Manter todo `skipRender` de economia (evento que não muda a Fila não redesenha).

**Critérios de aceite:**
- [x] Chegada em tempo real, Encerrar, Transferir, Desfazer e Reabrir com até 20 mudanças: o servidor não pula a transição
- [x] Primeiro desenho, re-render sem mudança e mais de 20 mudanças: pula
- [x] Nenhuma consulta a mais por evento (a conta usa os ids que a Fila já tem); `QueueRenderCountTest` e `InboxQueryCountTest` verdes

**Verificação:**
- [x] `php artisan test --filter "InboxMotion|Queue|ListChange"`, depois a suíte inteira
- [ ] Chrome: duas abas (dois usuários), uma encerra e a outra vê o card sair

**Testes que mudam:** `tests/Feature/Livewire/InboxMotionTest.php`. O `test_abrir_ticket_trocar_aba_e_buscar_nao_animam` se inverte na parte da Fila (trocar aba ou buscar com poucas mudanças anima) e vira data provider por ação: anima/pula. `test_a_mensagem_que_chega_anima_a_fila` entra no provider. Os testes da conversa não mudam. Teste unitário novo da contagem, com data provider (entrou, saiu, subiu do fim ao topo = 1, 21 mudanças, nenhuma). O `revisor-de-testes` confere se algum teste de `$arriving` perde prova de regra.
**Depende de:** 7
**Arquivos:** `app/Support/ListChange.php` (nome sugerido), `app/Livewire/Inbox/Queue.php`, `app/Livewire/Inbox/Concerns/SkipsUnseenTicketEvents.php`, `tests/Feature/Livewire/InboxMotionTest.php`, `tests/Unit/ListChangeTest.php`
**Tamanho:** M

## Tarefa 9: Card que entra, sai e volta; vazio que sobe

**Descrição:** (itens 10, 13 e 24) CSS das View Transitions da `.vt-queue-list`, com `view-transition-class` nos cards (sem seletor por id): o card que muda de lugar desliza (`--duration-fast`, `--ease-out`); o que sai (só o lado velho) encolhe em `scaleY` e opacidade, sem animar altura; o que volta no Desfazer faz o inverso, para o mesmo lugar. O `x-empty-state` sobe (translateY e opacidade, `@starting-style`) depois do colapso (atraso = `--duration-fast`), em toda tela: o dono decidiu "em tudo". Trocar os 200 ms soltos que sobrarem por token (não sobrou nenhum fora do token e do `x-collapse` do compositor, exceção registrada). Decisões do dono de 13/12 sobre a prova da tarefa 7 (ver "Resultado da prova" em `tasks/plan.md`): (1) o toast das ações só abre depois que a View Transition da Fila termina (`resources/js/view-transition-guard.js`, sem mexer no vendor; sem transição, em reduced-motion ou com a aba escondida abre na hora); (2) só os cards à vista na rolagem da Fila (mais 160 px de margem) recebem `view-transition-name`, os de fora trocam sem animar. Entra também o fade de saída do menu "Copiar" da seleção e do menu de ações da mensagem (o `x-bind:class` agora segue o `open`).

**Critérios de aceite:**
- [x] Encerrar e Desfazer (Chrome, dev, 187 cards): o card sai (`vt-card-sai`) e volta (`vt-card-volta`), os vizinhos deslizam. Transferir e Reabrir usam o mesmo caminho (o Reabrir da aba Encerrados não anima a lista, que não tem cards nomeados); mudança de ordem passa de 20 mudanças e pula, por regra da tarefa 8. Chegada em tempo real com duas abas: não conferida (anotada nas dúvidas)
- [x] O último card colapsa e o vazio sobe; busca sem resultado e filtro também mostram o vazio subindo (opacidade 0 por 200 ms, sobe e aparece em ~200 ms; com reduced-motion aparece na hora)
- [x] A rolagem nunca trava durante a animação (`::view-transition { pointer-events: none }` continua)
- [x] O toast da ação abre no fim da transição (Encerrar: toast 1 ms depois do `finished`; Desfazer igual); só ~9 de 187 cards recebem nome; `ready` ~1,03 s (antes 1,4 a 1,8 s com 189 nomeados; o piso do Chrome sem GPU é ~1,0 s)
- [x] Menu "Copiar" faz fade de saída (opacidade 1 para 0 em ~200 ms, depois `display: none`); o menu de ações da mensagem recebeu a mesma correção, não testável nos tickets de carga (somente leitura)

**Verificação:**
- [x] Chrome: Encerrar, Desfazer, Reabrir; buscar até esvaziar; reduced-motion (toast na hora, sem transição, vazio presente). Falta a conferência com duas abas (chegada em tempo real) no checkpoint C
- [ ] Aba do navegador escondida durante uma chegada: ao voltar, a Fila está certa e o console limpo (o MCP não reproduz aba escondida: conferência manual do dono)
- [x] `node --test tests/js` verde (756), com `tests/js/view-transition-guard.test.mjs` novo

**Testes que mudam:** só JS: `tests/js/view-transition-guard.test.mjs` (margem de visibilidade e espera do toast). O servidor é da tarefa 8; o resto é CSS.
**Depende de:** 7 (caso e) e 8
**Arquivos:** `resources/css/app.css`, `resources/js/view-transition-guard.js` (novo), `resources/js/app.js`, `resources/views/livewire/inbox/transcript.blade.php` (menus), `tests/js/view-transition-guard.test.mjs` (novo). `queue-card.blade.php` e `empty-state.blade.php` não mudaram: a classe de transição e o vazio ficaram no CSS.
**Tamanho:** M

### Checkpoint C (tarefas 7 a 9)
- [ ] `php artisan test --parallel` verde; `node --test tests/js` verde
- [ ] `vendor/bin/phpstan analyse` e `vendor/bin/pint --test` sem diferença
- [ ] `npm run build` sem erro (com o Vite dev desligado)
- [ ] `conferente-visual` (claro e escuro) em cada item tocado, nas 6 situações do SPEC: normal; reduced-motion; lista longa; 390 px e 1280 px; só teclado; interromper no meio (clicar de novo, trocar de tela, chegar evento). Console sem erro
- [ ] `auditor-desempenho` na Fila com 200 cards e chegada em tempo real: FPS na rolagem e na animação, nenhuma long task acima de 50 ms causada pela animação, custo do teto de 20; CLS do esqueleto da tarefa 6 (SPEC §6); relatório em arquivo

## Tarefa 10: Nota apagada sai e volta ao lugar [doubt] [testes]

**Descrição:** (item 13) apagar a própria nota (`TranscriptPage::deleteNote`) deixa a página viva rodar a transição, e a nota sai (lado velho, como o card). O "Desfazer" (`Transcript::restoreNote`, no casco, que sempre pula) precisa fazer a página que contém a nota redesenhar **com** transição, para ela voltar ao mesmo lugar. Cuidado: o casco não tem bolha com nome; quem anima é a página, então o caminho é o evento que o casco já manda à página. A nota precisa de `wire:transition` com nome estável (id).

**Critérios de aceite:**
- [x] Apagar a nota: ela sai com movimento; Desfazer: volta ao mesmo lugar com o movimento inverso
- [x] Nenhuma outra renderização da conversa passa a animar (`loadOlder`, status de mensagem e abrir continuam pulando)

**Verificação:**
- [x] `php artisan test --filter "InboxMotion|InboxNotesTranscript|TranscriptPage"`
- [x] Chrome: apagar e desfazer com o teclado (foco no Desfazer do toast); o toast já espera a transição (guarda da tarefa 9), então a nota sai com movimento e o toast abre depois

**Testes que mudam:** `InboxMotionTest` ganha os cenários "apagar nota anima", "restaurar nota anima a página" e "status não anima" no data provider da conversa. `InboxNotesTranscriptTest` não muda (o estado já é provado).
**Depende de:** 7, 9
**Arquivos:** `app/Livewire/Inbox/TranscriptPage.php`, `app/Livewire/Inbox/Transcript.php`, `resources/views/livewire/inbox/timeline.blade.php` (ou a view da nota), `tests/Feature/Livewire/InboxMotionTest.php`
**Tamanho:** M

## Tarefa 11: Etiqueta removida sai e volta ao lugar [testes]

**Descrição:** (item 13) nos chips de etiqueta da conversa (`TicketTags`) e do contato (`ContactCard`): remover anima a saída, e o Desfazer (`undo-ticket-tag`, `undo-contact-tag`) devolve o chip ao mesmo lugar. Os chips ganham `wire:transition` com nome estável. Os dois componentes pulam a transição em todo outro render (hoje não chamam `skipTransition`, então qualquer render com nome animaria).

**Critérios de aceite:**
- [x] Remover e desfazer, nas duas listas: sai e volta ao mesmo lugar
- [x] Adicionar, renomear (evento `tags.changed`) e abrir os detalhes não animam

**Verificação:**
- [x] `php artisan test --filter "TicketTags|ContactCard|ContactTags"`
- [x] Chrome: detalhes da conversa no desktop e na folha do celular (o toast da remoção espera a transição, guarda da tarefa 9; só vale se houver `[wire:transition]` na tela)

**Testes que mudam:** um data provider novo por componente (ação → pula/não pula), no teste que já cobre o componente (`tests/Feature/Livewire/ContactCardTagsTest.php` e o de `TicketTags`); o `revisor-de-testes` indica o arquivo.
**Depende de:** 7 (caso e), 9
**Arquivos:** `app/Livewire/Inbox/TicketTags.php`, `app/Livewire/Contacts/ContactCard.php`, a view dos chips (`grep -rn "undo-ticket-tag\|tag-chip" resources/views`), `tests/Feature/Livewire/ContactCardTagsTest.php`
**Tamanho:** M

## Tarefa 12: Setores e Motivos sobem e descem com movimento [testes]

**Descrição:** (item 10) Subir e Descer deslizam por FLIP no cliente (`keep-row-focus.js`), não por View Transition: o `wire:transition` por linha e o `skipTransitionUnlessMoved` saíram porque a transição travava o clique durante a animação. O hook `morph` do Livewire mede as linhas, o morph reordena e a Web Animations anima do lugar antigo até o novo (`--duration-fast`, `--ease-out`); resposta no meio da animação parte da posição visual; reduced-motion não anima. O foco continua no botão Subir/Descer (também se cair em `#conteudo`).

**Critérios de aceite:**
- [x] Subir e descer: as duas linhas trocam de lugar deslizando; o foco segue a linha
- [x] Editar nome, ativar/desativar e criar não animam

**Verificação:**
- [x] `php artisan test --filter "Closing|Sectors"`
- [x] Chrome: só teclado (Tab até Descer, Enter várias vezes rápido)

**Testes que mudam:** os testes de pula/não pula no `ClosingPageTest` e no `SectorsPageTest` saíram (o servidor não decide mais); `tests/js/keep-row-focus.test.mjs` ganhou o FLIP (cálculo, retarget, reduced-motion, respostas com latência).
**Depende de:** 9
**Arquivos:** `app/Livewire/Settings/Sectors.php`, `app/Livewire/Settings/Closing.php`, `resources/views/livewire/settings/sectors.blade.php`, `resources/views/livewire/settings/closing.blade.php`, `tests/Feature/Livewire/ClosingPageTest.php`
**Tamanho:** M

### Checkpoint D (tarefas 10 a 12; fecha a PR 2)
- [ ] `php artisan test --parallel` verde; `node --test tests/js` verde
- [ ] `vendor/bin/phpstan analyse` e `vendor/bin/pint --test` sem diferença
- [ ] `npm run build` sem erro (com o Vite dev desligado)
- [ ] `conferente-visual` (claro e escuro) em cada item tocado, nas 6 situações do SPEC: normal; reduced-motion; lista longa; 390 px e 1280 px; só teclado; interromper no meio (clicar de novo, trocar de tela, chegar evento). Console sem erro
- [ ] Fecha a PR 2: `revisor` (Opus, com `doubt-driven-development` nas tarefas [doubt]) → PR → merge com o CI verde → pré-release `v0.12.0-rc.2` → staging pela tela Configuração › Sistema → `conferente-visual` no staging

---

# PR 3: Navegação (M6), `v0.12.0-rc.3`

## Tarefa 13: Primeiro acesso: direção do slide

**Descrição:** (item 09; pergunta em aberto 1, escrita para a recomendação) cada passo é uma troca de página pelo `wire:navigate`. O conteúdo do passo ganha `wire:transition.navigate`. Uma função pura em `resources/js/slide-direction.js` decide a direção a partir do evento `livewire:navigate` (`history: true` = voltar) e marca a raiz para o CSS: avançar entra da direita, voltar do navegador entra da esquerda. Sem botão novo. Translate e opacidade, `--duration-medium`.

**Critérios de aceite:**
- [x] Avançar (Empresa → Segmento → Canal) entra da direita; o voltar do navegador entra da esquerda
- [x] O título "Passo N de 3" continua sendo anunciado; reduced-motion troca seco

**Verificação:**
- [x] `node --test tests/js/slide-direction.test.mjs`
- [x] Chrome **local**, com banco novo (o staging já concluiu o setup e dá 404)

**Testes que mudam:** novo `tests/js/slide-direction.test.mjs`, com data provider (avançar, voltar pelo histórico, recarregar).
**Depende de:** PR 1
**Arquivos:** `resources/js/slide-direction.js`, `resources/js/app.js`, `resources/css/app.css`, `resources/views/livewire/setup/first-steps.blade.php`, `tests/js/slide-direction.test.mjs`
**Tamanho:** M

## Tarefa 14: Celular: Fila ↔ conversa desliza [doubt] [testes]

**Descrição:** (item 09; pergunta em aberto 2, escrita para a recomendação) `Inbox::render` deixa de pular sempre. Abrir conversa (`select`, `open` pelo `?ticket=`, `goBack`) manda `transition(type: 'forward')`; `deselect` manda `'backward'`; todo o resto pula. A coluna da conversa ganha nome de transição. O CSS só anima abaixo de `lg` (`html:active-view-transition-type(forward|backward)` dentro de `@media (max-width: 63.999rem)`); no desktop a animação é `none`. O voltar do sistema (`inbox-history.js` → `deselect`) já passa pelo mesmo caminho. A folha de detalhes e o arraste não mudam. Atenção: abaixo de `lg`, quem esconde a Fila é o navegador (`x-bind:class="hiddenWhenOpen"` na raiz da Fila, via `ticket-details.js`), não o servidor; a troca precisa cair dentro do update da View Transition, senão a Fila some antes ou depois do slide. Conferir também se o morph do `Inbox` nomeia elementos de componentes filhos (a Fila tem os próprios nomes).

**Critérios de aceite:**
- [x] No celular, abrir a conversa entra da direita; o voltar (botão ou gesto/voltar do sistema) sai para a direita
- [x] No desktop nada se move a mais; a folha de detalhes e o arraste continuam iguais
- [x] Abrir a conversa enquanto a Fila anima uma chegada termina com as duas telas certas

**Verificação:**
- [x] `php artisan test --filter "InboxMotion|Inbox"`
- [x] Chrome a 390 px com toque emulado: abrir, voltar pelo botão, voltar pelo histórico; a 1280 px: trocar de conversa

**Testes que mudam:** `InboxMotionTest`: `test_abrir_ticket_trocar_aba_e_buscar_nao_animam` deixa de afirmar que o `Inbox` pula no `select`; data provider novo para o `Inbox` (select → forward, deselect → backward, `$refresh` e ações → pula), conferido por `effects['transition']`.
**Depende de:** PR 1 (e a tarefa 8, se a PR 2 já entrou: o mesmo arquivo de teste)
**Arquivos:** `app/Livewire/Inbox/Inbox.php`, `resources/views/livewire/inbox/inbox.blade.php`, `resources/js/ticket-details.js` (se a Fila precisar esconder dentro do update), `resources/css/app.css`, `tests/Feature/Livewire/InboxMotionTest.php`
**Tamanho:** M

### Checkpoint E (tarefas 13 e 14; fecha a PR 3)
- [ ] `php artisan test --parallel` verde; `node --test tests/js` verde
- [ ] `vendor/bin/phpstan analyse` e `vendor/bin/pint --test` sem diferença
- [ ] `npm run build` sem erro (com o Vite dev desligado)
- [ ] `conferente-visual` (claro e escuro) em cada item tocado, nas 6 situações do SPEC: normal; reduced-motion; lista longa; 390 px e 1280 px; só teclado; interromper no meio (clicar de novo, trocar de tela, chegar evento). Console sem erro
- [ ] Fecha a PR 3: `revisor` (Opus, com `doubt-driven-development` nas tarefas [doubt]) → PR → merge com o CI verde → pré-release `v0.12.0-rc.3` → staging pela tela Configuração › Sistema → `conferente-visual` no staging

---

# PR 4: Campos (M8), `v0.12.0-rc.4`

## Tarefa 15: Regra de senha exposta e avaliada no navegador [testes]

**Descrição:** (item 17, uma fonte só) uma classe em `app/Support` (nome sugerido `PasswordRequirements`) lê `Password::default()->appliedRules()` e devolve a lista de requisitos ligados (tamanho mínimo, maiúscula e minúscula, letra, número, símbolo). Confirmar a API do `appliedRules()` no Laravel 13 pelo Context7 antes. `resources/js/password-rules.js` (função pura) avalia uma senha contra essa lista, com as mesmas classes Unicode do Laravel. A fixture `tests/js/fixtures/password-samples.json` (senha → requisitos atendidos) é lida pelos dois testes.

**Critérios de aceite:**
- [x] Produção: 12 caracteres, maiúscula e minúscula, letra, número e símbolo; fora da produção: 8 caracteres (o que `Password::default()` vale)
- [x] Para toda senha da fixture, o JS e o validador do Laravel concordam em cada requisito

**Verificação:**
- [ ] `php artisan test --filter PasswordDefaults`; `node --test tests/js/password-rules.test.mjs`

**Testes que mudam:** `tests/Feature/Auth/PasswordDefaultsTest.php` ganha um data provider por ambiente (produção e fora) com os requisitos expostos, e outro que valida cada amostra da fixture no Laravel. Novo `tests/js/password-rules.test.mjs` com a mesma fixture.
**Depende de:** PR 1
**Arquivos:** `app/Support/PasswordRequirements.php`, `resources/js/password-rules.js`, `tests/js/fixtures/password-samples.json`, `tests/Feature/Auth/PasswordDefaultsTest.php`, `tests/js/password-rules.test.mjs`
**Tamanho:** M

## Tarefa 16: Lista de requisitos ao vivo na Segurança e em Usuários [doubt]

**Descrição:** (item 17, texto e função novos aprovados; pergunta em aberto 3, escrita para a recomendação) componente `x-password-rules` (desenha a lista que a tarefa 15 expõe) com `Alpine.data` que usa `password-rules.js`. Cada requisito mostra o estado por ícone **e** texto (nunca só cor); a marca entra com movimento curto (`--duration-fast`). Uma região `aria-live="polite"` diz o resumo ("3 de 5 requisitos atendidos") só quando o número muda, não a cada tecla. O erro do servidor ocupa o lugar da lista, sem empurrar o layout. Usar em Configurações › Segurança (senha nova) e em Usuários (senha de quem é criado e "Nova senha" ao editar). O `Install` fica fora. O servidor continua validando.

**Critérios de aceite:**
- [x] Os requisitos marcam enquanto a pessoa digita e são exatamente os do servidor no ambiente
- [x] O leitor de tela ouve uma vez por mudança de estado; o foco fica no campo
- [x] Senha recusada pelo servidor: o erro aparece no lugar da lista, com movimento, sem pular o formulário

**Verificação:**
- [x] `php artisan test --filter "Security|Users|SessoesEncerradas"` (nada muda no servidor)
- [ ] Chrome com o leitor de tela (NVDA ou o painel de acessibilidade do DevTools); só teclado; 390 px

**Testes que mudam:** nenhum (comportamento novo só no navegador, provado pela tarefa 15).
**Depende de:** 15
**Arquivos:** `resources/views/components/password-rules.blade.php`, `resources/js/app.js`, `resources/views/pages/settings/⚡security.blade.php`, `resources/views/livewire/settings/users.blade.php`
**Tamanho:** M

## Tarefa 17: Telefone com aviso de formato ao vivo [testes]

**Descrição:** (item 17) `resources/js/phone-hint.js` (função pura) espelha `PhoneFormat::toWaId`: vazio, incompleto, nacional válido (mostra como fica, "(16) 99999-9999"), internacional (`+`) válido, inválido. O campo "Ou um telefone novo" da Nova conversa mostra o aviso ao vivo abaixo do campo (`aria-live="polite"`, só quando o estado muda). O erro do servidor (`test_telefone_invalido_mostra_erro_no_campo`) ocupa o lugar do aviso, sem empurrar o formulário. A fixture `tests/js/fixtures/phone-samples.json` é lida pelos dois testes. Registro no `app.js`: uma linha.

**Critérios de aceite:**
- [x] O aviso diz o formato enquanto a pessoa digita, e o veredito bate com `PhoneFormat::toWaId` em toda amostra da fixture
- [x] O erro do servidor aparece no lugar do aviso; o leitor de tela ouve uma vez por mudança de estado

**Verificação:**
- [x] `node --test tests/js/phone-hint.test.mjs`; `php artisan test --filter "PhoneFormat|NewConversation"`
- [x] Chrome: número nacional, com zero de tronco, com `+`, curto demais; leitor de tela; 390 px

**Testes que mudam:** `tests/Unit/PhoneFormatTest.php` ganha um data provider que lê a fixture (válido/inválido de `toWaId`); novo `tests/js/phone-hint.test.mjs` com a mesma fixture.
**Depende de:** PR 1
**Arquivos:** `resources/js/phone-hint.js`, `resources/views/livewire/inbox/new-conversation.blade.php`, `tests/js/fixtures/phone-samples.json`, `tests/js/phone-hint.test.mjs`, `tests/Unit/PhoneFormatTest.php`
**Tamanho:** M

## Tarefa 18: Erro do campo entra com movimento

**Descrição:** (item 17, "o erro que já existe entra com movimento") o `flux:error` do app inteiro (`[data-flux-error]`) entra com opacidade e translateY curto (`@starting-style`, `--duration-fast`, `--ease-out`). Só CSS. Nos campos de senha e telefone (tarefas 16 e 17), o erro já ocupa o lugar do aviso; nos outros, a linha do erro continua abrindo espaço como hoje: reservar espaço seria mudar o layout.

**Critérios de aceite:**
- [x] Erro de validação em qualquer formulário entra com movimento, sem piscar; reduced-motion: aparece seco
- [x] O foco e o anúncio do erro (como hoje) não mudam

**Verificação:**
- [x] Chrome: Usuários (e-mail repetido), Contatos (telefone vazio), Segurança (senha atual errada), só teclado

**Testes que mudam:** nenhum.
**Depende de:** 1
**Arquivos:** `resources/css/app.css`
**Tamanho:** XS

### Checkpoint F (tarefas 15 a 18; fecha a PR 4)
- [ ] `php artisan test --parallel` verde; `node --test tests/js` verde
- [ ] `vendor/bin/phpstan analyse` e `vendor/bin/pint --test` sem diferença
- [ ] `npm run build` sem erro (com o Vite dev desligado)
- [ ] `conferente-visual` (claro e escuro) em cada item tocado, nas 6 situações do SPEC: normal; reduced-motion; lista longa; 390 px e 1280 px; só teclado; interromper no meio (clicar de novo, trocar de tela, chegar evento). Console sem erro
- [ ] `auditor-seguranca` olha a 15 (regra de senha exposta à tela: só os requisitos, nada de configuração além disso)
- [ ] Fecha a PR 4: `revisor` (Opus, com `doubt-driven-development` nas tarefas [doubt]) → PR → merge com o CI verde → pré-release `v0.12.0-rc.4` → staging pela tela Configuração › Sistema → `conferente-visual` no staging

---

# PR 5: Números, tema e documentação (M3, M7), `v0.12.0-rc.5`

## Tarefa 19: Contador nos cartões de métrica

**Descrição:** (item 03) `resources/js/count-to.js` (puro): separa prefixo, número pt-BR e sufixo; interpola em até `--duration-medium`; retoma do valor atual se o valor muda no meio (retarget); aplica teto (99+, 9+). Conta só com prefixo e sufixo iguais (pergunta em aberto 4, escrita para a recomendação); senão troca seco. `resources/js/motion.js` (novo, reaproveitado na 21 e na 22) lê o reduced-motion e o token em ms. O `x-stat` mostra o número animado `aria-hidden` com `tabular-nums` e o valor final em `sr-only`; o valor novo chega por atributo, que o morph atualiza. Relatórios (troca de período) e Equipe (cartões numéricos; "Online agora", que é slot Alpine, fica como está).

**Critérios de aceite:**
- [x] O número conta até o valor novo em até 360 ms, sem a largura tremer
- [x] O leitor de tela lê só o valor final, uma vez
- [x] "—", duração com troca de unidade e reduced-motion trocam seco

**Verificação:**
- [x] `node --test tests/js/count-to.test.mjs`
- [x] Chrome: Relatórios trocando período rápido (retarget), Equipe ao vivo; leitor de tela

**Testes que mudam:** novo `tests/js/count-to.test.mjs` com data provider (início, fim, meio, retarget, 99+, 9+, "87,5%", "1.234", "—", unidade diferente).
**Depende de:** PR 1
**Arquivos:** `resources/js/count-to.js`, `resources/js/motion.js`, `resources/js/app.js`, `resources/views/components/stat.blade.php`, `tests/js/count-to.test.mjs`
**Tamanho:** M

## Tarefa 20: Contador nos selos [doubt]

**Descrição:** (item 03, também nos selos) reaproveitar o `count-to` no selo de não lidas (`x-unread-badge`, teto 99+, já tem `sr-only`), no selo de SLA do menu (`navigation/queue-item.blade.php`, o `aria-label` fica com o valor final) e no sino (`alerts/bell.blade.php`, teto 9+, `aria-hidden`). O selo que nasce (0 → N) entra; o que some (N → 0) sai; quem decide é o Blade de hoje. O "(N)" do título da aba não anima.

**Critérios de aceite:**
- [x] Os três selos contam até o valor novo; 99+ e 9+ continuam valendo
- [x] Nenhum anúncio extra: o leitor de tela ouve o selo como hoje (valor final)
- [x] Uma rajada de eventos (5 mensagens em 1 s) termina no número certo, sem tremer

**Verificação:**
- [x] `php artisan test --filter "Bell|QueueItem|UnreadTitle|InboxQueueCard"` (nada muda no servidor)
- [x] Chrome com duas abas mandando mensagens; leitor de tela no menu e no card

**Testes que mudam:** nenhum (a lógica é a da 19).
**Depende de:** 19
**Arquivos:** `resources/views/components/unread-badge.blade.php`, `resources/views/livewire/navigation/queue-item.blade.php`, `resources/views/livewire/alerts/bell.blade.php`
**Tamanho:** S

### Checkpoint G (tarefas 19 e 20)
- [ ] `php artisan test --parallel` verde; `node --test tests/js` verde
- [ ] `vendor/bin/phpstan analyse` e `vendor/bin/pint --test` sem diferença
- [ ] `npm run build` sem erro (com o Vite dev desligado)
- [ ] `conferente-visual` (claro e escuro) em cada item tocado, nas 6 situações do SPEC: normal; reduced-motion; lista longa; 390 px e 1280 px; só teclado; interromper no meio (clicar de novo, trocar de tela, chegar evento). Console sem erro

## Tarefa 21: Tema em círculo a partir do botão

**Descrição:** (item 14) `resources/js/theme-reveal.js`: a troca de `$flux.appearance` roda dentro de `document.startViewTransition`, com a raiz nomeada só durante a troca (`html.theme-reveal`; a raiz continua `view-transition-name: none` fora disso). O novo tema se revela com `clip-path: circle()` a partir do ponto do clique; pelo teclado (`detail === 0`), do centro do controle. Função pura `revealOrigin` (ponto e raio até o canto mais distante). Entradas: os rádios de Configurações › Aparência e o `appearance-switcher` do menu do usuário, incluindo "Sistema" quando muda o tema efetivo. Sem suporte a View Transitions ou com reduced-motion, troca seca.

**Critérios de aceite:**
- [x] Claro ↔ escuro se revela em círculo a partir do controle clicado; no teclado, do centro dele
- [x] Trocar enquanto a Fila anima termina com o tema certo e a Fila certa
- [x] Sem suporte (ou reduced-motion): troca seca, como hoje

**Verificação:**
- [x] `node --test tests/js/theme-reveal.test.mjs`
- [x] Chrome: as duas entradas, com mouse e teclado; emular reduced-motion

**Testes que mudam:** novo `tests/js/theme-reveal.test.mjs` com data provider (clique, teclado, canto da tela, tela estreita).
**Depende de:** 19 (`motion.js`)
**Arquivos:** `resources/js/theme-reveal.js`, `resources/js/app.js`, `resources/css/app.css`, `resources/views/components/appearance-switcher.blade.php`, `resources/views/pages/settings/⚡appearance.blade.php`, `tests/js/theme-reveal.test.mjs`
**Tamanho:** M

## Tarefa 22: Cor do sistema com fade e tema pela paleta

**Descrição:** (item 14) em `accent-color.js`, o `changed()` (Configurações › Empresa) aplica a cor dentro de uma View Transition da raiz com fade curto (`--duration-fast`); sem suporte, aplica direto, como hoje. A troca de tema pela paleta de comandos (`command-palette.js:159`, `Flux.dark`) passa pelo `theme-reveal`, com o círculo a partir do centro da tela.

**Critérios de aceite:**
- [x] A cor do sistema troca com um fade; o `theme-color` do navegador acompanha (comportamento de hoje)
- [x] A paleta troca o tema em círculo a partir do centro
- [x] Voltar do navegador depois de trocar a cor continua restaurando a cor atual (regra de hoje do `accent-color.js`)

**Verificação:**
- [x] `node --test tests/js/accent-color.test.mjs tests/js/command-palette.test.mjs`
- [x] Chrome: Empresa (cada cor), paleta (Ctrl+K → tema), reduced-motion

**Testes que mudam:** `tests/js/accent-color.test.mjs` só se o `changed()` mudar de assinatura (o ambiente do node não tem `startViewTransition`: o caminho sem suporte é o testado).
**Depende de:** 21
**Arquivos:** `resources/js/accent-color.js`, `resources/js/command-palette.js`, `resources/css/app.css`
**Tamanho:** S

## Tarefa 23: Documentação: `DESIGN.md` › Motion

**Descrição:** reescrever a seção `## Motion` do `DESIGN.md` (não criar `MICROINTERACTIONS.md`), com a fonte de cada afirmação: os tokens (`app.css`) e quando usar cada um; o reduced-motion (o que some e o que fica); onde cada padrão vive e como reaproveitar (`press-feedback`, `tab-indicator`, `count-to`, `motion`, `slide-direction`, `theme-reveal`, `password-rules`, `phone-hint`, `x-password-rules`, `x-loading-region`, `x-empty-state`); a regra do servidor das View Transitions (1 a 20 mudanças, quem pula e por quê); e as exceções (as da pergunta em aberto 5, conforme a resposta do dono; o `clip-path` do tema; o "(N)" do título). Linhas até ~125 caracteres, como o resto do arquivo.

**Critérios de aceite:**
- [x] Toda afirmação da seção bate com o código (conferir arquivo por arquivo)
- [x] Quem for animar algo novo acha o token e o padrão a reaproveitar sem ler o código

**Verificação:** `revisor` confere a seção contra o diff das PRs 1 a 5. (Revisão da PR 5 achou afirmações falsas; corrigidas no commit "correções da revisão da PR 5": exceções de propriedade, duração sem token e `sheet-drag.js` agora listadas.)
**Testes que mudam:** nenhum.
**Depende de:** 1 a 22
**Arquivos:** `DESIGN.md`
**Tamanho:** S

### Checkpoint H (tarefas 21 a 23; fecha a PR 5)
- [ ] `php artisan test --parallel` verde; `node --test tests/js` verde
- [ ] `vendor/bin/phpstan analyse` e `vendor/bin/pint --test` sem diferença
- [ ] `npm run build` sem erro (com o Vite dev desligado)
- [ ] `conferente-visual` (claro e escuro) em cada item tocado, nas 6 situações do SPEC: normal; reduced-motion; lista longa; 390 px e 1280 px; só teclado; interromper no meio (clicar de novo, trocar de tela, chegar evento). Console sem erro
- [ ] Todos os critérios de aceite do SPEC (M0 a M8) conferidos; regra global do item 12 (interromper) passada em cada item
- [ ] Fecha a PR 5: `revisor` (Opus, com `doubt-driven-development` nas tarefas [doubt]) → PR → merge com o CI verde → pré-release `v0.12.0-rc.5` → staging pela tela Configuração › Sistema → `conferente-visual` no staging
