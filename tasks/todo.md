# Tarefas: {{proximo_horario}} em recesso longo

Fonte: `SPEC.md` (aprovado em 14/12/2026); decisões e riscos em `tasks/plan.md`. Skills: `incremental-implementation` + `test-driven-development`; `doubt-driven-development` no pedido ao `revisor` (tarefa [doubt]); `code-review-and-quality` antes do PR. Marcas: [testes] = muda comportamento, `revisor-de-testes` antes se um teste existente mudar; [doubt] = regra, dado ou concorrência.

Régua (`CONSTRAINTS.md`, sem exceção): `vendor/bin/pint --test`, `vendor/bin/phpstan analyse`, `composer complexity` (antes do commit que mexe em `app/`), testes afetados e, no fim, `php artisan test --parallel`. Testes precisam do Postgres `pg-test` em 127.0.0.1:5432. Nunca ler `.env` nem `.env.coolify.local`.

---

## PR única, branch `fix/proximo-horario-recesso`

## [x] Tarefa 1 (feita): Rótulo com data a partir de 7 dias e busca de 366 dias em BusinessHours [testes] [doubt]

**Descrição:** TDD. Primeiro os testes vermelhos, depois a correção em `app/Services/Inbox/BusinessHours.php`:
1. `whenLabel`: com `$days >= 7`, o rótulo vira `LONG_NAMES[dia].', '.$local->format('j/n').', às '.hour`. De 0 a 6 dias nada muda. Se o dono responder "sim" à Pergunta 2 do plano, a condição vira `abs($days) >= 7` (o Carbon 3 dá `$days` negativo no passado).
2. `LOOKAHEAD_DAYS = 366`, numa constante só (padrão enquanto a Pergunta 1 do plano não tiver resposta).
3. Docblocks das linhas 27, 94, 102, 121 (`shortcut:` do `addBusinessSeconds`) e 164 (`businessSecondsBetween`): trocar "60 dias" por 366 e pôr o exemplo com data.

Nenhum chamador nem view muda. O cálculo de `isOpen`, `addBusinessSeconds` e dos feriados também não.

**Critérios de aceite:**
- [x] `BusinessSecondsTest::test_when_label_hoje_amanha_e_dia_da_semana` vira data provider (`now` = sexta 30/10/2026 10h). Os três cenários de hoje ficam com o texto idêntico. Entram 6 dias → `'quinta-feira às 8h'` (05/11), 7 dias → `'sexta-feira, 6/11, às 8h'` (06/11), virada de ano com minutos → `'terça-feira, 5/1, às 8h30'` (05/01/2027), e vencido há 8 dias (22/10/2026 8h). Para este último, o esperado sem resposta à Pergunta 2 é `'quinta-feira às 8h'` (como hoje); com "sim" é `'quinta-feira, 22/10, às 8h'`. Os cenários de 7 dias e da virada de ano falham antes da correção.
- [x] Teste novo em `BusinessHoursTest` via `nextOpeningLabel`, com `schedule()` e um `Holiday` por data, fins de semana incluídos (o `schedule()` abre sábado). Provider de dois cenários a partir de 14/12/2026 20h (SP). Feriados de 15/12/2026 a 04/01/2027 → `'terça-feira, 5/1, às 8h'` (o aceite do SPEC). Feriados de 15/12/2026 a 28/02/2027 → `'segunda-feira, 1/3, às 8h'` (77 dias: hoje sai `''`, vermelho).
- [x] `BusinessHoursTest`, `BusinessSecondsTest` (fora o teste convertido), `AfterHoursReplyTest`, `BotSimulatorTest`, `InboxSlaTest` (linhas 134, 135 e 143), `TicketDetailsBlocksTest` e `Tests\Unit\Bot\VarsTest` verdes **sem alterar asserção**. Se algum precisar mudar, parar e chamar o `revisor-de-testes`.

**Verificação:**
- [x] `php artisan test --filter "BusinessSecondsTest|BusinessHoursTest"` vermelho antes e verde depois (registrar a saída vermelha no relatório)
- [x] `php artisan test --filter "AfterHoursReplyTest|BotSimulatorTest|InboxSlaTest|TicketDetailsBlocksTest|VarsTest"`, depois `php artisan test --parallel`
- [x] `vendor/bin/pint --test`, `vendor/bin/phpstan analyse` e `composer complexity` verdes

**Depende de:** nada
**Arquivos:** `app/Services/Inbox/BusinessHours.php`, `tests/Feature/Sla/BusinessSecondsTest.php`, `tests/Feature/Inbox/BusinessHoursTest.php`
**Testes afetados:** `BusinessSecondsTest` (convertido para provider), `BusinessHoursTest` (teste novo). Rodam sem mudança: `AfterHoursReplyTest`, `BotSimulatorTest` (calcula o esperado pelo próprio `nextOpeningLabel`), `InboxSlaTest`, `TicketDetailsBlocksTest` e `VarsTest`.
**Tamanho:** S

### Checkpoint final (tarefa 1)
- [x] Suíte, Pint, PHPStan e PHPMD verdes
- [x] `revisor` (Opus) no diff, com `doubt-driven-development` no pedido: o limite de 7 dias contado no fuso de exibição, o `$days` negativo do Carbon 3 (prazo vencido), o teto de 366 também no `addBusinessSeconds` e o texto que o cliente recebe
- [ ] PR (texto do pedido e do aceite); merge com o CI verde
- [ ] Pré-release da próxima correção (ex.: `v0.12.2-rc.1`); staging atualizado pela tela Configuração → Sistema
- [ ] Há tela afetada, só no texto: o SLA no detalhe da conversa (`ticket-details`) e no resumo da Inbox (`inbox/partials/summary`). Antes da conferência, o `auxiliar` (ou a sessão principal) cadastra no staging, em Configuração → Horário, os feriados de 15/12 a 04/01 que faltarem, e anota quais criou. Com eles cadastrados, o `conferente-visual` (só relata) confere em 1280 e 390 px, claro e escuro: o simulador da automação mostra "Retornamos terça-feira, 5/1, às 8h", e um chamado aguardando mostra "Responder até …, 5/1, às …" sem estourar a linha no resumo
- [ ] Depois da conferência, quem cadastrou apaga os feriados que criou no staging. Se ficarem, o staging passa a ficar fechado até 04/01 e manda resposta de fora do horário
