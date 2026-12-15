# Manual do supervisor

O supervisor acompanha o atendimento, mantém o que a equipe usa todos os dias (etiquetas, respostas rápidas e Automação) e lê os relatórios. Você tem acesso a todos os setores.

## SLA e a tela Equipe

O **SLA** é o prazo para a primeira resposta humana, contado só no horário de atendimento. O prazo e a meta de cumprimento são definidos pelo administrador em **Configuração → Horário e SLA**.

Na tela **Equipe** você vê:

- quem está **online**, **ausente** ou **offline**;
- em qual conversa cada pessoa está;
- quantas conversas cada uma tem em atendimento;
- quantas estão na Fila **sem responsável**;
- o **SLA cumprido hoje**, por pessoa e no geral.

![A tela Equipe com as pessoas online, as conversas em atendimento e o SLA cumprido hoje.](/imagens/equipe-claro.webp)

### Redistribuir e assumir

Você pode agir em qualquer conversa aberta, de qualquer setor.

- **Transferir** muda a conversa de setor e, se quiser, a entrega a uma pessoa específica. A lista mostra quantas conversas cada uma já tem. A lista de pessoas inclui a **Supervisão**.
- **Assumir** (botão na conversa) toma para você uma conversa que está com outra pessoa. O sistema pede confirmação antes de você escrever ao cliente.
- **Silenciar alarme**, no menu **Mais ações** de uma conversa com SLA estourado, para de insistir no alerta daquela conversa.

::: warning Quem responde é quem assume
Supervisor e administrador não escrevem em conversa de outra pessoa sem antes assumir. Antes de assumir, só dá para deixar notas privadas.
:::

## Etiquetas

Em **Configuração → Etiquetas** você cria as etiquetas do atendimento. Há dois tipos:

- **Do contato:** diz quem é o cliente e acompanha o contato (por exemplo, VIP ou revenda). Aparece como um retângulo de cantos arredondados.
- **Da conversa:** diz o assunto do atendimento. Aparece como uma pílula.

A Automação aplica as duas e a Fila filtra por elas. Apagar uma etiqueta a remove de todos os contatos e conversas.

![A lista de etiquetas, com o escopo de cada uma e a prévia da cor.](/imagens/etiquetas-claro.webp)

## Respostas rápidas

Em **Configuração → Respostas rápidas** você cadastra os textos que a equipe usa o tempo todo. Cada uma tem:

- um **atalho**, por exemplo `preco`, que o atendente chama digitando `/preco`;
- o **setor** em que vale, ou **Todos os setores**;
- o **texto**, com uma prévia.

![A lista de respostas rápidas, com atalho, setor e texto.](/imagens/respostas-rapidas-claro.webp)

::: tip Textos prontos sem valores
Evite colocar preço e prazo fixos no texto. O atendente pode editar antes de enviar, mas é mais seguro deixar esses dados em branco.
:::

## Automação

A **Automação** conversa com o cliente antes de um humano entrar: dá boas-vindas, pergunta o que ele precisa e entrega a conversa à Fila do setor certo. Não precisa programar, é um editor visual de blocos.

![O editor visual da Automação com os blocos ligados.](/imagens/automacao-claro.webp)

### Criar a partir de um modelo

Em **Automação**, clique em **Nova automação**, dê um nome e escolha de onde começar. O modelo disponível hoje é o **Distribuidora**: menu com pedido ou orçamento, 2ª via de boleto, entrega, troca ou devolução e falar com o vendedor. Ele pede o CNPJ e os dados de cada caso, deixa uma nota para a equipe e entrega a conversa ao setor certo.

### Os blocos

No editor, arraste da bolinha de saída de um bloco até a entrada de outro para ligá-los. Clique em um bloco para editar as propriedades dele. Os blocos disponíveis:

| Bloco | Para que serve |
|---|---|
| **Mensagem** | Envia um texto |
| **Menu** e **Menu de setores** | Mostra opções numeradas e segue pelo caminho escolhido |
| **Pergunta** | Faz uma pergunta e guarda a resposta numa variável (texto, e-mail, números, CNPJ e outros) |
| **Condição** | Segue por um caminho ou outro (dentro do horário, contato já tem nome, etiqueta, variável) |
| **Horário de atendimento** | Atalho da Condição já pronto para verificar se é horário de atendimento, com as saídas **Aberto** e **Fechado** |
| **Esperar** | Mostra "digitando…" por alguns segundos |
| **Salvar no contato** | Grava nome, e-mail ou empresa no contato |
| **Etiquetar** | Aplica uma etiqueta |
| **Nota para a equipe** | Deixa uma nota privada na conversa |
| **Transferir para setor** | Entrega a conversa à Fila de um setor, ou à Fila geral |
| **Encerrar** | Encerra a conversa |

::: v-pre
Nos textos você pode usar variáveis como `{{nome}}`, `{{empresa}}`, `{{protocolo}}`, `{{setor}}`, `{{horario}}`, `{{proximo_horario}}` e `{{espera}}`, além das variáveis das suas perguntas.
:::

### Testar e publicar

1. Clique em **Testar** para abrir uma conversa de teste sobre o rascunho atual, mesmo sem salvar. Nada é enviado e nada é gravado. Dá para simular dentro ou fora do expediente e simular silêncio do cliente.
2. Clique em **Salvar** para guardar o rascunho.
3. Clique em **Publicar** quando estiver pronto. Se houver erro no fluxo, o editor mostra o que corrigir antes.

::: warning O rascunho não atende ninguém
Só o que foi **publicado** atende os clientes. Alterações salvas ficam como rascunho até você publicar.
:::

Cada publicação vira uma versão. Em **Versões publicadas** você pode copiar uma versão antiga ou restaurá-la no rascunho.

## Usuários

Em **Configuração → Usuários** o supervisor vê a lista de pessoas e cadastra, edita e desativa **atendentes**, incluindo os setores em que cada um atende e a opção **Pode transferir e tomar tickets**. As contas de supervisor e de administrador só o administrador gerencia, e só ele define o limite de conversas simultâneas de cada pessoa.

## Relatórios

Em **Relatórios**, escolha o período: **Hoje**, **7 dias** ou **30 dias**. A tela mostra:

- **Atendimentos**, **primeira resposta (mediana)**, **SLA cumprido** e quantos ficaram sem resposta além do SLA;
- **Aguardando resposta além do SLA**, com quem está esperando agora;
- **SLA cumprido por dia**, comparado com a meta;
- **Mensagens recebidas por hora**, para planejar a escala;
- **Volume por setor** e **desempenho por atendente**.

![Os Relatórios com os indicadores de atendimento e o SLA por dia.](/imagens/relatorios-claro.webp)

## Auditoria

A **Auditoria** é a trilha dos eventos dos tickets: assumir, transferir, encerrar e outros. Ela nunca é editada nem apagada. Fica em **Auditoria**, na aba **Tickets**: filtre por **período**, **usuário** e **ação**, e use **Ver detalhe** para abrir o evento.

## Próximos passos

- Configure setores, horário e usuários: [Manual do administrador](/manual/administrador).
