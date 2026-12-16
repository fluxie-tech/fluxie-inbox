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
- [x] 6.B2 Rodada real com o checkout congelado (1h51; 7961 mortos, 0 escapados, 62 timeouts, 8 erros, 7 pulados; MSI e Covered MSI 100 %)
- [x] 6.B3 Zero sobreviventes nas linhas cobertas pela branch (0 escapados; os 3 timeouts e os 8 erros revisados são kills legítimos)
- [ ] 6.B4 Decisão do dono: Covered MSI medido ou gate (sem resposta em 15/12; fica "medido", o padrão já configurado)
- [ ] Checkpoint fase 6: CI verde em 100 %, revisão Opus, #253 fora do rascunho e mesclada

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
