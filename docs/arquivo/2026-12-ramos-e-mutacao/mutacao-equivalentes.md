# Mutantes equivalentes (Fase 7, PR #257)

**Histórico.** Na fase 2 de `tasks/plan.md` (18/12/2026) o código destes pontos foi reescrito e nenhum mutante dos módulos protegidos
escapa mais; nada foi suprimido. As linhas citadas abaixo são as da época.

## Mutantes que estouram o tempo

O Infection conta o estouro de tempo como morte. Nenhum deles dá o mesmo resultado do original:

- `FlowValidator::reachable` (`||` vira `&&`): com um ciclo no grafo, o bloco já visto volta para a pilha para sempre.
- `PrepareRestore::freeArchiveName` (condição do `for` negada): com o nome livre, o laço não para.
- `AdminDatabase::rename` sem derrubar as sessões: o Postgres recusa renomear banco em uso, e as tentativas se esgotam.
- `AdminDatabase::rename` com a concatenação trocada ou sem um pedaço: o SQL fica inválido e a troca nunca acontece (em rodada mais
  rápida, o mesmo mutante morre pelo erro do teste, antes do limite).

## B1

- EditorConfig.php:20 MBString (mb_strtolower -> strtolower): os rótulos de TagScope são ASCII ("Do contato", "Da conversa"); nenhuma entrada distingue.
- EditorConfig.php:31 UnwrapArrayValues: get()->map()->all() já é lista (chaves 0..n-1); sem o array_values o PHPStan max recusa o tipo list<> do retorno (testado).
- FlowValidator.php:173 TrueValue ($seen[$id] = false): só se usa isset(), e isset() é true para false.
- FlowValidator.php:198 Identical (=== 0 -> !== 0, hoje :199 após refatoração): revisitar nó concluído (estado 2) reencontra o mesmo ciclo no nó em pilha; mesma resposta, só custo maior.
- FlowValidator.php:203 IncrementInteger ($state = 2 -> 3): o estado só é comparado com 0 e 1.
- (47, 48, 51 do FlowValidator deixaram de existir: $state passou a nascer com array_fill_keys($free, 0), sem ??.)
- NodeData.php:17 CastString e FlowGraphShape.php:31 CastString: sem strict_types o PHP converte igual, mas o PHPStan max recusa sem o cast (testado: string|false e float|int|string).
- WaitBudget.php:25 DecrementInteger (return 0 -> -1): todo uso do retorno passa por max([0, ...]), que descarta o negativo.
- WaitBudget.php:28 AssignCoalesce (??= -> =): $memo só evita recálculo; o resultado é o mesmo (só custo exponencial em grafo com muitas bifurcações).
- WaitBudget.php:32 DecrementInteger e IncrementInteger (max([0|-1|1, ...])): os valores de $from são >= 0 e o resultado só importa acima de 60; o piso 0/-1/1 não muda a comparação.

## B2

- app/Services/Bot/Effects/LiveEffects.php:139 CastString (`trim((string) ...->name)` sem o cast): `trim(null)` devolve '' em PHP 8 (só gera aviso de depreciação, que a suíte não transforma em falha); nenhuma entrada muda o resultado, e o cast é o que o PHPStan max exige para `string|null`.

## B4

- app/Services/Bot/Step.php:20 DecrementInteger e IncrementInteger (`$minutes = 10` do construtor): `minutes` só é lido em BotEngine::wait para passos WAIT, e o único construtor de WAIT (`Step::wait`) sempre passa `minutes` explícito; em NEXT, LEAVE e DONE o valor padrão nunca é lido, então nenhuma entrada distingue 9, 10 ou 11 (e o padrão é necessário, pois next/leave/done não têm minutos).

## B5

- Cnpj.php:10 CastString: preg_replace so devolve null com erro de PCRE, impossivel com classe simples sem /u; sem o cast o PHPStan max acusa null em strtoupper.
- Cpf.php:9 CastString: idem (preg_replace('/\D/') nunca falha); PHPStan max acusa string|null em strlen.
- Cpf.php:30 CastInt: '5' * int dá o mesmo que (int)'5' (dígito numérico); sem o cast o PHPStan max acusa binaryOp.invalid.
- Data.php:10 CastInt (x3): checkdate coage string numérica igual a (int); sem o cast o PHPStan acusa argument.type.
- Data.php:10 e :14 DecrementInteger ($m[0] no lugar de $m[1]): (int)$m[0] lê os dígitos iniciais ("05/11/2026" vira 5, espaço inicial é ignorado), igual a (int)$m[1].
- Vars.php:47 CastString: preg_replace_callback só devolve null com erro de PCRE (padrão fixo e válido); sem o cast, PHPStan max acusa string|null no retorno.
- Vars.php:56 CastString: o retorno string coage int sozinho (sem strict_types), mas o PHPStan max acusa return.type (int|string).

## B6

- ChoiceNode.php:44 DecrementInteger (`?? 0` -> `?? -1`): $number só indexa `$values[$number - 1]`, e `_choices` é lista (array_column), então os índices -1 e -2 nunca existem; ambos dão null e o ramo `picked` não roda. Nenhuma entrada distingue.
- CondicaoNode.php:41 CastString (`trim((string) $value)` -> `trim($value)`): o arquivo não usa strict_types e $value é is_scalar (int|float|bool|string); a coerção de parâmetro string do PHP usa a mesma conversão do cast. O cast é só para o tipo estático; tirar piora o contrato para o PHPStan.
- MenuNode.php:17 CastString (`(string) $label` -> `$label`): o rótulo só é concatenado em `($i + 1).' - '.$label`, que converte do mesmo jeito; o cast existe para o shape `label: string` do retorno.
- SalvarContatoNode.php:19 CastString (`trim((string) $value)` -> `trim($value)`): mesmo argumento da Condicao:41 (escalar, sem strict_types, mesma conversão).
- SalvarContatoNode.php:20 CastString (`saveContactField($field, (string) $value)` -> `$value`): idem; a chamada parte de arquivo sem strict_types e o parâmetro é `string`, a coerção de escalar é igual ao cast. O cast fica pelo contrato da interface BotEffects (string).

## B7

- ChoiceReply.php:22 TrueValue: o valor do array e ignorado; so as chaves entram em count() e array_key_first(). Nenhuma entrada distingue true de false.
- ChoiceReply.php:33 MBString: mb_strtolower vs strtolower so diferem em letras nao ASCII; nenhuma letra nao ASCII tem minuscula s, a, i ou r (Kelvin/Angstrom viram k/a-anel), entao a comparacao com '#sair' da o mesmo resultado.
- MenuSetoresNode.php:15 UnwrapArrayValues: o resultado ja e lista (get()->map()->all()), mas sem array_values o PHPStan max acusa return.type (array<int,...> nao e list<...>); simplificar quebraria o PHPStan sem ignore.
- NotaNode.php:16 CastString: preg_replace so devolve null com UTF-8 invalido ou erro de PCRE; o texto vem de JSON/jsonb (UTF-8 valido, Vars nao trunca bytes), logo nunca e null; e mesmo com null, trim(null) vira '' e nenhuma nota e gravada, igual ao cast. Nao ha teste que alcance (grafo com byte invalido nem grava no banco).

## B8

- WorkflowPublisher.php:58,59,60 UnwrapArrayValues: get()->map()->all() de Eloquent já tem chaves 0..n-1, então o array_values não muda o valor; porém o PHPStan max exige list<int> (sem o array_values: argument.type), então não dá para simplificar.
- WorkflowPublisher.php:80 (CastInt): `max('number')` vem de coluna inteira, então hoje nenhuma entrada distingue; o PHPStan aceita sem o cast, mas tirá-lo faria o resultado depender do tipo da coluna (um texto como "5.5" daria 6,5). Fica como defesa; o dono decide.
- WorkflowTemplates.php:33 SpreadOneItem: SEGMENTS (const privada) tem um só elemento; [...lista de 1][0] e o spread da lista de 1 dão o mesmo array final; muda só com 2+ segmentos, inalcançável por teste; equivalente só enquanto houver um segmento: ao entrar o segundo, vira teste.
- WorkflowTemplates.php:74 LogicalOr: só difere quando $node não é array ou data não é array, mas aí $node['data']['setor'] ?? null é null e o terceiro termo já retorna; o grafo vem de JSON (arrays), então nenhuma entrada distingue.

## I1

Tipos: `Message::chatId()` e `fullWaId()` devolvem `?string` e `WahaMessageActions::edit/revoke` pedem `string`; o `(string)` só satisfaz o PHPStan max (sem ele, o tipo falha; trocar por `?? throw` seria código novo).

- app/Services/Inbox/EditTicketMessage.php:39 CastString (chatId) e CastString (fullWaId): `__invoke` só chega ali depois de `can('edit')`, que exige mensagem de texto com `wa_message_id` não nulo; `chatId()` vem de `Contact::chatId()`, que é sempre string (o ticket sempre tem contato). Nenhuma entrada produz null; sem o cast o resultado é o mesmo.
- app/Services/Inbox/RevokeTicketMessage.php:24 CastString (chatId) e CastString (fullWaId): mesma prova, com `can('revoke')` (`owns` exige `wa_message_id` não nulo).

## I2

- app/Services/Inbox/SlaClock.php:39 RoundingFamily (floor e ceil) e CastInt: `minutes*60*0.8` (minutos 1..1440, validado em BusinessHoursPage; conferido de 1 a 2000) e sempre inteiro exato em float, então round, floor e ceil dão o mesmo valor; sem `strict_types` o float integral é aceito como int. Remover o cast ou trocar o arredondamento só piora (PHPStan max acusa float no retorno int).
- app/Services/Inbox/SlaClock.php:149 CloneRemoval: sem o clone, orderBy/limit entram no $selection, e o UPDATE de cada ticket (que já clona e filtra por whereKey) só ganha um order by id limit 200 na subconsulta do ctid: mesmas linhas atingidas. Mutar o builder recebido é pior que clonar.
- app/Services/Inbox/SlaClock.php:160 NullSafeMethodCall (waiting_since): o ticket vem de due(), que tem whereNotNull('waiting_since'); nunca é nulo ali. O tipo da propriedade é anulável, então tirar o ?-> quebra o PHPStan.
- app/Services/Inbox/SlaClock.php:161 NullSafeMethodCall (sla_due_at): o ticket vem de due('sla_due_at', ...) com where sla_due_at <= now, que exclui nulo no SQL. Mesma razão do PHPStan.

## K1

- app/Services/Backup/BackupCatalog.php:99 DecrementInteger (`: 0` vira `: -1`, `keep()` sem o tipo na config): `$seen` já vale pelo menos 1 quando `keep()` é comparado, então `1 > 0` e `1 > -1` são sempre verdadeiros; nenhuma configuração distingue.
- app/Services/Backup/DatabaseDumper.php:71 CastString (`(string) $raw[$key]`): sem `strict_types` o retorno `string` do closure converte o escalar sozinho, então a saída é idêntica; mas o PHPStan max reprova sem o cast (`bool|float|int|string` não é `string`), então não dá para simplificar.
- app/Services/Backup/DatabaseDumper.php:90 DecrementInteger (`intdiv($timeout, 59)`): os únicos timeouts são 600 e 120 s (constantes privadas) e `intdiv(600,59)=10=intdiv(600,60)` e `intdiv(120,59)=2=intdiv(120,60)`.
- app/Services/Backup/RunBackup.php:99 CastInt (`(int) filesize($temporary)`): sem `strict_types` o `false` de `filesize` vira 0 no parâmetro `int` do `BackupFile`, saída idêntica; o PHPStan max reprova sem o cast (`int|false`), e o `false` não ocorre depois de um `fopen` bem-sucedido do mesmo arquivo.

## K2

Nota: `BackupReview.php:39` e `RestoreSource.php:34, 76, 115` deixaram de ser equivalentes: a revisão da onda 1 trocou o `a || b()` por `if` (commit 564d89ab), então a linha mutada não existe mais.

- BackupReview.php:39 LogicalOrNegation e LogicalOrSingleSubExprNegation: o resultado da expressão é descartado e `discardTemporary` retorna void; negar o todo ou o 2o operando não muda o que é executado (o 2o operando roda quando `$path !== null`, igual).
- RestoreSource.php:34 LogicalAndNegation e LogicalAndSingleSubExprNegation (`is_resource && !fclose`): idem, só o resultado descartado muda; `fclose` roda nos mesmos casos.
- RestoreSource.php:76 LogicalAndNegation e LogicalAndSingleSubExprNegation (`is_resource && !fclose`): idem.
- RestoreSource.php:115 LogicalOrNegation e LogicalOrSingleSubExprNegation: idem (`discardTemporary` é void, resultado descartado).
- DumpInspector.php:27 CastInt: `filesize` após `is_file` só devolve false numa corrida de remoção do arquivo; nenhuma entrada de teste distingue, e tirar o cast quebra o PHPStan max (int|false para int).
- DumpInspector.php:91 PregQuote: as chaves passadas a `header()` são constantes sem metacaracter de regex, então `preg_quote` devolve a mesma string.
- PrepareRestore.php:50 CastString: `$run->path` é `?string` e sempre preenchido pelo passo anterior; sem o cast o PHPStan max acusa string|null (verificado), e em runtime o valor é o mesmo.
- StoredDatabase.php:31 CastInt: sem o cast, o PHP converte a string numérica para o parâmetro int (sem strict_types; verificado com '1234' e '1234.5'); `$row` é mixed e sem o cast o PHPStan max acusa.

## Retornos antecipados (PHPMD proíbe `else`)

- BotEngine.php:144 (ReturnRemoval do `return;` em `advance`): sem ele, `settle` recebe o passo NEXT e o `match` cai no `default => null`; nada muda. A forma com `else` mataria o mutante, mas o PHPMD (ElseExpression) a recusa.
- BotSimulator.php:47 (ReturnRemoval do `return $this->finish(...)` depois de `deliver`): `deliver` tira a sessão de ACTIVE e `BotEngine::reply` devolve logo no começo nesse caso; o `finish` final dá o mesmo estado. Mesma razão para não usar `else`.

## Onda 4 (rodada 50025840965, 17/12)

## Onda 6 (rodada 50069658790, 17/12)

- AdminDatabase.php:66 CastString: sem `strict_types` o retorno `string` do closure converte o escalar sozinho, então a saída é idêntica; o PHPStan max reprova sem o cast (`bool|float|int|string` não é `string`), então não dá para simplificar (mesma razão de DatabaseDumper.php:71).
- AdminDatabase.php:181 UnwrapStrReplace (`_` sem escape no LIKE): o LIKE é só um pré-filtro; sem o escape ele casa um superconjunto dos bancos, e `StoredDatabase::fromRow` descarta o que não bate com a regex exata `^<ativo>_<tipo>_\d{12}$` (com `preg_quote`), então a lista devolvida é a mesma.
- AdminDatabase.php:235 CastString (`$values[(string) $column]`): o PHP normaliza a chave de array, `"5"` e `5` são a mesma chave; o resultado é idêntico.
- SideDatabase.php:94 DecrementInteger (`?? 0` vira `?? -1`): só o sinal importa depois, e `-1 > 0` e `0 > 0` são ambos falsos; nenhuma contagem distingue.
- SideDatabase.php:95 DecrementInteger (`: 0` vira `: -1`): mesma razão, `$found > 0` é falso nos dois.
- SideDatabase.php:108 CastString e SideDatabase.php:130 CastString (`(string) $name`): sem `strict_types` o retorno `string` do closure converte o escalar sozinho, saída idêntica; o PHPStan max reprova sem o cast.
- SideDatabase.php:116 DecrementInteger (`?? 0` vira `?? -1`): `(int) -1 < 1` e `(int) 0 < 1` são ambos verdadeiros e recusam o banco do mesmo jeito, com a mesma mensagem.

Simplificados no código (sem mutante a matar): `AdminDatabase::rename` sem o valor padrão de `$terminate` (as duas chamadas passam o argumento; o padrão nunca era usado), `SideDatabase.php:50` sem o `(int)` em `sprintf('%d', ...)` (o `%d` já converte `null` e inteiro do mesmo jeito) e sem o `array_values` em `SideDatabase.php:108` e `:130` (o resultado só vai para `!== []`, `implode` e `array_slice`, que olham a ordem e não as chaves).
