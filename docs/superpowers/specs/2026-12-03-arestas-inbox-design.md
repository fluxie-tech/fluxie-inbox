# Arestas de uso da inbox — design curto

Pedido do dono em 03/12/2026: "aparar essas arestas de uso do app" e deixar o uso mais integrado. Quatro atritos, com causa achada
(fase 1 do systematic-debugging) e caminho escolhido. Branch `fix/arestas-inbox`, a partir de `fix/envio-repetido` (os dois mexem em
`composer-mode.js`).

## Por quê

O dono usa a Fila em produção e perde o fio: a conversa longa pula enquanto lê, e o campo não fica pronto para digitar depois de
abrir a conversa ou de clicar em Responder. O SLA marca como sem resposta uma conversa que o atendente respondeu com uma reação.

## Causas

1. **Conversa pula sozinha:** a foto da bolha (`livewire/inbox/media.blade.php`) tem largura fixa e nenhuma altura até carregar
   (`loading="lazy"`); o vídeo também cresce ao chegar os metadados. Na coluna invertida da conversa (`flex-col-reverse`), cada mídia que
   carrega abaixo do ponto de leitura empurra a vista. Medido numa página com a mesma estrutura: lendo acima do fim, a vista pula 320 px
   (9 mensagens) quando as fotos carregam; com a altura reservada, não mexe. Depois de tudo no cache, para (o que o dono viu no ticket 68).
2. **Responder sem foco:** o item "Responder" do menu da bolha (`transcript.blade.php:197`) só chama `$parent.reply(id)`; nada devolve o
   foco ao campo.
3. **Abrir a conversa pela lista sem foco:** o `init` do `composerMode` recupera o rascunho mas não foca o campo.
4. **Reação fora do SLA:** `MessageReaction` é, por regra escrita, "não é mensagem: não muda espera nem SLA".
5. **Onda do áudio muda bruscamente ao carregar a página** (dono, 03/12): o player (`resources/js/audio-player.js`) desenha primeiro
   barras de mentira (`fallbackBars`, um seno) e, quando o áudio aparece na tela, baixa o arquivo, decodifica e troca pela onda real.
   Toda carga de página repete a troca: seno → onda real, sem transição.
6. **Vídeo/foto HD viram duas bolhas** (achado do dono no staging, 03/12): o WhatsApp manda a mídia HD em duas mensagens — a normal
   (`videoMessage`) e, segundos depois, a HD como filha (`_data.Message.associatedChildMessage`, com
   `messageContextInfo.messageAssociation` = `associationType: 5` e `parentMessageKey.ID` = id da normal). O WAHA entrega as duas como
   `message` com mídia e o app grava duas linhas (eventos 365 e 366 do staging).

## Objetivos

- A conversa não se move enquanto as mídias carregam, lendo no fim ou mais acima.
- Abrir uma conversa pela lista e clicar em Responder deixam o cursor no campo, pronto para digitar.
- Reação do atendente (painel ou celular) a uma mensagem do cliente conta como resposta: zera a espera e o SLA.
- PDF abre por cima do app, na mesma janela, como a foto (pedido do dono, 03/12).
- A onda do áudio aparece já com o desenho certo ao recarregar, e na primeira vez cresce sem salto.
- Vídeo e foto HD aparecem numa bolha só; a bolha nasce com a versão normal e passa a mostrar a HD quando ela chega (dono, 03/12).

## Não objetivos e anti-objetivos

- Reação do cliente não abre espera (o 👍 dele costuma ser "ok"). Tirar a reação não reabre nada.
- Reação não muda o encerramento automático nem as não lidas.
- Não medir vídeo (não há ferramenta para isso no servidor) nem preencher medidas de fotos antigas.
- Anti-objetivo: roubar o foco de quem está digitando em outro lugar (busca, ficha do contato, nota) ou abrir o teclado quando não há
  campo (modo leitura, "Assuma o ticket para responder").
- Os menores pendentes da Fila (redesenho a cada `contact.updated`, rascunho de nota depois de recarregar) ficam de fora (dono, 03/12).

## Approaches para a rolagem

- **A. Caixa de altura fixa:** foto em 288 × 320 recortada. Simples, mas toda foto fica com a mesma altura.
- **B. Guardar largura e altura ao receber/enviar e reservar a proporção (escolhido, com A como reserva):** foto nova igual a hoje e
  estável; foto antiga, figurinha sem medida e vídeo usam a caixa fixa.
- **C. Compensar a rolagem no navegador quando a mídia carrega:** sem mudar o visual, mas é lógica fina de rolagem em coluna invertida,
  frágil e difícil de testar. Descartado.

Recomendação do assistente aceita pelo dono ("o que você acha melhor").

## Design

1. **Medida da imagem:** colunas `media_width` e `media_height` (inteiros nulos) em `messages`, preenchidas quando a cópia local da imagem
   é gravada (recebida e enviada), com `getimagesize` sobre o arquivo; sem medida (falha, não é imagem), ficam nulas.
   Na bolha: foto com medida reserva a proporção na caixa de 288 px de largura, altura até 320 px (`aspect-ratio` inline, `object-cover`
   como hoje); sem medida, caixa fixa 288 × 320. Figurinha com medida reserva a proporção dentro de 160 px; sem medida, caixa 160 × 160
   com `object-contain`. Vídeo: caixa fixa 288 px de largura em 16:9 com `object-contain` sobre fundo escuro.
2. **Foco no Responder:** depois que `reply` resolve, o campo recebe o foco (o `composerMode` já escuta `composer-focus`).
3. **Foco ao abrir a conversa:** o `init` do `composerMode` foca o campo depois de carregar o rascunho, só se o campo existe e o foco
   não está num campo de texto fora do compositor.
4. **SLA com reação:** quando o WhatsApp confirma uma reação nossa (`ApplyMessageChange::reaction`, `fromMe`, emoji não vazio) a uma
   mensagem recebida do cliente, o ticket registra resposta (`recordOutbound` no instante da reação). Atualiza o comentário de
   `MessageReaction` e o `DESIGN.md` (regra do SLA). Consequência aceita: a reação pode ser a "primeira resposta" nos relatórios.
5. **Prévia do PDF:** clicar no cartão do PDF abre uma prévia por cima do app com um quadro interno (`iframe`) apontando para a rota
   `midia`, no mesmo padrão da foto (`photoPreview`: Esc, clique fora ou o X fecham; sem atalho novo). A prévia tem também "Baixar"
   (link com `download`). Já é viável sem mudar a segurança: o PDF sai como `inline` (`MessageMediaController::INLINE_TYPES`), e a CSP
   (`default-src 'self'`) e o `X-Frame-Options: SAMEORIGIN` do nginx deixam a própria origem num quadro. Conferir no navegador que o
   leitor de PDF abre dentro do quadro (Chrome e Firefox) e que a CSP não registra violação.

6. **Onda do áudio estável:** a onda decodificada vira uma versão curta (64 pontos, 0–99) guardada no `localStorage` por mensagem, ao lado
   da memória de "ouvido" que o player já tem (`audio-memory.js`), com teto de entradas. As barras sempre saem dessa versão curta, então a
   onda guardada e a recém-decodificada são idênticas: ao recarregar, a onda certa aparece desde o primeiro quadro. Sem onda guardada, o
   lugar das barras mostra barras baixas e iguais (não o seno), e a onda real entra crescendo a altura em ~150 ms (sem animação com
   `prefers-reduced-motion`). Sem `localStorage` (modo privado), funciona como na primeira vez.

7. **HD numa bolha só:** uma mensagem que chega como filha de HD (`associatedChildMessage` com `associationType` de HD: 5 para vídeo; o
   da foto se confirma com uma foto HD real no staging antes de entrar) não cria linha. Acha a mãe pelo `parentMessageKey.ID` no mesmo
   canal; achou, troca a mídia da mãe pelo arquivo da filha (baixa e copia como hoje; só depois de copiado apaga a cópia normal e grava
   tipo, tamanho e medidas novas) e avisa a tela (`MessageStatusChanged`). A mãe ainda não gravada: o evento volta para a fila, como a
   reação. Outros tipos de associação (álbum etc.) seguem como hoje. Vale para recebida e para a enviada pelo celular (`fromMe`). Sem
   correção das linhas duplicadas que já existem.

## Parte 2 (mesmo branch, depois): revisão da página da conversa

Pedido do dono: revisar a página da conversa comparando com o WhatsApp Web e com outros apps open source além dos registrados
(memória `projetos-de-referencia`). A pesquisa só lê; a saída é uma lista de diferenças que o dono escolhe, item por item, e o que for
escolhido ganha design e plano próprios neste mesmo branch. Entram também, a pedido do dono (03/12): a posição das bolhas do cliente e as
nossas, e as cores das bolhas de texto, imagem, áudio e arquivo — opções mostradas ao dono para escolher. Tudo só em commits; um PR único no fim, quando o dono pedir.

## Para o construtor

- Onde chamar o `getimagesize` (o ponto que grava a cópia local de mídia recebida e o `SendTicketMedia`), e o nome do teste.
- Conferência visual nas três resoluções (720p, 1080p, 2K) da bolha com foto em pé, deitada, sem medida, figurinha e vídeo.
