# Erro "Undefined variable: mode" ao Assumir e os menores pendentes

Pedido do dono (30/11/2026): atacar o erro do console ao clicar Assumir e resolver juntos todos os menores de
`docs/superpowers/menores-pendentes.md` que forem possíveis. Branch `fix/menores-e-erro-mode`. Os sete itens foram conferidos
no código de hoje e continuam lá.

Decisões do dono (30/11): eco tardio da mensagem automática com janela de 24 h; renomear corrigido nas duas telas (Setores e
Encerramento).

### Task 1: erro "Undefined variable: mode" (uma tarefa e um commit só para ele)

Causa, reproduzida no navegador (servidor local, ticket 2):

1. O ticket é assumido. O `<footer wire:key="footer-{id}">` de `resources/views/livewire/inbox/inbox.blade.php:384` ganha o
   `x-data="composerMode(...)"`, que está dentro de um `@if ($canReply)` nos atributos.
2. O atendente perde o direito de responder (transferência, reatribuição) e o painel se renderiza de novo. O morph mantém o
   mesmo `<footer>` (a chave não mudou) e tira o atributo `x-data`. O elemento fica com um `_x_dataStack` velho, de 1 item,
   que é o escopo do ancestral e não tem `mode`.
3. O ticket é assumido de novo. O morph do Alpine clona o `<footer>` e avalia os `x-bind:class="mode === ..."` com esse
   escopo velho antes de o `x-data` novo rodar. Daí o `Uncaught Error: Undefined variable: mode` (morph.js), uma vez. Depois o
   `x-data` roda e o compositor funciona.

O caminho simples (abrir o ticket e Assumir) não reproduz: é preciso perder e recuperar o direito de responder com a tela
aberta. A varredura em `resources/views` achou só este caso de `x-data` dentro de `@if` em atributos de elemento que existe nos
dois ramos.

Correção: a chave do `<footer>` passa a incluir o estado, `footer-{id}-reply` ou `footer-{id}-read`. Quando `$canReply` muda,
o morph troca o elemento em vez de remendá-lo, e o caminho do clone com escopo velho não roda.

Prova:

- Teste Livewire no `InboxTest` (ou vizinho): a chave renderizada do rodapé muda com `$canReply`. Ele só guarda a regressão
  (o RED é o teste falhando por a chave não ter o estado); o comportamento real se prova no navegador.
- No navegador, a sequência de três passos (Assumir, perder o direito com `$refresh`, Assumir de novo) sem erro no console.
  O compositor continua igual: rascunho volta, Alt+P alterna uma vez.

### Task 2: renomear fecha mesmo recusado (Setores e Encerramento)

`resources/js/settings-ui.js` (`sectorRow.save`) fecha o campo depois de qualquer resposta de `rename`. Recusado o nome, o erro
aparece sob o nome antigo.

- `App\Livewire\Settings\Sectors::rename` e `App\Livewire\Settings\Closing::rename` devolvem `bool`: verdadeiro só se gravou.
- `sectorRow.save` fecha só com `true`. Recusado, o campo continua aberto com o que foi digitado e o erro embaixo.
- Testes: os dois `rename` devolvem falso com nome repetido e verdadeiro com nome válido.

### Task 3: foco depois de recusa no Encerramento e erro duplicado no Novo setor

- `resources/views/livewire/settings/closing.blade.php:35-39`: depois de uma recusa os interruptores se recriam (`wire:key` com
  `$refusals`) e o foco cai no `body`. Devolver o foco ao interruptor clicado depois do morph.
- `resources/views/livewire/settings/sectors.blade.php:9-11`: o `@error('newName')` manual repete o erro que o `flux:input` já
  mostra. Apagar o manual, como na tela Encerramento. Teste: o erro aparece uma vez só.
- Conferência no navegador das duas telas.

### Task 4: texto do cancelamento

`app/Services/Inbox/SendFailure.php:65` diz "o aviso", mas o corte vale para qualquer `auto_reply`. Trocar por "a mensagem
automática". Ajustar os testes que conferem o texto.

### Task 5: eco tardio da mensagem automática

`app/Services/Inbox/PanelEcho.php`: `BOT_ECHO_WINDOW_SECONDS` vai de 600 s para 24 h, o prazo da caixa de saída. O resto do
casamento não muda (mesmo contato, mesmo texto, linha ainda sem id do WhatsApp). Teste: o eco de um aviso 2 h depois é
adotado pela linha existente e não vira mensagem "fora do painel".

Adendo da revisão final: a janela vale para toda mensagem de origem BOT (resposta fora do horário, menus, aviso, despedida).
Com 24 h, um eco podia casar com uma linha idêntica mais antiga que falhou "sem resposta" em vez da que acabou de sair. Por isso
o casamento passou a preferir a linha em envio (`delivery_status` nulo) antes da mais antiga (commit `bb763b0`).

### Task 6: estado parcial se o envio falhar depois da decisão

`AutoCloseRun` grava a marca do aviso (ou encerra) numa transação e só depois cria a mensagem em `AutoCloseMessages::send`. Se
a criação falhar no meio, fica a marca sem o aviso (o chamado encerra em Y sem o cliente ter sido avisado) ou o chamado
encerrado sem a despedida.

- A criação da linha da mensagem passa para dentro da transação de `AutoCloseDecision`, junto da marca ou do encerramento.
- O job de envio sai com `afterCommit()`. Os eventos já são `ShouldDispatchAfterCommit`.
- `AutoCloseRun` continua contando avisos e despedidas a partir do retorno da decisão.
- Teste: falha na criação da mensagem desfaz a marca do aviso (e o encerramento, no caso da despedida).

### Task 7: interruptor ligado pelo teclado não grava (Encerramento e Feriados)

Achado na conferência visual (30/11), já na `main`; o dono pediu a correção nesta leva. Pelo teclado (Espaço no `keyup`, Enter
no `keydown`) o `ui-switch` do Flux chama `press()` direto, sem `click`, e só dispara `input` e `change`
(`vendor/livewire/flux/dist/flux-lite.min.js`). Os interruptores ligados por `wire:click` mudam na tela e não chamam o servidor.
Com o mouse o clique também passa por `press()` e dispara `change`.

- `resources/views/livewire/settings/closing.blade.php` ("Pede resumo" e "Ativo") e
  `resources/views/livewire/settings/holidays.blade.php` ("A empresa fecha"): `wire:click` vira `wire:change`, com a mesma
  chamada e os mesmos argumentos.
- Teste de guarda, no molde do `tests/Unit/AlpineCspSubsetTest.php`: nenhuma view tem `flux:switch` com `wire:click`.
- Prova no navegador: Tab + Espaço e clique de mouse gravam nas duas telas; a recusa do "Ativo" continua voltando o interruptor
  e o foco.

## Item fechado sem código

"Aviso parado na caixa de saída de chamado encerrado e depois reaberto" (`SendTicketMessage.php:137`): no código de hoje um
chamado encerrado não volta a abrir. Claim, transferência, reatribuição e encerramento excluem `ENCERRADO`, e uma mensagem nova
abre outro chamado. Sai da lista sem mudança.

## Fim

- Cada item corrigido sai de `docs/superpowers/menores-pendentes.md` no commit que o corrige.
- Portão 7: Pint, PHPStan, PHPMD, `node --test tests/js`, `npm run build` e a suíte com Redis.
- Neste computador a porta 5432 é de outro projeto: o `pg-test` sobe na 5433, e todo comando de teste leva `DB_PORT=5433`.
