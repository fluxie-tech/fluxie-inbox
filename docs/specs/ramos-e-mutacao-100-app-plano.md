# Plano: ramos e mutação a 100 % no `app/` inteiro (fase 4)

**Spec de origem:** `docs/specs/ramos-e-mutacao-100.md`. **Plano geral:** `tasks/plan.md`. **Tarefas:** `tasks/todo.md`.
**Base por arquivo:** `ramos-e-mutacao-100-app-base.txt`.
**Status:** aprovado pelo dono em 19/12/2026, com D1 a D3 como propostas. Concluído em 20/12/2026.

## O que a medição mostrou

Run 50490712690 do `qualidade-semanal`, na `main` (`650e0066`), 19/12/2026, 69 min. Coube nos limites de tempo, sem fatia perdida.

| Métrica | `app/` inteiro | Módulos protegidos (já em 100 %) |
|---|---|---|
| Arquivos | 499 (303 têm algo a fechar) | 101 |
| Ramos | 97,79 % (9605/9822); 237 na lista de descobertos | 100 % |
| Mutação | MSI 85,08 %: 18.512 mutantes, 2.740 vivos | 100 % |
| Fora da conta | 153 pulados e 106 mortos por tempo | 0 pulados e 5 por tempo, com prova |

Quatro achados mudam a forma do trabalho:

1. **O número real de vivos era maior** (no checkpoint 4.A, 205 a mais). O Infection pula o mutante quando os testes que passam pela linha somam mais de
   120 s (`timeout` do `infection.json5`) e conta como morto o que estoura esse tempo. São 259, em código que quase toda tela usa
   (`AppServiceProvider`, `SecurityHeaders`, `AssetVersion`, `Queue`, `Ticket`). Com o limite atual essas fatias não fecham.
2. **40 dos 237 ramos parecem fantasmas.** `Holidays::previewLine` (24), `ContactFieldRules::plainWebAddress` (15) e
   `TicketQueue::withUnread` (1) têm as linhas cobertas e os ramos não. Os três são passados como `metodo(...)`. No caso do
   `previewLine`, o relatório traz a função duas vezes: com a classe (nada coberto) e sem a classe (2 ramos faltando). Falta a prova.
3. **63 chamadas de `authorize` podem sumir sem nenhum teste falhar**, em 17 telas. As checagens funcionam hoje; o que falta é o teste
   que avisaria se uma caísse. Em 59 há outra tranca: o `can:` da rota, que o Livewire repete em cada ação. Em uma
   (`ContactPhone.php:56`), a ação confere de novo. **Em três ela é a única:** encerrar um ticket da fila sem assumir (`Inbox.php:274`),
   editar e reativar um usuário de papel mais alto (`Users.php:160` e `183`).
4. **O Xdebug dá 5 linhas descobertas no `Bell.php` (222, 226, 227, 232 e 235)** e o pcov, que o CI das PRs usa, não. Ao menos a 235
   (alerta de tipo desconhecido) é também ramo descoberto. Entra na L6.

## Decisões do dono (19/12/2026)

| # | Assunto | Decisão |
|---|---|---|
| D1 | Limite de 120 s por mutante | subir para 600 s, acima do tempo da suíte inteira (~7,5 min), e listar os pulados no `mutantes-vivos.txt`. O gate fica mais rígido, não mais frouxo |
| D2 | Texto de log e de console (~145 mutantes) | a frase vira texto fixo e continua sem teste ("ninguém monitora", #280); os dados que acompanham (qual canal, qual erro) ganham teste |
| D3 | Números de ajuste (~130 mutantes) | limite que muda o comportamento (tentativas por minuto, validade de cache, trava) ganha teste com relógio simulado. Ajuste fino (segundos de um aviso na tela, espera de uma chamada HTTP) vira constante com nome |

**O custo da D3:** o Infection só altera código dentro de função (`ExcludeNonMutableCodeVisitor`), então o valor de uma constante sai da
medição. É uma reescrita, não uma supressão, mas um valor errado ali não seria percebido. Por isso cada número movido vai listado no
corpo da PR, e a regra não vale para limite de segurança, prazo de SLA nem validação.

## Regras de todas as fatias

O roteiro é o da fase 2 (`tasks/plan.md`). O que muda, por família (contagens aproximadas, de um classificador por texto):

| Família | Vivos | Como fechar |
|---|---|---|
| Condição (`&&`, `>`, `===`) | ~415 | teste nos dois lados e no valor exato do limite |
| Número | ~510 | D3; padrão nunca lido sai do código |
| Texto montado para o usuário | ~200 | teste da mensagem inteira, junto do caso que já a provoca |
| Chave de cache, canal ou caminho | ~125 | teste com dois registros: um não pode interferir no outro |
| Chamada removida | ~200 | teste do efeito (banco, evento, fila, tela); sem efeito, apagar a chamada |
| Item de array e regra de validação | ~240 | dataset de entradas inválidas; conferir o registro ou a resposta inteira |
| `authorize` | 63 | teste de 403 por ação (P1). Nunca remover por "já existe na rota" |
| Cast, `array_values`, `trim`, `?->`, `??` | ~465 | tipar na origem ou `strict_types` no arquivo; entrada que precise do tratamento; senão, apagar |
| `public` que poderia ser `protected` | ~45 | reduzir a visibilidade, se ninguém de fora chama; senão, teste pela classe que chama |
| Log e console | ~145 | D2 |

Continua proibido suprimir mutante, desligar mutator, ignorar linha ou escrever teste que não confira comportamento. Comportamento não
muda; defeito real achado no caminho vira PR própria, com aviso ao dono.

## Onda 0: preparo e piloto

- [x] **T1 Nenhum mutante pulado nem morto só por lentidão** (D1)
  - Aceite: `timeout` em 600 s; pulados listados no `mutantes-vivos.txt`; rodada avulsa dos 10 arquivos com mais pulados e por tempo
    com `skippedCount: 0`; a contagem de vivos deste plano é refeita. Por tempo que sobrar ganha prova.
  - Arquivos: `infection.json5`, `.github/scripts/merge-infection.php`. Depende de: D1. Tamanho: S.
- [x] **T2 Ramos fantasmas do `metodo(...)`**
  - Aceite: primeiro a prova numa rodada avulsa só do `Holidays.php`, trocando por função anônima. Se confirmar, os outros dois. Se não,
    os ramos voltam às fatias L3 e S2.
  - Arquivos: `Holidays.php`, `ContactFieldRules.php`, `TicketQueue.php` e quem os chama. Depende de: nada. Tamanho: S.
- [x] **P1 Permissão em cada ação das telas** (piloto: valida as regras e o ritmo)
  - Aceite: para cada uma das 63 chamadas, quem não tem a permissão recebe 403 e nada muda no banco. As três sem outra tranca vêm
    primeiro. Um dataset por tela. Nenhum
    `MethodCallRemoval` de `authorize` vivo nas 17 telas.
  - Arquivos: só `tests/`. Depende de: nada. Tamanho: M (um commit por até 5 telas).

**Checkpoint 4.A (19/12/2026, parar e mostrar ao dono):**

| Tarefa | Resultado | Prova |
|---|---|---|
| T1 | 153 pulados → 0; por tempo, 106 → 15, mais os 4 dos protegidos. Apareceram 205 vivos que estavam escondidos | run 50499166574 (50 arquivos, 58 min em 12 fatias) |
| T2 | 38 dos 40 ramos eram fantasmas. Os 2 que sobram no `previewLine` são reais (linha sem tipo) e ficam na L3 | runs 50499269067 e 50500245331 (#296) |
| P1 | 62 das 63 chamadas têm teste. A de `ContactPhone.php:56` repete a checagem da ação e fica na L7 | runs 50500249061 e 50503219959 (#297) |

- **Por tempo:** 11 dos 15 são laços que não terminam. Os outros 4 (`Contact.php:83`, `User.php:91`, `Setting.php:26` e
  `FortifyServiceProvider.php:65`) não são laço e ganham explicação na S3 e na S1.
- **Lição da P1:** a conferência local tirou várias chamadas de uma vez, e uma escondeu a falta da outra; o CI achou 4 que escapavam.
  Conferência local é sempre um mutante por vez, e só o CI fecha a fatia.

## Ondas 1 a 5: uma PR por fatia, um commit por até 5 arquivos

Contagem refeita no checkpoint 4.A: 199 ramos, 2.881 vivos e 15 por tempo.

### Onda 1: base que as outras áreas usam

| Fatia | Área | Arquivos | Ramos | Vivos | Por tempo |
|---|---|---|---|---|---|
| S1 | Segurança e entrada HTTP | 16 | 11 | 119 | 1 |
| S2 | Textos, regras e enums | 25 | 15 | 161 | 7 |
| S3 | Modelos, ajustes e avisos | 33 | 12 | 150 | 3 |

**Checkpoint 4.B (19/12/2026, parar e mostrar ao dono):** onda 1 fechada. Rodada completa 50530850653 (protegidos e onda 1, 244 arquivos,
39 min): 3.379 de 3.379 ramos e 5.751 mutantes sem nenhum vivo, 11 encerrados por tempo.

| Fatia | PR | Antes: ramos e vivos | Depois |
|---|---|---|---|
| S1 | #299 | 11 e 119 | 0 |
| S2 | #300 | 15 e 161 | 0 |
| S3 | #301, #302, #303 | 12 e 150 | 0 |

- **Métodos estáticos dos modelos:** 13 mutantes de visibilidade eram equivalentes, porque o `Model::__callStatic` atende um método estático
  mesmo `protected`. Por decisão do dono, os métodos saíram dos modelos (#302 e #303). Modelo não ganha método estático público novo.
- **Por tempo:** 8 são laços que não terminam (`ListChange`, `MediaPresentation`) e 3 são dos protegidos. Os 4 que pediam explicação
  (`FortifyServiceProvider`, `Contact`, `User` e `Setting`) agora morrem por teste.
- **Número que virou constante (D3):** só o bloco de envio de mídia, `MessageMediaController::CHUNK_BYTES`.
- **Lição:** `metodo(...)` escrito num teste também cria ramo fantasma (`token`, na S3). No teste, use função anônima.
- **Faltam:** 161 ramos e 2.451 vivos, em 23 fatias.

### Onda 2: Inbox por dentro

| Fatia | Área | Arquivos | Ramos | Vivos | Por tempo |
|---|---|---|---|---|---|
| I1 | Inbox: mídia do WhatsApp | 3 | 5 | 115 | 2 |
| I2 | Inbox: mensagem que chega | 9 | 3 | 121 | 0 |
| I3 | Inbox: resposta, anexo e expediente | 16 | 17 | 113 | 0 |
| I4 | Inbox: contato e presença | 9 | 8 | 105 | 0 |
| I5 | Inbox: ticket, fila e conversa na tela | 12 | 8 | 108 | 0 |
| I6 | Inbox: nova conversa, histórico e recuperação | 10 | 5 | 84 | 0 |
| A1 | Ações | 25 | 9 | 130 | 0 |

### Onda 3: filas, WhatsApp e Google

| Fatia | Área | Arquivos | Ramos | Vivos | Por tempo |
|---|---|---|---|---|---|
| J1 | Filas de mensagem | 11 | 5 | 119 | 0 |
| J2 | Outras filas e comandos | 24 | 5 | 119 | 2 |
| G1 | Google: conexão e chamadas | 5 | 7 | 98 | 0 |
| G2 | Google: campos do contato | 10 | 15 | 71 | 0 |
| W1 | WhatsApp (WAHA) | 12 | 7 | 90 | 0 |
| M1 | Fotos e relatórios | 4 | 4 | 102 | 0 |

### Onda 4: sistema e configuração

| Fatia | Área | Arquivos | Ramos | Vivos | Por tempo |
|---|---|---|---|---|---|
| U1 | Atualização do sistema | 11 | 25 | 108 | 0 |
| R1 | Zerar o sistema, encerramento automático e instalação | 14 | 6 | 102 | 0 |
| L3 | Configuração: horários, feriados e encerramento | 5 | 4 | 127 | 0 |
| L4 | Configuração: canais, setores e equipe | 7 | 2 | 134 | 0 |
| L5 | Configuração: sistema, backup e empresa | 5 | 4 | 81 | 0 |

### Onda 5: telas do dia a dia

| Fatia | Área | Arquivos | Ramos | Vivos | Por tempo |
|---|---|---|---|---|---|
| L1 | Tela Inbox: escrever e agir | 6 | 1 | 87 | 0 |
| L2 | Tela Inbox: fila e conversa | 10 | 3 | 141 | 0 |
| L6 | Sino, menu, busca e equipe | 8 | 9 | 110 | 0 |
| L7 | Contatos e Automação | 7 | 6 | 102 | 0 |
| L8 | Histórico, relatórios, auditoria e instalação | 6 | 3 | 84 | 0 |

**Aceite de cada fatia:** rodada avulsa dos arquivos dela com 0 ramo descoberto e 0 mutante vivo, sem cobertura ou pulado; suíte
inteira, PHPStan, PHPMD e CI verdes; equivalentes reescritos e números movidos listados na PR.

**Verificar:** `composer check:task` e `gh workflow run qualidade-semanal.yml --ref <branch> -f arquivos="<arquivos da fatia>"`.

**Dependências:** a onda 1 vem antes porque mexe em classes usadas por todas. Dentro de uma onda as fatias são independentes: até três em paralelo, cada uma em worktree e banco próprios.

**Checkpoint no fim de cada onda (4.B a 4.F, parar e mostrar ao dono):** uma PR pequena acrescenta a área pronta à lista padrão do
`alvos.sh`, para ela não regredir, e a rodada completa passa verde na `main`.

## Ondas 2 a 5 fechadas (20/12/2026)

O dono autorizou seguir sem parar nos checkpoints 4.C a 4.F; o que seria mostrado em cada um está aqui.

| Onda | Fatias e PRs |
|---|---|
| 2 | I1 #305, I2 #306, I3 #307, I4 #308, I5 #309, I6 #310, A1 #311 |
| 3 | J1 e J2 #316, G1 #312, G2 #313, W1 #314, M1 #317 |
| 4 | U1 #321, R1 #315, L3 #318, L4 #322, L5 #320 |
| 5 | L1 #326, L2 #327, L6 #323, L7 #325, L8 #324 |

As fatias foram medidas juntas: 6.593 mutantes com 14 vivos (run 50586936762), 4.546 com 6 vivos (50595283337) e 667 com 1 vivo
(50597742005). Os 21 e os ramos que sobraram saíram numa PR só.

Duas revisões independentes leram todas as reescritas à procura de mudança de comportamento. Quatro diferenças pequenas foram
desfeitas com teste (#328): o erro do nome do setor ficava na tela depois de outra ação, o campo de dias da importação vazio e o nome nulo na nova
conversa perdiam a recusa certa, e a URL do painel só com espaços era gravada.

Cinco ficaram como estão, porque a entrada não acontece no uso real ou o custo é desprezível:

| Onde | Diferença | Quando aparece |
|---|---|---|
| `GooglePhones::phoneKeys` | dois números contam como diferentes | só com quatro zeros a mais na frente (`+00001234567` e `00001234567`) |
| `ProtoMedia::imageFile` | o erro sobe em vez de virar "sem medida" | o arquivo temporário some entre duas leituras seguidas |
| `Mp4Size` | segue lendo quando o salto no arquivo falha | MP4 forjado com tamanho absurdo; o laço sempre termina |
| `BusinessHours::nextOpening` | percorre 367 dias antes de dizer que não há horário | empresa sem expediente cadastrado; cerca de 7 ms por chamada |
| `ResolveContact::claimLid` | uma consulta a mais | uma vez por contato novo que chega sem telefone |

**Tempo do job `tests` nas PRs:** média de 265 s (47 rodadas, 17 a 19/12) para 281 s (16 rodadas, 20/12), 6 % a mais; mediana de 259 s
para 265 s. O limite é 10 %. As rodadas variam de 200 a 386 s conforme o servidor do GitHub.

### Números que viraram constante (D3)

Mudou só o lugar: o valor é o mesmo de antes. Ajuste fino não tem teste do valor exato.

| Área | Constantes |
|---|---|
| Mídia e anexos | `AttachmentRules::VOICE_HEADER_BYTES` (38), `AvatarImage::QUALITY` (82), `ContactPhotoProxy::TIMEOUT`, `CONNECT_TIMEOUT` e `READ_LIMIT` |
| Google | `GoogleAccount::HTTP_TIMEOUT_SECONDS` (15), `PeopleClient::JITTER_MIN_MS` e `JITTER_MAX_MS` (0 a 250) |
| Filas e rotinas | `ExpireBotSessionsCommand::CHUNK` (100) e `LOCK_SECONDS` (120), `ResetGuard::PROBE_SECONDS` (5), `SessionPurger::SCAN` (1000) |
| Atualização | `Coolify::CONNECT_TIMEOUT` (5) e `TIMEOUT` (30), `ReleaseFeed::TIMEOUT` (10), `ReleaseRegistry::GHCR_TIMEOUT` (10) e `DOWNLOAD_TIMEOUT` (15) |
| Avisos na tela (ms) | `Automation\Index::WARNING_TOAST_MS` (8000), `ContactCard::TOAST_MS` (6000), `TicketTags::TOAST_MS` (6000), `TranscriptPage::TOAST_MS` (8000) |
| Canais | `ChannelCard::REPORTS_PER_WINDOW` (1) |

Os demais nomes novos são códigos, tamanhos de formato ou contas sobre outra constante, e não ajuste fino.

### Lições

- Número guardado no Redis volta como texto, e o relógio simulado não o envelhece: teste que depende do prazo usa cache em memória.
- Job construído no `DataProvider` não conta como coberto pelo teste: o provider devolve uma função, e o teste cria o job.
- `strcmp` devolve a diferença dos bytes no Linux, e não sempre 1: comparar com `=== 1` só passa no Windows.
- Regra de validação tirada como "equivalente" precisa de teste com o valor e a ação na mesma requisição, como o navegador envia: em
  requisições separadas o Livewire devolve o valor padrão e esconde a falta da regra.
- No Windows, a suíte com cache em Redis e 16 processos esgota as portas do sistema (erro 10048): usar `--processes=8`.

### Decidido pelo dono (20/12/2026)

1. **"Sincronizado em" sem data:** trocado por "Ligado ao Google, ainda não sincronizado" (#332).
2. **Permissão nas ações do canal:** `ChannelCard` confere o papel de administrador ao abrir e em cada ação (#332).
3. **Identificador do Google com quebra de linha no fim:** fica como está; o valor vem do próprio Google.
4. **Prévia do SLA:** fica como está. No navegador, "015" e "+15" viram "15" sozinhos, então ninguém chega ao caso digitando.
5. **Correção que só muda um pedido forjado:** pode entrar sem esperar resposta, sempre com aviso ao dono.

Mudaram de comportamento: dia da semana que não é número é recusado ao salvar o expediente (#319; antes virava domingo, e só num pedido
forjado), e as linhas de log de zerar e de restaurar têm frase fixa, com os dados no contexto.

## Fechamento

- [x] **4.3 Gate no `app/` inteiro** (run 50615441670, 20/12/2026, 73 min, 91 jobs verdes)
  - Aceite: a lista padrão do `alvos.sh` vira `app`, a rodada agendada passa verde e o `CONSTRAINTS.md` diz "`app/` inteiro".
- [x] **Fase 5** do plano geral: README.

| Métrica | Antes (run 50490712690) | Agora (run 50615441670) |
|---|---|---|
| Ramos | 9.605 de 9.822 (97,79 %) | 9.601 de 9.601 |
| Mutantes | 18.512, com 2.740 vivos e 153 pulados (205 vivos a mais apareceram no checkpoint 4.A) | 17.456, nenhum vivo nem pulado |
| Por tempo | 106 | 11: 8 laços que não terminam (`ListChange`, `MediaPresentation`), 1 no `FlowValidator` e 2 na restauração do backup |

O relatório de ramos mostra linhas a 99,96 %: são quatro linhas que só abrem ou fecham um `match` no `Bell.php`, que o Xdebug não marca.
A checagem oficial de linhas, no job `tests`, dá 100 %. Os 11 por tempo, 8 erros e 1 erro de sintaxe contam como mortos: com o código
trocado, o teste não passa.

O gate é só semanal: uma PR que crie mutante vivo aparece na segunda-feira seguinte, não na própria PR.

### Conferência no staging (0.12.3-rc.2, 20/12/2026)

Todas as telas abertas no Chrome, sem erro no console. Testados com o WhatsApp conectado: envio de texto, `.doc` e `.xls` no formato
antigo, nota com Desfazer, etiqueta, número digitado sem o 9, busca, sino, backup, restauração e volta ao banco anterior.

Um defeito achado, anterior a este trabalho: em "Nova conversa" com quem já tinha ticket aberto, o texto digitado às vezes sumia (#333).

## Tamanho e prazo

São 26 fatias e 3 tarefas de preparo, com cerca de 40 vezes os mutantes da fase 2. Quem dita o ritmo é o CI: cada rodada avulsa leva de
14 a 35 min, e a fase 2 fechou 5 PRs em 2h40 com três em paralelo. Nesse ritmo são **15 a 25 horas de execução**, em várias sessões. O
checkpoint 4.A confirma a faixa: a P1 fechou 62 mutantes parecidos entre si em 52 min, e 26 fatias nesse tempo dão 22 h em série. Dá para parar no fim de qualquer onda: o que fechou fica protegido pelo gate.

## Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| Reescrita muda comportamento sem querer | alto | uma área por PR; teste do comportamento atual escrito antes de mexer; suíte inteira |
| Teste demais deixa a PR lenta | médio | limite de 10 % a mais no job `tests` (regra da spec), medido em cada checkpoint; reforçar teste existente antes de criar outro |
| T1 deixa a rodada semanal lenta | médio | só mutante vivo ou lento gasta o limite; medir na T1 e ajustar as fatias |
| Teste intermitente barra o gate | médio | corrigir na PR em que aparecer, com a causa; `SystemUpdateConcurrencyTest` segue sem causa conhecida |
| Família sem boa reescrita | médio | volta ao dono como pergunta, sem supressão |
