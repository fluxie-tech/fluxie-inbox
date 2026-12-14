# Plano: {{proximo_horario}} em recesso longo

Fonte: `SPEC.md` (aprovado pelo dono em 14/12/2026). Branch: `fix/proximo-horario-recesso`. Tarefas em `tasks/todo.md`.

## Visão geral

`BusinessHours::whenLabel` passa a mostrar dia e mês quando a data está a 7 dias ou mais ("terça-feira, 5/1, às 8h"), e `LOOKAHEAD_DAYS` sobe de 60 para 366. As duas mudanças ficam em `app/Services/Inbox/BusinessHours.php`. Nenhum chamador muda: `nextOpeningLabel` (automação, resposta fora do horário, `{{espera}}`) e as duas views do SLA usam o mesmo `whenLabel`. É uma tarefa só e um PR só.

## Consultas feitas (CodeGraph primeiro)

- `codegraph explore "BusinessHours whenLabel nextOpeningLabel LOOKAHEAD_DAYS"`: código de `BusinessHours` (linhas 18–284). `whenLabel` (103) tem 2 chamadores na classe e é testado em `BusinessSecondsTest`. `LOOKAHEAD_DAYS` (28) é usado em `nextOpening` (79) **e** em `addBusinessSeconds` (138). `nextOpeningLabel` (95) é chamado por `AfterHoursReply::fill`.
- `codegraph explore "whenLabel callers SLA deadline label Responder até"`: o grafo não liga as views Blade. Por isso um grep complementar.
- `grep -rn "whenLabel|nextOpeningLabel|Responder até|proximo_horario"` em app, resources e tests: `BotRun.php:42,55` (`{{proximo_horario}}` e `{{espera}}`), `AfterHoursReply.php:143`, `components/ticket-details.blade.php:68` ("Responder até …" / "SLA estourado: venceu …") e `livewire/inbox/partials/summary.blade.php:17` ("Responder até …" / "Venceu …").
- `grep` de rótulos nos testes ("às 8h", "hoje às", "amanhã às", "-feira às"), de "60 dias"/"60_dias"/"limite" e de `display_timezone`. Nenhum teste fixa o teto de 60 dias do `addBusinessSeconds`. `test_entre_dois_instantes_longos_passam_dos_60_dias` é do `businessSecondsBetween`, que não usa a constante.
- `composer.lock`: Carbon 3.15.2. Conferido com `php artisan tinker --execute="echo now()->startOfDay()->diffInDays(now()->subDays(8)->startOfDay());"`, que devolve `-8`: o `diffInDays` tem sinal, e um prazo no passado dá `$days` negativo (ver Pergunta 2).

## Decisões de arquitetura

- **Formato (E1, decisão do dono):** de 0 a 6 dias o rótulo fica como hoje. Com `$days >= 7` vira `LONG_NAMES[dia] . ", " . j/n . ", às " . hora`: dia e mês sem zero à esquerda e sem ano (formato Carbon `j/n`). A hora segue pelo `hour()` de hoje ("8h", "8h30"). Os dias são contados no fuso de exibição, de início de dia a início de dia, como hoje.
- **Horizonte (E2):** o valor 366 é decisão do dono. Manter uma constante só é recomendação, pendente da Pergunta 1; sem resposta, a tarefa segue com uma constante. A constante também estica o teto do `addBusinessSeconds`, que deixa de parar em 60 dias. O cálculo não muda (o SPEC proíbe mexer nele), só o limite do laço. Os docblocks que citam "60 dias" (linhas 27, 94, 102, 121 e 164) passam a dizer 366 e trazem o exemplo com data. Ver Pergunta 1.
- **SLA:** nenhuma view muda. "Responder até terça-feira, 5/1, às 8h" sai da concatenação que já existe. O teste do `whenLabel` prova o texto, então não entra teste novo de tela (`CONSTRAINTS.md`: menos testes e menos frágeis).
- **Testes (`CONSTRAINTS.md`, Testes novos):**
  - `test_when_label_hoje_amanha_e_dia_da_semana` (`BusinessSecondsTest`) vira data provider. As três asserções de hoje ficam iguais e entram quatro cenários: 6 dias sem data, 7 dias com data, virada de ano com minutos, e vencido há 8 dias (o esperado depende da Pergunta 2).
  - Um teste novo em `BusinessHoursTest`, via `nextOpeningLabel`, com feriados reais e um provider de dois cenários: o recesso de 15/12 a 04/01, e um fechamento além de 60 dias.

## Lista de tarefas

- [x] Tarefa 1: Rótulo com data a partir de 7 dias e busca de 366 dias em `BusinessHours` [testes] [doubt]
- [ ] Checkpoint final: revisor, PR, CI, rc e staging

## Riscos e mitigação

| Risco | Impacto | Mitigação |
|---|---|---|
| Asserção de rótulo existente quebrar | Médio (texto ao cliente) | De 0 a 6 dias nada muda. Os quatro testes do SPEC, mais `InboxSlaTest`, `TicketDetailsBlocksTest` e `VarsTest`, precisam seguir verdes **sem alteração**. Se algum mudar, parar e chamar o `revisor-de-testes` |
| Custo do laço de 366 dias | Baixo | O pior caso (tudo fechado) são 367 consultas a arrays em memória, porque faixas e feriados são lidos uma vez por chamada. `nextOpeningLabel` só roda quando a mensagem usa a variável. O `auditor-desempenho` não é necessário |
| `addBusinessSeconds` com teto maior gera prazo de SLA muito distante num calendário quase todo fechado | Baixo | Hoje, nesse caso, ele devolve o fim da última faixa vista (prazo errado e curto). Com 366 dias o prazo fica certo. Ver Pergunta 1 |
| Rótulo mais longo quebrar linha no resumo da Inbox em 390 px (`text-xs`) | Baixo | O `conferente-visual` confere no staging (checkpoint) |
| Prazo vencido há 7 dias ou mais segue sem data ("venceu segunda-feira às 8h") | Baixo | Pergunta 2. Até a resposta, instante passado sai como hoje |

## Respostas do dono (14/12/2026)

1. Uma constante só: `LOOKAHEAD_DAYS = 366` também para o `addBusinessSeconds`.
2. Sim: o passado também ganha a data com `abs($days) >= 7` (ex.: "sexta-feira, 4/12, às 8h"). O cenário de 8 dias no passado espera o texto com data.

## Perguntas em aberto (respondidas acima)

1. **Uma constante para as duas buscas.** Subir `LOOKAHEAD_DAYS` para 366 também estica o teto do `addBusinessSeconds` (prazo do SLA e encerramento automático por expediente). **Recomendação:** manter uma constante só, como o SPEC nomeia. O teto maior só corrige o caso raro do calendário fechado por mais de 60 dias, não muda o cálculo e não quebra nenhum teste. A alternativa seria separar em duas constantes, e isso é código a mais sem pedido.
2. **"Venceu" no passado.** O SPEC define 0, 1, 2–6 e 7+ dias para a frente. Um SLA estourado há 7 dias ou mais (`$days` negativo no Carbon 3) mostra hoje só o dia da semana ("SLA estourado: venceu segunda-feira às 8h"), o mesmo engano que o SPEC corrige. **Recomendação:** usar `abs($days) >= 7` para ganhar a data também no passado. É o mesmo formato e só um cenário a mais no provider. "Ontem" fica fora do escopo. Sem resposta, a tarefa aplica a regra só para a frente (`$days >= 7`) e o passado sai como hoje.
