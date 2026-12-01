# Transferir unificado (setor e pessoa num botão só) — design

Data: 01/12/2026. Portão 1 (superpowers:brainstorming). Substitui a decisão da rodada 1 do impeccable, que separava
"Transferir" (setor) e "Passar para outra pessoa" (atendente).

## Intenção e porquê

Hoje a conversa tem duas ações para "tirar o ticket de mim": **Transferir** (botão no cabeçalho, manda para a fila de outro
setor) e **Passar para outra pessoa** (item do menu ⋯, só supervisor e admin, só para gente do setor atual). A crítica do
impeccable apontou dois verbos para a mesma intenção. O dono quer **um botão só, "Transferir"**, que leva o ticket a um setor
e, se quiser, a uma pessoa — e quer que o atendente também possa passar para um colega, com isso ligado ou desligado por
usuário por admin e supervisor.

## Objetivos

1. Um só botão **Transferir** no cabeçalho da conversa; o item "Passar para outra pessoa" sai do menu ⋯.
2. No painel: **setor** (já marcado com o setor atual) + **pessoa opcional** (filtrada pelo setor, com a carga de cada uma)
   + **nota opcional**. Sem pessoa = fila do setor (como hoje). Com pessoa = o ticket fica com ela na hora.
3. Setor diferente + pessoa = muda o setor e atribui **numa ação só**.
4. **Supervisores e admins aparecem como destino em todo setor** (escalar sem trocar de setor), num grupo separado.
5. O **atendente** com a chave ligada transfere para setor, passa para colega e toma (tomar já existe). A chave é a que já existe
   na ficha do usuário, renomeada.

## Não objetivos

- Status online/ausente das pessoas (não temos presença de atendente; nenhum app pesquisado o exige).
- Aceite/recusa pelo destinatário (decidido: fica com ela na hora, como hoje).
- Mudar o "Tomar" (`TakeoverTicket`), o "Assumir" (`ClaimTicket`) ou o bloco Transferir da automação (`TransferirNode`, `LiveQueue`).
- Coluna nova no banco ou renomear `users.can_transfer`.

## Antiobjetivos (falha mesmo que "funcione")

- Atendente sem a chave conseguir passar ticket para alguém, ou qualquer pessoa conseguir passar ticket que não pode ver/transferir.
- Ticket parar num estado intermediário visível (na fila do setor novo, sem dono, com som de fila tocando) quando foi passado
  direto para uma pessoa.
- Transferir para a mesma pessoa/setor apagar o responsável ou gravar evento falso.
- Perder a nota, ou ela não aparecer na linha do tempo/auditoria.

## Restrições

- Laravel 13, Livewire 4.4, **Flux gratuito** (sem `listbox`/`combobox` do Pro): `flux:select` nativo, com `flux:select.group`
  (vira `<optgroup>`) para separar grupos.
- Padrões da casa: painéis inline do cabeçalho (`x-data="inboxPanel"`, Esc fecha e devolve o foco, texto digitado segura),
  botões `size="sm"` 32 px e campos `size="sm"` em linha com botão (`docs/ui-botoes.md`), sem atalhos de teclado.
- A tela autoriza e valida; `TicketPanel` guarda regras/listas/ação; as ações ficam em `app/Actions/Inbox`.
- Concorrência: tudo que muda o ticket numa transação, com a mesma ordem de travas do `TransferTicket` (setor `FOR SHARE`
  antes do ticket `FOR UPDATE`).

## Pesquisa (resumo; detalhes no ledger)

Lido em página oficial ou código:
- **Zendesk** e **Help Scout**: um campo só ("Assignee") com grupos e pessoas juntos, com busca.
- **Freshdesk**: dois campos, grupo e depois agente; a lista de agentes é filtrada pelo grupo; grupo sem agente = fila sem dono;
  mostra carga do agente.
- **Zoho Desk**: mover de departamento e trocar o dono são ações separadas, com permissão própria ("Move Tickets").
- **Intercom**: atribuir à equipe tira a pessoa; atribuir à pessoa mantém a equipe. **Front**: mover de caixa tira o responsável.
- **Chatwoot** (código `ConversationAction.vue`): dois seletores com busca na lateral, "Agente" e "Time", que aplicam na hora com aviso;
  trocar o time limpa o agente se ele não for do time.
- **Octadesk**: "Transferir" lista só pessoas online; grupo é outro passo. **DeskcommCRM** (MIT): janela "Transferir conversa", destino
  imediato sem aceite, motivo registrado no histórico.
- **Blip** (2ª passada, visão geral do Blip Desk): transferir cria um ticket novo encaminhado à **equipe** (fila FIFO; qualquer
  atendente online pega); o ticket novo não leva as etiquetas. Pessoa nomeada, aceite e observação não documentados ali.
- **Zenvia, Digisac**: NÃO lidos (artigos sem corpo, manual falhou). Só trechos de busca: Zenvia transfere para agente ou departamento
  (com motivo, não confirmado); Digisac trata "transferir chamados" como permissão por usuário (não confirmado). Não usados para decidir.

Conclusão: o formato "setor → pessoa opcional filtrada" (Freshdesk) é o único que casa com "mudar setor e pessoa numa ação só";
a nota junto da transferência quase ninguém documenta — nós já temos e mantemos.

## Approaches

1. **Painel inline com Setor + Pessoa opcional + Nota (ESCOLHIDA pelo dono).** Reaproveita o painel atual do Transferir; a
   pessoa é filtrada pelo setor; carga ao lado do nome. Custo: um select a mais e uma ação que combina transferir + atribuir.
2. **Uma lista só com grupos "Setores" / "Pessoas"** (Zendesk/Help Scout). Descartada: uma pessoa pode estar em vários setores,
   então escolher a pessoa não diz para qual setor o ticket vai; sem busca no Flux gratuito, a lista fica longa.
3. **Menu do botão com submenu por setor** (Flux `menu.submenu`). Descartada: não cabe a nota; muitos itens; dois níveis de
   menu para a ação mais frequente.

## O que foi decidido (pelo dono)

- **Chave:** reusar `users.can_transfer` e trocar o rótulo em Configuração > Usuários de "Pode transferir tickets" para
  **"Pode transferir e tomar tickets"**. Quem edita a chave continua o que a `UserPolicy` já diz (admin todos; supervisor só atendentes).
- **Outro setor + pessoa numa ação só.**
- **Sem aceite:** a pessoa escolhida fica com o ticket na hora (em atendimento) e recebe o aviso no sino (`TicketAssigned`).
- **Carga na lista:** "Ana · 3 em atendimento".
- **Supervisores e admins em todo setor**, num grupo à parte.
- **Mudar o setor mantendo o responsável** é possível (ele aparece na lista quando o setor escolhido é outro).
- **Ticket sem setor ou em setor desativado** pode ir para uma pessoa mantendo o setor atual.
- **Formato do painel:** o esboço abaixo.

Decisões minhas (marcadas no texto): encerrar a sessão da automação quando um ticket em triagem vai direto para uma pessoa;
corrida com o painel aberto vira aviso, não erro; quem pode escolher pessoa = pode transferir e (supervisor/admin ou tem a chave);
lista exclui o responsável só no mesmo setor; supervisor membro do setor aparece só em "Supervisão"; ordem por nome.

```
Transferir para o setor   Pessoa (opcional)                    Nota (opcional, só para a equipe)
[ Vendas        ▾ ]      [ Ninguém: vai para a fila do setor ▾ ]  [                      ]  [Transferir] [Cancelar]
                           Vendas
                             Ana · 3 em atendimento
                             Bruno · 1 em atendimento
                           Supervisão
                             Carla (supervisora) · 0 em atendimento
```

## Regras de comportamento

### Quem pode (TicketPolicy)

- **Abrir o Transferir e mandar para setor** (`transfer`, sem mudança): ativo, ticket não encerrado, e (supervisor/admin, ou
  ticket em triagem `PENDENTE`, ou atendente com a chave e o ticket é dele).
- **Escolher uma pessoa** (nova habilidade, ex. `transferToPerson`): pode `transfer` **e** (supervisor/admin **ou** tem a chave).
  Ou seja: o atendente com a chave passa o ticket **dele** (ou um em triagem) para alguém; sem a chave, em triagem, só manda para setor.
  Sem essa habilidade, o campo Pessoa não aparece.
- `reassign` sai da policy (a habilidade vira a de cima). O tipo de evento `reassigned` continua existindo para o histórico.
- **Tomar** continua como está (já usa a chave).

### Lista de pessoas para o setor S

- Usuários **ativos** membros de S (grupo com o nome do setor) **+** todos os supervisores e admins ativos (grupo "Supervisão";
  quem é supervisor e membro de S aparece só em Supervisão).
- Exclui o **responsável atual** só quando o setor escolhido é o **atual** (dono decidiu). Com setor diferente, ele aparece (se
  atende esse setor) para "mudar o setor e manter a pessoa". Não exclui quem está transferindo (supervisor pode se escolher).
- **Setor atual que não recebe tickets, ou ticket sem setor** (dono decidiu): o painel mostra o setor atual (ou "Sem setor") como
  primeira opção, marcada, **válida só junto com uma pessoa** (igual ao "Passar para outra pessoa" de hoje, que não olha o status
  do setor). Sem setor: a lista de pessoas é a de hoje para ticket sem setor (todos os ativos) mais Supervisão. Sem pessoa, essa
  opção dá erro no campo setor ("Escolha um setor que recebe tickets."). Esse caso não trava setor (como o `ReassignTicket` hoje).
- Ordem por nome dentro de cada grupo. Carga = tickets `EM_ATENDIMENTO` com `assigned_user_id` = a pessoa (todos os setores),
  numa consulta só (`withCount`).
- Trocar o setor no painel reseta a pessoa para "Ninguém".

### O que acontece ao confirmar

Validação no servidor (mensagens em português): setor obrigatório e que recebe tickets (regra atual); pessoa opcional, mas,
se veio, precisa estar na lista do setor escolhido **e** o usuário precisa da habilidade de escolher pessoa — senão erro no
campo ("Essa pessoa não pode receber tickets deste setor."); nota até 500.

| Caso | Efeito no ticket | Evento | Aviso |
|------|------------------|--------|-------|
| Setor ≠ atual, sem pessoa | como hoje: fila do setor, sem dono, `AGUARDANDO` | `transferred` (de/para setor, nota) | som de fila do setor, menos o autor (hoje) |
| Setor = atual, sem pessoa, com dono | como hoje: volta para a fila do mesmo setor sem dono | `transferred` | som de fila (hoje) |
| Setor ≠ atual, com pessoa | setor novo **e** dono = pessoa, `EM_ATENDIMENTO`, numa transação | **um** `transferred` com `to_user` e nota | só `TicketAssigned` para a pessoa (sem som de fila) |
| Setor ≠ atual, pessoa = responsável atual | só muda o setor; dono e `EM_ATENDIMENTO` ficam | **um** `transferred` com `to_user` e nota | nenhum (ela já tinha o ticket) |
| Setor = atual, com pessoa | só troca o dono (`EM_ATENDIMENTO`); **não** passa pela fila | `reassigned` com nota | `TicketAssigned` |
| Nada muda (mesma pessoa/setor, encerrado) | nada | nenhum | aviso "Não foi possível transferir: …" (como hoje) |

- Ticket em triagem (`PENDENTE`) com pessoa: o relógio de SLA começa como na transferência de hoje (`waiting_since` = agora) e o
  ticket vai direto para `EM_ATENDIMENTO` com a pessoa. **Decisão minha (builder check):** hoje a transferência humana NÃO
  encerra a `BotSession` (fica `ACTIVE`; só `BotEntry::humanTookOver` a marca `ABANDONED` com `bot_abandoned`). No caso com
  pessoa, a sessão ativa é encerrada pelo mesmo caminho do `humanTookOver` (`ABANDONED` + `bot_abandoned`), na mesma transação,
  para que um `handoff`/`deliver` do bot em paralelo não chame o `TransferTicket` e apague o dono recém-escolhido. Teste obrigatório:
  o bot não desfaz a atribuição. O caso sem pessoa continua como hoje.
- A atribuição combinada não pode deixar o ticket visível "na fila sem dono" entre os dois passos (mesma transação; um só
  `TicketUpdated` no fim é o desejável).
- **Decisão minha (builder check):** se outra pessoa mudou o ticket depois de o painel abrir (assumiu, encerrou, tomou, ou a pessoa
  escolhida virou a responsável), o resultado é o **aviso** ("Não foi possível transferir: …"), nunca 403 nem erro de campo. Ordem:
  conferir se o usuário ainda pode transferir e se o ticket ainda está aberto (senão aviso e fecha o painel), depois validar os campos,
  e a ação devolve falso quando nada muda (aviso). O erro de campo fica só para entrada inválida de verdade (pessoa que não atende o
  setor escolhido, setor que não recebe sem pessoa).

### Linha do tempo e auditoria

- `transferred` com `to_user`: "transferiu de Vendas para Financeiro · para Ana · nota".
- `reassigned` passa a mostrar a nota quando houver: "reatribuiu para Ana · nota".
- `TicketEventText` ("Transferido", "Reatribuído") não muda.

### Tela

- Cabeçalho: botão **Transferir** (já existe, `data-testid="header-transfer"`) aparece para quem pode `transfer`.
- Menu ⋯: some o "Passar para outra pessoa"; fica o "Não fecha sozinho" (o menu continua mesmo com um item).
- Painel: setor (`wire:model.live`, pré-marcado com o setor atual, ou "Escolha o setor" quando o ticket não tem setor),
  pessoa (só para quem pode escolher; primeira opção "Ninguém: vai para a fila do setor"; `flux:select.group` por grupo), nota,
  **Transferir** (primary) e **Cancelar** (subtle) — todos `size="sm"`, numa linha que quebra antes de sumir.
- Painel `reassign`, propriedade `reassignUserId`, método `Inbox::reassign` e `TicketPanel::reassign/reassignRules/
  REASSIGN_MESSAGES/candidates` saem ou se fundem no transferir.
- Banner da triagem ("Você pode ler e transferir.") continua.
- Configuração > Usuários: rótulo da chave "Pode transferir e tomar tickets" (e, se houver texto de ajuda, "Transferir para outro
  setor ou colega e tomar o ticket de um colega do mesmo setor.").

## Testes a mexer (não exaustivo)

`InboxHeaderTest`, `InboxRoutingTest` (403 do reassign vira: atendente sem chave não escolhe pessoa), `RoutingActionsTest`,
`InboxPanelSelectsTest`, testes da `TicketPolicy`, `TicketTimelineTest`, `UsersPageTest` (rótulo), `DisparosTest`/`WaitingSinceTest`
(alertas e relógio no caso combinado).

## Deixado para quem constrói

- Se a combinação vira uma ação nova (ex. `HandOverTicket`) ou um parâmetro do `TransferTicket`; a forma de garantir um só
  `TicketUpdated`.
- Nome da habilidade nova na policy.
- Texto exato das mensagens de erro além das citadas.
- DESIGN.md: atualizar o que ele descrever do cabeçalho/painéis da conversa, no mesmo commit da mudança.
