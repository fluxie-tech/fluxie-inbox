# Navegador leve: plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** abrir e usar a conversa sem congelar a tela num PC fraco com a Fila cheia; esta rodada entrega a parte 0 (carga e medição de base) e a parte 1 (conversa leve).

**Architecture:** o cálculo por mensagem sai do Blade para `MessageView` (montado pelo `TranscriptTimeline`); com isso a bolha leva só `data-*` e um menu e uma barra de reações únicos na raiz do transcript (`conversationContextMenu`) servem a conversa inteira. A conversa abre com 50 mensagens e "Ver anteriores". O compositor filtra as respostas rápidas no navegador. Mídia só baixa o que aparece.

**Tech Stack:** Laravel 13, Livewire 4.4.10 (`csp_safe`: Alpine CSP), Flux 2 free, Tailwind 4, `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-04-navegador-leve-design.md`

## Global Constraints

- Sem dependência nova.
- Alpine CSP nas views: sem `??`, `?.`, `=>`, `;`, `in` fora de `x-for`, globais (trava: `tests/Unit/AlpineCspSubsetTest.php`); lógica em `Alpine.data`.
- Nenhum atalho de teclado novo (regra do dono).
- Nada vai ao cliente sem passar pelo campo: `QuickReplyLookup::expandShortcut` e o desvio em `ComposesMessages::send` (`:158-165`) ficam.
- O Histórico continua com 200 mensagens (`HistoryTicketView::MESSAGE_LIMIT`) e sem menu, compositor ou Gate (`readonly`).
- `DESIGN.md` muda no mesmo commit quando o comportamento descrito mudar.
- Testes PHP com o Postgres de teste: conferir `docker ps`; nesta máquina `pg-test` responde em `5433`, então os comandos levam `DB_PORT=5433`.
- `ViewConventionsTest` fixa os `<button` crus por arquivo (transcript 11, media 4): manter menu e barra dentro de `transcript.blade.php`.
- Commits em português com prefixo, terminando com a linha `Co-Authored-By` que o harness de quem faz o commit indicar.
- Linhas citadas são do código antes da Task; quando uma Task anterior mexeu no mesmo arquivo, localizar pela âncora de texto citada ao lado.

## Review Focus

1. **Tempo real com o menu aberto ou editando:** chega mensagem, a bolha passa dos 15 min ou é apagada por outro. A ação do menu deve reler a bolha e não chamar o servidor para uma ação que sumiu (sem 403 do Livewire). Teste na Task 5 (`fresh` e a flag de cada ação).
2. **Apagar com confirmação:** o `confirm-dialog.js` reclica o item depois que o menu fechou; o alvo não pode ter sido limpo. O `actionKey()` do confirm passa a não distinguir mensagens (o item não tem mais `wire:click`): quem protege é o `fresh()`. Teste na Task 5.
3. **Enter antes de a lista do `/` chegar:** o servidor expande o atalho e a lista não reabre por cima do texto. Teste na Task 6.
4. **"Ver anteriores" e depois um evento de tempo real:** as mensagens já carregadas continuam na tela. Teste na Task 4.
5. **Histórico (`readonly`):** nenhum Gate, nenhum menu, barra ou editor, e o Copiar da seleção segue. Testes nas Tasks 3 e 5.

---

## Parte 0: carga e medição de base

### Task 1: cenário de 150 conversas e uma conversa de 200 mensagens

**Files:**
- Create: `database/seeders/Cenarios/FilaDe150ComConversaLonga.php`
- Modify: `database/seeders/Cenarios/FilaCheia.php:34,49` (`PERGUNTAS` e `RESPOSTAS` de `private` para `public const`)
- Modify: `database/seeders/AmbienteDeTesteSeeder.php:60` (chamar a classe nova depois de `FilaCheia::class`)
- Test: `tests/Feature/Seeders/AmbienteDeTesteSeederTest.php`

**Interfaces:**
- Produces: `FilaDe150ComConversaLonga::AGUARDANDO = 90`, `EM_ATENDIMENTO = 60` (inclui a longa), `MENSAGENS = 200`, `NOTAS = 8`, `NOME_DA_CONVERSA_LONGA = 'Cliente da Conversa Longa'`. A Task 8 abre esse contato para medir.

Regras da classe (todas determinísticas: escolha por índice módulo; não copiar o `mt_srand`/`mt_rand` da `FilaCheia`):
- `use MensagensDeOntemEHoje; use SoRodaEmAmbienteDeTeste;` e `$this->exigirAmbienteDeTeste()` na 1ª linha do `run()`.
- Canal, admin, atendente, setores e etiquetas como `FilaCheia.php:62-67`; `channel_id` e `contact_id` sempre explícitos no create de mensagem (a factory faz 2 consultas sem eles).
- 90 AGUARDANDO (`Carga 001`...), `waiting_since = first_wait_started_at = now - (2 + 2i) min`, SLA sempre em par (`sla_warn_at` +35, `sla_due_at` +45), 1 ou 2 perguntas de `FilaCheia::PERGUNTAS`.
- 59 EM_ATENDIMENTO, dono alternando admin e atendente (setor do atendente dentro dos dele), 1 pergunta + 1 resposta OUT PAINEL READ; **sem** `first_human_reply_at` (protege as medianas de `test_cria_o_cenario_de_relatorios_do_mes`).
- `last_inbound_at` = última IN de cada ticket.
- A conversa longa (60ª em atendimento, dono admin, `opened_at = ontem(7,55)`), por índice `i` de 0 a 199: `i < 190` ontem a partir das 8h a cada 3 min, `i >= 190` hoje nos últimos 10 min; direção pelo ciclo `[IN, IN, OUT, IN, OUT, OUT, OUT][i % 7]`, com 197 a 199 OUT PAINEL do admin; `i % 30 === 15` OUT `FORA_DO_PAINEL` sem autor; OUT de autor atendente quando `i % 9 === 0`; 8 fotos (`i % 25 === 5`, arquivo `seed/medicao-foto.png` via `MidiasDaConversa::imagem(800, 450, 'png')`); 8 áudios (`i % 25 === 12`, `seed/medicao-audio.wav` via `AudiosDaConversa::wav()`), metade com `media_waveform` (64 inteiros) e `media_seconds = 6`, metade sem; citação no `i = 42` (OUT PAINEL admin, `OutgoingMessages::quoteColumns` do `i = 40`, IN de 500+ caracteres); `i = 60` apagada; `i = 70` editada com `MessageEdit`; `i = 150` e `160` FAILED com `wa_message_id => null`, `failure_code` `SendFailure::EXPIRED` e `SendFailure::UNKNOWN`; 10 reações (`i % 20 === 3`); 8 notas entre as mensagens `25k+10` e `25k+11`, a de `k = 6` com `mentions => [atendente]`. Precedência: as regras nomeadas (`42`, `150`, `160`, `i % 30 === 15`, `197` a `199`) forçam OUT e vencem o ciclo; autor: `FORA_DO_PAINEL` sem autor > admin nos `197` a `199` > atendente no `i % 9 === 0` > admin.
- Proibido: corpo exatamente `Oi` ou `Ok`, origem BOT, nome com 60+ caracteres, `wa_message_id` fixo à mão.

- [ ] **Step 1: escrever os testes que falham**

`test_fila_de_150_com_conversa_longa_para_medir` semeia `[TagSeeder::class, UsuariosDeTeste::class, FilaDe150ComConversaLonga::class]` (padrão do teste da `FilaCheia`, `:441`) e afirma:
- contagens por status iguais às constantes; `Ticket::query()->open()->visibleTo($admin)->count() === 150`; 2 responsáveis distintos; nenhum ticket do atendente fora dos setores dele; nenhum ticket sem mensagem; `last_inbound_at` igual à maior IN de cada ticket;
- proteção dos outros testes: `first_human_reply_at` nulo em todos; nenhum `sla_due_at` sem `sla_warn_at`; nenhuma mensagem com corpo `Oi`/`Ok` nem origem BOT; nenhum nome com 60+ caracteres;
- conversa longa: EM_ATENDIMENTO do admin, `messages()->count() === 200`; duas datas de `sent_at` no fuso `app.display_timezone`; OUT PAINEL com 2 autores e ao menos 1 `FORA_DO_PAINEL`; 8 `image/png` e 8 `audio/wav`, 4 com `media_waveform` de 64 itens e 4 sem, todo `media_path` existe em `Message::mediaDisk()`; 8 notas com `created_at` entre a menor e a maior `sent_at`, 1 com `mentions`; citação cujo alvo é do mesmo ticket com 500+ caracteres; existe apagada, editada e reação;
- pelas regras reais: as 2 FAILED dão `['confirm', 'safe']` em `app(ResendTicketMessage::class)->kind($m, $admin)` (canonicalizing); a última OUT PAINEL do admin passa em `can('edit')`, `can('revoke')` e `can('react')`.

Em `test_cobre_cada_cenario`, acrescentar `assertTrue(Contact::query()->where('name', FilaDe150ComConversaLonga::NOME_DA_CONVERSA_LONGA)->exists())`.

- [ ] **Step 2: rodar e ver falhar**

Run: `DB_PORT=5433 php artisan test --filter=AmbienteDeTesteSeederTest`
Expected: FAIL (classe inexistente) — anotar a duração do arquivo antes da mudança.

- [ ] **Step 3: implementar a classe, abrir as constantes da `FilaCheia` e chamar no agregador**

- [ ] **Step 4: rodar e ver passar**

Run: `DB_PORT=5433 php artisan test --filter=AmbienteDeTesteSeederTest`
Expected: PASS; comparar a duração com a do Step 2 e anotar no ledger. Depois `vendor/bin/phpstan analyse --no-progress` (o `database/` está em level max: PHPDoc dos arrays) e `vendor/bin/pint --parallel --test --cache-file=.pint.cache`.

- [ ] **Step 5: commit** `feat: cenário de 150 conversas e conversa de 200 mensagens para medir o navegador`

### Task 2: medição de base (controladora, sem código)

Feita pela sessão controladora com o chrome-devtools, não por implementador. Roteiro e scripts no Apêndice A.

- [ ] **Step 1:** recarregar `dimetal_local` (Apêndice A, preparo), subir Reverb e o servidor local na 8123, entrar como admin.
- [ ] **Step 2:** M1 a M4 no local em CPU 6x, 3 vezes cada (mediana), com o portão de sanidade.
- [ ] **Step 3:** staging (sem o cenário; o seeder recusa): repetir a medida da spec (~32 mensagens: 598 KB, 5,0 s) para validar o método, depois M1 a M3. Production nunca.
- [ ] **Step 4:** registrar em `.superpowers/sdd/2026-12-04-navegador-leve/progress.md`, seção "Medição de base (parte 0)", com o JSON cru.

---

## Parte 1: conversa leve (branch `perf/conversa-leve`)

Ordem: a Task 3 (`MessageView`) vem antes do menu único, que só lê os campos dela.

### Task 3: cálculo da bolha fora do Blade (`MessageView`)

**Files:**
- Create: `app/Services/Inbox/MessageView.php`
- Modify: `app/Policies/MessagePolicy.php` (regras puras), `app/Services/Inbox/TimelineRow.php`, `app/Services/Inbox/TranscriptTimeline.php`
- Modify: `resources/views/livewire/inbox/transcript.blade.php:21,60-105` e os usos listados abaixo; `message-time.blade.php:20-21`; `reactions.blade.php:3`; `media.blade.php:33,49,58,66,96`
- Test: `tests/Feature/Inbox/MessageViewTest.php` (novo), `tests/Feature/Inbox/TranscriptTimelineTest.php`, `tests/Feature/Livewire/InboxTranscriptTest.php`

**Interfaces:**
- Produces (`MessagePolicy`, estáticos, fonte única da policy e da tela):
  - `public static function reactable(Message $message, bool $replies): bool` — `$replies && wa_message_id !== null && revoked_at === null`
  - `public static function editable(User $user, Message $message, bool $replies, CarbonInterface $now): Response` — corpo atual de `edit()`, com `$now` no lugar de `now()`, mantendo `Response::deny(..., self::DEADLINE)`
  - `public static function revocable(User $user, Message $message, bool $replies, CarbonInterface $now): Response` — idem para `revoke()`
  - `private static function owns(User $user, Message $message, bool $replies): bool` — substitui `own()`
  - `react`, `edit`, `revoke` viram uma linha cada, chamando as estáticas com `$this->reply($user, $message)` e `now()`.
- Produces (`final readonly class MessageView`, propriedades **não promovidas**: o PHPMD barra mais de 10 parâmetros):
  - `bool $out, $outside, $sticker, $hasText, $hasMenu, $menuOverMedia, $tail, $canReact, $canEdit, $canRevoke, $canNote`; `array $tick` (`{0: rótulo, 1: símbolo, 2: classe}`); `string $timeMode` (`pill|inline|overlay|audio|card|below`); `string $resend` (`ResendTicketMessage::SAFE|CONFIRM|NONE`)
  - `public function __construct(Message $message, bool $continues, ?User $viewer, bool $replies, bool $readonly, CarbonInterface $now)`
  - Regras: `$on = ! $readonly && $replies`; `hasMenu = $on && revoked_at === null`; `canReact = reactable($message, $on)`; `canEdit`/`canRevoke = $viewer !== null && editable|revocable($viewer, $message, $on, $now)->allowed()`; `canNote = hasMenu && hasText`; `hasText = body !== '' && type fora de location/contact` (não é a condição do `timeMode` inline, que também exclui `view_once`: transcrever a de `:87-95` à parte); `tail = ! $continues && ! outside && ! sticker`; `resend` **não** depende de `$replies` (só `out && ! readonly && viewer && FAILED`, depois `ResendTicketMessage::kind`). `tick`, `sticker`, `timeMode`, `menuOverMedia` transcrevem `transcript.blade.php:64-104` em helpers estáticos privados.
- Produces (`TimelineRow`): último parâmetro `public ?MessageView $view = null` (nulo em `day` e `note`).
- Produces (`TranscriptTimeline`): `build(Collection $messages, Collection $notes, string $tz, CarbonInterface $now, ?User $viewer, bool $readonly = false): array`; `author(Message, ?User)` compara `$viewer?->id`; `private function replies(Collection $messages, ?User $viewer, bool $readonly): bool` — com `readonly`, sem viewer ou sem mensagens devolve false sem Gate nem consulta; senão `$viewer->can('reply', $messages->first()->ticket)` uma vez.
- Blade: `:21` passa `auth()->user(), $readonly`; `:60-105` vira `@php [$message, $v] = [$row->item, $row->view]; @endphp`; `$out/$outside/$sticker/$tail/$hasMenu/$menuOverMedia/$resend/$timeMode` viram `$v->...`; condições de texto (`:162`, `:242`) viram `$v->hasText`; `:245-249` vira `@if ($v->canNote)`; `@can('edit')` (`:166`, `:264`), `@can('react')` (`:234`, `:284`), `@can('revoke')` (`:267`) viram `@if ($v->canEdit|canReact|canRevoke)`. Partials que herdam do escopo passam a ler `$v`: `message-time.blade.php:20-21` (`$v->out`, `$v->tick`), `reactions.blade.php:3` (`$v->sticker`, `$v->out`), `media.blade.php:33` (`$v->sticker`) e `:49`, `:58`, `:66`, `:96` (`$v->timeMode`, sem `?? null`). `bubble-tail` continua recebendo `['out' => $v->out]` explícito. `$v` chega a eles pelo escopo do `@include`, como hoje.
- O HTML de cada bolha sai idêntico: os testes de markup existentes não mudam nesta task.

- [ ] **Step 1: escrever os testes que falham**

Em `InboxTranscriptTest`, `test_permissoes_da_conversa_nao_crescem_com_o_numero_de_mensagens`: contador `Gate::after(function ($u, $ability) use (&$calls) { $calls[] = $ability; })`; render do `Transcript` com 1 mensagem e depois com 6 (cliente, minha de texto, minha de mídia, apagada...); `assertSame(['reply'], $calls6)` e contagens iguais.

`MessageViewTest` (com `Message::factory()->make()` onde não precisar de banco):
- `test_tique_segue_o_status_de_entrega`: FAILED `['Falhou','falhou ao enviar','text-danger']`, READ `['Lida','✓✓','text-read']`, DELIVERED `['Entregue','✓✓','']`, SENT `['Enviada','✓','']`, QUEUED `['Aguardando conexão','⏳','text-warn']`, null `['Enviando','…','']` (conferir os literais em `transcript.blade.php:64-104` antes de fixar).
- `test_texto_tem_hora_inline_e_localizacao_contato_e_visualizacao_unica_ficam_na_base`
- `test_foto_e_video_sem_legenda_tem_hora_sobre_a_midia`
- `test_audio_e_documento_com_arquivo_levam_a_hora_para_dentro`
- `test_figurinha_simples_fica_sem_bolha_com_pilula` e `test_figurinha_volta_para_a_bolha` (citação, apagada, legenda, FAILED, QUEUED, FORA_DO_PAINEL, BOT, sem arquivo)
- `test_cauda_so_na_primeira_bolha_do_grupo`
- `test_setinha_flutua_sobre_midia_citacao_e_cartao`
- `test_menu_e_nota_so_com_resposta_sem_apagada_e_fora_do_historico`
- `test_reenviar_segue_a_regra_do_servico_e_nao_depende_de_responder` (EXPIRED `safe`, UNKNOWN `confirm`, RATE_LIMIT `none`, `readonly` `none`)
- `test_permissoes_iguais_as_da_policy`: matriz (cliente, bot, celular, minha agora, minha há 16 min, há 47 h, há 49 h, minha de mídia, de colega, apagada, sem `wa_message_id`) num só `build(...)`, cada linha com `canReact/canEdit/canRevoke === $me->can(...)` e `hasMenu === ($me->can('reply', $m) && revoked_at === null)`; repetir com ticket ENCERRADO e com canal inativo (tudo false). Datas relativas a `now()`, sem `travel()`.

`TranscriptTimelineTest`: o helper `build()` passa a receber `?User $viewer` (e `bool $readonly = false`), e cada teste que passava um id passa o `User` (`test_autor_da_equipe_e_voce_o_colega_ou_equipe` passa `$me`); `test_linha_de_mensagem_traz_a_apresentacao_e_dia_e_nota_nao`; `test_somente_leitura_nao_consulta_permissao` (`$calls === []`, query log vazio, todos os `can*` false, `resend` `none`).

- [ ] **Step 2: rodar e ver falhar**

Run: `DB_PORT=5433 php artisan test --filter='MessageViewTest|TranscriptTimelineTest|test_permissoes_da_conversa_nao_crescem'`
Expected: FAIL (classe inexistente; Gate chamado por bolha).

- [ ] **Step 3: implementar** `MessagePolicy` (estáticas), `MessageView`, `TimelineRow`, `TranscriptTimeline`, e trocar o Blade e os partials.

- [ ] **Step 4: rodar a área e a rede de regressão**

Run: `DB_PORT=5433 php artisan test --filter='MessageViewTest|TranscriptTimelineTest|MessagePolicyTest|EditRevokeMessageTest|test_permissoes_da_conversa_nao_crescem'`
Run: `DB_PORT=5433 php artisan test tests/Feature/Livewire/InboxTranscriptTest.php tests/Feature/Livewire/InboxMediaTest.php tests/Feature/Livewire/BubbleColorsTest.php tests/Feature/Livewire/TranscriptContextMenuTest.php tests/Feature/History tests/Feature/Inbox/OutboxResendTest.php tests/Feature/Inbox/MessageChangesTest.php tests/Unit/ViewConventionsTest.php`
Run: `vendor/bin/phpmd analyze app/Services/Inbox/MessageView.php,app/Services/Inbox/TranscriptTimeline.php,app/Policies/MessagePolicy.php --format text --ruleset phpmd.xml`
Expected: tudo verde sem mudar asserção de markup; PHPMD limpo (se `ExcessiveClassComplexity` estourar no `MessageView`, mover os `can*` para um helper privado; último recurso `@SuppressWarnings` com motivo na linha, convenção de `Message.php:56`).

- [ ] **Step 5: commit** `refactor: cálculo da bolha e permissões uma vez por conversa, fora do Blade`

### Task 4: abrir com 50 mensagens, "Ver anteriores" e notas que não somem (T10)

**Files:**
- Modify: `app/Services/Inbox/TranscriptQuery.php`, `app/Livewire/Inbox/Transcript.php`, `resources/views/livewire/inbox/messages.blade.php`, `app/Services/Inbox/HistoryTicketView.php:16` (só o comentário), `DESIGN.md` (seção da conversa do Inbox), `docs/superpowers/menores-pendentes.md` (tirar o T10)
- Test: `tests/Feature/Inbox/TranscriptQueryTest.php` (novo), `tests/Feature/Livewire/InboxTranscriptTest.php`, `tests/Feature/Livewire/InboxMotionTest.php`, `tests/Feature/Inbox/TranscriptOrderTest.php`

**Interfaces:**
- Produces: `TranscriptQuery::PAGE = 50` (público, no lugar de `LIMIT`); `for(User $user, int $ticketId, int $limit = self::PAGE): array{messages, notes, hasMore: bool}` — mensagens com `limit($limit + 1)`, `hasMore = count > $limit`, `take($limit)->reverse()->values()` (padrão `HistoryTicketView:34-36`); notas com o filtro de hoje (`created_at >=` a mais antiga carregada) **sem** teto, `orderBy('created_at')->orderBy('id')`; ticket invisível devolve `hasMore => false`.
- Produces: `Transcript::$shown` (`#[Locked] public int $shown = TranscriptQuery::PAGE`) e `public function loadOlder(): void` (`$shown += PAGE`); `render` passa `$this->shown`.
- `messages.blade.php`: antes do `@include`, `@if ($hasMore)` com `<flux:button size="sm" variant="subtle" wire:click="loadOlder" data-testid="load-older">Ver anteriores</flux:button>` centralizado. `transcript.blade.php` não muda (o Histórico e testes o renderizam sem `$hasMore`).
- Rolagem: nenhum JS. O contêiner é `flex-col-reverse` (`inbox.blade.php:347`); a conferência visual da Task 8 prova que a bolha na tela não se move. Plano B só se falhar: `resources/js/load-older.js` com âncora e `scrollDelta(before, after)` testada em `tests/js`.

- [ ] **Step 1: escrever os testes que falham**

`TranscriptQueryTest`:
- `test_traz_as_50_mais_recentes_e_avisa_que_ha_mais` (55 mensagens: 50, primeira é a 6ª, `hasMore` true; com `100`, 55 e false)
- `test_has_more_e_falso_com_exatamente_50` (50 → false; 51 → true)
- `test_nota_nova_nao_some_com_mais_de_200_notas` (1 mensagem, 205 notas depois dela: 205 notas e a última é `ULTIMA`)
- `test_nota_anterior_a_mais_antiga_carregada_so_vem_com_ver_anteriores`

`InboxTranscriptTest`:
- `test_mostra_as_200_ultimas_mensagens_em_ordem` vira `test_mostra_as_50_ultimas_mensagens_em_ordem` (55 mensagens: vê `msg-6;`..`msg-55;`, não vê `msg-5;`)
- `test_digitar_barra_nao_consulta_o_transcript`: o filtro `'limit 200'` vira `'limit '.(TranscriptQuery::PAGE + 1)` (senão vira falso verde)
- `test_ver_anteriores_traz_mais_50_e_some_no_fim` (120 mensagens)
- `test_sem_mais_mensagens_nao_mostra_ver_anteriores`
- `test_evento_mantem_as_mensagens_ja_carregadas` (60, `loadOlder`, mensagem nova, `ticket.updated` do ticket: vê `msg-1;` e `nova;`, `shown === 100`) — Review Focus 4
- `test_shown_e_travado` (`set('shown', 5000)` lança `CannotUpdateLockedPropertyException`)

`InboxMotionTest`: `test_ver_anteriores_nao_anima` (`pulou($t->call('loadOlder'))`).

- [ ] **Step 2: rodar e ver falhar**

Run: `DB_PORT=5433 php artisan test --filter='TranscriptQueryTest|InboxTranscriptTest|InboxMotionTest'`
Expected: FAIL.

- [ ] **Step 3: implementar** `TranscriptQuery`, `Transcript`, o botão; comentário do `HistoryTicketView:16` ("O Inbox abre com 50 e tem 'Ver anteriores'; aqui ficam as últimas 200, com aviso."); linha no `DESIGN.md` ("abre com as 50 mensagens mais recentes; 'Ver anteriores' no topo traz mais 50; as notas acompanham o intervalo carregado"); tirar o T10 de `menores-pendentes.md`.

- [ ] **Step 4: rodar e ver passar**

Run: `DB_PORT=5433 php artisan test --filter='TranscriptQueryTest|InboxTranscriptTest|TranscriptOrderTest|InboxMotionTest|InboxNotesTranscriptTest|NoteMentionTest|NoteHighlightTest|SaveNoteTest|History'`
Expected: PASS. `vendor/bin/phpstan analyse --no-progress` (o shape de `for()` mudou).

- [ ] **Step 5: commit** `perf: conversa abre com 50 mensagens e "Ver anteriores"; notas novas não somem`

### Task 5: menu e barra de reações únicos na conversa

**Files:**
- Modify: `resources/views/livewire/inbox/transcript.blade.php` (depois da Task 3; por âncora: raiz `x-data="conversationContextMenu"`, bolha `x-data="messageEdit"`, `data-message-menu=`, editor `x-show="! editing"`, `x-data="messageMenu"`, `data-testid="quick-react"`)
- Modify: `resources/js/conversation-context-menu.js`, `resources/js/context-menu-helpers.js`, `resources/js/menu-placement.js`, `resources/js/app.js:32`
- Delete: `resources/js/message-menu.js`
- Test: `tests/Feature/Livewire/TranscriptContextMenuTest.php`, `InboxTranscriptTest.php`, `InboxEditRevokeTest.php`, `InboxReactTest.php`, `InboxMotionMarkupTest.php`, `BubbleColorsTest.php`, `InboxMediaTest.php`; `tests/js/conversation-context-menu.test.mjs`, `tests/js/menu-placement.test.mjs`, `tests/js/conversation-menu-state.test.mjs` (novo)

**Interfaces:**
- Consumes: `$v` (`MessageView`) da Task 3: `hasMenu`, `canReact`, `hasText`, `canEdit`, `canRevoke`, `canNote`, `out`.
- Produces (bolha): sem `x-data`. `x-data="messageEdit"` vira `data-bubble` (primeiro atributo, antes de `class`). Com `$v->hasMenu`, depois de `data-message-menu="{id}" tabindex="-1"`: `data-react` (se `canReact`), `data-body="{{ $message->body }}"` (se `hasText`), `data-note` (se `canNote`), `data-edit`, `data-revoke`, `data-out`, `data-sent="d/m H:i"` no fuso de exibição, e com `out` `data-delivered`/`data-read` só se não nulos. O chevron fica `<button type="button" data-testid="message-menu-button" data-menu-button aria-haspopup="menu" aria-expanded="false" aria-label="Ações da mensagem" class="...mesmas classes de :230...">` sem `x-ref`/`x-on`. A carinha vira `flux:button` com `data-testid="quick-react" data-react-button="{id}"` (mesmas classes, `order-first|last`). Texto: `<p @if ($v->canEdit) x-show="editingId !== {id}" @endif ...>`; editor só com `canEdit`, `x-show="editingId === {id}"`, textarea `x-model="editText"`, Cancelar `cancelEdit()`, Salvar `saveEdit()`.
- Produces (raiz, uma vez, dentro de `@if` "alguma bolha tem menu" — `! $readonly`): menu `<div wire:key="message-actions" data-message-actions x-ref="actions" x-cloak x-show="actionsOpen" x-bind:style="actionsStyle" x-bind:class="actionsPlaced ? ... : ..." ...>` com os itens de hoje lendo `target` (`x-show="target.react"` etc.), Apagar com os mesmos `data-confirm`, `data-confirm-label="Apagar para todos"`, `data-confirm-tone="danger"`; barra `<div wire:key="quick-react-bar" data-testid="quick-react-bar" x-ref="bar" x-cloak x-show="barOpen" x-bind:style="barStyle" ...>` com `@foreach (ReactToMessage::EMOJIS)` de `quick-react-emoji` chamando `react('{emoji}')`. A raiz tira `conversation-menu-open.window`, ganha `x-on:click="onClick($event)"` depois do `x-data` (mantendo `class` logo antes do `x-data`); `scroll.window.capture` e `resize.window` chamam `closeAll()`.
- Produces (JS puro): `messageTarget(dataset)` em `context-menu-helpers.js` → `{id: number|null, react, hasText, body, note, edit, revoke, out, sent, delivered, read}`; as flags vêm de atributo sem valor, então flag = `dataset.x !== undefined` (nunca truthiness: o valor é `''`); `hasText = dataset.body !== undefined`; `placeBar({button, barWidth, barHeight, out, viewportWidth}, margin = MARGIN) → {top, left, origin}` em `menu-placement.js` (`top` centralizado na carinha; `left` alinhado à direita na saída, à esquerda na entrada, preso à tela).
- Produces (`conversationContextMenu`): estado `actionsOpen, actionsStyle, actionsPlaced, info, anchor, barOpen, barStyle, target: messageTarget({}), editingId: null, editText: ''`; métodos `onClick(event)`, `toggleActions(bubble)`, `openActions(bubble, point)`, `closeActions()` (**não** limpa `target`: o confirm reclica o Apagar depois), `outsideActions(e)`/`outsideBar(e)` (ignoram clique em `[data-menu-button],[data-react-button]`), `toggleBar(button)`, `closeAll()`, `fresh()` (relê o dataset de `[data-message-menu="{target.id}"]`; sem bolha fecha tudo e devolve false), `react(emoji)`, `reply()`, `revoke()`, `copy()` (`copyText`), `noteFrom()` (`$dispatch('note-from-message', body)`), `startEdit()`, `cancelEdit()`, `saveEdit()` (`$wire.$parent.editMessage(editingId, editText)`). Toda ação começa com `if (!this.fresh()) return;` e depois confere a própria flag no alvo relido, saindo sem chamar o servidor se ela caiu: `react`→`target.react`, `startEdit`/`saveEdit`→`target.edit`, `revoke`→`target.revoke`, `noteFrom`→`target.note`, `copy`→`target.hasText`. `onClick(event)`: `event.target.closest('[data-menu-button]')` → `toggleActions(botão.closest('[data-message-menu]'))`; `closest('[data-react-button]')` → `toggleBar(botão)`, com o alvo de `[data-message-menu="{dataset.reactButton}"]`. `toggleActions`/`closeActions` atualizam `aria-expanded` do chevron em `anchor` (`'true'`/`'false'`). `onContextMenu` e `onKeydown` passam a abrir pelo `openActions`; `escape` fecha os três e devolve o foco.
- O Histórico (`readonly`) não recebe menu, barra, chevron, carinha nem editor; o "Copiar" da seleção segue.

- [ ] **Step 1: escrever os testes que falham**

PHP (`TranscriptContextMenuTest`):
- `test_um_menu_e_uma_barra_para_a_conversa_inteira` (3 mensagens do cliente: 1 `data-message-actions`, 1 `quick-react-bar`, `count(EMOJIS)` `quick-react-emoji`, 0 `x-data="messageMenu"` e `messageEdit`, 3 `data-testid="quick-react"`, 3 `data-menu-button`, nenhum `conversation-menu-open`)
- `test_bolha_leva_os_dados_do_menu` (cliente com `Bom dia`: `data-react`, `data-body="Bom dia"`, `data-sent`; sem `data-edit`, `data-revoke`, `data-out`; foto sem texto sem `data-body`)
- `test_quem_ve_mas_nao_responde_nao_tem_menu_nem_barra` (admin, ticket ENCERRADO: texto desenhado, sem menu/barra/`Adicionar texto às notas`, com `data-selection-menu`)
- `test_historico_nao_tem_menu_nem_barra_da_mensagem` (render com `readonly`) — Review Focus 5
- `test_editor_so_na_bolha_editavel_e_ligado_pelo_navegador`
- `test_cada_mensagem_custa_pouco_html`: `(strlen(html com 21) − strlen(html com 1)) / 20 < TETO`. RED com teto provisório abaixo do tamanho de hoje; depois do GREEN fixar o teto com ~25% de folga sobre o medido e escrever o número no comentário.
- `test_os_dois_menus_fecham_quando_outro_abre_e_no_esc` vira `test_um_componente_fecha_todos_os_menus_no_esc_e_fora`.

Reescritas de markup (ler `data-*` na tag da bolha, helper `bubbleTag(string $html, int $id)` onde fizer falta): `InboxEditRevokeTest` (5 testes de marcação), `InboxReactTest::test_barra_mostra_os_seis_emojis_e_clicar_reage`, `InboxMotionMarkupTest::test_a_barra_de_reacao_abre_do_lado_da_bolha` → `test_a_barra_de_reacao_unica_tem_entrada_e_saida` (+ `test_o_menu_de_acoes_tem_entrada_pelo_placed_e_saida_por_x_transition`), `InboxTranscriptTest` (copiar, nota, dados, `:415` hora na linha de base, âncora `bubbleOf`), helpers `bubble()` de `BubbleColorsTest` e regex de `InboxMediaTest` (`<div x-data="messageEdit" class=` → `<div data-bubble class=`).

JS:
- `conversation-context-menu.test.mjs`: `messageTarget` com todas as flags; sem texto; `messageTarget({}).id === null`.
- `menu-placement.test.mjs`: `placeBar` saída `{top:96, left:224, origin:'right'}` e entrada `{top:96, left:400, origin:'left'}` para `button {top:100,bottom:124,left:400,right:424}`, `barWidth 200`, `barHeight 32`, `viewportWidth 1000`; presa à tela (`left` 792 e 8).
- `conversation-menu-state.test.mjs` (harness como `composer-focus.test.mjs`: `Alpine.data` falso captura a fábrica; `$root.querySelector`, `$wire.$parent`, `$nextTick`, `$dispatch` falsos):
  - `ação com a bolha sumida fecha e não chama o servidor` (`$root.querySelector` devolve null: `revoke()` não chama `$wire.$parent.revoke`, `actionsOpen` false) — Review Focus 1
  - `ação relê a bolha: sem data-edit o editar não liga e sem data-revoke o apagar não chama o servidor` — Review Focus 1
  - `flag sem valor conta como ligada` (`messageTarget({messageMenu: '7', edit: ''}).edit === true`)
  - `fechar o menu mantém o alvo para o confirmar do Apagar` (`closeActions()` e depois `revoke()` chama `$wire.$parent.revoke(id)` com o id) — Review Focus 2

- [ ] **Step 2: rodar e ver falhar**

Run: `node --test tests/js/conversation-context-menu.test.mjs tests/js/menu-placement.test.mjs tests/js/conversation-menu-state.test.mjs`
Run: `DB_PORT=5433 php artisan test --filter='TranscriptContextMenuTest|InboxTranscriptTest|InboxEditRevokeTest|InboxReactTest|InboxMotionMarkupTest|BubbleColorsTest|InboxMediaTest'`
Expected: FAIL.

- [ ] **Step 3: implementar** Blade, JS puro, `conversationContextMenu`; apagar `message-menu.js` e o import; atualizar os comentários que o citam (`context-menu-helpers.js:1`, `conversation-context-menu.js:3,25`, `menu-placement.js:1`).

- [ ] **Step 4: rodar e ver passar**

Run: os dois comandos do Step 2, mais `DB_PORT=5433 php artisan test --filter='BubbleFormattingTest|ViewConventionsTest|AlpineCspSubsetTest|EscapeSoDoAbertoTest|History'`, `node --test tests/js` e `npm run build`. Como a lista de quebras veio de leitura, rodar também `DB_PORT=5433 php artisan test --parallel` inteiro.
Expected: PASS.

- [ ] **Step 5: commit** `perf: um menu e uma barra de reações para a conversa inteira`

### Task 6: compositor à prova de falha, sem Alt+P, respostas rápidas no navegador

**Files:**
- Modify: `resources/views/livewire/inbox/inbox.blade.php` (`:366`, `:465`, `:492-523`, `:532`, `:545`)
- Modify: `resources/js/composer-mode.js`, `app/Livewire/Inbox/Concerns/ComposesMessages.php`, `app/Services/Inbox/QuickReplyLookup.php`, `app/Models/QuickReply.php`, `app/Livewire/Inbox/Inbox.php:99,266`, `app/Livewire/Inbox/Concerns/TakesNotes.php:53`
- Create: `resources/js/quick-reply-search.js`
- Test: `tests/js/quick-reply-search.test.mjs` (novo), `tests/js/composer-quick-replies.test.mjs` (novo); `tests/Feature/Livewire/InboxQuickRepliesButtonTest.php`, `QuickRepliesTest.php`, `InactiveChannelTest.php`, `InboxComposerLayoutTest.php`, `InboxComposerModeTest.php`, `InboxMotionMarkupTest.php` (comentário `:150`); `tests/Feature/Inbox/ClaimOnReplyTest.php` (tem bytes não UTF-8: editar só com `Edit`); `tests/Unit/EscapeSoDoAbertoTest.php`

**Interfaces:**
- Form: `method="dialog"` no `<form data-testid="composer-form">`; `x-on:focusout="closeMention()"` vira `closeLists()`.
- Alt+P: apagar `:366` e " (Alt+P alterna)" de `:545`. `toggle()` fica.
- Servidor: apagar `$showQuickReplies`, `toggleQuickReplies`, `allQuickReplies`, `useQuickReply`, `quickReplies()`, o import `Eloquent\Collection`, `QuickReplyLookup::body/matching`, `QuickReply::scopeMatching` e `SUGGESTIONS`, e `'showQuickReplies'` dos `reset` do `Inbox`. Criar `#[Renderless] public function quickReplyList(): array` (`list<array{id: int, shortcut: string, body: string}>`, `authorizeCompose($this->selected())`, sem o `limit(50)`, em ordem de atalho). `QuickReplyLookup::all` perde o `->limit(50)`. `expandShortcut` e o desvio de `send` ficam.
- `TakesNotes::mentionable` ganha `#[Renderless]` (o primeiro `@` deixa de redesenhar o Inbox), com o `use Livewire\Attributes\Renderless;` que o arquivo ainda não tem.
- JS puro `quick-reply-search.js`: `quickReplyQuery(draft): string|null` (regex `^\/([a-z0-9_-]*)$` sem acento, minúsculas) e `filterQuickReplies(replies, draft): Array` (prefixo literal, ordem recebida, no máximo 6).
- `composerMode`: estado `quickReplies: null, quickMenuOpen, quickItems, quickOpen, quickActive, quickActiveId, quickStatus` (região própria; não dividir com `mentionStatus`); getters `quickList` (`[]` antes da carga), `quickEmpty` (`quickReplies !== null && quickReplies.length === 0`: nada de "Nenhuma resposta" enquanto carrega), `listControls`, `listActiveId`; métodos `loadQuickReplies()` (busca uma vez por compositor), `toggleQuickMenu()`, `closeQuickMenu()`, `onQuickReply(event)` (só `isTrusted` em TEXTAREA; não reabre se `sending`), `refreshQuickList()`, `closeQuickList(event = null)`, `closeLists()` (= `closeMention()` + `closeQuickList()`; **nunca** fecha o popover do botão, senão o `focusout` do form o fecha antes do clique no item), `pickQuickReply(reply)` (troca o campo pelo texto, `save(mode)`, `reanchor`, cursor no fim). A lista do `/` vale nos dois modos, como hoje. Popover: Esc no wrapper → `closeQuickReplies($event)` (mantém o nome, trava do `EscapeSoDoAbertoTest`; vira `consumeEscape(this.quickMenuOpen, event)` + `composer-focus`); `click.outside` → `closeQuickMenu()`; `insertQuickReply(body)` sem `$wire.set`; `onInput` chama `onQuickReply`; `mentionKey` e `enter` tratam a lista do `/` aberta (setas dão a volta; Enter põe no campo, não envia); `toggle`/`submit` chamam `closeLists()`.
- Blade (só subconjunto CSP): popover com `x-show="quickMenuOpen"`, `x-for="reply in quickList"`, `insertQuickReply(reply.body)`, vazio com `x-show="quickEmpty"`, gatilhos com `x-on:click="toggleQuickMenu()"` e `x-bind:aria-expanded="quickMenuOpen.toString()"` (sem `x-show` nos botões); popover com `max-h-80 overflow-y-auto` no lugar do `overflow-hidden` (a lista agora não tem teto; decisão do dono, 04/12); listas flutuantes (decisão do dono, 04/12: hoje a lista do `/` e a do `@` entram no fluxo com `mb-2` e empurram a barra de resposta para cima): o contêiner do campo (`x-data="typingPresence(...)"`) ganha `relative`, e as duas listas ficam `absolute bottom-full inset-x-0 z-20 mb-2 max-h-72 overflow-y-auto shadow-lg`, por cima da conversa, sem mudar a altura do rodapé; `ul#quick-reply-list` `role="listbox"` com `x-show="quickOpen"`, itens com `x-on:mousedown.prevent` e `pickQuickReply(item)`, Esc `x-on:keydown.escape.window.capture="closeQuickList($event)"`; `<p class="sr-only" role="status" aria-live="polite" x-text="quickStatus">`; textarea sem o `input.debounce` com `$wire.$set`, `aria-autocomplete="list"`, `x-bind:aria-controls="listControls"`, `x-bind:aria-activedescendant="listActiveId"`.

- [ ] **Step 1: escrever os testes que falham**

JS:
- `quick-reply-search.test.mjs`: `quickReplyQuery` (`'/pr'→'pr'`, `'/PR'→'pr'`, `'/'→''`, `'/a_b-1'→'a_b-1'`, `'/pr agora'`, `'pr'`, `' /pr'`, `'/pré'`, `'oi /pr'`, `'/pr\n'` → null); `filterQuickReplies` (`[horario, prazo, preco]` com `/pr` → `[prazo, preco]`; `/` com 8 → 6 primeiras; `/a_` não casa `abc`; sem barra → `[]`).
- `composer-quick-replies.test.mjs` (harness de `composer-focus.test.mjs`): `digitar /pr abre a lista com a primeira destacada e busca no servidor uma vez`; `Enter com a lista aberta põe o texto no campo e não envia; o próximo Enter envia` (rascunho gravado); `setas mudam a destacada e dão a volta; fechada, a tecla segue`; `Esc fecha a lista do / e só consome com ela aberta`; `botão abre sem ir ao servidor da segunda vez e insere no cursor`; `falha ao buscar não abre nada e o Enter segue para o servidor`; `lista que chega com o envio em curso não reabre` (Review Focus 3).

PHP:
- `InboxComposerModeTest::test_o_form_do_compositor_nao_navega_sem_o_alpine` (tag do form com `method="dialog"` e `x-on:submit.prevent="uploading === 0 && submit()"`, sem `action=`); `test_rodape_tem_o_seletor_de_modo_com_rascunho_e_atalho` vira `..._sem_atalho` (`assertDontSeeHtml('keydown.alt.p')`, `assertDontSee('Alt+P')`).
- `InboxQuickRepliesButtonTest`: reescrever conforme a interface (`quickReplyList` devolve `id/shortcut/body`, sem outro setor, ordem por atalho, 60 cadastradas → 60; `assertArrayNotHasKey('html', $c->effects)`; markup do popover e da lista do `/`, sem `wire:click="toggleQuickReplies"`, `data-body=`, `useQuickReply`, `$wire.set(`, `$wire.$set('draft'`, `input.debounce`); `test_lista_vazia_orienta_a_cadastrar` sem o call; `test_abrir_e_escolher_nao_envia_mensagem` com `quickReplyList`; apagar `test_trocar_de_ticket_fecha_a_lista_de_respostas_rapidas`.
- `QuickRepliesTest`: `test_a_lista_do_composer_mostra_so_as_do_setor_do_usuario_e_as_de_todos` com `quickReplyList` (`['horario','prazo','preco']`); apagar `test_rascunho_com_espaco_ou_sem_barra_nao_lista_nada`, `test_a_lista_traz_no_maximo_6`, `test_usar_a_resposta_poe_o_texto_no_rascunho_editavel`, `test_nao_usa_resposta_de_outro_setor` (cobertos no JS e no teste de setor); `test_enter_com_o_atalho_completo_troca_pelo_texto_sem_enviar` e `test_enter_nao_expande_atalho_de_outro_setor` ficam.
- `InboxQuickRepliesButtonTest::test_listas_do_compositor_flutuam_sem_empurrar_o_rodape`: as tags de `ul#quick-reply-list` e `ul#mention-list` contêm `absolute bottom-full` e não `mb-2 divide-y` em fluxo; o popover contém `max-h-80 overflow-y-auto`.
- `InactiveChannelTest:88` → `call('quickReplyList')->assertForbidden()` (apagar `$reply` e o import de `QuickReply`); `ClaimOnReplyTest:214` → `call('quickReplyList')->assertOk()`; `InboxComposerLayoutTest:115` → `'toggleQuickMenu()'`.
- `EscapeSoDoAbertoTest`: provider ganha `'lista do barra' => [inbox.blade.php, 'x-on:keydown.escape.window.capture="closeQuickList($event)"']`.
- `TakesNotes::mentionable`: `assertArrayNotHasKey('html', $inbox->call('mentionable')->effects)` no teste de menção existente mais próximo (`NoteMentionTest`).

- [ ] **Step 2: rodar e ver falhar**

Run: `node --test tests/js/quick-reply-search.test.mjs tests/js/composer-quick-replies.test.mjs`
Run: `DB_PORT=5433 php artisan test --filter='InboxQuickRepliesButtonTest|QuickRepliesTest|InactiveChannelTest|ClaimOnReplyTest|InboxComposerLayoutTest|InboxComposerModeTest|EscapeSoDoAbertoTest|NoteMentionTest'`
Expected: FAIL.

- [ ] **Step 3: implementar** form, Alt+P, servidor, módulo puro, `composerMode`, Blade.

- [ ] **Step 4: rodar e ver passar**

Run: os comandos do Step 2, mais `DB_PORT=5433 php artisan test --filter='AlpineCspSubsetTest|ViewConventionsTest|InboxMotionMarkupTest|InboxDraftCleanupTest'`, `node --test tests/js`, `vendor/bin/pint --parallel --test --cache-file=.pint.cache`, `vendor/bin/phpstan analyse --no-progress`.
Expected: PASS.

- [ ] **Step 5: commit** `perf: respostas rápidas filtram no navegador; compositor não recarrega sem JS; sai o Alt+P`

### Task 7: áudio com onda guardada e foto ampliada só aberta

**Files:**
- Modify: `resources/js/audio-player.js` (`:3-4`, `:50`, `:69-82`, `:131-132`, `:191`, `:287`), `resources/views/livewire/inbox/media.blade.php` (`:40`, `:46`), `DESIGN.md` (`:487`, `:490`)
- Test: `tests/js/audio-player.test.mjs`, `tests/Feature/Livewire/InboxMediaTest.php`

**Interfaces:**
- `serverWave` vira `knownWave` (interno). No `init`, a onda de `recallWave(storage(), this.id)` também liga `knownWave = true`: sem `IntersectionObserver`, e `prepare()` só põe `audio.src`.
- `media.blade.php:46`: a `<img>` grande dentro de `<template x-if="open">` (molde do PDF, `:111`). `:41` não muda (literal travado). Continuam 4 `<button`.
- `:64` (vídeo) não muda: o dono quer manter o primeiro quadro (`preload="metadata"`).

- [ ] **Step 1: escrever os testes que falham**

- `audio-player.test.mjs`: `com onda guardada no navegador o player não busca nem decodifica: só põe a URL ao preparar` (getItem devolve a onda de `fluxie-wave2:7`; fetch falso conta buscas; depois do `init`: `wave` e `duration` da memória, 0 observers; depois do `prepare`: 0 buscas, `audio.src === '/m/7'`, `blobUrl === ''`; restaurar `getItem` e `fetch` no `finally`).
- `InboxMediaTest::test_foto_ampliada_so_nasce_com_a_previa_aberta` (regex `<div data-photo-preview[^>]*x-show="open".*?<template x-if="open">\s*<img[^>]*src="URL"[^>]*object-contain`; miniatura segue `loading="lazy"`; literal do `photoPreview` presente).

- [ ] **Step 2: rodar e ver falhar**

Run: `node --test tests/js/audio-player.test.mjs` e `DB_PORT=5433 php artisan test --filter=test_foto_ampliada_so_nasce`
Expected: FAIL.

- [ ] **Step 3: implementar** e atualizar o `DESIGN.md` (onda guardada dispensa o download; foto ampliada só existe aberta, como o PDF).

- [ ] **Step 4: rodar e ver passar**

Run: `node --test tests/js`, `DB_PORT=5433 php artisan test tests/Feature/Livewire/InboxMediaTest.php tests/Unit/EscapeSoDoAbertoTest.php tests/Unit/ViewConventionsTest.php tests/Unit/AlpineCspSubsetTest.php tests/Feature/Livewire/AudioPlayerLayoutTest.php`
Expected: PASS.

- [ ] **Step 5: commit** `perf: áudio com onda guardada não baixa ao aparecer; foto ampliada só carrega ao abrir`

### Task 7b: painel de detalhes só redesenha pelo ticket da tela (dono, 04/12)

Achado da medição: `ContactCard::refresh` e `TicketTags::refresh` renderizam em todo `ticket.updated` de qualquer ticket. Ao trocar
de conversa, a resposta do refresh do cartão antigo chega depois que o morph do inbox já o removeu, e o Livewire morfa a árvore
desligada: 10 "Undefined variable" (open, activeId, query, empty) dos dois `tagPicker` no console. Reproduzido 10/10 com o evento
~300 ms depois do clique; com a Fila cheia, cada atualização de qualquer ticket redesenha o painel inteiro.

**Files:**
- Modify: `app/Livewire/Inbox/TicketTags.php` (`refresh`, `:39-42`), `app/Livewire/Contacts/ContactCard.php` (`refresh`, `:219-227`), `DESIGN.md` se descrever o refresh do painel
- Test: `tests/Feature/Livewire/TicketTagsTest.php`, o teste do `ContactCard` que já cobre o refresh (achar pelo `codegraph_explore` de `ContactCard refresh`)

**Interfaces:**
- Molde: `App\Livewire\Inbox\Transcript` já filtra o `ticket.updated` pelo `ticket_id` (`InboxTranscriptTest:374-375`); seguir o mesmo formato de payload (`array $payload = []`, como `ContactCard::contactUpdated`).
- `TicketTags`: `ticket.updated` com `ticket_id` diferente de `$this->ticketId` faz `skipRender()`; `realtime-reconnected` (sem payload) continua relendo sempre.
- `ContactCard`: `ticket.updated` só renderiza se o ticket do payload for deste contato (uma consulta `whereKey(...)->where('contact_id', $this->contactId)->exists()`); mantém o `skipRender` de hoje com `editing` ou fora do compacto; `realtime-reconnected` continua relendo (menos com o formulário aberto, como hoje).

- [ ] **Step 1: escrever os testes que falham**
- `TicketTagsTest::test_atualizacao_de_outro_ticket_nao_redesenha` (dispatch com `ticket_id` de outro ticket: `effects` sem `html`) e `test_atualizacao_do_proprio_ticket_redesenha` (com o próprio: etiqueta aplicada por fora aparece).
- No teste do `ContactCard`: `ticket.updated` de ticket de outro contato não redesenha (`effects` sem `html`); de ticket do próprio contato redesenha (atendimento novo aparece na lista).
- [ ] **Step 2: rodar e ver falhar** (`DB_PORT=5433 php artisan test --filter=...`). Expected: FAIL nos de "não redesenha".
- [ ] **Step 3: implementar.**
- [ ] **Step 4: rodar e ver passar**: os novos, `TicketTagsTest`, os testes do `ContactCard`, `RealtimeRefreshTest`, `TicketDetailsBlocksTest`; phpmd nos 2 arquivos, phpstan, pint.
- [ ] **Step 5: commit** `fix: cartão do contato e etiquetas da conversa só redesenham pelo próprio ticket`

### Task 8: medir de novo, conferir na tela e fechar a parte 1 (controladora)

- [ ] **Step 1:** repetir M1 a M4 (Apêndice A) no local e no staging (depois do deploy da rc pelo botão, com o dono) e registrar ao lado da base. Meta: abrir a conversa de 200 mensagens em CPU 6x sem tarefa acima de 500 ms.
- [ ] **Step 2:** `conferente-visual` (sonnet, medium) em 720p, 1080p e 2K, local: menu pelo chevron, botão direito e tecla Menu; trocar de bolha com o menu aberto; Apagar com confirmação; editar e chegar mensagem durante a edição; barra de reação em bolha de entrada e de saída; "Ver anteriores" sem a bolha da tela se mover (bottom de uma bolha que não é a primeira carregada, diferença de até 1 px); lista do `/`, lista do `@` e quadro do botão de respostas rápidas flutuando sem mudar a altura do rodapé (com 60+ respostas o quadro rola por dentro e não sai da tela); foto (Esc, fora, X), áudio do painel aberto duas vezes (sem `/midia` antes do play na segunda); Histórico; console e CSP limpos, inclusive trocando de conversa com `ticket.updated` chegando ~300 ms depois do clique (Task 7b). Medição e conferência com a pilha local completa (Reverb, worker da fila, scheduler e Redis, como no staging; autorização do dono em 04/12; WAHA não, o seed basta), para a fila não ser síncrona como no `php -S` simples.
- [ ] **Step 3:** portão 6 (`revisor-final`, opus, medium) e portão 7 (pint, phpstan, phpmd, `node --test tests/js`, `npm run build`, suíte com Redis).

---

## Partes 2 a 4 (esboço; refinar depois da medição da parte 1)

Cada parte num branch novo a partir da `main`, depois do merge da anterior.

**Parte 2, tempo real (`perf/tempo-real-leve`):** `TicketTags` e `ContactCard` com `skipRender()` para evento de outro ticket ou contato (`contact_id` no payload de `ticket.updated` se o compacto precisar); `ContactCard` não compacto deixa de ouvir `ticket.updated` (`getListeners()`); `History\Index` só redesenha com o ticket na página ou aberto; `contact.updated` na Fila, Histórico e Contatos só com o contato na tela; `Banner` e `QueueItem` recalculam o número e dão `skipRender()` quando não mudou; `tick()` de `ticket-presence.js` só incrementa `version` com mudança ou vencimento (T4); sai o `ticketViewers` do `queue-card` (T7); Equipe lê quem vê pelo canal `team` em vez de um canal por conversa, sem varrer o DOM e com debounce (T8); um relógio compartilhado para `relativeTime`. Tirar T4, T7, T8 e o `contact.updated` de `menores-pendentes.md` nos commits que os corrigem.

**Parte 3, Fila separada (`perf/fila-separada`):** componente Livewire da Fila (cabeçalho, abas, busca, etiqueta, ordem, lista, contagens; card de encerrado passa a usar o `queue-card`), com `#[Url]` de `tab`, `tagId`, `search` e a ordem; `TicketQueueQuery::snapshot` dividido (Fila: listas, contagens, etiquetas, `showSector`; Inbox: `clientPresence` do ticket aberto e `showChannel`); card selecionado destacado sem redesenhar a lista; `content-visibility: auto` com `contain-intrinsic-size` nos cards; `inbox.blade.php` em `@include` (cabeçalho da conversa, Transferir, Encerrar, compositor, resumo; conferir de novo o `method="dialog"` fora de `<dialog>`). Meta: ação do compositor com 150 cards não devolve o HTML da Fila.

**Parte 4, limpezas (`chore/limpezas-navegador`):** `wire:poll.5s` do cartão do canal só fora de `WORKING`; sino sem `relativeTime` (texto do servidor); `app.css:6-7` fora e `@source not` das stubs do `flux:card`; sai `WhatsappWarning` (classe, view, teste) e fica a faixa do topo; Relatórios com `x-panel`; ficha do contato em compacto/completo e a regra de link dos anteriores em `ContactCardData`.

---

## Apêndice A: roteiro de medição

**Preparo local** (logo antes de cada rodada: a janela de 15 min e o SLA andam com o relógio):
`APP_ENV=local DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 DB_DATABASE=dimetal_local DB_USERNAME=fluxie DB_PASSWORD=secret DB_URL= php artisan migrate:fresh --seed --seeder=AmbienteDeTesteSeeder --force`; Reverb `php artisan reverb:start --host=127.0.0.1 --port=8080`; servidor de dentro de `public/` (memória `ambiente-de-teste-seed`), aberto por `http://localhost:8123`.

**chrome-devtools:** `new_page`; um `emulate` com `{cpuThrottlingRate: 6, viewport: '1920x1080x1'}`; INSTALAR como `initScript` em **todo** `navigate_page`.

**Medidas** (3 vezes, mediana): M1 Fila parada; M2 abrir `Cliente da Conversa Longa` (abrir outro card entre as repetições); M3 abrir Transferir; M4 abrir `Cliente com Mídias`. Portão de sanidade: `cards` igual a `Ticket::open()->count()`, `canais > 0` com o Reverb ligado, ao menos 1 POST depois do clique.

**INSTALAR:**
```js
(() => {
  const M = window.__medir = { t0: 0, morphs: [], long: [], loaf: [], post: [], auth: 0, iv: new Set(), ivCriados: 0 };
  const si = window.setInterval, ci = window.clearInterval;
  window.setInterval = function (...a) { const id = si.apply(this, a); M.iv.add(id); M.ivCriados++; return id; };
  window.clearInterval = function (id) { M.iv.delete(id); return ci.call(this, id); };
  new PerformanceObserver(l => l.getEntries().forEach(e => M.long.push({ s: e.startTime, d: e.duration }))).observe({ type: 'longtask', buffered: true });
  try { new PerformanceObserver(l => l.getEntries().forEach(e => M.loaf.push({ s: e.startTime, d: e.duration, b: e.blockingDuration }))).observe({ type: 'long-animation-frame', buffered: true }); } catch (e) {}
  new PerformanceObserver(l => l.getEntries().forEach(e => {
    if (e.name.includes('/broadcasting/auth')) M.auth++;
    if (e.initiatorType === 'fetch' && /\/livewire[^/]*\/update/.test(e.name)) M.post.push({ s: e.startTime, kbRede: +(e.encodedBodySize / 1024).toFixed(1), kbHtml: +(e.decodedBodySize / 1024).toFixed(1), ms: Math.round(e.responseEnd - e.startTime) });
  })).observe({ type: 'resource', buffered: true });
  addEventListener('pointerdown', e => { M.t0 = e.timeStamp; }, true);
  document.addEventListener('livewire:init', () => window.Livewire.hook('morphed', ({ component }) => {
    const r = { n: component.name, t: performance.now() };
    M.morphs.push(r);
    requestAnimationFrame(() => setTimeout(() => { r.pintado = performance.now(); }));
  }));
})();
```

**COLETA** (`evaluate_script`):
```js
async () => {
  await new Promise(r => setTimeout(r, 3000));
  const M = window.__medir, q = s => document.querySelectorAll(s).length;
  const lt = M.long.filter(x => x.s >= M.t0), lf = M.loaf.filter(x => x.s >= M.t0);
  const ch = Object.keys(window.Echo?.connector?.channels ?? {});
  const tr = document.querySelector('[wire\\:name="inbox.transcript"]');
  const ms = M.morphs.filter(m => m.t >= M.t0).map(m => ({ n: m.n, ms: Math.round((m.pintado ?? m.t) - M.t0) }));
  const alvo = ms.find(m => m.n === 'inbox');
  return {
    url: location.pathname + location.search,
    cards: [...document.querySelectorAll('[wire\\:key^="ticket-"]')].filter(e => /^ticket-\d+$/.test(e.getAttribute('wire:key'))).length,
    bolhasComMenu: q('[data-message-menu]'),
    elementos: q('*'), elementosConversa: tr ? tr.querySelectorAll('*').length : null,
    xData: q('[x-data]'), componentesLivewire: q('[wire\\:id]'),
    posts: M.post.filter(p => p.s >= M.t0), morphs: ms,
    cliqueAteFimDoMorphMs: M.t0 && alvo ? alvo.ms : null,
    maiorTarefaLongaMs: Math.round(Math.max(0, ...lt.map(x => x.d))), tarefasAcima500: lt.filter(x => x.d > 500).length,
    somaTarefasLongasMs: Math.round(lt.reduce((a, x) => a + x.d, 0)),
    maiorBloqueioLoafMs: Math.round(Math.max(0, ...lf.map(x => x.b))),
    canais: ch.length, canaisPresenca: ch.filter(c => c.startsWith('presence-')).length, authsBroadcastDesdeOCarregamento: M.auth,
    intervalosAtivos: M.iv.size, intervalosCriados: M.ivCriados,
    heapMBIndicativo: performance.memory ? +(performance.memory.usedJSHeapSize / 1048576).toFixed(1) : null,
  };
}
```

O que vale de cada lugar: local dá tamanhos, contagens e tarefas longas com a carga cheia (~200 cards: 150 do cenário mais os outros); staging dá os tempos clique→fim do morph. Cada linha registra o número de cards e de mensagens.
