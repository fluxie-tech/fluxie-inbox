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

- Em Configuração › Empresa, “Cor do sistema” oferece três paletas aprovadas: **Oceano** (padrão), **Violeta** e **Amora**. A escolha é feita em cartões com prévia (botão primário, bolha da equipe, selo de não lidas) nos dois temas.
- Não existe cor livre, porque cada paleta tem pares medidos.
- A escolha vale para todos e só troca `accent`, `accent-hover`, `accent-content`, `accent-foreground`, `accent-soft`, `bubble-out` e `quote`. Estado e Automação não mudam.

**Valores** (claro / escuro), todos com contraste medido:

| Paleta | `accent` | `accent-hover` | `accent-content` | `accent-foreground` | `accent-soft` | `bubble-out` |
|---|---|---|---|---|---|---|
| Oceano | `#1763D1` / `#6FA8FF` | `#1354B5` / `#8AB9FF` | `#1450AB` / `#8DBBFF` | `#FFFFFF` / `#06172F` | `#E3EEFF` / `#14284A` | `#DDEBFF` / `#1B3358` |
| Violeta | `#5B3FD9` / `#A28EFF` | `#4E33C7` / `#B3A2FF` | `#4A2DC2` / `#BBACFF` | `#FFFFFF` / `#160E3A` | `#ECE8FD` / `#2D2552` | `#EAE5FF` / `#2E2858` |
| Amora | `#B0245C` / `#FF8FB8` | `#951C4D` / `#FFA9C8` | `#951C4D` / `#FFA9C8` | `#FFFFFF` / `#3A0A1E` | `#FBE6EE` / `#3F1A2B` | `#FBE3EC` / `#47243A` |

Com Violeta, `bot` e `bot-soft` mudam para o ciano anterior: `#0A6C7D` / `#E0F3F6` no claro e `#4FD0E0` / `#0E2C33` no escuro. Assim a Automação não se confunde com a cor de ação.

**Onde**

- `app/Livewire/Settings/Company.php` e `company.blade.php`. Setting `accent_palette` (enum `AccentPalette`).
- O layout põe `data-accent="violeta"` no `<html>`.
- `app.css` ganha `[data-accent="violeta"] { … }` e `.dark[data-accent="violeta"] { … }` (o mesmo para Amora).
- Ampliar `ThemeTokensTest` para medir os pares de cada paleta.

**Testes**

- A setting é salva e o enum recusa valor fora da lista.
- `ThemeTokensTest` cobre as três paletas.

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

**Comportamento**

- Nova variável `{{espera}}` nos textos da Automação. Ela vira “cerca de 5 min”: a mediana da primeira resposta humana no setor nas últimas 2 horas, arredondada para 1, 5, 10, 15, 30 ou 60 min.
- Sem dados suficientes (menos de 3 atendimentos na janela) **ou** fora do horário, ela vira um texto neutro: “em breve” no horário e “a partir de {{proximo_horario}}” fora dele.
- Exemplo de uso no modelo da distribuidora: “Já te passo para o {{setor}}. Tempo de resposta agora: {{espera}}.”

**Onde**

- `app/Services/Bot/Vars.php`: rótulo “Tempo de espera do setor” e o cálculo.
- O cálculo fica em `app/Services/Reports/AttendanceReport.php` (método `medianFirstResponse(Sector, CarbonInterval)`), com cache de 60 s por setor.
- Modelo em `app/Services/Bot/Templates/Segments/Distribuidora.php`.
- O editor de Automação já lista as variáveis de `Vars` e passa a mostrar a nova.

**Testes**

- Arredondamento (data provider).
- Sem dados → “em breve”.
- Fora do horário → “a partir de …”.
- O render troca `{{espera}}`.
