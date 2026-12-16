Source spec: docs/specs/contato-lid-e-numero.md

# Plano: Contato com LID e número do WhatsApp

Spec aprovada pelo dono em 16/12/2026. Tarefas em `tasks/todo.md` (seção "Incidente 16/12").
Branch `fix/contato-lid`, a partir da `main`; uma PR, um commit por tarefa.

## Visão geral

O telefone continua a base do contato. A nova conversa passa a gravar o número como o WhatsApp registra (e o LID ao lado), o WAHA
corrige o 9º dígito em todo envio pelo app "Brazilian Phone Numbers", a falha de envio aparece em português e administrador e
supervisor corrigem o número pela ficha.

## Decisões de arquitetura

- **Reaproveitar a regra de identidade da entrada.** `ResolveContact` já faz o telefone virar a identidade e guarda o LID ao lado,
  com as variantes do 9 (`PhoneFormat::variants`) e a fusão do registro só-com-LID (`claimLid` → `MergeLidContact`), sob a trava
  consultiva das identidades. A nova conversa e a correção do número usam essa mesma peça (extraída para um método público ou
  uma classe pequena), não uma segunda regra.
- **App do WAHA no molde do `WahaCalls`.** Nova classe `WahaPhoneNumbers`, aplicada onde o app de chamadas é aplicado
  (`ChannelLink::start` e o lote da tela de Canais). Gravar app reinicia a sessão por alguns segundos: só grava quando o app difere do
  desejado. Id próprio (`brphone_<sessão>`), porque `app_<sessão>` é do app de chamadas.
- **Motivo da falha em português no `SendFailure`.** O tipo (`kind`) não muda; muda o texto gravado em `failure_reason`. O texto cru
  do WAHA vai para o log com o id da mensagem.
- **Correção do número como ação + policy.** `ChangeContactPhone` (ação) e `ContactPolicy::updatePhone` (admin e supervisor);
  a ficha só chama a ação depois do `authorize`. Auditoria `contact.phone_changed`; evento `contact_phone_changed` nos tickets abertos.
- **Sem mudança de esquema.** `wa_id` e `lid` já existem e são únicos.

## Grafo de dependências

```
T1 consulta check-exists com pn/lid ──► T2 nova conversa grava pn/lid ──► T5 ação de corrigir o número ──► T6 tela da ficha
T3 motivo em português (independente)
T4 app Brazilian Phone Numbers (independente)
T7 pré-release + staging (depois de tudo)
```

## Fases

### Fase 1 — envio-lid
- T1 Consulta do número devolve `pn` e LID (S)
- T2 Nova conversa grava o número registrado e o LID (M)
- T3 Falha de envio em português (S)

**Checkpoint 1:** testes de Inbox, Contacts e Services verdes; `composer check:task` verde; teste do caso do ticket 226 verde.

- T4 App "Brazilian Phone Numbers" em cada canal (M)

**Checkpoint 2:** suíte inteira verde; revisão (Opus) da fase 1.

### Fase 2 — edicao-numero
- T5 Ação e policy de corrigir o número, com auditoria e evento no ticket (M)
- T6 Ficha do contato: corrigir o número (S/M)

**Checkpoint 3:** suíte inteira, cobertura de linhas 100 %, `composer check:task`; revisão (Opus); PR com CI verde.

### Fase 3 — entrega
- T7 Pré-release e conferência no staging (critério 6 da spec)

## Execução

TDD em cada tarefa (teste falhando primeiro). Subagentes Sonnet para codar T1–T6, um por vez nesta branch (T3 e T4 podem ir em
paralelo em worktrees separadas, com banco de teste próprio). Revisão Opus nos checkpoints 2 e 3. Merge na `main` com `tests` e
`static` verdes. Produção só com pedido do dono.

## Riscos e mitigação

| Risco | Impacto | Mitigação |
|---|---|---|
| Ligar o app do WAHA reinicia a sessão do canal por alguns segundos | Médio | Só grava quando difere; no deploy acontece uma vez por canal, como o app de chamadas; anotar na PR |
| `strict` recusar número que existe (consulta do WhatsApp falhou) | Médio | Conferir no staging; o motivo em português orienta a corrigir/reenviar; cache persistente evita repetir consulta |
| Fusão de contato na nova conversa | Médio | Reaproveitar `claimLid`/`MergeLidContact` e a trava da entrada, sem código novo de fusão; teste com registro só-com-LID |
| Supervisor corrigir para número de outro contato | Baixo | Recusa com o nome do outro contato (N2); fusão fica fora do escopo |

## Perguntas em aberto

Nenhuma (decisões do dono na spec).
