# Spec: Contato com LID e número do WhatsApp — V1

Status: proposta (16/12/2026)

Origem: incidente de produção no ticket 226 (16/12). O atendente começou uma conversa pelo painel com `(34) 9 9868-8259`; as três
mensagens do painel falharam com `WAHA 500: recipient is not on WhatsApp: no LID found for 5534998688259@s.whatsapp.net`, e as
enviadas pelo celular saíram. A linha do cliente é antiga, registrada no WhatsApp **sem o 9º dígito** (`553498688259`), e o WhatsApp
identifica a conversa pelo **LID** (`20903723315233@lid`). Contorno aplicado em produção: `wa_id` do contato 151 corrigido no banco.

## Mapa de capacidades

| Módulo | Responsabilidade | Depende de |
|---|---|---|
| `envio-lid` | O número certo e o LID entram no contato ao começar conversa; o envio usa o LID quando o contato tem | — |
| `edicao-numero` | Administrador e supervisor corrigem o número de WhatsApp do contato pela ficha | `envio-lid` (a mesma conferência no WhatsApp) |

Ordem: `envio-lid` → `edicao-numero`. Uma PR a partir da `main`, um commit por módulo.

## Objetivo

1. **envio-lid** — Quem começa uma conversa com um número que existe no WhatsApp consegue mandar a primeira mensagem e as seguintes,
   mesmo quando a linha é antiga (sem o 9) ou a conta usa LID (conta comercial "gerenciada pela Meta" e, cada vez mais, contas comuns).
2. **edicao-numero** — Quando um contato ficou com o número errado, administrador ou supervisor corrige pela ficha do contato, sem
   precisar de acesso ao banco. Atendente não edita o número.

## Fatos levantados (o que o código faz hoje)

- `WahaContacts::numberExists()` chama `GET /api/contacts/check-exists` e só lê `numberExists`. O WAHA devolve também `chatId`
  (o LID, quando há) e `pn` (o número como está registrado). No incidente: `{"numberExists":true,"chatId":"20903723315233@lid","pn":"553498688259@c.us"}`.
- `ResolveTypedContact` + `CreateContact` gravam o `wa_id` a partir do que foi digitado (`PhoneFormat::toWaId`), não do `pn` do WhatsApp.
- `Contact::chatId()` devolve o `wa_id` e só cai no `lid` sem ele. Chamadores: `SendTicketMessage`, `Presence`, `PanelPresence`,
  `SubscribeClientPresenceJob` e, via `Message::chatId()`, editar, apagar e reagir (`fullWaId`).
- `SaveContact` ignora `wa_id` de propósito; não existe tela para mudar o número nem para apagar contato.
- `contacts.wa_id` e `contacts.lid` são únicos. `MergeLidContact` funde o registro só-com-LID no do telefone quando a mensagem
  de entrada revela os dois.
- Documentação do WAHA (Context7 `/devlikeapro/waha-docs`): "`@lid` — the main ID WhatsApp uses for direct chats now"; para número
  novo, chamar o `check-exists` antes do envio e usar o `chatId` devolvido (inclusive pelo caso dos números brasileiros sem o 9).

## Comportamento novo

### envio-lid
- **E1** A conferência do número na nova conversa passa a devolver `{chatId, pn}` além de "existe".
- **E2** Contato novo da nova conversa nasce com `wa_id = pn` (o número como o WhatsApp registra) e `lid = chatId` quando o `chatId` é `@lid`.
  Se já houver contato com esse `pn` (variantes com e sem o 9) ou com esse LID, a conversa usa esse contato em vez de criar outro.
- **E3** Contato já existente sem LID: na nova conversa, se o WhatsApp devolver um LID que nenhum outro contato tem, ele é gravado no contato.
  Se outro registro (só-com-LID) tiver esse LID, os dois são fundidos com o `MergeLidContact` existente.
- **E4** `Contact::chatId()` prefere o `lid`; sem ele, o `wa_id`. Vale para envio de texto e mídia, presença, editar, apagar e reagir.
- **E5** Número sem WhatsApp, consulta indisponível e demais recusas continuam com as mensagens de hoje.

### edicao-numero
- **N1** Na ficha do contato, administrador e supervisor veem "Número do WhatsApp" com a ação de corrigir; atendente não vê a ação.
  A permissão fica numa Policy (`ContactPolicy::updatePhone`), não só na tela.
- **N2** Ao salvar, o número digitado passa pelo `PhoneFormat::toWaId` e pela mesma conferência do E1. Recusas, em português:
  - "Telefone inválido: informe o DDD e o número."
  - "Este número não tem WhatsApp."
  - "Não foi possível confirmar o número agora. Tente de novo em instantes."
  - "Outro contato já usa este número: {nome}." (o mesmo vale para o LID)
- **N3** Aceito: grava `wa_id = pn` e o `lid` devolvidos pelo WhatsApp, dispara o aviso de contato atualizado e o envio ao Google
  (o telefone principal muda lá também) e grava na auditoria `contact.phone_changed` com o ator, o contato e o número antigo e o novo.
- **N4** Os tickets abertos do contato passam a enviar para o número novo a partir da próxima mensagem; mensagens que falharam podem ser reenviadas pela tela.

## Comandos

```
Testes da área:  php artisan test tests/Feature/Inbox tests/Feature/Contacts tests/Feature/Services
Suíte:           php artisan test --parallel
Análise:         composer check:task   (Pint, PHPStan max, PHPMD, floor-guard)
Cobertura:       composer coverage     (100 % de linhas, gate do CI)
```

## Estrutura

- `app/Services/Waha/WahaContacts.php`: consulta `check-exists` com `chatId` e `pn`.
- `app/Services/Inbox/WhatsAppNumber.php`, `app/Actions/Inbox/ResolveTypedContact.php`, `app/Actions/Contacts/CreateContact.php`: E1–E3.
- `app/Models/Contact.php`: E4.
- `app/Actions/Contacts/ChangeContactPhone.php` (novo), `app/Policies/ContactPolicy.php` (novo), `app/Livewire/Contacts/ContactCard.php`
  e a view da ficha, `app/Enums/AuditAction.php`: N1–N4.
- Testes em `tests/Feature/Inbox`, `tests/Feature/Contacts`, `tests/Feature/Services` (HTTP do WAHA com `Http::fake`).

## Estilo

O do projeto (`DESIGN.md`, `CONSTRAINTS.md`): classes pequenas, comentário só do porquê, textos de tela em português. Contrato novo da consulta:

```php
/** O número no WhatsApp: null quando não tem conta; chatId é o LID quando o WhatsApp usa LID para a conversa. */
public function lookup(string $waId): ?array // array{chatId: string, pn: ?string}
```

## Testes

- TDD: o teste do caso do incidente primeiro (digitado com o 9, WhatsApp devolve `pn` sem o 9 e `chatId` `@lid`), falhando.
- E2/E3: contato novo com `pn`/`lid`; contato existente pela variante do número; LID de registro só-com-LID funde.
- E4: envio, presença, editar, apagar e reagir usam o LID quando há; sem LID, o `wa_id` (como hoje).
- N1–N4: policy (admin e supervisor sim, atendente não, inclusive chamando a ação direto), cada recusa com o texto exato, gravação com
  auditoria e envio ao Google, tela da ficha.
- Cobertura de linhas 100 % mantida; mutação dos arquivos novos e mexidos medida no semanal.

## Limites

- **Sempre:** TDD; `composer check:task` antes do commit; textos em português; a decisão de permissão na Policy.
- **Perguntar antes:** mudança de esquema do banco (não deve ser necessária: `wa_id` e `lid` já existem); apagar contato; mexer em dados de produção.
- **Nunca:** suprimir verificação (`@phpstan-ignore` etc.); enfraquecer o `CONSTRAINTS.md`; atualizar a produção sem pedido do dono.

## Critérios de sucesso

1. Teste do incidente: nova conversa com `(34) 9 9868-8259` e o WAHA devolvendo `pn 553498688259@c.us` + `chatId 20903723315233@lid` cria o
   contato com esses dois valores e o `sendText` vai para `20903723315233@lid`.
2. Contato com `lid` envia, mostra presença, edita, apaga e reage pelo LID; contato sem `lid` continua pelo `wa_id` (testes de hoje verdes).
3. Atendente não consegue corrigir o número nem pela tela nem chamando a ação; administrador e supervisor conseguem, com auditoria.
4. Cada recusa do N2 aparece com o texto exato e nada é gravado.
5. `composer check:task` e a suíte verdes; cobertura de linhas 100 %.
6. No staging (pré-release): conversa nova com um número que use LID envia; mandar, editar, apagar e reagir funcionam para um contato com LID.

## Riscos

- **E4 muda o destino de todo envio de contato com LID.** A documentação do WAHA diz que o LID é o identificador principal e que se responde
  para o `from` recebido, mas editar/apagar/reagir montam `true_<chat>_<id>`: conferir no staging antes da produção (critério 6).
- A fusão (E3) mexe em tickets e mensagens: reaproveita o `MergeLidContact` e sua ordem de travas, sem código de fusão novo.

## Fora do escopo (adiado)

- Reenvio automático quando o WAHA responder "no LID found" para contato antigo sem LID (consultar e tentar de novo): ver se ainda acontece
  depois do E3/E4; hoje só o contato 151 teve o erro.
- Apagar contato pela tela: pedido à parte, mexe em histórico e retenção.
- Corrigir em massa contatos antigos com o 9 a mais: medir antes quantos são.

## Perguntas em aberto

1. **Supervisor** pode corrigir o número de qualquer contato, ou só de contatos com ticket no setor dele? Proposta: qualquer contato (contato não é de setor).
2. **E4 em todos os envios** (proposta) ou só quando o envio pelo número falhar? Proposta: em todos, conferido no staging.
3. Ao corrigir o número de um contato com **ticket aberto**, registrar evento na linha do tempo ("Número do contato corrigido por …")? Proposta: sim.
