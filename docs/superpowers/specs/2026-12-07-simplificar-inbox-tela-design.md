# Simplificar a Inbox, subfatia 1d: Blade e JS da conversa e da Fila

Data: 07/12/2026. Branch `refactor/simplificar-inbox` (local; base da 1d: `30d5402d`, fim da 1c). Prompt da série:
`docs/prompt-revisao0712.md` (não versionado). Levantamento completo, com a tabela de cada área:
`.superpowers/sdd/2026-12-07-simplificar-inbox-tela/levantamento-*.md`.

## Intenção

A 1a, 1b e 1c revisaram o PHP da Inbox. A 1d revisa o que o atendente vê e o JS que o move: o Blade de
`resources/views/livewire/inbox`, o CSS do cartão da Fila e o JS da conversa e da Fila. O dono dividiu a 1d em duas: o JS do
composer, do menu de contexto e do áudio (`composer-mode`, `conversation-context-menu`, `audio-player`, `voice-recorder` e
vizinhos) fica para a **1e**, junto com o menor M-4 (gravação descartada quando outro assume).

Objetivos, nesta ordem:
1. Corrigir os bugs aprovados pelo dono (lista abaixo), cada um com RED visto falhando.
2. Simplificar sem mudar o observável: menos repetição no cartão da Fila e na classificação da mídia, o Histórico sem montagem
   de dados dentro do Blade, ícones do Flux no lugar de SVG à mão.

Não-objetivos: mexer no JS da 1e; reduzir o número de testes (passada futura, decisão do dono de 07/12); mudar layout além da
barra do cartão aberto.

Anti-objetivos (falha mesmo funcionando): a vista da conversa pular ao carregar páginas; perder o "digitando…" ou mostrá-lo velho;
a tela do estado vazio, a Fila ou o Histórico mudarem de aparência fora dos itens aprovados; o Assumir ficar clicável duas vezes.

## Restrições (do prompt e do CLAUDE.md)

- Mesmo HTML, eventos, payload do Livewire, HTTP e banco fora dos itens marcados "muda comportamento: sim".
- Nunca afrouxar phpstan, phpmd, pint, CI; nada de `@phpstan-ignore`/`@SuppressWarnings`.
- Alpine no build CSP: toda expressão de atributo passa por `tests/Unit/AlpineCspSubsetTest.php` (uma instrução por `x-on`).
- Preservar os comentários de porquê; nenhum nome público renomeado além dos listados aqui.
- Um commit por tarefa (`refactor:`, `fix:`, `test:`, `docs:`), em português. Correção ou teste que muda o descrito atualiza o
  `DESIGN.md` no mesmo commit.
- Mudou Blade ou CSS visível: `conferente-visual` nas resoluções 720p, 1080p, 2K e celular 390x844 e 360x800.

## Retrato inicial (HEAD `30d5402d`)

- Blade em `resources/views/livewire/inbox`: 1.404 linhas. JS da área (21 módulos): 1.354 linhas. Também tocados:
  `resources/css/app.css` (regras `.queue-card`), `resources/views/livewire/history/index.blade.php`, `app/Livewire/History/Index.php`,
  `app/Services/Inbox/MessageView.php`, `NewConversationChoices.php`, `ReplyClaim.php`, `TicketQueueQuery.php`, `Queue.php`.
- PHPMD 0 avisos, PHPStan 0 erros, nenhum método acima do limite (portão 7 da 1c, mesmo HEAD).
- Sem teste hoje, no que será tocado: posição da vista no "Ver anteriores" (`load-older.test.mjs` só vê o `overflow-anchor`);
  `quote-jump.js`; o ouvinte `queue-revealed`; o `alt` da mídia; o `wire:target` do Assumir; as regiões vivas; o seed da presença
  em redesenho; o empate de `opened_at`; a contagem de consultas dos cartões de contato.

## Achados aprovados

Severidade: 1 Alto, o resto Baixo; nenhum de segurança. IDs do levantamento.

| ID | Tipo | arquivo:linha | O que muda | Muda comportamento? |
|----|------|---------------|------------|---------------------|
| JC-1 | Bug (Alto) | `resources/js/load-older.js:26-33` | O "Ver anteriores" segura a vista: guardar o `scrollTop` do `.vt-talk-list` antes de pôr `overflow-anchor: none` e repô-lo logo depois do `await $wire.loadOlder()`, ainda com `none`; o rAF existente religa a ancoragem. Corrigir o comentário "um quadro depois do morph". | sim (corrige o salto) |
| JF1 | Bug | `resources/js/ticket-details.js:37-43`, `app/Services/Inbox/TicketQueueQuery.php:59-60`, `app/Livewire/Inbox/Queue.php:294` | Cartão que entra num redesenho com o cliente já digitando mostra "digitando…" na hora: o servidor manda `data-client-presence` em todo render (tira o `withPresence`; o dono aceitou a leitura do Redis por redesenho); `queuePresence` observa o atributo (MutationObserver, desligado no `destroy`, padrão de `tag-picker.js`); `seed` não sobrescreve id que o store já tem. | sim |
| F1 | Consistência | `resources/css/app.css:290-296` | Cartão aberto ganha barra à esquerda (`box-shadow: inset` na cor `accent`); o fundo continua `muted`, igual ao hover. Decisão do dono. | sim (visual) |
| F2 | Bug | `resources/css/app.css:291-296`, `queue-card.blade.php:94,119,121,127` | No hover e no aberto, os textos `ink-3` do cartão sobem a `ink-2` (hoje 4,40:1 sobre `muted`, abaixo de 4,5). | sim (cor do texto) |
| C-A | Consistência | `app/Livewire/Inbox/Inbox.php:132-148`, `app/Services/Inbox/ReplyClaim.php:48-53` | Assumir em aba desatualizada: ticket encerrado mostra o aviso que já existe (`ALREADY_CLOSED`, "Este ticket já foi encerrado por outra pessoa."), pelo `closedNotice` que o `Inbox` já tem; ticket que já é de quem clicou mostra "Você já assumiu esta conversa.". O resto segue "<primeiro nome> assumiu esta conversa antes de você.". | sim (texto) |
| F6 | Bug | `app/Services/Inbox/NewConversationChoices.php:50` | `defaults()` desempata por `id` (`latest('opened_at')->latest('id')`), a mesma ordem do `openTicket()`. | sim (só no empate) |
| BC5 | Bug | `resources/views/livewire/inbox/media.blade.php:32,42,47` | `alt` pela direção: "Imagem enviada"/"Figurinha enviada" na mídia de saída. | sim (texto do `alt`) |
| BC6 | Consistência | `media.blade.php:44` e `resources/js/photo-preview.js` | Prévia da foto igual à do PDF: `role="dialog" aria-modal="true" aria-label="Imagem"`, foco no X ao abrir e de volta ao botão ao fechar. Manter `data-photo-preview` logo após `<div` (`InboxMediaTest.php:250`). | sim (foco e papel) |
| BC7 | Consistência | `partials/header.blade.php:68`, `partials/composer.blade.php:37` | `wire:target="claim"` nos dois Assumir: desabilitados só enquanto o `claim` roda. | sim (marginal) |
| BC8 | Consistência | `inbox.blade.php:51`, `partials/header.blade.php:48,53` | Regiões vivas permanentes: o `role="status" aria-live` num invólucro que não some, o conteúdo com `x-show` dentro (como `composer.blade.php:20`). | sim (anúncio) |
| F7 | Consistência | `new-conversation.blade.php:26` | Tirar `role="listbox"` da lista de contatos (filhos são botões, não `option`); fica lista comum com o `aria-label`. | sim (só ARIA) |
| JC-4 | Bug (suspeita) | `resources/js/quote-jump.js:13-14` | Conferir no navegador se `rounded-xl` fica na bolha depois do salto à citação; se ficar, o timeout remove o que adicionou. Se não reproduzir, sai sem código e com nota no ledger. | sim (visual mínimo) |
| F3 | Simplificação | `queue-card.blade.php:59-91` | Os dois ramos `@if ($compact)` da linha do título viram um bloco; o `@if` fica só em volta do que difere (`card-typing`, `x-show` da hora, `unread-badge`). HTML final idêntico. | não |
| F4 | Simplificação | `queue-card.blade.php:46,111-113` | Apagar `$hasMeta` e o `@if` repetido. HTML idêntico. | não |
| F5 | Consistência | `resources/css/app.css:298`, `components/unread-badge.blade.php:3` | O selo ganha `data-unread-badge` e a regra de CSS usa ele, não o `data-testid`. | não |
| BC1 | Performance | `resources/views/livewire/inbox/contact.blade.php:6` | O "contato já cadastrado" dos cartões de contato sai numa consulta por página (calculado no PHP, junto do `MessageView`/`SpecialContent`), não uma por cartão na view. | não |
| BC2 | Simplificação | `media.blade.php:2-10,28-72`, `timeline.blade.php:67`, `app/Services/Inbox/MessageView.php:107,140` | Um `mediaKind` calculado uma vez no `MessageView`, um valor por ramo do `media.blade.php`; a view escolhe o ramo por ele e a lista `['view_once','location','contact']` deixa de existir em três lugares. | não |
| BC3 | Simplificação | `transcript.blade.php:10-27`, `app/Livewire/History/Index.php` (render) | O `History\Index` monta `timeline` e `quoted` (hoje montados no `@php` do Blade, com serviço chamado na view) e os passa; o Blade perde o `$recentIds` morto e o comentário falso de animação. | não |
| BC9 | Simplificação | `messages.blade.php:1`, `transcript.blade.php:34`, `inbox.blade.php:49`, `history/index.blade.php:150` | O centro do estado vazio passa a ser decidido numa camada só (o servidor já sabe o `$isEmpty`), no Inbox e no Histórico. Tela final idêntica; se alguma resolução mudar, a tarefa volta atrás e vai ao ledger. | não |
| BC4 | Simplificação | `transcript.blade.php:49,60-63,70-71` | Os sete SVG à mão viram `flux:icon` (`square-2-stack`, `arrow-uturn-left`, `information-circle`, `pencil`, `trash`, `chat-bubble-left`, variante `mini`), conferidos no `vendor/livewire/flux` instalado e na tela. | não (visual igual) |
| BC10 | Consistência | `note.blade.php:5` | A nota usa o `$tz` que já está no escopo. | não |
| JC-2 | Consistência | `resources/js/inbox-panel.js:44-48` | O ouvinte `queue-revealed` muda para `resources/js/open-ticket.js` (o módulo da Fila); `inbox-panel.js` fica com `inboxPanel` e `hasTypedText`. | não |
| JC-3 | Simplificação | `resources/js/relative-time.js:12-17,72-73`, `queue-card.blade.php:68,80` | Um formatador só (`narrow`); `label`/`relativeTime` perdem o parâmetro `style` e o Blade passa só a data. Muda a assinatura usada pelo Blade (aprovado aqui). | não |

## Approaches

1. **Simplificar dentro dos arquivos atuais.** Bugs aprovados mais F3, F4, F5, BC1, BC2, BC4, BC10, JC-2, JC-3 e só o apagar do
   `$recentIds` (BC3 curto). Menos risco; o Histórico segue montando dados no Blade e o estado vazio em três camadas.
2. **Extrair e fundir** (escolhida pelo dono). Tudo da 1, mais o BC3 inteiro (montagem do Histórico no PHP) e o BC9 (estado vazio
   numa camada). Custa conferência visual do vazio no Inbox e no Histórico nas cinco resoluções.
3. **Não mexer.** Só os bugs aprovados. Deixa a repetição que já abriu brecha (a hora do cartão com `x-show` em só um ramo).

## Decisões do dono (07/12)

- 1d dividida em 1d (esta) e 1e (composer, menu de contexto, áudio, M-4).
- Entram os menores: salto do "Ver anteriores", cartão novo sem "digitando", aviso do Assumir em aba velha, hover igual ao aberto,
  empate de `opened_at`. Ficam: T2, T9, M2.
- Cartão aberto: barra à esquerda. Presença: ler o Redis em todo redesenho da Fila. Assumir: os dois textos acima. Ajustes: leitor de
  tela (BC5, BC6, BC8, F7), Assumir sem piscar (BC7), contraste no hover (F2), borda da citação (JC-4).
- Abordagem 2.

## Fica de fora

- JF2 (reusar `readOpen`/`writeOpen` em `ticketDetails`): trocaria a chave `ticketDetailsOpen` e zeraria a preferência salva.
- JF3 (store de presença reagir a `realtime-reconnected`): o aviso velho some sozinho em até 25 s; reler custa mais que o dano.
- JF4: vira no-op com o `seed` idempotente do JF1, sem tarefa própria.
- M-4 e todo o JS da 1e.

## Prova esperada por item (o builder escolhe a forma)

- JC-1: teste em `tests/js/load-older.test.mjs` com navegador falso no próprio teste (rAF em fila; `scrollTop` por getter/setter que
  roda um `layout()`; o `layout()` desloca a vista se há mutação pendente e a ancoragem está ligada). RED hoje, GREEN com a correção;
  um segundo caso com a promessa rejeitada. Medição no navegador (ticket longo do seed, vista no topo, mouse, Enter e `.click()`):
  a bolha de referência não se move mais que o separador de dia.
- JF1: `queue-presence.test.mjs` (observer chama `seed`; `destroy` desliga), `client-presence.test.mjs` (`seed` não sobrescreve id já
  presente) e um teste de componente da Fila que vê o `data-client-presence` num request Livewire.
- C-A: dois testes de componente do `Inbox` (ticket encerrado; ticket já do próprio usuário), cada um com o texto exato.
- F6: teste com dois tickets abertos do mesmo contato, mesmo `opened_at`, `call('pick')`, canal do maior `id`. O RED depende do plano do
  Postgres: rodar algumas vezes; se não ficar vermelho, registrar no ledger que nasceu verde por desenho.
- BC1: teste de contagem de consultas com vários cartões de contato na mesma página.
- Os de HTML idêntico (F3, F4, BC2, BC3, BC10): os testes atuais do cartão, da mídia e do Histórico passam antes e depois; onde nada
  cobre, teste de caracterização primeiro.

## Deixado ao builder

- Os nomes dos valores de `mediaKind` (um por ramo do `media.blade.php`).
- Onde exatamente sai a consulta do BC1 (`SpecialContent` ou `TranscriptTimeline`), desde que seja uma por página.
- A camada que fica no BC9.
- A largura da barra do F1 (2 ou 3 px), conferida nas resoluções e no tema escuro.
- Escolhas minhas na leitura do builder check (o dono confere): as linhas citadas de `queue-card.blade.php` estão deslocadas, então o plano
  localiza por conteúdo (`$hasMeta`, os dois `@if ($compact)`, `text-ink-3`); o F2 vale também para o cartão da aba Encerrados
  (`data-card="closed"`, que tem hover e `aria-current`); no C-A o `ReplyClaim::lost` recebe o usuário (o envio do compositor passa por
  ele também, e os testes do envio rodam); no JF1 o teste `test_redesenho_pelo_livewire_nao_le_a_presenca` é invertido (o
  `QueueDigest` não leva a presença, então o atributo só muda quando a Fila redesenha, o que basta para o cartão novo); no JC-1, se a
  medição mostrar que repor o `scrollTop` não segura a vista, vale a variante de forçar o layout (`void list.scrollHeight`) depois do `await`.
- Atualizar o `DESIGN.md` onde descreve o cartão aberto, as cores do cartão, a prévia da foto e o Assumir, e tirar de
  `docs/superpowers/menores-pendentes.md` cada item corrigido.
