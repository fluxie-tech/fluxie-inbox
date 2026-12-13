# Fase 6 — DESIGN.md, PRODUCT.md, mapa da IA e pendências de acessibilidade

Branch `docs/fase-6` (a partir de `origin/main`). Uma PR só, quando o dono pedir. Tarefas 126 a 133 em `tasks/todo.md` (seção "Fase 6"), checkpoints AW a AY. Skills: `planning-and-task-breakdown` e `documentation-and-adrs`; nas tarefas de código, `frontend-ui-engineering` + `accessibility-engineering`. A 131 é só documento (mapa da IA); nada de IA é implementado.

Consultas CodeGraph feitas no planejamento: `BotEntry pending triagem TicketStatus`; `NoteOrigin MessageOrigin countsAsHumanReply`; `PanelEcho match adopt StoreInbound recordActivity`; `MessageAuthor transcript author`; `TicketEvent actor_user_id UndoTicketChange`; `AuditLog actor audit_logs`; `AttendanceReport byAgent responsible medianFirstResponse`; `BotRun vars espera Vars wait`. Grep só para blade, CSS, docs e para listar os usos de `MessageOrigin::BOT`, `NoteOrigin::BOT`, `ClosedReason::BOT`, `TicketStatus::PENDENTE` e `inBotTriage`.

## Escopo (decidido pelo dono, 13/12)

1. `DESIGN.md` da raiz passa a ser o texto de `docs/redesenho/DESIGN-novo.md`, **ajustado ao código de hoje**. O `docs/redesenho/README.md` deixa de dizer "só no fim do redesenho".
2. `PRODUCT.md`: celular no escopo, ideias entregues e a IA depois da v1, com as regras de `docs/automacao-e-ia.md`.
3. Mapa dos pontos de encaixe da IA, numa seção nova de `docs/automacao-e-ia.md` (arquivo:símbolo, o que muda, risco).
4. Pendências de acessibilidade das conferências do staging: corrigir, não só documentar.
5. Higiene: os "Para depois" entregues são marcados; bancos `fluxie_dev_test_1..4` do paratest (máquina local).

## O que o código já tem (conferido): acessibilidade

O `app.css` já dá 44 px no toque, em `@media (hover: none)` (linhas ~999–1052), a quatro dos cinco achados:

| Achado do staging | Regra que já existe |
|---|---|
| Switch "Assinar…" 32x20 (`settings/company.blade.php:61`) | `ui-switch::before` 44x44 (no desktop, `[data-flux-switch]::after` dá 24 de altura) |
| "N fora do SLA" 36x24 (`inbox/queue.blade.php:28`, `.urg-overdue`) | `.urg-overdue::before` com `max(100%, 44px)` x 44 |
| Abas Mensagem/Nota privada 42 px (`partials/composer.blade.php:133`) | trilho de 44, itens de 40 e `::before` de ±2 px (linhas 1049–1051) |
| Abas da Fila (`queue-tabs`) | o mesmo `::before` do segmentado (linhas 1043–1044) |
| "Filtros/rádios da Fila com 40 px" | **Hipótese, não achado:** 40 px é a caixa dos itens das abas da Fila (`min-height: 2.5rem`), que já têm o `::before`. O que não está coberto são as opções do `x-tag-picker` (`components/tag-picker.blade.php:69`, `min-h-8` = 32 px) no filtro de etiqueta. Os botões `sm` (funil, Automação) já vão a 44 pela regra `h-8`. A 126 mede todos os controles do cabeçalho e do popover. |

Hipótese: a conferência mediu a caixa, ou a 390 px **sem toque emulado** (`hover: hover`, mouse), em que vale o alvo de 24 px e não o de 44. Isso já aconteceu no checkpoint H (ver "Consequência para os checkpoints" neste arquivo). Por isso a 126 mede a **área que recebe o toque** antes de mexer.

**Estado escolhido em Encerrar e Transferir** (`partials/close.blade.php:5`, `partials/transfer.blade.php:8`): o cartão muda borda e fundo (`has-checked:border-accent has-checked:bg-accent-soft`), mas o rádio nativo está **visível** (`size-4 accent-accent`) e o ponto dele já mostra o estado sem depender de cor. Na Cor do sistema o rádio é `sr-only`, e por isso ela precisou do check. O que falta aqui com certeza é o modo de alto contraste: as classes `forced-colors:has-checked:outline-*` que a Cor do sistema usa. O check extra é a P1: o pedido do dono o inclui, e a recomendação é dispensá-lo. O `transfer.blade.php` marca com `@checked` + `wire:click` (comentário da linha 40), e `has-checked` lê a propriedade `checked`, então serve.

## Decisões de arquitetura

1. **Destino do `DESIGN-novo.md`: sai.** `git mv -f docs/redesenho/DESIGN-novo.md DESIGN.md`, e o ajuste ao código vem por cima, em commits separados. Fica um texto só de design system, sem segunda cópia para divergir. O `-f` sobrescreve o `DESIGN.md`: o `git log DESIGN.md` mostra o antigo e o commit da troca, e o texto do pacote fica em `git log -- docs/redesenho/DESIGN-novo.md`. O `docs/redesenho/README.md` registra isso na linha do arquivo e no item 9 da ordem. Não há pasta de ADR no projeto: a decisão fica aqui e no README do pacote.
2. **Cada afirmação do `DESIGN.md` aponta a fonte no código** (token → bloco do `app.css`; padrão → componente ou JS). Regras nomeadas do texto antigo que ainda valem continuam com o mesmo nome. Exemplo: "The Mono Is Code Rule", citada em `tests/Unit/ViewConventionsTest.php:255`; se o nome mudar, o comentário do teste muda junto. Seções que só o antigo tem (Cards/Containers, Inputs/Fields, Navigation) entram no que ainda for verdade. Linhas de prosa até ~125 caracteres, como no arquivo atual.
3. **Sem verificação automática de deriva** do `DESIGN.md` contra o `app.css` (o `CLAUDE.md` não quer teste de estilo). O `ThemeTokensTest` já prende o contraste. A regra da casa segue: quem muda o que o `DESIGN.md` descreve atualiza o `DESIGN.md` no mesmo commit.
4. **Acessibilidade primeiro (126–127), documentos depois (128–132):** o `DESIGN.md` descreve o código já corrigido. O mapa da IA (131) e a higiene (133) são independentes; o `PRODUCT.md` (132) aponta para o mapa.
5. **Encerrar e Transferir sem teste novo:** a mudança é só de classe e de desenho (o `CLAUDE.md` proíbe teste de classe e CSS). A prova é no Chrome, com alto contraste emulado.

## Mapa da IA (conteúdo da tarefa 131, conferido no código)

Regra de leitura: `match` **sem `default`** é o lado seguro (caso novo não compila sem rótulo, tom ou ícone). Comparação `=== BOT`/`!== PAINEL` e lista de exclusão são o risco, porque um caso `IA` cai calado no lado errado.

| Ponto | Onde (arquivo:símbolo) | Hoje | Quando a IA vier | Risco |
|---|---|---|---|---|
| Entrada | `app/Services/Bot/BotEntry.php`: `BotEntry::handle`, `advance`, `begin`; efeitos em `app/Services/Bot/Effects/BotEffects.php` (`LiveEffects`, `SimulatedEffects`) | Único ponto que decide quem conduz a conversa do ticket `pendente` (comentário da classe: "um LLM pode entrar aqui"). Roda no job, sob o lock do ticket. | A IA (modo agente) entra aqui como outro condutor; as ações dela usam os mesmos efeitos (nota, tag, transferir, encerrar). | Médio: duas condutoras no mesmo ticket. O lock do `advance` já serializa; falta decidir quem tem precedência. |
| Estado da triagem | `app/Enums/TicketStatus.php`: `PENDENTE` ("Na automação", `inHumanQueue` falso, `label`/`tone`/`icon` sem `default`); `Ticket::inBotTriage`; `TicketQueueQuery` (grupo "Na automação"); `SidebarState` | `pendente` = triagem automática. | Manter `pendente` para Automação e IA e gravar o condutor à parte (filtro "IA envolvida" e motivo da passagem para humano, como dado). Caso novo no enum mexe em ~950 referências. | Alto se virar status novo; baixo com coluna à parte. |
| Notas | `app/Enums/NoteOrigin.php` (`EQUIPE`, `BOT`; `label` sem `default`); `TicketNotePolicy` (nota sem autor ninguém apaga); `BotEffects::note` (`LiveRecords.php:24`, `LiveEffects.php:71`); `livewire/inbox/note.blade.php` | Só `EQUIPE` tem autor. | Caso `IA`, sem autor; o `match` obriga o rótulo. | Baixo. |
| Primeira resposta humana | `app/Enums/MessageOrigin.php::countsAsHumanReply` (lista positiva), chamada em `OutboundStatus.php:40` e `PanelEcho::adopt` (`PanelEcho.php:66`) | A IA, como origem nova, fica fora da conta (`MessageOriginTest` obriga a classificar todo caso). | Nada no enum. | Baixo no enum. |
| Eco do WhatsApp | `app/Services/Inbox/PanelEcho.php::match` (linhas 37–38 casam só `PAINEL` e `BOT`); `app/Services/Inbox/StoreInbound.php::recordActivity` (`fromMe` → `Ticket::recordOutbound`, sem olhar origem) | O eco `fromMe` que não casa vira `FORA_DO_PAINEL` e conta como humano. | `match` aceita a origem da IA (com janela própria); `recordActivity` não grava resposta humana para eco da IA. | **Alto:** SLA parado, `first_human_reply_at` falso e `{{espera}}` e relatórios errados. |
| Outras comparações com a origem | (a 131 completa com a varredura por valor cru em SQL e JS) Grep de `MessageOrigin::BOT`/`PAINEL`, `NoteOrigin::BOT`, `ClosedReason::BOT`, `PENDENTE`, `inBotTriage`: `TicketQueueQuery`, `AfterHoursReply`, `Ticket`, `MessageView`, `TransferTicket`, `ResendTicketMessage`, `InboundTicket`, `LiveMessages`, `AutoCloseClock`, `AutoCloseMessages`, `AutoCloseCandidates`, `HandOverTicket`, `ConcurrentReply`, `ConversationHandoff`, `Presence`, `Quote`, `OutgoingMessages`, `NoteMentions`, `LiveSessions`, `LiveQueue`, `TicketPolicy`, `MessagePolicy`, `UndoTicketChange`, `ClaimTicket`; views `inbox/timeline`, `queue-card`, `composer`, `inbox` | Cada uma decide algo por "é a Automação?" ou "é o painel?". | Revisar uma a uma: a IA é "automática" (como `BOT`) ou um terceiro caso? A tabela da tarefa lista cada arquivo com a decisão. | Médio: comportamento errado sem erro. |
| Autor na transcrição | `app/Services/Inbox/MessageAuthor.php::label` (`origin !== PAINEL` → sem nome); `TranscriptTimeline`, `TranscriptSync` | A Automação aparece sem nome; o rótulo "Automação · resposta automática" vem da bolha. | Selo próprio ("Gerado pela IA", com detalhes) na bolha e na transcrição exportada; `label` hoje devolveria nulo para a IA. | Médio: a IA passaria por "sem autor" sem selo. |
| Ator dos eventos | `app/Models/TicketEvent.php` (`actor_user_id` nulo = sistema, Automação ou cliente); `TicketTimeline::sentence`; `UndoTicketChange` ("mesmo ator" só com `actor_user_id` não nulo) | Nulo não distingue Automação de IA. | Coluna `actor_origin` (`equipe`/`bot`/`ia`), nula nas linhas antigas: decisão anotada no Desfazer (seção "O ator hoje e a porta para a IA", Ideia 1, neste arquivo). | Médio: sem a coluna, a Auditoria do ticket mistura Automação e IA. |
| Auditoria do sistema | `app/Models/AuditLog.php` (`actor_user_id` nulo + `actor_label` livre); `Auditor::record(..., ?string $actorLabel)`; `AuditLogText::message` (`actor_label ?? 'Sistema'`) | **Já aceita ator não humano** pelo `actor_label`. | Gravar `actorLabel: 'IA'`. Filtrar por origem pediria coluna. | Baixo. |
| Relatórios por responsável | `app/Services/Reports/AttendanceReport.php`: `responses` (`first_human_reply_at`, `assigned_user_id`) e `byAgent` (`join users` por `assigned_user_id`; `closed` conta encerrados do responsável); `ClosedReason::BOT` (`LiveRecords.php:31`) | Ticket sem responsável (`assigned_user_id` nulo) fica fora da tabela por pessoa; o "encerrado pela Automação" já se distingue por `ClosedReason::BOT`. | Métricas separadas: resolvido pela IA (encerrado pela IA, sem resposta humana), assistido (IA e humano), passado para humano (evento de passagem com motivo). Pede caso `IA` em `ClosedReason` e evento de passagem. | Médio: números de equipe inflados ou misturados. |
| `{{espera}}` | `AttendanceReport::medianFirstResponse`, `BotEffects::firstResponseMedian`, `Vars::wait`, `BotRun::vars` | Conta só `first_human_reply_at`. | Nada próprio: fica certa se a linha "Eco do WhatsApp" for feita. | Médio (herda o risco do eco). |

## Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| Medir sem toque emulado e "corrigir" o que já passa (CSS duplicado) | Médio | A 126 mede por `elementFromPoint` com toque emulado e só mexe no que falhar |
| `::before` de 44 de um alvo cobrir o vizinho (ex.: opções do `tag-picker` com 32 px uma sob a outra) | Médio | Opção de lista cresce de verdade (`min-height`), não por `::before`, como os itens do `flux:menu` |
| `DESIGN.md` descrever o pacote e não o código | Alto | 128–130 com fonte por afirmação e hex conferidos no `app.css` pelo comando da 128 |
| Alpine com CSP: expressão nova com mais de uma instrução quebra no build | Baixo (nada de Alpine novo previsto) | Lição: uma instrução por expressão; `npm run build` e o console no Chrome local |

## Perguntas em aberto

- **P1 (Encerrar e Transferir):** o pedido manda seguir o padrão check + forced-colors da Cor do sistema, mas aqui o rádio nativo está visível e o ponto dele já indica o estado sem cor (1.4.1 atendido). A. Só `forced-colors:has-checked:outline` no cartão; sem check, que duplicaria o ponto do rádio. **Recomendado.** B. Também o check no canto, igual ao da Cor do sistema (o que o pedido diz). Sem resposta, a 127 faz B, o pedido; com A, o `svg` fica de fora. **Decidido (13/12, dono): A.** A 127 entra só com o contorno em `forced-colors`, sem check; o rádio nativo já mostra a escolha.

## Lições aplicadas

PHPStan na config inteira (`vendor/bin/phpstan analyse`, sem caminho). Alpine CSP: uma instrução por expressão. Conferir no Chrome local (`npm run dev`) antes de `npm run build` e do checkpoint.


# Ideia 7 — `{{espera}}` na Automação

Branch `feat/tempo-de-espera` (a partir de `origin/main`). Uma PR só, quando o dono pedir. Tarefas 118 a 125 em `tasks/todo.md` (seção "Ideia 7"). Especificação: `docs/redesenho/04-ideias.md`, seção 7, **com as decisões do dono de 12/12** (abaixo). Skills: `planning-and-task-breakdown`; `doubt-driven-development` nas tarefas [doubt] (texto que vai ao cliente e regra da conta).

Consultas CodeGraph feitas no planejamento: `Vars AttendanceReport medianFirstResponse first response`; `MessageOrigin Message origin sender_type author`; `BotSimulator SimulatedEffects proximo_horario`; `first_human_reply_at first_wait_started_at markFirstHumanReply Ticket`; `BusinessHours isOpen nextOpeningLabel Holiday Sector`; `Distribuidora EditorConfig BuiltinVarsTest LiveEffects BotEffects`; `FlowBuilder branch node setor setor_id WorkflowTemplates install`; `LiveQueue enter waiting_since HandOverTicket`. Grep só para blade, testes e configuração.

## Decisões do dono (12/12)

- `{{espera}}` conta só a **primeira resposta humana** (equipe), nunca a Automação nem a IA que vier depois da v1. O filtro usa a origem da mensagem (`MessageOrigin`), de modo que um caso novo (IA) fique fora da conta. A lista positiva sozinha não basta quando a IA vier: `PanelEcho::match` só casa ecos `PAINEL` e `BOT` e `StoreInbound::recordActivity` chama `recordOutbound` por `fromMe`, sem olhar a origem; os dois também precisam olhar a origem (revisão, M-3).
- Considerar: setor antes da escolha, cache × mudança de horário, fuso, feriados, setores que não recebem, valores extremos, mediana zero e o simulador.
- Lições: PHPStan na config inteira; conferir no Chrome local o editor (lista de variáveis) e o simulador.

## O que o código já tem (conferido)

- **Primeira resposta:** `tickets.first_human_reply_at` e `first_wait_started_at` são gravados por `Ticket::recordOutbound`, chamado em `OutboundStatus` (linha 41) e `PanelEcho::adopt` (linha 66) com `origin !== MessageOrigin::BOT` (**lista de exclusão**: um caso `IA` novo contaria como humano), em `StoreInbound` (eco do celular, origem `FORA_DO_PAINEL`) e em `ApplyMessageChange::countAsReply` (reação do atendente). Automação, encerramento automático e fora do horário gravam com `BOT`.
- **Início da espera:** `waiting_since` nasce em `LiveQueue::queue` (entrega à fila) e no `HandOverTicket`: a triagem da Automação não entra na conta.
- **Relatório:** `AttendanceReport::responses()` já mede em segundos de expediente (`BusinessHours::businessSecondsBetween`, com feriados), por `opened_at`, sem importados; `median()` é privado e serve.
- **Horário:** `BusinessHours` é da empresa (não por setor). `isOpen` e `nextOpening` respeitam `Holiday` que fecha; `nextOpeningLabel` devolve `''` sem faixas (sempre aberto) ou sem abertura em 60 dias. Fuso: `app.display_timezone` dentro do `BusinessHours`; o banco em `app.timezone`.
- **Variáveis:** `BotRun::vars()` resolve as embutidas; `{{setor}}` vem da sessão, que **só o `MenuSetoresNode`** grava (`setor_id` e `setor`). `Vars::BUILTIN` alimenta o "Inserir variável" do editor (`EditorConfig`, automático) e o `FlowValidator` (pergunta não pode usar nome embutido). `BuiltinVarsTest` e `AutomationEditorTest` comparam as chaves na ordem. `editor.blade.php` linhas 273 e 305 listam as variáveis à mão.
- **Distribuidora:** cada ramo tem `… → nota → mensagem "_aviso" → transferir {setor fixo}`; o nome vira `setor_id` ao criar (`WorkflowTemplates::resolveGraph`). No aviso a sessão **não tem setor**: `{{setor}}` sai vazio ali hoje, e o exemplo da especificação ("Já te passo para o {{setor}}") sairia "Já te passo para o ." (ver P1).
- **Efeitos:** `BotEffects` tem só `LiveEffects` e `SimulatedEffects`; o `isOpen()` do simulado obedece ao relógio do simulador (aberto, fechado, real).
- **Simulador só lê:** `BotSimulatorReadOnlyTest` acusa escrita no banco **e** evento `KeyWritten` de cache. Em produção o cache é Redis (`CACHE_STORE: redis` no `docker-compose.yml`); só o `.env.example` local usa `database`, e os testes, `array`.

## Decisões de arquitetura

1. **Humano por lista positiva.** `MessageOrigin::countsAsHumanReply(): bool` = `PAINEL` ou `FORA_DO_PAINEL` (`in_array`, não `!== BOT`). `OutboundStatus` e `PanelEcho` passam a usá-lo. Hoje o comportamento é o mesmo (as origens de saída são essas duas e `BOT`); um caso `IA` futuro só fica fora da primeira resposta, do SLA e dos relatórios se `PanelEcho::match` e `StoreInbound` passarem a olhar a origem (hoje o eco `fromMe` de uma origem desconhecida vira `FORA_DO_PAINEL` e conta como humano); não implementado agora. O teste lista todos os casos com o valor esperado: caso novo sem classificação derruba o teste (o código já é seguro; o teste obriga a decidir em voz alta).
2. **Cálculo sem cache, no relatório.** `AttendanceReport::medianFirstResponse(?Sector $sector, CarbonInterval $window): ?int`: tickets cuja **primeira resposta humana foi dada na janela** (`first_human_reply_at` entre agora − janela e agora), com `first_wait_started_at`, sem importado, pelo `sector_id` atual do ticket (`null` = todos, inclusive a Fila geral); segundos de expediente como no relatório; **amostra de 0 s descartada** (resposta dada com a empresa fechada a quem esperava desde a véspera puxaria a mediana para zero logo depois de abrir); menos de 3 amostras (`MIN_SAMPLES`) → `null`. A assinatura aceita `?Sector` (a especificação diz `Sector`) por causa da P1.
3. **Cache de 60 s no efeito de produção.** `BotEffects::firstResponseMedian(?Sector): ?int`. `LiveEffects`: `Cache::remember('espera:'.($sector?->id ?? 'todos'), 60, fn () => ['s' => …])['s']` (array para que "sem dados" também fique em cache). `SimulatedEffects`: chama o relatório direto, sem cache, para o simulador continuar sem gravar nada. Só o número fica em cache; aberto/fechado e o texto são decididos a cada mensagem, então mudar o horário ou cadastrar feriado vale na hora. (A especificação punha o cache no `AttendanceReport`; mudou de lugar pelo contrato do simulador.)
4. **Texto puro e testável.** `Vars::wait(?int $seconds, bool $open, string $nextOpening): string`, na tabela abaixo.
5. **Setor da conta.** `setor_id` da sessão → setor existente (`find`, sem apagados) que recebe tickets → mediana dele; senão, a da empresa inteira (`null`). No `BotEngine::deliver` o aviso de encaminhamento (`encaminhamento_setor`/`_geral`) recebe `espera` do setor já resolvido, junto do `setor` que já passa (o `$extra` do `say` passa a aceitar `Closure(): string`).
6. **Aberto ou fechado por `$run->fx->isOpen()`**, não pelo `BusinessHours` direto: o relógio do simulador vale para `{{espera}}`.
7. **Nome reservado.** Com `espera` em `BUILTIN` o `FlowValidator` recusa pergunta com essa variável; um fluxo já publicado que pergunte `espera` teria a resposta do cliente trocada pelo tempo. A 123 confere rascunhos e versões antes do merge.

## O texto que o cliente lê

Degraus (P2, recomendação: **para cima**, nunca prometer menos do que a mediana):

| Mediana (expediente) | `{{espera}}` |
|---|---|
| até 60 s (inclui valores muito baixos) | cerca de 1 min |
| até 5 min | cerca de 5 min |
| até 10 min | cerca de 10 min |
| até 15 min | cerca de 15 min |
| até 30 min | cerca de 30 min |
| até 60 min | cerca de 1 hora |
| mais de 60 min | mais de 1 hora |
| menos de 3 respostas na janela, aberto | em breve |
| fechado ou feriado | a partir de amanhã às 8h (o `{{proximo_horario}}`) |
| fechado sem próxima abertura conhecida | em breve |

Frase do modelo (P1, recomendação a): "Certo! Seu protocolo é {{protocolo}}. Você entrou na fila. Tempo de resposta agora: {{espera}}." → "… Tempo de resposta agora: cerca de 5 min." / "… agora: em breve." / "… agora: mais de 1 hora." Workflows já criados a partir do modelo **não mudam** (o modelo só vale para workflow novo).

## Ordem e checkpoints

118 (origem) → 119 (cálculo) → 120 (texto) → **AT** → 121 (efeitos e cache) → 122 (variável no bot) → 123 (dicas do editor e conferência) → **AU** (Chrome) → 124 (modelo) → 125 (documento) → **AV** (revisor).

## Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| Fila acumulando: a mediana só vê quem já foi respondido e subestima a espera de quem está na fila agora | Médio | Aceito na v1 (é o que a especificação pede). Se o dono quiser, depois: usar o maior entre a mediana e a espera do ticket mais antigo sem resposta do setor. |
| Eco da Automação que chega depois da janela do `PanelEcho` vira linha `FORA_DO_PAINEL` e conta como humano | Baixo | Já existe hoje (SLA e relatório); fora do escopo, registrado. |
| `Cache::remember` dentro da transação do `exclusive` do bot | Baixo | Em produção o cache é Redis, então não há linha de banco gravada na transação (só o `.env.example` local usa `database`); uma chave por setor a cada 60 s. |
| Fluxo publicado com pergunta `espera` | Baixo | Conferência na 123; o validador barra os novos. |
| A IA, quando vier, também não para o SLA (mesmo campo) | Decisão futura | Coerente com o nome `first_human_reply_at`; decidir junto com a IA. |

## Perguntas em aberto (dono)

> Decididas pela sessão (o dono não respondeu em 2 h), seguindo as recomendações; a confirmar com o dono, reversíveis: **P1 = (a)** empresa inteira antes de escolher o setor, texto "Você entrou na fila. Tempo de resposta agora: {{espera}}."; **P2 = para cima** (tabela); **P3 = valor real no simulador**, sem gravar, "em breve" sem respostas recentes.

- **P1 — Setor antes da escolha (e a Distribuidora).** Sem setor escolhido no menu de setores, `{{espera}}` usa a mediana de quê? Na Distribuidora o aviso vem antes do Transferir e a sessão não sabe o setor. **Recomendação (a):** empresa inteira, e o aviso do modelo não nomeia o setor (frase acima), para não dizer "Vendas" ao lado de um tempo que é de todos. Alternativa (b): `{{espera}}` numa Mensagem logo antes de um Transferir com setor usa o setor desse Transferir (o motor passa a saber o bloco atual; +1 tarefa S, e o aviso pode dizer "Já te passo para o setor de Vendas").
- **P2 — Arredondamento e extremos.** **Recomendação:** para cima até o degrau (tabela), 0 a 60 s → "cerca de 1 min" (nunca "0 min" nem "imediato"), até 60 min → "cerca de 1 hora", acima → "mais de 1 hora". Alternativa: degrau mais próximo (16 min → "cerca de 15 min").
- **Revisão (13/12), decididas pela sessão, a confirmar com o dono:** (I-1) com a empresa aberta, se a mediana em expediente atravessa o fechamento (`BotEffects::closesWithin`: `addBusinessSeconds(now, mediana)` passa de `now + mediana`), o texto vira "a partir de {próxima abertura}"; no simulador só o relógio "real" confere (o "aberto" forçado não tem fechamento). (M-4) o "Atendimento padrão" (`DefaultWorkflow`), o modelo que o assistente instala, também usa `{{espera}}` no aviso da fila ("Você entrou na fila de {{setor}}. Tempo de resposta agora: {{espera}}."), com o setor já escolhido; só vale para instalação nova ou fluxo criado de novo, e os fluxos já salvos não mudam. (M-5) degraus 1, 5, 10, 15, 30, 60 min mantidos, como na especificação.
- **P3 — Simulador.** **Recomendação:** o valor real de agora (lê o banco, não grava), com o relógio do simulador decidindo aberto/fechado; sem respostas recentes mostra "em breve", como o cliente veria. Alternativa: com menos de 3 respostas, mostrar um exemplo fixo "cerca de 5 min" só no simulador.


# Ideia 5 — Cor do sistema

Branch `feat/cor-do-sistema` (a partir de `origin/main`, com a PR B já na main). Uma PR só, quando o dono pedir. Tarefas 112 a 117 em `tasks/todo.md` (seção "Ideia 5"). Especificação: `docs/redesenho/04-ideias.md`, seção 5, **com as mudanças do dono de 12/12** (abaixo). Fontes: `fluxui.dev/docs/theming` (Context7 `/websites/fluxui_dev`: o Flux lê `--color-accent`, `--color-accent-content` e `--color-accent-foreground`, claro em `@theme` e escuro em `@layer theme { .dark { … } }`; nos temas prontos, accent = 500, content = 600 no claro e 400 no escuro, foreground = branco ou o 950 nos tons claros) e a paleta do Tailwind 4.3.5 instalada (`node_modules/tailwindcss/theme.css`, em oklch, convertida aqui para hex sRGB; o teste da 113 é quem trava os valores).

## Decisões do dono (12/12)

- O Oceano continua padrão e não muda.
- As outras opções vêm das cores de destaque do Flux (Tailwind 4), adaptadas aos 7 tokens que a paleta troca (`accent`, `accent-hover`, `accent-content`, `accent-foreground`, `accent-soft`, `bubble-out`, `quote`), claro e escuro, com os pares que o `ThemeTokensTest` já mede para o Oceano.
- Seleção curta, sem cor que lembre estado (vermelho, âmbar, verde) nem a Automação.
- O admin escolhe em Configuração › Empresa, vale para todos, só a cor de destaque. Cartões com prévia (botão primário, bolha da equipe, selo de não lidas) nos dois temas. Setting `accent_palette` (enum), `data-accent` no `<html>`, blocos `[data-accent=…]` e `.dark[data-accent=…]` no `app.css`.
- Paleta que colide com a Automação troca `bot`/`bot-soft`, como o documento faz com a Violeta.

## A escolha das cores (medida)

Distância perceptual em OKLab (ΔE; 0 = igual). O piso é o que o Oceano já aceita hoje: accent↔bot 0,106 e bolha da equipe↔bolha do bot 0,025 no claro; 0,092 e 0,059 no escuro; accent↔`read` 0,113.

| Candidata (tom de texto) | Perto de | ΔE | Veredito |
|---|---|---|---|
| Red, Orange, Amber, Yellow, Lime, Green, Emerald | estado (erro, aviso, ok) | por definição | fora (regra do dono) |
| Rose-700 `#C70036` | `danger` `#BE1E2D` | 0,025 | fora: é o vermelho de erro |
| Pink-700 `#C6005C` | `danger` | 0,070 | fora: abaixo do piso |
| Sky-700 `#0069A8` | `read` `#006A8E` / Oceano | 0,043 / 0,069 | fora: é o tique de lida e quase o Oceano |
| Cyan-700 `#007595` | `read` | 0,033 | fora |
| Teal-700 `#00786F` | `ok` / `read` | 0,075 / 0,076 | fora: lembra "ok" |
| Blue | Oceano | — | já é o padrão |
| Violet-700 `#7008E7` | Purple-700 | 0,044 | uma das duas: fica a Purple (espaça melhor: Índigo↔Roxo 0,118, Roxo↔Fúcsia 0,102; com Violet seria 0,083) |
| **Indigo**, **Purple**, **Fuchsia** | entre si e o Oceano | ≥ 0,102 | **ficam** |

Resultado: **4 cartões: Oceano (padrão), Índigo, Roxo e Fúcsia.** Não há quinta cor que passe pelas regras: o que sobra fora da família roxa cai em estado, no `read` ou no próprio Oceano (ver P1).

**Automação.** As três colidem com o `bot` violeta `#6440C4`: Índigo (accent 0,087, texto 0,075) e Roxo (texto 0,084) pelo accent; Fúcsia pela bolha (0,015 contra o piso 0,025). Regra única: **nas três paletas novas, `bot`/`bot-soft` vão para o ciano do documento** (`#0A6C7D`/`#E0F3F6` no claro, `#4FD0E0`/`#0E2C33` no escuro). Com a troca, accent↔bot fica entre 0,214 e 0,338 e bolha↔bolha entre 0,037 e 0,133, acima do piso. No Oceano a Automação segue violeta.

## Valores finais

Tom cru do Tailwind 4 entre parênteses; **derivado** = 950 (ou 900) misturado a 55 % sobre o `surface` escuro `#151D2A` (o 950 puro, ex. `#2F0D68`, é saturado demais para fundo de bolha; o Oceano também usa fundos próprios). O `quote` é o `accent-content`, como no Oceano. No claro `accent-soft` = `bubble-out` (o Oceano tem dois tons quase iguais, ΔE 0,01).

| Paleta | Tema | `accent` | `accent-hover` | `accent-content` = `quote` | `accent-foreground` | `accent-soft` | `bubble-out` | `bot` / `bot-soft` |
|---|---|---|---|---|---|---|---|---|
| Oceano | claro | `#1763D1` | `#1354B5` | `#1450AB` | `#FFFFFF` | `#E3EEFF` | `#DDEBFF` | `#6440C4` / `#F0EBFF` |
| Oceano | escuro | `#6FA8FF` | `#8AB9FF` | `#8DBBFF` | `#06172F` | `#14284A` | `#1B3358` | `#B9A4FF` / `#2A2147` |
| Índigo | claro | `#4F39F6` (600) | `#432DD7` (700) | `#432DD7` (700) | `#FFFFFF` | `#E0E7FF` (100) | `#E0E7FF` (100) | `#0A6C7D` / `#E0F3F6` |
| Índigo | escuro | `#7C86FF` (400) | `#A3B3FF` (300) | `#A3B3FF` (300) | `#1E1A4D` (950) | `#1A1B3D` (derivado do 950) | `#24255C` (derivado do 900) | `#4FD0E0` / `#0E2C33` |
| Roxo | claro | `#9810FA` (purple-600) | `#8200DB` (700) | `#8200DB` (700) | `#FFFFFF` | `#F3E8FF` (100) | `#F3E8FF` (100) | `#0A6C7D` / `#E0F3F6` |
| Roxo | escuro | `#C27AFF` (400) | `#DAB2FF` (300) | `#DAB2FF` (300) | `#3C0366` (950) | `#2A0F4B` (derivado) | `#3A195F` (derivado) | `#4FD0E0` / `#0E2C33` |
| Fúcsia | claro | `#C800DE` (600) | `#A800B7` (700) | `#A800B7` (700) | `#FFFFFF` | `#FAE8FF` (100) | `#FAE8FF` (100) | `#0A6C7D` / `#E0F3F6` |
| Fúcsia | escuro | `#ED6AFF` (400) | `#F4A8FF` (300) | `#F4A8FF` (300) | `#4B004F` (950) | `#330D3E` (derivado) | `#481855` (derivado) | `#4FD0E0` / `#0E2C33` |

Contraste dos pares que o `ThemeTokensTest` mede (simulação com a mesma fórmula e as mesmas misturas do teste; todos ≥ 4,5:1, ícone/anel ≥ 3:1):

| Par | Índigo claro / escuro | Roxo claro / escuro | Fúcsia claro / escuro |
|---|---|---|---|
| `accent-foreground` sobre `accent` | 6,46 / 5,12 | 5,54 / 5,38 | **4,66** / 5,74 |
| `accent-content` sobre `canvas` | 7,53 / 9,26 | 6,58 / 10,45 | 5,84 / 10,54 |
| `accent-content` sobre `bubble-out` | 6,57 / 6,99 | 5,99 / 7,95 | 5,39 / 7,74 |
| `quote` sobre a caixa da citação na bolha | 5,76 / 7,92 | 5,24 / 9,00 | **4,72** / 8,87 |
| `read` sobre `bubble-out` | 4,94 / 7,35 | 5,16 / 7,39 | 5,23 / 7,14 |
| `ink-2` sobre `bubble-out` | 7,29 / 8,75 | 7,61 / 8,81 | 7,72 / 8,51 |
| `bot` sobre `bot`/15 no `canvas` (ciano) | **4,56** / ok | **4,56** / ok | **4,56** / ok |

O par mais justo de cada paleta está em negrito; o 4,56 do ciano é o valor do documento. A conta está reproduzida na tarefa 113 (o teste é a fonte da verdade; se algum valor cair abaixo, ajusta-se o tom um degrau, ex. fúcsia 700/800, e a tabela).

## O que o código mostra (base das tarefas)

- **Tokens.** `app.css` declara o claro em `@theme static` e o escuro em `@layer theme { .dark { … } }`, em hex. O `flux.css` (Flux 2.22) traz o seu `@theme`/`.dark` com zinc, que o nosso sobrescreve. `[data-flux-toast-dialog]` troca o `accent-content` fora de camada (continua valendo).
- **`ThemeTokensTest` (risco central).** `themes()` tira o primeiro `.dark {…}` e lê **todo** `--color-x: #hex` restante do arquivo, valendo o último. Blocos `[data-accent=…]` virariam o "claro" do Oceano e quebrariam `test_bolha_da_equipe_tem_token_proprio_e_texto_legivel` (`#ddebff`). O parser precisa ler o claro só do `@theme static {…}` e o escuro só do `.dark {…}` de `@layer theme`, e cada paleta por cima. O teste só lê `#RRGGBB`: os blocos vão em hex literal (não `var(--color-indigo-600)` nem oklch).
- **`wire:navigate` troca os atributos do `<html>`** (`replaceHtmlAttributes` em `livewire.esm.js`): a página nova traz o `data-accent` do servidor. Quem está logado pega a cor nova na próxima navegação, sem recarregar.
- **Empresa.** `App\Livewire\Settings\Company` (`authorize('admin')` no `mount` e em cada ação) tem o painel Logotipo, que grava na hora (`saveLogo`), e o formulário "Nome e assinatura" com `save()` → `CompanySettings::save(array)`. `CompanySettings` usa `Setting::get/put` com chaves `company.*` e setters próprios (`setLogo`). `updated()` apaga o "Salvo.".
- **Cartões com prévia.** A página Aparência já tem o padrão: `role="radiogroup"`, `<label>` com `<input type="radio" class="peer sr-only">`, miniatura SVG `aria-hidden` com hex fixos e `has-checked:border-accent has-checked:bg-accent-soft`. As miniaturas do Tema têm o azul do Oceano fixo (`#1763D1`/`#6FA8FF`).
- **Layouts com `<html>`.** `layouts/app/sidebar` (app) e `layouts/auth/simple` (login, 2 etapas, Primeiros passos, Instalação; já lê `CompanySettings`). `errors/layout`, `restore/progress` e `welcome` rodam sem banco ou fora do app: ficam Oceano (sem `data-accent`, valem os tokens base).
- **`theme-color`** do `partials/head` é `#1763D1` fixo. O violeta do bot só existe nos tokens (nenhum `#6440C4`/`#B9A4FF`/`#F0EBFF`/`#2A2147` fixo em views, JS ou PHP): a troca para o ciano alcança tudo.
- **`.dark` fora do `<html>`:** só o `emoji-picker` (o JS põe `dark` no componente). Dentro dele o bloco `.dark` repõe o accent do Oceano, mas o seletor de emoji não usa token de accent: sem efeito visível. `auth/card` e `auth/split` têm `class="dark"` fixo, mas não são usados (só `auth/simple`).
- **CSP.** `style-src 'self' 'unsafe-inline'`; script só do bundle; Alpine no build CSP (uma instrução por expressão, `ViewConventionsTest::test_expressao_de_evento_so_tem_uma_instrucao`).
- **Regra de testes do projeto:** nada de `assertSee` com `data-`/classe. O `data-accent` do layout se confere no Chrome; o teste fica no valor (`CompanySettings::accentPalette()`) e no evento.

## Arquitetura

- **`App\Enums\AccentPalette`** (string): `OCEANO = 'oceano'`, `INDIGO = 'indigo'`, `ROXO = 'roxo'`, `FUCSIA = 'fucsia'`; `label()` ("Oceano", "Índigo", "Roxo", "Fúcsia") e `themeColor()` (o `accent` claro, só para a `<meta name="theme-color">`; o `ThemeTokensTest` confere que é igual ao do bloco CSS, como o `TagColor::swatch()`).
- **`CompanySettings::accentPalette(): AccentPalette`** (`tryFrom` da chave `company.accent_palette`; ausente ou inválido → Oceano) e **`setAccentPalette(AccentPalette)`**. Setter próprio, fora de `save(array)`, que outros chamam.
- **CSS:** depois do `.dark` em `@layer theme`, um par de blocos por paleta, **Oceano incluído** (repete os valores base, guardado por teste): `[data-accent="x"] { 7 tokens (+ bot, bot-soft) }` e `.dark[data-accent="x"] { os mesmos }`. Especificidade: no `<html class="dark" data-accent="x">` o composto (0,2,0) vence o `[data-accent]` e o `.dark` (0,1,0). Como o escuro exige `.dark` **no mesmo elemento**, um `<g data-accent="x">` dentro de página escura recebe os tokens **claros** da paleta, e um `<g class="dark" data-accent="x">` os escuros: é isso que faz a prévia "nos dois temas" funcionar sem repetir hex no PHP.
- **Prévia** = miniatura SVG como a do Tema: fundos e texto base em hex fixos (canvas, surface, ink do claro e do escuro, como hoje), e só as partes da paleta com utilitário de token (`fill-accent`, `fill-accent-foreground`, `fill-bubble-out`): botão primário, bolha da equipe e selo de não lidas; metade clara num `<g data-accent>`, metade escura num `<g class="dark" data-accent>`. As miniaturas do Tema (Aparência) passam a usar `fill-accent` no mesmo esquema, com a paleta da empresa.
- **Gravar e aplicar:** cartão escolhido grava na hora (como o Tema e o Logotipo, e o painel fica fora do formulário "Nome e assinatura"): `wire:model.live="accentPalette"` → `updatedAccentPalette()` com `authorize('admin')`, valida pelo enum (`Rule::enum`), grava e despacha `accent-changed` com `palette`. Um ouvinte no bundle (`window.addEventListener('accent-changed', …)` troca `document.documentElement.dataset.accent`): a cor muda na hora para quem escolheu, sem expressão Alpine. Os demais usuários pegam na próxima navegação ou recarga (sem broadcast; ver P3).
- **Layout:** `data-accent="{{ CompanySettings::accentPalette()->value }}"` no `<html>` de `sidebar` e `auth/simple` (a tela de login mostra a cor do cliente, como já mostra o logo); `theme-color` claro vem de `themeColor()`. Sem script inline: o atributo vem pronto do servidor, sem piscar.
- **Fica como está:** gráficos (`chart-*`) e mapa de calor (`heat-*`) seguem azuis (cor por série, validada para daltonismo); estado, `read`, etiquetas e categorias do editor de fluxo não mudam; páginas de erro e de restauração ficam Oceano.
- ~~Sem auditoria da troca~~ (revisto na revisão de 12/12, M-2): Empresa já audita o contato para acesso, então a troca entra na Auditoria (`AuditAction::AccentPaletteUpdated`, grupo Configurações), só quando o valor muda.

## Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| Parser do `ThemeTokensTest` lê os blocos novos como o claro do Oceano | Alto (falso verde ou vermelho) | Tarefa 112 refaz o parser antes do CSS e prova que nada muda com o Oceano |
| Bloco claro e escuro de uma paleta com tokens diferentes (um token "vaza" do tema errado) | Médio | Critério da 113: cada paleta tem os mesmos 9 tokens nos dois blocos; só os 7 permitidos + `bot`/`bot-soft` |
| Ciano da Automação fica a 0,030 (claro) / 0,038 (escuro) do `read` | Baixo: o tique é ícone com forma (✓✓) ao lado da hora; é o valor do documento | Registrado; P2 |
| Fúcsia: branco sobre accent 4,66 e citação 4,72 | Baixo (passa) | O teste trava; se o dono achar fraca, o accent sobe para 700 |
| Cascata: `[data-accent]` fora de `@layer theme` venceria o `.dark` | Médio | Blocos dentro de `@layer theme`, depois do `.dark`; conferir no Chrome com `getComputedStyle` |
| Utilitários `fill-*` não gerados | Baixo | Tailwind varre `../views`; conferir no `npm run build` |
| Outra aba aberta fica na cor antiga até navegar | Baixo | Aceito (P3) |

## Perguntas em aberto

- **Respostas do dono (12/12): P1 = 4 cartões (Oceano, Índigo, Roxo, Fúcsia); P2 = ciano do documento para a Automação nas três cores novas; P3 = sem aviso pelo Reverb (vale na próxima navegação; quem escolhe vê na hora).**
- **P1. Quantas cores.** As regras deixam 3 cores distintas além do Oceano (4 cartões). Uma quinta seria Violeta (a 0,044 do Roxo, quase igual) ou Rosa (a 0,070 do vermelho de erro). **Recomendação: ficar com 4 cartões** (Oceano, Índigo, Roxo, Fúcsia).
- **P2. Automação nas paletas novas.** Ciano do documento (quase a cor do tique de lida) ou outra cor. **Recomendação: ciano do documento**; não há outra livre que fique longe das três paletas, do estado e do `read` ao mesmo tempo.
- **P3. Aplicar para todos na hora** (broadcast pelo Reverb) ou na próxima navegação. **Recomendação: próxima navegação**; quem escolhe vê na hora.

## Decisões tomadas no plano (sem pergunta)

- Grava ao escolher o cartão (padrão do Tema e do Logotipo); o retorno é a própria cor mudando e o rádio marcado (sem "Salvo." no painel); com auditoria quando o valor muda (revisão M-2).
- Login e telas de Acesso seguem a paleta; restauração e boas-vindas ficam Oceano (sem banco). Páginas de erro seguem a paleta quando o banco responde (revisão M-7) e caem no Oceano no erro de banco.
- `theme-color` e miniaturas do Tema seguem a paleta; gráficos e mapa de calor não.
- Nomes em português: Oceano, Índigo, Roxo, Fúcsia (`purple` do Tailwind = "Roxo"; "Violeta" fica livre para não confundir com o documento).

### Decisões da revisão (12/12)

- P1 = 4 cartões (Oceano, Índigo, Roxo, Fúcsia); P2 = ciano do documento para a Automação nas três cores novas; P3 = sem aviso pelo Reverb (vale na próxima navegação; quem escolhe vê na hora).
- M-3 mantida: as setas do teclado gravam a cada passo, como pede a tarefa 114 (o último vale; cada troca de valor gera um registro na Auditoria).
- M-5 mantida: o tique de lida difere do ciano da Automação pela forma (✓✓ ao lado da hora), decisão P2; bot↔read abaixo do piso 0,113 é aceito.
- Corrigidos: I-1 (menção em nota com `text-accent-content`), I-2 (check e contorno em forced-colors nos cartões de Empresa e do Tema), M-1 (`required`), M-2 (Auditoria), M-4 (Voltar reaplica a cor atual no `livewire:navigated`), M-6 (teste do 403), M-7 (páginas de erro).

## Consultas ao CodeGraph (checkout `C:/Projetos/chatbot`, branch `feat/cor-do-sistema`)

1. `codegraph explore "ThemeTokensTest accent bot-soft contrast"` (voltou ruído do Bot; o teste foi lido do arquivo).
2. `codegraph explore "Company CompanySettings Setting AccentPalette FluxAppearanceHash"` (saída não usada: `AccentPalette` não existe; a seguinte cobriu).
3. `codegraph explore "App\\Livewire\\Settings\\Company App\\Settings\\CompanySettings App\\Models\\Setting"` (`Company`, `CompanySettings`, `Setting`, raio de impacto e testes: `CompanyPageTest`, `SettingsFormsTest`, `AccessibleNamesTest`, `CompanyLogoTest`).
4. grep (fora do CodeGraph): `app.css` (tokens, `.dark`), `<html` nas views, `#1763D1` fixo, `flux.css`, `theme.css` do Tailwind, `replaceHtmlAttributes` do Livewire, CSP em `SecurityHeaders`.


# PR B — Ideias 3 e 4: atalhos de teclado na Fila e ações no Ctrl+K

Branch `feat/atalhos-e-acoes` (a partir de `origin/main`, com as Ideias 1 e 2 já na main). Uma PR só, quando o dono pedir. Tarefas 103 a 111 em `tasks/todo.md` (seção "PR B"). Especificação: `docs/redesenho/04-ideias.md`, seções 3 e 4. As tarefas seguem a recomendação da pergunta R1; se o dono escolher a outra opção, só a tarefa 111 muda.

## O que o código mostra (base das tarefas)

- **Teclado hoje.** `command-palette.js` tem um `keydown` único no documento, funções puras exportadas (`stepActive`, `isShortcut`, `escapeCloses`) testadas em `tests/js/command-palette.test.mjs` (node:test) e não abre a busca com outro `dialog[open]`. `escape-consumer.js`: quem consome o Esc chama `preventDefault`; os outros ignoram `defaultPrevented`.
- **Abrir ticket pelo clique.** O card da Fila (`queue-card.blade.php`) é um botão `.queue-card` com `wire:click="$parent.select(id)"` + `$store.openTicket.open(id, $el)` e `aria-current` vindo da store `openTicket` (`open-ticket.js`). `card.click()` é o mesmo caminho do clique. `queue-focus.js::firstFocusable` já separa card visível (`offsetParent`) de escondido (grupo "Na automação" recolhido, Fila escondida no celular).
- **Assumir.** `Inbox::claim()` (sem `authorize`: decide entre `ReplyClaim::claim` e `lost`, que põe aviso). O botão "Assumir" da barra do compositor só aparece com colega na conversa (`x-show`); sem colega, o envio assume (`$claimOnSend`, `data-claim-composer`). Conversa de outro: "Assumir de <nome>" chama `takeover(seenAssignee)` com `data-confirm`; `takeover` usa `authorize` (403).
- **Encerrar.** `Inbox::openPanel('close')` usa `authorize` (403). Há três cópias do botão: cabeçalho (desktop; no celular só para a dona), menu ⋮ (`lg:hidden`) e folha de detalhes. Políticas: `TicketPolicy::claim` (sem dono, fila humana, setor do usuário), `close` (dono, ou supervisor/admin), `takeover`.
- **Compositor.** O campo escuta `composer-focus` na janela (`focusField()`). O `composerMode` foca o campo ao abrir uma conversa **quando o foco está no body** (ver o item "Foco depois de Reabrir" da Ideia 2): por isso J/K precisam deixar o foco no card, senão o segundo J cai no campo.
- **Preferência da conta.** O modelo é a `queue_density`: migration própria, default em `User::$attributes`, cast, componente `App\Livewire\Account\QueueDensity` com teste `QueueDensityTest` (grava, valor inválido, sem usuário). A página Aparência é `resources/views/pages/settings/⚡appearance.blade.php` (componente anônimo de arquivo único, classe vazia) com painéis "Tema" e "Densidade da Fila".
- **Paleta Ctrl+K.** `App\Livewire\Search\Palette` devolve `screens` (`Navigation::visible`, que filtra pelo mesmo `gate` das rotas, travado por `NavigationTest::test_toda_rota_da_lista_existe_e_o_portao_confere_com_o_middleware`), `contacts` (só usuário ativo) e `tickets` (`readableBy` + `protocol ilike %termo%`, 5 no máximo). A view desenha os grupos na ordem Telas, Contatos, Tickets, cada opção é `<a wire:navigate role=option data-palette-option>`; "Nada encontrado" olha os três grupos. O clique numa opção fecha o diálogo; Enter clica a marcada. A paleta vive no layout (`layouts/app/sidebar.blade.php`), em todas as telas, e não sabe qual ticket o Inbox tem aberto (`Inbox::$ticketId` é `#[Locked]` de outro componente).
- **"Ir para" já existe:** é o grupo "Telas". Configuração aparece só pelo nome do item ("Setores"); a especificação pede "Configuração › …".
- **Nova conversa.** `NewConversation` abre pelo evento de navegador `start-conversation` (`#[On]`), mas só está montado em Inbox, Contatos e Histórico (com chave fixa; `ChildKeysTest` e `HistoryPageTest` conferem). `open(?int $contactId)` zera `phone`. Não há política: o botão da Fila aparece para todo usuário; a paleta só busca contato para usuário ativo. `PhoneFormat::toWaId` aceita 8 a 15 dígitos (10 ou 11 sem "+" ganham o 55) e `display` formata "(16) 99999-9999" só com 55.
- **Tema.** O Flux guarda a escolha no navegador: `$flux.appearance` (light/dark/system) e `window.Flux.dark` (Context7, docs do Flux: `Flux.dark = ! Flux.dark` funciona fora do Alpine). `flux:button` aceita `tooltip` e `tooltip:kbd`.

## Arquitetura

- **Um caminho de servidor para os atalhos de ticket.** `Inbox` ganha `#[On('ticket-shortcut')] shortcut(string $action)`: `claim` chama `claim()` só se `can('claim')`; `close` chama `openPanel('close')` só se `can('close')`; qualquer outro caso não faz nada, sem aviso e sem 403. O teclado (E, A) e a paleta (Assumir, Encerrar) disparam o mesmo evento de navegador (`$dispatch`/`CustomEvent` na janela, como o `start-conversation` já faz). As regras são as dos botões porque a decisão é a mesma política, conferida de novo no servidor.
- **A em conversa de outro** clica o "Assumir de <nome>" visível (mesma confirmação `data-confirm` e o mesmo `seenAssignee`); se ele não está na tela (sem permissão de tomar), cai no `ticket-shortcut` `claim`, que não faz nada. Nada de `$wire.takeover` direto.
- **`queue-keys.js`** (AltGr conta como sem modificador: no teclado brasileiro o "?" pode vir com Ctrl+Alt no Windows), no padrão de `command-palette.js`: funções puras exportadas e testadas (`shortcutFor(event)`, `isTypingTarget(el)`, `stepCard(count, current, action)`) e um `keydown` único no documento, ativo só se existir `[data-queue-keys]` na página (o Inbox o desenha só com a preferência ligada). Ignora: Ctrl/Alt/Meta, `repeat`, `isComposing`, `defaultPrevented` (respeita `escape-consumer.js`), qualquer `dialog[open]` e foco em campo de texto (input de texto, textarea, select, contenteditable, `role=combobox`/`textbox`). Tecla reconhecida e ativa leva `preventDefault` (senão o "r" entra no campo que acabou de ganhar foco).
- **J/K**: cards visíveis `.queue-card` (mesmo teste do `firstFocusable`); atual = o de `aria-current="true"`; sem atual, J abre o primeiro e K não faz nada; nas pontas não dá a volta. Abre com `card.click()`, depois `card.focus()` e `scrollIntoView({block:'nearest'})`: o foco fica no card, e J seguido funciona.
- **R** despacha `composer-focus` (o ouvinte já existe). **?** abre `<dialog id="queue-keys-help">` (diálogo nativo, fora das células do grid do Inbox, Esc nativo). **E** e **A** como acima.
- **Preferência**: coluna `users.keyboard_shortcuts` (boolean, padrão verdadeiro), no padrão da `queue_density`. O interruptor é um componente `App\Livewire\Account\KeyboardShortcuts` (como o `QueueDensity`: não há teste de página `⚡` como componente hoje) incluído na página Aparência. O JS não lê a preferência: o Inbox só desenha `data-queue-keys`, as dicas e o diálogo "?" com ela ligada; como o `wire:navigate` troca o `<body>`, a mudança vale na próxima tela, sem evento.
- **Dicas**: `tooltip:kbd` e `aria-keyshortcuts` no Encerrar do cabeçalho (desktop), no "Assumir" e no "Assumir de <nome>", só com a preferência ligada. No toque o tooltip do Flux não aparece, então não há regra extra.
- **Ações no Ctrl+K**: `App\Services\Search\PaletteActions::for(User, string $termo, ?int $ticketId)` devolve linhas `{label, url?|action?, phone?}`, nesta ordem (as do ticket primeiro: para o admin, "Ir para" tem uns 20 itens):
  - "Assumir <protocolo>" e "Encerrar <protocolo>" só se o ticket for `readableBy` e a política (`claim`/`close`) deixar; o id vem do navegador e não é confiável;
  - "Nova conversa" (usuário ativo); com termo que é telefone, "Nova conversa com (16) 99999-9999", sem filtrar pelo rótulo. Telefone = só dígitos, espaço e `()+-.`, pelo menos 10 dígitos, `toWaId` não nulo e **não** no formato de protocolo (`AAAA-NNNNNN`, ex.: "2026-000901", que de outro jeito viraria "(20) 2600-0901");
  - "Trocar tema (claro/escuro)";
  - "Ir para" = `Navigation::visible` (mesmo `gate` das rotas), com "Configuração › " antes dos itens da seção Configuração.
  O filtro de texto é o dobrado sem acento e caixa que `screens()` já usa. O grupo "Telas" sai (vira "Ir para" dentro de "Ações"). A ordem dos grupos passa a Tickets, Contatos, Ações.
- **Ticket aberto na paleta**: `Palette::$ticketId` (público, não travado: vem do navegador). A lista é desenhada no carregamento (`defer`), com o campo vazio e sem pedido novo ao abrir; por isso **todo** `open()` manda `ticketId = Alpine.store('openTicket')?.confirmed ?? null` e pede a lista de novo (no mesmo pedido que limpa o texto, com `pending = true` para o Enter esperar). Se o componente ainda não chegou, o envio vai no `afterContent`, depois que ele chega. Lista velha não vira 403: a execução passa pelo `Inbox::shortcut`, que confere a política de novo.
- **Botões da paleta**: ação sem URL é `<button type="button" role="option" data-palette-option data-palette-action="claim|close|new|theme">` (com `data-phone` na Nova conversa), **sem expressão Alpine** (texto digitado dentro de expressão dependeria do parser CSP). O clique é tratado em `command-palette.js`: `claim`/`close` → `CustomEvent('ticket-shortcut')` na janela; `new` → `CustomEvent('start-conversation', { detail: { phone } })`; `theme` → `window.Flux.dark = ! window.Flux.dark`. De "Sistema", a troca vira escolha explícita do oposto do que está na tela (o mesmo que a página Aparência faria).
- **NewConversation no layout**: montado uma vez em `layouts/app/sidebar.blade.php` (ao lado da paleta), e não mais em Inbox, Contatos e Histórico. Custo: um pedido `defer` a mais nas telas que não o tinham. Assim "Nova conversa" funciona de qualquer tela, e o problema que `ChildKeysTest` trava (remontar ao redesenhar a página) deixa de existir, porque o componente sai da árvore das páginas. `open()` ganha `string $phone = ''`, que preenche o campo "Ou um telefone novo".

## Acessibilidade e celular

- **WCAG 2.1.4 (atalho de uma tecla):** o interruptor cumpre (pode desligar). Os atalhos também só valem na tela do Inbox e fora de campo de texto, o que reduz o disparo acidental.
- **Leitor de tela:** sem `role="application"`. No modo de navegação, NVDA/JAWS consomem as letras (navegação rápida) antes da página, então não há conflito; no modo de foco as teclas chegam e valem as mesmas guardas. `aria-keyshortcuts` anuncia os atalhos nos botões; o diálogo "?" é lista com texto (não depende de `<kbd>` visual).
- **Celular:** sem teclado físico não há `keydown`; com teclado (tablet), J/K não acham card visível quando a Fila está escondida atrás da conversa e não fazem nada. As dicas são tooltip (só com ponteiro que paira).
- **Vocabulário:** "Automação" (nunca "bot") no diálogo e nas ações.

## Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| J seguido cai no compositor (foco no body ao abrir) | Alto | Foco no card depois do clique; checkpoint testa J, J, J, K com teclado |
| Atalho dispara ação de outro atendente ou 403 | Alto | Só pelo `Inbox::shortcut` com `can()`; takeover só pelo botão com confirmação; tarefa [doubt] |
| `ticketId` da paleta forjado | Médio | `readableBy` + política para listar; política de novo ao executar |
| Mover `NewConversation` para o layout quebra a abertura por Contatos, ficha, cartão de contato ou Histórico | Médio | Checkpoint abre por cada origem; `new-conversation-replay.js` segue valendo (mesmo placeholder) |
| Expressão Alpine com duas instruções (build CSP) | Médio | Uma instrução por atributo; tema no JS; console limpo no checkpoint |
| Diálogo "?" ou ouvinte virando célula do grid do Inbox | Baixo | `<dialog>` nativo (fora do fluxo fechado e aberto), sem componente Livewire novo no Inbox |

## Perguntas em aberto

- **R1. Tickets "por protocolo exato".** Hoje a paleta acha ticket por trecho do protocolo ("0009" lista vários). A especificação fala em "protocolo exato".
  - (a) **Recomendado:** manter a busca por trecho e pôr o protocolo exato em primeiro no grupo, que passa a vir antes dos outros. Ninguém perde o que já usa.
  - (b) Só o protocolo exato: lista mais curta, mas quem digita parte do protocolo não acha mais nada.
  A tarefa 111 está escrita com (a).

## Decisões tomadas no plano (sem pergunta)

- E abre o diálogo Encerrar (nunca encerra direto); A em conversa sem dono assume como o botão (inclusive quando o botão está escondido por não haver colega); A em conversa de outro passa pela mesma confirmação do "Assumir de"; sem permissão, nada acontece.
- J/K não dão a volta na lista; sem conversa aberta, J abre o primeiro card.
- A paleta não oferece "Assumir de <nome>" (precisa de confirmação e é raro): só "Assumir" de conversa sem dono.
- Ações silenciosas: atalho ou ação de paleta que não se aplica (inclusive por corrida) não mostra aviso.
- O interruptor fica em Aparência com a frase "Aperte ? na Fila para ver todos"; não há outro lugar de descoberta além dos tooltips e do "?".
- Testes: PHP só para a preferência, o `Inbox::shortcut`, o `PaletteActions`, a paleta e o telefone da Nova conversa; teclado por funções puras em `tests/js/queue-keys.test.mjs`.

## Consultas ao CodeGraph (checkout `C:/Projetos/chatbot`, branch `feat/atalhos-e-acoes`)

1. `command-palette.js escape-consumer.js open-ticket.js app.js`
2. `App\Livewire\Search Palette palette.blade.php`
3. `Appearance Minha conta Aparência settings appearance`
4. `TicketPolicy close take assume Inbox::close Inbox::take`
5. `palette.blade.php Navigation visible NavItem`
6. `Appearance prefersCompactQueue chooseQueueSort queue_density user preference toggle`
7. `TicketPolicy Inbox take close openClose assume`
8. `queue-card.blade.php queue-focus.js composer-focus`

Blade, JS e testes que o índice não cobriu foram lidos por grep (`palette.blade.php`, `⚡appearance.blade.php`, `composer.blade.php`, `header.blade.php`, `layouts/app/sidebar.blade.php`, `ChildKeysTest`, `PaletteTest`). Docs do Flux (tema e `tooltip:kbd`) pelo Context7.

---

# Ideia 2 — Reabrir ticket encerrado

Branch `feat/reabrir-ticket` (a partir de `origin/main`, com a Ideia 1 já na main). Uma PR só, quando o dono pedir. Tarefas 97 a 102 em `tasks/todo.md` (seção "Ideia 2"). Especificação: `docs/redesenho/04-ideias.md`, seção 2. As tarefas seguem as recomendações das perguntas R1 a R3. Se o dono escolher outra opção, só a tarefa citada na pergunta muda.

## Decisões do dono (12/12)

1. **Quem pode reabrir:** atendente do setor do ticket, supervisor e admin. Quem reabre vira o responsável.
2. **IA depois da v1:** o evento guarda o ator pessoa (`actor_user_id`), como no Desfazer. A coluna de origem (`actor_origin`) fica para quando a IA vier, e nada aqui a impede.
3. **Reaproveitar a Ideia 1:**
   - as travas (`Ticket::lockOpening`, `Sector::lockForReceiving`);
   - os tipos de evento em `TicketEventText` e `TranscriptQuery::EVENTS`;
   - o padrão de aviso (toast do `UndoesTicketChange`);
   - o "nulo nunca casa com nulo".
   Valem também as lições da Ideia 1:
   - build CSP do Alpine: uma instrução por expressão;
   - componente montado no Inbox não vira célula do grid;
   - o PHPStan roda na config inteira.

4. **R1, R2 e R3 respondidas (12/12), todas como recomendadas.** R1: recomeça (cliente sem resposta: a espera do SLA recomeça na reabertura; última mensagem nossa: sem espera). R2: só o ticket mais recente do mesmo contato e canal reabre, dentro da janela. R3: sem a métrica de tempo de atendimento agora; o evento `reopened` guarda as datas (`previous.closed_at` e `created_at`) para somar depois. As tarefas 99 e 100 já estavam escritas assim.

## O que o código mostra (base das tarefas)

- **Índice do CodeGraph velho.** O checkout `C:/Projetos/chatbot` está em `main` no #218 (`8d269da2`). Os 16 arquivos de `app/` que mudaram depois disso (a Ideia 1 e a PR A: `UndoTicketChange`, `TicketPolicy`, `TicketEventText`, `TranscriptQuery`, `CloseTicket`, `Inbox`, `PreviousTicket`…) foram lidos direto do worktree.
- **Um aberto por contato e canal.**
  - `InboundTicket::openFor` trava `Ticket::lockOpening(contato, canal)`, procura o aberto do par e, se não acha, cria outro.
  - O índice `tickets_one_open_per_contact_channel` garante o mesmo no banco.
  - O par é contato **e canal**: o mesmo contato pode ter outro aberto em outro canal, já hoje.
- **Encerrado na tela.**
  - Ticket encerrado chega ao Inbox pela aba "Encerrados" da Fila (`TicketQueueQuery::closedTab`: últimos 7 dias, até 50), pela busca, pelo Ctrl+K e pelo link `/inbox?ticket=`.
  - A faixa `ok` está em `resources/views/livewire/inbox/inbox.blade.php:34-45` e já diz: "Se o cliente escrever de novo, abre um ticket novo."
- **A folha do atendimento anterior** (`PreviousTicket`) abre por cima da conversa atual do **mesmo contato**. Ali o contato quase sempre tem um ticket aberto mais novo, e a reabertura seria recusada. Sem botão nela.
- **Histórico.**
  - `inHistoryOf` filtra `status = encerrado`, então o reaberto sai do Histórico e da aba "Encerrados". Ao encerrar de novo, volta, com o `closed_at` novo.
  - O `History\Index::select` dá 404 para quem não está encerrado.
  - O painel já aberto se redesenha pelo `HistoryTicketView::for`, que usa `inHistoryOf` e devolve `ticket` nulo, sem 404. A tarefa 102 trava isso.
- **Encerramento automático (bloqueia).**
  - `AutoCloseClock::step` conta a partir da última mensagem que conta (`LastCountingMessage`) ou da marca `auto_close_warned_at`. Os dois são de **antes** do encerramento.
  - Por isso, um ticket encerrado por inatividade e reaberto voltaria a fechar na rodada seguinte (a cada minuto), com uma segunda despedida.
  - Um encerrado à mão, com a última mensagem nossa e velha, levaria na hora o aviso "Ainda está por aí?".
  - O pré-filtro SQL `AutoCloseCandidates` usa a mesma base.
  - É preciso um piso "desde a reabertura" nos dois lugares (tarefa 98).
- **SLA (bloqueia).**
  - O `CloseTicket` não zera `waiting_since` nem `sla_*`. Um ticket encerrado com o cliente esperando guarda a espera velha.
  - Ao voltar a `em_atendimento`, o `SlaClock` o estoura na rodada seguinte: evento `sla_breached`, alarme e som.
  - Zerar só a espera não basta. O passo "adotar" do `SlaClock` reabre a espera com a última mensagem do cliente (`last_inbound_at`), que também é velha.
  - Pergunta R1.
- **Automação.** O `CloseTicket` fecha a `BotSession`. A reabertura vai para `em_atendimento`, nunca para `pendente`, e não toca a sessão. O comentário dos `lockBotSession` ("nada devolve um ticket a pendente") continua verdadeiro.
- **Relatórios.**
  - O `AttendanceReport` conta tickets por `opened_at`, uma linha por ticket. O reaberto já conta uma vez.
  - A 1ª resposta (`first_wait_started_at`/`first_human_reply_at`) não muda, então a mediana e o % de SLA medem só a primeira espera.
  - `by_agent` usa o responsável atual: a reabertura passa o ticket para quem reabriu, como a transferência já faz.
  - **Não existe métrica de "tempo de atendimento"** (nada lê `closed_at` nos Relatórios). "Soma os trechos" não tem onde entrar (pergunta R3).
- **Desfazer (Ideia 1).**
  - O `UndoTicketChange::untouched` recusa quando há evento posterior. Depois do `reopened`, desfazer o encerramento é recusado sem código novo, e só ganha um cenário.
  - Desfazer a reabertura fica fora: quem reabriu por engano encerra de novo.
- **Encerrados que não reabrem.**
  - `IMPORTADO`: o `closed_at` é a data da mensagem importada e pode cair na janela.
  - `MESCLADO`: é o perdedor de `MergeLidContact`, cujo contato foi absorvido.
- **Configuração.**
  - `AutoCloseSettings::minutes()` recusa valores abaixo de 15, por isso o campo novo precisa de leitor próprio, que aceite 0.
  - As chaves aceitas ficam em `KEYS`.
  - A tela é `App\Livewire\Settings\AutoClose` + `settings/auto-close.blade.php`.
- **Tempo real.**
  - O `TicketUpdated` vai para `inbox` e `ticket.N`.
  - A Fila dos colegas tira o ticket de "Encerrados" e o mostra em atendimento com o novo dono.
  - Quem está com a conversa aberta vê a faixa sumir e a barra de "assumir", porque o dono é outro.
  - O Histórico relê a lista.

## Arquitetura

- **`App\Actions\Inbox\ReopenTicket` (100).** `__invoke(Ticket $ticket, User $by): bool`. Falso quer dizer recusado, com um aviso só, como no Desfazer.
  - Numa transação, as travas vão na ordem da casa: `Ticket::lockOpening(contato, canal)` → setor (`Sector::lockForReceiving`, quando há setor) → ticket (`lockForUpdate`). É a mesma ordem do `UndoTicketChange` e da ingestão.
  - Recusa quando:
    - o ticket não está `encerrado`;
    - `closed_reason` é `importado` ou `mesclado`;
    - a janela é 0 ou `closed_at` passou de N horas;
    - o par contato e canal tem ticket mais novo (qualquer status, fora `importado` e `mesclado`) ou outro aberto (R2);
    - o setor não recebe mais;
    - `$by` está inativo ou não pode pelo setor (`canHandleSector`).
  - Grava:
    - `status = em_atendimento` e `assigned_user_id = $by`;
    - `closed_at`, `closed_reason`, `close_reason_id`, `close_summary` e `auto_close_warned_at` nulos;
    - `reopened_at = now()`;
    - SLA conforme R1.
  - Evento `reopened`: ator `$by`, payload `['previous' => [closed_at, closed_reason, close_reason_id, close_summary, assigned_user_id]]`. Fica aninhado para o `TicketTimeline::referencedIds` não ler como setor ou pessoa. Só ids e o texto do resumo, sem nomes.
  - `TicketUpdated` sai depois do commit.
- **`TicketPolicy::reopen(User, Ticket)` (100).** Guarda a mesma regra, sem as travas, para o botão aparecer só quando vale. A ação confere de novo sob as travas, porque é ela que protege contra corrida.
- **Corrida com mensagem do cliente.** As duas pegam o `lockOpening` do par. A trava também é pega por todo outro caminho que cria ou move ticket do par: `StartConversation` (que chama o `OpenTicketByAgent`), `ImportedTicket` e `MergeLidContact`.
  - Se a mensagem chega antes, o `openFor` cria o ticket novo e a reabertura é recusada (ticket mais novo).
  - Se a reabertura chega antes, a mensagem cai no ticket reaberto, que agora é o aberto do par.
  - Nos dois casos, nunca há dois abertos.
- **`tickets.reopened_at` (98).** Coluna nova, `timestamp` nulo, sem índice. É o piso do relógio do encerramento automático: `AutoCloseClock` conta de `max(última mensagem, reopened_at)`, e `AutoCloseCandidates` usa `greatest(...)` no mesmo corte.
- **Inbox (101).**
  - Concern novo `ReopensTicket` (no molde do `UndoesTicketChange`), com `reopen()`.
  - O `render` passa `canReopen` só quando o ticket aberto está encerrado: uma consulta.
  - Botão "Reabrir" na faixa `ok`, com `wire:click="reopen"` (uma instrução, por causa do build CSP).
- **Onde fica o botão:** só na faixa do Inbox. Ela cobre a aba "Encerrados", a busca, o Ctrl+K e os links.
  - Na folha do anterior, quase sempre seria recusado.
  - O Histórico é tela de busca e leitura.
  - Não é pergunta ao dono.

## Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| O encerramento automático fecha o reaberto na rodada seguinte (2ª despedida ao cliente) | Alto | 98: piso `reopened_at` no relógio e no pré-filtro, e a reabertura limpa `auto_close_warned_at` |
| SLA estoura na hora com a espera de antes do encerramento | Alto | R1: a reabertura regrava a espera; cenário com `SlaClock` rodando depois |
| Mensagem do cliente no meio da reabertura | Alto | `lockOpening` antes de tudo e a recusa por ticket mais novo; cenário de ordem nos testes de 100 |
| Dois atendentes clicam juntos | Médio | `lockForUpdate` no ticket e status conferido sob a trava; o segundo recebe o aviso |
| Ticket reaberto some do Histórico com o painel aberto | Baixo | O `HistoryTicketView::for` devolve nulo; 102 trava sem 404 |
| Testes que exigem a lista completa de tipos | Médio | 99 marcada [testes]: `TicketEventVerbTest`, `TicketTimelineTest::test_todo_tipo_gravado_pelo_app_tem_rotulo`, `TranscriptQueryTest` |
| Faixa no celular passa de 2 linhas com o botão | Baixo | 101: botão `xs` na mesma linha; conferente a 390 px |

## Perguntas em aberto

- **R1. SLA do reaberto: conta de onde?** A espera de antes do encerramento estouraria o SLA na hora.
  - **Recomendação: A.**
    - Se o cliente estava sem resposta (`last_inbound_at > last_outbound_at`), a espera recomeça na reabertura: `waiting_since = now()`, com `sla_warn_at`, `sla_due_at`, `sla_warned_at`, `sla_breached_at` e `sla_alarm_muted_at` nulos, para o `SlaClock` recalcular.
    - Se a última mensagem foi nossa, a espera fica nula e recomeça na próxima mensagem do cliente.
    - O tempo encerrado não conta contra a equipe.
    - A 1ª resposta dos Relatórios não muda quando o ticket já tinha resposta humana. Se ele foi encerrado sem nenhuma, a primeira resposta depois da reabertura grava `first_wait_started_at` com a espera nova, e o relatório mede a espera desde a reabertura (com B, mediria desde a mensagem original, contando o tempo encerrado).
  - B: manter a espera de antes (estoura na hora se já tinha passado do prazo).
  - Tarefa afetada: 100.
- **R2. Qual ticket pode ser reaberto?** A especificação barra só o "aberto mais novo". Se o cliente escreveu depois do encerramento e esse ticket novo também já foi encerrado, reabrir o antigo partiria a conversa em dois tickets fora de ordem.
  - **Recomendação: só o ticket mais recente do par contato e canal** (nenhum mais novo, aberto ou encerrado; um `importado` ou `mesclado` mais novo não conta). O par é o mesmo do índice: aberto em outro canal não bloqueia.
  - Alternativa: só barrar aberto mais novo, como está no documento.
  - Tarefa afetada: 100 (uma condição).
- **R3. "Tempo de atendimento soma os trechos."** Essa métrica não existe nos Relatórios. Hoje há abertos, mediana da 1ª resposta, % no SLA, por setor e por pessoa.
  - **Recomendação: não criar a métrica nesta PR.** O evento `reopened` guarda o `closed_at` anterior, e uma métrica futura pode somar os trechos pelos eventos `closed`/`reopened`.
  - A 102 só trava "conta uma vez".
  - Se o dono quiser a métrica agora, entra uma tarefa nova de Relatórios (M), com a definição do que é "atendimento".

## Decisões tomadas no plano (sem pergunta)

- Janela `reopen_hours` de 0 a 168 (7 dias, o mesmo da aba "Encerrados"), padrão 24, 0 desliga.
  - Não depende do "Encerrar chamados parados" ligado.
  - Valor inválido volta ao padrão na leitura, como os outros campos.
- `importado` e `mesclado` não reabrem.
- Ticket sem setor (fila geral): sem trava de setor; reabre quem o `canHandleSector(null)` aceita (qualquer atendente ativo, como no assumir).
- **Nota ao dono (não é pergunta):** pela regra de hoje (`openFor`), o cliente que volta escrevendo já abre um ticket novo, e aí o "Reabrir" do antigo some. O "por quê" da especificação só se cumpre quando o atendente reabre antes de o cliente escrever (ex.: encerrou cedo demais ou quer retomar). Recomendação: seguir a especificação (a reabertura é sempre manual); juntar a mensagem nova ao encerrado mudaria a regra de SLA, e o documento recusa isso.
- A Automação não volta.
- Não há "Desfazer" da reabertura.
- Sem diálogo de confirmação: a reabertura é reversível (encerrar de novo).
- Recusa: um toast `warning` só, "Não dá para reabrir: o prazo acabou ou o cliente já tem outro atendimento."
- Sucesso: toast "Ticket {protocolo} reaberto.", e a conversa fica aberta com o compositor liberado.

## Consultas ao CodeGraph (checkout `C:/Projetos/chatbot`, índice no #218)

`UndoTicketChange TicketPolicy TicketEventText`; `CloseTicket ClosedReason Ticket lockOpening`; `AttendanceReport AutoCloseSettings`; `Inbox undo open selected TicketPanel`; `InboundTicket openFor`; `auto close tickets job AutoCloseMessages auto_close_paused_at`; `SLA waiting_since sla_due_at sla_breached first_response`; `AutoCloseClock LastCountingMessage AutoCloseRun`; `InboundTicket openFor resolve`; `AutoCloseCandidates ids TicketUpdated broadcastOn canHandleSector`.

Lidos direto do worktree: o que mudou depois do #218 (`git diff --name-only 8d269da2 HEAD -- app`) e o que o CodeGraph cortou (`AttendanceReport`, `TicketQueueQuery`, `Ticket`, `SlaClock`, `ClaimTicket`, `TicketTimeline`, `History\Index`, `HistoryTicketView`, `AutoClose` blade). As buscas em blade foram por grep.

Doubt: o plano foi feito por um subagente. Não houve revisor de contexto limpo nem revisão cruzada entre modelos (contexto não interativo, então essa revisão foi pulada). As tarefas [doubt] levam `doubt-driven-development` no pedido ao `revisor`.

---

# Ideia 1 — Desfazer transferir/encerrar

Branch `feat/desfazer-transferir-encerrar` (a partir de `origin/main`). Uma PR só, quando o dono pedir. Tarefas 92 a 96 em `tasks/todo.md` (seção "Ideia 1"). A 96 só entra se a pergunta D1 for respondida com a opção B. Especificação: `docs/redesenho/04-ideias.md`, seção 1.

## Decisões do dono (12/12)

1. Segue a especificação: toast "Desfazer" por 6 s e prazo de 60 s no servidor (era 10 s; decisão do dono sobre o I2: o aviso pausa com mouse ou foco sobre ele, e o prazo precisa cobrir a pausa; a recusa por evento, mensagem ou nota posterior continua protegendo). Volta status, setor, responsável, `closed_*`, `close_reason_id` e `close_summary`. Recusa se chegou mensagem nova, se o ticket mudou de novo ou se outra pessoa mexeu nele. O desfazer grava um evento novo e aparece na Auditoria. Só quem fez pode desfazer.
2. **IA depois da v1** (`docs/automacao-e-ia.md`): o evento e a Auditoria guardam o autor de um jeito que aceite, no futuro, um autor que não é pessoa. Nada de IA é criado agora.
3. **Toast com ação:** usar o Flux toast, se a versão grátis tiver o botão (tem; ver abaixo).

## O que o código mostra (base das tarefas)

- **Ações (os nomes do documento ainda valem).**
  - `TicketPanel::transfer()` chama `TransferTicket` (sem pessoa: evento `transferred`) ou `HandOverTicket`. Com pessoa e outro setor, o `HandOverTicket` grava `transferred`; com pessoa no mesmo setor, grava `reassigned`. O painel "Transferir" produz os dois tipos.
  - `TicketPanel::close()` chama `CloseTicket`.
  - As três ações devolvem `bool` e têm de 27 a 33 chamadores (Automação, encerramento automático, seeders, testes). **A assinatura não muda.** O id do evento sai de uma consulta no `TicketPanel`.
- **O que cada ação muda.**
  - `TransferTicket`: `sector_id`, `assigned_user_id` e `status`. Se o ticket estava `PENDENTE` (triagem), também zera `waiting_since` e `sla_*`, abandona a `BotSession` e grava `bot_ended_by_team` **depois** do `transferred`.
  - `HandOverTicket`: o mesmo, com a pessoa.
  - `CloseTicket`: `status`, `closed_at`, `closed_reason`, `close_reason_id` e `close_summary`. Também zera `auto_close_paused_at` (o "Não fecha sozinho"; o documento não cita, mas o retrato precisa cobrir) e, se o ticket estava em triagem, fecha a `BotSession` ativa.
  - Só o `PENDENTE` tem sessão viva. Os dois `lockBotSession` dizem: "nada devolve um ticket a pendente; quem criar uma reabertura para pendente revisa esta trava". O desfazer de uma ação feita na triagem seria essa reabertura (pergunta D1).
- **Um aberto por contato e canal.**
  - Índice `tickets_one_open_per_contact_channel`, com `WHERE status <> 'encerrado'`.
  - Mensagem que chega depois do encerramento **abre outro ticket** (`InboundTicket::openFor`, sob `Ticket::lockOpening`). Por isso a mensagem nova não aparece no ticket encerrado, e reabri-lo bateria no índice.
  - O desfazer do encerramento usa a mesma trava (`lockOpening`) e confere duas coisas pelo par contato e canal: nenhuma mensagem depois do retrato e nenhum outro aberto.
- **Mensagens e eventos.**
  - `AnnounceInbound` grava `message_in`/`message_out` para toda mensagem ao vivo ou recuperada (a importada não grava).
  - A conferência de mensagem nova olha a tabela `messages` (contato + canal, `id > before.last_message_id`), não só os eventos. Assim cobre a mensagem que foi para um ticket novo e qualquer envio ao cliente, de entrada ou de saída.
  - Uma resposta que já estava na fila antes de encerrar continua saindo depois do encerramento (`SendTicketMessage::closedBeforeSending` só barra o aviso automático). Ela foi criada antes do retrato e não bloqueia o desfazer.
- **Mensagem ao cliente no encerramento (despedida, pesquisa).**
  - O encerramento manual não manda nada ao cliente. A despedida só existe no encerramento automático (`AutoCloseMessages`, ator nulo), e não há pesquisa de satisfação no código.
  - Encerramento automático e da Automação têm ator nulo e nunca são desfazíveis, porque o desfazer exige o mesmo ator humano. **Não é pergunta ao dono.**
  - Fica uma guarda para o futuro: se um dia o encerramento manual mandar algo, a mensagem criada depois do retrato já faz o desfazer recusar.
- **Avisos que não voltam.**
  - A transferência para a fila dispara `TicketQueued` (o som da fila do setor).
  - A entrega a uma pessoa dispara `TicketAssigned`, uma notificação ao colega no sino.
  - O desfazer não apaga esses avisos (pergunta D2). A lista se corrige pelo `TicketUpdated`.
- **Tempo real.** As ações disparam `TicketUpdated` (broadcast depois do commit). O desfazer dispara o mesmo, e a Fila e a conversa se redesenham sem evento novo.
- **SLA e encerramento automático.**
  - Fora da triagem, transferir e encerrar não mexem em `waiting_since` nem em `sla_*`, então não há relógio a restaurar.
  - Se o SLA estourar (`sla_breached`) ou o encerramento automático agir (`closed`, ator nulo) dentro do prazo, surge um evento posterior, e o desfazer recusa.
  - O `auto_close_paused_at` volta pelo retrato.
- **Relatórios.** O `AttendanceReport` lê o estado atual do ticket (`status`, `closed_at`, `closed_reason`), não os eventos. O desfazer restaura o estado, e o relatório fica certo. Histórico e "atendimentos anteriores" também leem o status.
- **Auditoria.**
  - A tela Auditoria (`App\Livewire\Audit\Index`) lista `TicketEvent`, com o selo `TicketEventText::verb($type)` e o ator `actor?->name ?? 'Sistema'`.
  - O `Auditor`/`AuditLog` é o "Log do sistema" e não entra aqui.
  - O `verb()` só recebe o tipo. Por isso são **dois tipos novos**, `transfer_undone` ("desfez a transferência") e `close_undone` ("desfez o encerramento"), e não um `undone` só como diz o documento. As frases saem exatas, o filtro da Auditoria separa os dois e não entra lógica nova no `verb()`.
- **Flux toast com botão.**
  - O `livewire/flux` v2.22.0 grátis serve o `flux-lite.min.js`, que tem `hydrateAction`. O `Flux::toast(action: [...])` existe em `InteractsWithComponents`.
  - O Context7 (fluxui.dev, "toast actions") confirma o formato `action: ['label' => 'Desfazer', 'event' => 'ticket-undo', 'params' => ['eventId' => …]]`. O componente o recebe com `#[On('ticket-undo')]`.
  - Com Livewire 4.4.10 (≥ 4.4.4), o botão mostra o spinner durante o pedido e fecha o toast no fim.
  - O `<flux:toast />` fica em `@persist('toast')` (`layouts/app/sidebar.blade.php:93`).
  - O botão do Flux tem 32 px (`h-8`).

## O ator hoje e a porta para a IA

- **`ticket_events`:** só tem `actor_user_id` (FK para `users`, `nullOnDelete`). Nulo é lido como sistema, Automação ou cliente. O tipo do evento (`bot_*`) e o payload (`reason: bot`/`inatividade`) dizem qual. A Auditoria mostra "Sistema", e o `TicketTimeline::sentence` usa o rótulo de `TYPES` quando não há ator.
- **`audit_logs`:** já tem `actor_user_id` + `actor_label` (texto livre), que serve para quem não é usuário.
- **Convenção da casa para autor que não é pessoa:** enum de origem com valor gravado (`MessageOrigin::PAINEL|BOT|CONTATO|FORA_DO_PAINEL`, `NoteOrigin::EQUIPE|BOT`, `ClosedReason::BOT`).
- **Mudança mínima que não fecha a porta (feita nesta PR, sem coluna nova):**
  - o "mesmo ator" do desfazer é `actor_user_id !== null && actor_user_id === $by->id`. Nulo nunca casa com nulo, e ação da Automação (ou da IA) não é desfazível pelo toast de uma pessoa;
  - os tipos novos têm rótulo em `TYPES` que lê bem sem ator ("Transferência desfeita", "Encerramento desfeito"), para quando o autor não for pessoa;
  - o payload do evento novo guarda só ids (`undone_event_id`), nada de nome.
- **Quando a IA vier (não agora):** uma coluna `actor_origin` em `ticket_events` no mesmo molde do `MessageOrigin` (`equipe`/`bot`/`ia`), nula nas linhas antigas. Nada desta PR precisa mudar para isso.

## Arquitetura

- **Retrato `before` (92).**
  - Gravado dentro da transação de cada ação, a partir da linha travada.
  - Transferir e reatribuir: `status`, `sector_id`, `assigned_user_id` e `last_message_id`. Este último é o maior `messages.id` do par contato e canal.
  - Encerrar: o mesmo, mais `closed_at`, `closed_reason`, `close_reason_id`, `close_summary` e `auto_close_paused_at`.
  - O `CloseTicket` passa a ler a linha com `lockForUpdate` depois da trava da sessão, sem mudar a ordem sessão → ticket.
  - O `TicketTimeline::referencedIds` ignora o `before` (só lê inteiros no primeiro nível).
- **`App\Actions\Inbox\UndoTicketChange` (93).** `__invoke(TicketEvent $event, User $by): bool`.
  - Falso quer dizer recusado. Os motivos não vão para a tela: o toast é um só.
  - Numa transação, as travas vão na ordem da casa:
    - encerrar: `Ticket::lockOpening(contato, canal)`, depois o ticket;
    - transferir: o setor de origem (`lockForUpdate`, recusa se apagado), depois o ticket.
  - Restaura com um `update` das colunas do retrato, grava `transfer_undone`/`close_undone` com ator `$by` e `undone_event_id` e dispara `TicketUpdated`.
  - O original não é apagado.
- **`TicketPolicy::undo(User, TicketEvent)` (93):** usuário ativo e ator do evento igual a ele. Não exige `view`: quem transferiu para um setor que não vê ainda pode desfazer.
- **Inbox (94).**
  - `TicketPanel::transfer()`/`close()` passam a devolver `?int`, o id do evento. Ele vem do último evento do tipo, feito por esse ator nesse ticket, consultado logo depois do sucesso.
  - O `Inbox` guarda `#[Locked] ?int $lastUndoableEventId` e põe a ação no toast.
  - `#[On('ticket-undo')] undo(int $eventId)` confere o id contra o guardado e busca o evento **pelo id, não pelo `selected()`**. Motivo: o `ticketId` foi zerado ao encerrar, e quem transferiu pode ter perdido o `view`.
  - Chama a ação. Se o desfazer do encerramento der certo, reabre a conversa.

## Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| Desfazer volta um ticket a `PENDENTE` e quebra a ordem de travas do bot | Alto | Recusar quando `before.status` é `pendente` (D1, opção A). A opção B é a tarefa 96, com revisão das travas |
| Mensagem do cliente chega no meio e cai num ticket novo | Alto | Conferir `messages` por contato e canal e "nenhum outro aberto", sob `lockOpening` |
| Setor de origem apagado ou dono anterior inativo nos 10 s | Médio | Recusar (setor com `deleted_at`, usuário `!active`) |
| Testes que comparam o payload inteiro quebram com o `before` | Médio | 92 marcada [testes]: `RoutingActionsTest` (linhas 76, 177, 192, 297) e o que o revisor-de-testes achar |
| Clique em "Desfazer" depois de sair do Inbox (toast em `@persist`) | Baixo | Conferir no DevTools (95). Se o botão ficar girando sem ouvinte, fechar o toast de ação no `livewire:navigate` |
| 6 s é pouco para quem usa teclado ou leitor de tela | Médio | 95: conferir alcance por teclado e anúncio; o prazo do servidor continua 10 s |

## Perguntas em aberto

- **D1. Ação feita durante a triagem da Automação** (ticket `PENDENTE`: qualquer um transfere; supervisor encerra). O documento pede restaurar a `BotSession` quando o encerramento a fechou.
  - Isso devolve o ticket a pendente, o que o código hoje garante que nunca acontece (travas do bot).
  - Também reacende o prazo da sessão (`expires_at`) e o relógio do SLA.
  - **Recomendação: opção A.** Nesse caso o toast sai sem "Desfazer", e o servidor recusa. O caso é raro (tirar da triagem é escolha deliberada), e a conversa do bot não retoma com segurança.
  - A opção B é a tarefa 96.
- **D2. Avisos já entregues na transferência:** o som da fila do setor e a notificação "atribuído a você" no sino do colega.
  - **Recomendação: deixar como estão.** O sino leva ao ticket, que mostra o dono atual, e apagar notificação alheia é código e risco a mais.

## Consultas ao CodeGraph (checkout `C:/Projetos/chatbot`)

`TicketPanel transfer close CloseTicket TicketEvent`; `Auditor TicketPolicy AuditLog`; `Inbox Livewire transfer close toast`; `Auditor record AuditLog actor`; `farewell survey closing message sent to customer on ticket close`; `TicketUpdated listener broadcast ticket closed`; `BotSession abandonByTeam active CLOSED state`; `inbound message open ticket for contact create new ticket when closed`; `TicketAlerts queued assigned notification`; `TicketEventText VERBS TYPES label Audit Index`; `lockOpening ingest inbound`. O que o CodeGraph cortou foi lido direto, assim como migrations, vendor do Flux e testes.

Doubt: este plano foi feito por um subagente, sem revisor de contexto limpo, e a revisão cruzada entre modelos foi pulada (contexto não interativo). As tarefas [doubt] levam `doubt-driven-development` no pedido ao `revisor`.

---

# PR A — folha do atendimento anterior, aviso de rascunho, Conectado de novo

Branch `feat/folha-anterior-rascunho-reconectado` (a partir de `origin/main`). Uma PR só, quando o dono pedir. Tarefas 84 a 91 em `tasks/todo.md` (seção "PR A"). Ela cobre os dois itens de "Para depois (anotado pelo dono em 12/12)" do `todo.md`. Aqueles `[ ]` ficam como estão e só se marcam depois do merge.

## Decisões do dono (12/12, fechadas)

1. **Atendimento anterior (Inbox, coluna Detalhes).**
   - Clicar num atendimento anterior encerrado abre uma folha sobre a conversa atual: flyout à direita no desktop e folha de baixo no celular (`dialog.sheet`, `sheet-history.js`).
   - Mostra a conversa só leitura, o protocolo, as datas, o setor e o motivo, mais um link discreto "Abrir no Histórico".
   - Ao fechar (X, Esc, véu, Voltar no celular), a pessoa continua na Fila, na mesma conversa, sem recarregar.
   - Reusa a transcrição do Histórico.
2. **Editor da Automação com mudança não salva.**
   - Ao sair por link (`wire:navigate`) ou pelo Voltar do navegador, abre o diálogo "Sair sem salvar?" com "Salvar e sair", "Sair sem salvar" e "Continuar editando".
   - Ao fechar ou recarregar a aba, aparece o aviso do navegador (`beforeunload`).
   - Sem mudança, nada aparece.
3. **Ideia 6 ("Conectado de novo"):** segue `docs/redesenho/04-ideias.md` sem empurrar o layout, no mesmo lugar do aviso de problema de hoje.
4. **Contatos:** a paginação esmaece e põe `aria-busy`, alinhada com a Auditoria.
5. **`?ticket=` velho no desktop:** investigar; corrigir só se for bug.
6. **IA depois da v1** (`docs/automacao-e-ia.md`): nada aqui fecha portas. A folha mostra o autor de cada mensagem pelo mesmo componente da conversa.

## O que o código mostra (base das tarefas)

- **Atendimento anterior hoje.**
  - O cartão é `x-link-card` em `livewire/contacts/contact-card-compact-more.blade.php:23`.
  - O destino vem de `ContactCardData::links()` (`app/Services/Contacts/ContactCardData.php:59-75`): encerrado vai a `historico?ticketId=`, aberto faz `$parent.select` e o resto vai a `/inbox?ticket=`.
  - O `x-link-card` já vira `<button>` quando recebe `wire:click`, então o componente não muda.
  - O Histórico monta a conversa com `HistoryTicketView::for()` (filtra por `inHistoryOf`, até 200 mensagens) e `@include('livewire.inbox.transcript', [..., 'readonly' => true])` (`history/index.blade.php:198`). O autor sai de `TranscriptTimeline`/`MessageAuthor` e a bolha da Automação tem selo próprio (`timeline.blade.php:53`). É o mesmo caminho que a IA vai usar.
- **Transcrição no modo só leitura:** o `@include` precisa de `$conversation`, `$quoted`, `$tz`, `readonly` e `$ticketId` (`ticketChannel` em `transcript.blade.php`). O aviso "Mostrando as últimas 200 mensagens" e a coluna rolável (`flex-col-reverse`, `reading-column`) ficam em `history/index.blade.php:190-198`, fora do `@include`: a folha os repete.
- **Ficha de Contatos:** é `flux:modal variant="flyout"` com `sheet-full` (`contacts/index.blade.php:102`).
- **Painel do Histórico:** tem 640 px (`history/index.blade.php:157`).
- **Inbox::open():** zera rascunho, anexos e painel e pode marcar como visto (`app/Livewire/Inbox/Inbox.php:89-109`). Por isso a folha **não** passa por ele.
- **Editor da Automação.**
  - Já existe `dirty` (`resources/js/flow-editor.js:50`, ligado no `onChange` e desligado por `save`, `publish` e `restore`) e o texto "Alterações não salvas" (`automation/editor.blade.php:30`).
  - Ainda não há guarda de saída.
  - O `history-fresh.js` faz `preventDefault` + `location.reload()` no Voltar/Avançar para `/automacao(/id)`. Com `beforeunload` armado, isso mostraria o aviso nativo em vez do diálogo.
  - O `confirm-dialog.js` só tem dois botões.
- **Aviso de problema hoje.**
  - Não há faixa: o `livewire/alerts/banner.blade.php` só publica o estado e não ocupa altura (decisão 1 de 11/12, tarefas 41 a 41d).
  - "Reconectando" (primeiros 30 s) não mostra nada (`alerts.js:213`).
  - Depois disso, e com WhatsApp caído, aparece o **toast que fica** (`components/alert-toast.blade.php`, `popover="manual"` na camada de cima, `@persist` em `layouts/app/sidebar.blade.php:100`), que não empurra o layout.
  - A regra está em `alerts-rules.js` (`toastKinds`, `closedAfter`).
  - O `alert-dismiss.js` e a faixa que a ideia 6 cita já não existem.
  - O `down` (WhatsApp) esvazia numa aba aberta pelo evento que já existe: o Banner se redesenha com `.channel.status` (`app/Livewire/Alerts/Banner.php:30`). O servidor não ganha evento novo, e o teste que o documento previa não se aplica.
  - "WhatsApp voltou" já é um evento em "Recentes" do sino (`app/Livewire/Alerts/Bell.php:230`).
- **Paginação.**
  - Contatos (`target="search"`, `contacts/index.blade.php:29`) e Histórico (`target="q,period,…,clearFilters"`, `history/index.blade.php:95`) usam `->links()` do Livewire sem os métodos de página no `target`.
  - A Auditoria tem `page,gotoPage,nextPage,previousPage` (`audit/index.blade.php:26`).
  - O Histórico tem o mesmo defeito e entra na mesma tarefa.
  - O Log do sistema não tem `loading-region` (fica de fora).
- **`?ticket=` no desktop.**
  - O `Inbox` não tem `#[Url]`: o `mount()` só lê o `?ticket=` de quem chega por link.
  - Quem escreve a URL é o `inbox-history.js`, só abaixo de `lg`: `planSync` devolve `none` quando `!narrow`.
  - Isso é a **decisão 6 da Fase 3**: o Voltar fecha folha, depois conversa, só no celular (todo.md, tarefa 30).
  - **Não é decidido** o efeito colateral: quem chega por link (Ctrl+K, cartão de ligação, alerta) fica com o `?ticket=` do primeiro ticket. O F5 reabre esse ticket, não o da tela, e copiar a URL compartilha o ticket errado. É bug; a correção não muda o Voltar (tarefa 85, pergunta A1).

## Arquitetura

- **Folha do atendimento anterior (86 e 87).**
  - É um componente Livewire pequeno e separado: `App\Livewire\Inbox\PreviousTicket`, montado uma vez em `inbox.blade.php`, **fora** do `<aside id="ticket-details">`.
  - O cartão dispara `$dispatch('previous-ticket', { id })`. O componente lê por `HistoryTicketView::for()` e desenha um `flux:modal variant="flyout" position="right"` com classe `sheet`: abaixo de `lg` é a folha da Fase 3, e o `sheet-history.js` já cuida do Voltar e da saída por `wire:navigate`.
  - Largura de 640 px no desktop, a mesma do painel do Histórico.
  - O `Inbox` não recebe nenhum pedido: `ticketId`, rascunho, anexos e visto ficam intactos.
  - **Não** aninhar `x-ticket-details`: o id é fixo e a ficha listaria os anteriores de novo. O cabeçalho da folha tem só protocolo, datas, setor, motivo e resumo.
- **Escopo do link.**
  - Muda só "Inbox (ficha compacta, não só leitura), encerrado que a pessoa lê": vira `preview`, sem `href`.
  - Aberto (`select`), a ficha de Contatos e o painel do Histórico ficam como estão.
- **Guarda de saída do editor (88 e 89).**
  - Um módulo `resources/js/flow-editor/leave-guard.js`: uma regra pura (`planLeave`, testável no node) e os ouvintes.
  - Ouve `livewire:navigate` (link e Voltar) **antes** do `history-fresh.js`, que passa a ignorar um evento já cancelado.
  - O `beforeunload` fica ligado só enquanto `dirty` e é desarmado antes de qualquer saída confirmada.
  - O diálogo de três botões fica no próprio `editor.blade.php`, porque o `confirm-dialog` tem dois.
  - **Antes de codar:** conferir no Context7 (Livewire 4, eventos de navegação) que `livewire:navigate` é cancelável e o que traz em `detail` (`url`, `history`, `cached`). O `history-fresh.js` já depende disso.
- **Conectado de novo (90 e 91).**
  - Adaptação explícita da ideia 6: "faixa de problema" passa a ser "toast que fica de queda" e "o mesmo lugar" é o `x-alert-toast`.
  - O aviso `ok` troca o de queda no mesmo popover. Não empilha e não empurra nada.
  - A regra de quando mostrar fica pura em `alerts-rules.js`.
  - O anúncio sai por uma região `role="status"` que já está no DOM e fica fora do popover fechado. Um popover fechado não anuncia.
- **URL do desktop (85):** `replaceState` (nunca `pushState`) para o `?ticket=` acompanhar a conversa da tela, acertando também o estado que o Livewire guarda (`alpine.url`, como o `seed` de todo.md:726). Abaixo de `lg` e o Histórico não mudam.

## Tarefas

Ver `tasks/todo.md`, seção "PR A".

- 84 Paginação de Contatos e do Histórico esmaece (XS)
- 85 URL do desktop acompanha a conversa [testes] [doubt]
- Checkpoint AE
- 86 Atendimento anterior: componente e permissão [testes] [doubt]
- 87 Atendimento anterior: a folha no Inbox e o cartão que a abre [testes] [doubt]
- Checkpoint AF
- 88 Editor: aviso ao sair por link e ao fechar a aba [testes] [doubt]
- 89 Editor: Voltar do navegador com mudança não salva [testes] [doubt]
- Checkpoint AG
- 90 Conectado de novo: a regra [testes]
- 91 Conectado de novo: o aviso no toast
- Checkpoint final da PR A

Ordem pelos arquivos em comum: 86 → 87 (componente), 88 → 89 (`leave-guard.js`) e 90 → 91 (`alert-toast`). Os grupos são independentes entre si. O link do cartão muda junto com o gatilho, na 87; assim o cartão nunca fica sem abrir entre as duas tarefas.

## Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| A 390 o gatilho fica dentro da folha de detalhes (`<aside>` com `x-trap`): o trap pode brigar com o foco do `<dialog>`, e o Voltar precisa fechar primeiro a folha nova, depois a de detalhes | Alto | 87 com [doubt]; o `ticket-details.js` já baixa o trap com `modal-open`, então conferir se o `flux:modal` o dispara; `tests/js/ticket-details-trap`, `inbox-history` e `sheet-history` verdes; conferente a 390 com toque |
| Duas transcrições na mesma página | Médio | O `@include` da transcrição traz `ticketChannel($ticketId)`, que segura o canal `private-ticket.N` do ticket anterior enquanto a folha existe (o store conta `hold`/`release`, então o canal da conversa atual não cai), e um `conversationContextMenu` com ouvintes em `window` (o Esc só é consumido com menu aberto; no só leitura não há menu). Os ids de mensagem são de tickets diferentes (`quote-jump.js` usa `getElementById('message-N')`). Na 87: console sem erro de autorização de canal, "sem ids repetidos" e o Esc fechando só a folha |
| `links()` usa `readableBy`, e a folha usa `inHistoryOf` | Médio | Critério da 86: ticket nulo vira "Este atendimento não está disponível", sem 403 e sem derrubar a Fila |
| Guarda × `history-fresh.js` × `beforeunload`: aviso nativo no lugar do diálogo, ou laço no Voltar | Alto | Ordem dos ouvintes e desarme antes de sair (89); cenários puros em `tests/js`; conferir ida e volta 3 vezes |
| Toast `ok` sem anúncio (região dentro de popover fechado) ou anunciado duas vezes | Médio | Região `role="status"` persistente fora do popover; o sino não fala o "WhatsApp voltou" |
| `replaceState` no desktop dessincroniza o estado do Livewire e o `wire:navigate` de volta reabre o ticket velho | Médio | 85 com [doubt]; acertar `alpine.url`; testes de `planSync` |

## Perguntas em aberto

- **A1. `?ticket=` no desktop** (tarefa 85, escrita para A):
  - A. Acompanha a conversa da tela com `replaceState`, sem entrada nova no histórico, e sai quando a conversa fecha. **Recomendado:** o F5 e a URL copiada levam ao que está na tela, igual ao celular, e o Voltar continua como a decisão 6.
  - B. Some depois do `mount()`: a URL do desktop fica sempre `/inbox`.
- **A2. "Conectado de novo" depois de a pessoa fechar o toast de queda** (tarefa 90, escrita para A):
  - A. Mostra, porque o aviso de problema chegou a aparecer nesta aba. **Recomendado:** fechar o toast não tira o valor de saber que voltou.
  - B. Só mostra se o toast de queda ainda estava aberto.
- **A3. Reduced-motion** (tarefa 91, escrita para A). O texto da decisão ("some na hora com reduced-motion") e o do documento ("some em 4 s, ou na hora com reduced-motion e sem animação") são ambíguos:
  - A. Fica os 4 s e sai sem transição. **Recomendado:** quem pede menos movimento continua vendo o aviso. É uma interpretação.
  - B. Com reduced-motion o aviso some na hora: não aparece na tela e fica só o anúncio do leitor de tela. É a leitura literal.
- **A4. Confirmação: "Conectado de novo" só depois de queda longa** (tarefas 90 e 91, escritas para A). O documento parte de uma faixa "Reconectando" que aparecia na hora. Ela não existe mais: hoje os primeiros 30 s não mostram nada (decisão 1 de 11/12, `alerts.js:213`). Com a regra "só se o aviso de problema apareceu", uma queda curta, que era o caso principal do documento, não gera aviso.
  - A. Só depois de o toast de queda ter aparecido, ou seja, queda do servidor com mais de 30 s ou WhatsApp caído. **Recomendado:** é a regra do documento aplicada ao que existe, e não aparece um "voltou" para um problema que a pessoa não viu.
  - B. Também depois de "Reconectando" curto, sem aviso anterior. Contradiz a regra do documento e pede outra decisão sobre mostrar algo nos primeiros 30 s.

# Plano de implementação: Redesenho 2026-12 · Fase 1 (Fundação)

Especificação: `design-system-novo/` (vai para `docs/redesenho/` na tarefa 2). Inventário das telas: `docs/redesenho/05-inventario.md`.

## Visão geral

A fase 1 cobre os itens 1 a 3 do pacote: tokens e fontes, ícone e `<head>`, componentes base. Ela muda a cara do app inteiro (de zinc para o azul Oceano) sem mudar comportamento. Sai em **uma PR** (decisão de 10/12: PR por fase).

## Decisões de arquitetura

- Os tokens novos substituem os blocos `@theme`, `.dark`, `.tag-*` e `--flow-cat-*` do `app.css`. Todos os nomes antigos continuam (conferido: nenhum some, entram 36).
- **Fontes:** hoje Inter e JetBrains Mono vêm pelo `bunny()` do `laravel-vite-plugin` 3.2.1, que busca em `fonts.bunny.net` no build e emite os arquivos em `public/build` (conferido no código do plugin e nos `.woff2` gerados). Falta conferir se o Bunny tem a Onest; o peso 700 entra na lista. Trocar `bunny('Inter')` por `bunny('Onest')` dispensa os 2 pacotes `@fontsource` do pacote e o `@import`. A CSP não muda nos dois caminhos. → **decisão do dono.**
- **Simulação do `ThemeTokensTest` com os tokens novos (10/12):** todas as asserções de contraste passam, menos duas. (1) O valor exato de `bubble-out` muda, como esperado. (2) **Os 12 contornos novos de etiqueta (`--tag-line`) ficam entre 1,9:1 e 2,9:1 sobre `surface`, e o teste exige 3:1.** Como `swatch()` é por definição o contorno claro (o teste e a migração de etiquetas usam isso), a bolinha do seletor também ficaria pálida. → **Decidido (10/12):** escurecer cada contorno, misturando-o com o próprio `--tag-fg`, até 3:1 (mesmo matiz). O contorno é o que diferencia a etiqueta de conversa da de contato. O teste e o `swatch()` não mudam de regra.
- Componente base = CSS por token sobre o Flux (`[data-flux-*]`) e ajustes nos componentes próprios que já existem (`confirm-dialog`, `popover`, `alerts/banner`). Não entra componente novo.

## Tarefas

Ver `tasks/todo.md`.

## Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| `--radius-xs…xl` no `@theme` redefine os `rounded-*` do Tailwind no app inteiro (≈130 usos; `rounded-lg` passa de 8 para 14 px, inclusive dentro do Flux) | Alto (visual) | Conferir as telas principais no DevTools. Se o botão do Flux ficar com 14 px, fixar 10 px por CSS no `[data-flux-button]` |
| Onest não estar no Bunny (não conferido) | Médio | O `npm run build` falha na hora; o plano B é o `@fontsource` do pacote |
| `ThemeTokensTest` confere valores exatos (ex.: `bubble-out` = `#e4e4e7`) | Baixo | Atualizar para os valores novos na mesma tarefa |
| Azul em todo `primary`, selo e foco: regressão visual espalhada | Médio | Checkpoint visual claro/escuro antes da PR |

## Achados do checkpoint A para fases seguintes

- Fase Conversa: bolha da Automação com fundo `bot/15` (lavanda escuro) em vez de `bot-soft`, sem borda `bot` 25 % nem `cpu-chip`.
- Fase Celular: alvos de toque abaixo de 44 px (menu 40, "Nova conversa" 32, segmentado 28, "Dispensar avisos" 24, amostras de cor 28).
- Demais telas (Automação): a 390 px a barra do canvas cobre o painel; a especificação pede só leitura com a faixa "Para editar, use um computador".
- Ambiente local: a faixa "Reconectando" aparece com o Reverb no ar (provável `REVERB_PUBLIC_URL` localhost × página em 127.0.0.1); não é do redesenho.

## Perguntas em aberto

- ~~Fontes~~: decidido `bunny()` com Onest; `@fontsource` só se o Bunny não tiver a Onest.
- ~~Título~~: decidido só o separador "Tela · Empresa" agora; o "(N)" fica para a fase Inbox.
- O manifest fica estático ("Atendimento"), sem rota com o nome da empresa (o pacote diz "se der")?

## Fase 2 · Inbox desktop (Fila + Conversa)

Especificação: `docs/redesenho/02-componentes.md` e `03-telas.md` (Inbox). Inventário: `05-inventario.md`, Parte A. O celular fica para a Fase 3. A entrega sai na **mesma PR da Fase 1**: o dono decidiu em 10/12 juntar Fundação e Inbox numa PR só, na branch `redesign/fundacao`.

### Decisões do dono (10/12/2026)

- **Aba Pendentes:**
  - a aba sai e os tickets na Automação viram o grupo recolhido "Na automação", no topo de Todos e de Aguardando;
  - `?tab=pendentes` passa a abrir Todos;
  - o rótulo do status muda de "Pendente" para "Na automação" no app inteiro.
- **Lista:**
  - deixa de agrupar por status e fica plana;
  - na ordem "Mais urgente", um divisor "Já respondidos · aguardam o cliente" separa quem espera de quem já foi respondido;
  - na ordem "Mais recente", não há divisor.
- **SLA âmbar a 80 %:** hoje é 75 % (`SlaClock::WARN_RATIO`). O `sla_warn_at` é gravado uma vez por espera, então a cor do card, o `slaState()` e o alerta `SlaWarning` mudam juntos.
- **Resumo de urgência:** mostra quem espera resposta, quantos estão fora do SLA e a espera mais antiga. O número "fora do SLA" é um botão que abre Todos em "Mais urgente", com o foco no primeiro card.
- **Filtro por etiqueta:**
  - um botão de ícone (`funnel`, 32 px) na linha da busca abre o `tag-picker` atual num popover;
  - com uma etiqueta ativa, aparece um chip "× Etiqueta" para limpar.
- **Densidade:** o controle vai para o cabeçalho da Fila e sai do menu do usuário. No modo compacto, a linha 3 do card some.
- **Card:**
  - a prévia mostra "Você: …" quando a última mensagem é de saída;
  - o tempo de espera aparece colorido pelo SLA e sempre com número;
  - o cadeado e o ícone do canal ficam como estão.
- **Pegar a conversa (decidido depois de o dono relatar que o fluxo atual confunde):**
  - **Um lugar só:** o botão fica na barra do compositor. O cabeçalho deixa de ter Assumir e Tomar e fica com Transferir e Encerrar.
  - **Ticket sem dono:** quem envia a mensagem assume, como hoje (`ReplyClaim`). Se um colega estiver na conversa, a barra mostra "Sem responsável · [Assumir]" antes de liberar.
  - **Ticket de outra pessoa:** a barra mostra "Conversa de Paula · [Assumir de Paula]", com confirmação. Só depois disso dá para escrever ao cliente. Nota privada continua liberada sem assumir.
  - **Regra nova:** supervisor e admin deixam de responder ao cliente sem ser donos. Muda `TicketPolicy::reply`.
  - O nome "Tomar" sai; o evento gravado continua `taken_over`.
- **Transferir e Encerrar:** viram modal (`flux:modal`, 480 e 440 px), com as mesmas regras do servidor. Transferir mostra o toast "Transferido para Setor · Pessoa".
- **Faixa da Automação:** mantém a regra atual, em que o ticket na Automação não tem compositor. O texto passa a descrever o que acontece hoje.
- **Conversa:**
  - eventos de sistema (assumiu, transferiu, encerrou) aparecem como uma linha central;
  - textos: "Nota privada", "Pelo celular da empresa" e "Tentar de novo";
  - "Antes:" das edições fica recolhido;
  - o menu da bolha fica completo;
  - "Não fecha sozinho" e "Silenciar alarme" continuam no menu "Mais ações";
  - os avatares de quem está vendo ficam.

### Arquitetura

- **Consulta da Fila:**
  - `TicketQueueQuery::queue()` passa a devolver `list` (os não pendentes, na ordem do SQL) e `pending` (sem o filtro de status da aba);
  - o ramo `pendentes` e a chave dele em `counts()` saem;
  - normalizar a aba no `mount()` e também ao ler, porque o `#[Url]` hidrata depois.
- **Divisor:** `QueueOverview::dividerBefore(list, sort)` devolve o id do primeiro ticket sem `waiting_since`. Efeito pretendido: um `em_atendimento` com espera passa na frente de um `aguardando` já respondido.
- **Urgência:**
  - `TicketQueueQuery::urgency($user)` faz uma consulta só, com `Ticket::slaOverdue` + `visibleTo` e um escopo público `awaiting`, que expõe o `waitingForHuman`;
  - não usa `SidebarState`, porque ele exclui o alarme silenciado;
  - entra no `QueueDigest`, com o mais antigo gravado como instante ISO.
- **"Você:":** um prefixo no `PREVIEW_SQL`. O `QueueDigest` passa a ler `list` + `pending` e `waiting_since !== null`.
- **Modais:**
  - `openPanel()` autoriza e despacha `modal-show`;
  - fechar pelo X, por Esc ou clicando fora chama `closePanel()`;
  - `transfer()`, `close()`, `TicketPanel::*Rules` e o `$panel` com `#[Locked]` não mudam;
  - o `inbox-panel.js` e os forms inline saem.
- **Eventos na conversa:**
  - `TranscriptQuery::range()` passa a trazer os `TicketEvent` (`claimed`, `transferred`, `reassigned`, `taken_over`, `closed`);
  - `TranscriptTimeline` cria a linha `event`, com a frase de `TicketTimeline::sentence()`;
  - a assinatura da página selada (`TranscriptSync`) passa a contar os eventos.

### Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| Testes da Fila presos à estrutura antiga (`InboxSectionOrderTest`, `InboxViewSwitchTest`, `QueueBotSectionTest`, `TicketQueueQueryCountsTest`, `QueueDigestTest`, `InboxQueueComponentTest`) | Alto | Chamar o `revisor-de-testes` antes das tarefas marcadas com [testes]; reescrever as asserções por estado |
| `QueueDigest`/`skipRender` esconder uma mudança nova (divisor, "Você:", urgência) | Alto | Teste do digest para cada campo; orçamento de consultas (`QueueRenderCountTest`, `InboxQueryCountTest`) |
| Regra nova de responder (supervisor precisa assumir) | Alto | doubt-driven; testes de política com cenários; nota privada liberada |
| Modal com o `$panel` fora de sincronia | Médio | Testar o ciclo abrir → fechar com X e Esc → reabrir |
| Eventos na paginação selada | Alto | Dividir em duas tarefas (dados e visual); doubt-driven |
| Esperas em curso continuarem a 75 % | Médio | Pergunta em aberto 1 |

### Decisões técnicas das tarefas 12–13 (orquestrador, 10/12)
- Ordem em Encerrados: só a interface desabilita. Esc na busca fixa limpa o termo. O filtro de etiqueta aplica ao escolher. O listener morto `queue-density-changed` sai.

### Decisões técnicas das tarefas 14–15 (orquestrador, 10/12)
- Compacto mantém cadeado e alarme silenciado como ícones. Leitor de tela: estado + minutos. "Você:" em toda saída, inclusive apagada; nota não entra. Tempo: agora / N min / N h / N d; respondido sem tempo. Meus esconde o responsável. Teste de N+1 do card fica.

### Perguntas respondidas pelo dono (10/12): todas no padrão abaixo, exceto a 5, em que o botão "Mencionar" ENTRA (`at-symbol`, só em nota, insere "@" e abre a lista)

1. Esperas já em curso ficam em 75 % até a próxima resposta? (Padrão: sim, sem recálculo.)
2. Encerrados vira a 4ª aba fixa, sem o menu "Mais" e sem contador? (Padrão: sim.)
3. "Fora do SLA" conta também o alarme silenciado? (Padrão: sim, com a mesma definição do card; o selo do menu pode dar outro número.)
4. Os eventos de sistema também aparecem no Histórico, que usa a mesma timeline? E o `bot_handoff`? (Padrão: aparecem no Histórico; o `bot_handoff` fica de fora.)
5. O botão "Mencionar" (`at-symbol`) entra? (Padrão: não; o "@" no texto continua.)
6. A busca vira campo fixo? (Padrão: sim.) E o segmentado de ordem em Encerrados? (Padrão: desabilitado, com o motivo escrito.)
7. Ticket já respondido mostra "respondido" em `ink-3`, e o tempo vira "13 min" sem o "há"? (Padrão: sim, mudando `WaitLabel` e `relative-time.js` juntos.)
8. "Você:" vale para toda mensagem de saída (equipe, celular, Automação)? (Padrão: sim.)
9. Se ninguém espera, o divisor aparece no topo? (Padrão: não aparece.)

## Fase 3 · Celular (Inbox e shell)

Especificação: `docs/redesenho/03-telas.md` (Shell, Inbox › Celular, cinco estados) e `02-componentes.md` (botão de ícone, segmentado, menu, toast, barra inferior, folha, compositor). Inventário: `05-inventario.md`, Parte B §2 e "Inbox · Fila e Celular" §5. Achados: checkpoints A, F e H (pasta `scratchpad/checkpoint-h` e `correcoes-f-relatorio.md`).

### Visão geral

- Larguras: 390 px (celular) e 768 px (de 640 a 1023 px vale o layout de celular com conteúdo mais largo). Abaixo de `lg` (1024 px) o app já mostra uma coluna por vez; a Fase 3 não muda isso.
- Escopo: o celular das telas do Inbox que já existem (Fila, Conversa, Detalhes, Transferir, Encerrar, Nova conversa), o shell (barra superior, barra inferior, "Mais") e o celular dos estados globais que já existem (faixas de aviso, vazio, toast).
- Fora: Contatos, Histórico, Configuração etc. (Fase 4). Estado de erro e skeletons novos continuam pendentes no inventário (decisões 9 e 19 da Parte B) e não entram aqui.
- A Fase 3 deixa três padrões para a Fase 4 usar sem código novo: alvo de 44 px no toque, a classe `.sheet` (folha) e a barra superior/inferior.
- **Entrega:** sem PR própria. O dono decidiu (10/12) uma PR só depois da Fase 4, que vai para staging, é testada e segue para produção. As Fases 5 e 6 vêm depois.

### Decisões já tomadas que valem no celular

- A ordem da Fila é o botão de ícone da tarefa 13b (`fire`/`clock`), não o segmentado de 40 px de Tela 1.
- As abas da Fila continuam o segmentado da Fase 2 (as 4 cabem a 390 px; o CSS já leva o trilho a 44 px no toque). Não rolam na horizontal.
- O lugar de assumir é a barra do compositor (Fase 2). Ver a decisão em aberto 5.
- O texto digitado não se perde por Esc nem clique fora (`inboxModal`); a regra vale também para arrastar a folha e tocar no véu.

### Arquitetura

- **Alvo de 44 px:** um gatilho só, `@media (hover: none)`, o que o `app.css` já usa (segmentado, itens de menu, botão da bolha). O layout (barras, folha) muda pela largura (`< lg`); o tamanho do alvo muda pelo toque. O blade não troca `size` (o `ViewConventionsTest::test_botao_de_40px_so_onde_a_regra_permite` continua valendo): o CSS leva `flux:button` e `flux:input size="sm"` a 44 px. Botão `xs` em linha densa (faixa, bolha, chip) ganha a área de 44 px por um `::before` transparente, sem mudar o que se vê, como o `.bubble-menu` de hoje.
  - **Consequência para os checkpoints:** o conferente emula toque (DevTools › dispositivo móvel). Sem isso ele mede 32 px a 390 e reprova. Não está claro se o checkpoint H emulou toque (as capturas mostram o trilho das abas com 44 px e o botão da bolha sempre visível, que só existem em `hover: none`); por isso a tarefa 26 mede de novo "Ações da mensagem" e os itens de menu de 40 px.
- **Folha:** `variant` e `position` do `flux:modal` são do servidor e não mudam pela largura, e um segundo modal duplicaria `wire:model` e ids. Por isso a folha é uma classe CSS (`.sheet`) sobre o mesmo `<dialog>`: abaixo de `lg` ele vai para baixo, com topo `radius-xl`, alça de 40×4 (`::before`), até 88 % da altura, rolagem por dentro e véu no `::backdrop`. No desktop nada muda. O token `overlay` citado em 02-componentes não existe em `01-tokens.md`: o véu usa o mesmo do Ctrl+K (`black/40`).
  - O `<aside>` dos detalhes não é `<dialog>`: ganha o mesmo visual por um atributo (`data-sheet`) e um véu próprio. Ele é usado também pelo Histórico, que herda a folha.
  - **Arrastar para fechar:** um ouvinte delegado no documento para `.sheet` e `[data-sheet]`, num arquivo só (`sheet-drag.js`), sem tocar nos blades. No `<dialog>`, fechar passa pelo mesmo `cancel` do Esc, então a guarda de texto do `inboxModal` vale. No `<aside>`, dispara um evento que fecha a folha.
- **Voltar do sistema:** o ticket aberto não está na URL, e o `wire:navigate` tem o próprio `popstate`. O Chrome do Android já fecha `<dialog>` modal no voltar (close watcher); a tarefa confere isso antes de escrever código. Sobram o `<aside>` e a conversa aberta. Ver a decisão 6.
- **Shell:**
  - A barra superior e a barra inferior entram em `layouts/app/sidebar.blade.php`, só abaixo de `lg`.
  - O sino e o item da Fila são componentes Livewire com uma instância só hoje. Uma segunda instância duplicaria ids (`alerts-audio-enable`, `alerts-audio-status`) e a consulta de contagens a cada `ticket.updated`. Critério: uma instância carregada por página (por exemplo, `lazy` com carga ao aparecer na tela, já que a parte escondida por `display: none` nunca aparece).
  - A barra inferior some na conversa pelo CSS `body:has([data-open-ticket]:not([data-open-ticket=""]))`. O atributo vem do servidor no primeiro desenho e o morph o atualiza, sem depender do Alpine (mesma ideia do `data-hide-below-lg`). Nas folhas, o `<dialog>` fica na camada de cima e cobre a barra.
  - Alturas: `layouts/inbox` hoje é `h-[calc(100dvh-3.5rem)]` (`SidebarTest:24` confere a string). Com a barra inferior, a Fila desconta 56 + 68 px e a área segura do iPhone (`env(safe-area-inset-bottom)`, que pede `viewport-fit=cover` no `<meta viewport>`). A conversa desconta só a barra de cima (ou nenhuma: ver a decisão 4).
- **1024 a 1279 px:** a especificação não cobre. Os detalhes continuam abrindo por cima em tela cheia, como hoje (decisão das correções do H: coluna a partir de `xl`).
- **Toast:** o `margin-bottom: 8.5rem` fixo (`app.css:282`) depende da altura do compositor e da barra inferior, então fica para a última tarefa.

### Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| CSS de 44 px no toque cresce linhas densas (faixa de aviso, chips, bolha) | Médio | `xs` ganha só a área de toque por `::before`; conferir a 390 com toque nos dois temas |
| Segunda instância de sino ou de item da Fila (ids repetidos, consultas em dobro) | Alto | Critério explícito na tarefa; [doubt] |
| Histórico do navegador × `wire:navigate` (voltar sai do Inbox ou entra em laço) | Alto | Tarefa separada, [doubt], conferir o comportamento nativo antes |
| Folha no `<aside>` quebra o foco preso (`x-trap`) ou o Histórico | Médio | `ticket-details-trap.test.mjs` e `storage-blocked.test.mjs` verdes; Histórico no aceite |
| Testes que conferem marcação do shell (`SidebarTest`, `AlertBannersCompactTest`, `InboxHeaderTest`) | Médio | `revisor-de-testes` antes das tarefas [testes]; trocar a conferência de string por estado quando der |
| Arrastar fecha com texto digitado | Médio | O arrasto passa pelo `cancel` do `<dialog>`; teste em `tests/js` |

### Decisões em aberto para o dono

Cada uma diz quais tarefas muda. O orquestrador pergunta ao dono antes da primeira tarefa que a decisão muda: a 26 não espera nenhuma; a 27 e a 28 esperam só a 9; a 30 espera a 6; a 31 e a 32, a 1 a 4; a 34 e a 35, a 4 e a 5; a 36, a 7 e a 8.

1. **Gaveta × barra inferior.** Hoje o celular tem o botão de gaveta (`flux:sidebar.toggle`) e nenhuma barra inferior. Muda as tarefas 31 e 32.
   - A. A barra inferior (Fila, Contatos, Histórico, Mais) substitui a gaveta, que sai do celular. **Recomendado:** é o que a especificação pede, e o "Mais" cobre o resto.
   - B. Barra inferior e gaveta juntas (a gaveta fica no topo, com o menu do usuário).
   - C. Fica só a gaveta, e a barra inferior vai para depois. Neste caso a tarefa 32 sai, e a 31 só ganha título, busca e sino.
2. **O que vai no "Mais".** A especificação lista Equipe, Relatórios, Automação, Auditoria, Configuração e Minha conta. Não cita Aparência nem Sair, que hoje ficam no menu do usuário (`desktop-user-menu`). Para o atendente, só sobra Minha conta. Muda a tarefa 32.
   - A. Os itens da especificação, por papel (`Navigation::primary` e `settingsEntry`), mais Aparência (claro, escuro, sistema) e Sair no fim. **Recomendado:** sem isso, quem usa só o celular não sai nem troca o tema.
   - B. Só os itens da especificação, com Sair dentro de Minha conta.
   - C. Os itens da especificação e Sair, sem Aparência.
3. **Selo da Fila na barra inferior.** A especificação diz "selo vermelho de atrasados". O menu lateral mostra aguardando (amarelo) e estourados (vermelho, sem o alarme silenciado). O resumo de urgência conta o silenciado. Muda a tarefa 32.
   - A. Só o vermelho, com o número de `SidebarState` (igual ao menu e à faixa). **Recomendado:** é o mesmo número que a pessoa já vê no desktop.
   - B. Vermelho com estourados e, sem estourados, um ponto `accent` com aguardando (como o menu recolhido).
   - C. O número "fora do SLA" do resumo de urgência (conta o silenciado).
4. **Barra superior dentro da conversa.** A especificação diz que só a barra inferior some na conversa. Mas a Tela 2 já tem a própria barra (Voltar, nome, ações): com a de cima são duas barras, mais de 110 px num celular de 844. Muda as tarefas 32 e 34.
   - A. Na conversa, as duas barras somem; o cabeçalho da conversa é a barra (o Voltar leva à Fila, onde ficam busca e sino). **Recomendado.**
   - B. A barra de cima fica na conversa, como diz a especificação.
5. **Cabeçalho da conversa no celular (Tela 2) × Fase 2.** A Tela 2 pede "Assumir ou Encerrar" no cabeçalho, mas na Fase 2 o Assumir foi para a barra do compositor. A Tela 3 põe Transferir e Encerrar na folha de detalhes. O que vai no menu `ellipsis-vertical` ("Mais ações e detalhes") não está escrito. Muda as tarefas 34 e 35.
   - A. Vale a Fase 2, sem Assumir no cabeçalho. O primário é Encerrar, só para a dona. O menu tem Detalhes, Transferir, Encerrar (quando não é o primário), "Não fecha sozinho" e "Silenciar alarme". A folha de detalhes também tem Transferir e Encerrar de 48 px no topo. **Recomendado:** um lugar só para assumir, e o menu reaproveita o dropdown que já existe.
   - B. Como a especificação: Assumir volta ao cabeçalho no celular (primário de 44 px), além da barra do compositor.
   - C. O `ellipsis-vertical` abre direto a folha de detalhes, sem menu. A folha tem Transferir, Encerrar, "Não fecha sozinho" e "Silenciar alarme".
6. **Voltar do sistema.** A especificação pede: "o voltar fecha a folha antes de sair da conversa". Hoje o voltar sai do Inbox, porque o ticket aberto não fica no histórico. Muda a tarefa 30.
   - A. A folha e a conversa entram no histórico do navegador: o voltar fecha a folha, depois a conversa (volta à Fila) e só então sai. Só abaixo de `lg`. **Recomendado:** é o que o celular espera.
   - B. Só a folha entra no histórico; com a conversa aberta, o voltar sai do Inbox, como hoje.
   - C. Não mexer no histórico; ficam o botão Voltar da tela e o Esc. A tarefa 30 sai.
7. **Enter no celular.** No teclado do celular não há Shift: hoje o Enter sempre envia, e não dá para quebrar a linha. A dica "Enter envia · Shift+Enter…" aparece cortada. Muda a tarefa 36.
   - A. No toque (`hover: none`), o Enter quebra a linha e o envio é pelo botão redondo; a dica some. **Recomendado:** é o padrão do WhatsApp, que o cliente final usa.
   - B. O Enter continua enviando, e a dica só some.
8. **Linha única do compositor.** A especificação diz "anexar, texto, respostas rápidas e microfone". Não diz onde ficam o emoji, o segmentado Mensagem/Nota privada e o Mencionar (este só em nota, decisão da Fase 2). Muda a tarefa 36.
   - A. O emoji sai no toque, porque o teclado do celular já tem. O segmentado fica numa linha acima, com 40 px. O Mencionar fica na linha única, só em nota, no lugar do anexar (que não existe em nota). **Recomendado.**
   - B. O emoji fica, e a linha tem 5 alvos de 44 px, com um campo mais estreito.
   - C. O segmentado vai para dentro do menu "+" do compositor.
9. **Folha entre 640 e 1023 px.** "Conteúdo mais largo" não diz a largura da folha. Muda as tarefas 27 e 28.
   - A. Largura total, como no celular.
   - B. No máximo 640 px, centrada embaixo. **Recomendado:** a 768 px, uma folha de largura total estica campos e cartões demais.
   - C. Modal central, como no desktop.

#### Decisões do dono (11/12)
1. Barra inferior substitui a gaveta no celular.
2. "Mais": itens da especificação por papel + Aparência + Sair.
3. Selo da Fila na barra inferior: só o vermelho de estourados, o mesmo número do menu lateral e da faixa (sem silenciados).
4. Dentro da conversa somem as barras do app; o cabeçalho da conversa é o topo.
5. Cabeçalho da conversa no celular segue a Fase 2 (sem Assumir no topo; Encerrar primário só para a dona; menu ⋮ com Detalhes, Transferir, Encerrar, Não fecha sozinho e Silenciar alarme; folha de detalhes com Transferir e Encerrar de 48 px).
6. Voltar do sistema: fecha a folha → sai da conversa para a Fila → sai do app.
7. No toque, Enter quebra a linha e o envio é pelo botão; no desktop nada muda.
8. Compositor no toque sem emoji; Mensagem/Nota privada numa linha acima (40 px); Mencionar no lugar do anexo em nota.
9. Folhas entre 640 e 1023 px: no máximo 640 px, centradas embaixo.
Sequência (11/12): Fases 3 e 4 seguidas; PR única depois da Fase 4.

#### Decisões técnicas do orquestrador (Fase 3, sobre `testes-fase3.md`)
- Etiquetas no card: continuam 2 + "+N" (decidido no Checkpoint E); o "6" do plano da T33 está superado.
- Selo da barra inferior: o mesmo número do menu lateral (SidebarState/slaBreachedFor, sem silenciados). O resumo "fora do SLA" da Fila continua contando silenciados — diferença intencional.
- Telefone continua no bloco Contato (decisão da Fase 2, Tarefa 25); a T35 não o move.
- O "Mais" sai de um método em Navigation, testado por estado por papel.
- Foco ao fechar a folha (T28/T35): teste JS só se a lógica ficar em JS.
- T36: os nomes acessíveis "Enviar" e "Gravar áudio" continuam.
- SidebarTest: escopar o helper linksTo a ui-sidebar.
- T37 também dá nome acessível "Fechar" ao X do toast do Flux (texto fixo no componente; resolver no JS do toast ou com o menor ajuste possível).
- T34 cobre também o cabeçalho da conversa do Histórico a 390 (mesmo componente de linha).
- Para a Fase 4 (vistos no Checkpoint K/L a 390): alvos < 44 px no toque em Contatos (botão do nome 36/32 px), abas de Configuração (40), seletor de período de Relatórios (40), abas de Auditoria (38), "Ativar em…" da Automação (24); rótulos sobrepostos em Relatórios › Desempenho por atendente.
- Abas da Fila (segmentado do Flux) ficam com 40 px dentro do trilho de 44 — exceção aceita (T26).

## Fase 4 · Demais telas (desktop e celular)

Especificação: `docs/redesenho/03-telas.md` (Shell, Acesso, Minha conta, Instalação, Contatos, Histórico, Equipe, Relatórios, Auditoria, Automação, Configuração, Erros e os cinco estados), `02-componentes.md` e `01-tokens.md`. Inventário: `05-inventario.md`, partes B (globais), C (Acesso, Minha conta, Instalação) e "Parte B: Contatos … Configuração". **O inventário é de 10/12, antes das Fases 1 a 3**: o mapeamento abaixo diz o que já saiu.

### Visão geral

- Escopo: tudo o que falta do redesenho fora do Inbox, no desktop (1280 e 1920 px) e no celular (390 e 768 px). Ficam de fora as 7 ideias (Fase 5) e o `DESIGN.md`/`PRODUCT.md` (Fase 6).
- **Regra da especificação (03-telas, primeira linha):** fora do Inbox ela só redesenha o que já existe. O que o inventário marca como NÃO EXISTE (função nova) ou MUDA COMPORTAMENTO não entra numa tarefa sem a resposta do dono: está em "Decisões em aberto", com "não entra" como opção. Cada tarefa bloqueada está escrita para a opção recomendada e diz o que muda nas outras.
- Ordem: primeiro os componentes e estados globais e o shell (todas as telas usam), depois as telas na ordem de `03-telas.md` (as de layout de Acesso juntas). Dentro de cada grupo, as tarefas que não esperam decisão vêm antes.
- **Tarefas que não esperam nenhuma decisão:** todas (as 36 foram decididas em 11/12). As decisões que mudaram (1, 25, 30, 31 e o topo da Fila) têm tarefas reescritas: 41 a 41e, 45c, 45d, 64a a 65, 74, 76 a 76c. As perguntas P1 a P6 (casos extremos, no fim desta fase): cada tarefa afetada está escrita para a recomendada; só a 64c espera a resposta (P1 muda quem recebe conversa).
- Densidade da Fila em Minha conta › Aparência vem da especificação (03-telas), não de decisão do dono: o botão do cabeçalho da Fila (Fase 2) continua, e a página ganha o mesmo controle sobre `users.queue_density`.
- **Entrega:** sem PR intermediária. A PR única (Fases 1 a 4) sai depois do checkpoint final, quando o dono pedir.

### Decisões já tomadas que valem aqui

- Alvo de 44 px no toque é CSS (`@media (hover: none)`, Tarefa 26); o blade não troca `size`. A Fase 4 só corrige os alvos que ficaram de fora (pendências do Checkpoint K/L).
- Folha (`.sheet`, `sheet-drag.js`, `sheet-history.js`), barras do celular, `toast-position.js` e `inboxModal` (texto digitado não se perde) são reusados como estão. Painel lateral no celular vira folha ou tela cheia com esses padrões; nada de folha nova em JS.
- Vocabulário fixo do README (Automação, Fila, Histórico, Configuração, nota privada…). "Novo workflow" vira "Nova automação" (a especificação manda trocar).
- 12 tons de etiqueta, ícone, manifest estático e `theme-color`: feitos na Fase 1.

### Arquitetura (padrões compartilhados, definidos uma vez)

- **Tabela que vira card no celular** (Contatos, Histórico, Equipe, Usuários, Auditoria, Respostas rápidas): a mesma `flux:table`, com a classe `.table-cards` no `app.css`. Abaixo de `lg` (o layout de celular vai até 1023 px), o cabeçalho fica só para leitor de tela, cada linha vira um card (`display: grid`, borda `line`, `radius-lg`) e a célula mostra o rótulo num `<span aria-hidden="true">` só abaixo de `lg`. A tabela leva `role="table"`/`row`/`cell` explícitos para o Safari não perder a semântica ao trocar o `display`. Nada de segunda marcação (lista e tabela duplicadas). Nasce na Tarefa 58 (Contatos) e entra em `docs/ui-botoes.md`.
- **Layout de Acesso** (Entrar, Confirmar senha, Duas etapas, Instalar, Primeiros passos, Restauração, Erros): coluna de 400 px sobre `canvas`, marca de 48 px centrada no topo, cartão `surface` `radius-xl` com 32 px; abaixo de `sm` sem cartão e com 16 px nas laterais. Fica em `layouts/auth/simple.blade.php` (Tarefa 46), com um slot opcional para o indicador de passos ("1 de 3"). O `errors/layout.blade.php` e o `restore/progress.blade.php` imitam o mesmo visual sem banco (não incluem `partials.head`).
- **Largura do `settings-page`:** uma coluna. Minha conta com 640 px (Tarefa 50); Configuração com 720 px (Tarefa 75, decisão 31). Somem `width="wide"` e `split`; tabela que não cabe vira card (padrão acima) ou rola dentro do cartão.
- **Estado vazio** (Tarefa 38): uma ilustração SVG inline (balões, `accent-soft`/`line-strong`, `aria-hidden`), título 16/600 e frase 14 em `ink-2`. O `compact` continua com ícone (Fila, sino). As telas não mudam a chamada do componente.
- **Skeleton** (Tarefa 39): `x-skeleton-rows` ganha formatos (`list`, `table`, `cards`, `stats`) com brilho de 1,4 s que para em reduced-motion. Só onde já existe espera (`wire:loading`), conforme a decisão 3.
- **Prévia em bolha** (se a decisão 32 aceitar): reusa as classes `.bubble*` do Inbox num componente só leitura; sem JS novo além do `x-model` que já alimenta o campo.

### Como chegar às telas (para o conferente)

- Quatro larguras em todo checkpoint: 1280 × 800 e 1920 × 1080 (mouse), 390 × 844 e 768 × 1024 (DevTools › dispositivo móvel, **com emulação de toque**; sem ela o `hover: none` não vale e os alvos medem 32 px). Temas claro e escuro.
- Papéis: atendente, supervisor e admin (Equipe, Relatórios, Automação e Auditoria são de supervisor; a maior parte da Configuração é de admin; Auditoria › Sistema só admin).
- 403: atendente abrindo `/relatorios`. 404: qualquer URL que não existe. 419: abrir o login, apagar o cookie de sessão no DevTools e enviar. 500 sem banco: parar o serviço do Postgres do `docker-compose.yml` e abrir qualquer tela (religar depois). 503: `php artisan down` (e `php artisan up`); o 503 de restauração, com o estado de restauração no Redis como o `RestoreStatusTest` monta.
- Instalar e Primeiros passos: **só num banco descartável** (outro `DB_DATABASE` + `migrate:fresh`, nunca o `dimetal`), com o `SETUP_CODE` do `.env`. Restauração: `/restauracao` (pública) com o estado montado no Redis.
- Duas etapas: ligar o 2FA num usuário de teste em Minha conta › Segurança e entrar de novo. Confirmar senha: abrir Minha conta › Segurança depois do tempo de confirmação.

### Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| Testes de marcação presos ao visual antigo (`EmptyStateTest`, `AlertBannersCompactTest`, `DismissibleBannersTest`, os de marcação do `BannerTest`, `SplitLayoutTest`, `ReportsMarkupTest`, `SidebarTest`) | Médio | `revisor-de-testes` antes das tarefas [testes]; apagar teste de CSS/marcação em vez de reescrevê-lo (CLAUDE.md) |
| Histórico em tabela + painel mexe no que a Fase 3 fez (folha de detalhes, `data-conversation-open`, voltar do sistema, `sheet-history.js`) | Alto | Tarefas 62 e 63 com [doubt]; `tests/js/inbox-history`, `ticket-details-trap` e `HistoryLiveTest` verdes; conferir o voltar a 390 |
| Página de erro 500 passar a depender do banco ao mostrar a marca | Alto | Decisão 14; `ErrorPagesTest::test_500_renderiza_sem_banco` continua; conferir com o Postgres parado |
| Interceptar falha de requisição do Livewire (estado de erro) esconder o 419 ou um erro de validação | Alto | Tarefa 40 com [doubt]: só status ≥ 500 e falha de rede; 419 segue o tratamento do Livewire |
| `.table-cards` tirar a semântica de tabela no leitor de tela | Médio | `role` explícitos; conferir a árvore de acessibilidade no DevTools na Tarefa 58 |
| Automação escondida abaixo de 1024 px só por CSS: atalho do editor agindo escondido, ou alteração não salva perdida ao girar o tablet | Médio | Decisão 30; o editor só inicia a partir de 1024 e não é destruído ao girar; [doubt] na Tarefa 74 |
| Sem a faixa, o som repetido e o aviso de queda perdem a fonte (hoje leem `[data-alert]` da faixa); o sino é `lazy`, tem duas cópias e some na conversa do celular | Alto | Decisão 1; a fonte fica no `Banner` sempre montado, num store do Alpine (Tarefa 41); a faixa só sai na 41d, depois de o sino e o toast funcionarem; [doubt] em 41 a 41c |
| "Ausente" muda quem recebe da Automação; o servidor hoje não sabe quem está online | Alto | Decisão 25; sinal de "último uso" por pessoa (64a/64b), regra na 64c com cenários e o simulador igual à entrega; [doubt] e pergunta P1 |
| Muitas tarefas em `app.css` | Médio | `implementador` em sequência, uma tarefa por chamada; cada tarefa cita o bloco do CSS que mexe |

### Mapeamento do inventário (cada item tem um destino)

Destinos: **T** = tarefa da Fase 4; **D** = decisão em aberto (abaixo); **F1/F2/F3** = feito naquela fase; **fora** = função nova que não entra (vira ideia).

- **Consolidado das partes A/B globais (1–20):** 1 barra inferior F3 (T32) · 2 folha F3 (T27–29) · 3 barra superior F3 (T31) · 4 e 5 trilho e memória D5/T43 · 6 título "(N)" D6/T44 · 7 manifest e `theme-color` F1 (T3); manifest por rota D7 · 8 marca nos e-mails: fora (o app não tem e-mail próprio; ver D9) · 9 estado de erro D2/T40 · 10, 11 e 12 faixas: saem, avisos no sino D1/T41–T41e e T45c · 13 faixa da Automação F2 (decisão do dono) · 14 faixa Encerrado F2; variante `info` sem uso: fora · 15 marca no erro D14/T47 · 16 textos dos erros T47 + D15 · 17 e 18 frases do 419/500 D16 · 19 skeleton D3/T39 · 20 textos da Fila vazia F2.
- **Shell (tabela da Parte B §2):** menu de 240 px, "Pessoa · Papel", títulos de grupo, Configuração no rodapé, item ativo D4/T42 · barra superior fixa ao rolar (pendência F3) D8/T45.
- **Parte C (1–18):** 1 e 3 Esqueci/Verificar D9 · 2 chave de acesso no login D10/T48 · 4 requisitos ao vivo D13 · 5 erro de credencial D11/T48 · 6 "Salvar" do Perfil D17/T51 · 7 e 8 Meus alertas D18/T54 · 9 densidade em Aparência T53 · 10 Instalar em dois passos D19/T55 · 11 a 16 Primeiros passos D20/T56 · 17 Restauração D21/T57 · 18 vocabulário D12.
- **Parte B, NÃO EXISTE (1–17):** 1, 2 e 3 Contatos D22/T59 · 4 Histórico (etiqueta, presets) D24/T61 · 5 Equipe D25/T64a–T65 · 6 Relatórios D26 e D27/T66–67 · 7 Log do sistema D28/T70 · 8 Automação D29 e D30/T71, T74 (fora do celular) · 9 a 12 e 14 a 17 Configuração D32 (e T77–T82) · 13 12ª cor F1 (T1).
- **Parte B, MUDA (1–9):** 1 Histórico D23 e D24/T61–63 · 2 Relatórios D26/T66 · 3 Auditoria D28/T69 · 4 Automação: estado D29/T71; rótulo "Nova automação" T71 (a especificação decide) · 5 Configuração D31/T75–T76c · 6 Setores D33/T77 · 7 Backup e Sistema D35/T83 · 8 Horário D34/T78 · 9 Assinatura: sem conflito (a escolha por pessoa, `users.sign_messages`, está sem uso desde que a assinatura ficou sempre da empresa) T82.
- **Linhas de `02-componentes.md` fora do Inbox:** botão, campo, segmentado, menu, popover, diálogo, toast e selo de status F1/F2 · faixa global sai (D1, T41d; ficam as da conversa) · skeleton T39 · estado vazio T38 · menu lateral T42 (D4) · barra inferior e folha F3 · abas das páginas T69 e T75 · tabela T58 (padrão) · cartão de número T65 e T66 · gráficos T67, T68 e T68b · busca Ctrl+K T45b · sino de alertas T41, T41b e T45c (D1 e D36); toast que fica T41c · avatar com selo de canal e etiqueta F2.
- **Pendências da Fase 3:** alvos < 44 px no toque: Contatos T58, abas de Configuração T75, período de Relatórios T66, abas de Auditoria T69, "Ativar em…" da Automação T71 (a 1024 com toque; abaixo de `lg` a Automação não abre) · rótulos sobrepostos em Relatórios T67 · dois `p-6` aninhados na Configuração T75 · achado do Checkpoint A (barra do canvas cobre o painel a 390): sai com a D30 (T74) · topo da Fila no celular T45d.

### Decisões em aberto para o dono

Respondidas em 11/12 (ver "Decisões do dono (11/12, Fase 4)" no fim desta fase); ficam aqui como registro das opções.

#### Globais e shell

1. **Faixas de aviso.** A especificação pede callout (ícone de 20, texto de 14, ação em botão `xs`) só com WhatsApp desconectado e Reconectando. Hoje é uma linha compacta de 12 px (decisão antiga "spec 4a", travada no `AlertBannersCompactTest`), com mais quatro avisos que a especificação não cita: "SLA estourado · Abrir", "WhatsApp voltou", "Sem conexão com o servidor" (vermelho, depois de 30 s) e o menu "Silenciar som / Ver canais" + "Dispensar avisos". Bloqueia a 41.
   - A. Callout da especificação para todas as faixas, mantendo os quatro avisos extras e o "Dispensar"; "Ver canais" vira botão `xs` (só admin) e o reconectando ganha "Pode continuar escrevendo.". **Recomendado:** o visual pedido, sem mudar nenhuma regra de alerta.
   - B. Fica a linha compacta; só entram o texto "Pode continuar escrevendo." e o botão "Ver canais" fora do menu.
   - C. Callout e só as duas faixas da especificação (os outros avisos saem; muda regra e `BannerTest`).
2. **Estado de erro de carregamento** ("Não deu para carregar…", "Nada se perdeu.", "Tentar de novo"). Não existe; hoje uma falha de requisição do Livewire cai no tratamento padrão. Bloqueia a 40.
   - A. Um tratamento global: requisição do Livewire com status ≥ 500 ou sem rede mostra o estado de erro no lugar do aviso padrão, e "Tentar de novo" repete a ação (`$refresh` do componente). O 419 e erros de validação seguem como hoje. **Recomendado:** vale em toda tela sem código por tela.
   - B. Um componente `x-load-error` que cada tela usa nos trechos que carregam depois (hoje quase nenhum).
   - C. Não entra.
3. **Skeleton: em quais telas.** As telas são desenhadas no servidor; só há espera quando um filtro ou busca muda. Bloqueia a parte de aplicar da 39.
   - A. Onde já existe espera (`wire:loading`): busca de Contatos, filtros do Histórico, período de Relatórios, filtros da Auditoria. **Recomendado.**
   - B. A + carregar Equipe, Relatórios e Auditoria em `lazy` para mostrar o skeleton na primeira carga (muda como as telas carregam).
   - C. Só o visual novo do componente, sem aplicar em tela nova.
4. **Menu lateral do desktop.** A especificação pede 240 px, empresa no topo com "Pessoa · Papel", títulos de grupo "Atendimento" e "Acompanhamento", Configuração colada embaixo e item ativo em `surface` com borda e ícone `accent`. Hoje o menu é plano de propósito (comentário em `Navigation::items` e `SidebarTest` exigem que "Acompanhamento" não apareça) e tem 256 px. Bloqueia a 42.
   - A. Tudo da especificação. **Recomendado.**
   - B. Só o visual (240 px, item ativo, Configuração embaixo); continua sem títulos e sem "Pessoa · Papel".
5. **Trilho no Inbox por padrão e memória.** Hoje o menu abre expandido em toda tela e não lembra a escolha. A especificação quer o trilho de 64 px por padrão no Inbox, com a escolha "lembrada por pessoa". Bloqueia a 43.
   - A. Trilho por padrão só no Inbox; a escolha fica no navegador (`localStorage`, como o painel de detalhes). **Recomendado:** sem migração e igual ao que já existe.
   - B. Trilho por padrão no Inbox; a escolha fica em `users` (coluna nova), vale em qualquer navegador.
   - C. Nada muda.
6. **Título da aba com "(N)".** A especificação diz "(não lidas) Tela · Empresa", sem dizer o que conta. Bloqueia a 44.
   - A. N = conversas com mensagens não lidas que a pessoa vê na Fila (o mesmo critério do selo do card), atualizado pelo mesmo evento da Fila e ao navegar. **Recomendado.**
   - B. N = conversas esperando resposta (o "esperando" do resumo de urgência).
   - C. Sem contador; fica "Tela · Empresa" (a 44 sai).
7. **Manifest por rota com o nome da empresa** (pergunta aberta da Fase 1; a especificação diz "se der"). Não bloqueia; com B entra uma tarefa XS.
   - A. Fica estático ("Atendimento"). **Recomendado:** o ícone e a cor já são da empresa no navegador; o nome só aparece ao instalar como app.
   - B. Rota que serve o manifest com `name` = nome da empresa.
8. **Barra superior do celular fixa ao rolar** (pendência dos Checkpoints K e L). Bloqueia a 45.
   - A. Fixa no topo em todas as telas (busca e sino sempre à mão). **Recomendado.**
   - B. Rola junto com a página, como hoje (a 45 sai).

#### Acesso

9. **Esqueci a senha, Redefinir senha e Verificar e-mail.** As rotas estão desligadas no Fortify (o acesso é criado pelo administrador, e `LoginScreenTest` exige que "Esqueci" não apareça); as três views são código morto, em inglês. Não bloqueia; B acrescenta a 49b, e C exige plano próprio.
   - A. Não ligar; as views ficam como estão.
   - B. Não ligar e apagar as views mortas e os testes que só pulam (`PasswordResetTest`, `EmailVerificationTest`). **Recomendado:** some o que ninguém alcança.
   - C. Ligar recuperação e verificação (exige e-mail de saída configurado, e a marca nos e-mails passa a valer).
10. **"Entrar com chave de acesso" no login.** O backend e o componente (`x-passkey-verify`) já existem; só não estão na tela de entrada. Bloqueia a 48.
    - A. Entra, abaixo do divisor "ou", como secundário com `finger-print`. **Recomendado.**
    - B. Não entra.
11. **Erro de credencial.** A especificação põe o erro no topo do cartão sem dizer qual campo errou; hoje o e-mail fica marcado (`aria-invalid`, travado no `LoginScreenTest`). Bloqueia a 48.
    - A. Erro no topo do cartão, sem marcar campo. **Recomendado:** não sugere que o e-mail existe ou não.
    - B. Erro no topo e o e-mail continua marcado.
    - C. Como hoje.
12. **"Passkey" ou "chave de acesso".** O app diz "chave de acesso" (`lang/pt_BR.json`); a especificação diz "passkey". Bloqueia a 48, a 49 e a 52.
    - A. "Chave de acesso" em todo lugar. **Recomendado:** interface toda em português.
    - B. "Passkey" em todo lugar.
13. **Requisitos de senha ao vivo** (lista com check enquanto digita). Não existem em nenhuma tela; Redefinir senha não tem rota. Não bloqueia; B acrescenta itens à 52 e à 55.
    - A. Não entra (vira ideia). **Recomendado.**
    - B. Entra em Segurança (trocar senha) e em Instalar.

#### Erros

14. **Marca do cliente nas páginas de erro.** O layout de erro não lê o banco de propósito, para o 500 funcionar com o banco fora. Bloqueia a 47.
    - A. Tenta ler nome e logo da empresa e cai no `app.name` e no monograma se o banco falhar. **Recomendado.**
    - B. Sempre `app.name` com o monograma, sem ler o banco.
15. **503: um texto ou dois.** Hoje há "Restauração do banco em andamento" e "Sistema em manutenção"; a especificação tem só "Estamos em manutenção". Bloqueia a 47.
    - A. Mantém os dois, com o texto da especificação no de manutenção. **Recomendado.**
    - B. Só o da especificação.
16. **Frases do 419 e do 500.** "O que você escrevia foi guardado neste navegador" só vale para o compositor do Inbox; "Nada se perdeu." não dá para garantir num 500 no meio de uma gravação. Bloqueia a 47.
    - A. Como a especificação.
    - B. Ajustadas ao que é verdade: 419 "Por segurança, entre de novo. Se você escrevia uma mensagem, o rascunho ficou guardado neste navegador."; 500 "O erro foi registrado. Tente de novo em instantes.". **Recomendado.**

#### Minha conta

17. **"Salvar" do Perfil só depois de uma alteração.** Hoje está sempre visível. Bloqueia a 51.
    - A. Aparece só depois de uma alteração (estado "sujo" no Alpine). **Recomendado:** é a especificação e não muda regra.
    - B. Sempre visível, como hoje.
    - C. Sempre visível e desabilitado até alterar.
18. **Meus alertas por tipo.** A especificação pede 5 tipos (SLA estourado, transferido para mim, menção, nova conversa no meu setor, WhatsApp desconectado) com "Na tela" e "Som" cada. Hoje são 4 sons (inclui "mensagem em ticket meu", que a especificação não lista), um balão global e o volume. Bloqueia a 54.
    - A. Os 5 tipos × "Na tela"/"Som" (muda `AlertSettings`, o JSON salvo e `alerts-rules.js`; precisa migrar as preferências).
    - B. As preferências de hoje com o visual novo (cartões e `flux:switch`) e o estado da permissão do navegador (permitida, bloqueada, não pedida). **Recomendado.**
    - C. B + chaves próprias para menção e WhatsApp desconectado.

#### Instalação

19. **Instalar com código em dois passos.** Hoje é um formulário só (código, nome, e-mail, senha). A especificação desenha só o código e "Continuar", e cita um "e-mail de instalação" que não existe (o código vem do `SETUP_CODE`). Bloqueia a 55.
    - A. Dois passos: código e "Continuar", depois a criação do administrador.
    - B. Um formulário, com o visual novo, o código em mono e o erro "Código não reconhecido. Confira o código de instalação.". **Recomendado.**
20. **Primeiros passos.** A especificação junta Empresa e Segmento numa tela, tem QR próprio de 240 px, para em "Conectado" e tem um passo "Pronto" com "Convidar equipe". Hoje: Empresa, Segmento (aplica o modelo ao clicar) e Canal (o cartão completo de Canais), e conectar já leva à Fila. Bloqueia a 56.
    - A. Como a especificação (muda a gravação e a ordem; "Convidar equipe" leva a Configuração › Usuários).
    - B. Os três passos de hoje no layout de Acesso com "N de 3"; segmento em cartões de rádio que aplicam ao clicar, como hoje; QR de 240 px com moldura e instruções numeradas; prévia do monograma ao vivo enquanto digita o nome. **Recomendado.**
    - C. B + o passo "Pronto" (resumo, link para a Fila e "Convidar equipe").
21. **Restauração: fim e etapas.** Hoje uma lista de 7 etapas e, no fim, redirecionamento automático em 2,5 s. A especificação quer barra de progresso "Etapa · N de M", "Não feche esta página" e, no fim, "Entrar". Bloqueia a 57.
    - A. Como a especificação (botão "Entrar", sem redirecionar).
    - B. Barra com "N de M" sobre as etapas de hoje, "Não feche esta página", estado `ok` no fim e o redirecionamento de hoje. **Recomendado.**
    - C. B + botão "Entrar" que também aparece no fim.

#### Contatos

22. **Funções novas de Contatos:** (a) coluna "Último atendimento"; (b) "Importar do Google" em massa no menu "Mais" (hoje a sincronização é só de ida); (c) estado vazio com "Conectar Google Contatos" (rota só de admin). Bloqueia a 59.
    - A. Nenhuma; o vazio fica com "Novo contato".
    - B. (a) e (c), esta só para admin; (b) vira ideia. **Recomendado:** o dado de (a) existe e a consulta é uma subconsulta.
    - C. As três.

#### Histórico

23. **Lista e transcrição.** A especificação quer tabela de largura total (protocolo, contato, setor, atendente, motivo, duração, encerrado em) e a transcrição num painel lateral de 640 px. Hoje é mestre-detalhe (lista, conversa e detalhes em colunas), que a Fase 3 adaptou ao celular (folha, voltar do sistema). Bloqueia a 62 e a 63.
    - A. Como a especificação a partir de `lg`; abaixo de `lg` fica o que a Fase 3 fez (lista em cards, conversa em tela cheia). **Recomendado.**
    - B. Fica o mestre-detalhe, com o visual novo e a duração na linha (a 63 sai).
24. **Filtros do Histórico.** Hoje ficam num popover com "Aplicar". A especificação quer uma linha visível com presets de período (Hoje, 7 dias, 30 dias, Personalizado) e filtro por etiqueta (não existe). Bloqueia a 61.
    - A. Linha visível que aplica a cada mudança, com presets e filtro de etiqueta novo.
    - B. Linha visível com presets, sem etiqueta. **Recomendado.**
    - C. Fica o popover.

#### Equipe

25. **O que a Equipe mostra.** Existe: online/offline por pessoa, setores, quantos atende, a mediana de primeira resposta (Relatórios) e o SLA do dia (Relatórios). Não existe: estado "Ausente", capacidade por pessoa ("3 de 5" com barra) e SLA cumprido por pessoa. Bloqueia a 64 e a 65.
    - A. Só o que existe: tabela com avatar e ponto, setor, Online/Offline com selo e texto, "N em atendimento" e a mediana de primeira resposta de hoje; cartões Online agora, Em atendimento, Fila sem responsável e SLA cumprido hoje. **Recomendado.**
    - B. A + "Ausente" (regra nova de inatividade).
    - C. Tudo da especificação (Ausente, capacidade e SLA por pessoa).

#### Relatórios

26. **Indicadores e filtros.** A especificação quer "tempo médio" (o código usa mediana em horário de expediente), "tempo médio de atendimento" (não existe) no lugar de "Sem resposta além do SLA", e filtros de setor e atendente (não existem). Bloqueia a 66.
    - A. Mantém mediana e os 4 cartões de hoje, com os rótulos novos ("Atendimentos", "Primeira resposta (mediana)"…); sem filtros novos. **Recomendado.**
    - B. A + filtros de setor e atendente (o `AttendanceReport` passa a filtrar).
    - C. Tudo da especificação.
27. **Cor das barras por setor.** "A cor segue o setor", mas setor não tem cor. Bloqueia a 67.
    - A. Uma cor só (`chart-1`); o rótulo direto identifica o setor. **Recomendado.**
    - B. `chart-*` pela ordem do setor (estável, sem dado novo).
    - C. Cor no cadastro do setor (função nova; ver a 32).

#### Auditoria

28. **Abas e "Log do sistema".** Hoje: "Tickets" (eventos de ticket) e "Sistema" (ações administrativas, sem nível), duas rotas. A especificação: "Trilha de ações" e "Log do sistema" com nível (Info/Aviso/Erro) e contexto técnico, que não existe. Bloqueia a 69 e a 70.
    - A. Ficam os nomes e o conteúdo de hoje, com o visual novo (selo do grupo no lugar do nível). **Recomendado:** os nomes da especificação descrevem outro conteúdo.
    - B. Renomeia para "Trilha de ações" e "Log do sistema", com o conteúdo de hoje.
    - C. Cria o log técnico com nível (função nova, fica para depois).

#### Automação

29. **Estado do fluxo e "conversas hoje".** A especificação: Ativo / Rascunho / Com erro e "conversas hoje". Hoje: "Publicado · versão N" / "Nunca publicado" e "Ativo em canal" por canal; "Com erro" e "conversas hoje" não existem. Bloqueia a 71 e o selo de estado da 73.
    - A. Estados derivados do que existe: "Ativo" (publicado e ligado a um canal), "Publicado" (sem canal) e "Rascunho" (nunca publicado); sem "Com erro" e sem "conversas hoje". **Recomendado.**
    - B. A + "conversas hoje" (contagem de `BotSession` por fluxo no dia).
    - C. Tudo da especificação ("Com erro" vira estado gravado).
30. **Editor no celular só leitura.** Hoje dá para editar em qualquer largura, e a 390 a barra cobre o painel. Bloqueia a 74.
    - A. Abaixo de `lg`, só leitura com a faixa "Para editar, use um computador": sem paleta, sem arrastar ou ligar blocos, painel sem campos, sem Salvar/Publicar. O servidor não muda. **Recomendado.**
    - B. O mesmo só abaixo de `md` (768 continua editável).
    - C. Continua editável; só a sobreposição é corrigida.

#### Configuração

31. **Padrão da página e submenu.** A especificação: conteúdo de 720 px numa coluna (somem as duas colunas de Horário, Sistema e Backup) e grupos "Atendimento", "Equipe", "Canais e integrações", "Empresa e sistema", com Feriados e Encerramento automático como itens próprios. Hoje Feriados fica dentro de Horário e SLA, e Encerramento junta Motivos (que a especificação não cita) e o automático. Bloqueia a 75 e a 76.
    - A. 720 px numa coluna, grupos e rótulos da especificação ("Empresa", "Backup"), sem separar páginas: Feriados continua em Horário e SLA, Encerramento continua com Motivos e automático. **Recomendado.**
    - B. A + Feriados e Encerramento automático como páginas próprias (rotas novas; Motivos fica em "Encerramento").
    - C. Só a largura; o submenu fica como está.
32. **Funções novas de Configuração.** Do inventário: cor/ícone e SLA por setor; "Importar nacionais" sem arquivo; "motivo usado" no encerramento automático; último acesso do usuário; última sincronização do Google; segmento da empresa; prazo de retenção editável; logo por arrastar arquivo; contador de caracteres e prévias em bolha (Encerramento automático, Respostas rápidas, assinatura). Bloqueia da 77 à 82 (só nos itens citados em cada uma).
    - A. Nenhuma; só o visual.
    - B. Só o que exibe dado que já existe: pessoas por setor, prévia "âmbar a partir de N min, vermelho depois de M" do SLA global (a regra de 80 % já existe), prévias em bolha e contador de caracteres. **Recomendado.**
    - C. B + último acesso (lido da auditoria de login, sem coluna nova) e última sincronização do Google.
33. **Excluir setor com tickets abertos.** A especificação: a confirmação "diz para onde vão os tickets abertos". Hoje a exclusão é bloqueada com ticket aberto. Bloqueia a 77.
    - A. Continua bloqueada (`DeleteSector` já recusa e diz "transfira ou encerre antes"); o aviso passa a dizer quantos tickets estão abertos. **Recomendado.**
    - B. A confirmação escolhe o setor de destino e move os tickets (regra nova).
34. **Horário: "Fechado" por interruptor.** A grade da especificação (abre/fecha por dia) não comporta as várias faixas por dia de hoje (almoço). Bloqueia a 78.
    - A. Interruptor "Aberto" por dia; ligado, mostra as faixas (uma ou mais) e "+ Faixa". **Recomendado:** o interruptor da especificação sem perder o almoço.
    - B. Uma faixa por dia (perde o almoço).
    - C. Como hoje (dia sem faixa = fechado).
35. **Confirmação de Backup (restaurar) e Sistema (atualizar, zerar).** Hoje se digita uma palavra; a especificação mostra o diálogo com o texto da perda ("Tudo o que foi feito depois de 09/12, 03:00 se perde. Isso não pode ser desfeito."). Bloqueia a 83.
    - A. Fica a palavra digitada, e o diálogo ganha o texto da perda com a data do backup. **Recomendado:** a ação não tem volta.
    - B. Diálogo de confirmação simples (`x-confirm-dialog`), sem a palavra.

#### Shell: sino de alertas (acrescentada na revisão do plano)

36. **Selo do sino.** A especificação: "ponto vermelho de 8 px só com SLA estourado; o resto conta no próprio alerta". Hoje o sino mostra o número de alertas não lidos numa pílula vermelha (o README reserva o vermelho para SLA estourado, erro e ação destrutiva). Bloqueia a 45c.
    - A. Como a especificação: só o ponto vermelho com SLA estourado; o número sai (cada alerta continua marcado como não lido na lista).
    - B. O número continua, em `accent`; o ponto vermelho aparece só com SLA estourado. **Recomendado:** a pessoa não perde a contagem, e o vermelho fica só para o SLA.
    - C. Como hoje.

#### Decisões técnicas do orquestrador (Fase 4, sobre testes-fase4.md)
- Contagem de render (quantas vezes renderiza) sai: BannerTest:214/:300, QueueItemTest:98. Contagem de consultas que prova N+1 fica ou é criada (BannerTest:273, QueueItemTest:120 ficam; tarefas 44, 59, 64 e 77 criam a sua).
- Tarefa 52: antes de trocar o modal de remoção por x-confirm-dialog, escrever a prova que falta (cadastrar/remover chave de acesso e ligar 2FA pela tela, por estado/banco).
- Textos "Configuração > Backup do banco" fixos em BackupRestoredBellTest, BackupAlertsTest e RestoreStatusTest mudam junto com a Tarefa 76.
- T72: ligações do editor ficam em ink-3 (line-strong da especificação dá ~1,4:1, abaixo dos 3:1 da WCAG 1.4.11); selecionar ligação sozinha fica de fora (função nova).
- T73: a 1280 o canvas já fica estreito e o fluxo corta à direita; alargar o painel para 360 px piora — resolver junto (painel recolhível ou canvas com mínimo).
- T73 também: ligar blocos pelo teclado (WCAG 2.1.1) com "Ligar a…" no painel do bloco (escolhe a saída e o bloco de destino); erros de saída com o nome da saída, não a porta interna; anúncio ao leitor de tela quando o bloco é movido pelo teclado.
  - Feito na 73: paleta de 144 px e minimapa só a partir de 1536 px (canvas de ~540 px a 1280); "Ligar a…" é uma lista por saída no painel do bloco; erro "falta ligar a saída “Aberto”"; anúncio "Bloco X movido para a direita" e "Ligado a Y". Ligações em `ink-3`; selecionar ligação ficou de fora. O botão "Validar" saiu da barra.


#### Decisões do dono (11/12, Fase 4)
Rodadas de perguntas de 11/12. Onde não diz o contrário, vale a opção recomendada da lista acima: 2, 3, 4, 5, 6, 7, 8, 9 (apagar), 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 23, 24, 26, 27, 28, 29, 32, 33, 34, 35 e 36 (número em `accent` + ponto vermelho). Mudaram:
- **1 · Faixas de aviso: saem.** Nada no topo empurra o layout. Os avisos passam para o sino, que é revisado (pesquisa em `scratchpad/sino/pesquisa.md`; protótipo aprovado no artefato "Sino e Ausente"):
  - painel com a seção **"Agora"** (estados que valem agora: WhatsApp desconectado, conversas fora do SLA, "Sem conexão com o servidor" depois de 30 s) acima de **"Recentes"** (eventos de hoje). Estado some sozinho quando resolve; o "Dispensar" sai;
  - **ponto vermelho** de 8 px no sino com qualquer estado de "Agora"; o número azul (`accent`) conta os não vistos (decisão 36);
  - "Reconectando" (primeiros 30 s) não acende nada;
  - **toast que fica** (só some quando a pessoa fecha ou quando resolve) uma vez por ocorrência, quando o WhatsApp cai ou o servidor fica fora; o som de hoje continua;
  - **"Silenciar som" (15 min / 1 h) e "Ver canais" (só admin) na linha do estado**, dentro de "Agora";
  - o atendente comum vê "WhatsApp caído" como hoje;
  - "WhatsApp voltou" vira evento em "Recentes"; o "SLA estourado · Abrir" vira o estado de SLA com "Abrir na Fila";
  - o som repetido hoje depende da faixa existir (`alerts.js:162-165`): precisa de outra fonte;
  - a especificação (02-componentes › Faixa de aviso e Sino; 03-telas, linhas 14-15) e os testes `BannerTest`, `DismissibleBannersTest`, `AlertBannersCompactTest`, `BellTest`, `alerts-rules.test.mjs` mudam com isto.
- **22 · Contatos:** entram "Último atendimento" e "Conectar Google Contatos" no vazio (só admin); importar em massa vira ideia (= recomendada B).
- **25 · Equipe: tudo da especificação, nesta PR.**
  - **Ausente automático:** app aberto e sem uso (mouse, teclado, toque) há **10 min**; volta a Online no primeiro movimento. Offline = app fechado ou sem conexão;
  - **Ausente conta como inativo para a entrega:** o bloco Transferir da Automação que aponta para uma pessoa ausente deixa a conversa na Fila do setor (como já faz com inativo, `LiveQueue::assignable`); na transferência manual a lista mostra "Ausente" ao lado do nome e deixa transferir;
  - **capacidade por pessoa só exibe** ("3 de 5" com barra; limite definido pelo admin por pessoa); não bloqueia nada;
  - **SLA cumprido por pessoa** entra.
- **30 · Automação sai do celular:** abaixo de 1024 px some do "Mais"; quem abre um link da Automação vê "A Automação abre só no computador" e um botão para a Fila. O editor só leitura deixa de existir.
- **31 · Configuração como a especificação:** 720 px numa coluna, grupos "Atendimento", "Equipe", "Canais e integrações", "Empresa e sistema"; **Feriados e Encerramento automático viram páginas próprias**, e Motivos de encerramento fica em página separada.
- **Perguntas do planejador (11/12):** P1 offline não recebe da Automação (como inativo); P2 "Recentes" = últimos 20 de até 7 dias; P3 estado ativo também aparece como evento em "Recentes" (orquestrador); P4 SLA e primeira resposta por pessoa = hoje; P5 Ctrl+K lista a Automação no celular e ela abre com o aviso (orquestrador); P6 nada novo na conversa do celular depois de fechar o toast.
- **Um número só de "fora do SLA" (11/12):** o resumo de urgência da Fila deixa de contar as conversas com alarme silenciado, igual ao sino, ao menu lateral e ao selo da barra inferior. Revoga a diferença intencional da Fase 2 (teste "inclusive silenciado" de 9fd26654 muda). O card continua com o tempo em vermelho.
- **Fase 3 pendente · topo da Fila no celular: compactar** (resumo de urgência numa linha, menos espaço entre os blocos; nada some).

#### Como as decisões que mudaram viram tarefas (planejador, 11/12)
- **Sino (D1), tarefas 41 a 41e e 45c.** Estados ("Agora") e eventos ("Recentes") num lugar só; nada reserva altura no layout.
  - A fonte dos estados fica no `Banner` (sempre montado nos layouts, sem `lazy`), que já calcula canal caído, SLA estourado da pessoa e o silenciar. Ele publica num store do Alpine (`alertState`); o sino, o ponto vermelho, o som repetido (`alerts.js` `STATES`) e o toast leem do store. O sino não serve de fonte: é `lazy`, tem duas cópias e some dentro da conversa no celular.
  - "Sem conexão com o servidor" vive só no navegador (o Livewire não redesenha com o servidor fora): o `alerts.js` já calcula a fase e escreve no mesmo store.
  - "Uma vez por ocorrência" conta pelo fechar: o toast volta em F5, `wire:navigate` e outras abas até alguém fechar ou a ocorrência resolver; ao fechar, as assinaturas de hoje (`downSignature`, `droppedAt`) vão para o `localStorage` e fecham o toast nas outras abas. O "Dispensar" sai; esse controle fica.
  - Ordem: primeiro o sino mostra (41, 41b), depois o toast (41c), só então as faixas saem (41d). O app nunca fica sem aviso entre as tarefas.
  - Toast que fica: `duration: 0` no Flux (documentação conferida no Context7); se o Flux não fechar um toast específico por código, elemento próprio no visual do toast.
- **Equipe (D25), tarefas 64a a 65.** O servidor não sabe quem está online (o canal `team` só autoriza; whispers não chegam a ele). Entra um sinal de "último uso" por pessoa (rota pequena + cache), mandado pelo navegador no máximo uma vez por minuto quando há mouse, teclado, toque ou rolagem.
  - Ausente = sem uso há 10 min. Um valor por pessoa: uma aba parada não derruba quem usa outra aba ou outro aparelho.
  - A tela Equipe junta isso à presença do canal `team` (Online, Ausente, Offline) e relê a cada 60 s.
  - Entrega: só `LiveQueue::assignable` muda (o simulador usa o mesmo método). A transferência manual mostra "Ausente" e deixa transferir.
  - Capacidade: coluna `users.max_tickets`, só exibida; editada só pelo admin.
  - SLA por pessoa: `AttendanceReport::byAgent` ganha o %, sem consulta nova.
- **Automação (D30), tarefa 74.** Sai do "Mais" (`Navigation::more`); abaixo de `lg` a lista e o editor mostram o estado vazio "A Automação abre só no computador" com "Ir para a Fila". O conteúdo fica escondido por CSS; o editor só inicia a partir de 1024 px e não é destruído ao girar o tablet. O servidor não muda.
- **Configuração (D31), tarefas 76 a 76c.** Páginas novas: `configuracoes/feriados`, `configuracoes/encerramento-automatico` e `configuracoes/motivos-de-encerramento`, todas `can:admin` (os componentes já fazem `authorize('admin')`). `configuracoes/encerramento` redireciona (301) para Motivos. Depois, os grupos e rótulos da especificação. A especificação não cita Motivos: o item fica no grupo Atendimento, junto do automático.
- **Topo da Fila no celular, tarefa 45d (XS).** Só CSS e espaçamento do cabeçalho da Fila abaixo de `lg`.
- **Especificação:** `02-componentes.md` e `03-telas.md` mudam na 41e (faixa, sino, toast, "Mais", Automação no celular, submenu de Configuração).

#### Perguntas em aberto da Fase 4 (casos extremos, 11/12)
Cada tarefa afetada está escrita para a recomendada. Só a 64c espera a resposta (P1); as outras podem começar.
- **P1. Pessoa offline (app fechado) recebe da Automação?** Hoje recebe. Afeta a 64a e a 64c.
  - A. Não: conta como ausente e a conversa fica na Fila do setor. **Recomendado:** o servidor só sabe o "último uso", e quem fechou o app atende menos ainda que quem está parado. Efeito colateral: logo depois de um deploy que limpe o cache, ninguém recebe por atribuição até o primeiro movimento.
  - B. Sim: só o ausente com o app aberto vai para a fila. Exige o servidor perguntar ao Reverb quem está no canal `team` (tarefa nova antes da 64c, e a entrega passa a depender do Reverb no ar).
- **P2. O que "Recentes" mostra?** Afeta a 45c.
  - A. Os últimos 20 de até 7 dias, como hoje, com "há N min", "ontem" ou a data. **Recomendado:** cortar em hoje esconde, por exemplo, o backup que falhou de madrugada.
  - B. Só os de hoje; os anteriores continuam guardados 7 dias, mas sem tela.
- **P3. Um estado ativo também aparece como evento em "Recentes"?** (Ex.: "WhatsApp desconectado" em "Agora" e o item "caiu às 14:02" na lista.) Afeta a 41 e a 45c.
  - A. Sim: "Agora" diz o que vale, "Recentes" guarda o histórico, e o evento conta no número azul. **Recomendado:** nenhuma regra nova.
  - B. Enquanto o estado vale, o evento correspondente some de "Recentes" e não conta no número.
- **P4. Período do SLA e da primeira resposta por pessoa na Equipe** (a tela não tem seletor). Afeta a 64f e a 64.
  - A. Hoje, como o cartão "SLA cumprido hoje". **Recomendado.**
  - B. Últimos 7 dias (mais estável para quem atende pouco).
- **P5. A busca Ctrl+K lista a Automação abaixo de 1024 px?** Afeta a 74.
  - A. Lista; abrir mostra a mensagem "abre só no computador". **Recomendado:** a mesma lista em toda largura e sem regra por tamanho no servidor.
  - B. Não lista abaixo de 1024 px (a busca passa a depender da largura).
- **P6. Dentro da conversa no celular, o que avisa que o WhatsApp caiu?** Lá as barras somem (Fase 3); sem a faixa, depois de a pessoa fechar o toast nada visível diz que o canal caiu (o som continua, e a mensagem enviada já mostra "Aguardando o WhatsApp reconectar"). Afeta a 41 e a 41c.
  - A. Nada novo: toast enquanto não fechado, som, ponto aceso ao voltar à Fila e o "Aguardando" em cada mensagem. **Recomendado:** nada empurra o layout, como o dono pediu.
  - B. Uma linha discreta dentro do compositor ("WhatsApp desconectado: a mensagem sai quando voltar"), só quando o canal desta conversa está caído, sem mudar a altura do compositor (tarefa XS nova depois da 41d).

