# Aviso fora do horário em conversa aberta, ordem da Fila e ajustes (02/12/2026)

Branch `feat/fora-do-horario-e-ordem-da-fila`. Sete partes independentes numa leva, decididas com o dono em 02/12.

## Por quê

- Na production um cliente escreveu 2 minutos depois do fim do expediente numa conversa já com a equipe e ficou sem resposta
  nenhuma. O aviso automático de hoje (`App\Services\Inbox\AfterHoursReply`) só vale para número **sem** automação e antes da
  primeira resposta humana.
- A Fila põe no topo um ticket em que o atendente falou por último e o cliente sumiu há dias (a ordem usa a última mensagem do
  cliente como se fosse espera). O dono quer também poder ver a Fila "ao contrário": quem falou por último em cima.
- Cadastro de feriado à mão não deixa escolher o tipo (sempre "Cadastrado à mão").
- Os seletores do Encerrar, Transferir e Nova conversa oferecem o texto de instrução ("Motivo do encerramento", "Escolha o setor")
  como opção escolhível, o que confunde quem opera (print do dono, `Captura de tela 2026-12-02 095154.png`, não commitar).
- Dois menores de `docs/superpowers/menores-pendentes.md` (Google) e a coluna morta `tickets.close_outcome`.

## Objetivos

1. Aviso fora do horário também em conversa aberta já entregue à equipe, sem repetir.
2. Fila com duas ordens, trocadas por botão no topo da Fila e lembradas por pessoa; a ordem atual corrigida.
3. Tipo do feriado escolhido no cadastro à mão e trocável depois.
4. Texto de instrução dos seletores não escolhível.
5. Menores do Google resolvidos (um com código, um fechado sem código).
6. `tickets.close_outcome` removida.

**Fora:** pesquisa de satisfação pós-Encerrar (próxima leva, memória `pesquisa-satisfacao-pos-encerrar`); erro 500 no
reinício (baixa prioridade); nome e sobrenome separados no Google.

**Anti-objetivos:** o aviso nunca pode sair duas vezes no mesmo fechamento, nem falar por cima de um atendente que está
conversando com o cliente depois do expediente; trocar a ordem da Fila nunca muda o que cada um vê (só a ordem).

## Abordagens (escolhidas pelo dono)

### Repetição do aviso
- **A. Uma vez por período fechado** — ESCOLHIDA. Sai na primeira mensagem do cliente depois do fechamento; volta a valer no
  próximo fechamento (outra noite, fim de semana, feriado).
- B. Uma vez a cada 24 h (Chatwoot ~1/dia, ActiveCampaign 24 h): fim de semana longo repete.
- C. Uma vez por ticket: ticket fica aberto dias, a segunda noite fica sem aviso.

Também escolhido: **não sai se alguém da equipe mandou mensagem na conversa nos últimos 5 minutos** (como o Chatwoot).

### Como saber que é outro período fechado
- **Pelo último evento `after_hours_reply` do ticket + `BusinessHours::businessSecondsBetween(evento, agora) > 0`** — ESCOLHIDA
  (minha recomendação, aceita): se houve expediente entre o último aviso e agora, é outro fechamento. Sem coluna nova; a linha do
  tempo já guarda o evento.
- Coluna `after_hours_replied_at` no ticket: mais direta, duplica o que o evento já guarda.

### Ordem da Fila ("Mais recente")
- **Pela última mensagem do cliente** (`last_inbound_at`) — ESCOLHIDA pelo dono. Resposta do atendente não mexe na ordem.
- Última mensagem de qualquer lado (WhatsApp; DeskcommCRM nas listas fora da fila): o atendente respondendo levaria a conversa
  ao topo, o que o dono não quer.
- Inverso exato da espera (DeskcommCRM `ordem_fila=recentes`): o cliente que espera há 2 h e escreve de novo ficaria embaixo.

### Onde guardar a escolha da ordem
- **Coluna no `users`, igual a `queue_density`** (Compacto/Confortável) — ESCOLHIDA. Botão no topo da Fila (dono escolheu o botão,
  não o menu do usuário).
- Parâmetro na URL: não lembraria na próxima entrada.

## Desenho

### 1. Aviso fora do horário (`AfterHoursReply`)

Quando a mensagem do cliente chega (`AnnounceInbound`, depois do commit, ao vivo ou recuperada ainda fresca — sem mudança aí):

- **Vale para:** mensagem de entrada do contato (`direction IN`, `origin CONTATO`), chave `after_hours_enabled` ligada, mensagem
  fresca (regra `FRESH_SECONDS` atual), enviada fora do expediente (`BusinessHours::isOpen` falso), ticket não encerrado.
- **Canal com automação:** só quando o ticket **não** está `PENDENTE` (o fluxo conduz a conversa em triagem; o bloco Condição
  dele já trata o fora do horário). Ou seja, `AGUARDANDO` ou `EM_ATENDIMENTO`.
- **Canal sem automação:** passa a seguir a mesma regra nova (decisão minha, por coerência): deixa de valer "só antes da primeira
  resposta humana, uma vez por ticket" e passa a valer "uma vez por período fechado + 5 minutos". Hoje esse caso não existe na
  production (que tem automação), mas o comportamento fica um só.
- **Não repetir:** procura o último `TicketEvent` `after_hours_reply` do ticket. Sem nenhum → pode sair. Com um → só sai se
  `businessSecondsBetween(evento->created_at, mensagem->sent_at) > 0` (o expediente abriu entre os dois). Sem faixa de horário
  cadastrada, `isOpen` é sempre verdadeiro e nada sai (como hoje).
- **A automação já avisou neste fechamento** (dono, 02/12): se uma mensagem automática do fluxo (`direction OUT`, `origin BOT`,
  enviada pela sessão do bot) saiu no ticket depois da última abertura do expediente — `businessSecondsBetween(sent_at dela,
  mensagem->sent_at) === 0` — o aviso não sai. Caso real: 20h o fluxo diz "estamos fechados" e entrega à fila; 20h05 o cliente
  escreve de novo → nada; no próximo fechamento o aviso volta a valer. O sinal exato que distingue mensagem do fluxo de outras
  mensagens `BOT` (aviso/despedida do encerramento automático, o próprio aviso fora do horário) fica com o builder; o aviso do
  encerramento automático **não** conta como "já avisado".
- **5 minutos:** não sai se há mensagem de saída humana no ticket com `sent_at` nos últimos 5 minutos antes da mensagem do cliente:
  `direction OUT` e `origin` `PAINEL` ou `FORA_DO_PAINEL` (resposta pelo celular também conta, regra do SLA). Resposta automática
  (`BOT`) não conta.
- **Corrida:** a checagem do evento continua dentro da transação com `lockForUpdate` do ticket (como hoje), para duas mensagens
  seguidas não gerarem dois avisos.
- **O que sai:** o mesmo texto de Configuração > Horário (`after_hours_message`, `{{horario}}`, `{{proximo_horario}}`), a mesma
  mensagem `BOT` com `autoReply: true` (não zera SLA nem conta como resposta humana), o mesmo evento `after_hours_reply` na linha
  do tempo. Nada novo na tela de Configuração, mas o texto de ajuda de `business-hours-page.blade.php:4` ("Enviada uma vez por
  ticket, só quando o cliente escreve primeiro e ninguém da equipe respondeu") fica falso e é reescrito para a regra nova
  (uma vez por período fechado, também em conversa aberta, não quando alguém respondeu há menos de 5 min).
- **Não muda:** o bot e `BotEntry` continuam sendo chamados depois, como hoje.

### 2. Ordem da Fila

- Enum novo `QueueSort` (`urgente`, `recente`), coluna `users.queue_sort` string(20) default `urgente` (migração aditiva, default
  no model como `queue_density`). Cada pessoa tem a sua; o padrão de todo mundo é "Mais urgente".
- **Mais urgente (corrigida):** dentro de cada seção, primeiro quem espera resposta humana (`waiting_since` não nulo), do mais
  antigo para o mais novo (`waiting_since` asc); depois quem não espera (a vez é do cliente), pela última mensagem do cliente
  mais recente primeiro (`coalesce(last_inbound_at, opened_at)` desc); desempate `id`. Sem divisória visual nova.
- **Mais recente:** `coalesce(last_inbound_at, opened_at)` desc, desempate `id` desc. Só mensagem do cliente move o ticket.
- As seções continuam: Aguardando no topo, Em atendimento, "Na automação · N" recolhida no fim; a ordem vale dentro de cada uma
  (a separação por seção é feita em `TicketQueueQuery::snapshot` pelo `status` sobre a lista já ordenada).
- A ordem vale em todas as abas abertas (Todos, Aguardando, Meus) e com busca/etiqueta. A aba Encerrados não muda (por
  `closed_at`). O resumo do dia (`QueueOverview::summary`, "próximo a atender") não muda.
- **A hora do card não muda** (`waiting_since ?? last_inbound_at ?? opened_at`): é o sinal de SLA (decisão minha).
- **Botão:** no cabeçalho da Fila, alterna "Mais urgente" / "Mais recente"; grava na hora e a lista se redesenha. Segue
  `docs/ui-botoes.md` (sm 32 px; ícone com `aria-label` e dica no hover); sem atalho de teclado (regra do dono). Visual exato
  conferido no navegador em 720p, 1080p e 2K, claro e escuro.

### 3. Feriados

- No cadastro à mão (`App\Livewire\Settings\Holidays::addHoliday`), campo **Tipo** com Nacional, Estadual, Municipal,
  Facultativo e "Da empresa" (o `HolidayKind::MANUAL`, cujo rótulo muda de "Cadastrado à mão" para "Da empresa"; o valor no
  banco continua `manual`). Padrão do campo: "Da empresa" (comportamento de hoje).
- Facultativo entra com `closes = false`, os outros com `true`, igual à importação. O liga/desliga "a empresa fecha" de cada
  linha continua como está.
- Na lista, o tipo de cada feriado é trocável (seletor na linha). Trocar o tipo **não** mexe no "fecha" (a pessoa já pode ter
  ajustado à mão) — decisão minha.
- Só admin, como o resto da tela. Validação: o tipo precisa ser um `HolidayKind`.

### 4. Texto de instrução dos seletores

Trocar a primeira `flux:select.option value=""` pelo atributo `placeholder` do `flux:select` (o Flux instalado gera
`<option value="" disabled selected class="placeholder">`) em:
- `inbox.blade.php` "Motivo do encerramento" (painel Encerrar) e "Escolha o setor" (painel Transferir — este select tem dois
  ramos: com `$currentOutside` a primeira opção é "{setor} (atual)" e não há texto de instrução, então o `placeholder` é
  condicional, `null` nesse ramo);
- `new-conversation.blade.php` "Escolha o canal" e "Escolha o setor".

Não mudam os vazios que são escolha de verdade: "Todos", "Todas", "Todos os setores", "Ninguém: vai para a fila do setor",
"Automático (o administrador mais antigo)". Conferir que o `wire:model` com valor vazio/nulo continua mostrando o texto de
instrução e que a validação de obrigatório segue igual.

### 5. Menores do Google

- **`PullFromGoogleJob` / `GoogleBatch::parse`:** item do `people:batchGet` com erro **permanente** passa a valer como "nada a
  ler" (vira `null`, como o 404/código 5), e o job marca `google_pulled_at`, parando de voltar ao começo de toda passada. Erro
  passageiro (códigos gRPC 1, 2, 4, 8, 10, 13, 14 e o `httpStatusCode` 429/5xx) continua fora do mapa e tenta de novo. Pessoa
  sem `resourceName` (hoje fora do mapa) também vira `null`. `batchGet` só é usado por esse job (conferido). O nome exato dos
  códigos fica com o builder, com teste por código.
- **`ContactToPerson::names` (`unstructuredName`):** **fechado sem código** — o dono decidiu (02/12) trabalhar só com o nome, sem
  sobrenome. Sai de `menores-pendentes.md` com essa nota.

### 6. Remover `tickets.close_outcome`

- Migração nova: (1) refaz a cópia — `tickets` com `close_reason_id` nulo e `close_outcome` num dos slugs antigos recebem o motivo
  correspondente (por nome em `close_reasons`, como a migração `2026_11_26_000001_create_close_reasons`); eventos `closed` com
  `outcome` e sem `close_reason_id` no payload ganham o `close_reason_id`; (2) apaga a coluna, com o marcador `// contract: <motivo>`
  exigido por `.github/scripts/migration-guard.mjs`.
- Motivo antigo que não existir mais em `close_reasons` (renomeado/apagado pelo admin): o ticket fica sem motivo (não inventa).
- `down()`: recria a coluna nullable (o dado não volta; aceitável, a coluna já está morta).
- `tests/Feature/Models/CloseReasonsMigrationTest.php` (`test_a_migracao_liga_os_tickets_e_os_eventos_antigos_ao_motivo`) faz
  rollback/migrate da migração antiga, cujo `up()` lê `close_outcome`, e grava a coluna direto: com a nova aplicada, quebra. O
  teste antigo passa a recriar a coluna nullable antes de rodar a antiga; a nova ganha teste próprio (preenche, apaga, e
  rollback seguido de migrate). Em banco do zero a antiga roda antes da nova, sem problema.
- Production: a coluna não é lida nem gravada pelo código desde a v0.2.0 (conferido 02/12); o dono autorizou remover.

### 7. Silenciar o alarme do SLA de um ticket (acrescentado em 02/12, dono)

Por quê: quando o atendente sabe que a resposta vai passar dos 15 min (o cliente pediu algo demorado), o alarme repetido do
SLA estourado (faixa "SLA estourado: N" + som em laço em `resources/js/alerts.js` enquanto a faixa existe) incomoda sem ajudar.

Decisões do dono (02/12):
- **Por ticket**, e o botão **só aparece depois que o SLA estourou** (`slaState() === 'estourou'`), nunca antes.
- **Todo mundo para de ouvir** o som desse ticket (responsável, supervisores, admin).
- **Vale até a próxima resposta**: se o cliente escrever de novo depois de respondido e o SLA estourar outra vez, o alarme volta.
- **Botão no menu ⋯ da conversa**, junto do "Não fecha sozinho": "Silenciar alarme do SLA"; com ele ligado, o mesmo item desfaz.

Desenho (minhas decisões, no molde do "Não fecha sozinho" / `PauseAutoClose`):
- Coluna `tickets.sla_alarm_muted_at` (timestamp nullable, aditiva). O ticket está silenciado quando
  `sla_alarm_muted_at !== null && sla_due_at !== null && sla_alarm_muted_at >= sla_due_at`. Um novo ciclo de espera tem `sla_due_at`
  novo, posterior ao silêncio, então o alarme volta sozinho, sem precisar limpar a coluna nos vários lugares que zeram o SLA.
- `AlertRecipients::breachedFor` deixa de contar os silenciados: a faixa "SLA estourado: N" conta só os que tocam, e sem nenhum
  a faixa e o som param. O card continua com o tempo em vermelho (o atraso é verdade) e ganha um ícone de alarme silenciado
  (`bell-slash`) ao lado do cadeado, com texto acessível "Alarme do SLA silenciado". A notificação única do momento do estouro
  continua (é ela que "faz barulho" antes do silêncio).
- Quem pode: quem pode encerrar o ticket (mesma regra do "Não fecha sozinho"). Ticket encerrado ou SLA não estourado: recusa sem
  erro (o item nem aparece).
- Linha do tempo e Auditoria: eventos `sla_alarm_muted` ("Alarme do SLA silenciado") e `sla_alarm_unmuted` ("Alarme do SLA
  religado"), com quem fez. `TicketUpdated` depois da mudança, para as outras telas tirarem o ticket da faixa.

## Restrições

- Laravel 13, Livewire 4.4, Flux 2 free; PostgreSQL 18. Testes com Redis no portão 7 (sem `travel()` para TTL).
- Migrações aditivas, exceto a 6 (contract com marcador).
- DESIGN.md atualizado no mesmo commit quando a mudança altera o descrito (Fila, botões, feriados).
- Sem atalhos de teclado.

## Fica com o builder

- Nomes de métodos e onde quebrar `AfterHoursReply` (a classe já está perto dos limites do PHPMD).
- SQL exato das duas ordens (`orderByRaw` com `nulls last` onde precisar) e índice, se a consulta pedir.
- Ícone e texto curto do botão de ordem, dentro de `docs/ui-botoes.md`.
- Ordem das tarefas no plano (sugestão: 4, 6, 5, 3, 1, 2).
