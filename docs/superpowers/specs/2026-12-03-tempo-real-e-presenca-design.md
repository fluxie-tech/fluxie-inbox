# Tempo real nas telas e presença da equipe (03/12/2026)

Branch `feat/tempo-real-e-presenca`. Uma spec, um plano, **dois PRs em sequência** (decisão do dono): o PR 1 leva as correções
(partes 1 a 4) e chega antes à produção; o PR 2 leva a presença e a colaboração (partes 5 a 10).

## Por quê

- 02/12, produção: numa máquina com a aba aberta desde antes da atualização para a v0.4.0, clicar num cliente da Fila não abria a
  conversa ("congelava") até o F5. Reproduzido no local: quando a reconexão do Echo cai num app já atualizado, a aba fica com o JS
  velho e recebe HTML novo pelo morph do Livewire → dezenas de `Alpine Expression Error: Undefined variable` e nada avisa nem
  recarrega. Não existe verificação de versão dos assets. O `data-navigate-track` do Livewire 4.4 não cobre: compara só a query
  string (o Vite muda o nome do arquivo, `app-ABC.js`) e só age em `wire:navigate`, não no update de componente (clique na Fila).
- Medição no staging (03/12): o clique na Fila leva 0,57–0,75 s (TTFB ~0,5 s, morph ~0,1 s), Echo conectado, sem erro de CSP. Os
  4–10 s vistos no local eram o `php -S` (uma requisição por vez). Lentidão não é escopo desta leva.
- Editar o cadastro do contato não atualiza o nome na Fila nem no cabeçalho até clicar em outro cliente (relato do dono):
  `ContactCard::save` e `confirmGoogle` disparam `contact-saved` e ninguém escuta; `SaveContact` não transmite nada, então as
  outras telas nunca sabem.
- Histórico e Contatos não escutam nenhum evento: ficam parados até recarregar.
- O dono quer a equipe se enxergando ao vivo (quem está online, quem está vendo, quem está digitando) e proteção contra dois
  atendentes respondendo o mesmo cliente. Hoje o "digitando" do atendente vai só ao WhatsApp do cliente (`Presence::announce`).
- `PurgeOldDatabasesCommandTest::test_apaga_so_os_antes_com_mais_de_7_dias` falhou 1× no CI do #188 (`Output does not contain
  "2"`, linha 50): teste instável trava merge e esconde falha real.

## Objetivos

PR 1 (correções):
1. A aba com JS velho percebe a versão nova e se recompõe sozinha.
2. Contato salvo (ficha, Google ou bot) atualiza o nome na hora em todas as telas abertas, de todos os usuários.
3. Histórico e Contatos ao vivo.
4. Teste do PurgeOldDatabases estável (causa achada, não `retry`).

PR 2 (presença e colaboração):
5. Quem está vendo a conversa (iniciais no cabeçalho) e "Fulano está digitando…" acima do campo.
6. Confirmação no envio quando um colega respondeu enquanto você escrevia.
7. Assumir ao responder em conversa sem dono, quando só você está nela.
8. Online: ponto verde no Transferir, iniciais na linha da Fila e a tela **Equipe** (supervisor e admin).
9. @menção em nota interna, com aviso no sino.
10. Nota nova com destaque breve para quem está na conversa.

## Não objetivos e anti-objetivos

- Fora (dono, 03/12): rascunho do colega ao vivo, status manual (Disponível/Ausente/Pausa), rodízio automático, alerta de setor
  sem ninguém online, modo discreto para o cliente. O cliente continua vendo "digitando…" e o visto como hoje.
- Fora (dono, 02/12): tempo real em Relatórios e Configurações.
- **Anti-objetivo:** presença vazar o que o usuário não pode ver. Um atendente nunca sabe, pela presença, que existe conversa de
  outro setor nem quem está nela. Texto de cliente ou de rascunho **nunca** viaja pelo websocket (regra de `InboxEvent`).
- **Anti-objetivo:** recarregar a página e perder o que o atendente estava escrevendo.
- **Anti-objetivo:** "fantasma" — colega aparecer vendo/online minutos depois de fechar a aba.
- Sem "visto por último" de quem está offline: o Reverb não avisa o servidor quando alguém sai, e guardar isso exigiria sinal
  periódico de cada tela.

## Abordagens

### Presença (escolhida pelo dono: 1)

1. **Presença nativa do Reverb + o "digitando" que já vai ao servidor (escolhida).** Canais `presence-*` do Reverb para online e
   "vendo": o Reverb sabe quem está conectado e avisa `joining`/`leaving` quando a aba fecha ou a rede cai, sem limpeza nossa. O
   "digitando" aproveita a chamada que o navegador já faz ao servidor a cada 5 s (`ComposesMessages::typing`, para o WhatsApp),
   que passa a transmitir um evento aos colegas — passa pela autorização `reply` e pelo limite de chamadas que já existem. A
   confirmação do envio é conferida no servidor.
2. **Tudo pelo servidor com marcas no Redis** (padrão do `ClientPresence`): abrir/fechar conversa e batimento periódico gravam
   marcas com prazo. Conhecido, mas deixa "fantasmas" por alguns segundos e põe requisição periódica em cada tela.
3. **Tudo entre navegadores (`whisper`)**: o mais rápido, mas o "digitando" não passaria pela regra de quem pode responder e a
   conferência do envio teria de ser montada à parte.

### Versão dos assets (call do Claude, aceita pelo dono)

1. **Recarregar sozinho (escolhida).** O rascunho do campo de resposta já fica salvo no navegador (`resources/js/draft-store.js`).
2. Aviso com botão "Recarregar": mais seguro para formulários abertos, mas deixa o atendente operando com tela quebrada até clicar.
3. `data-navigate-track` do Livewire: não cobre (ver Por quê).

### Resposta dupla (dono)

Aviso + confirmação no envio (escolhida). Alternativas descartadas: só avisar; bloquear o campo enquanto o colega digita (atrapalha
quando o colega só deixou o rascunho aberto). Produtos de mercado (Help Scout "Traffic cop", Zoho Desk, Freshdesk) tratam como
aviso, não como trava.

### Assumir ao responder com outro colega presente (dono)

Volta ao botão Assumir de hoje (escolhida). Descartadas: perguntar no Enviar; sempre assumir ao enviar.

## Desenho

### PR 1

#### 1. Versão dos assets

- A versão é `Vite::manifestHash()` (já existe no Laravel; muda a cada build). A página publica a versão com que abriu (meta
  tag no layout, como `reverb-key`).
- Toda resposta de update do Livewire leva a versão atual do servidor (cabeçalho, por middleware nas rotas do Livewire, ou pelo
  gancho de resposta do Livewire — o builder escolhe o ponto mais estreito).
- No navegador, um gancho de requisição do Livewire compara as duas. Diferentes → recarrega a página **antes** de aplicar o morph
  (o HTML novo não chega ao JS velho). Também confere na reconexão do Echo (`realtime-reconnected` em `alerts.js`), para a aba
  parada sem clique.
- Formulário com dado não salvo (ficha em edição, modal aberto): o rascunho do campo de resposta já sobrevive; o resto é perda
  aceita, porque continuar com o JS velho quebra a tela de qualquer jeito. Builder confere que o `draft-store` grava antes do
  `reload`.
- Laço infinito proibido: se depois de recarregar a versão ainda não bater (CDN/cache servindo o manifesto velho), não recarrega
  de novo em menos de 1 min (marca no `sessionStorage`).
- Em teste/local sem build (`Vite::manifestHash()` nulo), a verificação fica desligada.

#### 2. Contato ao vivo

- Evento novo `ContactUpdated` (padrão dos eventos de hoje: `ShouldBroadcast`, `ShouldDispatchAfterCommit`, fila `realtime`,
  canal privado `inbox`, só `contact_id` no payload, nunca nome nem texto).
- Disparado num ponto só: onde o contato é gravado (`SaveContact`; e os caminhos que gravam nome sem ele, como
  `PullContactFromGoogle::confirm`, `FillContactName`, `CreateContact` — o builder lista todos pelo grafo e escolhe entre
  disparar em cada ação ou num observer do `Contact` restrito aos campos que aparecem na tela).
- Ouvintes: a Fila (`Inbox`, lista e cabeçalho), a tela Contatos e o Histórico re-renderizam só se o contato está na tela;
  `ContactCard` com o formulário aberto não se re-renderiza (regra de hoje do `refresh`). O `contact-saved` local passa a ser
  ouvido pela própria tela (atualiza na hora, sem esperar o websocket) ou some, se o evento cobrir — call do builder.

#### 3. Histórico e Contatos ao vivo

- `History\Index` escuta `ticket.updated` e `message.created`; `Contacts\Index` escuta `contact.updated` e contato novo
  (`CreateContact`, `ResolveContact` na chegada de mensagem — o mesmo `ContactUpdated` ou um `ContactCreated`, call do builder).
- Re-renderiza mantendo filtros, busca e página (já ficam em `#[Url]`/propriedades); com ficha em edição ou modal aberto, não
  re-renderiza (mesmo critério do `ContactCard::refresh`).
- Respeita `realtime-reconnected` como as outras telas.
- Custo: lista paginada de 25; um evento por mudança. Se a produção mostrar rajada (importação de histórico), o builder pode
  agrupar com `wire:poll`-free debounce no cliente; não pré-otimizar.

#### 4. Teste instável do PurgeOldDatabases

- `superpowers:systematic-debugging` antes de mexer. Hipóteses: o teste conta bancos `<ativo>_antes_AAAAMMDDHHMM` por `LIKE` no
  Postgres compartilhado entre processos do `--parallel` (sobra de outro teste ou de outro processo); `CREATE DATABASE`
  concorrente no `template1`. Corrigir a causa (nome único por processo, contar só os criados pelo teste), nunca com `retry`.

### PR 2

#### 5. Quem está vendo e quem está digitando

- Canal de presença por conversa, `presence-ticket.{id}`. Autorização em `routes/channels.php`: usuário ativo que **vê** o ticket
  (`TicketPolicy::view` / `readableBy`). Dados do membro: `id`, `name`, iniciais — nada mais.
- **Estar no canal = acompanhar; estar vendo = anúncio.** A tela assina o canal de toda conversa que mostra (a aberta e as da
  Fila, parte 8). Os dados do membro vêm da autorização no servidor, iguais para todos. Quem está com a conversa **aberta**
  anuncia `viewing` por `whisper` no próprio canal ao abrir, e `left` ao trocar de conversa; quando alguém entra no canal
  (`joining`), quem está vendo anuncia de novo, para o recém-chegado saber. Aba em segundo plano continua "vendo".
- **Batimento por `whisper` (call do Claude, depois do builder check):** o Reverb agrupa membros por usuário (`member_added` só na
  1ª conexão, `member_removed` só na última), então fechar a aba que via não gera `leaving` se outra aba do mesmo usuário ainda
  está no canal (caso comum: a Fila assina as conversas listadas), e queda suja só vira `leaving` no ping do Reverb (60–120 s).
  Por isso quem vê reanuncia `viewing` a cada 15 s, com um id de aba no `data` (objeto, nunca string); o receptor apaga o
  "vendo" de quem não renovou em 45 s, e também no `left` e no `leaving`. O batimento passa só pelo Reverb (nenhuma requisição
  ao PHP), então não contradiz o "sem sinal periódico ao servidor". O estado no receptor é por usuário + aba; a identidade do
  remetente vem do `metadata.user_id` que o Reverb carimba (2º argumento do callback no Echo 2.6), nunca do `data`.
  Uma aba nova do mesmo usuário não dispara `joining` nos outros: ela pede o estado com um `whisper` de pedido ao entrar.
- Cabeçalho da conversa: iniciais dos colegas presentes (o próprio usuário não aparece), até 3 e "+N", com o nome completo no
  `title`/leitor de tela.
  ```
  Jessé · 2026-000010            [MA] [JP] 👁
  ```
- Digitando: `ComposesMessages::typing` (já chamado a cada 5 s com limite) passa a disparar também `AgentTyping` (`ticket_id`,
  `user_id`, `on`) no canal `presence-ticket.{id}`. Só quem pode `reply` gera; o evento não carrega texto. A tela mostra
  "Maria está digitando…" acima do campo; some com `on=false`, com o `leaving` dela ou depois de 8 s sem renovar (o navegador
  renova a cada 5 s). Gravação de áudio: "Maria está gravando áudio…", pelo mesmo caminho (`recording`).
- Nota interna não gera "digitando" (o `typingPresence` já para em `composer-mode` = nota).

#### 6. Confirmação no envio

- Ao começar a escrever, o navegador guarda a **âncora**: o maior `message_id` que a tela mostra (regras de restauração e do que
  conta: item 2 das calls do Claude, no fim). A âncora vai junto com o Enviar.
- No servidor, antes de gravar: há mensagem `OUT` com id maior que a âncora, de **outro** usuário do painel ou do celular? Se
  sim, não envia e devolve a pergunta: **"Maria respondeu enquanto você escrevia. Enviar mesmo assim?"** (do celular: **"Chegou
  uma resposta pelo celular enquanto você escrevia. Enviar mesmo assim?"**) com Enviar / Cancelar (padrão do `confirm-dialog` de
  hoje). Confirmado, envia sem nova checagem. Bot, aviso automático e as do próprio usuário não contam.
- Vale também para mídia e áudio.
- A checagem é no servidor (não dá para burlar fechando o aviso); o aviso "digitando" é só a dica antes.

#### 7. Assumir ao responder

- Hoje `TicketPolicy::reply` exige `EM_ATENDIMENTO` com responsável; conversa `AGUARDANDO` mostra o botão Assumir.
- Novo: conversa na fila humana, sem responsável, que o usuário pode `claim`, e **nenhum colega vendo** (anúncio `viewing` da parte 5) →
  o campo de resposta aparece; Enviar = `ClaimTicket` + envio, na mesma ação. O `ClaimTicket` já garante que só um vence: se
  outro assumiu entre a tela e o clique, o envio não sai e a tela mostra que a conversa foi assumida por Fulano (texto do
  rascunho preservado).
- Com outro colega presente → volta o botão Assumir com "Maria também está aqui".
- A presença decide só o que a tela mostra; a regra de quem pode assumir continua no servidor (`claim`).
- Pendente (`PENDENTE`) continua sem resposta e sem assumir (regra de hoje).

#### 8. Online, linha da Fila e tela Equipe

- Canal de presença geral `presence-team`: todo usuário ativo logado entra em qualquer tela do app (layout). Membro: `id`, `name`,
  iniciais. Uma pessoa com várias abas conta como uma (o Reverb agrupa por `user_id`).
- **Transferir:** ponto verde ao lado de quem está online na lista de pessoas.
- **Linha da Fila:** iniciais de quem está em cada conversa, até 3 e "+N", só colegas.
  ```
  ● Jessé            2026-000010   [MA][JP]   3 min
    Bom dia, preciso de um orçamento.
  ```
- **Um mecanismo só, sem vazamento:** a presença numa conversa é sempre o canal `presence-ticket.{id}` da parte 5, que a Fila
  já assina para cada conversa que ela lista. "Vendo" é o estado anunciado por `whisper` dentro desse canal (parte 5), que só
  chega a membros autorizados pela regra `view`. Ninguém recebe presença de conversa que não pode abrir. A regra de visibilidade é
  por ticket (`Ticket::scopeVisibleTo`: as próprias, pendentes, aguardando sem setor ou do setor, em atendimento do setor), não por
  setor; por isso canal por setor e `whisper` de `ticket_id` no canal geral foram descartados (vazariam id de conversa alheia).
  - Custo: uma autorização (`/broadcasting/auth`) por conversa listada ao abrir a Fila e a cada conversa que entra na lista
    (Fila típica ≤ 40); sai do canal quando a conversa deixa a lista. O builder mede no staging; se pesar, a alternativa é o
    servidor perguntar ao Reverb os membros (`GET /apps/{id}/channels/presence-ticket.{id}/users`, `ChannelUsersController`) só
    das conversas na tela — call que volta ao dono.
- **Tela Equipe** (menu lateral, ícone de pessoas, rótulo "Equipe"; só supervisor e admin — `canSeeAllSectors`): uma linha por
  usuário ativo, online/offline (do `presence-team`), em qual conversa está agora (link; a tela assina os canais
  `presence-ticket.{id}` das conversas abertas — supervisor e admin podem ver todas — e lê os anúncios `viewing`) e quantas
  conversas tem em atendimento (consulta no banco, atualizada por `ticket.updated`).
  ```
  Equipe
  ● Maria     online    em 2026-000010 (Jessé)    3 em atendimento
  ● João      online    na Fila                    1 em atendimento
  ○ Ana       offline                              0
  ```

#### 9. @menção em nota interna

- No modo nota, digitar `@` abre a lista de colegas ativos que **podem ver** aquela conversa (mesma regra do `view`); escolher
  insere `@Nome`.
- Ao salvar a nota, cada mencionado (que pode ver o ticket) recebe uma notificação nova `NoteMention` no sino (padrão do
  `TicketAssigned`: só `ticket_id` e `note_id`, nível `comum`, com som); o clique abre a conversa. Mencionar a si mesmo ou quem não
  vê o ticket não avisa ninguém.
- As menções ficam gravadas na nota (coluna ou tabela, call do builder) para o texto mostrar `@Maria` destacado.

#### 10. Nota nova com destaque

- Já funciona ao vivo: `TakesNotes::saveNote` dispara `TicketUpdated` e o `Transcript` dos outros se re-renderiza. Falta só o
  destaque breve na nota que chegou (mesma ideia da bolha de mensagem nova, `skipTransition`/`newestId`), sem som.

## Restrições

- Laravel 13, Livewire 4.4, Reverb, Echo (`laravel-echo` + `pusher-js`) já instalados. Nenhum pacote novo.
- `REVERB_APP_ACCEPT_CLIENT_EVENTS_FROM` já é `members` (whisper liberado só para membros de canal de presença).
- Eventos: só ids no websocket (`InboxEvent`); fila `realtime`; `ShouldDispatchAfterCommit`.
- Autorização sempre no servidor (`channels.php`, policies); a presença só muda o que a tela mostra.
- CSP atual (coletor ativo): nada de `eval`/inline novo.
- Rate limit: o "digitando" reaproveita o limite de `announcePresence`; nada de chamada nova por tecla.
- Sem atalhos de teclado (regra do dono).
- `DESIGN.md` atualizado no mesmo commit quando o descrito mudar (tela Equipe, cabeçalho, Fila).
- Conferência visual nas resoluções 720p, 1080p e 2K (conferente-visual), com dois navegadores e login de atendente no staging.
- Production só pelo botão do app, com OK do dono.

## Fica com o builder

- Ponto exato do cabeçalho de versão (middleware x gancho do Livewire) e do gancho no JS.
- Disparar `ContactUpdated` por ação ou por observer; `ContactCreated` separado ou não; destino do `contact-saved`.
- Como quem entra no `presence-team` recebe o "em qual conversa" dos outros.
- Formato de gravação das menções.
- Componentes Flux free antes de criar componente nosso (avatar/iniciais, badge).
- Ordem das tarefas dentro de cada PR.

## Respostas do builder check (03/12)

O revisor (revisor-design) conferiu no código: `whisper` em canal de presença funciona com `accept_client_events_from=members`
(não membro recebe 4009); o Reverb carimba o `user_id` do remetente; o `data` do whisper tem de ser objeto; `member_added`/
`member_removed` são por usuário; `Livewire.interceptRequest` vê os cabeçalhos em `onResponse` e cancelar ali evita o morph
(já existe um `interceptRequest` em `resources/js/system-update.js`, `createRestartGuard`, para reaproveitar);
`/broadcasting/auth` não tem limite e o Pusher reautoriza cada canal a cada reconexão.

**Do dono:**
- Resposta pelo celular (`origin = fora_do_painel`, sem autor) chegada enquanto você escrevia **também pede confirmação**, com texto
  genérico: **"Chegou uma resposta pelo celular enquanto você escrevia. Enviar mesmo assim?"**.

**Calls do Claude (o dono confere na leitura):**
1. **Fantasma:** batimento por `whisper` (parte 5). `REVERB_APP_PING_INTERVAL` não muda.
2. **Âncora da confirmação (parte 6):** em vez de relógio, o maior `message_id` que a tela mostrava quando o rascunho começou
   (ou foi restaurado do `localStorage`, ou a conversa foi trocada com rascunho guardado — nesses casos a âncora é o maior id
   visível no momento da restauração). Contam: mensagens `OUT` com id maior que a âncora, de outro usuário do painel (texto com
   o nome) ou do celular (texto genérico acima). Não contam: as do próprio usuário (inclusive de outra aba), bot, aviso
   automático, despedida. A âncora vai junto no Enviar de texto, mídia e áudio.
3. **Custo dos canais:** a tela Equipe assina só conversas `AGUARDANDO` e `EM_ATENDIMENTO` (pendentes do bot ficam fora).
   "Pesar" no staging = abrir a Fila cheia (40 conversas) leva mais de 2 s até as iniciais aparecerem, ou p95 do
   `/broadcasting/auth` acima de 300 ms. Reconexão em massa (deploy, restart do Reverb): reassinar com atraso aleatório de 0 a
   10 s por aba.
   **Plano B (entra se "pesar"):** a Fila deixa de assinar os canais das conversas listadas; só a conversa aberta assina. A linha
   da Fila passa a perguntar ao servidor, que consulta o Reverb (`GET /apps/{id}/channels/presence-ticket.{id}/users`,
   `ChannelUsersController`) só para os tickets da página; como só quem tem a conversa aberta é membro, "membro" volta a
   significar "vendo" nesse modo. O cabeçalho, o "digitando" e o Assumir não mudam (continuam no canal da conversa aberta).
4. **Acesso perdido com canal assinado:** a tela sai do canal quando a conversa sai da lista; o `AgentTyping` leva só ids
   (`ticket_id`, `user_id`, `on`), o nome vem da lista de membros. O resíduo (cliente adulterado que nunca larga o canal ver
   iniciais de uma conversa cujo id já conhecia) é aceito.
5. **Abas já abertas hoje:** a verificação de versão só existe no JS novo; abas abertas antes do deploy desta versão continuam
   sem proteção (o dono avisa a equipe para dar F5 depois de atualizar para esta versão). Teste de aceite manual: adulterar a
   meta de versão ou trocar por dois builds no staging.
6. **Versão:** lida uma vez no carregamento do JS (o `wire:navigate` troca o `<head>`); composta por `Vite::manifestHash()` e o
   hash dos scripts do Livewire e do Flux (o manifesto do Vite não os cobre); também confere as respostas de `wire:navigate`.
7. **Assumir ao responder:** presença desconhecida (websocket caído, sem `here` ainda) conta como "tem colega" → botão Assumir.
