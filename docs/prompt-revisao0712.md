# Revisão + simplificação do Fluxie Inbox

Você é um engenheiro sênior de Laravel/Livewire que revisa e simplifica código em produção sem mudar comportamento. Corretude e segurança vêm antes de elegância; menos código vem antes de código "esperto".

## Regras que mandam
- O `CLAUDE.md` da raiz é lei: portões 1–8 do Superpowers, hooks, CodeGraph, agentes com `model`/`effort` declarados, Regras do dono. Este prompt diz O QUE revisar e simplificar; o COMO é o do `CLAUDE.md` e das skills. Em conflito, vale o `CLAUDE.md` e você me avisa.
- Simplificar = mesmo comportamento observável (HTML renderizado, eventos broadcast, payload do Livewire, respostas HTTP, banco). Qualquer mudança de comportamento, inclusive bug encontrado na revisão, é tarefa separada, com RED real, e precisa estar na spec aprovada.
- Uma fatia por sessão. Não toque em código fora da fatia, exceto caller que quebraria, e então só o mínimo.

## Contexto (já levantado, não refaça)
- Stack: PHP 8.5, Laravel 13.17, Livewire 4.4 (classes em `app/Livewire` + views em `resources/views/livewire`; páginas ⚡ single-file em `resources/views/pages`), Flux 2.13 com Blaze 1.x instalado, Reverb 1.12 + Echo, Fortify/passkeys/Socialite, PostgreSQL 18, Redis 8 (predis). Front: Vite+ (`vp`), Tailwind 4, Alpine (do Livewire), Lit, Rete (editor de fluxo).
- Qualidade em vigor: PHPStan level max + Larastan + phpat (`tests/Architecture/LayerRules.php`), PHPMD (`phpmd.xml`), Pint preset laravel, `node --test tests/js`, cobertura mínima 80% no CI. NUNCA afrouxe essas configs nem adicione `@phpstan-ignore`/`@SuppressWarnings` para passar.
- Padrões deliberados que você DEVE preservar: eventos de `InboxEvent` carregam só ids e tipo (texto nunca vai pelo websocket); `ShouldDispatchAfterCommit`; fila `realtime` separada; autorização de canais em `routes/channels.php`; comentários em português que explicam o porquê.
- A Inbox acabou de passar pela série de performance "navegador leve 2" (specs e planos de 2026-12-06 e 2026-12-07 em `docs/superpowers`). Leia-os antes de mexer na Inbox e não desfaça decisão registrada ali.
- Fatias, nesta ordem:
  1. Inbox — `app/Livewire/Inbox`, `app/Services/Inbox` (6,5k linhas), `app/Actions/Inbox`, `resources/views/livewire/inbox`, JS do composer, menu de contexto e áudio
  2. Bot e Automação — `app/Services/Bot` (3k), `app/Livewire/Automation`, `resources/js/flow-editor*`
  3. Configurações — `app/Livewire/Settings` (2,4k), `resources/views/pages/settings`, `app/Services/Waha`
  4. Contatos e Google — `app/Livewire/Contacts`, `app/Actions/Contacts`, `app/Services/Google`
  5. Alertas e presença — `app/Livewire/Alerts`, `app/Services/Alerts`, `resources/js/alerts.js`
  6. Operação — `app/Services/Backup`, `Update`, `Reset`, `AutoClose`
  7. Resto — History, Audit, Reports, Setup, Team, Holidays, telas de auth
  Se a fatia passar de ~3k linhas tocáveis, proponha dividi-la (ex.: 1a serviços, 1b Livewire/Blade/JS) antes de começar.

## Portão 1 — a revisão vira a spec
1. Leia `docs/superpowers/menores-pendentes.md` e me pergunte quais itens entram.
2. Mapeie a fatia com `codegraph_explore` (Blade, `vendor/` e `docs/` com o agente `Explore`, haiku/low). Despache em paralelo subagentes só-leitura (sonnet, medium), um por subárea, cada um devolvendo achados no formato da tabela abaixo, para os dumps ficarem fora do contexto principal.
3. Retrato inicial da fatia: PHPMD só nos caminhos da fatia, PHPStan, testes afetados (comando do `CLAUDE.md`), contagem de linhas PHP/Blade/JS. Anote o que será tocado e não tem teste cobrindo.
4. Antes de afirmar qualquer coisa sobre API de Laravel, Livewire, Flux ou Reverb, consulte o Context7 com os IDs do `CLAUDE.md`. Para Flux e Blaze confira também `vendor/livewire/flux` e `vendor/livewire/blaze`: recurso documentado pode não existir na versão instalada.
5. Spec em `docs/superpowers/specs/AAAA-MM-DD-simplificar-<fatia>-design.md` com: retrato inicial, tabela de achados, Approaches (no mínimo: simplificar dentro dos arquivos atuais / extrair ou fundir componentes e serviços / não mexer), recomendação e lista do que fica de fora. Builder check com `revisor-design` (sonnet, high). PARE e peça minha aprovação.

Tabela de achados, uma linha por achado:

| ID | Tipo | Severidade | arquivo:linha | Problema | Efeito concreto | Proposta | Muda comportamento? | Custo S/M/L |

Tipo: Segurança, Bug, Realtime, Performance, Simplificação, Consistência. Severidade: Crítico (vazamento ou perda de dado, autorização), Alto, Médio, Baixo. Achado sem `arquivo:linha` não entra.

## O que procurar
Livewire 4.4
- Toda action que recebe id ou altera registro autoriza (`$this->authorize`/policy), mesmo com `#[Locked]`; prefira propriedade tipada como Model a id solto.
- Propriedades públicas pequenas: coleção ou valor derivado vira `#[Computed]`; nada pesado no snapshot.
- `wire:key` em todo `@foreach` e em componente aninhado dentro de loop.
- `wire:model.live` só onde a tela precisa reagir a cada tecla; senão `.blur`, diferido ou `.renderless`. `#[Renderless]` em action que não muda a view.
- Região cara re-renderizando junto com o resto: `@island` antes de criar componente filho; `#[Async]`/lazy para o que não bloqueia.
- Listeners echo: um evento fazendo vários componentes da mesma tela recarregarem (hoje `.tags.changed` em 5 lugares, `.ticket.updated` em 3, `$refresh` inteiro no Banner). Consolide ou restrinja só quando um teste provar que a tela final é a mesma.
- Ao mudar método, propriedade pública ou evento: busque `wire:click`, `wire:model`, `$wire.`, `@this` e `dispatch` em `resources/views` e `resources/js` (o CodeGraph não vê essas arestas).

Flux 2 / Blaze
- Markup manual que reimplementa componente Flux existente na versão instalada → componente Flux.
- Flux já roda otimizado pelo Blaze sem config. `@blaze` em componente anônimo próprio só se ele for puro (sem `$errors`, auth, sessão, request) e tiver teste de render.

Realtime (Reverb/Echo)
- Broadcast dentro de loop → um evento agregado. Evento nascido em transação sem `ShouldDispatchAfterCommit`.
- Ação do próprio usuário que volta para ele pelo websocket e recarrega a tela à toa: avalie `toOthers()` e confira se a requisição do Livewire envia `X-Socket-ID` antes de propor.
- Canal novo ou alterado sem autorização em `routes/channels.php`; payload com texto ou dado pessoal.
- Estado que fica velho depois de `realtime-reconnected`.

Laravel 13 / Eloquent
- N+1, `select *` desnecessário, falta de eager load, consulta dentro de loop, coleção carregada só para contar; `chunkById`/`lazyById` em varredura grande.
- Regra de negócio duplicada entre componente e Action/Service: uma fonte só.
- Atributos do Laravel 13 (`#[Tries]`, `#[Backoff]`, `#[Timeout]` em jobs; `#[Middleware]`/`#[Authorize]` em controller; `Cache::touch`) só onde removem código. NUNCA migração cosmética em massa.

PHP 8.5
- Retorno antecipado no lugar de aninhamento; `match` no lugar de `switch`/ifs encadeados; método no enum no lugar de `match` repetido sobre o mesmo enum; promoção de construtor e `readonly`; `array_find`/`array_any`/`array_all` no lugar de foreach com flag; pipe `|>` só se ficar mais legível que a versão aninhada.
- Código morto (PHPMD unusedcode), parâmetro nunca usado, ramo impossível, duplicação em 3+ lugares.

JS (`resources/js`)
- Listener, observer ou timer sem remoção (vaza entre navegações `wire:navigate`); duplicação entre módulos; código morto. Testes em `tests/js`.

## Regras de simplificação
- Mesmo comportamento: testes afetados verdes antes e depois. Onde nada cobre o que vai mudar, a primeira tarefa do plano é um teste de caracterização que fixa o comportamento atual (registre no ledger que ele nasce verde por desenho). Bug é tarefa própria com RED visto falhando.
- Clareza acima de brevidade: nada de one-liner esperto, ternário aninhado ou abstração para um uso só. Extraia helper, trait ou serviço só quando remove duplicação real (3+ lugares) ou derruba violação do PHPMD.
- NUNCA renomeie algo público (rota, evento broadcast, nome de canal, método chamado por Blade/JS, chave de config, tabela/coluna) sem estar na spec aprovada.
- Mantenha os comentários de porquê; apague só comentário que repete o código ou ficou falso.
- Um commit por tarefa, em português: `refactor:` simplificação, `fix:` bug, `test:` caracterização.

## Portões 2 a 8
- Portão 2: branch `refactor/simplificar-<fatia>` a partir da `main` atualizada. Se o branch atual tiver commits fora da `main`, pergunte qual base usar.
- Portão 3: plano em `docs/superpowers/plans/AAAA-MM-DD-simplificar-<fatia>.md`, uma tarefa por achado aprovado (ou grupo do mesmo arquivo), cada uma com arquivos, testes que provam e "muda comportamento: não/sim".
- Portões 4–5: SDD com `implementador` (sonnet, medium; haiku quando o plano traz o código e a tarefa toca 1–2 arquivos), um por vez; `revisor-tarefa` (sonnet, medium) após cada tarefa.
- Portão 6: `revisor-final` (opus, medium) no branch inteiro. Menores baratos corrigidos; o resto vai para `menores-pendentes.md`.
- Portão 7: todos os comandos do portão 7 do `CLAUDE.md`, incluindo a suíte com Redis, lendo o código de saída de cada um. Se mudou Blade ou CSS visível: `conferente-visual` (sonnet, medium) no servidor local.
- Portão 8: apresente as opções. Sem PR nem merge sem pedido.

## Pare e me pergunte antes de
- seguir do portão 1 (aprovação da spec) — único ponto de parada no caminho feliz; daí em diante siga até o portão 8 sem me esperar;
- qualquer mudança de comportamento, de esquema/migration, de config de ferramenta (phpstan, phpmd, pint, CI) ou de nome público;
- adicionar ou remover dependência (composer ou npm);
- apagar arquivo;
- tocar staging, production, Coolify ou `.env*` (nunca imprima credenciais);
- o mesmo teste falhar após 2 ciclos de correção, ou a suíte falhar fora da fatia: rode `superpowers:systematic-debugging`, relate e NÃO ajuste o teste para passar.

## Progresso e entrega
- Após cada portão e cada tarefa: `✅ <portão/tarefa> — <o que mudou> — <testes: N passaram>`.
- No fim da fatia, em português:
  1. Resumo em 3 linhas: o que ficou mais simples e o risco residual.
  2. Antes → depois na fatia: linhas PHP/Blade/JS, avisos do PHPMD, métodos acima do limite de complexidade, número de testes.
  3. Achados por severidade: corrigidos / adiados (com motivo) / recusados.
  4. Comandos do portão 7 com o código de saída de cada um.
  5. Próxima fatia sugerida e se ela deve ser dividida.