# Tarefas: cobertura de 100 %

Plano: docs/specs/cobertura-100-plano.md · Spec: docs/specs/cobertura-100.md

## Fase 0: medir
- [x] 0.1 pcov no laço local (sem commit próprio)
- [x] 0.2 catraca em 97 % (61c02788)
- [x] Checkpoint fase 0: CI verde com `--min=97`

## Fase 1: apagar e reestruturar
- [x] 1.1 Apagar código morto aprovado (543ba61b)
- [x] 1.2 `default => null` em `match` (543ba61b)
- [x] 1.3 Relações de model e linhas sem comportamento (543ba61b)
- [x] 1.4 `usleep` vira `Sleep` e `DevCommandsServiceProvider` (610b8ad6)
- [x] Checkpoint fase 1

## Fase 2: regras puras e contratos
- [x] 2.1 Contrato dos eventos de broadcast (86176948)
- [x] 2.2a Regras do Bot (6834276a)
- [x] 2.2b Regras do Google (57b36930)
- [x] 2.2c Tempo e relatório (40161205)
- [x] 2.2d Regras de inbox (5296b2db)
- [x] 2.3 Motor do Bot (5c860a27)
- [x] Checkpoint fase 2

## Fase 3: telas e corridas
- [x] 3.1a Guardas da caixa de entrada (e9a69dd8)
- [x] 3.1b Guardas do compositor (4918dfc1)
- [x] 3.1c Guardas de alertas, editor e contato (701f3ca9)
- [x] 3.2a Telas de configuração (fdbf96ec)
- [x] 3.2b Sistema e primeiros passos (f1f34042)
- [x] 3.3 Corridas reais (0a8f6b6e)
- [x] Checkpoint fase 3

## Fase 4: bordas de IO com fakes do Laravel
- [x] 4.0 Desenho das portas (60fb9182)
- [x] 4.1a Restore: origem do arquivo (f5e99cff)
- [x] 4.1b Restore: inspeção e portão (5573afb6)
- [x] 4.1c Restore: troca de banco e manutenção (bb68f6e7)
- [x] 4.2a Bucket (f38f4901)
- [x] 4.2b Leitura binária de mídia (a4c4ce18)
- [x] 4.3a Atualização (128ee7c3)
- [x] 4.3b WAHA (d43caa44, 2fafd792)
- [x] 4.3c Google (167666a3)
- [x] 4.4a Jobs e comandos (fd19ed64)
- [x] 4.4b Providers e serviços soltos (b5616799)
- [x] 4.4c Fechar em 100 % (c86a5e1a, 933b8e88)
- [ ] CI da PR #253 verde com `--min=100`
- [x] Checkpoint fase 4 (CI com `--min=100` aguardando CI da PR #253)

## Fase 5: qualidade além da linha
- [x] 5.1 Infection medido nos módulos protegidos (d55c9a18); MSI 100 % só local em Bot/Answers
- [x] 5.2 Cobertura de ramos medida (799c5a69); workflow ainda não rodou no CI
- [ ] 5.3 Mutantes sobreviventes
- [ ] Checkpoint fase 5: MSI e ramos gravados no CONSTRAINTS.md · dono decide se viram gate

## Pendentes
- [ ] CI da #253 verde com `--min=100`
- [ ] Revisão final do Opus
- [ ] Tirar a #253 do rascunho e mesclar
- [ ] Rodar o workflow `qualidade-semanal` por `workflow_dispatch` depois do merge e gravar MSI e ramos no `CONSTRAINTS.md`
- [ ] 5.3 Mutantes sobreviventes
- [ ] Investigar os dois testes intermitentes (`LiveEffectsTest::test_midia_so_envia_arquivo_da_pasta_bot` e `TranscriptTest::test_modo_leitura_so_com_evento_de_sistema_mostra_o_estado_vazio`)

## Fase 6: 100 % real
- [x] 6.0 Testes intermitentes (LiveEffectsTest em ordem aleatória, TranscriptTest) (a76cc683)
- [x] 6.A1 assertRenderSkipped() no lugar de effects['html'] (d6e2e5b1)
- [x] 6.A2 Apagar "Encerrados sempre redesenha"; redesenho pelo que aparece (d6e2e5b1)
- [x] 6.A3 Regra de render na spec (5de9cd6a)
- [x] 6.C1 As 4 linhas só do CI sem depender do ambiente (c6d5eef)
- [x] 6.A4 Queue.php:210 coberta pelo estado visível da aba Encerrados (4af84407)
- [x] 6.B1 Infection: source app/, lista, dry-run (51e06f0; 8038 mutantes em 125 arquivos)
- [ ] 6.B2 INVÁLIDA (16/12): rodada local no Windows teve kills falsos (modo agente + errno=13). Vale o CI: Covered MSI 85,55 %, 489 escapados
- [ ] 6.B3 Refazer com os 489 escapados do CI (vira a 5.3)
- [x] 6.B4 Covered MSI só medido (decisão do dono, 16/12)
- [ ] Checkpoint fase 6: CI verde em 100 %, revisão Opus, #253 fora do rascunho e mesclada

## Fase 7: mutantes sobreviventes (CI: Covered MSI 85,55 %, 489 escapados)
- [x] H Higiene do storage/framework/down (4efb5c6 + 217d69df: limpeza só no setUp)
- [x] Onda 1: B1 (80), B2 (58), K2 (52), K1 (44), B4 (39) — 211 testes, 19 código redundante, 43 equivalentes; sem bug de produção
- [x] Revisão Opus da onda 1 (trim do BotEngine voltou com teste; ajustes 53d1a567, 2d36f70f, 564d89ab); dispatch intermediário falhou na suíte inicial (trava do backup com Redis) — corrigido
- [x] Onda 2: K3 (35), I1 (34), B5 (30), B3 (27), B6 (27)
- [ ] Revisão Opus das ondas 2 e 3
- [x] Onda 3: B8 (20), K4 (19), B7 (14), I2 (10) + lista de equivalentes (lista: docs/specs/mutacao-equivalentes.md)
- [ ] Perguntas ao dono (texto de log, equivalentes)
- [ ] Dispatch final: Covered MSI ≥ 98 %, zero escapado fora da lista; CONSTRAINTS "Medido" atualizado
- [x] PR mesclada (#257, 16/12; dispatch final e CONSTRAINTS "Medido" seguem abaixo)

### Fase 7.CI — jobs semanais em fatias (16/12)
- [x] Pesquisa (GitHub runners, PHPUnit 12.5, paratest, Infection 0.35): matrix de runners padrão + junção
- [x] `mutacao` em 12 fatias + `merge-infection.php` (reproduz 98,19 %); rodada: 26 min, Covered MSI 98,34 %
- [x] `ramos`: `<source>` restrito aos módulos protegidos (o `--coverage-filter` não restringia); fatias + `merge-coverage.php`
- [x] Testes presos ao relógio real corrigidos (InboxTypingTest, NoteHighlightTest), com prova por pausa real
- [x] Mutante SendTicketMessage:139 (escapou ao sair do timeout) com teste
- [ ] Rodada 49818356125 (ramos com a suíte inteira em 24 fatias de 90 min) verde de ponta a ponta
- [ ] Conferir escapados fora da lista e timeouts contra a rodada anterior; só então registrar no CONSTRAINTS "Medido"
- [ ] Depois do semanal completo: triar um a um os mutantes em timeout (morte legítima — laço infinito ou lentidão causada pelo mutante — ou teste lento escondendo escapado → teste ou lista)
- [ ] Achar os testes que travam as fatias lentas do ramos pelo log de eventos (ramos-tempo-N) — DEPOIS da PR do LID
  - Rodada 49842339025 (24 fatias, suíte inteira): fatias 3, 10 e 19 passaram de 60–73 min (resto 4–37 min); ler ramos-tempo-3/10/19
  - Comportamento parecido (mais de 30 min): fatias 4 (36), 11 (31)
  - Testes mais lentos sob Xdebug já vistos: AmbienteDeTesteSeederTest (9 min; um teste 284 s), OutboxRecoveryTest "mais de mil presas" (131 s),
    PurgeMediaTest "mais de mil anexos" (92 s e 65 s), ApresentacaoSeederTest (69 s), NewConversationInLayoutTest#Fila (69 s), QuickRepliesTest (66 s),
    InstallTest sexta tentativa (56 s, perto da janela de 60 s do limite), ProductionDependenciesTest (52 s); classes: InboxRoutingTest (5 min), ClaimOnReplyTest, SendOnceTest, QuickRepliesTest (4 min)
  - Caminhos: pesar a divisão pelo tempo medido (ramos-tempo), tirar do ramos os testes de semeadura/volume que não passam por código protegido, ou fatia própria para eles
- [x] PR #257 com rótulo `regua-aprovada` (decisão do dono) mesclada em 16/12


### Próxima etapa — mutação e ramos (depois da PR #259 e da limpeza da main) — decisão do dono 16/12
Ordem: os mais lentos primeiro; depois revisar os outros com tempo alto de teste.
1. [x] Ramos — fatias lentas (3/10/19 estouraram 80 min na rodada 49842339025). Não eram testes lentos: o `setUp` de cada teste crescia
   ao longo do processo (1 s → 30–55 s), por posição e não por teste. Causa: o Xdebug decide se mede uma função na primeira vez que ela
   roda e não revê; o PHPUnit só liga o filtro de cobertura depois de montar a suíte, e o data provider `amostrasDeSenha` do
   PasswordDefaultsTest roda `Arr::` do Laravel antes disso. Reproduzido em contêiner com Xdebug 3.5.3 (sem Xdebug, e com pcov, fica plano)
   e isolado por bissecção. Correção: `tests/xdebug-filtro.php` (bootstrap do job ramos) liga o mesmo filtro do `<source>` antes de
   montar a suíte; cobertura idêntica (638 linhas, 919 caminhos, mesmas contagens) e o `setUp` volta a ~0,7 s. Branch fix/ramos-filtro-xdebug.
   As tabelas de "classes mais lentas" por fatia daquela rodada não valem: o tempo dependia da posição.
   Rodada 50025840965 (branch com a correção, 17/12): semanal inteira verde em 35 min; fatias de ramos de 4 a 25 min (a 3 caiu de
   80+ para 11 min). Ramos dos protegidos: linhas 100 %, ramos 93,35 % (2048/2194), caminhos 26,48 % (888/3353). Mutação: 3330
   mutantes, Covered MSI 96,19 %, 127 escapados, 7 timeouts, 22 erros, 1 erro de sintaxe.
   Resta um acúmulo menor: o `setUp` ainda sobe de ~0,4 s para 3–4 s ao longo de cada fatia (sob Xdebug); investigar antes do item 2.
2. [ ] (remedir depois da correção do item 1; os tempos antigos dependiam da posição) Ramos — testes lentos sob Xdebug (lista acima): para cada um, decidir entre deixar mais leve (volume menor que prove o mesmo), tirar do `ramos` quando não passa por código protegido, ou fatia própria
3. [ ] (meta já atendida pela correção do item 1: nenhuma fatia acima de 26 min; reavaliar só se o acúmulo residual piorar) Ramos — divisão das fatias pesada pelo tempo medido (`fatia.sh` lendo os tempos do log de eventos) em vez de tamanho do arquivo; meta: nenhuma fatia acima de ~30 min
4. [ ] Revisar os demais testes com tempo alto na suíte normal (mesmo log de eventos), não só sob Xdebug
5. [ ] Mutação — resultado da rodada 49842339025 (3325 mutantes, MSI coberto 96,12 %): 129 escapados, 7 timeouts, 22 erros e 1 erro de sintaxe; escapados fora da lista e timeouts contra a rodada anterior; erros e erro de sintaxe também entram na triagem
6. [ ] (rodada 49842339025: 3 timeouts legítimos — laço infinito no FlowValidator:169 e no PrepareRestore:82, memo removido no WaitBudget:28; 4 do TicketPolicy :31/:46/:118 eram escapados escondidos, mortos por 4 testes novos na branch test/mutacao-timeouts; os 22 erros são recursão infinita no FlowValidator/WaitBudget e o erro de sintaxe é do próprio Infection: mortes legítimas) Mutação — triar um a um os mutantes em timeout (laço infinito/lentidão causada pelo mutante = morte legítima; teste lento escondendo escapado → teste ou lista de equivalentes)
7. [ ] Rodada semanal completa verde; registrar Covered MSI e ramos no CONSTRAINTS "Medido" (PR com `regua-aprovada`)
8. [ ] Limpeza: worktrees chatbot-I1/K4/B7, branches `wt/*` e bancos de teste extras

## Incidente 16/12 — contato com LID e número do WhatsApp (branch fix/contato-lid)

Spec: docs/specs/contato-lid-e-numero.md · Plano: tasks/plan.md

- [x] **T1 Consulta do número devolve pn e LID** (S)
  - Aceite: `WahaContacts::lookup()` devolve `{chatId, pn}` ou `null` sem conta; `numberExists` continua com o mesmo contrato; `WhatsAppNumber` devolve o resultado da consulta.
  - Verificar: `php artisan test tests/Feature/Inbox/NumberExistsTest.php`; PHPStan.
  - Arquivos: app/Services/Waha/WahaContacts.php, app/Services/Inbox/WhatsAppNumber.php, tests/Feature/Inbox/NumberExistsTest.php
- [x] **T2 Nova conversa grava o número registrado e o LID** (M) — depende de T1
  - Aceite: caso do ticket 226 (digitado com o 9; WAHA devolve pn sem o 9 e chatId @lid) cria contato com wa_id = pn e lid, e o sendText vai para o pn; contato existente pela variante é reaproveitado e ganha o lid; registro só-com-LID é fundido.
  - Verificar: `php artisan test tests/Feature/Inbox/StartConversationTest.php tests/Feature/Livewire/NewConversationModalTest.php` e os testes de ResolveContact.
  - Arquivos: app/Actions/Inbox/ResolveTypedContact.php, app/Actions/Contacts/CreateContact.php, app/Services/Inbox/ResolveContact.php (regra de identidade reaproveitada), testes
- [x] **T3 Falha de envio em português** (S) — tradução na exibição (`SendFailure::forScreen`); o texto cru fica gravado e vai para o log
  - Aceite: "recipient is not on WhatsApp", "no LID found" e a recusa 422 do strict viram "Este número não tem WhatsApp ou mudou. Corrija o número na ficha do contato e reenvie."; demais recusas viram "O WhatsApp recusou o envio. Tente reenviar; se continuar, avise o administrador."; texto cru no log.
  - Verificar: testes de SendFailure/OutboundStatus e do envio.
  - Arquivos: app/Services/Inbox/SendFailure.php, app/Services/Inbox/OutboundStatus.php, testes
- [x] Checkpoint 1: testes de Inbox/Contacts/Services e `composer check:task` verdes
- [x] **T4 App "Brazilian Phone Numbers" em cada canal** (M) — no início do canal e no comando diário; fora do salvar da política de ligações
  - Aceite: ao iniciar o canal e no lote da tela de Canais, o app fica ligado com strict, lookup e cache (24 h / 31 dias), id próprio, sem tocar no app de chamadas; não grava quando já está igual.
  - Verificar: testes novos com Http::fake; testes de ChannelLink e Channels.
  - Arquivos: app/Services/Waha/WahaPhoneNumbers.php (novo), app/Services/Waha/ChannelLink.php, app/Livewire/Settings/Channels.php, testes
- [ ] Checkpoint 2: suíte inteira verde; revisão Opus da fase 1
- [x] **T5 Ação e policy de corrigir o número** (M) — depende de T2
  - Aceite: `ContactPolicy::updatePhone` (admin e supervisor sim, atendente não); `ChangeContactPhone` valida, consulta, recusa com os textos do N2, grava pn e lid, envia ao Google, audita `contact.phone_changed` e cria o evento `contact_phone_changed` nos tickets abertos.
  - Verificar: testes novos da ação e da policy.
  - Arquivos: app/Policies/ContactPolicy.php (novo), app/Actions/Contacts/ChangeContactPhone.php (novo), app/Enums/AuditAction.php, app/Support/TicketEventText.php, testes
- [x] **T6 Ficha do contato: corrigir o número** (S/M) — depende de T5
  - Aceite: admin e supervisor veem e usam a correção na ficha; atendente não vê e é barrado chamando o método direto; recusas aparecem no campo.
  - Verificar: testes de Livewire da ficha; tela no navegador local.
  - Arquivos: app/Livewire/Contacts/ContactCard.php, resources/views/livewire/contacts/contact-card-full.blade.php (e a compacta, se couber), testes
- [ ] Checkpoint 3: suíte inteira, cobertura 100 %, `composer check:task`; revisão Opus; PR com CI verde e merge
- [ ] Depois do merge: remover a exceção W1 do CONSTRAINTS.md (PR própria, rótulo regua-aprovada)
- [ ] **T7 Pré-release e staging** — nova conversa com número antigo digitado com o 9 envia; contato antigo com o 9 errado volta a receber; correção do número pela ficha. Produção só com pedido do dono.
