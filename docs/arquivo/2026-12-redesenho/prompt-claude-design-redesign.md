# Prompt do redesign no Claude Design (09/12/2026)

Prompt único para o Claude Design no app Claude (Output › Design). O app não vincula repositório: o prompt traz o contexto do app e
o link do repositório público só como consulta. Decisões do dono que ele reflete:

- direção amigável e leve (referências Intercom/Crisp, sem copiar), densa na Fila e na conversa;
- desktop e celular com o mesmo cuidado;
- sem marca de empresa: a empresa cliente aparece na frente, o nome do produto quase não aparece e o ícone é neutro do produto
  (substitui o do Laravel);
- paleta própria do app proposta pelo Claude (sem verde WhatsApp), fonte livre e auto-hospedada;
- implementação em Flux 2 grátis + Tailwind 4.

Quando ele parar no meio, pedir "continue do bloco N".

---

Você é o designer de produto deste app de atendimento por WhatsApp e vai refazer o design dele por completo: ícone, design system e todas as telas, em desktop e celular. Escreva tudo em português do Brasil.

## O app
Central de atendimento por WhatsApp para pequenas e médias empresas brasileiras, instalada no servidor da própria empresa. O primeiro cliente é uma distribuidora; o app é feito para várias empresas.

O que ele faz:
- Fila por setor, tickets com protocolo, transferência entre atendentes, notas privadas.
- Automação sem código, com editor visual de fluxo.
- SLA, relatórios, auditoria, backup e restauração pela tela.
- Tempo real: mensagens, selos da Fila e alertas chegam sem recarregar.

Três papéis, no mesmo painel:
- **Atendente:** passa o expediente inteiro na Fila e na conversa e não tem perfil técnico.
- **Supervisor:** acompanha SLA, equipe, relatórios e Automação.
- **Administrador:** configura canais, setores, empresa, backup e atualização.

Princípios:
1. A fila não esquece ninguém: estado e tempo de espera sempre visíveis.
2. O atendente tem o caminho mais curto no que faz o dia todo; o supervisor não precisa caçar o que acompanha.
3. Linguagem de quem atende, não de quem programa.
4. Sinal, não ruído: alertas, cor forte e confirmação só quando mudam o que a pessoa vai fazer.

O código está em https://github.com/fluxie-tech/fluxie-inbox (público). Se conseguir abrir, consulte PRODUCT.md, DESIGN.md, docs/ui-botoes.md, resources/css/app.css e resources/views. Tudo o que você precisa saber já está neste prompt; se algo no repositório contradisser as decisões abaixo, valem as decisões abaixo.

## Como o app é hoje (o que muda)
- Visual todo cinza (zinco), com cor só para estado: verde, âmbar, vermelho e índigo para a Automação. Fonte Inter, texto de corpo de 14 px, metadados de 12 px, botões de 32 px, quase sem sombra. Tem tema claro e escuro.
- Telas que cresceram cada uma de um jeito: muito estilo feito à mão fora dos componentes, dois padrões de página em Configuração, alturas de controle diferentes.
- O ícone do app (aba do navegador) ainda é o do framework (Laravel).
- O celular funciona só em parte.

## O que o design deve resolver
- **Visual moderno**, com cara própria, sem parecer template.
- **Produtividade:** o atendente resolve mais rápido, com menos cliques e a informação certa no lugar.
- **Consistência:** um sistema único para todas as telas.

Você tem liberdade para repensar layout, navegação e fluxos. Funções que não existem hoje vão numa seção à parte, "Ideias (não existem no app)", com uma linha de justificativa cada, nunca misturadas nas telas principais.

## Personalidade e densidade
- **Amigável e leve**, próxima do universo de mensagens. Referências de sensação: Intercom e Crisp. Não copie identidade, cores nem componentes deles, nem do WhatsApp.
- **Fora do trabalho intenso:** cor, cantos arredondados e acabamento cuidadoso. Ilustrações leves só onde ajudam: estados vazios, primeiros passos e erros.
- **Fila e conversa continuam densas:** muitos tickets e mensagens por tela, corpo de 14 px, metadados de 12 px, e um modo compacto da Fila.
- Não use creme, serifa nem terracota por padrão.

## Marca: o cliente na frente, o app sem marca própria
- Quem usa vê a empresa cliente: o administrador configura nome e logo. Sem logo enviado, o app mostra um monograma com a inicial da empresa. Mostre onde nome e logo aparecem (menu, login, instalação, título da aba).
- O app não tem marca própria e o nome do produto quase não aparece. Não crie logotipo nem identidade de empresa para ele.
- **Ícone do app:** um ícone neutro do produto, que serve a qualquer cliente (atendimento, mensagens, caixa de entrada), no lugar do ícone do framework. Proponha 3 opções em SVG e recomende uma: um símbolo só, sem texto, com margem de segurança. Mostre cada uma em 16, 32, 180 e 512 px, sobre fundo claro e escuro, e em versão monocromática.
- Arquivos do ícone: favicon.svg, favicon.ico (16/32/48), apple-touch-icon 180×180 e ícones 192, 512 e maskable 512 para um manifest.

## Cor
- Proponha 2 ou 3 paletas próprias do app (amigáveis, sem o verde do WhatsApp, para não confundir com ele) e recomende uma.
- Todo token tem par claro e escuro. Mantenha estes nomes quando o papel for o mesmo: ink, ink-2, ink-3 (texto), line (borda), canvas (fundo), surface (cartões), muted, accent, accent-foreground, accent-soft, bubble-out (bolha da equipe), ok, warn, danger, bot (Automação), read (lida). Acrescente os que faltarem.
- Estado (ok, aviso, erro, Automação, lido) sempre com texto ou ícone junto, nunca só pela cor.
- Refaça também: 12 cores de etiqueta; as categorias de bloco do editor de Automação (início, fala, espera, lógica, ação, fim); as cores dos gráficos de Relatórios.
- WCAG 2.2 AA nos dois temas, com a razão de contraste dos pares de texto.

## Tipografia
Proponha a fonte da interface: licença livre (OFL ou similar), auto-hospedada no build (o app tem CSP estrita e não carrega fonte de CDN), boa em 12–14 px, com acentos do português e números tabulares. Mantenha uma monoespaçada só para protocolo, versão e identificadores técnicos.

## Design system
Uma página com tokens (cor, tipografia, raio, espaçamento, sombra, movimento com prefers-reduced-motion) e cada componente nos estados padrão, hover, foco visível, ativo, desabilitado, carregando, erro e vazio.

Componentes, no mínimo:
- Botões (uma ação primária por contexto; vermelho só para ação destrutiva, SLA estourado e erro), campos, seleção segmentada, menus e popovers, diálogo de confirmação que diz o que se perde ("Isso não pode ser desfeito"), toast, faixa de aviso.
- Avatar com selo de canal, selo de status, selo de não lidas, etiqueta (de contato retangular, de conversa em pílula) e seletor de etiquetas.
- Card de ticket da Fila: nome, prévia da última mensagem, tempo de espera colorido pelo SLA, não lidas, até 6 etiquetas, setor, responsável, estado, "digitando…" do cliente.
- Bolhas de mensagem:
  - autores: cliente, equipe (com o nome de quem enviou), Automação, enviada pelo celular da empresa, nota privada;
  - tipos: texto, foto, vídeo (vertical e horizontal), áudio com onda e player, documento, figurinha, localização, contato, visualização única, citação, reação, editada e apagada;
  - em todas: hora e tiques de enviada, entregue e lida.
- Compositor: anexos, emoji, respostas rápidas com "/", menção a colega, gravação de voz, alternância entre mensagem e nota privada, responder citando.
- Sino de alertas, busca Ctrl+K, skeletons, estados vazios e o shell de navegação no desktop e no celular.

## Telas (todas, desktop 1280–1920 px e celular 390 px)
- **Acesso:** login (senha e passkey), esqueci e redefinir senha, verificar e-mail, confirmar senha, verificação em duas etapas.
- **Minha conta:** Perfil (foto com recorte), Segurança (senha, duas etapas, passkeys), Aparência (Claro, Escuro, Sistema), Meus alertas.
- **Instalação:** instalar com código; primeiros passos (empresa, segmento, conectar o WhatsApp lendo um QR code); acompanhamento de restauração de backup.
- **Inbox (a mais importante):**
  - Fila com abas (Todos, Aguardando, Meus, Encerrados), busca, ordem, etiquetas como filtro e o grupo recolhido "Na automação".
  - Conversa com cabeçalho (contato, protocolo, estado, ações assumir, transferir e encerrar com motivo), faixas de aviso e "ver mensagens anteriores".
  - Painel de detalhes do ticket e do contato (etiquetas, dados do contato, atendimentos anteriores), nova conversa, transferir, encerrar.
  - No celular: Fila → conversa → detalhes em folha.
- **Contatos e Histórico** (tickets encerrados, filtros, transcrição).
- **Equipe** (quem está online, carga, SLA por pessoa), **Relatórios** (indicadores, gráficos de barra, tendência, por atendente, mapa de calor) e **Auditoria** (trilha de ações e log do sistema).
- **Automação:** lista de fluxos e editor visual em canvas: blocos por categoria ligados por conexões, painel de propriedades, minimapa, estados selecionado, inválido e em execução.
- **Configuração:** Setores, Horário e SLA, Feriados, Encerramento automático, Respostas rápidas, Etiquetas, Usuários, Canais (QR do WhatsApp, estado da conexão), Google Contatos, Empresa (nome, logo, segmento, assinatura das mensagens), Anexos e retenção, Backup (criar, baixar, restaurar), Sistema (versão, atualizar).
- **Erros:** 403, 404, 419 (sessão expirada), 500 e 503 (manutenção).

Em cada tela, os estados que importam: vazio, carregando, erro, WhatsApp desconectado e tempo real reconectando.

## Restrições de implementação
- O código será Laravel + Livewire 4 + Flux UI 2 (versão grátis) + Tailwind 4 + Alpine. Desenhe com componentes que o Flux grátis tem, estilizados por tokens; o que ele não tiver, marque como componente próprio. Para cada componente, diga "Flux: <nome>" ou "próprio".
- Nada de fonte, ícone ou serviço carregado de terceiros. Ícones: Heroicons, que o Flux já usa.
- Interface toda em português do Brasil. Vocabulário fixo: "Automação" (nunca "Bot"), Fila, Histórico, Contatos, Relatórios, Auditoria, Configuração, protocolo, setor, etiqueta, resposta rápida, nota privada. Sem termo técnico em tela de atendente.
- WCAG 2.2 AA: texto mínimo de 12 px; alvo de clique de 24 px no desktop e 44 px no toque; foco sempre visível; todo botão de ícone com nome acessível; estado nunca só por cor.
- Dados fictícios realistas: nomes brasileiros, telefones (16) 9xxxx-xxxx inventados, empresa "Distribuidora Exemplo". Nunca dados reais.

## Entrega e ordem
Faça em blocos, nesta ordem, e só passe ao próximo quando o atual estiver completo. Se não couber tudo, pare ao fim de um bloco completo e diga o que falta; nunca deixe telas pela metade.
1. Ícone, paletas e fonte, com a recomendação.
2. Design system: tokens e componentes, nos dois temas.
3. Inbox no desktop e no celular, como protótipo navegável: abrir ticket, responder, mandar nota, transferir, encerrar.
4. As demais telas, na ordem da lista acima.

No fim, um documento de entrega para implementação:
- os tokens como variáveis CSS (claro e escuro), com os nomes acima;
- o mapeamento componente → Flux ou próprio;
- as mudanças de layout e fluxo por tela;
- a lista de arquivos de ícone;
- um texto novo para o DESIGN.md do repositório.

Não me pergunte nada antes de começar: registre as suposições numa lista no início e siga.
