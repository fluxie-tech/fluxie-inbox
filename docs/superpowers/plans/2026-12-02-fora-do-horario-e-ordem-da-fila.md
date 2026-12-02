# Aviso fora do horário, ordem da Fila e ajustes — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Aviso fora do horário em conversa aberta (uma vez por período fechado), Fila com ordem "Mais urgente"/"Mais recente" por pessoa, tipo do feriado à mão, seletores sem opção-instrução, menor do Google, remoção de `tickets.close_outcome` e silenciar o alarme do SLA estourado por ticket.

**Architecture:** Cada parte estende o dono atual da regra: `AfterHoursReply` (aviso), `TicketQueueQuery::open` + coluna `users.queue_sort` no molde de `queue_density` (ordem), `Livewire\Settings\Holidays` (feriado), `GoogleBatch::parse` (Google), migração contract (coluna). Sem serviço novo.

**Tech Stack:** Laravel 13, Livewire 4.4, Flux 2 free, PostgreSQL 18, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-02-fora-do-horario-e-ordem-da-fila-design.md`

## Global Constraints

- Testes locais: Postgres de teste na porta **5433** (`DB_PORT=5433`); o portão 7 roda a suíte com Redis (sem `travel()` para TTL).
- Migração destrutiva só com `// contract: <motivo>` na linha do `dropColumn` ou na anterior (`.github/scripts/migration-guard.mjs`).
- Botões: `docs/ui-botoes.md` (sm 32 px padrão; ícone quadrado subtle com `aria-label` e dica). Sem atalho de teclado.
- DESIGN.md atualizado no mesmo commit quando a mudança altera o que ele descreve.
- Commits em português com prefixo (`feat:`, `fix:`, `chore:`), terminando com `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Livewire: ao mudar método/propriedade pública, buscar também em `resources/views` (`wire:click`, `wire:model`).

## Review Focus

1. Aviso: sexta 22h avisado → sábado 07h (mesmo fechamento) nada; sábado 13h (sábado abre 8h–12h) avisa de novo. → Task 5.
2. Aviso: atendente respondeu **pelo celular** (`FORA_DO_PAINEL`) às 18h03 e o cliente escreve às 18h05 → nada. → Task 5.
3. Aviso: duas mensagens seguidas do cliente num ticket `EM_ATENDIMENTO` à noite → um aviso só (trava do ticket). → Task 5.
4. Fila: valor forjado em `setQueueSort('qualquer')` não grava nada e a ordem salva continua. → Task 6.
5. Feriado: `setKind` forjado por não-admin ou com tipo inválido é recusado e nada muda. → Task 4.

---

### Task 1: Texto de instrução dos seletores não escolhível

**Files:**
- Modify: `resources/views/livewire/inbox/inbox.blade.php` (select do Encerrar ~linha 286; select do Transferir ~linha 244)
- Modify: `resources/views/livewire/inbox/new-conversation.blade.php` (~linhas 46 e 54)
- Test: `tests/Feature/Livewire/SelectPlaceholdersTest.php` (novo)

**Interfaces:** nenhuma nova.

- [ ] **Step 1: Teste que falha.** Renderizar o Inbox com o painel Encerrar aberto e a janela Nova conversa (use o mesmo caminho dos testes existentes que abrem esses painéis) e afirmar, para "Motivo do encerramento", "Escolha o canal" e "Escolha o setor" (Nova conversa e Transferir quando o setor atual recebe tickets), que a `<option>` com esse texto tem `disabled` (`assertMatchesRegularExpression('/<option[^>]*disabled[^>]*>\s*Motivo do encerramento/', $html)`), e que no Transferir com setor atual que não recebe (`$currentOutside`) o texto "Escolha o setor" não aparece. Afirmar também que "Todos os setores" (respostas rápidas) e "Ninguém: vai para a fila do setor" continuam opções escolhíveis (sem `disabled`).
- [ ] **Step 2:** `DB_PORT=5433 php artisan test --filter=SelectPlaceholdersTest` → FAIL (opção sem `disabled`).
- [ ] **Step 3:** Trocar a `flux:select.option value=""` de instrução pelo atributo `placeholder="..."` do `flux:select` nos 4 pontos; no Transferir, `:placeholder="$currentOutside ? null : 'Escolha o setor'"` mantendo a opção "{setor} (atual)" do outro ramo.
- [ ] **Step 4:** Rodar o teste → PASS; rodar `tests/Feature/Inbox` e `tests/Feature/Livewire` inteiros (validação de obrigatório segue igual).
- [ ] **Step 5:** Commit `fix: texto de instrução dos seletores do Encerrar, Transferir e Nova conversa não é mais opção`.

### Task 2: Remover `tickets.close_outcome`

**Files:**
- Create: `database/migrations/2026_12_02_000003_drop_close_outcome_from_tickets.php`
- Modify: `tests/Feature/Models/CloseReasonsMigrationTest.php`
- Test: `tests/Feature/Models/DropCloseOutcomeMigrationTest.php` (novo)

**Interfaces:** nenhuma.

- [ ] **Step 1: Teste que falha** (`DropCloseOutcomeMigrationTest`), com `migrate:rollback --path` da migração nova para ter a coluna de volta:
  - `test_copia_o_motivo_antigo_antes_de_apagar`: ticket com `close_reason_id` nulo e `close_outcome = 'resolvido'` → depois de `migrate --path` da nova, `close_reason_id` = id do motivo de nome "Resolvido" e `Schema::hasColumn('tickets','close_outcome')` falso.
  - `test_evento_closed_com_outcome_ganha_o_close_reason_id`: evento `closed` com payload `['outcome' => 'resolvido']` → payload passa a ter `close_reason_id` e mantém `outcome`.
  - `test_motivo_antigo_renomeado_fica_sem_motivo`: renomear "Resolvido" para "Feito" antes → ticket continua com `close_reason_id` nulo.
  - `test_rollback_recria_a_coluna_vazia`: rollback → coluna existe e é nullable.
- [ ] **Step 2:** rodar → FAIL (migração não existe).
- [ ] **Step 3:** Migração: `up()` refaz a cópia exatamente como `2026_11_26_000001_create_close_reasons` (mapa slug→nome dela; motivo achado por `lower(name)`; eventos em PHP com `chunkById`, sem model), depois `dropColumn('close_outcome')` com `// contract: coluna morta desde a v0.2.0, substituída por close_reason_id`. `down()`: `string('close_outcome', 20)->nullable()`.
- [ ] **Step 4:** Ajustar `test_a_migracao_liga_os_tickets_e_os_eventos_antigos_ao_motivo`: antes de rodar a migração antiga, recriar a coluna (`Schema::table` nullable) se não existir, e removê-la no fim. Rodar os dois arquivos → PASS.
- [ ] **Step 5:** `node .github/scripts/migration-guard.mjs database/migrations/2026_12_02_000003_drop_close_outcome_from_tickets.php` → sem reprovação. Commit `chore: remove a coluna tickets.close_outcome (refaz a cópia do motivo antes)`.

### Task 3: Google — item com erro permanente não volta a toda passada

**Files:**
- Modify: `app/Services/Google/GoogleBatch.php`
- Modify: `docs/superpowers/menores-pendentes.md` (seção "trazer o cadastro do Google")
- Test: `tests/Feature/Google/PullFromGoogleJobTest.php`, `tests/Unit/GoogleBatchTest.php` (novo, se não houver teste de unidade do parse)

**Interfaces:** `GoogleBatch::parse(mixed $responses): array<string, ?GooglePerson>` — mesma assinatura; muda só quem vira `null`.

- [ ] **Step 1: Testes que falham** (`GoogleBatchTest`):
  - `test_erro_permanente_vira_null`: para cada `status.code` em `[3, 5, 6, 7, 9, 11, 12, 15, 16]` → `['people/c1' => null]`.
  - `test_erro_passageiro_fica_fora`: para cada `[1, 2, 4, 8, 10, 13, 14]` → `[]`.
  - `test_http_status_obsoleto`: `httpStatusCode` 404 e 400/403 → `null`; 429, 500, 503 → fora.
  - `test_pessoa_sem_resource_name_vira_null`.
  - Em `PullFromGoogleJobTest`, renomear `test_404_marca_e_item_com_erro_nao_marca` para `test_404_e_erro_permanente_marcam_e_erro_passageiro_nao` e acrescentar um item `code 7` que passa a ser marcado (o `code 13` continua sem marca).
- [ ] **Step 2:** rodar → FAIL.
- [ ] **Step 3:** Em `GoogleBatch`: constante `TRANSIENT = [1, 2, 4, 8, 10, 13, 14]`; código fora dela e diferente de 0 → `null`; `code()` mapeia `httpStatusCode` 200→0, 404→5, 429 e ≥500→13, outro 4xx→3. `GooglePeopleException` no `fromApi` → `null`. Atualizar o docblock da classe.
- [ ] **Step 4:** rodar `tests/Unit/GoogleBatchTest.php` e `tests/Feature/Google` → PASS.
- [ ] **Step 5:** Em `menores-pendentes.md`, tirar os dois itens do Google e deixar "Nenhum pendente." com uma linha: `ContactToPerson::names` fechado sem código (dono, 02/12: só o nome, sem sobrenome); `PullFromGoogleJob` corrigido neste branch. Commit `fix: contato com erro permanente no Google não volta a toda passada`.

### Task 4: Tipo do feriado no cadastro à mão e trocável

**Files:**
- Modify: `app/Enums/HolidayKind.php` (rótulo de `MANUAL`)
- Modify: `app/Livewire/Settings/Holidays.php`
- Modify: `resources/views/livewire/settings/holidays.blade.php`
- Modify: `DESIGN.md` (se descreve a tela de feriados ou o rótulo)
- Test: `tests/Feature/Livewire/HolidaysTest.php`

**Interfaces:**
- Produces: `Holidays::$holidayKind` (string, padrão `'manual'`); `Holidays::setKind(int $id, string $kind): void`.

- [ ] **Step 1: Testes que falham** em `HolidaysTest`:
  - `test_cadastro_a_mao_grava_o_tipo_escolhido`: `holidayKind = 'municipal'` → `kind` municipal, `closes` true.
  - `test_facultativo_a_mao_entra_sem_fechar`: `'facultativo'` → `closes` false.
  - `test_tipo_padrao_e_da_empresa`: sem mexer no tipo → `kind` manual; a tela mostra "Da empresa".
  - `test_tipo_invalido_e_recusado`: `'feriadao'` → erro em `holidayKind`, nada gravado.
  - `test_trocar_o_tipo_nao_mexe_no_fecha`: feriado `closes` false, `setKind($id, 'nacional')` → kind nacional, `closes` continua false.
  - `test_set_kind_e_admin_somente_e_recusa_tipo_invalido` (Review Focus 5): supervisor forjando `setKind` → 403 e kind igual; admin com `'xyz'` → nada muda.
- [ ] **Step 2:** rodar → FAIL.
- [ ] **Step 3:** `HolidayKind::MANUAL` → rótulo `'Da empresa'`. `addHoliday`: validar `holidayKind` com `Rule::enum(HolidayKind::class)` (mensagem "Escolha o tipo do feriado."), gravar `kind` escolhido e `closes = kind !== FACULTATIVO`, resetar `holidayKind` para `'manual'`. `setKind`: `authorize('admin')`, `HolidayKind::tryFrom` nulo → retorna sem gravar; atualiza só `kind`. Blade: `flux:select size="sm"` "Tipo" no formulário (opções na ordem Nacional, Estadual, Municipal, Facultativo, Da empresa) e um seletor por linha no lugar do selo, com `aria-label` "Tipo do feriado {nome} em {data}"; medir no navegador a linha campo+botão (32 px, `docs/ui-botoes.md`).
- [ ] **Step 4:** rodar `HolidaysTest` e `tests/Feature/Holidays` → PASS (ajustar asserção que espere "Cadastrado à mão" na tela, se houver).
- [ ] **Step 5:** Commit `feat: tipo do feriado no cadastro à mão e trocável na lista`.

### Task 5: Aviso fora do horário em conversa aberta

**Files:**
- Modify: `app/Services/Inbox/AfterHoursReply.php`
- Modify: `resources/views/livewire/settings/business-hours-page.blade.php` (texto de ajuda, linha 4)
- Test: `tests/Feature/Inbox/AfterHoursReplyTest.php`

**Interfaces:**
- Consumes: `BusinessHours::businessSecondsBetween(CarbonInterface $from, CarbonInterface $to): int`.
- Produces: nada público novo; `__invoke(Message $incoming, ?CarbonInterface $freshAt = null): ?Message` igual.

Regras (spec, seção 1), todas avaliadas com `$at = $incoming->sent_at`:
- `applies`: tira a exigência de canal sem workflow; o resto igual.
- `eligible(Ticket $ticket, CarbonInterface $at)`, dentro da transação com `lockForUpdate` (como hoje): não encerrado; **não `PENDENTE`**; sem `after_hours_reply` no mesmo fechamento; sem mensagem do fluxo no mesmo fechamento; sem resposta humana nos últimos 5 min. Sai a exigência de `first_human_reply_at === null`.
- "Mesmo fechamento" de um instante `$x`: `$x !== null && businessSecondsBetween($x, $at) === 0`.
- Último aviso: `created_at` do último `TicketEvent` `after_hours_reply` do ticket.
- Mensagem do fluxo: última `Message` do ticket com `direction OUT`, `origin BOT`, `auto_reply = false` (`sent_at`). O aviso e as mensagens do encerramento automático são `auto_reply = true` e não contam aqui.
- Resposta humana recente: existe `Message` do ticket com `direction OUT`, `origin` em `PAINEL`/`FORA_DO_PAINEL`, `sent_at >= $at - 300 s`. Constante `HUMAN_QUIET_SECONDS = 300`.

- [ ] **Step 1: Testes que falham** (no setUp atual: sexta 30/10/2026 22h, seg–sex 8–12/13–18, sáb 8–12; o canal do setUp é sem workflow; para "com automação", `Workflow::factory()` no canal). Criar o ticket aberto com `Ticket::factory()` para o contato `self::PEER`:
  - `test_conversa_em_atendimento_recebe_o_aviso_fora_do_horario`: `EM_ATENDIMENTO`, `first_human_reply_at` ontem, canal com workflow → 1 mensagem BOT.
  - `test_conversa_aguardando_de_canal_com_automacao_recebe_o_aviso`.
  - `test_ticket_na_automacao_nao_recebe_o_aviso`: `PENDENTE` → 0.
  - `test_mesmo_fechamento_nao_repete`: aviso às 22h; `at('2026-10-31 07:00')` nova mensagem → total 1.
  - `test_proximo_fechamento_avisa_de_novo` (Review Focus 1): aviso sexta 22h; `at('2026-10-31 13:00')` (sábado fechou às 12h) → total 2.
  - `test_resposta_humana_ha_menos_de_5_min_segura_o_aviso`: mensagem OUT `PAINEL` com `sent_at` 3 min antes → 0.
  - `test_resposta_pelo_celular_ha_menos_de_5_min_segura_o_aviso` (Review Focus 2): `FORA_DO_PAINEL` 2 min antes → 0.
  - `test_resposta_humana_ha_mais_de_5_min_nao_segura`: `PAINEL` 6 min antes → 1. (Substitui `test_ticket_que_um_humano_ja_respondeu_nao_recebe_resposta_automatica`, que contradiz a regra nova: apagar.)
  - `test_fluxo_que_ja_falou_neste_fechamento_segura_o_aviso`: mensagem OUT `BOT` `auto_reply` false às 21h50, ticket `AGUARDANDO` → 0.
  - `test_fluxo_que_falou_no_expediente_nao_segura`: mesma mensagem com `sent_at` sexta 17h → 1.
  - `test_aviso_do_encerramento_automatico_nao_conta_como_avisado`: OUT `BOT` `auto_reply` true às 21h → 1.
  - `test_duas_mensagens_seguidas_em_atendimento_geram_um_aviso` (Review Focus 3).
- [ ] **Step 2:** `DB_PORT=5433 php artisan test --filter=AfterHoursReplyTest` → FAIL nos novos.
- [ ] **Step 3:** Implementar as regras acima em `AfterHoursReply` (métodos privados pequenos; se o PHPMD reclamar de tamanho, mover as três perguntas de histórico para uma classe `App\Services\Inbox\AfterHoursHistory` com `warnedThisClosure`, `flowSpokeThisClosure`, `humanRepliedWithin`). Atualizar o docblock da classe.
- [ ] **Step 4:** Texto de ajuda da Configuração > Horário: "Enviada uma vez a cada período fechado, quando o cliente escreve fora do horário, também em conversa já em atendimento. Não é enviada se alguém da equipe respondeu nos últimos 5 minutos ou se a automação já avisou." Ajustar teste da página que confira o texto antigo (`BusinessHoursPageTest`), se houver.
- [ ] **Step 5:** rodar `AfterHoursReplyTest`, `tests/Feature/Livewire/BusinessHoursPageTest.php`, `tests/Feature/Bot` e `tests/Feature/AutoClose` → PASS. Commit `feat: aviso fora do horário também em conversa aberta, uma vez por período fechado`.

### Task 6: Ordem da Fila "Mais urgente" / "Mais recente"

**Files:**
- Create: `app/Enums/QueueSort.php`
- Create: `database/migrations/2026_12_02_000004_add_queue_sort_to_users.php`
- Modify: `app/Models/User.php` (cast, `$attributes`, `@property`)
- Modify: `app/Services/Inbox/TicketQueueQuery.php` (`snapshot`/`open` recebem a ordem)
- Modify: `app/Livewire/Inbox/Inbox.php` (método novo, passa a ordem e o rótulo à view)
- Modify: `resources/views/livewire/inbox/inbox.blade.php` (botão no cabeçalho da Fila)
- Modify: `DESIGN.md` (ordem da Fila e o botão)
- Test: `tests/Feature/Inbox/QueueOrderTest.php`

**Interfaces:**
- Produces: `enum QueueSort: string { case URGENTE = 'urgente'; case RECENTE = 'recente'; public function label(): string }` ("Mais urgente", "Mais recente"); `User::$queue_sort` (cast `QueueSort`, padrão `urgente`); `TicketQueueQuery::snapshot(User $user, string $tab, ?int $tagId, string $search, ?Ticket $ticket, QueueSort $sort)`; `Inbox::setQueueSort(string $sort): void`.

Ordens (spec, seção 2), dentro de cada seção (a separação por `status` em `snapshot` não muda):
- URGENTE: `waiting_since is null` (falsos primeiro), `waiting_since` asc, `coalesce(last_inbound_at, opened_at)` desc, `id` asc.
- RECENTE: `coalesce(last_inbound_at, opened_at)` desc, `id` desc.

- [ ] **Step 1: Testes que falham** (`QueueOrderTest`; atualizar o docblock da classe):
  - Reescrever `test_fila_ordena_pela_espera_mais_antiga_com_coalesce` como `test_mais_urgente_poe_quem_espera_antes_e_depois_o_mais_recente_do_cliente`: os mesmos 3 tickets → `['Ordem Waiting Recente', 'Ordem Inbound Medio', 'Ordem Opened Antigo']`.
  - `test_mais_urgente_respondido_ha_dias_vai_para_baixo`: `EM_ATENDIMENTO` "Carla" (`waiting_since` nulo, `last_inbound_at` há 4 dias) e "Ana" (`waiting_since` há 2 h) → Ana antes de Carla.
  - `test_mais_recente_segue_a_ultima_mensagem_do_cliente`: Bruno (inbound 1 min), Ana (inbound 2 h, waiting 2 h), Davi (inbound ontem, waiting nulo), Carla (inbound 4 dias) com o usuário em `RECENTE` → Bruno, Ana, Davi, Carla.
  - `test_set_queue_sort_grava_na_conta_e_reordena`: chamar `setQueueSort('recente')` → `queue_sort` recente e a ordem muda na mesma tela.
  - `test_set_queue_sort_ignora_valor_forjado` (Review Focus 4): `setQueueSort('qualquer')` → continua o valor salvo, sem erro.
  - `test_usuario_novo_comeca_em_mais_urgente`.
  - `test_aba_encerrados_nao_muda_com_a_ordem`: com `RECENTE`, Encerrados segue `closed_at` desc.
- [ ] **Step 2:** rodar `QueueOrderTest` → FAIL.
- [ ] **Step 3:** Enum + migração aditiva (`string('queue_sort', 20)->default('urgente')`, no molde de `2026_11_30_000001_add_queue_density_to_users`) + `User` (cast e `$attributes`, como `queue_density`).
- [ ] **Step 4:** `TicketQueueQuery::open` com as duas ordens (trocar o comentário da ordem); `Inbox::render` passa `$user->queue_sort`; `setQueueSort` grava com `forceFill(...)->save()` só se `QueueSort::tryFrom` não for nulo. Botão no cabeçalho da Fila: `flux:button size="sm" variant="subtle"` com ícone `arrows-up-down`, texto do modo atual, `aria-label` "Ordem da fila: {rótulo}" e dica "Trocar para {o outro}", `wire:click="setQueueSort('{o outro}')"`. Sem atalho. Buscar em `resources/views` outros usos de `snapshot(`/props da Fila.
- [ ] **Step 5:** rodar `tests/Feature/Inbox` inteiro (inclui `QueueBotSectionTest`, `QueueSummaryTest`, `QueueSearchTest`) → PASS. Atualizar DESIGN.md (ordem da Fila e o botão). Commit `feat: ordem da Fila trocável (Mais urgente e Mais recente) e respondido ao cliente vai para baixo`.

### Task 7: Silenciar o alarme do SLA de um ticket

**Files:**
- Create: `database/migrations/2026_12_02_000005_add_sla_alarm_muted_at_to_tickets.php`
- Create: `app/Actions/Inbox/MuteSlaAlarm.php`
- Modify: `app/Models/Ticket.php` (`@property`, cast, `isSlaAlarmMuted(): bool`)
- Modify: `app/Services/Alerts/AlertRecipients.php` (`breachedFor` sem os silenciados)
- Modify: `app/Services/Inbox/TicketPanel.php` (`setSlaAlarmMuted`, como `setAutoClosePause`)
- Modify: `app/Livewire/Inbox/Inbox.php` (`toggleSlaAlarm(bool $muted)`, como `toggleAutoClosePause`)
- Modify: `resources/views/livewire/inbox/inbox.blade.php` (item no menu ⋯, ~linha 207–216), `resources/views/livewire/inbox/queue-card.blade.php` (ícone)
- Modify: `app/Support/TicketEventText.php` (2 tipos novos)
- Modify: `DESIGN.md` (ícone no card e item do menu)
- Test: `tests/Feature/Inbox/MuteSlaAlarmTest.php` (novo), `tests/Feature/Alertas/BannerTest.php`

**Interfaces:**
- Produces: `MuteSlaAlarm::__invoke(Ticket $ticket, User $by, bool $muted): bool` (devolve se mudou); `Ticket::isSlaAlarmMuted(): bool`; `Inbox::toggleSlaAlarm(bool $muted): void`; eventos `sla_alarm_muted` / `sla_alarm_unmuted`.

Regra (spec, seção 7): silenciado ⇔ `sla_alarm_muted_at !== null && sla_due_at !== null && sla_alarm_muted_at >= sla_due_at`. Só muda com o ticket aberto e `slaState() === 'estourou'` (para silenciar; religar vale sempre que estiver silenciado). Autoriza como o "Não fecha sozinho" (`close`).

- [ ] **Step 1: Testes que falham** (`MuteSlaAlarmTest`):
  - `test_silenciar_tira_o_ticket_da_faixa_para_todos`: ticket estourado com responsável; supervisor e responsável têm `breachedFor` = 1; responsável silencia → os dois = 0; evento `sla_alarm_muted` com `actor_user_id`.
  - `test_nao_silencia_antes_de_estourar`: `sla_due_at` no futuro → `__invoke` falso, coluna nula, e o item do menu não aparece no Inbox.
  - `test_resposta_e_novo_estouro_fazem_o_alarme_voltar`: silenciado; `recordOutbound`; `recordInbound`; novo `sla_due_at` no passado (posterior ao silêncio) → `isSlaAlarmMuted()` falso e `breachedFor` = 1.
  - `test_religar_volta_o_alarme`: `toggleSlaAlarm(false)` → `breachedFor` = 1, evento `sla_alarm_unmuted`.
  - `test_quem_nao_pode_encerrar_nao_silencia`: atendente que só vê o ticket (não é o responsável) → 403 e nada muda.
  - `test_encerrado_nao_silencia`.
  - `test_card_mostra_o_icone_e_texto_acessivel`: Inbox com o ticket silenciado mostra "Alarme do SLA silenciado".
  - Em `BannerTest`: `test_faixa_conta_so_os_estourados_que_tocam` (2 estourados, 1 silenciado → "SLA estourado: 1"; os 2 silenciados → sem a faixa `data-alert="sla-breached"`).
- [ ] **Step 2:** rodar → FAIL.
- [ ] **Step 3:** Migração aditiva + cast/propriedade/`isSlaAlarmMuted` no `Ticket`; `MuteSlaAlarm` no molde de `PauseAutoClose` (trava, recusa encerrado/não estourado/já no estado, `forceFill(['sla_alarm_muted_at' => $muted ? now() : null])`, `TicketEvent`, `TicketUpdated` depois). `breachedFor`: `where(fn ($q) => $q->whereNull('sla_alarm_muted_at')->orWhereColumn('sla_alarm_muted_at', '<', 'sla_due_at'))`. `TicketEventText`: rótulos "Alarme do SLA silenciado" e "Alarme do SLA religado".
- [ ] **Step 4:** Inbox/TicketPanel/Blade: item `flux:menu.item icon="bell-slash"` "Silenciar alarme do SLA" (com `check` quando silenciado) no menu ⋯, só com `canClose` e (`slaState() === 'estourou'` ou silenciado); o menu ⋯ precisa existir mesmo com o encerramento automático desligado (hoje ele só aparece com a rotina ligada — conferir a condição da linha 207). Card: ícone `bell-slash` pequeno ao lado do cadeado, com `sr-only` "Alarme do SLA silenciado", no Compacto e no Confortável.
- [ ] **Step 5:** rodar `MuteSlaAlarmTest`, `tests/Feature/Alertas`, `tests/Feature/Sla`, `tests/Feature/Inbox` e `node --test tests/js` → PASS. Atualizar DESIGN.md. Commit `feat: silenciar o alarme do SLA estourado por ticket, até a próxima resposta`.

### Task 8: Conferência visual

Agente `conferente-visual` (sonnet, medium) no servidor local (`dimetal_local`, porta 8123, seed `AmbienteDeTesteSeeder`) em 720p, 1080p e 2K, claro e escuro: item "Silenciar alarme do SLA" no menu ⋯ (só com SLA estourado) e o ícone no card, a faixa parando o som; botão de ordem da Fila (alinhamento no cabeçalho, troca e reordenação, dica no hover, foco), seletores com o texto de instrução (não escolhível, texto cinza), tela de Feriados (linha Data+Nome+Tipo+Adicionar em 32 px, seletor por linha), texto de ajuda do Horário, console e CSP sem erro. Achado vira correção com RED na tarefa dona.
