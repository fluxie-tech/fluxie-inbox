# Manual do atendente

Este guia é para quem atende os clientes no dia a dia: pegar a conversa na Fila, responder, passar para outro setor e encerrar. Funciona no computador e no celular.

## A Fila

A Fila é a lista de conversas do seu setor. Ela é a primeira tela depois do login.

![A Fila com as conversas esperando, o tempo de espera de cada uma e uma conversa aberta ao lado.](/imagens/fila-claro.webp)

No topo da Fila você vê, em uma linha, quantas conversas estão **fora do SLA**, quantas estão **esperando resposta** e há quanto tempo está a espera mais antiga. O SLA é o prazo combinado para a primeira resposta; quem define esse prazo é o administrador, em **Configuração → Horário e SLA**. Clique no número de "fora do SLA" para ir direto às conversas atrasadas.

### Ordem e tempo de espera

- **Mais urgente** coloca primeiro quem espera há mais tempo. É a ordem que a Fila usa até você trocar.
- **Mais recente** coloca primeiro quem o cliente escreveu por último.
- Para trocar, use o botão de ordem ao lado da busca.
- Em **Mais urgente**, as conversas que você já respondeu ficam abaixo de uma linha chamada "Já respondidos · aguardam o cliente".

Cada cartão mostra há quanto tempo o cliente espera. A cor e o ícone avisam o estado do SLA: o tempo comum fica discreto, "perto de estourar" aparece em alerta e "SLA estourado" aparece em vermelho com um triângulo. Conversa já respondida mostra um visto no lugar do tempo.

::: tip Não depende só da cor
O estado do SLA também aparece em texto e em ícone, para quem não distingue bem as cores.
:::

### Abas

| Aba | O que mostra |
|---|---|
| **Todos** | Todas as conversas abertas que você pode ver |
| **Aguardando** | Conversas na Fila de um setor, esperando alguém pegar |
| **Meus** | As conversas que estão com você |
| **Encerrados** | As encerradas nos últimos 7 dias. Para buscar mais antigas, use **Busca completa** |

Uma conversa pode estar em quatro estados: **Na automação** (o cliente ainda está sendo atendido pela Automação), **Aguardando**, **Em atendimento** e **Encerrado**.

### Buscar e filtrar

- O campo de busca procura por **nome, telefone ou protocolo**.
- O funil filtra por **etiqueta**. Ele só aparece quando existem etiquetas cadastradas.
- O botão **Na automação** mostra só as conversas que ainda estão com a Automação. Ele aparece em Todos e Aguardando, quando há alguém lá.
- Se nada aparecer, use **Limpar filtro**.

### Teclado

Aperte **?** na Fila para ver a lista de atalhos. Os principais: **J** próxima conversa, **K** conversa anterior, **A** assumir, **R** responder, **E** encerrar e **Ctrl K** para buscar.

## Pegar uma conversa

Cada atendimento tem um **protocolo** no formato `2026-000123` (ano e número em sequência). Ele aparece no cartão, no cabeçalho da conversa e na mensagem que a Automação manda ao cliente. Peça o protocolo ao cliente quando ele voltar a falar de um assunto antigo.

Você só vê e pega conversas dos setores em que foi cadastrado.

1. Na Fila, clique no cartão para abrir a conversa.
2. Se ela estiver **sem responsável**, é só escrever e enviar: a conversa passa a ser sua. Se um colega também estiver olhando a mesma conversa, aparece o botão **Assumir** para você pegar de forma explícita.
3. Se a conversa for de **outra pessoa**, você vê "Conversa de" e o nome da pessoa e só pode escrever notas privadas. Para responder ao cliente, é preciso **Assumir**, e o sistema pede confirmação para você não escrever por cima de quem atende.

::: warning Assumir a conversa de um colega
O atendente só toma a conversa de alguém do próprio setor e só se tiver a opção **Pode transferir e tomar tickets** ligada. Se o botão não aparece, peça ao supervisor.
:::

## Responder

Escreva no campo de baixo. **Enter envia** e **Shift+Enter** quebra a linha.

- **Anexos:** clique no clipe, arraste o arquivo para a conversa ou cole uma imagem. Os arquivos escolhidos aparecem antes do envio e você pode remover cada um.
- **Áudio:** o botão do microfone grava uma mensagem de voz. Você pode regravar, descartar ou enviar. Enquanto grava, o cliente vê "gravando áudio".
- **Responder a uma mensagem:** use a ação de responder na mensagem; o texto citado aparece acima do campo.
- **Emoji** e outras ações ficam nos botões ao lado do campo.

![A conversa aberta no celular, com o campo de resposta na parte de baixo.](/imagens/conversa-celular.webp)

### Respostas rápidas

Digite **/** no campo para abrir a lista das respostas rápidas e escolher uma, ou use o botão com o raio. O texto entra no campo e você pode editá-lo antes de enviar.

::: tip Leia antes de enviar
Valores, prazos e condições mudam. Confira o que o cliente pediu antes de mandar uma resposta pronta.
:::

### Notas privadas

Troque **Mensagem** por **Nota privada** acima do campo para escrever algo que só a equipe vê. O cliente nunca recebe a nota. Digite **@** para avisar um colega.

![Conversa com uma nota privada em destaque e a lista de respostas rápidas aberta ao digitar "/" no campo de baixo.](/imagens/nota-e-resposta-rapida-claro.webp)

## Transferir

Use **Transferir** no cabeçalho da conversa.

1. Escolha o **setor**.
2. Se puder, escolha **para quem**: "Qualquer pessoa do setor" ou uma pessoa da lista, que mostra quantas conversas ela já tem e se está online ou ausente.
3. Se quiser, escreva uma **nota para quem recebe**. Só a equipe vê.
4. Clique em **Transferir**.

![O diálogo de transferência com setor, pessoa e nota para quem recebe.](/imagens/transferencia-claro.webp)

::: warning Transferir depende da sua permissão
O atendente só transfere conversas que estão com ele e só se tiver a opção **Pode transferir e tomar tickets**. Sem ela, peça ao supervisor.
:::

Logo depois de transferir ou encerrar, aparece um aviso com **Desfazer**, para quem fez a ação voltar atrás.

## Encerrar

Clique em **Encerrar** (ou aperte **E**).

1. Escolha o **motivo do encerramento**.
2. Preencha o **resumo do atendimento** com o que foi pedido e o que ficou combinado.
3. Confirme.

O cliente **não recebe aviso** do encerramento. Se ele escrever de novo, abre um atendimento novo, com outro protocolo. Dentro do prazo que o administrador definiu, uma conversa encerrada pode ser reaberta pelo botão **Reabrir**.

::: tip Conversa que não deve fechar sozinha
Quando o encerramento automático está ligado, o menu **Mais ações** da conversa tem a opção **Não fecha sozinho**.
:::

## No celular

No celular o painel anda em passos: primeiro a **Fila**, depois a **conversa**, e os **detalhes** abrem numa folha por cima. O botão **Nova conversa** fica flutuando no canto da Fila.

![A Fila no celular, com abas, busca e os cartões das conversas.](/imagens/fila-celular.webp)

- Dentro da conversa, a seta no canto volta para a Fila.
- Toque no nome do cliente para ver os detalhes.
- **Encerrar** fica em destaque na barra de cima quando a conversa é sua; **Transferir** e os detalhes estão no menu de três pontos.

## Próximos passos

- Tire dúvidas sobre prazos e etiquetas com o supervisor: [Manual do supervisor](/manual/supervisor).
