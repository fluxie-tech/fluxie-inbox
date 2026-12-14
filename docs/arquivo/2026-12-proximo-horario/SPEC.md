# SPEC: {{proximo_horario}} em recesso longo

Origem: pedido do dono em 14/12/2026. Com feriados cadastrados (ex.: recesso até o ano que vem), a chave `{{proximo_horario}}` não acompanha. Decisões do dono por AskUserQuestion na mesma data.

## Objetivo

O cliente que escreve fora do horário lê quando a empresa volta. Hoje o texto engana em dois casos:

1. **Data sem dia e mês.** `BusinessHours::whenLabel` (`app/Services/Inbox/BusinessHours.php`) mostra só o dia da semana a partir de 2 dias. Em 14/12 (segunda), com feriados de 15/12 a 04/01, sai "Retornamos terça-feira às 8h", que o cliente lê como amanhã. O certo é terça, 05/01.
2. **Limite de 60 dias.** `LOOKAHEAD_DAYS = 60`: reabertura além disso devolve vazio e a frase quebra ("Retornamos  e você já está na fila").

Quem usa: o cliente no WhatsApp (bloco Mensagem da automação, resposta fora do horário da Configuração > Horário) e o atendente (prazo do SLA na conversa e no resumo da Inbox, que usam o mesmo `whenLabel`).

## Escopo

### E1. Formato do rótulo (`whenLabel`, vale para `nextOpeningLabel` e para o SLA)
- 0 dias: "hoje às 8h"; 1 dia: "amanhã às 8h"; 2 a 6 dias: "quinta-feira às 8h" (como hoje).
- 7 dias ou mais: "terça-feira, 5/1, às 8h" (dia/mês sem zero à esquerda, sem ano). Minutos como hoje ("8h30").
- Dias contados no fuso de exibição (`app.display_timezone`), de início de dia a início de dia, como hoje.

### E2. Horizonte da busca
- `LOOKAHEAD_DAYS` de 60 para 366. Vazio só quando não há faixa nenhuma (sempre aberto) ou nenhuma abertura em 366 dias.

## Aceite
- Em 14/12/2026 20h (SP), faixas seg a sex 8h-18h, feriados que fecham de 15/12 a 04/01: `nextOpeningLabel` = "terça-feira, 5/1, às 8h".
- Reabertura a 6 dias continua sem data; a 7 dias ganha a data.
- Reabertura entre 61 e 366 dias não fica vazia.
- O SLA que vence depois do recesso mostra "Responder até terça-feira, 5/1, às 8h".
- Testes existentes de `nextOpeningLabel`/`whenLabel` (`BusinessHoursTest`, `BusinessSecondsTest`, `AfterHoursReplyTest`, `BotSimulatorTest`) seguem verdes sem afrouxar asserção.

## Comandos
- Testes: `php artisan test --parallel` (afetados no fim da tarefa; todos no CI). Pint, PHPStan, PHPMD conforme `CONSTRAINTS.md`.

## Estrutura e estilo
- Mudança só em `BusinessHours` (`whenLabel` e a constante). Nenhum chamador muda.
- Comentários e textos em português.

## Testes
- TDD: teste falhando primeiro.
- Os casos de formato entram como cenários (data provider) do teste de `whenLabel` que já existe, não como testes novos soltos (`CONSTRAINTS.md`, Testes novos). Um teste do recesso com feriados reais via `nextOpeningLabel`.

## Limites
- **Sempre:** um PR só; fluxo do CLAUDE.md até o staging.
- **Perguntar antes:** mostrar o ano, mudar o texto padrão das mensagens, texto reserva quando vazio.
- **Nunca:** separar o rótulo do SLA do da automação; mexer nos feriados ou no cálculo de `isOpen`/`addBusinessSeconds`.

## Fora do escopo
- Cadastro de recesso por intervalo de datas (hoje é um feriado por data).
- Texto reserva ("em breve") quando não há abertura em 366 dias.
