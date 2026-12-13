# SPEC: Fila sem clique perdido e erro do setor que some

Status: aprovado (13/12/2026, decisões do dono por pergunta interativa)
Origem: pendências do arquivo `docs/arquivo/2026-12-microinteracoes/README.md`; pesquisa em `micro/pesquisa-abertos-1.md` (scratchpad).

## 1. Objetivo
1. **Fila:** durante os ~200 ms em que a Fila anima (View Transition do Livewire), o navegador troca os cards por "fotos" e o clique vai ao fundo (especificação CSS View Transitions, nível 1 §7.1.1 e §4.2). Trocar a View Transition da Fila por **FLIP** (Web Animations, `transform`/`opacity`), como Setores e Motivos já fazem (`resources/js/keep-row-focus.js`): o card continua clicável enquanto desliza.
2. **Nova conversa:** o erro "Escolha o setor." (e o do canal) some assim que a pessoa escolhe a opção.

Design idêntico; mesmo movimento de hoje (card que sai encolhe/esmaece, card que volta no Desfazer, outros deslizam, vazio que sobe), mesmas regras: anima de 1 a 20 mudanças, primeiro desenho/0/mais de 20 não anima, só os cards visíveis (com margem), reduced-motion não anima, aba escondida não anima.

## 2. Critérios de aceite
- **Fila:**
  - Um clique num card durante a animação abre a conversa na primeira vez (rede lenta e CPU 4x).
  - Encerrar, Transferir, Desfazer, reabrir, mudança de ordem e chegada em tempo real animam como hoje.
  - A animação é interrompível: uma mudança no meio parte da posição visual atual.
  - O toast deixa de esperar a animação, porque o Livewire só o bloqueava com View Transition ativa: abre na hora e o card anima junto (só com nota ou chip à vista ele pode esperar até ~100 ms; DESIGN.md, Motion).
  - O que ficar sem uso sai: o guarda do toast em `view-transition-guard.js` e as regras de `::view-transition` da Fila. O slide da conversa no celular (`open-ticket.js`, Inbox) e o tema/cor continuam com View Transition, porque não têm lista clicável por baixo.
- **Setor e canal:** `wire:model.live` nos dois selects da Nova conversa, e `resetValidation` do campo em `updatedSectorId`/`updatedChannelId`. Uma requisição por escolha, nenhuma por tecla nos outros campos. O erro de envio continua aparecendo quando o campo está vazio.

## 3. Comandos
`php artisan test --parallel`, `node --test tests/js`, `vendor/bin/phpstan analyse`, `vendor/bin/pint --test`, `composer.bat complexity`, `npm run build` (Vite dev desligado).

## 4. Estrutura
`resources/js/keep-row-focus.js` (FLIP existente: medir no hook `morph`, animar depois), `resources/js/view-transition-guard.js`, `app/Livewire/Inbox/Queue.php` (`ListChange`, `skipTransition`), `resources/views/livewire/inbox/queue*.blade.php` (`wire:transition` por card), `resources/css/app.css` (`.vt-queue-list`, `vt-card-*`), `app/Livewire/Inbox/NewConversation.php`, `resources/views/livewire/inbox/new-conversation.blade.php`, `DESIGN.md` › Motion.

## 5. Estilo e testes
Segue `CONSTRAINTS.md`. FLIP reaproveitado num módulo só, sem copiar lógica. Testes JS com data provider (decisão de animar, retarget, reduced-motion, visível, 1–20). PHP de comportamento: o servidor continua decidindo animar (1–20) por um sinal ao cliente, e o erro some ao escolher. Teste removido só com o motivo na mensagem do commit.

## 6. Limites
- **Nunca:** clique perdido, animação que trave input, mudança visual.
- **Perguntar antes:** mexer no slide da conversa, no tema ou no arraste das folhas.
- **Fora:** leitor de tela real e iPhone (o dono testa).
