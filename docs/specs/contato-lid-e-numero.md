# Spec: Contato com LID e número do WhatsApp — V1

Status: proposta, com as decisões do dono (16/12/2026)

Origem: incidente de produção no ticket 226 (16/12). O atendente começou uma conversa pelo painel com `(34) 9 9868-8259`; as três
mensagens do painel falharam com `WAHA 500: recipient is not on WhatsApp: no LID found for 5534998688259@s.whatsapp.net`, e as
enviadas pelo celular saíram. A linha do cliente é antiga, registrada no WhatsApp **sem o 9º dígito** (`553498688259`), e o WhatsApp
identifica a conversa pelo **LID** (`20903723315233@lid`). Contorno aplicado em produção: `wa_id` do contato 151 corrigido no banco.

## Mapa de capacidades

| Módulo | Responsabilidade | Depende de |
|---|---|---|
| `envio-lid` | O telefone é a base do contato (entrada e saída): nova conversa grava o número como o WhatsApp registra; o WAHA corrige o 9º dígito em todo envio; erros de envio aparecem em português | — |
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

Decisão do dono (16/12): **o telefone é a base do cadastro, na entrada e na saída.** O LID fica guardado como dado (já é assim na
entrada), mas o destino do envio é sempre o telefone. A conversão do número fica com o WAHA.

- **E1** A conferência do número na nova conversa (`check-exists`) passa a devolver também o `pn`: o número como está registrado no WhatsApp.
- **E2** Contato novo da nova conversa nasce com `wa_id = pn` (pode vir sem o 9) e com o `lid` devolvido, quando o `chatId` é `@lid`.
  Se já houver contato com esse `pn` (variantes com e sem o 9) ou com esse LID, a conversa usa esse contato em vez de criar outro;
  um registro só-com-LID é fundido com o `MergeLidContact` existente.
- **E3** Contato antigo sem LID que entra numa nova conversa: o `lid` devolvido é gravado nele, se nenhum outro contato o tiver.
- **E4** **App "Brazilian Phone Numbers" do WAHA** (gratuito desde o WAHA 2026.6; usamos o 2026.11) ligado em cada canal pelo nosso código,
  do mesmo jeito que o app de chamadas (`WahaCalls`): `strict: true`, `lookup: true`, cache em memória de 24 h e persistente de 31 dias.
  Em todo envio para número brasileiro o WAHA resolve a forma registrada (com ou sem o 9) antes de mandar, inclusive para contatos antigos.
  Com `strict`, número confirmado sem WhatsApp é recusado (422) em vez de ir para um palpite.
- **E5** Erro de envio na tela sempre em português. A tradução é feita na exibição: o `failure_reason` continua guardando o texto do WAHA
  (diagnóstico) e vai também para o log; assim as mensagens que já falharam antes da correção também aparecem em português.
  - Número sem conta ou sem LID ("recipient is not on WhatsApp", "no LID found", recusa do modo `strict`): "Este número não tem WhatsApp ou mudou.
    Corrija o número na ficha do contato e reenvie."
  - Demais recusas do WAHA: "O WhatsApp recusou o envio. Tente reenviar; se continuar, avise o administrador."
  - Os motivos que já são em português (sessão fora, limite da conta, expirada, cancelada) continuam como estão.
- **E6** Número sem WhatsApp na nova conversa, consulta indisponível e demais recusas antes de criar o contato continuam com as mensagens de hoje.

### edicao-numero
- **N1** Na ficha do contato, administrador e supervisor (de qualquer contato: contato não pertence a setor) veem "Número do WhatsApp" com a ação de corrigir; atendente não vê a ação.
  A permissão fica numa Policy (`ContactPolicy::updatePhone`), não só na tela.
- **N2** Ao salvar, o número digitado passa pelo `PhoneFormat::toWaId` e pela mesma conferência do E1. Recusas, em português:
  - "Telefone inválido: informe o DDD e o número."
  - "Este número não tem WhatsApp."
  - "Não foi possível confirmar o número agora. Tente de novo em instantes."
  - "Outro contato já usa este número: {nome}." (o mesmo vale para o LID)
- **N3** Aceito: grava `wa_id = pn` e o `lid` devolvidos pelo WhatsApp, dispara o aviso de contato atualizado e o envio ao Google
  (o telefone principal muda lá também) e grava na auditoria `contact.phone_changed` com o ator, o contato e o número antigo e o novo.
- **N4** Cada ticket aberto do contato ganha um evento na linha do tempo: "{nome} corrigiu o número do contato · de {antigo} para {novo}" (padrão da linha do tempo). As próximas mensagens
  vão para o número novo; as que falharam podem ser reenviadas pela tela.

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
- `app/Services/Waha/WahaPhoneNumbers.php` (novo, no molde do `WahaCalls`) e o ponto em que o canal liga o app de chamadas: E4.
- `app/Services/Inbox/SendFailure.php` e onde o motivo da falha é gravado e mostrado: E5.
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
- E4: o canal liga o app com a configuração certa, sem apagar o app de chamadas; religar não duplica.
- E5: cada tipo de recusa vira o texto em português exato; o texto cru vai para o log.
- O destino do envio continua o `wa_id` (testes de hoje verdes).
- N1–N4: policy (admin e supervisor sim, atendente não, inclusive chamando a ação direto), cada recusa com o texto exato, gravação com
  auditoria e envio ao Google, tela da ficha.
- Cobertura de linhas 100 % mantida; mutação dos arquivos novos e mexidos medida no semanal.

## Limites

- **Sempre:** TDD; `composer check:task` antes do commit; textos em português; a decisão de permissão na Policy.
- **Perguntar antes:** mudança de esquema do banco (não deve ser necessária: `wa_id` e `lid` já existem); apagar contato; mexer em dados de produção.
- **Nunca:** suprimir verificação (`@phpstan-ignore` etc.); enfraquecer o `CONSTRAINTS.md`; atualizar a produção sem pedido do dono.

## Critérios de sucesso

1. Teste do incidente: nova conversa com `(34) 9 9868-8259` e o WAHA devolvendo `pn 553498688259@c.us` + `chatId 20903723315233@lid` cria o
   contato com `wa_id = 553498688259@c.us` e `lid = 20903723315233@lid`, e o `sendText` vai para `553498688259@c.us`.
2. Cada canal tem o app "Brazilian Phone Numbers" ligado (strict) ao lado do app de chamadas; falha de envio aparece em português, nunca o texto cru do WAHA.
3. Atendente não consegue corrigir o número nem pela tela nem chamando a ação; administrador e supervisor conseguem, com auditoria.
4. Cada recusa do N2 aparece com o texto exato e nada é gravado.
5. `composer check:task` e a suíte verdes; cobertura de linhas 100 %.
6. No staging (pré-release): nova conversa digitando um número antigo **com** o 9 a mais envia; um contato antigo com o 9 errado volta a receber pelo app do WAHA.

## Riscos

- O app do WAHA consulta o WhatsApp para números que ainda não conhece: o cache persistente de 31 dias evita repetir a consulta. Conferir no staging
  que o app e o de chamadas convivem na mesma sessão (cada app com id próprio; o de chamadas usa `app_{sessão}`).
- `strict: true` recusa número confirmado sem WhatsApp: o motivo em português (E5) diz ao atendente o que fazer.
- A fusão (E2) mexe em tickets e mensagens: reaproveita o `MergeLidContact` e sua ordem de travas, sem código de fusão novo.

## Fora do escopo (adiado)

- Usar o LID como destino do envio (o WAHA recomenda para conversas de entrada): o dono decidiu pelo telefone como base; rever se o app do WAHA não bastar.
- Apagar contato pela tela: pedido à parte, mexe em histórico e retenção.
- Corrigir em massa contatos antigos com o 9 a mais: medir antes quantos são.

## Decisões do dono (16/12)

1. Telefone como base do cadastro, na entrada e na saída; conversão do número com o WAHA (check-exists na nova conversa + app "Brazilian Phone Numbers").
2. Supervisor corrige o número de qualquer contato.
3. Correção do número vira evento na linha do tempo dos tickets abertos, além da auditoria.
4. Número confirmado sem WhatsApp: recusar o envio (`strict`), com o motivo em português na tela.

## Perguntas em aberto

Nenhuma.
