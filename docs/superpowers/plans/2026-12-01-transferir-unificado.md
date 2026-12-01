# Transferir unificado Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Um só botão **Transferir** na conversa que leva o ticket a um setor e, opcionalmente, a uma pessoa (com carga), eliminando o "Passar para outra pessoa" do menu ⋯; o atendente com a chave também passa para colega.

**Architecture:** Nova habilidade `transferToPerson` na `TicketPolicy`; nova ação `HandOverTicket` (setor opcional + pessoa, numa transação) que substitui a `ReassignTicket`; o caso "só setor" continua no `TransferTicket`. `TicketPanel` ganha a lista de pessoas e as regras novas; a tela `Inbox` unifica `transfer()` e perde o painel `reassign`.

**Tech Stack:** Laravel 13, Livewire 4.4, Flux 2 gratuito (`flux:select` + `flux:select.group`), PostgreSQL, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-01-transferir-unificado-design.md` (ler inteira antes de cada tarefa).

## Global Constraints

- Flux gratuito apenas: `flux:select` nativo com `flux:select.group` (`<optgroup>`); nada de `listbox`/`combobox` do Pro.
- Botões `size="sm"` (32 px) e campos `size="sm"` na linha do painel (`docs/ui-botoes.md`); sem atalhos de teclado.
- Nenhuma migração: reusar `users.can_transfer`. Rótulo novo exato: **"Pode transferir e tomar tickets"**.
- Painel Pessoa: primeira opção exata **"Ninguém: vai para a fila do setor"**; item de pessoa exato **"{nome} · {N} em atendimento"**; grupo de supervisores exato **"Supervisão"**.
- Mensagens exatas: setor sem pessoa que não recebe → **"Escolha um setor que recebe tickets."**; pessoa fora da lista → **"Essa pessoa não pode receber tickets deste setor."**; perdeu a permissão/ticket mudou → aviso **"Não foi possível transferir: o ticket mudou de responsável ou foi encerrado."**; ação com pessoa sem efeito → **"Não foi possível transferir: essa pessoa já está com o ticket ou ele foi encerrado."**; ação só setor sem efeito → texto atual ("…o ticket já está nesse setor ou foi encerrado.").
- Toda escrita no ticket numa transação, travas na ordem do `TransferTicket`: setor `Sector::lockForReceiving` (FOR SHARE) antes do ticket `lockForUpdate`.
- Commits em português com prefixo (`feat:`/`fix:`/`test:`) e a linha `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Testes afetados: `git status --porcelain | cut -c4- | codegraph affected --stdin -d 2 --quiet | xargs -r php artisan test`; mudança só em Blade → rodar o teste do componente.

## Review Focus

1. **Bot em paralelo depois de passar um ticket em triagem a uma pessoa** — o dono escolhido não pode ser apagado: a sessão fica `abandonada` e um `TransferTicket` posterior da automação não roda sobre ela (teste na Tarefa 2).
2. **Pessoa desativada ou tirada do setor entre abrir o painel e enviar** — erro no campo Pessoa, nada muda (teste na Tarefa 4).
3. **Setor de destino desativado entre abrir e enviar, com pessoa** — a ação devolve falso e a tela mostra o aviso de "essa pessoa…", sem 500 (teste na Tarefa 2 para a ação, Tarefa 4 para o aviso).
4. **Colega tomou o ticket com o painel do atendente aberto** — o atendente recebe o aviso "o ticket mudou de responsável…", nunca 403 (teste na Tarefa 4).
5. **Requisição forjada** — atendente sem a chave mandando `transferUserId`, ou com a chave mandando uma pessoa de fora da lista do setor: nada muda (403 no primeiro, erro de campo no segundo) (teste na Tarefa 4).

---

### Task 1: Habilidade `transferToPerson` e rótulo da chave

**Files:**
- Modify: `app/Policies/TicketPolicy.php` (novo método; `reassign` fica até a Tarefa 4)
- Modify: `resources/views/livewire/settings/users.blade.php:58` (rótulo)
- Test: `tests/Feature/Inbox/RoutingPolicyTest.php`, `tests/Feature/Livewire/UsersPageTest.php`

**Interfaces:**
- Produces: `TicketPolicy::transferToPerson(User $user, Ticket $ticket): bool` = `$this->transfer($user, $ticket) && ($user->canSeeAllSectors() || $user->can_transfer)`.

- [ ] **Step 1: Write the failing tests**

`RoutingPolicyTest::test_escolher_pessoa_exige_poder_transferir_e_ser_supervisor_ou_ter_a_chave`: supervisor num ticket de outro → true; atendente com a chave, ticket dele → true; atendente com a chave, ticket `PENDENTE` → true; atendente **sem** a chave, ticket `PENDENTE` → false (mas `can('transfer')` true); atendente com a chave, ticket de colega → false; qualquer um em ticket `ENCERRADO` → false.
`UsersPageTest::test_chave_de_transferir_tem_o_rotulo_novo`: a tela de edição de um atendente mostra `Pode transferir e tomar tickets` e não mostra `Pode transferir tickets"`.

- [ ] **Step 2: Run to verify they fail** — `php artisan test --filter='escolher_pessoa|rotulo_novo'` → FAIL (método inexistente / texto antigo).
- [ ] **Step 3: Implement** o método acima (docblock: "Escolher quem fica com o ticket ao transferir: quem pode transferir e é supervisor/admin ou tem a chave.") e troque o `label` do `flux:switch`.
- [ ] **Step 4: Run to verify they pass** — mesmo comando → PASS; rodar os testes afetados.
- [ ] **Step 5: Commit** — `feat: habilidade de escolher pessoa ao transferir e rótulo "Pode transferir e tomar tickets"`

---

### Task 2: Ação `HandOverTicket` (setor opcional + pessoa)

**Files:**
- Create: `app/Actions/Inbox/HandOverTicket.php`
- Delete: `app/Actions/Inbox/ReassignTicket.php` (só o `TicketPanel::reassign` a usa; o painel muda na Tarefa 4 — nesta tarefa troque a chamada do `TicketPanel::reassign` para `HandOverTicket` com `$to = null`, para não quebrar)
- Test: `tests/Feature/Inbox/HandOverTicketTest.php` (novo); mover para ele os dois testes `test_reatribuir_*` de `RoutingActionsTest.php` adaptados; ajustar `tests/Feature/Alertas/DisparosTest.php`, `tests/Feature/Sla/WaitingSinceTest.php`, `tests/Feature/Bot/ExpireSessionsTest.php` onde usam `ReassignTicket`.

**Interfaces:**
- Produces: `HandOverTicket::__invoke(Ticket $ticket, User $actor, ?Sector $to, User $person, ?string $note = null): bool`. `$to` nulo ou igual a `$ticket->sector_id` = mantém o setor. Falso quando nada muda.

Comportamento (tabela da spec, "O que acontece ao confirmar"):
- Pessoa precisa estar ativa e `canHandleSector(setor final)`; senão falso sem escrever.
- **Mesmo setor:** sem travar setor (como a `ReassignTicket` hoje); `update` só se `assigned_user_id` é nulo ou diferente da pessoa e status ≠ `ENCERRADO`; `assigned_user_id` = pessoa, `status` = `EM_ATENDIMENTO`; evento `reassigned` com `from_user`, `to_user`, `note` (nulos/vazios fora, como no `TransferTicket`).
- **Setor diferente:** `Sector::lockForReceiving($to->id)` nulo → falso; ticket `lockForUpdate`; `update` com `sector_id`, `assigned_user_id` = pessoa, `status` = `EM_ATENDIMENTO`; evento **um** `transferred` com `from_sector`, `to_sector`, `from_user`, `to_user`, `note`.
- **Ticket estava `PENDENTE`** (qualquer dos dois casos): no mesmo `update`, `waiting_since` = agora e os quatro campos `sla_*` nulos (igual ao `TransferTicket`); na mesma transação, `BotSession` ativa do ticket → `state` `ABANDONED`, `waiting` nulo, `expires_at` nulo, e evento `bot_abandoned` (igual ao `BotEntry::humanTookOver`).
- Depois: `$ticket->refresh()`, **um** `TicketUpdated::dispatch`, e `TicketAlerts::assigned($ticket, $person, $actor)` **só se o responsável mudou** (mudar de setor mantendo a pessoa não avisa). Nunca `queued`.

- [ ] **Step 1: Write the failing tests** (em `HandOverTicketTest`, padrão de fábrica do `RoutingActionsTest`):
  - `test_mesmo_setor_troca_o_responsavel_e_grava_reassigned_com_nota` — payload exato `['from_user'=>A,'to_user'=>B,'note'=>'cliente VIP']`, status `EM_ATENDIMENTO`, setor igual, nenhum `transferred`.
  - `test_outro_setor_com_pessoa_muda_setor_e_dono_numa_acao_e_grava_um_transferred` — payload `from_sector,to_sector,from_user,to_user,note`; `events()->count()` aumenta 1; `Notification::assertSentTo($person, TicketAssigned::class)`; `Event::assertDispatchedTimes(TicketQueued::class, 0)`.
  - `test_outro_setor_mantendo_o_mesmo_responsavel_nao_avisa_ninguem` — pessoa = dono atual, membro dos dois setores; setor muda, dono fica; `Notification::assertNothingSent()`.
  - `test_triagem_para_pessoa_comeca_o_relogio_e_abandona_a_sessao_do_bot` — ticket `PENDENTE` com `BotSession` `ACTIVE`: depois, `waiting_since` não nulo, sessão `ABANDONED`, evento `bot_abandoned` existe; e chamar `(new TransferTicket)` da automação não acontece porque `BotSession::query()->active()->where('ticket_id',…)->exists()` é falso (Review Focus 1).
  - `test_recusa_pessoa_inativa_de_outro_setor_e_o_mesmo_responsavel_no_mesmo_setor` — três casos, cada um falso e sem evento.
  - `test_setor_desativado_depois_de_carregado_e_recusado` — `$to` carregado, setor desativado antes da chamada → falso, ticket intacto (Review Focus 3).
  - `test_supervisor_de_fora_do_setor_pode_receber` — supervisor sem vínculo com o setor recebe o ticket.
- [ ] **Step 2: Run to verify they fail** — `php artisan test tests/Feature/Inbox/HandOverTicketTest.php` → FAIL (classe inexistente).
- [ ] **Step 3: Implement** `HandOverTicket` conforme acima; apague `ReassignTicket` e aponte `TicketPanel::reassign` para `(new HandOverTicket)($ticket, $by, null, User::findOrFail($userId))`; ajuste os testes que importavam `ReassignTicket`.
- [ ] **Step 4: Run** `php artisan test tests/Feature/Inbox tests/Feature/Alertas tests/Feature/Sla tests/Feature/Bot` → PASS; `vendor/bin/phpstan analyse --no-progress` → 0.
- [ ] **Step 5: Commit** — `feat: ação HandOverTicket (setor opcional e pessoa numa transação) no lugar da ReassignTicket`

---

### Task 3: Linha do tempo mostra a pessoa e a nota

**Files:**
- Modify: `app/Support/TicketTimeline.php:99-103` (`detail`)
- Test: `tests/Feature/Timeline/TicketTimelineTest.php`

**Interfaces:**
- Consumes: payloads da Tarefa 2 (`to_user` em `transferred`; `note` em `reassigned`).

- [ ] **Step 1: Write the failing tests**
  - `test_transferido_com_pessoa_diz_os_setores_a_pessoa_e_a_nota` — detail exato `de Vendas para Financeiro · para Ana · ligar amanhã`.
  - `test_reatribuido_com_nota_mostra_a_nota` — detail exato `para Ana · cliente VIP`.
  - O teste atual de `transferred` sem pessoa continua com `de Vendas para Financeiro · nota` (não mexer).
- [ ] **Step 2: Run to verify they fail** — `php artisan test --filter='com_pessoa_diz|com_nota_mostra'` → FAIL.
- [ ] **Step 3: Implement** — em `transferred`, inserir `'para '.$this->user($payload['to_user'])` entre os setores e a nota só quando `to_user` existe; em `reassigned`, juntar a nota com ` · ` quando for string (o `taken_over` fica como está).
- [ ] **Step 4: Run** `php artisan test tests/Feature/Timeline` → PASS.
- [ ] **Step 5: Commit** — `feat: linha do tempo da transferência mostra a pessoa e a nota`

---

### Task 4: Painel único do Transferir na conversa

**Files:**
- Modify: `app/Services/Inbox/TicketPanel.php` (lista de pessoas, regras, ação; remove `reassign`, `reassignRules`, `REASSIGN_MESSAGES`, `candidates`)
- Modify: `app/Livewire/Inbox/Inbox.php` (props, `openPanel`, `updatedTransferSectorId`, `transfer`, `render`; remove `reassign`, `reassignUserId`, `canReassign`)
- Modify: `app/Policies/TicketPolicy.php` (remove `reassign`)
- Modify: `resources/views/livewire/inbox/inbox.blade.php` (painel transfer; remove painel reassign e o item "Passar para outra pessoa" do ⋯; comentários)
- Modify: `docs/ui-botoes.md:27` ("painéis Transferir/Encerrar/Passar" → "painéis Transferir/Encerrar")
- Test: `tests/Feature/Livewire/InboxRoutingTest.php`, `InboxPanelSelectsTest.php`, `InboxHeaderTest.php`, `tests/Feature/Inbox/RoutingPolicyTest.php` (tirar os asserts de `reassign`)

**Interfaces:**
- Consumes: `TicketPolicy::transferToPerson` (T1), `HandOverTicket` (T2).
- Produces:
  - `TicketPanel::people(Ticket $ticket, User $by, ?int $sectorId, bool $keepOwner = false): array{members: Collection<int, User>, supervision: Collection<int, User>}` — `members`: ativos com papel `ATENDENTE` no setor `$sectorId` (todos os atendentes ativos se nulo); `supervision`: ativos `SUPERVISOR`/`ADMIN`; ambos `withCount(['assignedTickets as handling_count' => status EM_ATENDIMENTO])`, por nome; tira o responsável atual só quando `$sectorId === $ticket->sector_id`.
  - `TicketPanel::transferRules(Ticket $ticket, User $by, ?int $sectorId, ?int $userId): array` (assinaturas finais, depois da revisão: `$by` tira o próprio atendente da lista) — `transferSectorId`: obrigatório, exceto quando o ticket não tem setor e veio pessoa; se veio, `exists` num setor que recebe **ou** (igual ao setor atual **e** veio pessoa), senão a mensagem "Escolha um setor que recebe tickets."; `transferUserId`: `nullable|integer` + `Rule::in` dos ids de `people($ticket, $sectorId)` com a mensagem "Essa pessoa não pode receber tickets deste setor."; `transferNote` como hoje.
  - `TicketPanel::transfer(Ticket $ticket, User $by, ?int $sectorId, ?int $userId, string $note): bool` — sem pessoa → `TransferTicket` (como hoje); com pessoa → `HandOverTicket` com `$to` = setor (ou nulo).
  - `Inbox`: `public ?int $transferUserId = null` (substitui `reassignUserId`); `openPanel('transfer')` pré-marca `transferSectorId = $ticket->sector_id`; `updatedTransferSectorId()` zera `transferUserId`; `$panel` aceita só `transfer` e `close`.

`Inbox::transfer()`, nesta ordem: ticket selecionado; se `! can('transfer')` → aviso "…o ticket mudou de responsável ou foi encerrado.", fecha o painel, retorna; se veio `transferUserId`, `authorize('transferToPerson')` (forjado = 403); valida com `transferRules`; chama `TicketPanel::transfer`; falso → aviso (com pessoa: "…essa pessoa já está com o ticket ou ele foi encerrado."; sem pessoa: o texto atual); fecha o painel.

Painel (Blade, esboço da spec): select do setor `wire:model.live` com label "Transferir para o setor"; quando o setor atual não está em `$sectors` (desativado) ou é nulo, primeira opção "{nome} (atual)" / "Fila geral (atual)"; select da pessoa só `@if ($canTransferToPerson)`, label "Pessoa (opcional)", opção vazia "Ninguém: vai para a fila do setor", `flux:select.group` com o nome do setor escolhido (ou "Atendentes" sem setor) e "Supervisão", item "{nome} · {handling_count} em atendimento"; nota e botões como hoje. Menu ⋯ fica só com "Não fecha sozinho" (mesma condição `$canPauseAutoClose`).

- [ ] **Step 1: Write the failing tests** (`InboxRoutingTest`, mesmos helpers):
  - `test_atendente_com_a_chave_passa_o_proprio_ticket_para_colega_do_setor` → dono = colega, `EM_ATENDIMENTO`.
  - `test_supervisor_passa_para_pessoa_de_outro_setor_numa_acao` → setor e dono mudam.
  - `test_painel_lista_membros_do_setor_e_supervisao_com_a_carga` → `assertSeeInOrder(['Ninguém: vai para a fila do setor', 'Vendas', 'Ana · 2 em atendimento', 'Supervisão', 'Carla · 0 em atendimento'])`; responsável atual ausente no mesmo setor.
  - `test_trocar_o_setor_zera_a_pessoa` → `set('transferSectorId', financeiro)` deixa `transferUserId` nulo.
  - `test_atendente_sem_a_chave_em_triagem_ve_so_o_setor_e_forjar_pessoa_da_403` → `assertDontSee('Pessoa (opcional)')`; `set('transferUserId', x)->call('transfer')` → `assertForbidden()` (Review Focus 5).
  - `test_pessoa_de_fora_da_lista_da_erro_no_campo_e_nada_muda` → `assertHasErrors(['transferUserId'])`, ticket intacto (Review Focus 5).
  - `test_pessoa_desativada_depois_de_abrir_da_erro_no_campo` (Review Focus 2).
  - `test_colega_tomou_o_ticket_com_o_painel_aberto_vira_aviso` → `assertSet('notice', 'Não foi possível transferir: o ticket mudou de responsável ou foi encerrado.')`, sem 403 (Review Focus 4).
  - `test_setor_desativado_depois_de_abrir_com_pessoa_vira_aviso` → aviso "…essa pessoa já está com o ticket ou ele foi encerrado." (Review Focus 3).
  - `test_ticket_em_setor_desativado_vai_para_pessoa_mantendo_o_setor` e `test_setor_atual_desativado_sem_pessoa_da_erro_no_setor` ("Escolha um setor que recebe tickets.").
  - Substituir `test_supervisor_reatribui_para_alguem_do_setor_do_ticket` e `test_atendente_nao_reatribui` pelos de cima.
  - `InboxHeaderTest`: o teste da linha 63 vira `test_transferir_e_avulso_e_o_menu_nao_tem_passar_para_outra_pessoa` (menu sem o item; com a rotina ligada, só "Não fecha sozinho"); o da linha 84 vira "sem permissão de transferir não há botão nem menu"; `InboxPanelSelectsTest`: tirar o caso `reatribuir` do provider e cobrir a opção vazia "Ninguém: vai para a fila do setor".
- [ ] **Step 2: Run to verify they fail** — `php artisan test tests/Feature/Livewire/InboxRoutingTest.php tests/Feature/Livewire/InboxHeaderTest.php tests/Feature/Livewire/InboxPanelSelectsTest.php` → FAIL.
- [ ] **Step 3: Implement** `TicketPanel`, `Inbox`, Blade e a remoção do `reassign` da policy e dos asserts em `RoutingPolicyTest`; atualizar `docs/ui-botoes.md:27`; `grep -rn "reassign\|Passar para outra pessoa" app resources tests` só pode achar o tipo de evento `reassigned` e o texto "Reatribuído"/"reatribuiu".
- [ ] **Step 4: Run** os três arquivos acima + `tests/Feature/Inbox` → PASS; depois `php artisan test --parallel`, `vendor/bin/phpstan analyse --no-progress`, `vendor/bin/pint --parallel --test --cache-file=.pint.cache` → todos 0.
- [ ] **Step 5: Commit** — `feat: Transferir unificado — setor e pessoa opcional no mesmo painel, sem o Passar para outra pessoa`

---

### Task 5: Conversa na largura da tela (sem a coluna de 860 px)

Pedido do dono (01/12, print em 1920x1080): a transcrição e o compositor ficaram presos numa coluna de 860 px centralizada,
com faixas vazias dos lados. Devem acompanhar a largura disponível (esticar em 1080p/2K, encolher em 720p). Decisão minha:
vale também para a transcrição do Histórico, que usa a mesma coluna.

**Files:**
- Modify: `resources/views/livewire/inbox/inbox.blade.php:311-312` e `:334` (`reading-column`, `composer-column`: tirar `mx-auto max-w-[860px]`, manter `w-full` e o resto; atualizar o comentário)
- Modify: a view do Histórico que tem a mesma coluna (achar por `max-w-[860px]` em `resources/views`)
- Modify: `DESIGN.md:305` (descrever: transcrição e compositor ocupam a largura da área da conversa)
- Test: `tests/Feature/Livewire/InboxHeaderTest.php:211-221`, `tests/Feature/History/HistoryPageTest.php:147-157`

- [ ] **Step 1: Write the failing tests** — renomear para `test_transcricao_e_composer_ocupam_a_largura_da_area_da_conversa` e `test_a_transcricao_do_historico_ocupa_a_largura_da_area`: as colunas (`reading-column`, `composer-column` e a do histórico) existem, têm `w-full` e **não** têm `max-w-` nem `mx-auto`.
- [ ] **Step 2: Run to verify they fail** — `php artisan test --filter='ocupam_a_largura|ocupa_a_largura'` → FAIL.
- [ ] **Step 3: Implement** — tirar as classes; nenhum `grep -rn "max-w-\[860px\]" resources/views` pode sobrar.
- [ ] **Step 4: Run** os dois arquivos de teste → PASS.
- [ ] **Step 5: Commit** — `fix: conversa e compositor acompanham a largura da tela, sem a coluna de 860 px` (com o `DESIGN.md` no mesmo commit).

---

### Depois das tarefas (controladora)

- Conferência visual pelo `conferente-visual` no servidor local (seed `AmbienteDeTesteSeeder`), nas resoluções 720p, 1080p e 2K, claro e escuro: painel numa linha que quebra antes de sumir, campos e botões de 32 px alinhados, grupos do select legíveis, foco volta ao Transferir com Esc.
- Portões 6, 7 e 8 do `CLAUDE.md`.
