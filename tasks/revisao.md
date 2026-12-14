# Revisão: fix/proximo-horario-recesso (14/12/2026)

Escopo: `git diff d82d7695...HEAD` (merge-base com origin/main). HEAD revisado: `e56f3bffa29a46476c87bd2712bfcf95fd476e02`, checkout limpo (`git status --short` vazio antes e depois das mutações).
Foco: commit e56f3bff (BusinessHours::whenLabel com data a partir de |dias| >= 7; LOOKAHEAD_DAYS 366 também no addBusinessSeconds; testes). Commits de docs (arquivo do saude-postgres, CLAUDE.md, SPEC.md) são arrumação aprovada; lidos só para contexto.
Skills: code-review-and-quality, doubt-driven-development.

## Veredito

**Aprovar.** Nenhum Important. Dois Nits e três FYI/pre-existing abaixo; nenhum bloqueia a PR.

## Consultas ao CodeGraph

1. `codegraph explore "BusinessHours whenLabel nextOpening nextOpeningLabel addBusinessSeconds snapshot local LOOKAHEAD_DAYS"`: fonte inteira de BusinessHours (1–294), AutoCloseSettings, BusinessHour.
2. `codegraph explore "AfterHoursReply fill sameClosure eligible AutoCloseClock due SlaClock schedule BotRun LiveEffects AttendanceReport nextOpening addBusinessSeconds"`: chamadores de nextOpeningLabel/addBusinessSeconds (AfterHoursReply::fill:137, SlaClock::schedule:105, AutoCloseClock::due:81).
3. `codegraph explore "AutoCloseClock __construct step countFrom closeWhen AutoCloseCommand snapshot"`: AutoCloseClock inteiro (step chama due duas vezes por chamado).
4. `codegraph explore "BotRun espera proximo_horario vars"`: BotRun::vars:42 e waitText:55, Vars::wait (vazio vira "em breve").
5. `codegraph explore "AutoCloseRun __invoke AutoCloseClock snapshot BusinessHours"` (saída cortada; completada pela 6).
6. `codegraph explore "closesWithin LiveEffects SimulatedEffects LiveQueue AutoCloseDecision AutoCloseRun __invoke"`: AutoCloseRun::__invoke:40 cria o relógio com `(new BusinessHours)->snapshot()`; LiveEffects::closesWithin:134 chama addBusinessSeconds sem snapshot.

Complemento por grep: `grep -rnE "addBusinessSeconds|nextOpening|snapshot\(\)|new BusinessHours" app` para fechar a lista de chamadores (as arestas do grafo vieram cortadas), e as views Blade, que o grafo não liga: `resources/views/components/ticket-details.blade.php:68` e `resources/views/livewire/inbox/partials/summary.blade.php:17`.

## Verificação feita

- `php artisan test --filter "BusinessSecondsTest|BusinessHoursTest"`: 39 testes verdes.
- `php artisan test --filter "AfterHoursReplyTest|BotSimulatorTest|InboxSlaTest|TicketDetailsBlocksTest|VarsTest|AutoCloseClockTest|SlaClockTest"`: 131 verdes, sem asserção alterada.
- Mutações em `app/Services/Inbox/BusinessHours.php` (arquivo restaurado depois de cada uma):
  | Mutação | Resultado |
  |---|---|
  | `abs($days) >= 7` → `$days >= 7` (linha 110) | vermelho: cenário "vencido há 8 dias com data" |
  | `>= 7` → `> 7` (linha 110) | vermelho: cenário "7 dias com data" |
  | `LOOKAHEAD_DAYS = 366` → `60` (linha 28) | vermelho: "fechado por 77 dias, além dos 60" |
  | `format('j/n')` → `format('d/m')` (linha 110) | vermelho: 4 cenários |
  | só o laço do `addBusinessSeconds` com `$d <= 60` (linha 139) | **verde**: 124 testes (BusinessSeconds, BusinessHours, AutoCloseClock, SlaClock, LiveEffects, BuiltinVars, BotSimulator). Confirma o Nit 1 |
- Sonda em PHP puro (Carbon do vendor):
  - Fuso com horário de verão (America/New_York, 07/03→14/03 e 31/10→07/11/2026): `startOfDay()->diffInDays(startOfDay())` dá 7.0 exato; o `(int)` não trunca para 6. São Paulo não tem horário de verão desde 2019. Sem defeito.
  - Virada de ano: 31/12/2026 → 07/01/2027 dá 7; 30/10 → 05/01/2027 dá 67 (coberto no provider).
  - Sinal: 30/10 → 22/10 dá -8 (ganha data pelo abs); 30/10 → 24/10 dá -6 (fica sem data, como o SPEC pede).
  - Custo do laço no pior caso (calendário todo fechado, 367 dias): cerca de 4,3 ms por chamada (200 chamadas em 866 ms, CLI sem opcache).

## Pontos duvidados (doubt-driven)

1. **Contagem de dias e fuso.** Os dois lados vão para `app.display_timezone` antes do `startOfDay` (linha 106). Com Carbon 3 o `diffInDays` tem sinal e devolve inteiro exato entre inícios de dia mesmo com 23 ou 25 h. Ok.
2. **Passado com data (`abs`).** Decisão do dono (Pergunta 2). Nas duas telas o texto fica "SLA estourado: venceu sexta-feira, 4/12, às 8h" e "Venceu quinta-feira, 22/10, às 8h". Lê bem.
3. **Alguém dependia do vazio depois de 60 dias?** `nextOpening` só é chamado por `nextOpeningLabel`. Os consumidores do rótulo: `AfterHoursReply::fill` (o vazio quebrava a frase, era o defeito) e `BotRun` (`{{proximo_horario}}` e `Vars::wait`, onde vazio virava "em breve"; agora entre 61 e 366 dias vira "a partir de terça-feira, 5/1, às 8h"). `AttendanceReport` e `sameClosure` usam `businessSecondsBetween`, que não usa a constante. Ninguém dependia do vazio.
   O `LiveEffects::closesWithin` (e o par no simulador) também depende do teto: só roda com o atendimento aberto e pergunta se a mediana de espera atravessa o fechamento. Antes, com o fechamento seguinte passando de 60 dias, o `addBusinessSeconds` devolvia o fim da faixa de hoje, o que é menor que agora + mediana. O `closesWithin` dava falso, e o `{{espera}}` prometia "cerca de N min" na véspera de um recesso longo. Agora ele acha a reabertura e o texto vira "a partir de …, 5/1, às 8h". É mais uma correção, não uma quebra.
4. **Custo de 366, com e sem snapshot.** Quem chama `addBusinessSeconds` e `nextOpening`:
   - Com snapshot (faixas e feriados lidos uma vez por rodada): `SlaClock::schedule` (`app/Services/Inbox/SlaClock.php:122`, 2 chamadas por chamado e até 200 por rodada), `AutoCloseRun::__invoke` (`app/Services/AutoClose/AutoCloseRun.php:40`; `AutoCloseClock::step` chama `due` até 2 vezes por chamado) e `AfterHoursReply::applies` (`app/Services/Inbox/AfterHoursReply.php:78`).
   - Sem snapshot (2 consultas por chamada, como já era): `BotRun::vars`/`waitText` (`app/Services/Bot/BotRun.php:42,55`), `LiveEffects::closesWithin` (`app/Services/Bot/Effects/LiveEffects.php:134`) e `SimulatedEffects::closesWithin` (`:131`). Cada uma é uma chamada por mensagem do bot, não um lote.
   - O laço só passa de algumas semanas quando o calendário fica fechado por muito tempo ou quando os segundos pedidos são muitos para faixas curtas. O custo extra é só CPU: cerca de 4 ms por chamada no pior caso. Uma rodada de 200 chamados num calendário todo fechado gasta perto de 1,7 s, contra cerca de 0,3 s antes. Só num erro de cadastro; aceitável.
5. **Mudança de comportamento no encerramento automático (FYI, vale pôr na PR).** Com `business_hours_only` ligado e `idle_minutes` alto (máximo 43200 min, ou 720 h de expediente), o teto de 60 dias cortava o prazo. Na grade do teste (49 h por semana), 720 h dão cerca de 103 dias corridos. Antes, o chamado encerrava perto do dia 60, com cerca de 420 h. Agora o prazo fica certo. O prazo é recalculado a cada rodada (não é gravado), então chamados que já estão parados passam a esperar mais a partir do deploy. No SLA o `sla_due_at` é gravado uma vez, e a mudança só vale para esperas novas. É a correção que o dono aprovou (Pergunta 1), mas a descrição da PR deve dizê-la.

## Sobre o doubt-driven-development
Rodei como subagente, sem como abrir outro revisor de contexto limpo dentro de mim. O ciclo foi o degradado da skill: cada afirmação virou CLAIM, testada contra o código e por execução (sonda, mutações, grep de chamadores), e não por raciocínio. A segunda opinião de outro modelo ficou de fora (contexto não interativo). Se a sessão principal quiser o ciclo completo, a parte que vale a pena duvidar é o ponto 5 (encerramento automático com prazo maior).

## Achados

### Nit 1: o teto de 366 no addBusinessSeconds não tem prova
`app/Services/Inbox/BusinessHours.php:139`. Os testes novos provam a constante só pelo `nextOpening` (linha 79). Mutação confirmada: com só esse laço de volta a 60, os 124 testes de BusinessSeconds, BusinessHours, AutoCloseClock, SlaClock, LiveEffects, BuiltinVars e BotSimulator ficam verdes. Nada prova o lado do `addBusinessSeconds`, e o prazo do encerramento automático longo volta a ser cortado (ponto 5). Como a régua pede menos testes, a sugestão mínima é: registrar na descrição da PR que a constante é compartilhada por decisão do dono e o efeito no encerramento automático. Se quiser prova, ponha um cenário a mais num provider existente do `BusinessSecondsTest` (somar mais de 60 dias de expediente com o recesso cadastrado), não um teste solto.

### Nit 2: o tasks/todo.md marca a tarefa como feita, mas os critérios de aceite seguem em [ ]
`tasks/todo.md`: a Tarefa 1 está `[x]`, mas os critérios e a verificação seguem desmarcados, embora tenham sido cumpridos. Marcar antes de arquivar, para o arquivo não parecer incompleto.

### FYI: sem ano no horizonte de 366 dias
`app/Services/Inbox/BusinessHours.php:110`. Uma reabertura perto de 1 ano à frente (ou um SLA vencido há mais de 1 ano) mostra "segunda-feira, 14/12, às 8h", igual ao dia e mês de hoje. O SPEC põe "mostrar o ano" em "perguntar antes". Fica registrado; não precisa mudar.

### pre-existing: passado de 1 a 6 dias sem data e sem "ontem"
`app/Services/Inbox/BusinessHours.php:107-112`. Um SLA vencido ontem mostra "Venceu quinta-feira às 8h", e um vencido há 2 a 6 dias também mostra só o dia da semana. O plano já põe isso fora do escopo. Fica para outro pedido, se o dono quiser.

## Telas e acessibilidade
A mudança é só de texto, sem marcação nova. No resumo da Inbox o rótulo fica num `<span class="text-xs">` sem `truncate`, dentro de uma coluna flex, e por isso quebra a linha em vez de cortar. O estado vencido aparece também no texto ("Venceu", "SLA estourado"), não só pela cor, e o texto segue com 12 px. A conferência em 390 px é do `conferente-visual` no staging, como o plano já prevê.

## Fora da revisão
Não rodei a suíte inteira (`--parallel`), nem Pint, PHPStan ou PHPMD (o CI cobra). Não conferi a tela no Chrome.
