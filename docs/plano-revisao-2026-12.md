# Plano de revisão: código e testes (dez/2026)

Começado em 08/12/2026. Substitui planos anteriores. Pesquisa no código pelo CodeGraph; skills do agent-skills.

## Ponto de partida

- `app/`: 473 arquivos, ~36 mil linhas PHP. `tests/`: 523 arquivos, ~71 mil linhas, **4.182 testes** (2 linhas de teste por linha de app).
- Maiores pastas: `Feature/Livewire` (1.264 testes), `Feature/Inbox` (800).
- CI de PR ~6 min (paralelo + cobertura `--min=80`). A suíte não roda no pre-push.
- Base já boa: PHPStan nível max, phpat, auditoria de dependências, HMAC do webhook com `hash_equals`, mídia autorizada pelo ticket.

## Problema principal

Os testes quebram a cada mudança de tela sem que nada tenha dado errado. Isso é o que mais atrasa o desenvolvimento.

- ~1.370 `assertSee`/`assertDontSee`, 677 `assertStringContainsString`, 174 regex; **134 conferem marcação** (classe, `wire:`, `data-`).
- Detalhe interno: `QueueRenderCountTest` (44 testes sobre quando a Fila redesenha).
- Linter disfarçado de teste: `ThemeTokensTest` (613 linhas de regex no `app.css`).
- Ferramenta interna: `AmbienteDeTesteSeederTest` (568 linhas).
- Provável duplicação entre `Feature/Inbox` (serviço) e `Feature/Livewire` (tela), a confirmar.
- A exigência de 80% de cobertura incentiva testar linha em vez de comportamento.

## Critério para cada teste

| Decisão | Quando |
|---|---|
| Manter | prova comportamento ou regra de negócio |
| Unir | variações do mesmo caso: um teste com vários cenários |
| Trocar | checa HTML/marcação: passa a checar estado ou efeito |
| Apagar | detalhe interno, estilo, ferramenta de dev, duplicata |

Não se cortam testes de: permissões, webhook e entrada do WAHA, backup e restauração, motor do Bot e validação de fluxo, SLA e não lidas, envio/edição/apagamento de mensagem.

## Etapas

1. **Checagem de segurança** (só gera relatório, sem mudar código): autorização das ações dos componentes Livewire (21 sem `authorize`/`Gate`/`can`, por exemplo `Inbox/TicketTags`, `Inbox/Transcript`, `Inbox/NewConversation`, `Contacts/ContactCard`, `Settings/ChannelCard`, `Setup/Install`); rotas públicas `/restauracao` e `/restauracao/estado`; `/instalar` depois da configuração. Correção só de achado real, com aprovação. **Feita em 08/12: nada crítico ou alto; 3 achados baixos aguardam decisão (relatório só local, fora do git, por o repositório ser público).**
2. **Limpeza mecânica dos testes** (sem precisar entender o código): marcação, estilo, seeder, render-count reduzido.
   - Decisão do dono: o que fazer com `--min=80`.
   - Regra para testes novos no `AGENTS.md`/`CLAUDE.md` (sem `assertSeeHtml` de classe/`wire:`; um teste por comportamento).
   - Medir antes e depois: número de testes, tempo do CI, cobertura dos módulos críticos.
3. **Revisão de código por módulo** (Inbox, Bot, Backup, Settings…), unindo/trocando os testes do módulo no mesmo PR. Inclui as duplicatas Inbox × Livewire. Achados iniciais a conferir: `CreateNewUser` possivelmente morto (registro desligado no Fortify); `MessageMediaController` sem teste ligado segundo o CodeGraph. (O `firstOrCreate` do webhook foi conferido na etapa 1 e é seguro.)
4. **Desempenho e acessibilidade** (precisam do app rodando).

## Funções do Claude Code para a revisão

Já ligadas em 08/12 (`~/.claude/settings.json`, bloco `env`):
- `CLAUDE_CODE_SUBAGENT_EFFORT=medium`: esforço padrão de subagentes e agentes de workflow. Não vale para forks nem colegas de equipe.
- `CLAUDE_CODE_WORKFLOW_SUBAGENT_MODEL=claude-sonnet-5-5`: modelo dos agentes de workflow. Não está documentada; existe no changelog (2.1.296) e no binário 2.1.339.
- Também ligados, experimentais: Code Mode (`CLAUDE_CODE_EXPERIMENTAL_CODE_MODE=1`) e equipes de agentes (`CLAUDE_CODE_EXPERIMENTAL_AGENT_TEAMS=1`).

Ligadas em 08/12 no `.claude/settings.json` do projeto e no `REVIEW.md` da raiz:
- Hooks `TaskCompleted` e `TeammateIdle` → `.claude/hooks/quality-gate.php`: com PHP alterado, Pint (nos arquivos alterados) e PHPStan têm de passar (~1 min). Bloqueia por JSON; `onFailure` não vale para esses eventos.
- `REVIEW.md` na **raiz** com as regras de teste. O `/code-review` lê o da branch padrão (`main`), então só vale depois do merge; `REVIEW.md` dentro de `tests/` seria ignorado.

Ainda em aberto (decisão do dono):

| Função | Versão | Uso no plano |
|---|---|---|
| `/code-review` lê `REVIEW.md` (raiz e por pasta) | 2.1.333–334 | `tests/REVIEW.md` com as regras novas de teste; toda revisão cobra (etapa 2) |
| Hooks `TaskCreated`, `TaskCompleted`, `TeammateIdle` | equipes | Barram tarefa de equipe que termine com PHPStan/Pint falhando |
| `onFailure: "block"` nos hooks | 2.1.295 | Hook que falha ou estoura o tempo bloqueia em vez de deixar passar |
| Parâmetro `effort` do Agent | 2.1.292 | Esforço maior só na chamada que precisar |
| `permissions.blockWritesOutsideWorkingDirectories` | 2.1.314 | Nenhum agente escreve fora do projeto (modo automático + equipes) |
| `/doctor prompt-audit` | 2.1.283 | Auditar `CLAUDE.md`, `AGENTS.md`, `GEMINI.md` antes da etapa 2 |
| `/auto-mode-setup` | 2.1.304 | Revisar as regras do modo automático, já que o Code Mode avalia trechos de código |

## Em aberto

- O que mais atrasa: esperar o CI, rodar a suíte localmente ou consertar testes quebrados? (aposta: consertar)
- Limite de cobertura: baixar ou trocar por "módulos críticos com teste obrigatório".

## Andamento da etapa 2 (branch `test/limpeza-mecanica`, 08/12)

| | Antes | Depois |
|---|---|---|
| Testes (com cenários) | 4.659 | 4.629 |
| Suíte local (`--parallel`) | 3 min 33 s | 2 min 18 s |
| Cobertura (CI) | 97,3 % | 97,3 % |
| CI do PR (tests) | ~5 min 40 s | ~3 min 40 s |

- `ThemeTokensTest`: 41 → 26. Saíram os que procuram classes nas views ou fixam CSS exato; ficam contraste, foco, movimento reduzido e `text-white` sobre `bg-accent` (acessibilidade).
- `AmbienteDeTesteSeederTest`: 24 → 9. Ficam fumaça, setores, recusa em produção, disco de mídia, sem broadcast e idempotência.
- `QueueRenderCountTest`: fica como está (decisão do dono). Unir em 16 métodos manteve os 44 casos e deixou o arquivo mais longo; revisar na etapa 3, com o código da Fila.
- Regra para testes novos no `CLAUDE.md`.
## Etapa 3: Contatos + Mídia (branch `review/contatos-midia`, 08/12)

- SSRF da foto do contato corrigido (só `*.whatsapp.net`), com teste.
- Ficha do contato mostrando atendimentos de outros setores: mantido, é de propósito (decisão do dono).
- Código morto removido: `CreateNewUser` e o trait `ProfileValidationRules` (regras inline na tela de perfil).
- Testes: apagados os de classe CSS, HTML, duplicata e detalhe interno; marcação trocada por texto ou estado. Sem unir. 4.629 → 4.587.
- Onde a troca por texto enfraquecia o teste (botão Conversar, chips de etiqueta), ficou o `data-testid`.

## Etapa 3: Inbox, parte 1, a tela (branch `review/inbox`, 08/12)

- Correções: enviar numa aba velha depois de encerrar dava 404; o aviso de assumir dizia "Outra pessoa assumiu" quando ninguém assumiu. Cada uma com teste que falhou antes.
- Testes de `tests/Feature/Livewire` da Inbox: 596 → ~350 (proposta inteira, decisão do dono, incluindo tempo real e contagem de consultas). Suíte 4.587 → 4.340.
- Sem prova automática depois do corte: foco do painel, Esc nas respostas rápidas, opção "Fila geral (atual)" do select, regra de não redesenhar ticket ilegível.
## Etapa 3: Inbox, parte 2, serviços e ações (mesma branch, 09/12)

- Correções com teste: Nova conversa com WAHA fora do ar dava 500; contato e ticket duplicados pelo nono dígito (com a forma sem 9 restrita a celular antigo); eco de anexo lento virava bolha duplicada; Histórico deixou de carregar eventos de conversa.
- Testes de `tests/Feature/Inbox`: 823 → ~782; `QueueRenderCountTest` 44 → 9. Suíte 4.340 → ~4.267.
- Fica para depois (achados menores): trava da fusão de lid (MergeLidContact) sem a chave de ticket; lista da Fila sem limite; reserva do limite de envios não atômica.

## Etapa 3: Configurações (branch `review/configuracoes`, 09/12)

Escopo: telas de `/configuracoes/*` (menos Backups, que vai com o módulo Backup), Equipe e as páginas pessoais (perfil, aparência, alertas, segurança).

- Correções, cada uma com teste que falhou antes:
  - Desativar usuário e trocar senha agora derrubam os outros aparelhos, inclusive o "lembrar de mim", com o Redis de produção: `AuthenticateSession` e `LogoutInactiveUser` (antes do `auth`) no grupo web. A primeira versão apagava a tabela `sessions`, que a produção não usa; a revisão Opus pegou.
  - Aba desatualizada não religa canal desativado (`connect`/`requestPairingCode`).
  - Saiu "Excluir conta" do Perfil: apagava sem as travas da Policy (o único admin podia se apagar; nota em ticket dava 500).
  - Pequenos: mensagem de senha cita o mínimo de produção (12), URL do Coolify só https, "Salvo." da Empresa some ao editar, texto de ajuda de Canais corrigido.
- Código morto e simplificação: verificação de e-mail do perfil, `WahaSettings::isConfigured`, `move()` de Setores/Encerramento num trait, contagens de Retenção/Google numa consulta, volume dos alertas sem ida ao servidor.
- Testes: 379 revisados; apagados os de marcação/duplicata, trocadas asserções de HTML por estado. Ficaram, por decisão do dono, a trava FOR UPDATE dos setores, as duplicatas de permissão e o "botão pede confirmação" da importação. Suíte 4.266 → 4.193.
- Fica para depois: lista da Equipe sem limite (decisão de produto); `CompanyLogoTest` ainda lê o `x-data` do QR (única fonte da URL da logo); leve sobreposição entre `ImportNowCardTest` e `ChannelsScreenTest` na gravação dos dias de importação.

## Etapa 3: Bot e Backup (mesma branch, 09/12)

Decisões tomadas com o advisor, a pedido do dono.

- Bot, correções com teste que falhou antes:
  - A conversa do bot ganhou fila e worker próprios (`bot`). O bloco Esperar dorme dentro do job, e na fila `inbound` (um worker só) atrasava o recebimento de todos os canais.
  - A sessão nasce com prazo de 10 min: se a primeira execução morre antes de esperar, a expiração leva o cliente à fila. O comando de expiração anda por id e não para quando uma sessão falha.
  - O editor só diz "Rascunho salvo." quando o servidor gravou.
  - O bloco Enviar mídia só lê a pasta `bot/` do disco local.
  - Pergunta de e-mail ou número aceita a resposta com a assinatura do cliente.
  - Duplicar um workflow de nome longo não dá 500.
  - Pergunta não guarda em variável do sistema (`nome`, `empresa`...).
- Backup, correções com teste:
  - Enviar arquivo para restaurar não quebra quando o S3 fecha o stream.
  - Restaurar não dispara aviso falso de "backup atrasado": vale o arquivo mais novo no bucket.
  - Falha ao gravar no bucket deixa a causa no log.
- Código morto: `NodeData::raw`, modelo por bool, `RestoreRun::$committed`, `BackupCatalog::totalBytes`. A tela Automação deixou de carregar o grafo de todas as versões.
- Testes: só os das telas (Automação e Backup) foram cortados; motor, validação de fluxo, backup e restauração ficaram. Ficaram também, por decisão, duplicatas de permissão e quatro testes de backup de confiança média.
- Fica para depois:
  - Bot: CEP/telefone que juntam dígitos de palavras separadas; mensagem perdida quando o lock do ticket fica ocupado por mais de 15 s (com um worker só não acontece); edição simultânea do rascunho; teto para a soma dos Esperar.
  - Bot: o bloco Enviar mídia saiu da paleta (decisão do dono, 09/12): lia o disco local do worker, que no compose não monta o volume do app, e nada grava em `bot/`. Volta quando houver envio do arquivo pela tela (disco de mídia, prefixo `bot/`), num PR próprio. Pergunta com variável de nome reservado deixa de publicar até ser renomeada (a mensagem diz o motivo).
  - Backup (PR próprio de restauração, decisão do dono, 09/12): cópia do bucket cortada no meio vira "não parece um backup" (comparar com o tamanho do arquivo); passos antes da troca podem passar dos 840 s do job em banco grande; restauração despachada durante o backup diário apaga o envio; cache por id sobrevive à troca de banco; conferência do dump dentro da requisição; "Digite RESTAURAR" consulta o servidor a cada tecla.

- `--min`: a cobertura não caiu (97,3 %), então o `--min=80` fica como está; subir para o valor medido travaria os próximos cortes.

## Etapa 4: desempenho e acessibilidade (branch `review/etapa-4`, 09/12)

Relatório em `docs/relatorio-etapa-4-2026-12.md`. Medido localmente com o seeder e com uma carga de 20 mil tickets e 498 mil mensagens.

- Corrigido: troca de conversa congelava atrás do aviso de "digitando" ao WAHA (síncrono, 15 s), que também prendia workers do PHP-FPM (pool de 20). O aviso roda depois da resposta (`defer`), com timeout de 3 s. `#[Async]` foi descartado: trazia o estado antigo do componente.
- Nenhuma consulta de tela passou de 70 ms com a carga. Lighthouse de acessibilidade dá 100 em todas as telas.
- Decidido pelo dono (09/12): subir um WAHA com o Swagger ligado e revisar todas as requisições do app ao WAHA contra o Swagger real (rota, corpo, ids, códigos de resposta, tempos). Inclui medir a latência real do `/presence` para confirmar o timeout de 3 s.
- Entraram também (decisão do dono, 09/12): cache do `Setting::get` por requisição/job, índices (contato, etiquetas, Auditoria, trigram da busca de contato), "pular para o conteúdo/conversa", foco e Esc na folha de detalhes, movimento reduzido, aviso de mensagem nova ao leitor de tela.
- Fica para depois: limite da Fila, editor do Bot por teclado, pool do PHP-FPM (medir antes), prévia de foto sem foco preso.

## Pendentes menores das etapas 1 a 4 (branch `review/pendentes-menores`, 09/12)

Grupos escolhidos pelo dono: todos, na ordem A → B → E → C → D, com um PR no fim. Ficaram fora, cada um no seu PR: restauração do Backup, bloco "Enviar mídia", limite da Fila, editor do Bot por teclado, pool do PHP-FPM e WAHA contra o Swagger.

- **A. Segurança:**
  - `/avatares` com usuário inativo já estava fechado pelo `LogoutInactiveUser` no grupo web (prova no `SessoesEncerradasTest`); enumerar ids de contato é aceito, porque os contatos são globais.
  - Nome acima de 120 caracteres na Nova conversa dava 500 (coluna varchar(120)). Agora o nome tem teto de 120 e o telefone de 32, e a busca Ctrl+K corta em 100.
- **B. Inbox e Bot:**
  - CEP e telefone pegam a primeira sequência contígua de dígitos.
  - A mensagem do cliente não se perde com o lock do ticket preso: 50 tentativas, `maxExceptions=3` e `failOnTimeout`, conferidos com worker Redis real.
  - A publicação recusa Esperar que somem mais de 60 s entre duas perguntas ao cliente (`WaitBudget`). Fluxos já publicados só passam pela regra quando forem publicados de novo.
  - A fusão de lid toma a chave de abertura do ticket (`Ticket::lockOpening`, agora usada nos quatro lugares).
  - O teste sobreposto ChannelsScreen × ImportNowCard saiu.
  - Ficam como estão, por decisão: a reserva do limite de envios (não atômica, passa 1–2 mensagens), o LiveTyping com atendente ativo e a edição simultânea do rascunho.
- **E. Provas:** foco do painel, Esc do popover de respostas e quote-jump com movimento reduzido, em node:test com mutação. "Fila geral (atual)" já tinha prova (`InboxRoutingTest`, `SelectPlaceholdersTest`). "Não redesenhar ticket ilegível" fica sem teste: só daria para provar contando renders.
- **C. Acessibilidade:**
  - a prévia de foto/PDF prende o foco, e o botão diz "Ampliar imagem";
  - as abas Responder/Nota andam com as setas;
  - a alternância do 2FA virou botão;
  - com a folha aberta, Ctrl+K e o diálogo de confirmação recebem o Tab;
  - o foco vai ao conteúdo depois do wire:navigate;
  - o sino tem região viva.

  A folha segue sem `role=dialog` (o `aria-modal` esconderia as regiões vivas).
- **D. Desempenho** (medido no fluxie_carga):
  - índices `messages(ticket_id, id)`, `contacts(lower(name), id)` e o parcial de mídia;
  - webhook sem sessão nem cookie;
  - status e QR de Canais com timeout de 5 s;
  - filtro de setores do Histórico com EXISTS;
  - mapa da Equipe por consulta direta.

  Medidos e mantidos: Relatórios, o ticket do Histórico a cada render (M13), o EditorConfig (M14), a presença (M12), as 48 consultas de abrir ticket (revalidação de acesso proposital), `/broadcasting/auth` (2 canais por troca), Auditoria (0,05 ms com 560 mil eventos) e o Sino.
- **Relato do dono, encerrar demora a tirar o card da Fila:** o worker da fila `realtime` dormia 3 s com a fila vazia (`block_for` nulo), e a espera medida ia de 39 a 2.533 ms. Com `block_for` = 5 caiu para 2–45 ms. Quem encerra recebe também o evento `ticket-closed`, e a Fila relê na hora.
- **Revisão independente (Opus):**
  - `--sleep=0` no `worker.sh` para as filas da conexão `redis`: o sleep de 3 s depois de cada espera vazia ainda atrasava os avisos. Medido: até 2,1 s antes, até 48 ms depois.
  - O job do bot ficou com 50 tentativas: com 0, um worker morto faria o job voltar sempre.
  - "Digitando" do Esperar com timeout de 3 s.
  - CEP e telefone aceitam de novo espaços repetidos e barra.
  - A migration de índices recria do zero, para não ficar com índice inválido gravado como feito.
  - Conferido no navegador: prévia (com o foco devolvido, corrigido depois da primeira conferência), abas, folha + Ctrl+K e foco após navegar. O 2FA não foi conferido (nenhum usuário com 2FA no banco de carga).
  - Transferir também atualiza na hora a Fila de quem transferiu (evento `ticket-moved`, o mesmo do encerrar).
  - As listas de sugestão (etiquetas, respostas rápidas, menção) deixaram de ser parada de Tab quando têm rolagem (`tabindex="-1"`). Não foi conferido no navegador: o ambiente de medição já tinha sido apagado.
