# Plano: ramos e mutação a 100 % no `app/` inteiro (fase 4)

**Spec de origem:** `docs/specs/ramos-e-mutacao-100.md`. **Plano geral:** `tasks/plan.md`. **Tarefas:** `tasks/todo.md`.
**Base por arquivo:** `ramos-e-mutacao-100-app-base.txt`.
**Status:** aprovado pelo dono em 19/12/2026, com D1 a D3 como propostas. Para em cada checkpoint.

## O que a medição mostrou

Run 50490712690 do `qualidade-semanal`, na `main` (`650e0066`), 19/12/2026, 69 min. Coube nos limites de tempo, sem fatia perdida.

| Métrica | `app/` inteiro | Módulos protegidos (já em 100 %) |
|---|---|---|
| Arquivos | 499 (303 têm algo a fechar) | 101 |
| Ramos | 97,79 % (9605/9822); 237 na lista de descobertos | 100 % |
| Mutação | MSI 85,08 %: 18.512 mutantes, 2.740 vivos | 100 % |
| Fora da conta | 153 pulados e 106 mortos por tempo | 0 pulados e 5 por tempo, com prova |

Quatro achados mudam a forma do trabalho:

1. **O número real de vivos pode chegar a 2.999.** O Infection pula o mutante quando os testes que passam pela linha somam mais de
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

- [ ] **T1 Nenhum mutante pulado nem morto só por lentidão** (D1)
  - Aceite: `timeout` em 600 s; pulados listados no `mutantes-vivos.txt`; rodada avulsa dos 10 arquivos com mais pulados e por tempo
    com `skippedCount: 0`; a contagem de vivos deste plano é refeita. Por tempo que sobrar ganha prova.
  - Arquivos: `infection.json5`, `.github/scripts/merge-infection.php`. Depende de: D1. Tamanho: S.
- [ ] **T2 Ramos fantasmas do `metodo(...)`**
  - Aceite: primeiro a prova numa rodada avulsa só do `Holidays.php`, trocando por função anônima. Se confirmar, os outros dois. Se não,
    os ramos voltam às fatias L3 e S2.
  - Arquivos: `Holidays.php`, `ContactFieldRules.php`, `TicketQueue.php` e quem os chama. Depende de: nada. Tamanho: S.
- [ ] **P1 Permissão em cada ação das telas** (piloto: valida as regras e o ritmo)
  - Aceite: para cada uma das 63 chamadas, quem não tem a permissão recebe 403 e nada muda no banco. As três sem outra tranca vêm
    primeiro. Um dataset por tela. Nenhum
    `MethodCallRemoval` de `authorize` vivo nas 17 telas.
  - Arquivos: só `tests/`. Depende de: nada. Tamanho: M (um commit por até 5 telas).

**Checkpoint 4.A (parar e mostrar ao dono):** números refeitos, tempo real por fatia e prazo corrigido.

## Ondas 1 a 5: uma PR por fatia, um commit por até 5 arquivos

As contagens já descontam os 40 ramos da T2 e os 63 vivos da P1.

### Onda 1: base que as outras áreas usam

| Fatia | Área | Arquivos | Ramos | Vivos | Pulados | Por tempo |
|---|---|---|---|---|---|---|
| S1 | Segurança e entrada HTTP | 16 | 11 | 112 | 2 | 7 |
| S2 | Textos, regras e enums | 25 | 15 | 122 | 10 | 36 |
| S3 | Modelos, ajustes e avisos | 33 | 12 | 108 | 44 | 5 |

### Onda 2: Inbox por dentro

| Fatia | Área | Arquivos | Ramos | Vivos | Pulados | Por tempo |
|---|---|---|---|---|---|---|
| I1 | Inbox: mídia do WhatsApp | 3 | 5 | 115 | 0 | 2 |
| I2 | Inbox: mensagem que chega | 9 | 3 | 121 | 0 | 0 |
| I3 | Inbox: resposta, anexo e expediente | 16 | 17 | 111 | 0 | 2 |
| I4 | Inbox: contato e presença | 9 | 8 | 104 | 1 | 0 |
| I5 | Inbox: ticket, fila e conversa na tela | 12 | 8 | 67 | 38 | 10 |
| I6 | Inbox: nova conversa, histórico e recuperação | 10 | 5 | 80 | 0 | 5 |
| A1 | Ações | 25 | 9 | 126 | 3 | 1 |

### Onda 3: filas, WhatsApp e Google

| Fatia | Área | Arquivos | Ramos | Vivos | Pulados | Por tempo |
|---|---|---|---|---|---|---|
| J1 | Filas de mensagem | 11 | 5 | 119 | 0 | 0 |
| J2 | Outras filas e comandos | 24 | 5 | 119 | 0 | 2 |
| G1 | Google: conexão e chamadas | 5 | 7 | 98 | 4 | 0 |
| G2 | Google: campos do contato | 10 | 15 | 71 | 0 | 0 |
| W1 | WhatsApp (WAHA) | 12 | 7 | 90 | 0 | 0 |
| M1 | Fotos e relatórios | 4 | 4 | 102 | 0 | 0 |

### Onda 4: sistema e configuração

| Fatia | Área | Arquivos | Ramos | Vivos | Pulados | Por tempo |
|---|---|---|---|---|---|---|
| U1 | Atualização do sistema | 11 | 25 | 108 | 0 | 0 |
| R1 | Zerar o sistema, encerramento automático e instalação | 14 | 6 | 100 | 0 | 2 |
| L3 | Configuração: horários, feriados e encerramento | 5 | 2 | 127 | 0 | 0 |
| L4 | Configuração: canais, setores e equipe | 7 | 2 | 134 | 0 | 0 |
| L5 | Configuração: sistema, backup e empresa | 5 | 4 | 82 | 0 | 0 |

### Onda 5: telas do dia a dia

| Fatia | Área | Arquivos | Ramos | Vivos | Pulados | Por tempo |
|---|---|---|---|---|---|---|
| L1 | Tela Inbox: escrever e agir | 6 | 1 | 86 | 0 | 1 |
| L2 | Tela Inbox: fila e conversa | 10 | 3 | 87 | 34 | 28 |
| L6 | Sino, menu, busca e equipe | 8 | 9 | 110 | 0 | 0 |
| L7 | Contatos e Automação | 7 | 6 | 93 | 17 | 1 |
| L8 | Histórico, relatórios, auditoria e instalação | 6 | 3 | 85 | 0 | 0 |

**Aceite de cada fatia:** rodada avulsa dos arquivos dela com 0 ramo descoberto e 0 mutante vivo, sem cobertura ou pulado; suíte
inteira, PHPStan, PHPMD e CI verdes; equivalentes reescritos e números movidos listados na PR.

**Verificar:** `composer check:task` e `gh workflow run qualidade-semanal.yml --ref <branch> -f arquivos="<arquivos da fatia>"`.

**Dependências:** a onda 1 vem antes porque mexe em classes usadas por todas. Fatia com pulados ou mortos por tempo
depende da T1. Dentro de uma onda as fatias são independentes: até três em paralelo, cada uma em worktree e banco próprios.

**Checkpoint no fim de cada onda (4.B a 4.F, parar e mostrar ao dono):** uma PR pequena acrescenta a área pronta à lista padrão do
`alvos.sh`, para ela não regredir, e a rodada completa passa verde na `main`.

## Fechamento

- [ ] **4.3 Gate no `app/` inteiro**
  - Aceite: a lista padrão do `alvos.sh` vira `app`, a rodada agendada passa verde e o `CONSTRAINTS.md` diz "`app/` inteiro".
- [ ] **Fase 5** do plano geral: README.

## Tamanho e prazo

São 26 fatias e 3 tarefas de preparo, com cerca de 40 vezes os mutantes da fase 2. Quem dita o ritmo é o CI: cada rodada avulsa leva de
14 a 35 min, e a fase 2 fechou 5 PRs em 2h40 com três em paralelo. Nesse ritmo são **15 a 25 horas de execução**, em várias sessões. O
checkpoint 4.A troca a estimativa por tempo medido. Dá para parar no fim de qualquer onda: o que fechou fica protegido pelo gate.

## Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| Reescrita muda comportamento sem querer | alto | uma área por PR; teste do comportamento atual escrito antes de mexer; suíte inteira |
| Teste demais deixa a PR lenta | médio | limite de 10 % a mais no job `tests` (regra da spec), medido em cada checkpoint; reforçar teste existente antes de criar outro |
| T1 revela mais vivos | médio | no máximo 259, já somados no pior caso |
| T1 deixa a rodada semanal lenta | médio | só mutante vivo ou lento gasta o limite; medir na T1 e ajustar as fatias |
| Teste intermitente barra o gate | médio | corrigir na PR em que aparecer, com a causa; `SystemUpdateConcurrencyTest` segue sem causa conhecida |
| Família sem boa reescrita | médio | volta ao dono como pergunta, sem supressão |
