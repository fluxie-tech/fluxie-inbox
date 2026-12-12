# 03 · Telas: mudanças de layout e fluxo

**Regra deste documento:** fora do Inbox, ele só redesenha funções que já existem. Se algo descrito aqui não existir no código, não implemente: trate como ideia e pergunte. As funções novas aprovadas estão só em `04-ideias.md`.

Larguras de referência: desktop de 1280 a 1920 px e celular de 390 px. Entre 640 e 1023 px vale o layout de celular com conteúdo mais largo.

Em **toda** tela logada, cinco estados têm de existir. Os quatro primeiros aparecem em cada tela; o último é global.

| Estado | Como aparece |
|---|---|
| Vazio | Componente de estado vazio, com uma frase do que vai acontecer e a ação, só se houver |
| Carregando | Skeleton no formato do conteúdo, sem spinner de página inteira |
| Erro | Estado vazio com ícone `danger-soft`, “Não deu para carregar…”, “Nada se perdeu.” e o botão “Tentar de novo” |
| WhatsApp desconectado | Estado em “Agora” no sino, com ponto vermelho, e toast que fica até ser fechado, igual em todas as telas. Administrador vê “Ver canais” |
| Tempo real reconectando | Nos primeiros 30 s nada aparece; depois vira “Sem conexão com o servidor” em “Agora” e no toast |

---

## Shell, `<head>` e marca

- **Desktop:** menu lateral de 240 px (ver `02-componentes.md`). No Inbox ele vira trilho de 56 px por padrão. A pessoa pode expandir, e a escolha fica lembrada por pessoa.
- **Celular:** barra superior de 56 px e barra inferior de 68 px. A barra inferior some dentro da conversa e nas folhas.
- **Marca do cliente** (Configuração › Empresa):
  - logo ou monograma (inicial do nome, `accent` sobre `accent-foreground`, `radius-md`) no topo do menu, na tela de login, na instalação e nos e-mails;
  - o nome aparece ao lado e no título da aba.
- **Título da aba:** `({{não lidas}}) {{Tela}} · {{Empresa}}`. O contador some quando é zero.
- **`<head>`:**
  ```html
  <link rel="icon" href="/favicon.ico" sizes="48x48">
  <link rel="icon" href="/favicon.svg" type="image/svg+xml">
  <link rel="apple-touch-icon" href="/apple-touch-icon.png">
  <link rel="manifest" href="/site.webmanifest">
  <meta name="theme-color" content="#1763D1" media="(prefers-color-scheme: light)">
  <meta name="theme-color" content="#0D131D" media="(prefers-color-scheme: dark)">
  ```
  O `name` do manifest é genérico (“Atendimento”). Se der, sirva o manifest por rota, com `name` igual ao nome da empresa.

---

## Inbox (a mais importante)

### Fila: urgência em primeiro lugar

A urgência é o diferencial do produto, então ela fica no topo da Fila e é a ordem padrão.

Ordem do cabeçalho da Fila, de cima para baixo:

1. **Título “Fila”**, com o segmentado de densidade (ícones `bars-3`/`bars-4`, com rótulos acessíveis “Confortável” e “Compacto”) e o botão primário de ícone “Nova conversa” (`pencil-square`).
2. **Resumo de urgência** (componente novo `.urg`). É um cartão `surface` com três colunas separadas por linha vertical:
   - **N esperando resposta:** tickets abertos e visíveis à pessoa com `waiting_since` preenchido;
   - **N fora do SLA:** quantos desses passaram do SLA do setor. Fica em `danger`, com `exclamation-triangle`. Com zero, vira “0” em `ok`, com check. É um botão: leva para a aba Aguardando, já em “Mais urgente”, com o foco no primeiro card;
   - **N min mais antigo:** a maior espera.

   É atualizado em tempo real, pelo mesmo evento que redesenha a Fila. Tem `role="status"`, mas **sem** `aria-live` a cada segundo: anuncia só quando “fora do SLA” muda. Some quando ninguém espera resposta.
3. **Segmentado de ordem “Mais urgente / Mais recente”** (`fire` / `clock`). Fica sempre visível e substitui o botão de alternar de hoje (`QueueSort::other()`). A escolha continua salva por pessoa (`users.queue_sort`), e o padrão é `urgente`.
4. **Busca** (“Nome, telefone ou protocolo”).
5. **Abas:** Todos, Aguardando, Meus e Encerrados, com contadores. A aba “Pendentes” de hoje deixa de existir: vira o grupo recolhido “Na automação”, no topo da lista.
6. **Filtro por etiqueta:** chips das etiquetas mais usadas e “Mais…”. Um clique filtra, o chip ativo ganha anel `accent` e um segundo clique limpa.

A lista:

- Em “Mais urgente”, a ordem é a da consulta atual (`TicketQueueQuery`): quem espera resposta vem primeiro, o mais antigo antes. Em seguida vem o **divisor “Já respondidos · aguardam o cliente”** e, depois dele, os respondidos, pela última mensagem do cliente. Em “Mais recente” não há divisor.
- Card de ticket conforme `02-componentes.md`. O tempo de espera colorido pelo SLA é a informação mais forte do card.
- O card que recebe mensagem sobe para o novo lugar (View Transition atual, 200 ms).
- Estados: Fila vazia (“Ninguém esperando”), filtro sem resultado (“Nada por aqui” e “Limpar filtro”), carregando (6 skeletons), erro.

### Conversa

- **Cabeçalho** (uma linha, que quebra só em telas estreitas):
  - avatar de 40, nome (16 / 600) e selo de estado;
  - abaixo: protocolo (mono), telefone, setor, responsável e o tempo de espera com cor de SLA (“Espera 13 min · SLA 15 min”);
  - à direita, conforme o estado:

    | Situação | Botões |
    |---|---|
    | Sem responsável | **Assumir** (primário), Transferir, Encerrar |
    | Com responsável | Transferir, **Encerrar** (primário) |
    | Encerrado | Só os detalhes |

    O botão de detalhes (`view-columns`, `aria-pressed`) fica sempre à direita.
- **Faixas** abaixo do cabeçalho:
  - Automação atendendo (`bot`): “Se você responder, assume a conversa.”;
  - Encerrado (`ok`): “Encerrado · motivo. Se o cliente escrever de novo, abre um ticket novo.”.
- **Mensagens:** fundo `talk`, a primeira página com as 50 mais recentes e “Ver mensagens anteriores” no topo (botão `xs`), como hoje. Divisor de dia, eventos de sistema e bolhas conforme `02-componentes.md`. “Fulano está digitando…” fica no fim da lista.
- **Compositor** conforme `02-componentes.md`.

### Diálogos

- **Transferir** (modal de 480 px):
  - setor em 3 opções-cartão (radio);
  - “Para quem”: “Qualquer pessoa do setor” (volta para a fila do setor) e as pessoas, com selo Online ou Ausente;
  - “Nota para quem recebe (opcional)”.

  Confirmar faz toast “Transferido para Setor · Pessoa”. Regras do servidor: `TicketPanel::transferRules`.
- **Encerrar** (440 px):
  - título “Encerrar a conversa com Nome?”;
  - motivo em lista de opções (radio, de `close_reasons`, na ordem configurada);
  - “Resumo do atendimento”: obrigatório se o motivo pede, com a descrição dizendo isso;
  - nota em `muted`: “O cliente não recebe aviso. Se ele escrever de novo, abre um ticket novo com outro protocolo.”

  O botão Encerrar fica desabilitado sem motivo. Não usa vermelho: não destrói nada.
- **Nova conversa** (440 px): contato ou telefone (busca e cria), setor e primeira mensagem.

### Painel de detalhes (320 px, alternável e lembrado por pessoa)

1. Contato: avatar de 72, nome, telefone e “cliente desde”, com “Editar contato” e “Histórico”.
2. Etiquetas da conversa: chips com “×” e “+ Etiqueta”, que abre o seletor.
3. Ticket: lista com protocolo, setor, responsável, canal e aberto em.
4. Etiquetas do contato.
5. Atendimentos anteriores: protocolo, data, motivo e quem atendeu, com link para a transcrição.

### Celular

- **Tela 1, Fila:**
  - barra superior;
  - resumo de urgência;
  - segmentado de ordem (itens de 40 px);
  - busca de 44 px;
  - abas;
  - lista;
  - botão flutuante “Nova conversa” (56 px, `radius` 18), acima da barra inferior.
- **Tela 2, conversa:**
  - barra com “Voltar”, nome e estado (tocar abre os detalhes), Assumir ou Encerrar (primário, 44 px) e “Mais ações e detalhes” (`ellipsis-vertical`);
  - linha com o tempo de SLA e o protocolo;
  - mensagens;
  - compositor de uma linha.
- **Tela 3, detalhes em folha:**
  - Transferir e Encerrar em botões de 48 px;
  - etiquetas;
  - ticket;
  - atendimentos anteriores.

Transferir, Encerrar e Nova conversa abrem como folha, não como modal central. O voltar do sistema fecha a folha antes de sair da conversa.

---

## Acesso

Layout único para todas as telas de acesso: coluna central de 400 px sobre `canvas`, com a marca do cliente no topo (logo ou monograma de 48 px e o nome). Abaixo, um cartão `surface` com `radius-xl` e 32 px de padding. No celular, sem cartão e com 16 px nas laterais.

| Tela | Conteúdo e fluxo |
|---|---|
| Entrar | E-mail, senha (com mostrar/ocultar). Sem “Esqueci a senha”: no rodapé, “Sem acesso? O acesso é criado pelo administrador. Precisa de um novo? Fale com …” (primeiro nome do administrador). Primário “Entrar” (40 px). Divisor “ou” e secundário “Entrar com chave de acesso” (`finger-print`). Erro de credencial no topo do cartão, sem dizer qual campo errou. |
| Confirmar senha | Explica por que pede (“Para mexer na segurança, confirme sua senha”), um campo e “Confirmar”. |
| Duas etapas | Código de 6 dígitos com **Flux: otp** e “Usar código de recuperação”, que alterna para um campo de texto. Erro: “Código inválido. Confira no app autenticador.” |

## Minha conta (página com submenu)

O submenu fica à esquerda no desktop e no topo, como abas que rolam, no celular. O conteúdo tem 640 px de largura.

| Tela | Conteúdo |
|---|---|
| Perfil | Foto com recorte (avatar de 96 e “Trocar foto”, que abre o diálogo de recorte circular de `avatar-cropper.js`), nome e e-mail. “Salvar” só aparece depois de uma alteração. |
| Segurança | Três cartões: Senha (“Trocar senha”), Duas etapas (estado Ligada/Desligada com selo e ação) e Chaves de acesso (lista com nome, criada em e último uso, botão “Adicionar chave de acesso” e remover com confirmação). |
| Aparência | Segmentado Claro / Escuro / Sistema com miniaturas e, abaixo, densidade da Fila (Confortável / Compacto). |
| Meus alertas | Lista de tipos de alerta (SLA estourado, transferido para mim, menção, nova conversa no meu setor, WhatsApp desconectado), cada um com interruptores “Na tela” e “Som” (**Flux: switch**). Teste de som e estado da permissão do navegador. |

## Instalação

Mesmo layout do Acesso, com um indicador de passos (“1 de 3”) acima do cartão.

| Tela | Conteúdo e fluxo |
|---|---|
| Instalar com código | Campo do código (mono, colável) e “Continuar”. Erro: “Código não reconhecido. Confira o que veio no e-mail de instalação.” |
| Primeiros passos 1 · Empresa | Nome, logo (área de soltar arquivo, prévia ao vivo do monograma enquanto não há logo) e segmento (cartões de rádio). |
| Primeiros passos 2 · WhatsApp | QR de 240 px com moldura, instruções numeradas (“Abra o WhatsApp › Aparelhos conectados › Conectar aparelho”) e estado ao vivo: Aguardando leitura → Conectando → Conectado (`ok`). QR expirado: “Gerar outro”. |
| Primeiros passos 3 · Pronto | Resumo, link para a Fila e “Convidar equipe”. |
| Restauração de backup | Página pública de acompanhamento: barra de progresso com etapa por extenso (“Restaurando mensagens · 3 de 5”) e “Não feche esta página” (só aviso). Fim: `ok` e “Entrar”. Falha: `danger`, o que aconteceu e o que fazer. |

## Contatos

- **Lista:** tabela (**Flux: table**) com avatar e nome, telefone, etiquetas de contato, último atendimento e ações. Busca, filtro por etiqueta e “Novo contato” (primário). Importar do Google fica no menu “Mais”. No celular, cada linha vira card.
- **Contato:** abre em painel lateral de 480 px no desktop e em tela cheia no celular. Mostra dados editáveis, etiquetas, atendimentos (linha do tempo) e “Iniciar conversa”.
- **Vazio:** “Nenhum contato ainda”, com “Novo contato” e “Conectar Google Contatos”.

## Histórico

- **Filtros** em uma linha que quebra: período (presets Hoje, 7 dias, 30 dias e Personalizado), setor, atendente, motivo de encerramento, etiqueta e busca por protocolo ou contato.
- **Lista:** tabela com protocolo (mono), contato, setor, atendente, motivo, duração e encerrado em.
- **Transcrição:** painel lateral de 640 px, ou página própria em `transcript-page`, com as mesmas bolhas da conversa, só leitura. O topo tem resumo do atendimento e motivo.

## Equipe

- **Topo:** cartões de número (Online agora, Em atendimento, Fila sem responsável e SLA cumprido hoje em %).
- **Tabela por pessoa:** avatar com ponto online, setor, estado (Online / Ausente / Offline com selo e texto), carga (“3 de 5” com barra fina `accent`), SLA cumprido no período (número e barra) e tempo médio de primeira resposta.

## Relatórios

- **Filtro de período** no topo, fixo ao rolar, com setor e atendente.
- **Linha de indicadores:** atendimentos, tempo médio de primeira resposta, SLA cumprido e tempo médio de atendimento. Cada um com variação em relação ao período anterior, com seta e texto.
- **Gráficos:** barras por setor (`chart-*`, a cor segue o setor), tendência diária (linha de 2 px com crosshair e tooltip), por atendente (barras horizontais com rótulo direto) e mapa de calor dia × hora (`heat-*`, com legenda “pouco → muito”).
- Cada gráfico tem título descritivo, tooltip e “Ver como tabela”.

## Auditoria

- **Abas:** Trilha de ações | Log do sistema (`audit-tabs`).
- **Trilha:** tabela com quando, quem, ação (verbo por extenso: “transferiu”, “excluiu etiqueta”), alvo e detalhes que expandem. Filtros por pessoa, ação e período.
- **Log do sistema:** nível (selo: Info neutro, Aviso `warn`, Erro `danger`), mensagem e contexto em mono que expande. É uma tela de administrador, então pode ter termos técnicos.

## Automação

- **Lista de fluxos:** cartões com nome, gatilho (“Toda conversa nova no WhatsApp Vendas”), estado (Ativo `ok` / Rascunho neutro / Com erro `danger`), última edição e conversas hoje. “Nova automação” abre os modelos (hoje o rótulo é “Novo workflow”: troque para respeitar o vocabulário).
- **Editor:**
  - canvas em `canvas` com grade de pontos `line`;
  - blocos em `surface` com `radius-lg`, cabeçalho com ícone colorido pela categoria e título, corpo com o resumo e saídas com rótulo e bolinha.
  - Estados do bloco:
    - **selecionado:** borda `accent` e anel;
    - **inválido:** borda `danger` com anel e um ícone de alerta no cabeçalho; a lista de problemas fica no painel;
    - **em execução** (teste): borda `ok` com anel pulsante, que para com reduced-motion.
  - Conexões de 2 px `line-strong`; a selecionada em `accent`.
  - Painel de propriedades de 360 px à direita e minimapa no canto inferior esquerdo (≥ 1536 px: a 1280 o canvas tem só ~540 px e o minimapa o espremeria).
  - Barra superior com nome, estado, “Testar”, “Salvar” e “Publicar” (primário), nessa ordem. O estado é Rascunho, Publicado ou Ativo; com rascunho salvo diferente da última versão, ganha o selo “Alterações não publicadas” (a regra de publicação não muda).
  - Ao abrir (e em “Centralizar”), o fluxo inteiro é enquadrado na parte visível do canvas, sem bloco cortado, mesmo que o zoom fique pequeno; “Testar” com rascunho inválido marca os blocos com a borda de erro, como “Publicar”.
  - **Abaixo de 1024 px:** a Automação não abre (nem a lista nem o editor): mostra “A Automação abre só no computador” e o botão “Ir para a Fila”. Não está no “Mais”; a busca Ctrl+K ainda a lista e abre com o aviso.

## Configuração

A página de configuração tem um padrão só (`settings-page`). Ele resolve os “dois padrões” de hoje:

- submenu à esquerda (grupos **Atendimento**: Setores, Horário e SLA, Feriados, Encerramento automático, Motivos de encerramento, Respostas rápidas, Etiquetas; **Equipe**: Usuários; **Canais e integrações**: Canais, Google Contatos; **Empresa e sistema**: Empresa, Anexos e retenção, Backup, Sistema);
- conteúdo em 720 px, com título, uma frase de explicação e seções em cartões;
- salvar por seção, sem botão global perdido no fim.

| Tela | Pontos do redesenho |
|---|---|
| Setores | Lista com cor ou ícone, pessoas e SLA de cada setor. Excluir pede confirmação que diz para onde vão os tickets abertos. |
| Horário e SLA | Grade da semana (dia × abre/fecha, com “Fechado” por interruptor) e, abaixo, o SLA de primeira resposta por setor em minutos. Mostra a prévia “âmbar a partir de 12 min, vermelho depois de 15”. |
| Feriados | Lista por ano com nacional/municipal/personalizado (selo), importar nacionais e adicionar. |
| Encerramento automático | Interruptor, “depois de N horas sem resposta do cliente”, mensagem enviada e motivo usado. Prévia da mensagem em bolha. |
| Respostas rápidas | Tabela com atalho (mono, `/boleto`), texto e setor; edição em painel lateral com contador e prévia em bolha. |
| Etiquetas | Lista com chip, escopo (Contato/Conversa) e uso. A edição tem nome e paleta dos 12 tons, com prévia nos dois formatos. |
| Usuários | Tabela com papel (Atendente / Supervisor / Administrador), setores, estado e último acesso. “Novo usuário” (primário) e “Desativar” por linha, como hoje. |
| Canais | Cartão por número: estado da conexão (Conectado `ok` / Desconectado `danger` / Aguardando QR `warn`), número, sessão (mono) e ações (Reconectar mostra o QR no próprio cartão; Desconectar pede confirmação). |
| Google Contatos | Estado da conexão, conta e última sincronização, com as ações que a tela já tem (conectar, reconectar, desconectar). |
| Empresa | Nome, logo (soltar arquivo, recorte, prévia no menu e no login, lado a lado), segmento e assinatura das mensagens (interruptor “Assinar com o nome de quem enviou” e prévia em bolha). |
| Anexos e retenção | Limites e prazo de retenção, com a consequência por extenso (“Fotos com mais de 180 dias são apagadas toda noite”). |
| Backup | “Criar backup agora” (primário), lista com data, tamanho e “Baixar”, e “Restaurar” num cartão separado. Restaurar pede confirmação com perda: “Tudo o que foi feito depois de 09/12, 03:00 se perde. Isso não pode ser desfeito.” |
| Sistema | Versão (mono), “Você está na última versão” ou “Versão X disponível” com notas e “Atualizar” (com overlay de reinício, `restart-overlay`). |

## Erros (403, 404, 419, 500, 503)

Layout do Acesso, com a marca do cliente no topo e uma ilustração leve de balões com um traço de “quebrado”. Título humano, uma frase e uma ação.

| Código | Título | Frase | Ação |
|---|---|---|---|
| 403 | Você não tem acesso a esta tela | Peça a quem administra o sistema. | Voltar para a Fila |
| 404 | Não encontramos esta página | O endereço pode ter mudado. | Voltar para a Fila |
| 419 | Sua sessão expirou | Por segurança, entre de novo. O que você escrevia foi guardado neste navegador. | Entrar de novo |
| 500 | Algo deu errado do nosso lado | Nada se perdeu. Tente de novo em instantes. | Tentar de novo |
| 503 | Estamos em manutenção | Voltamos em alguns minutos. Esta página se atualiza sozinha. | — |

O código do erro fica pequeno, em mono, embaixo (“Erro 404”).
