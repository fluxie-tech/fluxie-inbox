Source spec: SPEC.md

# Plano: Microinterações (movimento sem mudar o design)

12 itens do SPEC (01, 02, 03, 07, 09, 10, 12, 13, 14, 16, 17, 24) nos módulos M0 a M8, em **23 tarefas** e **5 PRs** (`tasks/todo.md`). Skills por tarefa: `incremental-implementation` + `frontend-ui-engineering` + `test-driven-development`; conferir com `browser-testing-with-devtools` e `accessibility-engineering`; `doubt-driven-development` nas tarefas marcadas [doubt] (vai no pedido ao `revisor`); `code-review-and-quality` antes de cada PR.

Marcas: **[testes]** = muda comportamento coberto por teste, chamar o `revisor-de-testes` antes de implementar. **[doubt]** = regra do servidor, concorrência ou acessibilidade delicada.

## Consultas feitas no planejamento

CodeGraph (`codegraph explore`):
- `Queue skipTransition Inbox Transcript TranscriptPage`: os quatro `render` e as regras de hoje.
- `AppServiceProvider Password::defaults`: a regra de senha (produção: 12, maiúscula e minúscula, letra, número, símbolo; fora: `Password::default()` cai em `min(8)`).
- `Queue render SkipsUnseenTicketEvents UndoesTicketChange Inbox::undo History Index skipTransition`: `$animate`, `$arriving` e o Desfazer.
- `StartConversation phone normalize PhoneNumber moveRow CloseReasons`: `MovesRows::moveRow` (Setores e Motivos) e `NewConversation::submit`.
- `NewConversation phone rules submit`, `ResolveTypedContact PhoneFormat` e `PhoneFormat toWaId WhatsAppNumber`: a regra do telefone (`PhoneFormat::toWaId`: 8 a 15 dígitos; sem `+`, 10 ou 11 dígitos ganham o 55).
- Sem resultado útil: `stat unread-badge loading-region empty-state disclosure conversation-skeleton` e `resources/js/app.js Alpine.data`. O CodeGraph não cobre Blade, CSS nem o registro do Alpine.

Grep e leitura, só para o que o CodeGraph não indexa: `app.css` (tokens nas linhas 67–70, botão na 137, reduced-motion nas 649–671, View Transitions nas 673–693), componentes Blade (`stat`, `unread-badge`, `loading-region`, `disclosure`, `chart-table`), os três `flux:radio.group variant="segmented"`, as telas de senha, `first-steps.blade.php`, `inbox-history.js`, `accent-color.js`, `⚡appearance.blade.php`, `appearance-switcher.blade.php` e `tests/Feature/Livewire/InboxMotionTest.php`. Leitura no vendor: `livewire/livewire` 4.4.11 (`SupportTransitions`, `transitionDomMutation` no `livewire.esm.js`), `livewire/flux` 2.22.0 (`toast/index.blade.php`) e `Password::appliedRules()` (Laravel 13.46).

## O que o código já tem (conferido)

- **View Transitions:** a Fila (`.vt-queue-list`, card com `wire:transition="card-ID"` em `queue-card.blade.php:20`) e a conversa (`.vt-talk-list`, bolha nova) já animam, **só quando chega mensagem**. Quem decide é o servidor: `Queue::render` chama `skipTransition()` se `$animate` está desligado (`SkipsUnseenTicketEvents` liga com `$arriving`). `Inbox::render`, `Transcript::render` e `History\Index::render` sempre pulam. `TranscriptPage::render` só anima a página viva quando o maior id cresce. O teste é o `InboxMotionTest` (`effects['transition']['skip']`).
- **Livewire 4.4.11:** `$this->transition(type: ...)` e `#[Transition(type:)]` existem. O `transitionDomMutation` **não anima** se houver `dialog:modal` aberto ou um `:popover-open` com conteúdo visível. **O toast do Flux é `popover="manual"`.** Por isso a tarefa 7 é uma prova antes do resto do M5.
- **Tokens:** `--duration-fast` 120, `--duration-base` 200, `--duration-slow` 320, `--ease-out`. Durações e curvas soltas (grep de 13/12, sem `debounce`/`throttle`/timers): 200 ms nas View Transitions (`app.css:681/683`); `ease-out` das folhas (`app.css` ~330–354) e do `sheet-drag.js`; `duration-200` no `disclosure` e no `chart-table`; `duration-150` com `cubic-bezier` próprio no sino, no compositor e nos menus da conversa; `duration-150` nas barras do áudio; `duration-300` na barra da restauração; `x-collapse.duration.200ms` no compositor; laços infinitos (brilho do esqueleto, `flow-pulse`).
- **Botão:** `[data-flux-button]:active` desce 1 px (`app.css:137`). Hipótese a confirmar no Chrome (tarefa 1): `:active` acende no Espaço, mas não no Enter.
- **Abas segmentadas:** Fila (`queue.blade.php:83`), Relatórios (`reports/index.blade.php:6`) e Densidade (`account/queue-density.blade.php:3`). A pílula é do próprio Flux e é redesenhada a cada morph.
- **Primeiro acesso:** não tem "Voltar" (nem método nem botão). Cada passo grava no servidor e faz `redirectRoute('primeiros-passos', navigate: true)`, uma troca de página pelo `wire:navigate`. Concluído o setup, a tela dá 404, então só se confere localmente, com banco novo.
- **Celular:** `inbox-history.js` tem os níveis 0 (Fila), 1 (conversa) e 2 (folha). O voltar do sistema chama `deselect`. A folha de detalhes já entra com animação e tem arraste próprio (`sheet-drag.js`).
- **Senha:** Segurança (`⚡security.blade.php`, `PasswordValidationRules`) e Usuários (`settings/users.blade.php:38`, "Senha" ou "Nova senha", `SaveUser` com `Password::default()`). **Não existe tela de redefinição** (o `LoginScreenTest` garante que não há "Esqueci minha senha"). O `Install` usa outra regra, `Password::min(12)`.
- **Selos:** não lidas (`unread-badge`, 99+, já com `sr-only`), SLA (`navigation/queue-item.blade.php:28`) e sino (`alerts/bell.blade.php:20`, 9+, `aria-hidden`).
- **`x-stat`** recebe número ("1.234"), percentual ("87,5%"), duração, "—" e, na Equipe, um slot Alpine ("Online agora").
- **Cenários:** `database/seeders/Cenarios/FilaDe150ComConversaLonga.php` dá 150 cards. Os 200 da medição saem de factory na máquina do auditor, sem commit.

## Decisões de arquitetura

1. **Tokens (M0): de → para.** O SPEC pede `--duration-fast` entre 150 e 220 ms e `--duration-medium` entre 220 e 360 ms. Os valores escolhidos mantêm o ritmo de hoje:

   | Hoje | Depois | Quem usa |
   |---|---|---|
   | `--duration-fast: 120ms` | `--duration-fast: 200ms` | botão (passa de 120 a 200 ms, agora com mola) |
   | `--duration-base: 200ms` | `--duration-fast` | View Transitions, saída da folha |
   | `--duration-slow: 320ms` | `--duration-medium: 320ms` | entrada da folha e do Histórico (mesmo valor: nada muda) |
   | `--ease-out` | `--ease-out` (igual) | tudo que entra ou sai |
   | — | `--ease-spring` (CSS `linear()`) | botão, indicador de aba, chevron |

   `base` e `slow` saem. O resto das durações soltas passa ao token nas tarefas 1, 2, 3 e 6. As exceções (folhas, `x-collapse`, laços infinitos) são a pergunta em aberto 5. Os "200 ms e 220 ms" do item 24 viram `--duration-fast`, com o vazio atrasado pelo colapso.
2. **Reduced-motion:** a regra global do `app.css` fica como está (zera animação e transição). Um padrão que precise de fade curto no reduced-motion o declara no próprio bloco `@media`. O retorno funcional (estado, foco, texto) nunca depende da animação. Os padrões em JS leem `matchMedia` por um helper só, `resources/js/motion.js`, criado na primeira tarefa que precisa dele (19) e reaproveitado na 21 e na 22.
3. **Quem decide se a Fila anima é o servidor.** O dono liberou "toda mudança da Fila". A Fila anima quando **de 1 a 20 cards** entram, saem ou trocam de posição na lista desenhada. A comparação é entre `Queue::$drawnIds` (`#[Locked]`, gravado no `render` na ordem de `$data['list']`) e a lista nova. Troca de posição é estar fora da maior subsequência que manteve a ordem (LIS): assim um card que sobe do fim ao topo conta 1, não 30. Pula a animação no primeiro desenho, quando nada se moveu (abrir um ticket só muda o destaque) e quando mais de 20 mudam. Aba, busca, etiqueta e ordem entram na mesma regra: poucas mudanças animam, troca em massa não. A conta fica numa classe pura de `app/Support` (teste unitário com data provider). `$animate` e `$arriving` saem se a regra nova cobrir os mesmos casos; os `skipRender` de economia ficam.
4. **Aba do navegador escondida:** a especificação de View Transitions já descarta `startViewTransition` com o documento `hidden`, rodando o update sem animar, e o Livewire engole a rejeição. Isso vira critério de verificação, não código (provado na tarefa 7).
5. **Lista de requisitos de senha, uma fonte só:** o servidor expõe `Password::default()->appliedRules()` por uma classe em `app/Support`. O componente desenha só os requisitos ligados, e o JS (`password-rules.js`) avalia cada um com as mesmas classes Unicode do Laravel (`\p{L}`, `\p{Ll}`/`\p{Lu}`, `\p{N}`, `\p{Z}|\p{S}|\p{P}`). Uma fixture só, `tests/js/fixtures/password-samples.json`, é lida pelo teste PHP e pelo `node --test`. Se as duas regras divergirem, um dos dois testes quebra. O telefone segue o mesmo modelo (`phone-samples.json`, contra `PhoneFormat::toWaId`).
6. **O erro do campo sem empurrar o layout:** no telefone e na senha, o erro do servidor ocupa o lugar do aviso ao vivo (mesmo espaço), em vez de abrir uma linha nova. Nos outros campos, o `flux:error` só ganha a entrada com movimento.
7. **Contador e leitor de tela:** o número visível que anima fica `aria-hidden`, e o valor final vai num `sr-only` (o `unread-badge` já faz assim). O que conta e o que troca seco é a pergunta em aberto 4.
8. **Indicador de aba:** um elemento do Blade que o morph preserva, movido por `transform` (translateX e scaleX, com a largura exata ajustada no fim, sem transição). A pílula do Flux só fica transparente quando o indicador está ativo, para nunca haver duas; sem JS, continua a do Flux. Uma diretiva só, `tab-indicator.js`, para as três telas.
9. **Tema:** `theme-reveal.js` dá um nome de transição à raiz só durante a troca (`html.theme-reveal`) e anima `clip-path: circle()` a partir do clique (ou do centro do botão, no teclado; do centro da tela, na paleta de comandos). Se outra View Transition estiver rodando, a nova a substitui: o navegador pula a anterior, que é o "cancela" do SPEC. A Cor do sistema usa a mesma raiz com fade (`--duration-fast`).

## PRs e entrega

Cada PR segue a autonomia "até o staging" (`.claude/commands/construir.md`): `implementador` (uma tarefa por chamada) → `revisor` (Opus) → PR → merge com o CI verde → pré-release → staging pela tela Configuração › Sistema → `conferente-visual` no staging. Para só em falha ou decisão nova.

| PR | Tarefas | Entrega | Pré-release |
|---|---|---|---|
| 1. Fundação (M0, M1, M2, M4) | 1–6 | tokens, botão com mola, chevrons, durações soltas no token, indicador de aba nas três telas, esqueleto com fade | `v0.12.0-rc.1` |
| 2. Listas (M5) | 7–12 | prova das View Transitions, regra nova da Fila, card que entra, sai e volta, vazio subindo, nota e etiqueta que voltam, Setores e Motivos | `v0.12.0-rc.2` |
| 3. Navegação (M6) | 13–14 | primeiro acesso e Fila ↔ conversa no celular | `v0.12.0-rc.3` |
| 4. Campos (M8) | 15–18 | requisitos de senha ao vivo (Segurança e Usuários), formato do telefone, erro do campo com movimento | `v0.12.0-rc.4` |
| 5. Números e tema (M3, M7) + documentação | 19–23 | contador em cartões e selos, tema em círculo, fade da cor, `DESIGN.md` › Motion | `v0.12.0-rc.5` |

As PRs 3 e 4 não dependem uma da outra, nem da 2 (só do M0). A ordem acima é a do SPEC. Release estável (`v0.12.0`) e produção só com pedido do dono.

## Lista de tarefas (detalhe em `tasks/todo.md`)

### PR 1: Fundação
- [ ] 1. Tokens de movimento e botão pressionado (M0 + 01) [testes]
- [ ] 2. Chevrons no mesmo token (07)
- [ ] 3. Durações e curvas soltas passam ao token (M0)
- [ ] Checkpoint A
- [ ] 4. Indicador de aba: diretiva e Fila (02) [doubt]
- [ ] 5. Indicador em Relatórios e Densidade (02)
- [ ] 6. Esqueleto → conteúdo com fade (16)
- [ ] Checkpoint B (fecha a PR 1)

### PR 2: Listas
- [x] 7. Prova: View Transitions com toast (o do Desfazer e o que nasce da ação), modal, aba escondida e 200 cards [doubt]
- [ ] 8. Regra do servidor: a Fila anima de 1 a 20 mudanças (10) [doubt] [testes]
- [ ] 9. Card que entra, sai e volta; vazio que sobe (10, 13, 24)
- [ ] Checkpoint C (`auditor-desempenho`)
- [ ] 10. Nota apagada sai e volta ao lugar (13) [doubt] [testes]
- [ ] 11. Etiqueta removida sai e volta ao lugar (13) [testes]
- [ ] 12. Setores e Motivos sobem e descem com movimento (10) [testes]
- [ ] Checkpoint D (fecha a PR 2)

### PR 3: Navegação
- [ ] 13. Primeiro acesso: direção do slide (09)
- [ ] 14. Celular: Fila ↔ conversa desliza (09) [doubt] [testes]
- [ ] Checkpoint E (fecha a PR 3)

### PR 4: Campos
- [ ] 15. Regra de senha exposta e avaliada no navegador (17) [testes]
- [ ] 16. Lista de requisitos ao vivo na Segurança e em Usuários (17) [doubt]
- [ ] 17. Telefone com aviso de formato ao vivo (17) [testes]
- [ ] 18. Erro do campo entra com movimento (17)
- [ ] Checkpoint F (fecha a PR 4)

### PR 5: Números, tema e documentação
- [ ] 19. Contador nos cartões de métrica (03)
- [ ] 20. Contador nos selos (03) [doubt]
- [ ] Checkpoint G
- [ ] 21. Tema em círculo a partir do botão (14)
- [ ] 22. Cor do sistema com fade e tema pela paleta (14)
- [ ] 23. Documentação: `DESIGN.md` › Motion
- [ ] Checkpoint H (fecha a PR 5)

## Riscos e mitigações

| Risco | Impacto | Mitigação |
|---|---|---|
| O Livewire pula a View Transition com um popover aberto, e o toast do Flux é popover. O Desfazer é clicado dentro do toast, e Encerrar, Transferir, apagar nota e remover etiqueta abrem um toast de 6 a 8 s; qualquer toast aberto pode bloquear toda animação de lista. | Alto (itens 10, 13, 24) | A tarefa 7 prova antes. Se o toast aberto bloquear, o card se move (o Desfazer funciona) mas sem animação, e a sessão principal leva ao dono as saídas que a prova achar (por exemplo, fechar o toast antes da requisição). Nada de remendar o vendor. |
| Encerrar e Transferir rodam num modal; com `dialog:modal` aberto o Livewire não anima. | Médio | Também na prova 7: o `modal-close` chega antes do morph? |
| Fila em tempo real se movendo sozinha; 200 cards com nome de transição. | Médio | Teto de 20 mudanças (tarefa 8). Aba escondida não anima (especificação). `auditor-desempenho` no checkpoint C: FPS, long task acima de 50 ms e rolagem. |
| No celular, a Fila é escondida pelo navegador (`hiddenWhenOpen`), fora do update da View Transition do `Inbox`. | Médio | Tarefa 14 [doubt]: a troca precisa cair dentro do update; conferir a 390 px com toque. |
| Morph do Livewire desfaz estilo inline do indicador e do contador. | Médio | Elementos no Blade, estado em atributo ou `Alpine.data`, `wire:ignore` só no indicador. Conferir com a Fila recebendo evento no meio da animação. |
| Duas View Transitions ao mesmo tempo (Fila ao vivo × tema × conversa no celular). | Baixo | O navegador pula a anterior e o estado final fica certo. Conferir "interromper no meio" no checkpoint. |
| A regra de senha em JS diverge da do Laravel. | Médio | Fixture compartilhada (decisão 5). O servidor continua validando. |
| O contador é lido várias vezes pelo leitor de tela. | Médio | Animado `aria-hidden`, valor final em `sr-only` (decisão 7). Conferir com o leitor de tela no checkpoint G. |
| `ThemeTokensTest::test_movimento_reduzido_zera_transicoes` confere o texto `--duration-base: 200ms` no `app.css`. | Baixo | Tarefa 1 [testes]: o `revisor-de-testes` decide. Recomendação: trocar a asserção pelo token novo. Apagar seria remover asserção, o que o `CONSTRAINTS.md` trata como baixar a régua (decisão do dono). |
| O primeiro acesso só se confere com o setup aberto. | Baixo | Conferência local com banco novo (`fluxie_dev` recriado), não no staging. |

## Perguntas em aberto

As tarefas estão escritas para a opção recomendada.

1. **Primeiro acesso (09): não há "Voltar".** Os passos só avançam (cada um grava e recarrega pela navegação). *Recomendação:* animar o avanço (entra da direita); o voltar do navegador entra da esquerda, se a página voltar pelo `wire:navigate`. Sem botão novo, porque seria função nova. (Tarefa 13.)
2. **Celular (09): o trecho "conversa → detalhes".** Os detalhes são a folha, que já entra com animação e tem arraste próprio, e mexer nela é "perguntar antes". *Recomendação:* a folha fica como está, e o slide novo vale para Fila ↔ conversa. (Tarefa 14.)
3. **Senha (17): "redefinir senha".** Não há tela de redefinição no app. *Recomendação:* é a "Nova senha" que o administrador digita ao editar alguém em Usuários. O primeiro admin do `Install` (só 12 caracteres, outra regra) fica fora. (Tarefa 16.)
4. **Contador (03): o que conta.** O dono aprovou o contador nos cartões de métrica de Relatórios e Equipe, mas os valores são de tipos diferentes: número ("1.234"), percentual ("87,5%"), duração ("4 min", que pode mudar de unidade), "—" e, em "Online agora", um slot que o Alpine preenche. *Recomendação:* contar quando o valor velho e o novo têm o mesmo prefixo e sufixo e a parte numérica é um número pt-BR. Duração que troca de unidade, "—" e o slot de "Online agora" trocam sem contar. Contar durações e o slot exigiria um formato por tipo e mexer no `team-presence.js`. (Tarefa 19.)
5. **Exceções ao "nenhuma duração ou curva solta" (M0).** Ficariam fora: (a) as folhas, com o `ease-out` do CSS (`app.css` ~330–354) e do `sheet-drag.js` (mexer nas folhas é "perguntar antes"; o tempo delas já vira token com o mesmo valor); (b) o `x-collapse.duration.200ms` do compositor (modificador do Alpine, que não lê variável CSS); (c) os laços infinitos (brilho do esqueleto, `flow-pulse` do canvas da Automação) e o truque de 1 ms do `.pending-skeleton`. *Recomendação:* aceitar as três como exceções escritas no `DESIGN.md` › Motion. (Tarefas 3 e 23.)

## Respostas do dono (13/12/2026)
As 5 perguntas em aberto ficaram com a recomendação: (1) primeiro acesso sem botão Voltar, o voltar do navegador entra da esquerda; (2) no celular só Fila ↔ conversa, a folha de detalhes não muda; (3) "redefinir senha" = Nova senha em Usuários + troca na Segurança, primeiro admin fora; (4) contador só em número e percentual; (5) três exceções ao "só token" (curva das folhas, x-collapse do compositor, animações em laço), registradas no DESIGN.md. Plano aprovado com /construir auto. A PR 1 leva também o commit do CLAUDE.md + CONSTRAINTS.md (branch sai de chore/agent-skills-comandos).

## Resultado da prova (tarefa 7)

Prova no Chrome (MCP chrome-devtools) em `localhost:8000`, banco `fluxie_dev` (189 cards na Fila), Livewire 4.4.11, Flux 2.22.0. Só para a prova, o `skipTransition` da `Queue::render` ficou desligado localmente (revertido; nada da prova entra no commit). `document.startViewTransition` foi embrulhado para registrar quando ele roda, e o `Livewire.hook('commit')` registrou cada resposta com o estado de `dialog:modal` e de popover com conteúdo visível.

**Causa raiz.** O `transitionDomMutation` só começa a transição se não houver `dialog:modal` e se nenhum `:popover-open` tiver descendente visível. O `ui-toast-group` é um popover sempre aberto, mas vazio: vazio não bloqueia. Com um toast na tela, bloqueia.

| Caso | O que se viu | Anima? |
|---|---|---|
| (a) Encerrar e Transferir (modal) | Na resposta da Inbox chegam `modal-close`, `toast-show` e `ticket-moved` juntos. Quando a Fila redesenha, o modal já está fechado (`dialog:modal` falso), mas o toast já está aberto (22 descendentes visíveis). `startViewTransition` não foi chamado (0 chamadas). O modal não é o bloqueio; o toast é. Transferir idêntico. | Não |
| (b) Desfazer clicado no toast | O toast do Encerrar continua aberto no clique (`toastOpen: true`). A resposta do Desfazer traz `toast-show` ("Encerramento desfeito") e `ticket-moved`; o redesenho da Fila chega com o toast aberto. 0 transições. O toast não fecha antes do morph. | Não |
| (c) Aba escondida | Não reproduzível neste Chrome: toda página do MCP reporta `document.hidden === false` (mesmo `new_page` em segundo plano e `bringToFront` de outra). O caminho equivalente (transição pulada: `ready` rejeita com `AbortError`, `finished` resolve, o update roda) apareceu várias vezes na prova: DOM final certo, console limpo (só o aviso do AudioContext). Pela especificação, o documento escondido segue o mesmo caminho. Fica uma conferência manual do dono: aba em segundo plano recebendo uma conversa. | Pula (esperado) |
| (e) Toast que nasce da própria ação | Já está aberto (visível) antes do primeiro morph da Fila: `popVis: 1` em todas as respostas da Fila depois da ação, 0 transições. Também o redesenho em tempo real (`ticket.updated`) que chega com o toast aberto (6 a 8 s) não anima. Depois do toast fechar, a mesma Fila anima (`ready: true`, `finished: true`). O mesmo vale para nota apagada e etiqueta removida (mesmo `Flux::toast`). | Não, e um toast aberto bloqueia toda animação de lista |
| (d) 150 a 200 cards | 189 cards com nome: `update` do morph 23 a 233 ms; `ready` (quadro congelado até a captura) 1,4 a 1,8 s; `finished` 2,0 a 3,2 s (reordenar tudo). Com 10 cards: `ready` 0,9 a 1,3 s. Uma transição vazia (`startViewTransition(() => {})`) na mesma página: `ready` 1,0 s. Ou seja, o ambiente de teste (Chrome automatizado, sem GPU) já gasta ~1 s por transição; os 189 cards somam cerca de 0,4 a 0,8 s por cima. Não há gravação de desempenho do DevTools disponível no MCP; as medidas são de `performance.now()` na página. Com `prefers-reduced-motion: reduce` emulado: a transição ainda roda e congela o mesmo tempo (`ready` 1,6 s), mas `finished` vem 14 ms depois e há 0 animações de pseudo-elemento. | Roda, com custo; conferir em aparelho real no checkpoint C |

**Saídas para (a), (b), (e)** (sem remendar o vendor):

1. **Segurar o toast até a transição acabar** (JS do app, ~25 linhas): ouvinte em captura de `toast-show` que guarda o evento e o reenvia quando a `document.activeViewTransition` (ou o último `startViewTransition`) termina, com teto de ~1,5 s. Provado no Chrome: com o toast segurado, o Encerrar animou (`ready` e `finished` verdadeiros, 1 transição) e o toast apareceu logo depois. Custo: o toast atrasa de 0,2 a 1,5 s, mais com 189 cards. Cobre Encerrar, Transferir, Desfazer, nota e etiqueta. Não cobre toast aberto por outra ação enquanto a Fila muda em tempo real (esse caso passa a pular, o que é aceitável).
2. **Fechar o toast antes do morph** (`hidePopover` do grupo): não funciona sozinho. Provado: o `toast-show` da mesma resposta reabre o popover durante a transição, e o `beforetoggle` do Livewire (`skipTransitionWhenTopLayerOpens`) pula a transição (`ready` com `AbortError`). Só serve se o toast for segurado (saída 1).
3. **Aceitar sem animação para as ações com toast** (Encerrar, Transferir, Desfazer, Reabrir, nota, etiqueta) e animar só o que chega em tempo real e as ações sem toast (trocar aba, busca, ordem). O estado final fica certo; a saída do card é seca.
4. **Toast próprio, sem `popover`** (região `role="status"` fixa na tela): resolve na raiz, mas troca o componente do Flux em todo o app: função nova, fora do que o dono liberou. Só com decisão dele.

Recomendação: saída 1. Aviso para a tarefa 8: o teto de 1 a 20 mudanças vale como está; o bloqueio é do navegador e não muda a regra do servidor.

**Decisões do dono (13/12).**

1. **Toast: "Segurar o toast"** (saída 1). O toast das ações (Encerrar, Transferir, Desfazer, nota apagada, etiqueta removida) só abre depois que a View Transition termina; sem transição (pulada, reduced-motion, aba escondida, nada com `wire:transition` na tela) abre na hora. Feito em `resources/js/view-transition-guard.js`: ouvinte em captura de `toast-show` espera as requisições do Livewire (hook `commit`) e a transição acabarem, com 80 ms de silêncio e teto de 1,5 s, e reenvia o evento. Sem mexer no vendor do Flux. Medido: o toast abre 1 ms depois do `finished`.
2. **Lista grande: "Nomear só o visível".** Só os cards visíveis na rolagem da Fila (mais 160 px de margem) recebem `view-transition-name`; os de fora ficam com `none` e trocam sem animar. O Livewire nomeia todos antes e dentro do `update`; o guarda embrulha `document.startViewTransition` e refaz os nomes nos dois momentos. Medido no dev com ~187 cards: 9 nomeados, `ready` de 1,02 a 1,04 s (antes 1,4 a 1,8 s com 189), `finished` 1,1 s (antes 2,0 a 3,2 s). O piso do Chrome sem GPU (~1 s) continua; conferir em aparelho real no checkpoint C.
