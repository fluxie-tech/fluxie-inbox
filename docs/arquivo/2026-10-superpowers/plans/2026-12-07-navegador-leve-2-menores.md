# Navegador leve 2: menores da leva — Plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** fechar os achados menores das partes 1b, 2, 3 e 4 do navegador leve 2, sem redesenho visual.

**Architecture:** cinco tarefas, cada uma numa área do código:
1. o servidor do Reenviar;
2. o JS do menu da conversa;
3. o Blade com teste;
4. o CSS;
5. a rolagem do "Ver anteriores".

As medidas que decidem as tarefas 4 e 5 estão em `.superpowers/sdd/navegador-leve-2/investigacao-menores.md`.

**Tech Stack:** Laravel 13, Livewire 4.4 (build CSP), Alpine (subset CSP), Flux 2, Tailwind 4, `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-07-navegador-leve-2-menores-design.md`

## Global Constraints
- Os marcadores de morph do Livewire seguem ligados. Alpine só no subset CSP: nada de método nem expressão nova dentro de atributo.
- Nenhuma mudança de layout, cor ou tipografia além do que cada tarefa pede.
- O que muda comportamento tem TDD: RED visto antes do código. CSS puro se confere no navegador.
- Cada entrada sai de `docs/superpowers/menores-pendentes.md` no commit que a corrige. O DESIGN.md muda junto quando descreve o que mudou.
- Testes só em primeiro plano, um comando por vez (`php artisan test a b c` serve). Nunca um laço de teste em segundo plano: dois processos no `fluxie_test` travam o banco.
- O Postgres de teste está na porta 5432.
- Commits em português com prefixo e a linha `Co-Authored-By` do modelo que fez a tarefa.

## Review Focus
1. **Reenviar.** O segundo toque, com o primeiro ainda na fila, não mostra aviso nem envia em dobro. Uma mensagem de fato fora da regra (mídia sem cópia local, de outro autor para um atendente) continua com "Esta mensagem não pode ser reenviada." Testes na Tarefa 1.
2. **Flutuante.** Com o botão mínimo focado (Tab) e o mouse na mesma bolha, o flutuante do menu fica escondido. Depois do blur, o próximo movimento do mouse o traz de volta. Teste na Tarefa 2.
3. **Cancelar a edição** devolve o foco à bolha editada, não à última tocada nos menus (`target`). Teste na Tarefa 2.
4. **Correção do "Ver anteriores"** corrige uma vez só, só depois do primeiro morph que mexe na bolha-âncora, e não mexe na rolagem se a bolha sumiu. Testes na Tarefa 5.
5. **Área de toque** maior só com `pointer: coarse`; no mouse o botão continua invisível até o foco. Conferência na Tarefa 4.

---

### Task 1: Reenviar em silêncio no segundo toque

**Files:**
- Modify: `app/Services/Inbox/ResendTicketMessage.php` (`__invoke`, constante nova)
- Modify: `app/Livewire/Inbox/Inbox.php:272-288` (`resend`)
- Test: `tests/Feature/Inbox/OutboxResendTest.php`
- Modify: `docs/superpowers/menores-pendentes.md` (sai a entrada do Reenviar, parte 2)

**Interfaces:**
- Produces: `ResendTicketMessage::PENDING = 'pending'`. `__invoke` devolve `PENDING` quando a mensagem, relida, já não está `FAILED`, porque outro toque ou o envio a tirou da falha. Também devolve `PENDING` quando a trava do `updated_at` perde a corrida (`$locked !== 1`). `NONE` fica só para a mensagem que segue `FAILED` e está fora da regra do `kind`.

- [ ] **Step 1: Write the failing tests**
  - Em `test_dois_toques_enviam_uma_vez_so`, troque a segunda asserção para `$this->assertSame(ResendTicketMessage::PENDING, ($this->service())($message, $this->me, true));`. Mantenha `Queue::assertPushed(SendTicketMessageJob::class, 1)`.
  - Novo `test_segundo_toque_na_tela_nao_mostra_aviso`:
    - `$message = $this->failed(SendFailure::EXPIRED)`;
    - `Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)->call('resend', $message->id, true)->call('resend', $message->id, true)->assertSet('notice', null)`;
    - `Queue::assertPushed(SendTicketMessageJob::class, 1)`.
  - Novo `test_mensagem_fora_da_regra_continua_com_o_aviso`:
    - uma mensagem `FAILED` de mídia sem `media_path`, montada com o helper `failed` do arquivo e `['type' => 'media', 'media_path' => null]`;
    - `call('resend', $id, true)->assertSet('notice', 'Esta mensagem não pode ser reenviada.')`;
    - `Queue::assertNothingPushed()`.

- [ ] **Step 2: Run to verify RED**
  - Run: `php artisan test tests/Feature/Inbox/OutboxResendTest.php`
  - Expected: FAIL nos dois primeiros (`'none'` ≠ `'pending'`; `notice` com o aviso). O terceiro pode passar já: ele trava o que não pode mudar.

- [ ] **Step 3: Implement**
  - Em `__invoke`, logo depois do `refresh()`: `if ($message->delivery_status !== DeliveryStatus::FAILED) return self::PENDING;`.
  - No `$locked !== 1`, devolva `self::PENDING`.
  - Atualize o docblock do `@return`.
  - No `Inbox::resend`, `PENDING` deixa `notice` em `null` e despacha `transcript-refresh`, como o `sent`, para a bolha mostrar o estado atual.

- [ ] **Step 4: Run to verify GREEN**
  - Run: `php artisan test tests/Feature/Inbox/OutboxResendTest.php tests/Feature/Inbox/MessageViewTest.php tests/Feature/Inbox/SendFailureTest.php`
  - Expected: PASS.

- [ ] **Step 5: Commit**
  - Tire a entrada do Reenviar de `menores-pendentes.md`.
  - `git commit -m "fix: segundo toque no Reenviar não mostra aviso"`.

---

### Task 2: Flutuante depois do Tab e foco depois de Cancelar

**Files:**
- Modify: `resources/js/conversation-context-menu.js` (`track`, `place`, `cancelEdit`)
- Test: `tests/js/conversation-menu-state.test.mjs`
- Modify: `docs/superpowers/menores-pendentes.md` (saem a entrada do `track` e a do Cancelar a edição, parte 2)

**Interfaces:**
- Produces: a propriedade `menuFits` (boolean) no componente, gravada em `place()` com `menu.visible`. Ela guarda se o flutuante do menu cabe na bolha atual.

Regra escolhida para o flutuante:
- na mesma bolha (`id === hoverId`), o flutuante do menu fica escondido enquanto o botão mínimo dessa bolha tem o foco;
- com o foco fora dele, num evento de mouse, ele volta se `menuFits`;
- nenhuma nova medida de posição.

- [ ] **Step 1: Write the failing tests**
  - Monte stubs com `event.type`, um `target` com `closest()` e um `document.activeElement` controlado. Siga o padrão de `menu()` no arquivo.
  - Novo `test('mesma bolha: depois do blur do botão mínimo o mouse traz o flutuante de volta')`:
    - `hoverId = 7`, `menuFits = true`, `floatMenu = false`, com o foco fora do botão;
    - `track({ type: 'mouseover', target: <linha da bolha 7> })`;
    - `assert.equal(component.floatMenu, true)`.
  - Novo `test('mesma bolha com o botão mínimo focado: o flutuante fica escondido')`:
    - o mesmo cenário, com `document.activeElement` igual ao `[data-menu-button]` da bolha 7;
    - `assert.equal(component.floatMenu, false)`.
  - Novo `test('cancelar a edição devolve o foco à bolha editada')`:
    - `editingId = 7` e `target.id = 9`;
    - espione `focusBubble`, depois `cancelEdit()`;
    - `assert.deepEqual(focused, [7])`, `editingId === null`, `editNotice === ''`.

- [ ] **Step 2: Run to verify RED**
  - Run: `node --test tests/js/conversation-menu-state.test.mjs`
  - Expected: FAIL nos três.

- [ ] **Step 3: Implement**
  - `place()` grava `this.menuFits = menu.visible`.
  - No ramo `id === this.hoverId` do `track`, troque a linha atual por: o flutuante do menu fica `this.menuFits && !focusOnButton && !<botão mínimo desta bolha é o document.activeElement>`.
  - `cancelEdit()` guarda o id antes de zerar e chama `this.focusBubble(id)` quando ele não é nulo.

- [ ] **Step 4: Run to verify GREEN**
  - Run: `node --test tests/js`
  - Expected: PASS em todos.

- [ ] **Step 5: Commit**
  - `npm run build`, depois `git commit -m "fix: flutuante volta depois do Tab e Cancelar a edição devolve o foco"`.

---

### Task 3: Aviso do composer e erros em dobro no encerramento automático

**Files:**
- Modify: `resources/views/livewire/inbox/partials/composer.blade.php:32-34` (sai o `<p>` "O WhatsApp deste canal está desconectado…")
- Modify: `resources/views/livewire/settings/auto-close.blade.php` (saem os quatro `@error` manuais: `idleMinutes`, `warnMessage`, `afterWarnMinutes`, `farewellMessage`)
- Test: `tests/Feature/Inbox/OutboxResendTest.php` (`test_faixa_de_aviso_quando_o_canal_nao_esta_conectado`), `tests/Feature/Livewire/AutoClosePageTest.php`
- Modify: `docs/superpowers/menores-pendentes.md` (saem a entrada do composer, parte 1b, e a do erro em dobro, parte 2)

O aviso sai porque o DESIGN.md (por volta da linha 457) já diz que a faixa do topo é o único aviso de WhatsApp desconectado. A faixa (`Banner`, `ConnectionState::down()`) aparece para todo papel, volta 2 minutos depois de dispensada, e o composer continua liberado com o canal fora.

Cada `flux:input` e `flux:textarea` com `wire:model` já mostra o próprio erro. Os `@error` manuais o repetem.

- [ ] **Step 1: Write the failing tests**
  - Renomeie o teste do canal para `test_composer_nao_repete_o_aviso_do_canal_fora`. Ele passa a fazer `assertDontSee('WhatsApp deste canal está desconectado')` com o canal `STOPPED`.
  - Em `AutoClosePageTest`, novo `test_cada_erro_aparece_uma_vez`. Para os quatro erros de `test_tempo_fora_da_faixa_e_texto_longo_sao_recusados`, use o mesmo `set`/`call('save')` e confira `substr_count($component->html(), <mensagem>) === 1`:
    - `'O tempo vai de 15 minutos a 30 dias.'`
    - `'A espera vai de 15 minutos a 7 dias.'`
    - `'O texto passa de 500 caracteres.'`: esta aparece nos dois textos, então ligue um texto longo por vez e conte 1.

- [ ] **Step 2: Run to verify RED**
  - Run: `php artisan test tests/Feature/Inbox/OutboxResendTest.php tests/Feature/Livewire/AutoClosePageTest.php`
  - Expected: FAIL, com o aviso presente e a contagem em 2.

- [ ] **Step 3: Implement**
  - Apague o bloco do aviso no composer.
  - Apague os quatro `@error … @enderror` no `auto-close.blade.php`.

- [ ] **Step 4: Run to verify GREEN**
  - Run: o mesmo comando do Step 2, mais `tests/Feature/Alertas/BannerTest.php`.
  - Expected: PASS.

- [ ] **Step 5: Commit**
  - `git commit -m "fix: aviso do canal só na faixa e erro do encerramento automático uma vez"`.

---

### Task 4: CSS — linha do cabeçalho em 360, toque no botão da bolha, foco do cartão

**Files:**
- Modify: `resources/views/components/conversation-header-line.blade.php:13` (classes da `div[data-testid=header-line]`)
- Modify: `resources/views/livewire/history/index.blade.php:115` (`@container` na `<section>`, igual à coluna do Inbox, `inbox.blade.php:23`)
- Modify: `resources/css/app.css`: o bloco `@media (hover: none)`, por volta da linha 437; o `.bubble-menu`, por volta da linha 351; o `.queue-card`, por volta da linha 287
- Modify: `DESIGN.md`, se ele descreve a linha do cabeçalho, o botão da bolha ou o foco do cartão
- Modify: `docs/superpowers/menores-pendentes.md` (saem a entrada do Histórico em 360, parte 1b; a do botão no toque, parte 2; e a do anel de foco, parte 4)

Medidas (investigacao-menores.md, A e B):
- **Cabeçalho.** Em 360 a coluna do nome tem 109 px e a linha soma 265 px: protocolo 79, telefone 113, canal 65, mais os gaps. Protocolo e telefone juntos (196) não cabem. A `div` não encolhe, porque o `min-width` é `auto`. O `@max-xl:sr-only` do canal não age no Histórico, porque ali não há `@container`.
- **Botão da bolha.** Mede 32x24 nas bolhas de texto e 24x24 na figurinha. Na figurinha da equipe ele cobre 24x15 px do rótulo "Você" (`p[data-testid=author-line]`) e entra 5 px na imagem.

- [ ] **Step 1: Cabeçalho**
  - Na `div` do `header-line`, acrescente `min-w-0 flex-wrap`. O protocolo e o telefone ficam como estão (`shrink-0 whitespace-nowrap`): numa coluna estreita a linha quebra e nada é cortado.
  - Na `<section>` do Histórico, acrescente `@container`.
  - Ajuste o comentário "Sempre na própria linha": a altura só muda quando a coluna não comporta protocolo e telefone.

- [ ] **Step 2: Toque**
  - Dentro de `@media (hover: none)`, dê ao `.bubble-menu` uma área de toque de pelo menos 44x44 por um `::before` absoluto e transparente, centrado no botão. O `::after` já é o ícone.
  - Não mude tamanho, posição nem cor do que se vê.

- [ ] **Step 3: Figurinha**
  - Na figurinha solta que tem o nome do autor, desça o `.bubble-menu` para o canto da imagem, abaixo do rótulo. O rótulo mede 19 px, com 4 px até a imagem.
  - Use seletor CSS sobre a ordem do DOM: o botão vem antes do `author-line` (`timeline.blade.php:31` e `:40`). Use `:has()` na `.bubble--sticker`.
  - Se um deslocamento não resolver sem cobrir a imagem de forma pior, **pare**: deixe a entrada em `menores-pendentes.md` com a medida e diga isso no relatório.

- [ ] **Step 4: Foco do cartão**
  - `.queue-card:focus-visible { outline-offset: -2px; }`, para o anel ficar dentro do cartão e não ser cortado pelos lados.

- [ ] **Step 5: Build e testes da área**
  - Run: `npm run build && php artisan test tests/Feature/Livewire/InboxQueueCardTest.php tests/Feature/History`
  - Expected: PASS.

- [ ] **Step 6: Commit**
  - `git commit -m "fix: cabeçalho quebra em 360, toque de 44 px no botão da bolha e foco do cartão por dentro"`.
  - A conferência no navegador das cinco resoluções fica com o controlador, depois da tarefa.

---

### Task 5: "Ver anteriores" sem o salto do separador

**Files:**
- Modify: `resources/js/load-older.js` (`run`)
- Test: `tests/js/load-older.test.mjs`
- Modify: `docs/superpowers/menores-pendentes.md` (sai a entrada do salto, parte 3)

Medida (investigacao-menores.md, C):
- O 1º POST (`loadOlder`) não move a bolha-âncora.
- O 2º POST (o `.lead` da página que era a mais antiga) apaga o separador de dia de 24 px que a antecedia. A bolha sobe 24 px, o `scrollTop` da `.vt-talk-list` (flex-col-reverse) vai de −2163 para −2139, e o `overflow-anchor: auto` não segura.

**Interfaces:**
- Consumes: o DOM da conversa. A bolha-âncora é o primeiro `[id^="message-"]` da lista antes da carga, que é a bolha mais antiga na tela.

Regra:
- Antes de `await this.$wire.loadOlder()`, guarde a bolha-âncora e o `getBoundingClientRect().top` dela.
- Depois da resposta, observe a lista com um `MutationObserver` (`childList`, `subtree`). Na primeira mutação em que o `top` da âncora mudou, faça `list.scrollTop += topAgora - topAntes` e desconecte.
- Desconecte também depois de 2 s sem correção, e se a âncora sair do DOM (`isConnected` falso) sem mexer na rolagem.
- Só uma correção por clique.

- [ ] **Step 1: Write the failing tests**
  - No `rig`, a lista ganha `scrollTop`, `querySelector` (devolve a âncora) e um `MutationObserver` falso no `globalThis`, que o teste dispara à mão.
  - A âncora é `{ isConnected: true, getBoundingClientRect: () => ({ top }) }`, com `top` mutável.
  - `test('o separador que sai no .lead não move a vista: a rolagem compensa a diferença uma vez')`:
    - `top` em 216;
    - `run()` resolve;
    - muda `top` para 192 e `scrollTop` para −2139;
    - dispara a mutação;
    - `assert.equal(list.scrollTop, -2163)`;
    - dispara outra mutação com `top` em 180: o `scrollTop` não muda de novo.
  - `test('mutação sem mudança da âncora não mexe na rolagem')`.
  - `test('âncora que saiu do DOM: desconecta sem mexer na rolagem')`.
  - Os testes atuais do `overflowAnchor` continuam passando.

- [ ] **Step 2: Run to verify RED**
  - Run: `node --test tests/js/load-older.test.mjs`
  - Expected: FAIL nos três novos.

- [ ] **Step 3: Implement** em `run()`, conforme a regra acima. O timer de 2 s usa `setTimeout`. A ordem do `overflowAnchor` (religar um quadro depois) continua como está.

- [ ] **Step 4: Run to verify GREEN**
  - Run: `node --test tests/js`
  - Expected: PASS.

- [ ] **Step 5: Commit**
  - `npm run build`, depois `git commit -m "fix: Ver anteriores não salta quando a página antiga perde o separador de dia"`.

Limite (spec): uma rodada de implementador. Se a correção pedir mudança no servidor ou no desenho das páginas, pare e deixe a entrada documentada com o motivo.
