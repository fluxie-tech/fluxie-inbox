# 04 · Ideias aprovadas: tarefas de código

As sete ideias foram aprovadas e cada uma é uma PR separada. Siga a ordem: as primeiras são as mais baratas e as que mais rendem para o atendente.

Os arquivos citados existem hoje no repositório. Antes de mudar qualquer um, leia o arquivo inteiro, porque os nomes de método podem ter mudado. Os testes seguem o `CLAUDE.md`: um por comportamento, com cenários em data provider, conferindo estado, banco ou evento.

---

## 1. Desfazer por alguns segundos depois de transferir ou encerrar

**Por quê:** clique errado é comum no fim do expediente, e desfazer custa menos que mais um diálogo de confirmação.

**Comportamento**

- Depois de transferir ou encerrar, o toast mostra “Desfazer” por 6 s, com pausa enquanto o mouse ou o foco do teclado estiver nele (decisão do dono, 12/12, WCAG 2.2.1). O prazo no servidor é de 60 s, para cobrir a pausa; a recusa por evento, mensagem ou nota posterior continua protegendo o ticket.
- Desfazer volta o ticket exatamente como estava: status, setor, responsável, `closed_*`, `close_reason_id`, `close_summary` e a sessão da Automação (`BotSession`), quando o encerramento a fechou.
- O desfazer **não** vale se, depois da ação, o ticket recebeu mensagem, mudou de novo ou outra pessoa mexeu nele. Nesses casos aparece o toast “Não dá mais para desfazer: o ticket mudou.”
- O desfazer grava o evento `undone` (o original não é apagado) e entra na Auditoria como “desfez a transferência” ou “desfez o encerramento”.

**Onde**

- `app/Services/Inbox/TicketPanel.php`: `transfer()` e `close()` passam a devolver o id do `TicketEvent` criado, com um retrato do estado anterior em `payload['before']`.
- `app/Actions/Inbox/CloseTicket.php`: no evento `closed`, inclui `before`. Novo `app/Actions/Inbox/UndoTicketChange.php`, que trava o ticket e confere três coisas: que o último evento é o desfeito, que se passaram até 60 s e que o ator é o mesmo. Só então restaura.
- `app/Livewire/Inbox/Inbox.php`: guarda `lastUndoableEventId` e cria o método `undo()`. O toast leva a ação (Flux toast com botão).
- Política: `TicketPolicy::undo` (só quem fez).

**Testes**

- Desfaz a transferência e o encerramento: o estado volta e o evento `undone` é gravado.
- Recusa o desfazer em três cenários: prazo vencido, mensagem nova depois da ação, ator diferente.

## 2. Reabrir ticket encerrado com o mesmo protocolo

**Por quê:** o cliente que volta minutos depois não vira dois atendimentos nos Relatórios.

**Comportamento**

- No ticket encerrado, a faixa `ok` ganha o botão “Reabrir”. Ele aparece se o ticket foi encerrado há até 24 h (valor em Configuração › Encerramento automático, “Reabrir até N horas”) **e** o contato não tem ticket aberto mais novo.
- Reabrir faz:
  - status `em_atendimento`;
  - responsável: quem reabriu;
  - limpa `closed_at`, `closed_reason`, `close_reason_id` e `close_summary`;
  - grava o evento `reopened` com o motivo anterior no `payload`.
- Mensagem do cliente que chega até N horas depois do encerramento continua abrindo ticket novo, como hoje. A reabertura é sempre manual, para não mudar regra de SLA sem ninguém ver.
- Relatórios: um ticket reaberto conta uma vez, e o tempo de atendimento soma os dois trechos.

**Onde**

- Novo `app/Actions/Inbox/ReopenTicket.php`. Ele trava o ticket e confere janela e unicidade.
- `TicketPolicy::reopen`.
- `Inbox.php::reopen()`.
- `app/Services/Reports/AttendanceReport.php`: considera `reopened`.
- `app/Settings/AutoCloseSettings.php`: campo `reopenHours` (padrão 24; 0 desliga).

**Testes**

- Reabre dentro da janela.
- Recusa: fora da janela, com ticket mais novo aberto, sem permissão.
- O relatório conta uma vez.

## 3. Atalhos J/K e E na Fila

**Por quê:** quem atende o dia todo ganha segundos em cada ticket sem tirar a mão do teclado.

**Comportamento**

- Os atalhos só valem com o foco fora de campo de texto, e não funcionam com Ctrl, Alt ou Meta apertados:

  | Tecla | Ação |
  |---|---|
  | J | Próximo ticket da lista visível |
  | K | Ticket anterior |
  | E | Abre o diálogo Encerrar |
  | A | Assumir |
  | R | Foca o compositor |
  | ? | Mostra a lista de atalhos |

- Atalho que não se aplica (por exemplo, E em ticket encerrado) não faz nada e não dá erro.
- Os atalhos aparecem nos tooltips dos botões (“Encerrar · E”) e na tela “?”.
- Configuração pessoal: interruptor “Atalhos de teclado” em Minha conta › Aparência, ligado por padrão.

**Onde**

- Novo `resources/js/queue-keys.js`, registrado em `app.js`. Ele reusa o padrão de `command-palette.js` (um único `keydown` no documento) e respeita `escape-consumer.js`.
- Para abrir um ticket, usa o mesmo caminho do clique (`open-ticket.js`). Para assumir e encerrar, dispara as ações Livewire já existentes.
- Preferência em `users` (`keyboard_shortcuts` boolean).

**Testes**

- Só o da preferência salva. O comportamento de teclado é JS: um teste de unidade das funções puras em `queue-keys.js`, no mesmo formato que `command-palette.js` usa hoje.

## 4. Ações no Ctrl+K

**Por quê:** um lugar só para tudo, em vez de caçar no menu.

**Comportamento**

- Novo grupo “Ações”, filtrado pelo texto digitado:
  - Nova conversa (preenche o telefone se o texto for número);
  - Ir para (Fila, Contatos, Histórico, Equipe, Relatórios, Automação, Auditoria, Configuração › …, respeitando o papel);
  - Assumir e Encerrar o ticket aberto, quando houver;
  - Trocar tema.
- Ordem dos grupos: Tickets por protocolo exato, depois Contatos, depois Ações.

**Onde**

- `app/Livewire/Search/*` (componente da paleta) e `resources/views/livewire/search/palette.blade.php`.
- A lista de ações fica numa classe `App\Services\Search\PaletteActions`, que filtra por papel com as mesmas políticas das rotas.
- `command-palette.js` já trata navegação e Enter.

**Testes**

- Cada papel vê só as ações permitidas.
- O texto numérico vira “Nova conversa com (16) …”.

## 5. Cor de destaque escolhida pelo administrador

**Por quê:** reforça a cara do cliente sem quebrar o contraste medido.

**Comportamento**

- Em Configuração › Empresa, “Cor do sistema” oferece quatro paletas: **Oceano** (padrão), **Índigo**, **Roxo** e **Fúcsia** (origem: as cores de destaque do Flux, paleta do Tailwind 4). A escolha é feita em cartões com prévia (botão primário, bolha da equipe, selo de não lidas) nos dois temas.
- Não existe cor livre, porque cada paleta tem pares medidos.
- A paleta só troca `accent`, `accent-hover`, `accent-content`, `accent-foreground`, `accent-soft`, `bubble-out` e `quote` (mais `bot` e `bot-soft`, regra abaixo). Estado, `read`, etiquetas e gráficos não mudam. As miniaturas do Tema (Aparência) usam a cor da empresa.
- **Respostas do dono (12/12):** quatro cartões (P1); ciano do documento na Automação das três cores novas (P2); sem aviso pelo Reverb (P3).
- **Grava ao escolher.** Quem escolhe vê a cor (e a `theme-color` do navegador) mudar na hora, sem recarregar; os demais usuários veem na próxima navegação ou recarga. Não há aviso pelo Reverb.
- **Automação.** Nas três cores novas, `bot`/`bot-soft` passam para o ciano (`#0A6C7D` / `#E0F3F6` no claro, `#4FD0E0` / `#0E2C33` no escuro), para a bolha da Automação não se confundir com a cor de ação. No Oceano segue o violeta.
- **Recusadas** (distância perceptual medida, ver `docs/redesenho/arquivo/plan.md`): vermelho, laranja, âmbar, amarelo, lima, verde, esmeralda e rosa (viram estado: erro, aviso, ok); céu, ciano e verde-azulado (colidem com o tique de lida `read` ou com o Oceano); Violeta, a 0,044 do Roxo (quase igual).

**Valores** (claro / escuro), todos com contraste medido em `ThemeTokensTest`:

| Paleta | `accent` | `accent-hover` | `accent-content` = `quote` | `accent-foreground` | `accent-soft` | `bubble-out` |
|---|---|---|---|---|---|---|
| Oceano | `#1763D1` / `#6FA8FF` | `#1354B5` / `#8AB9FF` | `#1450AB` / `#8DBBFF` | `#FFFFFF` / `#06172F` | `#E3EEFF` / `#14284A` | `#DDEBFF` / `#1B3358` |
| Índigo | `#4F39F6` / `#7C86FF` | `#432DD7` / `#A3B3FF` | `#432DD7` / `#A3B3FF` | `#FFFFFF` / `#1E1A4D` | `#E0E7FF` / `#1A1B3D` | `#E0E7FF` / `#24255C` |
| Roxo | `#9810FA` / `#C27AFF` | `#8200DB` / `#DAB2FF` | `#8200DB` / `#DAB2FF` | `#FFFFFF` / `#3C0366` | `#F3E8FF` / `#2A0F4B` | `#F3E8FF` / `#3A195F` |
| Fúcsia | `#C800DE` / `#ED6AFF` | `#A800B7` / `#F4A8FF` | `#A800B7` / `#F4A8FF` | `#FFFFFF` / `#4B004F` | `#FAE8FF` / `#330D3E` | `#FAE8FF` / `#481855` |

**Onde**

- `app/Enums/AccentPalette.php`; `App\Settings\CompanySettings::accentPalette()` (ausente ou inválido volta ao Oceano); painel em `app/Livewire/Settings/Company.php` e `company.blade.php`.
- O layout põe `data-accent` no `<html>`; `resources/js/accent-color.js` aplica a troca na hora. Páginas de erro, restauração e `welcome` ficam Oceano.
- `app.css` tem `[data-accent="x"]` e `.dark[data-accent="x"]` para cada paleta, em `@layer theme`.

**Testes**

- A setting é salva, o valor fora da lista é recusado e o evento `accent-changed` sai com a paleta.
- `ThemeTokensTest` mede os pares de cada uma das quatro paletas.

## 6. Aviso “Conectado de novo” depois de reconectar

**Por quê:** fecha o ciclo da faixa âmbar e tranquiliza quem viu o problema.

**Comportamento**

- Quando o tempo real volta depois de “Reconectando”, a faixa vira `ok`: “Conectado de novo. As mensagens estão em dia.” Ela some em 4 s, ou na hora com reduced-motion e sem animação.
- O mesmo vale para o WhatsApp: ao sair de desconectado, a faixa vira “WhatsApp conectado de novo” por 4 s.
- O leitor de tela anuncia uma vez (`role="status"`).
- O aviso só aparece se a faixa de problema foi mostrada. Uma oscilação curta, que nem chegou a mostrar a faixa, não gera aviso.

**Onde**

- `resources/js/echo.js`, no `state_change`, que já distingue “Reconectando”.
- `resources/views/livewire/alerts/banner.blade.php`, com uma variante `ok` temporária.
- `alert-dismiss.js`, para sumir sem tirar do DOM a região de leitor de tela.

**Testes**

- Só o do evento de canal reconectado no servidor, se ele for novo. O resto é JS e visual.

## 7. Tempo médio de resposta do setor na mensagem da Automação

**Por quê:** o cliente sabe quanto vai esperar e manda menos “?”.

**Entregue**

- Nova variável `{{espera}}` ("Tempo de espera do setor") nos textos da Automação, resolvida em `BotRun::vars()` (`waitText`) e listada pelo "Inserir variável" e pelas dicas do editor. O validador barra pergunta que guarde a resposta em `espera` (como nas demais variáveis do sistema).
- **Regra da conta** (`AttendanceReport::medianFirstResponse(?Sector, CarbonInterval)`): mediana, em segundos de expediente (com feriados), da primeira resposta humana dada nas últimas 2 horas. Só entram tickets com `first_wait_started_at`, sem importados, do setor (`null` = a empresa inteira, Fila geral incluída). Amostra de 0 s (resposta dada com a empresa fechada) fica fora; menos de 3 amostras (`MIN_SAMPLES`) dá `null`.
- **Resposta humana por lista positiva:** `MessageOrigin::countsAsHumanReply()` é verdadeiro só para `PAINEL` e `FORA_DO_PAINEL`. Mensagem da Automação não marca `first_human_reply_at`, nem no SLA nem nos relatórios. A IA, quando vier, exige mais que o enum: `PanelEcho::match` (só casa ecos `PAINEL` e `BOT`) e `StoreInbound::recordActivity` (chama `recordOutbound` por `fromMe`) também precisam olhar a origem, senão o eco da IA vira `FORA_DO_PAINEL` e conta como humano.
- **Texto** (`Vars::wait`, arredonda para cima, nunca promete menos que a mediana): até 60 s "cerca de 1 min"; até 300 s "cerca de 5 min"; 600 s "cerca de 10 min"; 900 s "cerca de 15 min"; 1800 s "cerca de 30 min"; 3600 s "cerca de 1 hora"; acima "mais de 1 hora". Sem dados e aberto: "em breve". Fechado: "a partir de {próxima abertura}" (o número é ignorado), ou "em breve" se não houver rótulo. Aberto, mas com a mediana (em expediente) atravessando o fechamento (`BotEffects::closesWithin`, às 17:55 ou antes do almoço): também "a partir de {próxima abertura}", porque a resposta só viria depois. Nunca sai "0 min".
- **Setor:** o escolhido no menu de setores (sessão `setor_id`); sem escolha, a empresa inteira. O aviso de encaminhamento usa o setor entregue.
- **Cache de 60 s no efeito de produção** (`LiveEffects::firstResponseMedian`, que usa `LiveQueue::firstResponseMedian`; Redis em produção, chave `espera:{id|todos}`), e não no relatório: só o número fica em cache ("sem dados" também), então mudar o horário ou cadastrar feriado vale na hora. O `SimulatedEffects` calcula direto, sem cache, para o simulador continuar sem gravar nada.
- **Simulador:** mostra o valor real de agora (lê o banco, não grava); o relógio do simulador decide aberto ou fechado; sem respostas recentes mostra "em breve".
- **Modelo da Distribuidora** (`Distribuidora::route`): "Certo! Seu protocolo é {{protocolo}}. Você entrou na fila. Tempo de resposta agora: {{espera}}." Workflows já criados a partir do modelo não mudam. O "Atendimento padrão" (`DefaultWorkflow`), que o assistente instala, também avisa a espera do setor escolhido: "Você entrou na fila de {{setor}}. Tempo de resposta agora: {{espera}}." (só instalação nova; decisão da sessão, a confirmar).

**Decisões (P1 a P3), da sessão por falta de resposta do dono em 2 h; a confirmar, reversíveis**

- P1: antes de escolher o setor, vale a empresa inteira; o aviso do modelo não nomeia o setor.
- P2: arredondar para cima.
- P3: o simulador mostra o valor real, sem exemplo fixo.

**Testes**

- `MessageOriginTest` (todos os casos), `AttendanceReportTest` (a regra), `VarsTest` (degraus e bordas), `LiveEffectsTest` (cache), `BotSimulatorTest` e `BotSimulatorReadOnlyTest`, `FlowValidatorTest` e `SegmentTemplatesTest` (aviso renderizado em cada ramo).
